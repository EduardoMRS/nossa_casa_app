<?php

use App\Enums\CategoryType;
use App\Enums\UserRole;
use App\Http\Controllers\Admin\AdminWorkspaceController;
use App\Http\Controllers\Admin\ChurchRoleController;
use App\Http\Controllers\Admin\ClassroomContentController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\DashboardAssistantController;
use App\Http\Controllers\Admin\EventContentController;
use App\Http\Controllers\Admin\EvolutionManagerProxyController;
use App\Http\Controllers\Admin\EventRegistrationController;
use App\Http\Controllers\Admin\GroupController;
use App\Http\Controllers\Admin\LibraryVerseController;
use App\Http\Controllers\Admin\LiveStreamControlController;
use App\Http\Controllers\Admin\PaymentGatewayController;
use App\Http\Controllers\Admin\SocialIntegrationController;
use App\Http\Controllers\Admin\StopLiveStreamController;
use App\Http\Controllers\Admin\StoreProductController;
use App\Http\Controllers\BrandingAssetController;
use App\Http\Controllers\ChurchOnboardingController;
use App\Http\Controllers\ClassroomActivitySubmissionController;
use App\Http\Controllers\ClassroomController;
use App\Http\Controllers\ClassroomDiscussionController;
use App\Http\Controllers\ClassroomMaterialDownloadController;
use App\Http\Controllers\ClassroomPortalController;
use App\Http\Controllers\ContentEmbedController;
use App\Http\Controllers\DiscoveryController;
use App\Http\Controllers\EventPrivateAreaController;
use App\Http\Controllers\GroupPortalController;
use App\Http\Controllers\KidsCheckinController;
use App\Http\Controllers\WhatsappInboxController;
use App\Http\Controllers\PortalCommunityController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PublicChurchNetworkController;
use App\Http\Controllers\PublicGalleryController;
use App\Http\Controllers\PublicLibraryController;
use App\Http\Controllers\PublicLiveStreamController;
use App\Http\Controllers\PublicPostController;
use App\Http\Controllers\PublicStoreController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\SearchIndexController;
use App\Http\Controllers\Settings\BrandingController;
use App\Http\Controllers\TreasuryController;
use App\Models\Category;
use App\Models\Church;
use App\Models\Community;
use App\Models\Event;
use App\Models\Form;
use App\Models\LiveStream;
use App\Models\Media;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use App\Queries\EventQuery;
use App\Queries\PostQuery;
use App\Services\DashboardInsights;
use App\Support\ChurchDomainContext;
use App\Support\ContentEmbedRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;

$isWayfinderGeneration = in_array('wayfinder:generate', $_SERVER['argv'] ?? [], true);

Route::get('/.well-known/nossa-casa.json', DiscoveryController::class)
    ->middleware('throttle:discovery')
    ->name('discovery');
Route::get('/.well-known/ai-catalog.json', fn () => response()->json([], 404));
Route::get('/llms.txt', fn () => response('', 404));

if (! function_exists('categoriesForChurchAndType')) {
    function categoriesForChurchAndType(Request $request, string $type, bool $localized = false): Collection
    {
        $churchId = app(ChurchDomainContext::class)->churchId() ?? $request->user()?->church?->id;

        if (! $churchId) {
            return collect();
        }

        $categories = Category::query()
            ->where('church_id', $churchId)
            ->where('type', $type)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'type']);

        return $localized
            ? $categories->each->localize()
            : $categories->each->makeHidden('translations');
    }
}

if (! function_exists('preferredAppLocale')) {
    function preferredAppLocale(Request $request): string
    {
        return mb_strtolower(explode('-', str_replace('_', '-', $request->getPreferredLanguage(config('app.locales', ['en'])) ?: config('app.locale')))[0]);
    }
}

if (! function_exists('safeReturnUrl')) {
    function safeReturnUrl(Request $request, string $fallback): string
    {
        $returnUrl = $request->query('return_to');

        return is_string($returnUrl) && str_starts_with($returnUrl, '/') && ! str_starts_with($returnUrl, '//')
            ? $returnUrl
            : $fallback;
    }
}

Route::get('/', function (Request $request) {
    $path = '/'.preferredAppLocale($request);
    $query = $request->getQueryString();

    return redirect()->to($path.($query ? '?'.$query : ''));
})->name('root');

Route::get('/privacy-and-terms', function (Request $request) {
    return redirect()->to('/'.preferredAppLocale($request).'/privacy-and-terms', 301);
})->name('legacy.legal.privacy');

Route::get('/wiki', function (Request $request) {
    return redirect()->to('/'.preferredAppLocale($request).'/wiki', 301);
})->name('legacy.wiki');

Route::get('/communities/{community:slug}', function (Request $request, Community $community) {
    $path = route('communities.show', [
        'locale' => preferredAppLocale($request),
        'community' => $community,
    ], absolute: false);

    return redirect()->to(rtrim((string) config('app.url'), '/').$path, 301);
})->name('legacy.communities.show');

Route::get('/sitemap.xml', [SearchIndexController::class, 'sitemap'])->name('sitemap');
Route::get('/sitemap-main.xml', [SearchIndexController::class, 'sitemapMain'])->name('sitemap.main');
Route::get('/robots.txt', [SearchIndexController::class, 'robots'])->name('robots');
Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/sw.js', [PwaController::class, 'serviceWorker'])->name('pwa.service-worker');
Route::get('/branding/logo', [BrandingAssetController::class, 'logo'])->name('branding.logo');
Route::get('/branding/icon.svg', [BrandingAssetController::class, 'icon'])->name('branding.icon');
Route::get('/favicon.ico', [BrandingAssetController::class, 'icon'])->name('branding.favicon');
Route::get('/favicon.svg', [BrandingAssetController::class, 'icon'])->name('branding.favicon-svg');
Route::get('/apple-touch-icon.png', [BrandingAssetController::class, 'logo'])->name('branding.apple-touch-icon');
Route::get('/auth/handoff', [ChurchOnboardingController::class, 'handoff'])->name('church.auth.handoff');

URL::defaults([
    'locale' => mb_strtolower(explode('-', str_replace('_', '-', (string) config('app.locale', 'en')))[0]),
]);

