<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Support\ChurchAccess;
use App\Support\ChurchDomainContext;
use App\Support\ChurchMailManager;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveChurchDomain
{
    public function __construct(
        private readonly ChurchDomainContext $context,
        private readonly ChurchMailManager $mailManager,
        private readonly ChurchAccess $access,
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/internal/media/*')) {
            return $next($request);
        }

        $this->context->resolve($request);
        $church = $this->context->church();

        if ($this->context->isMainDomain()
            && $church
            && ($request->boolean('pwa') || $request->header('X-PWA-APP') === '1')) {
            cookie()->queue(cookie('ncapp_pwa_church_id', $church->id, 60 * 24 * 15));
        }

        $church
            ? $this->mailManager->configureFor($church)
            : $this->mailManager->reset();
        $user = $request->user();

        $isSystem = $user?->role === UserRole::SYSTEM;
        $canReachChurch = $church !== null && $this->access->canReachChurch($user, $church->id);

        if ($user && ! $isSystem && $this->isDashboardRequest($request)) {
            $isUnassignedChurchDashboard = $church === null
                && $user->profile?->church_id !== null
                && blank($user->church?->domain);
            // Community leadership has a dashboard on the portal for community
            // tools only; it never selects a church there.
            $isCommunityDashboard = $church === null
                && $this->context->isMainDomain()
                && $user->role === UserRole::SUPERADMIN;

            abort_unless(
                $canReachChurch || $isUnassignedChurchDashboard || $isCommunityDashboard,
                403,
                __('auth.church_membership_required'),
            );
        }

        if (! $church || ! $user || $isSystem || $canReachChurch) {
            return $next($request);
        }

        if ($this->isPublicChurchRoute($request)) {
            return $next($request);
        }

        return $this->restrictedResponse($request);
    }

    private function isDashboardRequest(Request $request): bool
    {
        return $request->is('dashboard', 'dashboard/*');
    }

    private function isPublicChurchRoute(Request $request): bool
    {
        if ($request->is('settings', 'settings/*')) {
            return true;
        }

        $route = $request->route();

        if (! $route) {
            return false;
        }

        $routeName = $route->getName();
        $publicRouteNames = [
            'home',
            'sitemap',
            'robots',
            'legacy.legal.privacy',
            'legacy.wiki',
            'wiki.index',
            'wiki.show',
            'legacy.communities.show',
            'communities.show',
            'groups.index',
            'treasury.show',
            'treasury.contribute',
            'store.index',
            'store.checkout',
            'api.coupons.validate',
            'api.webhooks.payments',
            'events.index',
            'events.show',
            'events.register',
            'events.private-area',
            'posts.public.index',
            'posts.public.show',
            'gallery.index',
            'gallery.download',
            'library.index',
            'library.bible',
            'library.hymnal',
            'library.harpa',
            'library.show',
            'bible.offline',
            'bible.search',
            'bible.books',
            'bible.chapters',
            'bible.chapter',
            'hymnal.collections',
            'hymnal.hymns',
            'live-streams.show',
            'secure-file',
            'pwa.manifest',
            'pwa.service-worker',
            'branding.logo',
            'branding.icon',
            'branding.favicon',
            'branding.favicon-svg',
            'branding.apple-touch-icon',
            'push-subscriptions.store',
            'push-subscriptions.destroy',
            'church.membership.switch',
            'church.membership.decline',
            'logout',
        ];

        if (in_array($routeName, $publicRouteNames, true)) {
            return true;
        }

        return in_array($route->getActionName(), [
            'App\\Http\\Controllers\\CommentController@store',
            'App\\Http\\Controllers\\CommentController@update',
            'App\\Http\\Controllers\\CommentController@destroy',
            'App\\Http\\Controllers\\ReactionController@store',
            'App\\Http\\Controllers\\ReactionController@destroy',
            'App\\Http\\Controllers\\EventController@checkin',
            'App\\Http\\Controllers\\FormResponseController@store',
            'App\\Http\\Controllers\\PrayerRequestController@store',
            'App\\Http\\Controllers\\ClassroomController@index',
            'App\\Http\\Controllers\\ClassroomController@checkIn',
            'App\\Http\\Controllers\\ClassroomController@checkOut',
        ], true);
    }

    private function restrictedResponse(Request $request): Response|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('auth.church_membership_required'),
            ], 403);
        }

        return redirect()->route('home');
    }
}
