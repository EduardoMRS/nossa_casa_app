<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Support\ChurchAccess;
use App\Support\ChurchDomainContext;
use App\Support\ChurchPermissionResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureChurchPermission
{
    public function __construct(
        private readonly ChurchPermissionResolver $resolver,
        private readonly ChurchDomainContext $domainContext,
    ) {}

    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $user = $request->user();

        if (! $user) {
            return $request->expectsJson()
                ? response()->json(['message' => __('common.errors.unauthenticated')], 401)
                : redirect()->route('login');
        }

        $required = array_values(array_filter(array_map('trim', explode('|', $permissions))));

        // SYSTEM bypasses every permission except financial/payment ones (handled by resolver).
        if ($user->role === UserRole::SYSTEM) {
            $churchId = $this->domainContext->churchId() ?? ChurchAccess::homeChurchId($user);
            if ($required === [] || $this->resolver->hasAnyPermission($user, $churchId, $required)) {
                return $next($request);
            }

            return $this->deny($request);
        }

        // SUPERADMIN on the main portal domain keeps access to platform/community dashboard.
        if ($user->role === UserRole::SUPERADMIN && $this->domainContext->isMainDomain()) {
            $churchId = $this->domainContext->churchId() ?? ChurchAccess::homeChurchId($user);
            if ($required === [] || $this->resolver->hasAnyPermission($user, $churchId, $required)) {
                return $next($request);
            }
        }

        $churchId = $this->domainContext->churchId() ?? ChurchAccess::homeChurchId($user);

        if ($churchId === null || ! $this->resolver->hasAnyPermission($user, $churchId, $required)) {
            return $this->deny($request);
        }

        return $next($request);
    }

    private function deny(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => __('common.errors.forbidden')], 403);
        }

        abort(403);
    }
}