Route::middleware('auth')->group(function (): void {
    Route::get('/classrooms', [ClassroomPortalController::class, 'index']);
    Route::get('/classrooms/{classroom:slug}', [ClassroomPortalController::class, 'show']);
    Route::post('/classrooms/{classroom:slug}/activities/{activity}/submissions', [ClassroomActivitySubmissionController::class, 'store']);
    Route::get('/classrooms/{classroom:slug}/materials/{material}', ClassroomMaterialDownloadController::class);
    Route::post('/classrooms/{classroom:slug}/discussions', [ClassroomDiscussionController::class, 'store']);
    Route::post('/classrooms/{classroom:slug}/discussions/{discussion}/replies', [ClassroomDiscussionController::class, 'reply']);

    Route::get('/dashboard/classrooms/{classroom}/content', [ClassroomContentController::class, 'index']);
    Route::put('/dashboard/classrooms/{classroom}/content/settings', [ClassroomContentController::class, 'updateSettings']);
    Route::post('/dashboard/classrooms/{classroom}/content/posts', [ClassroomContentController::class, 'storePost']);
    Route::put('/dashboard/classrooms/{classroom}/content/posts/{post}', [ClassroomContentController::class, 'updatePost']);
    Route::delete('/dashboard/classrooms/{classroom}/content/posts/{post}', [ClassroomContentController::class, 'destroyPost']);
    Route::post('/dashboard/classrooms/{classroom}/content/activities', [ClassroomContentController::class, 'storeActivity']);
    Route::delete('/dashboard/classrooms/{classroom}/content/activities/{activity}', [ClassroomContentController::class, 'destroyActivity']);
    Route::post('/dashboard/classrooms/{classroom}/content/materials', [ClassroomContentController::class, 'storeMaterial']);
    Route::delete('/dashboard/classrooms/{classroom}/content/materials/{material}', [ClassroomContentController::class, 'destroyMaterial']);
    Route::put('/dashboard/classrooms/{classroom}/content/discussions/{discussion}', [ClassroomContentController::class, 'moderateDiscussion']);
    Route::delete('/dashboard/classrooms/{classroom}/content/discussions/{discussion}', [ClassroomContentController::class, 'destroyDiscussion']);
});

