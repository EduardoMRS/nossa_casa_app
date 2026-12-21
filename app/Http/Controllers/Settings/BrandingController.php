<?php

namespace App\Http\Controllers\Settings;

use App\Enums\ChurchPermission;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateChurchSettingsRequest;
use App\Jobs\MigrateChurchStorageJob;
use App\Models\Church;
use App\Models\Setting;
use App\Services\AddressGeocoder;
use App\Services\ChurchNetworkSettingsData;
use App\Support\ChurchBrandingResolver;
use App\Support\ChurchDomainContext;
use App\Support\ChurchPortalResolver;
use App\Support\ChurchStorageManager;
use App\Support\ChurchTerminology;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BrandingController extends Controller
{
    public function __construct(
        private ChurchTerminology $terminology,
        private ChurchBrandingResolver $brandingResolver,
        private ChurchPortalResolver $portalResolver,
        private ChurchDomainContext $domainContext,
        private ChurchNetworkSettingsData $networkSettings,
        private AddressGeocoder $addressGeocoder,
        private ChurchStorageManager $storageManager,
    ) {}

    public function edit(Request $request): Response
    {
        $church = $this->churchForRequest($request);
        if ($church === null) {
            abort(403);
        }

        $setting = Setting::query()->where('church_id', $church->id)->first();
        $branding = $setting?->options['branding'] ?? [];
        $templates = $setting?->options['templates'] ?? [];
        $savedTerminology = $setting?->options['terminology'] ?? [];
        $currentHost = ChurchDomainContext::normalizeDomain($request->getHost());
        $defaultDomain = $church->domain ?: (
            $currentHost === app(ChurchDomainContext::class)->mainHost()
                ? $church->slug.'.'.$currentHost
                : $currentHost
        );
        if (is_array($branding) && ! empty($branding['logo_path'])) {
            $branding['logo_url'] = genUrl($branding['logo_path']);
        } else {
            $branding = array_merge(
                is_array($branding) ? $branding : [],
                $this->brandingResolver->sharedLogo($church),
            );
        }
        $address = $church->address()->first();
        $mailSetting = $church->mailSetting()->first();
        $storageSetting = $church->storageSetting()->first();
        $storageResolved = $this->storageManager->resolveFor($church);

        return Inertia::render('Admin/Branding', [
            'branding' => array_merge(
                $this->defaultBranding(),
                is_array($branding) ? $branding : [],
                [
                    'domain' => $defaultDomain,
                    'address' => [
                        'country' => (string) ($address?->country ?? ''),
                        'state' => (string) ($address?->state ?? ''),
                        'city' => (string) ($address?->city ?? ''),
                        'neighborhood' => (string) ($address?->neighborhood ?? ''),
                        'street' => (string) ($address?->street ?? ''),
                        'number' => (string) ($address?->number ?? ''),
                        'complement' => (string) ($address?->complement ?? ''),
                        'zipcode' => (string) ($address?->zipcode ?? ''),
                        'latitude' => $address?->latitude,
                        'longitude' => $address?->longitude,
                    ],
                ],
            ),
            'templates' => array_merge($this->defaultTemplates(), is_array($templates) ? $templates : []),
            'terminology' => $this->terminology->selections(is_array($savedTerminology) ? $savedTerminology : []),
            'terminologyOptions' => $this->terminology->options(),
            'currency' => is_string($setting?->options['currency'] ?? null)
                ? $setting->options['currency']
                : 'BRL',
            'defaultLocale' => (string) ($setting?->options['default_locale']
                ?? $church->community?->default_locale
                ?? config('app.locale')),
            'mainDomain' => $this->domainContext->mainHost(),
            'networkSettings' => $this->networkSettings->forChurch($church),
            'mailSettings' => [
                'enabled' => $mailSetting?->enabled ?? false,
                'allow_branches' => $mailSetting?->allow_branches ?? false,
                'host' => $mailSetting?->host ?? '',
                'port' => $mailSetting?->port ?? '587',
                'scheme' => $mailSetting?->scheme ?? 'tls',
                'username' => $mailSetting?->username ?? '',
                'from_address' => $mailSetting?->from_address ?? '',
                'from_name' => $mailSetting?->from_name ?? $church->name,
                'has_password' => filled($mailSetting?->password),
            ],
            'storageSettings' => [
                'enabled' => $storageSetting?->enabled ?? false,
                'allow_branches' => $storageSetting?->allow_branches ?? false,
                'driver' => $storageSetting?->driver ?? 'default',
                'config' => $storageSetting?->publicConfig() ?? [],
                'is_inherited' => $storageResolved ? $storageResolved['is_inherited'] : false,
                'source_church_name' => $storageResolved && $storageResolved['is_inherited']
                    ? $storageResolved['source_church']?->name
                    : null,
                'quota' => $this->storageManager->quotaSummary($church),
            ],
            'portal' => $this->portalResolver->resolve($church),
            'registrationProof' => $this->registrationProofData($church),
        ]);
    }

    public function registrationProof(Request $request): BinaryFileResponse
    {
        $church = $this->churchForRequest($request);
        abort_unless($church, 403);
        $setting = Setting::query()->where('church_id', $church->id)->first();
        $proof = $setting?->options['registration_proof'] ?? null;

        abort_unless(is_array($proof) && is_string($proof['path'] ?? null), 404);
        abort_unless(Storage::disk('local')->exists($proof['path']), 404);

        return response()->file(Storage::disk('local')->path($proof['path']), [
            'Content-Type' => $proof['mime'] ?? 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.basename((string) ($proof['name'] ?? 'registration-proof')).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array{name: string, url: string}|null */
    private function registrationProofData(Church $church): ?array
    {
        $proof = Setting::query()->where('church_id', $church->id)->first()?->options['registration_proof'] ?? null;

        return is_array($proof) && is_string($proof['name'] ?? null)
            ? ['name' => $proof['name'], 'url' => route('admin.branding.registrationProof')]
            : null;
    }

    public function network(Request $request): Response
    {
        $church = $this->churchForRequest($request);
        abort_unless($church, 403);

        return Inertia::render('Admin/ChurchNetwork', [
            'network' => $this->networkSettings->forChurch($church),
        ]);
    }

    public function update(UpdateChurchSettingsRequest $request): RedirectResponse
    {
        $church = $this->churchForRequest($request);
        abort_unless($church, 403);

        $actor = $request->user();
        $canEditIdentity = $this->churchAccess()->hasPermission($actor, $church->id, ChurchPermission::SETTINGS_IDENTITY_EDIT);
        $canEditDomain = $this->churchAccess()->hasPermission($actor, $church->id, ChurchPermission::SETTINGS_DOMAIN_EDIT);
        $canEditStorage = $this->churchAccess()->hasPermission($actor, $church->id, ChurchPermission::SETTINGS_STORAGE_EDIT);
        $canEditTemplates = $this->churchAccess()->hasPermission($actor, $church->id, ChurchPermission::SETTINGS_TEMPLATES_EDIT);

        abort_unless($canEditIdentity || $canEditDomain || $canEditStorage || $canEditTemplates, 403);

        $validated = $request->validated();
        $domain = Arr::pull($validated, 'domain');
        $portal = Arr::pull($validated, 'portal');
        $templates = Arr::pull($validated, 'templates', []);
        $terminology = Arr::pull($validated, 'terminology', []);
        $currency = Arr::pull($validated, 'currency');
        $defaultLocale = Arr::pull($validated, 'default_locale');
        $mail = Arr::pull($validated, 'mail');
        $storage = Arr::pull($validated, 'storage');
        $address = Arr::pull($validated, 'address', []);
        $removeLogo = (bool) Arr::pull($validated, 'remove_logo', false);
        Arr::forget($validated, 'logo');
        $submittedMapEmbed = $this->sanitizeMapEmbed($validated['map_embed'] ?? null);
        Arr::forget($validated, 'map_embed');
        $validated['weekly_schedule'] = $validated['weekly_schedule'] ?? [];

        $setting = Setting::query()->firstOrCreate(
            ['church_id' => $church->id],
            ['options' => []],
        );

        $options = is_array($setting->options) ? $setting->options : [];
        $currentBranding = array_merge(
            $this->defaultBranding(),
            is_array($options['branding'] ?? null) ? $options['branding'] : [],
        );
        Arr::forget($currentBranding, [
            'contact_website',
            // Remove legacy location data that used to live inside branding JSON.
            'address',
            'latitude',
            'longitude',
        ]);

        if ($canEditIdentity) {
            if ($removeLogo) {
                $this->deleteStoredLogo($currentBranding['logo_path'] ?? null);
                $validated['logo_path'] = '';
                $validated['logo_url'] = '';
            }

            if ($request->hasFile('logo')) {
                $logoPath = $request->file('logo')->store("church/{$church->id}/branding", (string) config('media.disk'));
                $this->deleteStoredLogo($currentBranding['logo_path'] ?? null);
                $validated['logo_path'] = $logoPath;
                $validated['logo_url'] = genUrl($logoPath);
            }

            $options['branding'] = array_merge($currentBranding, $validated);
            $options['currency'] = $currency ?? $options['currency'] ?? 'BRL';
            if (is_string($defaultLocale) && $defaultLocale !== '') {
                $options['default_locale'] = $defaultLocale;
            }
        }

        if ($canEditTemplates) {
            $options['templates'] = array_merge($this->defaultTemplates(), $templates);
            if (is_array($portal)) {
                if (isset($portal['custom_css'])) {
                    $portal['custom_css'] = strip_tags((string) $portal['custom_css']);
                }
                $options['portal'] = $this->portalResolver->mergeWithDefaults($portal);
            }
            $options['terminology'] = $this->terminology->selections($terminology);
            $options['terminology_source'] = 'church';
        }

        if ($canEditIdentity) {
            $addressData = array_merge(
                $this->defaultAddress(),
                is_array($address) ? $address : [],
            );

            $coordinates = ['latitude' => null, 'longitude' => null];
            $addressString = '';

            if (collect($addressData)->contains(fn (mixed $value): bool => filled($value))) {
                $existingAddress = $church->address()->first();
                $addressChanged = $existingAddress === null || collect(['country', 'state', 'city', 'neighborhood', 'street', 'number', 'zipcode'])
                    ->contains(fn (string $field): bool => (string) ($existingAddress->{$field} ?? '') !== (string) ($addressData[$field] ?? ''));

                if ((blank($addressData['latitude'] ?? null) || blank($addressData['longitude'] ?? null)) || ($addressChanged && (float) ($addressData['latitude'] ?? 0) === (float) ($existingAddress?->latitude ?? 0) && (float) ($addressData['longitude'] ?? 0) === (float) ($existingAddress?->longitude ?? 0))) {
                    $geocoded = $this->addressGeocoder->coordinates($addressData);
                    if ($geocoded !== null) {
                        $addressData = array_merge($addressData, $geocoded);
                    }
                }

                $addressModel = $existingAddress ?? $church->address()->make();
                $addressModel->fill($addressData);
                $addressModel->save();

                $coordinates = [
                    'latitude' => $addressModel->latitude,
                    'longitude' => $addressModel->longitude,
                ];
                $addressString = $addressModel->to_string;
            } else {
                $church->address()->delete();
            }

            // Map embed resolution:
            // - If user submitted a custom embed (e.g. Google Maps), use it.
            // - If user explicitly cleared the field (empty string) or no custom embed exists,
            //   generate the automatic free embed (OSM from coordinates, or free address query embed).
            $existingEmbed = (string) ($currentBranding['map_embed'] ?? '');
            $mapEmbedSubmitted = $request->exists('map_embed');

            if ($submittedMapEmbed !== '') {
                $options['branding']['map_embed'] = $submittedMapEmbed;
            } elseif (! $mapEmbedSubmitted && $existingEmbed !== '' && ! $this->isOpenStreetMapEmbed($existingEmbed)) {
                $options['branding']['map_embed'] = $existingEmbed;
            } else {
                $osmEmbed = $this->buildOpenStreetMapEmbed(
                    $coordinates['latitude'],
                    $coordinates['longitude'],
                );
                $options['branding']['map_embed'] = $osmEmbed !== ''
                    ? $osmEmbed
                    : $this->buildFreeQueryMapEmbed($addressString);
            }
        }

        if ($canEditDomain) {
            $church->update(['domain' => $domain]);
        }
        $setting->update(['options' => $options]);

        if ($canEditDomain && is_array($mail)) {
            $mailSetting = $church->mailSetting()->firstOrNew();
            $mailSetting->fill(Arr::except($mail, ['password']));

            if (filled($mail['password'] ?? null)) {
                $mailSetting->password = $mail['password'];
            }

            $mailSetting->save();
        }

        if ($canEditStorage && is_array($storage)) {
            $existingStorage = $church->storageSetting()->first();
            $oldDriver = $existingStorage && $existingStorage->enabled ? $existingStorage->driver : 'default';

            $storageSetting = $existingStorage ?? $church->storageSetting()->make();
            $newEnabled = (bool) ($storage['enabled'] ?? false);
            $newDriver = $newEnabled ? (string) ($storage['driver'] ?? 'default') : 'default';

            $storageSetting->fill([
                'enabled' => $newEnabled,
                'allow_branches' => (bool) ($storage['allow_branches'] ?? false),
                'driver' => (string) ($storage['driver'] ?? 'default'),
            ]);

            $incomingConfig = (array) ($storage['config'] ?? []);
            $existingConfig = (array) ($storageSetting->config ?? []);

            // Preserve existing secrets when incoming value is empty/absent
            $secretKeys = ['secret', 'password', 'private_key', 'client_secret', 'refresh_token'];
            foreach ($secretKeys as $key) {
                if (blank($incomingConfig[$key] ?? null) && filled($existingConfig[$key] ?? null)) {
                    $incomingConfig[$key] = $existingConfig[$key];
                }
            }

            $storageSetting->config = array_filter($incomingConfig, fn (mixed $v): bool => $v !== null && $v !== '');
            $storageSetting->save();

            // Trigger file migration if storage driver changed
            if ($oldDriver !== $newDriver) {
                MigrateChurchStorageJob::dispatch($church->id, $oldDriver);
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('common.notifications.church_settings_updated')]);

        return back();
    }

    public function testStorage(Request $request): JsonResponse
    {
        $church = $this->churchForRequest($request);
        abort_unless($church, 403);

        $validated = $request->validate([
            'driver' => ['required', 'in:default,s3,ftp,sftp,google_drive,onedrive'],
            'config' => ['nullable', 'array'],
            'config.key' => ['nullable', 'string'],
            'config.secret' => ['nullable', 'string'],
            'config.region' => ['nullable', 'string'],
            'config.bucket' => ['nullable', 'string'],
            'config.endpoint' => ['nullable', 'string'],
            'config.url' => ['nullable', 'string'],
            'config.root' => ['nullable', 'string'],
            'config.use_path_style_endpoint' => ['nullable', 'boolean'],
            'config.host' => ['nullable', 'string'],
            'config.port' => ['nullable', 'integer'],
            'config.username' => ['nullable', 'string'],
            'config.password' => ['nullable', 'string'],
            'config.passive' => ['nullable', 'boolean'],
            'config.ssl' => ['nullable', 'boolean'],
            'config.private_key' => ['nullable', 'string'],
            'config.client_id' => ['nullable', 'string'],
            'config.client_secret' => ['nullable', 'string'],
            'config.refresh_token' => ['nullable', 'string'],
            'config.tenant_id' => ['nullable', 'string'],
            'config.folder_id' => ['nullable', 'string'],
        ]);

        $driver = (string) $validated['driver'];
        $incomingConfig = (array) ($validated['config'] ?? []);

        // When a secret field is omitted/blank, fall back to the saved value
        // so the user does not have to re-enter credentials just to test.
        $existing = $church->storageSetting()?->first();
        $existingConfig = (array) ($existing?->config ?? []);
        $secretKeys = ['secret', 'password', 'private_key', 'client_secret', 'refresh_token'];
        foreach ($secretKeys as $key) {
            if (blank($incomingConfig[$key] ?? null) && filled($existingConfig[$key] ?? null)) {
                $incomingConfig[$key] = $existingConfig[$key];
            }
        }

        $result = $this->storageManager->testConnection($driver, $incomingConfig);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultBranding(): array
    {
        return [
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
            'logo_url' => '',
            'icon_path' => '',
            'icon_name' => 'Sparkles',
            'contact_email' => '',
            'contact_phone' => '',
            'contact_whatsapp' => '',
            'map_embed' => '',
            'weekly_schedule' => [],
            'social_links' => [],
        ];
    }

    /**
     * @return array{
     *     country: string,
     *     state: string,
     *     city: string,
     *     neighborhood: string,
     *     street: string,
     *     number: string,
     *     complement: string,
     *     zipcode: string,
     *     latitude: float|null,
     *     longitude: float|null
     * }
     */
    private function defaultAddress(): array
    {
        return [
            'country' => '',
            'state' => '',
            'city' => '',
            'neighborhood' => '',
            'street' => '',
            'number' => '',
            'complement' => '',
            'zipcode' => '',
            'latitude' => null,
            'longitude' => null,
        ];
    }

    /** @return array<string, string> */
    private function defaultTemplates(): array
    {
        return [
            'home' => 'classic',
            'posts_index' => 'classic',
            'posts_show' => 'classic',
            'events_index' => 'classic',
            'events_show' => 'classic',
            'form' => 'classic',
            'library' => 'classic',
            'gallery' => 'classic',
        ];
    }

    private function deleteStoredLogo(mixed $logoPath): void
    {
        if (is_string($logoPath) && $logoPath !== '') {
            Storage::disk((string) config('media.disk'))->delete($logoPath);
        }
    }

    private function isOpenStreetMapEmbed(string $mapEmbed): bool
    {
        $host = mb_strtolower((string) parse_url($mapEmbed, PHP_URL_HOST));

        return $host === 'openstreetmap.org' || str_ends_with($host, '.openstreetmap.org');
    }

    /**
     * Build an OpenStreetMap embed URL from coordinates, or an empty string
     * when the location is unknown.
     */
    private function buildOpenStreetMapEmbed(mixed $latitude, mixed $longitude): string
    {
        $lat = filter_var($latitude, FILTER_VALIDATE_FLOAT);
        $lon = filter_var($longitude, FILTER_VALIDATE_FLOAT);

        if ($lat === false || $lon === false) {
            return '';
        }

        $delta = 0.01;
        $bbox = implode(',', [
            $lon - $delta,
            $lat - $delta,
            $lon + $delta,
            $lat + $delta,
        ]);

        return 'https://www.openstreetmap.org/export/embed.html?'.http_build_query([
            'bbox' => $bbox,
            'layer' => 'mapnik',
            'marker' => $lat.','.$lon,
        ]);
    }

    private function buildFreeQueryMapEmbed(string $addressString): string
    {
        if (trim($addressString) === '') {
            return '';
        }

        return 'https://maps.google.com/maps?'.http_build_query([
            'q' => $addressString,
            'output' => 'embed',
        ]);
    }

    private function sanitizeMapEmbed(?string $mapEmbed): string
    {
        if (! $mapEmbed) {
            return '';
        }

        $mapUrl = trim($mapEmbed);

        if (str_contains($mapUrl, '<iframe')) {
            preg_match('/\bsrc=["\']([^"\']+)["\']/i', $mapUrl, $matches);
            $mapUrl = html_entity_decode($matches[1] ?? '');
        }

        $host = mb_strtolower((string) parse_url($mapUrl, PHP_URL_HOST));
        $scheme = mb_strtolower((string) parse_url($mapUrl, PHP_URL_SCHEME));
        $allowedHosts = ['google.com', 'googleusercontent.com', 'openstreetmap.org'];
        $isAllowedHost = collect($allowedHosts)->contains(
            fn (string $allowedHost): bool => $host === $allowedHost || str_ends_with($host, '.'.$allowedHost),
        );

        if ($scheme !== 'https' || ! $isAllowedHost) {
            throw ValidationException::withMessages([
                'map_embed' => __('church.map_embed_secure_required'),
            ]);
        }

        // Normalize standard Google Maps share URLs into embeddable URLs when needed.
        if (($host === 'google.com' || str_ends_with($host, '.google.com')) && ! str_contains($mapUrl, '/embed') && ! str_contains($mapUrl, 'output=embed')) {
            $path = (string) parse_url($mapUrl, PHP_URL_PATH);
            $query = (string) parse_url($mapUrl, PHP_URL_QUERY);
            parse_str($query, $queryParams);

            if (filled($queryParams['q'] ?? null)) {
                return 'https://maps.google.com/maps?'.http_build_query([
                    'q' => (string) $queryParams['q'],
                    'output' => 'embed',
                ]);
            }

            if (preg_match('#/maps/place/([^/]+)#', $path, $placeMatch)) {
                return 'https://maps.google.com/maps?'.http_build_query([
                    'q' => urldecode(str_replace('+', ' ', $placeMatch[1])),
                    'output' => 'embed',
                ]);
            }
        }

        return $mapUrl;
    }

    private function churchForRequest(Request $request): ?Church
    {
        $church = $this->domainContext->church();

        if ($church || $request->user()?->role === UserRole::SYSTEM) {
            return $church;
        }

        $userChurch = $request->user()?->church;

        return $this->domainContext->isMainDomain() && blank($userChurch?->domain)
            ? $userChurch
            : null;
    }
}
