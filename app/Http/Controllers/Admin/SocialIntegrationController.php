<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SocialPlatform;
use App\Enums\SocialPostStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Jobs\PublishPostToMetaJob;
use App\Models\Church;
use App\Models\SocialAccount;
use App\Models\SocialPostPublication;
use App\Services\Social\MetaGraphClient;
use App\Support\ChurchDomainContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SocialIntegrationController extends Controller
{
    public function __construct(
        private readonly ChurchDomainContext $domainContext,
        private readonly MetaGraphClient $meta,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless($this->meta->isConfigured(), 404);

        $church = $this->resolveManagedChurch($request);
        $user = $request->user();
        $isGlobalAdministrator = $user?->role === UserRole::SYSTEM;
        $scopeChurchIds = $this->churchAccess()->scopeChurchIds($user);

        $accounts = SocialAccount::query()
            ->where('church_id', $church->id)
            ->orderBy('platform')
            ->get()
            ->map(fn (SocialAccount $account): array => $account->toPublicArray());

        $publications = SocialPostPublication::query()
            ->where('church_id', $church->id)
            ->with('post:id,title,slug,visibility')
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (SocialPostPublication $publication): array => [
                'id' => $publication->id,
                'post_id' => $publication->post_id,
                'post_title' => $publication->post?->title ?? '',
                'platform' => $publication->platform instanceof SocialPlatform ? $publication->platform->value : (string) $publication->platform,
                'external_post_id' => $publication->external_post_id,
                'permalink' => $publication->permalink,
                'status' => $publication->status instanceof SocialPostStatus ? $publication->status->value : (string) $publication->status,
                'scheduled_at' => $publication->scheduled_at?->toIso8601String(),
                'published_at' => $publication->published_at?->toIso8601String(),
                'error_message' => $publication->error_message,
                'metrics' => $publication->metrics,
                'metrics_synced_at' => $publication->metrics_synced_at?->toIso8601String(),
            ]);

        $pendingPages = collect($request->session()->get('meta_pending_pages', []))
            ->map(fn (array $page): array => [
                'id' => $page['id'],
                'name' => $page['name'],
                'instagram_username' => $page['instagram_business_account']['username'] ?? null,
            ])
            ->values()
            ->all();

        return Inertia::render('Admin/SocialMedia', [
            'church' => $church->only(['id', 'name']),
            'churches' => $isGlobalAdministrator
                ? Church::query()->orderBy('name')->get(['id', 'name'])
                : (count($scopeChurchIds) > 1
                    ? Church::query()->whereIn('id', $scopeChurchIds)->orderBy('name')->get(['id', 'name'])
                    : []),
            'metaConfigured' => $this->meta->isConfigured(),
            'accounts' => $accounts,
            'publications' => $publications,
            'pendingPages' => $pendingPages,
        ]);
    }

    public function oauthRedirect(Request $request): RedirectResponse
    {
        $church = $this->resolveManagedChurch($request);

        if (! $this->meta->isConfigured()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('social.meta_not_configured')]);

            return redirect()->route('admin.social.index', ['church_id' => $church->id]);
        }

        $state = Str::random(40);
        $request->session()->put('meta_oauth_state', $state);
        $request->session()->put('meta_oauth_church_id', $church->id);

        return redirect()->away(
            $this->meta->authorizationUrl($state, $this->redirectUri()),
        );
    }

    public function oauthCallback(Request $request): RedirectResponse
    {
        $expectedState = (string) $request->session()->pull('meta_oauth_state', '');
        $churchId = (string) $request->session()->pull('meta_oauth_church_id', '');

        if ($expectedState === '' || ! hash_equals($expectedState, (string) $request->input('state', ''))) {
            abort(403, __('social.oauth_invalid_state'));
        }

        $church = Church::query()->findOrFail($churchId);
        abort_unless(
            $this->churchAccess()->canManageChurch($request->user(), $church->id, [UserRole::MEDIA, UserRole::CHURCH_LEADER]),
            403,
        );

        $code = (string) $request->input('code', '');

        if ($code === '') {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('social.oauth_failed')]);

            return redirect()->route('admin.social.index', ['church_id' => $church->id]);
        }

        try {
            $tokenData = $this->meta->exchangeCodeForLongLivedToken($code, $this->redirectUri());
            $pages = $this->meta->fetchManagedPages($tokenData['access_token']);
        } catch (Throwable $exception) {
            report($exception);
            Inertia::flash('toast', ['type' => 'error', 'message' => __('social.oauth_failed')]);

            return redirect()->route('admin.social.index', ['church_id' => $church->id]);
        }

        if ($pages === []) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('social.no_pages_found')]);

            return redirect()->route('admin.social.index', ['church_id' => $church->id]);
        }

        if (count($pages) === 1) {
            $this->persistPageAccounts($church, $request->user()->id, $pages[0], $tokenData['expires_at']);
            Inertia::flash('toast', ['type' => 'success', 'message' => __('social.connected')]);

            return redirect()->route('admin.social.index', ['church_id' => $church->id]);
        }

        $request->session()->put('meta_pending_pages', $pages);
        $request->session()->put('meta_pending_expires_at', $tokenData['expires_at']?->toIso8601String());

        return redirect()->route('admin.social.index', ['church_id' => $church->id]);
    }

    public function connectPage(Request $request): RedirectResponse
    {
        $church = $this->resolveManagedChurch($request);
        $validated = $request->validate([
            'page_id' => ['required', 'string'],
        ]);

        /** @var list<array<string, mixed>> $pages */
        $pages = $request->session()->get('meta_pending_pages', []);
        $selectedPage = collect($pages)->firstWhere('id', $validated['page_id']);

        if (! is_array($selectedPage)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('social.page_selection_expired')]);

            return redirect()->route('admin.social.index', ['church_id' => $church->id]);
        }

        $expiresAtRaw = $request->session()->get('meta_pending_expires_at');
        $expiresAt = is_string($expiresAtRaw) ? \Illuminate\Support\Carbon::parse($expiresAtRaw) : null;

        $this->persistPageAccounts($church, $request->user()->id, $selectedPage, $expiresAt);

        $request->session()->forget(['meta_pending_pages', 'meta_pending_expires_at']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('social.connected')]);

        return redirect()->route('admin.social.index', ['church_id' => $church->id]);
    }

    public function destroyAccount(Request $request, SocialAccount $socialAccount): RedirectResponse
    {
        abort_unless(
            $this->churchAccess()->canManageChurch($request->user(), $socialAccount->church_id, [UserRole::MEDIA, UserRole::CHURCH_LEADER]),
            403,
        );

        $churchId = $socialAccount->church_id;
        $socialAccount->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('social.disconnected')]);

        return redirect()->route('admin.social.index', ['church_id' => $churchId]);
    }

    public function retryPublication(Request $request, SocialPostPublication $publication): RedirectResponse
    {
        abort_unless(
            $this->churchAccess()->canManageChurch($request->user(), $publication->church_id, [UserRole::MEDIA, UserRole::CHURCH_LEADER]),
            403,
        );

        $publication->update([
            'status' => SocialPostStatus::PENDING,
            'error_message' => null,
        ]);

        PublishPostToMetaJob::dispatch($publication->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('social.retry_queued')]);

        return redirect()->route('admin.social.index', ['church_id' => $publication->church_id]);
    }

    public function syncMetrics(Request $request, SocialPostPublication $publication): RedirectResponse
    {
        abort_unless(
            $this->churchAccess()->canManageChurch($request->user(), $publication->church_id, [UserRole::MEDIA, UserRole::CHURCH_LEADER]),
            403,
        );

        if ($publication->external_post_id && $publication->socialAccount) {
            try {
                $metrics = $this->meta->fetchPostMetrics($publication->socialAccount, $publication->external_post_id);
                $publication->update([
                    'metrics' => $metrics,
                    'metrics_synced_at' => now(),
                ]);
                Inertia::flash('toast', ['type' => 'success', 'message' => __('social.metrics_synced')]);
            } catch (Throwable $exception) {
                report($exception);
                Inertia::flash('toast', ['type' => 'error', 'message' => __('social.metrics_sync_failed')]);
            }
        }

        return redirect()->route('admin.social.index', ['church_id' => $publication->church_id]);
    }

    public function destroyPublication(Request $request, SocialPostPublication $publication): RedirectResponse
    {
        abort_unless(
            $this->churchAccess()->canManageChurch($request->user(), $publication->church_id, [UserRole::MEDIA, UserRole::CHURCH_LEADER]),
            403,
        );

        if ($publication->external_post_id && $publication->socialAccount) {
            try {
                $this->meta->deletePost($publication->socialAccount, $publication->external_post_id);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $churchId = $publication->church_id;
        $publication->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('social.publication_deleted')]);

        return redirect()->route('admin.social.index', ['church_id' => $churchId]);
    }

    private function resolveManagedChurch(Request $request): Church
    {
        $user = $request->user();
        $isGlobalAdministrator = $user?->role === UserRole::SYSTEM;
        $managerRoles = [UserRole::MEDIA, UserRole::CHURCH_LEADER];
        $requestedChurchId = $request->string('church_id')->toString();

        $church = $requestedChurchId !== ''
            && $this->churchAccess()->canManageChurch($user, $requestedChurchId, $managerRoles)
            ? Church::query()->findOrFail($requestedChurchId)
            : $this->domainContext->church();

        $church ??= $user?->church;
        $church ??= $isGlobalAdministrator ? Church::query()->orderBy('name')->first() : null;

        abort_unless($church instanceof Church, 422, __('church.context_required'));
        abort_unless($this->churchAccess()->canManageChurch($user, $church->id, $managerRoles), 403);

        return $church;
    }

    /**
     * @param  array<string, mixed>  $page
     */
    private function persistPageAccounts(
        Church $church,
        string $userId,
        array $page,
        ?\Illuminate\Support\Carbon $expiresAt,
    ): void {
        SocialAccount::query()->updateOrCreate(
            [
                'church_id' => $church->id,
                'platform' => SocialPlatform::FACEBOOK->value,
            ],
            [
                'external_id' => (string) $page['id'],
                'name' => (string) $page['name'],
                'username' => null,
                'page_id' => (string) $page['id'],
                'access_token' => (string) $page['access_token'],
                'token_expires_at' => $expiresAt,
                'is_active' => true,
                'connected_by_id' => $userId,
            ],
        );

        $ig = $page['instagram_business_account'] ?? null;

        if (is_array($ig) && ! empty($ig['id'])) {
            SocialAccount::query()->updateOrCreate(
                [
                    'church_id' => $church->id,
                    'platform' => SocialPlatform::INSTAGRAM->value,
                ],
                [
                    'external_id' => (string) $ig['id'],
                    'name' => (string) ($ig['name'] ?: $ig['username'] ?: $page['name']),
                    'username' => $ig['username'] ?? null,
                    'page_id' => (string) $page['id'],
                    'access_token' => (string) $page['access_token'],
                    'token_expires_at' => $expiresAt,
                    'is_active' => true,
                    'connected_by_id' => $userId,
                ],
            );
        }
    }

    private function redirectUri(): string
    {
        $configured = (string) config('services.meta.redirect_uri');

        return $configured !== '' ? $configured : route('admin.social.oauth.callback');
    }
}