Route::group([
    'middleware' => 'ensure.locale',
    'prefix' => '{locale?}',
    'defaults' => ['locale' => mb_strtolower(explode('-', str_replace('_', '-', (string) config('app.locale', 'en')))[0])],
    'where' => ['locale' => implode('|', collect(config('app.locales', ['en']))
        ->map(fn (string $locale): string => mb_strtolower(explode('-', str_replace('_', '-', $locale))[0]))
        ->unique()
        ->all())],
], function () use ($isWayfinderGeneration) {
    Route::get('/', [PortalController::class, 'index'])->name('home');
    Route::view('/privacy-and-terms', 'legal.privacy')->name('legal.privacy');
    Route::get('/wiki', fn () => Inertia::render('Wiki/Index', ['activeSlug' => null]))->name('wiki.index');
    Route::get('/wiki/{slug}', fn (string $locale, string $slug) => Inertia::render('Wiki/Index', ['activeSlug' => $slug]))->name('wiki.show');
    Route::get('/communities/{community:slug}', PortalCommunityController::class)->name('communities.show');
    Route::get('/network', PublicChurchNetworkController::class)->name('church.network');
    Route::get('/give', [TreasuryController::class, 'show'])->name('treasury.show');
    Route::post('/give', [TreasuryController::class, 'contribute'])
        ->middleware('throttle:10,1')
        ->name('treasury.contribute');
    Route::get('/store', [PublicStoreController::class, 'index'])->name('store.index');
    Route::post('/store/checkout', [PublicStoreController::class, 'checkout'])
        ->middleware('throttle:15,1')
        ->name('store.checkout');
    Route::middleware('auth')->group(function () {
        Route::get('/groups', [GroupPortalController::class, 'index'])->name('groups.index');
        Route::get('/chat', fn () => Inertia::render('Chat/Index'))->name('chat.index');
        Route::get('/classrooms', [ClassroomPortalController::class, 'index'])->name('portal.classrooms.index');
        Route::get('/classrooms/{classroom:slug}', [ClassroomPortalController::class, 'show'])->name('portal.classrooms.show');
        Route::post('/classrooms/{classroom:slug}/activities/{activity}/submissions', [ClassroomActivitySubmissionController::class, 'store'])->name('classrooms.activities.submit');
        Route::get('/classrooms/{classroom:slug}/materials/{material}', ClassroomMaterialDownloadController::class)->name('classrooms.materials.download');
        Route::post('/classrooms/{classroom:slug}/discussions', [ClassroomDiscussionController::class, 'store'])->name('classrooms.discussions.store');
        Route::post('/classrooms/{classroom:slug}/discussions/{discussion}/replies', [ClassroomDiscussionController::class, 'reply'])->name('classrooms.discussions.replies.store');

        Route::prefix('dashboard/classrooms/{classroom}/content')
            ->name('admin.classrooms.content.')
            ->group(function () {
                Route::get('/', [ClassroomContentController::class, 'index'])->name('index');
                Route::put('/settings', [ClassroomContentController::class, 'updateSettings'])->name('settings.update');
                Route::post('/posts', [ClassroomContentController::class, 'storePost'])->name('posts.store');
                Route::put('/posts/{post}', [ClassroomContentController::class, 'updatePost'])->name('posts.update');
                Route::delete('/posts/{post}', [ClassroomContentController::class, 'destroyPost'])->name('posts.destroy');
                Route::post('/activities', [ClassroomContentController::class, 'storeActivity'])->name('activities.store');
                Route::delete('/activities/{activity}', [ClassroomContentController::class, 'destroyActivity'])->name('activities.destroy');
                Route::post('/materials', [ClassroomContentController::class, 'storeMaterial'])->name('materials.store');
                Route::delete('/materials/{material}', [ClassroomContentController::class, 'destroyMaterial'])->name('materials.destroy');
                Route::put('/discussions/{discussion}', [ClassroomContentController::class, 'moderateDiscussion'])->name('discussions.update');
                Route::delete('/discussions/{discussion}', [ClassroomContentController::class, 'destroyDiscussion'])->name('discussions.destroy');
            });
        Route::post('/api/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store');
        Route::delete('/api/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');
        Route::post('/onboarding/communities', [ChurchOnboardingController::class, 'storeCommunity'])->name('onboarding.communities.store');
        Route::post('/onboarding/churches', [ChurchOnboardingController::class, 'storeChurchRequest'])->name('onboarding.churches.store');
        Route::post('/onboarding/churches/{registrationRequest}/approve', [ChurchOnboardingController::class, 'approve'])->name('onboarding.churches.approve');
        Route::post('/onboarding/churches/{registrationRequest}/reject', [ChurchOnboardingController::class, 'reject'])->name('onboarding.churches.reject');
        Route::get('/onboarding/churches/{registrationRequest}/proof', [ChurchOnboardingController::class, 'proofDocument'])->name('onboarding.churches.proof');
        Route::post('/church-membership/switch', [ChurchOnboardingController::class, 'switchMembership'])->name('church.membership.switch');
        Route::post('/church-membership/decline', [ChurchOnboardingController::class, 'declineMembership'])->name('church.membership.decline');
    });

    Route::get('churches/{church_id}/library/{file_path}', function (string $locale, string $church_id, string $file_path) {
        $domainChurchId = app(ChurchDomainContext::class)->churchId();
        abort_if($domainChurchId && $domainChurchId !== $church_id, 404);
        $filePathFull = "church/{$church_id}/library/{$file_path}";
        $library = Church::query()->findOrFail($church_id)->library()->where('file_path', $filePathFull)
            ->firstOrFail();

        $library->localize();

        return redirect()->to(genUrl($library->getRawOriginal('file_path')));
    })->name('library.show');

    Route::get('/events', function (EventQuery $events) {
        return Inertia::render('Events/Index', $events->index(
            app(ChurchDomainContext::class)->churchId(),
        )->toArray());
    })->name('events.index');

    Route::get('/posts', [PublicPostController::class, 'index'])->name('posts.public.index');

    Route::get('/posts/{slug}', [PublicPostController::class, 'show'])->name('posts.public.show');

    Route::get('/library', [PublicLibraryController::class, 'index'])->name('library.index');
    Route::get('/library/bible', [PublicLibraryController::class, 'bible'])->name('library.bible');
    Route::get('/library/hymnal', [PublicLibraryController::class, 'hymnal'])->name('library.hymnal');
    Route::get('/harpa', [PublicLibraryController::class, 'hymnal'])->name('library.harpa');
    if (! $isWayfinderGeneration) {
        Route::get('/biblioteca', [PublicLibraryController::class, 'index']);
        Route::get('/biblioteca/biblia', [PublicLibraryController::class, 'bible']);
    }

    Route::get('/events/{event:slug}/register', function (string $locale, Event $event, Request $request) {
        abort_if(app(ChurchDomainContext::class)->churchId() && $event->church_id !== app(ChurchDomainContext::class)->churchId(), 404);
        $event->load('church:id,name,slug', 'church.settings');
        $registrationForm = $event->forms()->select(['forms.id', 'forms.title', 'forms.description', 'forms.schema'])->first();

        abort_if($registrationForm === null, 404);

        $event->localize(relations: ['church']);
        $registrationForm->localize();

        $existingResponse = null;

        if ($request->user()) {
            $existingResponse = $registrationForm->responses()
                ->where('user_id', $request->user()->id)
                ->first();
        }

        return Inertia::render('Events/Register', [
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'slug' => $event->slug,
                'description' => $event->description,
                'description_html' => app(ContentEmbedRenderer::class)->render($event->description ?? '', $event->church_id),
                'start_time' => $event->start_time,
                'end_time' => $event->end_time,
                'cover_path' => $event->cover_url,
                'church' => $event->church,
                'currency' => $event->church?->settings?->options['currency'] ?? 'BRL',
            ],
            'form' => [
                'id' => $registrationForm->id,
                'title' => $registrationForm->title,
                'description' => $registrationForm->description,
                'schema' => $registrationForm->schema,
            ],
            'existingAnswers' => $existingResponse?->answers,
            'alreadyRegistered' => $request->user()
                ? $event->users()->where('users.id', $request->user()->id)->exists()
                : false,
        ]);
    })->name('events.register');

    Route::get('/events/{event:slug}/area', EventPrivateAreaController::class)
        ->middleware(['auth', 'verified'])
        ->name('events.private-area');

    Route::get('/events/{event:slug}', function (string $locale, Event $event, Request $request, EventQuery $events) {
        return Inertia::render('Events/Show', $events->show(
            $event->slug,
            app(ChurchDomainContext::class)->churchId(),
            $request->user(),
        )->toArray());
    })->name('events.show');

    Route::get('/gallery', [PublicGalleryController::class, 'index'])->name('gallery.index');
    Route::get('/gallery/{media}/download', [PublicGalleryController::class, 'download'])->name('gallery.download');
    Route::get('/live-streams/{liveStream}', [PublicLiveStreamController::class, 'show'])->name('live-streams.show');
    if (! $isWayfinderGeneration) {
        Route::get('/transmissoes/{liveStream}', [PublicLiveStreamController::class, 'show']);
    }
});

Route::get('/d/{encryptedFile}', function (string $encryptedFile, Request $request) {
    if ($request->has('signature') && ! $request->hasValidSignature()) {
        abort(403, __('common.errors.invalid_file_link'));
    }

    $payload = decodeSecureFileToken($encryptedFile);

    if (! $payload) {
        abort(403, __('common.errors.invalid_file_link'));
    }

    $filePath = $payload['path'];
    $diskName = $payload['disk'];

    abort_if(
        ! is_string($filePath)
            || $filePath === ''
            || str_contains($filePath, '..')
            || str_starts_with($filePath, '/')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $filePath) === 1
            || filter_var($filePath, FILTER_VALIDATE_URL),
        404,
    );

    $disk = app(\App\Support\ChurchStorageManager::class)->resolveDiskByName($diskName);

    if (! $disk) {
        abort_unless(in_array($diskName, config('filesystems.temporary_url_disks', []), true), 404);
        $disk = Storage::disk($diskName);
    }

    abort_unless($disk->exists($filePath), 404);

    $headers = [
        'Content-Type' => $disk->mimeType($filePath) ?: 'application/octet-stream',
        'Content-Disposition' => 'inline; filename="'.basename($filePath).'"',
        'Cache-Control' => 'private, max-age=3600',
    ];

    if (config("filesystems.disks.{$diskName}.driver") === 'local') {
        return response()->file($disk->path($filePath), $headers);
    }

    return response()->stream(function () use ($disk, $filePath): void {
        $stream = $disk->readStream($filePath);

        if (is_resource($stream)) {
            fpassthru($stream);
            fclose($stream);
        }
    }, 200, $headers);
})->name('secure-file');

