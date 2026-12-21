<?php

namespace App\Http\Middleware;

use App\Enums\ChurchPermission;
use App\Enums\LiveStreamStatus;
use App\Enums\UserRole;
use App\Models\ChurchPaymentGateway;
use App\Models\Classroom;
use App\Models\LiveStream;
use App\Models\Network;
use App\Models\Setting;
use App\Models\StoreProduct;
use App\Models\TreasurySetting;
use App\Models\WhatsappInstance;
use App\Services\Ai\DashboardAiAssistant;
use App\Services\Social\MetaGraphClient;
use App\Services\Whatsapp\EvolutionGoClient;
use App\Support\ChurchAccess;
use App\Support\ChurchBrandingResolver;
use App\Support\ChurchDomainContext;
use App\Support\ChurchPermissionResolver;
use App\Support\ChurchPortalResolver;
use App\Support\ChurchTerminology;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function __construct(
        private ChurchTerminology $terminology,
        private ChurchBrandingResolver $brandingResolver,
        private ChurchPortalResolver $portalResolver,
    ) {}

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $role = $user?->role?->value ?? (string) $user?->role;
        $domainContext = app(ChurchDomainContext::class);
        $currentChurch = $domainContext->church();
        // Only SYSTEM is a global administrator; everybody else (community
        // leadership included) acts on its own church and the branches below it.
        $isGlobalAdministrator = $user?->role === UserRole::SYSTEM;
        $canReachCurrentChurch = $currentChurch !== null
            && app(ChurchAccess::class)->canReachChurch($user, $currentChurch->id);
        $isForeignChurch = $currentChurch !== null
            && $user !== null
            && ! $isGlobalAdministrator
            && ! $canReachCurrentChurch;
        $isCommunityDashboard = $role === 'superadmin'
            && $currentChurch === null
            && $domainContext->isMainDomain();
        $isUnassignedChurchDashboard = $currentChurch === null
            && $user?->profile?->church_id !== null
            && blank($user->church?->domain)
            && $request->is('dashboard', 'dashboard/*');
        $isOwnChurch = $canReachCurrentChurch || $isUnassignedChurchDashboard;
        $classroomChurchId = $currentChurch?->id ?? $user?->profile?->church_id ?? $user?->church?->id;
        $hasAccessibleClassrooms = $user !== null && Classroom::query()
            ->where('portal_enabled', true)
            ->where(function ($query) use ($user): void {
                $query->where('teacher_id', $user->id)
                    ->orWhereHas('members', fn ($members) => $members->whereKey($user->id));

                if ($user->role === UserRole::SYSTEM) {
                    $query->orWhereNotNull('id');
                } elseif (in_array($user->role, [UserRole::LEADER, UserRole::CHURCH_LEADER], true)) {
                    $query->orWhereIn('church_id', app(ChurchAccess::class)->scopeChurchIds($user));
                }
            })
            ->exists();
        $hasNetworkConnections = $currentChurch !== null && Network::query()
            ->where(function ($query) use ($currentChurch): void {
                $query->where('parent_church_id', $currentChurch->id)
                    ->orWhere('child_church_id', $currentChurch->id);
            })
            ->exists();

        $branding = [
            'brand_name' => config('app.name'),
            'tagline' => '',
            'banner_title' => '',
            'banner_subtitle' => '',
            'primary_color' => '#2f6e79',
            'secondary_color' => '#5f7d95',
            'accent_color' => '#c88b4a',
            'surface_color' => '#f4f7fb',
            'font_family' => 'Manrope, ui-sans-serif',
            'logo_path' => '',
            'icon_path' => '',
            'logo_url' => '',
            'icon_name' => 'Sparkles',
            'contact_email' => '',
            'contact_phone' => '',
            'contact_whatsapp' => '',
            'address' => '',
            'latitude' => null,
            'longitude' => null,
            'map_embed' => '',
            'weekly_schedule' => [],
            'social_links' => [],
        ];
        $setting = null;

        $brandingChurch = $currentChurch ?? ($domainContext->isMainDomain() ? null : $user?->church);

        if ($brandingChurch) {
            $addressModel = $brandingChurch->address?->first();
            $setting = Setting::query()->where('church_id', $brandingChurch->id)->first();
            $savedBranding = $setting?->options['branding'] ?? [];

            if (is_array($savedBranding)) {
                $branding = array_merge($branding, $savedBranding);
            }
            // The banner should default to the church identity, not the generic
            // platform name, when no custom branding text was saved.
            if (blank($branding['brand_name']) || $branding['brand_name'] === config('app.name')) {
                $branding['brand_name'] = $brandingChurch->name;
            }
            $branding['address'] = $addressModel?->to_string ?? $branding['address'];
            $branding['latitude'] = $addressModel?->latitude ?? $branding['latitude'];
            $branding['longitude'] = $addressModel?->longitude ?? $branding['longitude'];

            if (blank($branding['map_embed'])) {
                if (is_numeric($branding['latitude']) && is_numeric($branding['longitude'])) {
                    $delta = 0.01;
                    $branding['map_embed'] = 'https://www.openstreetmap.org/export/embed.html?'.http_build_query([
                        'bbox' => implode(',', [(float) $branding['longitude'] - $delta, (float) $branding['latitude'] - $delta, (float) $branding['longitude'] + $delta, (float) $branding['latitude'] + $delta]),
                        'layer' => 'mapnik',
                        'marker' => $branding['latitude'].','.$branding['longitude'],
                    ]);
                } elseif (filled($branding['address'])) {
                    $branding['map_embed'] = 'https://maps.google.com/maps?'.http_build_query([
                        'q' => (string) $branding['address'],
                        'output' => 'embed',
                    ]);
                }
            }
        }

        $branding = array_merge($branding, $this->brandingResolver->sharedLogo($brandingChurch));

        $permissionChurchId = $currentChurch?->id ?? ($isUnassignedChurchDashboard ? $user?->profile?->church_id : ChurchAccess::homeChurchId($user));
        $grants = $user !== null
            ? app(ChurchPermissionResolver::class)->permissionsFor($user, $permissionChurchId)
            : [];
        $hasGrant = static fn (ChurchPermission $perm): bool => in_array($perm->value, $grants, true);
        $hasAnyGrant = static fn (array $perms): bool => collect($perms)->contains(static fn (ChurchPermission $p): bool => in_array($p->value, $grants, true));

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'portalUrl' => rtrim((string) config('app.url'), '/'),
            'locale' => app()->getLocale(),
            'auth' => [
                'user' => $user,
                'notifications' => $user?->unreadNotifications()
                    ->latest()
                    ->limit(5)
                    ->get()
                    ->map(fn ($notification) => [
                        'id' => $notification->id,
                        'type' => $notification->data['type'] ?? null,
                        'child_name' => $notification->data['child_name'] ?? null,
                        'classroom_name' => $notification->data['classroom_name'] ?? null,
                        'pickup_name' => $notification->data['pickup_name'] ?? null,
                        'pickup_phone' => $notification->data['pickup_phone'] ?? null,
                        'order_number' => $notification->data['order_number'] ?? null,
                        'customer_name' => $notification->data['customer_name'] ?? null,
                        'total_amount' => $notification->data['total_amount'] ?? null,
                        'created_at' => $notification->created_at,
                    ]) ?? [],
            ],
            'churchContext' => [
                'isMainDomain' => $domainContext->isMainDomain(),
                'hasPaymentMethod' => $currentChurch
                    ? TreasurySetting::query()
                        ->where('church_id', $currentChurch->id)
                        ->where('accepts_contributions', true)
                        ->get()
                        ->contains(fn ($ts): bool => filled($ts->pix_key) || filled($ts->bank_account))
                    : false,
                'hasActiveStore' => $currentChurch
                    ? StoreProduct::query()
                        ->where('church_id', $currentChurch->id)
                        ->where('is_active', true)
                        ->exists()
                    : false,
                'hasOnlinePaymentGateway' => $currentChurch
                    ? ChurchPaymentGateway::query()
                        ->where('church_id', $currentChurch->id)
                        ->where('is_active', true)
                        ->exists()
                    : false,
                'church' => $currentChurch ? [
                    'id' => $currentChurch->id,
                    'name' => $currentChurch->name,
                    'slug' => $currentChurch->slug,
                    'domain' => $currentChurch->domain,
                    'community' => $currentChurch->community,
                ] : null,
                'userChurch' => $user?->church ? [
                    'id' => $user->church->id,
                    'name' => $user->church->name,
                    'domain' => $user->church->domain,
                    'url' => $domainContext->churchUrl($user->church),
                ] : null,
                'isForeignChurch' => $isForeignChurch,
            ],
            'activeLiveStream' => $currentChurch
                ? LiveStream::query()
                    ->where('church_id', $currentChurch->id)
                    ->publiclyVisible()
                    ->where('status', LiveStreamStatus::LIVE)
                    ->where('active_slot', 1)
                    ->first(['id', 'name', 'started_at'])
                    ?->only(['id', 'name', 'started_at'])
                : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'branding' => $branding,
            'portal' => $this->portalResolver->resolve($brandingChurch),
            'publicTemplates' => array_merge([
                'home' => 'classic',
                'posts_index' => 'classic',
                'posts_show' => 'classic',
                'events_index' => 'classic',
                'events_show' => 'classic',
                'form' => 'classic',
                'library' => 'classic',
                'gallery' => 'classic',
            ], is_array($setting?->options['templates'] ?? null) ? $setting->options['templates'] : []),
            'terminology' => $this->terminology->resolved(
                is_array($setting?->options['terminology'] ?? null)
                    ? $setting->options['terminology']
                    : [],
            ),
            'pwa' => [
                'publicKey' => config('services.webpush.public_key'),
            ],
            'integrations' => [
                'evolutionConfigured' => EvolutionGoClient::isConfigured(),
                'metaConfigured' => app(MetaGraphClient::class)->isConfigured(),
                'aiConfigured' => app(DashboardAiAssistant::class)->isConfigured(),
                'whatsappInstances' => $this->resolveAccessibleWhatsappInstances($request, $currentChurch?->id, $isGlobalAdministrator, $hasAnyGrant([
                    ChurchPermission::WHATSAPP_VIEW,
                    ChurchPermission::WHATSAPP_MANAGE,
                ])),
            ],
            'permissions' => [
                'grants' => $grants,
                'accessDashboard' => (($isGlobalAdministrator || $isOwnChurch)
                    && $hasGrant(ChurchPermission::DASHBOARD_ACCESS))
                    || $isCommunityDashboard,
                'manageBranding' => ($currentChurch !== null || $isUnassignedChurchDashboard)
                    && ($isGlobalAdministrator || $isOwnChurch)
                    && $hasAnyGrant([
                        ChurchPermission::SETTINGS_VIEW,
                        ChurchPermission::SETTINGS_IDENTITY_EDIT,
                        ChurchPermission::SETTINGS_DOMAIN_EDIT,
                        ChurchPermission::SETTINGS_STORAGE_EDIT,
                        ChurchPermission::SETTINGS_TEMPLATES_EDIT,
                    ]),
                'settingsSections' => [
                    'identity' => $hasGrant(ChurchPermission::SETTINGS_IDENTITY_EDIT),
                    'domain' => $hasGrant(ChurchPermission::SETTINGS_DOMAIN_EDIT),
                    'storage' => $hasGrant(ChurchPermission::SETTINGS_STORAGE_EDIT),
                    'templates' => $hasGrant(ChurchPermission::SETTINGS_TEMPLATES_EDIT),
                ],
                'managePosts' => ($isGlobalAdministrator || $isOwnChurch)
                    && $hasAnyGrant([
                        ChurchPermission::POSTS_VIEW,
                        ChurchPermission::POSTS_CREATE,
                        ChurchPermission::POSTS_EDIT,
                        ChurchPermission::POSTS_DELETE,
                    ]),
                'manageEvents' => ($isGlobalAdministrator || $isOwnChurch)
                    && $hasAnyGrant([
                        ChurchPermission::EVENTS_VIEW,
                        ChurchPermission::EVENTS_CREATE,
                        ChurchPermission::EVENTS_EDIT,
                        ChurchPermission::EVENTS_DELETE,
                    ]),
                'manageMedia' => ($isGlobalAdministrator || $isOwnChurch)
                    && $hasAnyGrant([
                        ChurchPermission::MEDIA_VIEW,
                        ChurchPermission::MEDIA_CREATE,
                        ChurchPermission::MEDIA_EDIT,
                        ChurchPermission::MEDIA_DELETE,
                    ]),
                'manageLibrary' => ($isGlobalAdministrator || $isOwnChurch)
                    && $hasGrant(ChurchPermission::LIBRARY_MANAGE),
                'manageClassrooms' => ($isGlobalAdministrator || $isOwnChurch)
                    && $hasAnyGrant([
                        ChurchPermission::CLASSROOMS_VIEW,
                        ChurchPermission::CLASSROOMS_CREATE,
                        ChurchPermission::CLASSROOMS_EDIT,
                        ChurchPermission::CLASSROOMS_DELETE,
                    ]),
                'manageLiveStreams' => ($isGlobalAdministrator || $isOwnChurch)
                    && $hasGrant(ChurchPermission::LIVE_STREAMS_MANAGE),
                'manageRoles' => ($currentChurch !== null || $isUnassignedChurchDashboard)
                    && ($isGlobalAdministrator || $isOwnChurch)
                    && $hasGrant(ChurchPermission::ROLES_MANAGE),
                'manageUsers' => ($isGlobalAdministrator || $isOwnChurch)
                    && $hasAnyGrant([
                        ChurchPermission::USERS_VIEW,
                        ChurchPermission::USERS_MANAGE,
                    ]),
            ],
            'classrooms' => [
                'hasAccess' => $hasAccessibleClassrooms,
                'hasKids' => $classroomChurchId
                    ? Classroom::query()->where('church_id', $classroomChurchId)->where('is_kids', true)->exists()
                    : false,
            ],
            'network' => [
                'hasConnections' => $hasNetworkConnections,
            ],
            'separateKidsMinistry' => (bool) data_get(
                Setting::query()->where('church_id', $classroomChurchId)->value('options'),
                'classrooms.separate_kids_ministry',
                true,
            ),
        ];
    }

    /**
     * Return minimal public metadata for WhatsApp instances the user can open
     * from the dashboard assistant when clicking a phone number.
     *
     * @return list<array{id: string, label: string, status: string}>
     */
    private function resolveAccessibleWhatsappInstances(Request $request, ?string $churchId, bool $isSystem, bool $canViewWhatsapp): array
    {
        $user = $request->user();
        if (! $user || ! EvolutionGoClient::isConfigured()) {
            return [];
        }

        $isPortalScope = $churchId === null;
        if ($isPortalScope ? ! $isSystem : ! $canViewWhatsapp) {
            return [];
        }

        $canManage = $isPortalScope
            ? $isSystem
            : app(ChurchAccess::class)->hasPermission($user, $churchId, ChurchPermission::WHATSAPP_MANAGE);

        return WhatsappInstance::query()
            ->when(
                $churchId !== null,
                fn ($query) => $query->where('church_id', $churchId),
                fn ($query) => $query->whereNull('church_id'),
            )
            ->orderBy('created_at')
            ->get(['id', 'label', 'instance_name', 'status', 'allowed_roles'])
            ->filter(fn (WhatsappInstance $instance): bool => $canManage || $instance->allowsUser($user))
            ->map(fn (WhatsappInstance $instance): array => [
                'id' => $instance->id,
                'label' => $instance->label ?: $instance->instance_name,
                'status' => $instance->status,
            ])
            ->values()
            ->all();
    }
}
