<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ChurchPermission;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Models\ChurchRole;
use App\Models\UserProfile;
use App\Services\ChurchNetworkService;
use App\Support\ChurchAccess;
use App\Support\ChurchDomainContext;
use App\Support\ChurchPermissionResolver;
use App\Support\ChurchTerminology;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ChurchRoleController extends Controller
{
    public function __construct(
        private readonly ChurchDomainContext $domainContext,
        private readonly ChurchPermissionResolver $resolver,
        private readonly ChurchNetworkService $network,
        private readonly ChurchTerminology $terminology,
    ) {}

    public function index(Request $request): Response
    {
        $church = $this->resolveTargetChurch($request);
        $this->authorizeRolesManagement($request, $church->id);

        $available = $this->resolver->availableRolesForChurch($church->id);
        $bySlug = $available->keyBy('slug');
        $resolvedTerminology = $this->terminology->resolvedForChurch($church);

        $rolesPayload = [];

        // 1. Built-in church roles (always visible, customizable per church and inherited by branches).
        foreach (ChurchPermission::churchManageableBaseRoles() as $baseRole) {
            $slug = $baseRole->value;
            /** @var ChurchRole|null $override */
            $override = $bySlug->get($slug);
            $isInherited = $override !== null && $override->church_id !== $church->id;
            $membersCount = UserProfile::query()
                ->where('church_id', $church->id)
                ->where(function ($query) use ($override, $slug): void {
                    if ($override !== null) {
                        $query->where('church_role_id', $override->id)
                            ->orWhere(function ($q2) use ($slug): void {
                                $q2->whereNull('church_role_id')
                                    ->whereHas('user', fn ($u) => $u->where('role', $slug));
                            });
                    } else {
                        $query->whereNull('church_role_id')
                            ->whereHas('user', fn ($u) => $u->where('role', $slug));
                    }
                })
                ->count();

            $rolesPayload[] = [
                'id' => $override?->id ?? "default:{$slug}",
                'slug' => $slug,
                'name' => $override?->name ?? ($resolvedTerminology['roles'][$slug]['label'] ?? $slug),
                'description' => $override?->description ?? '',
                'base_role' => $slug,
                'is_system_default' => true,
                'is_customized' => $override !== null,
                'is_inherited' => $isInherited,
                'source_church_name' => $override?->church?->name ?? $church->name,
                'can_edit' => ! $isInherited,
                'can_delete' => false,
                'permissions' => $override !== null
                    ? array_values($override->permissions ?? [])
                    : ChurchPermission::defaultsForRole($baseRole),
                'members_count' => $membersCount,
            ];
        }

        // 2. Custom roles (own church + inherited from headquarters/ancestors).
        $builtInSlugs = array_map(static fn (UserRole $r): string => $r->value, ChurchPermission::churchManageableBaseRoles());
        foreach ($available as $customRole) {
            if (in_array($customRole->slug, $builtInSlugs, true)) {
                continue;
            }

            $isInherited = $customRole->church_id !== $church->id;
            $membersCount = UserProfile::query()
                ->where('church_id', $church->id)
                ->where('church_role_id', $customRole->id)
                ->count();

            $rolesPayload[] = [
                'id' => $customRole->id,
                'slug' => $customRole->slug,
                'name' => $customRole->name,
                'description' => $customRole->description ?? '',
                'base_role' => $customRole->base_role,
                'is_system_default' => false,
                'is_customized' => true,
                'is_inherited' => $isInherited,
                'source_church_name' => $customRole->church?->name ?? $church->name,
                'can_edit' => ! $isInherited,
                'can_delete' => ! $isInherited,
                'permissions' => array_values($customRole->permissions ?? []),
                'members_count' => $membersCount,
            ];
        }

        return Inertia::render('Admin/Roles', [
            'church' => [
                'id' => $church->id,
                'name' => $church->name,
            ],
            'roles' => $rolesPayload,
            'catalog' => ChurchPermission::catalog(),
            'presets' => ChurchPermission::churchRolePresets(),
            'baseRoles' => array_map(
                static fn (UserRole $r): array => [
                    'value' => $r->value,
                    'label' => $resolvedTerminology['roles'][$r->value]['label'] ?? $r->value,
                ],
                ChurchPermission::churchManageableBaseRoles(),
            ),
            'hasBranches' => count($this->network->descendantIds($church)) > 0,
            'hasParent' => count($this->network->ancestorIds($church)) > 0,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $church = $this->resolveTargetChurch($request);
        $this->authorizeRolesManagement($request, $church->id);

        $validated = $this->validateRolePayload($request);
        $baseSlug = Str::slug($validated['name']) ?: 'role';
        $builtInSlugs = array_map(static fn (UserRole $r): string => $r->value, UserRole::cases());
        if (in_array($baseSlug, $builtInSlugs, true)) {
            $baseSlug .= '-custom';
        }

        $slug = $baseSlug;
        $suffix = 2;
        while (ChurchRole::query()->where('church_id', $church->id)->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        $role = ChurchRole::query()->create([
            'church_id' => $church->id,
            'slug' => $slug,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'base_role' => $validated['base_role'],
            'is_system_default' => false,
            'permissions' => $validated['permissions'],
        ]);

        return response()->json($role, 201);
    }

    public function update(Request $request, string $roleIdentifier): JsonResponse
    {
        $church = $this->resolveTargetChurch($request);
        $this->authorizeRolesManagement($request, $church->id);

        $validated = $this->validateRolePayload($request);
        $permissions = $validated['permissions'];

        // Built-in default override: identifier like "default:leader"
        if (str_starts_with($roleIdentifier, 'default:')) {
            $slug = substr($roleIdentifier, 8);
            $manageableSlugs = array_map(static fn (UserRole $r): string => $r->value, ChurchPermission::churchManageableBaseRoles());
            abort_unless(in_array($slug, $manageableSlugs, true), 403);

            // Prevent locking church_leader out of dashboard/roles management.
            if ($slug === UserRole::CHURCH_LEADER->value) {
                $permissions = array_values(array_unique([
                    ...$permissions,
                    ChurchPermission::DASHBOARD_ACCESS->value,
                    ChurchPermission::ROLES_MANAGE->value,
                ]));
            }

            $role = ChurchRole::query()->updateOrCreate(
                [
                    'church_id' => $church->id,
                    'slug' => $slug,
                ],
                [
                    'name' => $validated['name'],
                    'description' => $validated['description'] ?? null,
                    'base_role' => $slug,
                    'is_system_default' => true,
                    'permissions' => $permissions,
                ],
            );

            return response()->json($role);
        }

        $role = ChurchRole::query()->findOrFail($roleIdentifier);

        // Strict anti-bypass: only the owning church (or SYSTEM) may edit this role.
        abort_unless($role->church_id === $church->id, 403);

        if ($role->is_system_default && $role->slug === UserRole::CHURCH_LEADER->value) {
            $permissions = array_values(array_unique([
                ...$permissions,
                ChurchPermission::DASHBOARD_ACCESS->value,
                ChurchPermission::ROLES_MANAGE->value,
            ]));
        }

        $role->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'base_role' => $role->is_system_default ? $role->slug : $validated['base_role'],
            'permissions' => $permissions,
        ]);

        return response()->json($role->refresh());
    }

    public function destroy(Request $request, ChurchRole $churchRole): JsonResponse
    {
        $church = $this->resolveTargetChurch($request);
        $this->authorizeRolesManagement($request, $church->id);

        // Only custom roles owned by this church may be deleted (never inherited or system defaults).
        abort_if($churchRole->church_id !== $church->id || $churchRole->is_system_default, 403);

        UserProfile::query()
            ->where('church_role_id', $churchRole->id)
            ->update(['church_role_id' => null]);

        $churchRole->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array{name: string, description: string|null, base_role: string, permissions: list<string>}
     */
    private function validateRolePayload(Request $request): array
    {
        $manageableBaseRoles = array_map(
            static fn (UserRole $r): string => $r->value,
            ChurchPermission::churchManageableBaseRoles(),
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'base_role' => ['required', 'string', Rule::in($manageableBaseRoles)],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(ChurchPermission::allValues())],
        ]);

        return [
            'name' => trim($validated['name']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'base_role' => $validated['base_role'],
            'permissions' => array_values(array_unique($validated['permissions'])),
        ];
    }

    private function resolveTargetChurch(Request $request): Church
    {
        $user = $request->user();
        $churchId = $this->domainContext->churchId() ?? ChurchAccess::homeChurchId($user);

        abort_unless(is_string($churchId) && $churchId !== '', 422, __('church.context_required'));

        return Church::query()->findOrFail($churchId);
    }

    private function authorizeRolesManagement(Request $request, string $churchId): void
    {
        abort_unless(
            $this->churchAccess()->hasPermission($request->user(), $churchId, ChurchPermission::ROLES_MANAGE),
            403,
        );
    }
}