Route::middleware(['auth', 'verified'])->group(function () use ($isWayfinderGeneration) {
    Route::get('/dashboard', function (Request $request) {
        $user = $request->user();
        $role = $user?->role?->value ?? (string) $user?->role;
        $domainContext = app(ChurchDomainContext::class);
        $domainChurch = $domainContext->church();
        $isGlobalAdministrator = in_array($user?->role, [UserRole::SUPERADMIN, UserRole::SYSTEM], true);
        $isPlatformDashboard = $isGlobalAdministrator && $domainContext->isMainDomain();
        $dashboardChurch = $domainChurch ?? ($isGlobalAdministrator ? null : $user?->church);

        if ($isPlatformDashboard) {
            $modules = [
                ['title_key' => 'dashboard.module.multicongregation.title', 'description_key' => 'dashboard.module.multicongregation.description', 'href' => route('admin.multiCongregation.index')],
                ['title_key' => 'dashboard.module.user_management.title', 'description_key' => 'dashboard.module.user_management.description', 'href' => route('admin.userManagement.index')],
                ['title_key' => 'dashboard.module.live_streams.title', 'description_key' => 'dashboard.module.live_streams.description', 'href' => route('admin.liveStreams.index')],
                ['title_key' => 'dashboard.module.logs_metrics.title', 'description_key' => 'dashboard.module.logs_metrics.description', 'href' => route('admin.logsMetrics.index')],
            ];
            $kpis = [
                'churches' => Church::query()->count(),
                'communities' => Community::query()->count(),
                'users' => User::query()->count(),
                'live_streams' => LiveStream::query()->count(),
            ];
        } else {
            $modules = match ($role) {
                'leader' => [
                    ['title_key' => 'dashboard.module.organize_events.title', 'description_key' => 'dashboard.module.organize_events.description', 'href' => route('events.create')],
                    ['title_key' => 'dashboard.module.track_registrations.title', 'description_key' => 'dashboard.module.track_registrations.description', 'href' => route('events.index')],
                    ['title_key' => 'dashboard.module.publish_updates.title', 'description_key' => 'dashboard.module.publish_updates.description', 'href' => route('posts.index')],
                    ['title_key' => 'dashboard.module.account_settings.title', 'description_key' => 'dashboard.module.account_settings.description', 'href' => route('profile.edit')],
                    ['title_key' => 'dashboard.module.security_settings.title', 'description_key' => 'dashboard.module.security_settings.description', 'href' => route('security.edit')],
                ],
                'media' => [
                    ['title_key' => 'dashboard.module.gallery_curation.title', 'description_key' => 'dashboard.module.gallery_curation.description', 'href' => route('gallery.index')],
                    ['title_key' => 'dashboard.module.visual_posts.title', 'description_key' => 'dashboard.module.visual_posts.description', 'href' => route('posts.create')],
                    ['title_key' => 'dashboard.module.coverage_schedule.title', 'description_key' => 'dashboard.module.coverage_schedule.description', 'href' => route('events.index')],
                    ['title_key' => 'dashboard.module.review_content.title', 'description_key' => 'dashboard.module.review_content.description', 'href' => route('posts.index')],
                    ['title_key' => 'dashboard.module.account_settings.title', 'description_key' => 'dashboard.module.account_settings.description', 'href' => route('profile.edit')],
                ],
                'church_leader', 'superadmin', 'system' => [
                    ['title_key' => 'dashboard.module.platform_governance.title', 'description_key' => 'dashboard.module.platform_governance.description', 'href' => route('dashboard')],
                    ['title_key' => 'dashboard.module.review_content.title', 'description_key' => 'dashboard.module.review_content.description', 'href' => route('admin.highlights.index')],
                    ['title_key' => 'dashboard.module.monitor_events.title', 'description_key' => 'dashboard.module.monitor_events.description', 'href' => route('admin.events.index')],
                    ['title_key' => 'dashboard.module.visual_identity.title', 'description_key' => 'dashboard.module.visual_identity.description', 'href' => route('admin.branding.edit')],
                    ['title_key' => 'dashboard.module.user_management.title', 'description_key' => 'dashboard.module.user_management.description', 'href' => route('admin.userManagement.index')],
                    ['title_key' => 'dashboard.module.multicongregation.title', 'description_key' => 'dashboard.module.multicongregation.description', 'href' => route('admin.multiCongregation.index')],
                    ['title_key' => 'dashboard.module.logs_metrics.title', 'description_key' => 'dashboard.module.logs_metrics.description', 'href' => route('admin.logsMetrics.index')],
                ],
                default => [
                    ['title_key' => 'dashboard.module.my_events.title', 'description_key' => 'dashboard.module.my_events.description', 'href' => route('events.index')],
                    ['title_key' => 'dashboard.module.community_gallery.title', 'description_key' => 'dashboard.module.community_gallery.description', 'href' => route('gallery.index')],
                    ['title_key' => 'dashboard.module.recent_updates.title', 'description_key' => 'dashboard.module.recent_updates.description', 'href' => route('posts.index')],
                ],
            };

            if ($dashboardChurch === null) {
                $modules = array_values(array_filter(
                    $modules,
                    fn (array $module): bool => $module['href'] !== route('admin.branding.edit'),
                ));
            }

            $kpis = [
                'events' => Event::query()->when($dashboardChurch, fn ($query, Church $church) => $query->where('church_id', $church->id))->count(),
                'gallery' => Media::query()->when($dashboardChurch, fn ($query, Church $church) => $query->where('church_id', $church->id))->count(),
                'posts' => Post::query()->when($dashboardChurch, fn ($query, Church $church) => $query->where('church_id', $church->id))->count(),
            ];
        }

        return Inertia::render('Dashboard', [
            'role' => $role,
            'context' => $isPlatformDashboard ? 'platform' : 'church',
            'kpis' => $kpis,
            'modules' => $modules,
            'insights' => $isPlatformDashboard || $user === null
                ? null
                : app(DashboardInsights::class)->forChurch($dashboardChurch, $user),
        ]);
    })->middleware('church.permission:dashboard.access')->name('dashboard');

    Route::get('/my-prayers', [AdminWorkspaceController::class, 'myPrayers'])
        ->middleware('role:member|leader|media|church_leader|superadmin|system')
        ->name('myPrayers.index');
    if (! $isWayfinderGeneration) {
        Route::get('/minhas-oracoes', [AdminWorkspaceController::class, 'myPrayers'])
            ->middleware('role:member|leader|media|church_leader|superadmin|system');
    }

    Route::post('/api/dashboard/assistant/chat', [DashboardAssistantController::class, 'chat'])
        ->middleware(['church.permission:dashboard.access', 'throttle:20,1'])
        ->name('admin.assistant.chat');

    Route::get('/api/content-embeds', ContentEmbedController::class)
        ->middleware('church.permission:posts.view|posts.create|posts.edit|events.view|events.create|events.edit')
        ->name('content-embeds.index');

    Route::get('/dashboard/live-streams', [LiveStreamControlController::class, 'index'])
        ->middleware('church.permission:live_streams.manage')
        ->name('admin.liveStreams.index');

    Route::prefix('dashboard/social')
        ->name('admin.social.')
        ->middleware('church.permission:social.manage')
        ->group(function () {
            Route::get('/', [SocialIntegrationController::class, 'index'])->name('index');
            Route::get('/oauth/redirect', [SocialIntegrationController::class, 'oauthRedirect'])->name('oauth.redirect');
            Route::get('/oauth/callback', [SocialIntegrationController::class, 'oauthCallback'])->name('oauth.callback');
            Route::post('/connect-page', [SocialIntegrationController::class, 'connectPage'])->name('connectPage');
            Route::delete('/accounts/{socialAccount}', [SocialIntegrationController::class, 'destroyAccount'])->name('accounts.destroy');
            Route::post('/publications/{publication}/retry', [SocialIntegrationController::class, 'retryPublication'])->name('publications.retry');
            Route::post('/publications/{publication}/sync-metrics', [SocialIntegrationController::class, 'syncMetrics'])->name('publications.syncMetrics');
            Route::delete('/publications/{publication}', [SocialIntegrationController::class, 'destroyPublication'])->name('publications.destroy');
        });

    Route::get('/dashboard/kids-checkin', [KidsCheckinController::class, 'index'])
        ->middleware('church.permission:kids_checkin.manage')
        ->name('admin.kidsCheckin.index');

    Route::get('/dashboard/whatsapp', [WhatsappInboxController::class, 'index'])
        ->middleware('church.permission:whatsapp.view|whatsapp.manage')
        ->name('admin.whatsapp.index');

    Route::any('/manager/evolution/{path?}', EvolutionManagerProxyController::class)
        ->where('path', '.*')
        ->middleware('role:system')
        ->name('admin.evolution.manager');

    Route::any('/manager/license/{path?}', function (Request $request, string $path = '') {
        $normalized = 'manager/license'.($path !== '' ? '/'.ltrim($path, '/') : '');

        return app(EvolutionManagerProxyController::class)($request, $normalized);
    })
        ->where('path', '.*')
        ->middleware('role:system')
        ->name('admin.evolution.license_callback');

    Route::prefix('dashboard/events/{event}/content')
        ->name('admin.events.content.')
        ->middleware('role:leader|church_leader|superadmin|system')
        ->group(function () {
            Route::get('/', [EventContentController::class, 'index'])->name('index');
            Route::get('/posts/create', [EventContentController::class, 'createPost'])->name('posts.create');
            Route::post('/posts', [EventContentController::class, 'storePost'])->name('posts.store');
            Route::get('/posts/{post}/edit', [EventContentController::class, 'editPost'])->name('posts.edit');
            Route::put('/posts/{post}', [EventContentController::class, 'updatePost'])->name('posts.update');
            Route::delete('/posts/{post}', [EventContentController::class, 'destroyPost'])->name('posts.destroy');
            Route::post('/materials', [EventContentController::class, 'storeMaterial'])->name('materials.store');
            Route::delete('/materials/{material}', [EventContentController::class, 'destroyMaterial'])->name('materials.destroy');
            Route::put('/media', [EventContentController::class, 'syncMedia'])->name('media.sync');
        });

    Route::prefix('dashboard/events/{event}')
        ->name('admin.events.')
        ->middleware('role:leader|church_leader|superadmin|system')
        ->group(function () {
            Route::get('/', [EventRegistrationController::class, 'show'])->whereUlid('event')->name('show');
            Route::post('/registrations', [EventRegistrationController::class, 'store'])->whereUlid('event')->name('registrations.store');
            Route::put('/registrations/{registration}', [EventRegistrationController::class, 'update'])->whereUlid('event')->name('registrations.update');
            Route::get('/registrations/export/{format}', [EventRegistrationController::class, 'export'])->whereUlid('event')->name('registrations.export');
            Route::get('/registrations/{registration}/pdf', [EventRegistrationController::class, 'individualPdf'])->whereUlid('event')->name('registrations.pdf');
        });

    Route::prefix('dashboard')
        ->name('admin.')
        ->group(function () {
            Route::redirect('/branding', '/dashboard/church-settings');
            Route::get('/church-settings', [BrandingController::class, 'edit'])
                ->middleware('church.permission:settings.view|settings.identity.edit|settings.domain.edit|settings.storage.edit|settings.templates.edit')
                ->name('branding.edit');
            Route::put('/church-settings', [BrandingController::class, 'update'])
                ->middleware('church.permission:settings.identity.edit|settings.domain.edit|settings.storage.edit|settings.templates.edit')
                ->name('branding.update');
            Route::get('/church-settings/registration-proof', [BrandingController::class, 'registrationProof'])
                ->middleware('church.permission:settings.view|settings.identity.edit')
                ->name('branding.registrationProof');
            Route::post('/church-settings/test-storage', [BrandingController::class, 'testStorage'])
                ->middleware('church.permission:settings.storage.edit')
                ->name('branding.testStorage');
            Route::get('/church-network', [BrandingController::class, 'network'])
                ->middleware('church.permission:network.manage')
                ->name('churchNetwork.index');
            Route::get('/categories', [AdminWorkspaceController::class, 'categories'])
                ->middleware('church.permission:categories.manage')
                ->name('categories.index');

            Route::get('/highlights', [AdminWorkspaceController::class, 'highlights'])
                ->middleware('church.permission:highlights.manage')
                ->name('highlights.index');
            Route::get('/events', [AdminWorkspaceController::class, 'events'])
                ->middleware('church.permission:events.view|events.create|events.edit|events.delete')
                ->name('events.index');
            Route::get('/gallery-moderation', [AdminWorkspaceController::class, 'galleryModeration'])
                ->middleware('church.permission:media.view|media.create|media.edit|media.delete')
                ->name('galleryModeration.index');
            Route::get('/wall-moderation', [AdminWorkspaceController::class, 'wallModeration'])
                ->middleware('church.permission:wall.moderate')
                ->name('wallModeration.index');
            Route::get('/library-verse', [LibraryVerseController::class, 'index'])
                ->middleware('church.permission:library.manage')
                ->name('libraryVerse.index');
            Route::post('/library-verse/library', [LibraryVerseController::class, 'storeLibrary'])
                ->middleware('church.permission:library.manage')
                ->name('libraryVerse.library.store');
            Route::put('/library-verse/library/{library}', [LibraryVerseController::class, 'updateLibrary'])
                ->middleware('church.permission:library.manage')
                ->name('libraryVerse.library.update');
            Route::delete('/library-verse/library/{library}', [LibraryVerseController::class, 'destroyLibrary'])
                ->middleware('church.permission:library.manage')
                ->name('libraryVerse.library.destroy');
            Route::put('/library-verse/verse', [LibraryVerseController::class, 'updateVerse'])
                ->middleware('church.permission:library.manage')
                ->name('libraryVerse.verse.update');
            Route::put('/library-verse/bible', [LibraryVerseController::class, 'updateBiblePreferences'])
                ->middleware('church.permission:library.manage')
                ->name('libraryVerse.bible.update');
            Route::get('/forms', [AdminWorkspaceController::class, 'forms'])
                ->middleware('church.permission:forms.manage')
                ->name('forms.index');
            Route::get('/forms/create', [AdminWorkspaceController::class, 'formCreate'])
                ->middleware('church.permission:forms.manage')
                ->name('forms.create');
            Route::get('/forms/{form}/edit', [AdminWorkspaceController::class, 'formEdit'])
                ->middleware('church.permission:forms.manage')
                ->name('forms.edit');
            Route::redirect('/prayer-requests', '/my-prayers')->name('prayerRequests.index');
            Route::get('/ministerio-kids', [AdminWorkspaceController::class, 'kidsMinistry'])
                ->middleware('church.permission:classrooms.view|classrooms.create|classrooms.edit|classrooms.delete')
                ->name('kidsMinistry.index');
            Route::redirect('/my-prayers', '/my-prayers')->name('myPrayers.index');
            Route::get('/user-management', [AdminWorkspaceController::class, 'userManagement'])
                ->middleware('church.permission:users.view|users.manage')
                ->name('userManagement.index');
            Route::post('/user-management/{user}/password-reset', [AdminWorkspaceController::class, 'sendPasswordReset'])
                ->middleware('church.permission:users.manage')
                ->name('userManagement.passwordReset');
            Route::get('/roles', [ChurchRoleController::class, 'index'])
                ->middleware('church.permission:roles.manage')
                ->name('roles.index');
            Route::post('/roles', [ChurchRoleController::class, 'store'])
                ->middleware('church.permission:roles.manage')
                ->name('roles.store');
            Route::put('/roles/{roleIdentifier}', [ChurchRoleController::class, 'update'])
                ->middleware('church.permission:roles.manage')
                ->name('roles.update');
            Route::delete('/roles/{churchRole}', [ChurchRoleController::class, 'destroy'])
                ->middleware('church.permission:roles.manage')
                ->name('roles.destroy');
            Route::get('/multi-congregations', [AdminWorkspaceController::class, 'multiCongregation'])
                ->middleware('role:church_leader|superadmin|system')
                ->name('multiCongregation.index');
            Route::get('/classrooms', [AdminWorkspaceController::class, 'classrooms'])
                ->middleware('church.permission:classrooms.view|classrooms.create|classrooms.edit|classrooms.delete')
                ->name('classrooms.index');
            Route::put('/classrooms/settings', [AdminWorkspaceController::class, 'updateClassroomSettings'])
                ->middleware('church.permission:classrooms.edit')
                ->name('classrooms.settings.update');
            Route::get('/logs-metrics', [AdminWorkspaceController::class, 'logsMetrics'])->middleware('role:system')->name('logsMetrics.index');
            Route::get('/logs-metrics/backup/export', [AdminWorkspaceController::class, 'exportBackup'])
                ->middleware('role:system')
                ->name('logsMetrics.backup.export');
            Route::post('/logs-metrics/backup/import', [AdminWorkspaceController::class, 'importBackup'])
                ->middleware('role:system')
                ->name('logsMetrics.backup.import');
            Route::post('/logs-metrics/live-streams/{liveStream}/stop', StopLiveStreamController::class)
                ->middleware('role:system')
                ->name('logsMetrics.liveStreams.stop');
        });

    Route::get('/dashboard/classrooms/attendances/{presence}/labels', [ClassroomController::class, 'labels'])
        ->middleware('church.permission:classrooms.view|classrooms.edit|kids_checkin.manage')
        ->name('admin.classrooms.labels');

    // Groups (cells, Bible studies)
    Route::middleware('church.permission:groups.manage')
        ->prefix('dashboard/groups')
        ->name('admin.groups.')
        ->group(function () {
            Route::get('/', [GroupController::class, 'index'])->name('index');
            Route::post('/', [GroupController::class, 'store'])->name('store');
            Route::put('/{group}', [GroupController::class, 'update'])->name('update');
            Route::delete('/{group}', [GroupController::class, 'destroy'])->name('destroy');
        });

    Route::middleware('church.permission:treasury.view|treasury.manage|payments.manage')
        ->prefix('dashboard/treasury')
        ->name('admin.treasury.')
        ->group(function () {
            Route::get('/', [TreasuryController::class, 'settings'])->name('settings');
            Route::put('/', [TreasuryController::class, 'updateSettings'])->middleware('church.permission:treasury.manage')->name('settings.update');
            Route::get('/export', [TreasuryController::class, 'export'])->middleware('church.permission:treasury.manage')->name('export');
            Route::post('/gateways', [PaymentGatewayController::class, 'upsert'])->middleware('church.permission:payments.manage')->name('gateways.upsert');
            Route::delete('/gateways/{gateway}', [PaymentGatewayController::class, 'destroy'])->middleware('church.permission:payments.manage')->name('gateways.destroy');
        });

    Route::middleware('church.permission:store.view|store.create|store.edit|store.delete|store.orders.manage')
        ->prefix('dashboard/store')
        ->name('admin.store.')
        ->group(function () {
            Route::get('/', [StoreProductController::class, 'index'])->name('index');
            Route::post('/products', [StoreProductController::class, 'store'])->middleware('church.permission:store.create')->name('products.store');
            Route::put('/products/{product}', [StoreProductController::class, 'update'])->middleware('church.permission:store.edit')->name('products.update');
            Route::delete('/products/{product}', [StoreProductController::class, 'destroy'])->middleware('church.permission:store.delete')->name('products.destroy');
            Route::put('/orders/{order}/status', [StoreProductController::class, 'updateOrderStatus'])->middleware('church.permission:store.orders.manage')->name('orders.status');
        });

    Route::middleware('church.permission:coupons.manage')
        ->prefix('dashboard/coupons')
        ->name('admin.coupons.')
        ->group(function () {
            Route::get('/', [CouponController::class, 'index'])->name('index');
            Route::post('/', [CouponController::class, 'store'])->name('store');
            Route::put('/{coupon}', [CouponController::class, 'update'])->name('update');
            Route::delete('/{coupon}', [CouponController::class, 'destroy'])->name('destroy');
        });

    // // Churches (Igrejas)
    // Route::get('/churches', function () { return Inertia::render('Churches/Index'); })->name('churches.index');
    // Route::get('/churches/create', function () { return Inertia::render('Churches/Create'); })->name('churches.create');
    // Route::get('/churches/{id}/edit', function ($id) { return Inertia::render('Churches/Edit', ['id' => $id]); })->name('churches.edit');

    Route::get('/dashboard/events/create', function () {
        $churchId = app(ChurchDomainContext::class)->churchId() ?? request()->user()?->church?->id;

        return Inertia::render('Events/Form', [
            'categories' => categoriesForChurchAndType(request(), CategoryType::EVENT->value),
            'forms' => Form::query()->where('church_id', app(ChurchDomainContext::class)->churchId() ?? request()->user()?->church?->id)->orderBy('title')->get(['id', 'title', 'description']),
            'responsibleOptions' => User::query()
                ->whereHas('profile', fn ($query) => $query->where('church_id', $churchId))
                ->whereIn('role', [UserRole::LEADER, UserRole::MEDIA, UserRole::CHURCH_LEADER])
                ->orderBy('first_name')->get(['id', 'first_name', 'last_name']),
            'currency' => Setting::query()->where('church_id', $churchId)->first()?->options['currency'] ?? 'BRL',
            'returnUrl' => safeReturnUrl(request(), request()->user()?->role?->value === 'leader' ? route('events.index') : route('admin.events.index')),
        ]);
    })->middleware('role:leader|church_leader|superadmin|system')->name('events.create');

    Route::get('/dashboard/events/{event}/edit', function (string $event) {
        $resource = Event::query()->findOrFail($event);
        abort_unless($resource->church_id === (app(ChurchDomainContext::class)->churchId() ?? request()->user()?->profile?->church_id), 403);

        return Inertia::render('Events/Form', [
            'event' => [
                'id' => $resource->id,
                'title' => $resource->title,
                'slug' => $resource->slug,
                'description' => $resource->description,
                'start_time' => $resource->start_time,
                'end_time' => $resource->end_time,
                'cover_path' => $resource->cover_url,
                'category_ids' => $resource->categories()->pluck('categories.id')->all(),
                'form_id' => $resource->forms()->value('forms.id'),
                'price' => $resource->price,
                'responsible_ids' => $resource->responsibleUsers()->pluck('users.id')->all(),
                'address' => $resource->address,
            ],
            'categories' => categoriesForChurchAndType(request(), CategoryType::EVENT->value),
            'forms' => Form::query()->where('church_id', $resource->church_id)->orderBy('title')->get(['id', 'title', 'description']),
            'responsibleOptions' => User::query()
                ->whereHas('profile', fn ($query) => $query->where('church_id', $resource->church_id))
                ->whereIn('role', [UserRole::LEADER, UserRole::MEDIA, UserRole::CHURCH_LEADER])
                ->orderBy('first_name')->get(['id', 'first_name', 'last_name']),
            'currency' => Setting::query()->where('church_id', $resource->church_id)->first()?->options['currency'] ?? 'BRL',
            'returnUrl' => safeReturnUrl(request(), request()->user()?->role?->value === 'leader' ? route('events.index') : route('admin.events.index')),
        ]);
    })->middleware('role:leader|church_leader|superadmin|system')->name('events.edit');

    Route::get('/dashboard/posts', function () {
        $churchId = app(ChurchDomainContext::class)->churchId() ?? request()->user()?->church?->id;
        $posts = Post::query()
            ->where('church_id', $churchId)
            ->where('visibility', 'public')
            ->with('author:id,first_name,last_name,email')
            ->orderByDesc('created_at')
            ->paginate(10)
            ->through(function ($post) {
                $post->localize();

                return [
                    'id' => $post->id,
                    'title' => $post->title,
                    'slug' => $post->slug,
                    'content' => $post->content,
                    'published_at' => $post->published_at,
                    'expires_at' => $post->expires_at,
                    'author' => $post->author_details,
                    'metrics' => $post->metrics,
                    'translations' => $post->translations,
                    'media' => $post->medias()->get()->map(function ($media) {
                        return [
                            'id' => $media->id,
                            'name' => $media->name,
                            'url' => $media->url,
                            'type' => $media->type,
                        ];
                    }),
                ];
            });

        return Inertia::render('Posts/Index', [
            'posts' => $posts,
            'categories' => categoriesForChurchAndType(request(), CategoryType::POST->value),
        ]);
    })->name('posts.index');
    Route::get('/dashboard/posts/create', function () {
        $user = request()->user();
        $churchId = app(ChurchDomainContext::class)->churchId() ?? $user?->church?->id;
        $canPublishSocial = $user !== null && in_array($user->role, [UserRole::MEDIA, UserRole::CHURCH_LEADER, UserRole::SYSTEM], true);

        return Inertia::render('Posts/Form', [
            'categories' => categoriesForChurchAndType(request(), CategoryType::POST->value),
            'returnUrl' => safeReturnUrl(request(), route('posts.index')),
            'forms' => Form::query()->where('church_id', $churchId)->orderBy('title')->get(['id', 'title', 'description']),
            'canPublishSocial' => $canPublishSocial,
            'connectedSocialAccounts' => $canPublishSocial && $churchId
                ? \App\Models\SocialAccount::query()
                    ->where('church_id', $churchId)
                    ->where('is_active', true)
                    ->get()
                    ->map(fn ($account): array => $account->toPublicArray())
                    ->values()
                    ->all()
                : [],
        ]);
    })->name('posts.create');
    Route::get('/dashboard/posts/{post}/edit', function ($post) {
        $post = Post::query()->where('visibility', 'public')->with(['church', 'medias'])->findOrFail(request()->route('post'));
        abort_unless($post->church_id === (app(ChurchDomainContext::class)->churchId() ?? request()->user()?->church?->id), 403);
        $church = $post->church;
        $props = [
            'available_categories' => $church->categories()->get(['id', 'name'])->each->makeHidden('translations'),
            'returnUrl' => safeReturnUrl(request(), route('posts.index')),
            'categories' => categoriesForChurchAndType(request(), CategoryType::POST->value),
            'forms' => Form::query()->where('church_id', $post->church_id)->orderBy('title')->get(['id', 'title', 'description']),
            'post' => [
                'id' => $post->id,
                'title' => $post->title,
                'slug' => $post->slug,
                'content' => $post->content,
                'published_at' => $post->published_at,
                'expires_at' => $post->expires_at,
                'category_ids' => $post->categories()->pluck('categories.id')->all(),
                'form_id' => $post->forms()->value('forms.id'),
                'comments_enabled' => $post->comments_enabled,
                'reactions_enabled' => $post->reactions_enabled,
                'medias' => $post->medias->map(fn (Media $media): array => [
                    'id' => $media->id,
                    'title' => $media->title,
                    'original_filename' => $media->original_filename,
                    'preview_url' => $media->preview_url,
                    'mimetype' => $media->mimetype,
                ])->values()->all(),
            ],
        ];

        return Inertia::render('Posts/Form', $props);
    })->name('posts.edit');
    Route::get('/dashboard/posts/{post}', function (Post $post, Request $request, PostQuery $posts) {
        return Inertia::render('Posts/PublicShow', $posts->show($post->slug, app(ChurchDomainContext::class)->churchId(), $request->user())->toArray());
    })->name('posts.show');

    // Legacy Portuguese URLs remain available for existing bookmarks and integrations.
    if (! $isWayfinderGeneration) {
        Route::middleware('role:church_leader|superadmin|system')->group(function () {
            Route::get('/dashboard/configuracoes-church', [BrandingController::class, 'edit']);
            Route::put('/dashboard/configuracoes-church', [BrandingController::class, 'update']);
            Route::post('/dashboard/configuracoes-church/test-storage', [BrandingController::class, 'testStorage']);
            Route::get('/dashboard/categorias', [AdminWorkspaceController::class, 'categories']);
            Route::get('/dashboard/destaques', [AdminWorkspaceController::class, 'highlights']);
            Route::get('/dashboard/eventos', [AdminWorkspaceController::class, 'events']);
            Route::get('/dashboard/moderar-galeria', [AdminWorkspaceController::class, 'galleryModeration']);
            Route::get('/dashboard/moderar-mural', [AdminWorkspaceController::class, 'wallModeration']);
            Route::get('/dashboard/formularios', [AdminWorkspaceController::class, 'forms']);
            Route::get('/dashboard/formularios/criar', [AdminWorkspaceController::class, 'formCreate']);
            Route::get('/dashboard/formularios/{form}/editar', [AdminWorkspaceController::class, 'formEdit']);
            Route::get('/dashboard/gestao-usuarios', [AdminWorkspaceController::class, 'userManagement']);
            Route::post('/dashboard/gestao-usuarios/{user}/redefinir-senha', [AdminWorkspaceController::class, 'sendPasswordReset']);
            Route::get('/dashboard/multicongregacoes', [AdminWorkspaceController::class, 'multiCongregation']);
            Route::get('/dashboard/salas-aula', [AdminWorkspaceController::class, 'classrooms']);
            Route::put('/dashboard/salas-aula/configuracoes', [AdminWorkspaceController::class, 'updateClassroomSettings']);
            Route::get('/dashboard/biblioteca-versiculo', [LibraryVerseController::class, 'index']);
            Route::post('/dashboard/biblioteca-versiculo/library', [LibraryVerseController::class, 'storeLibrary']);
            Route::put('/dashboard/biblioteca-versiculo/library/{library}', [LibraryVerseController::class, 'updateLibrary']);
            Route::delete('/dashboard/biblioteca-versiculo/library/{library}', [LibraryVerseController::class, 'destroyLibrary']);
            Route::put('/dashboard/biblioteca-versiculo/verse', [LibraryVerseController::class, 'updateVerse']);
            Route::put('/dashboard/biblioteca-versiculo/bible', [LibraryVerseController::class, 'updateBiblePreferences']);
        });

        Route::middleware('role:media|church_leader|superadmin|system')->group(function () {
            Route::get('/dashboard/transmissoes', [LiveStreamControlController::class, 'index']);
        });

        Route::middleware('role:leader|church_leader|superadmin|system')->group(function () {
            Route::prefix('dashboard/eventos/{event}/conteudos')->group(function () {
                Route::get('/', [EventContentController::class, 'index']);
                Route::get('/publicacoes/criar', [EventContentController::class, 'createPost']);
                Route::post('/publicacoes', [EventContentController::class, 'storePost']);
                Route::get('/publicacoes/{post}/editar', [EventContentController::class, 'editPost']);
                Route::put('/publicacoes/{post}', [EventContentController::class, 'updatePost']);
                Route::delete('/publicacoes/{post}', [EventContentController::class, 'destroyPost']);
                Route::post('/materiais', [EventContentController::class, 'storeMaterial']);
                Route::delete('/materiais/{material}', [EventContentController::class, 'destroyMaterial']);
                Route::put('/medias', [EventContentController::class, 'syncMedia']);
            });
            Route::prefix('dashboard/eventos/{event}')->group(function () {
                Route::get('/', [EventRegistrationController::class, 'show'])->whereUlid('event');
                Route::post('/inscritos', [EventRegistrationController::class, 'store'])->whereUlid('event');
                Route::put('/inscritos/{registration}', [EventRegistrationController::class, 'update'])->whereUlid('event');
                Route::get('/inscritos/exportar/{format}', [EventRegistrationController::class, 'export'])->whereUlid('event');
                Route::get('/inscritos/{registration}/pdf', [EventRegistrationController::class, 'individualPdf'])->whereUlid('event');
            });
        });
    }

    // // Categories (Categorias - Baseado no api.json)
    // Route::get('/categories', function () { return Inertia::render('Categories/Index'); })->name('categories.index');
});

require __DIR__.'/settings.php';
