<?php

namespace App\Support;

use App\Enums\ChurchPermission;
use App\Enums\UserRole;
use App\Models\ChurchRole;
use App\Models\User;
use App\Services\ChurchNetworkService;
use Illuminate\Support\Collection;

/**
 * Dynamic church-scoped role & permission resolver.
 *
 * Security invariants:
 * - SYSTEM and SUPERADMIN are platform/community roles and can NEVER be altered
 *   or overridden by church-level roles.
 * - A church user can only hold a ChurchRole owned by their own home church or
 *   one of its valid network ancestors (headquarters -> branch inheritance).
 *   Unrelated churches can never inject or bypass roles across tenants.
 * - Permissions only apply to churches the user can reach via ChurchAccess
 *   (own church and its descendants).
 * - Treasury management and payment gateway management are strictly bound to
 *   the user's own home church (never SYSTEM, never cross-church).
 */
final class ChurchPermissionResolver
{
    /** @var array<string, list<string>> */
    private array $grantCache = [];

    /** @var array<string, list<string>> */
    private array $ancestorCache = [];

    public function __construct(
        private readonly ChurchAccess $churchAccess,
        private readonly ChurchNetworkService $network,
    ) {}

    /**
     * Resolve effective permissions for a user in the given church context.
     *
     * @return list<string>
     */
    public function permissionsFor(?User $user, ?string $churchId): array
    {
        if (! $user instanceof User) {
            return [];
        }

        $role = $user->role instanceof UserRole ? $user->role : UserRole::from((string) $user->role);

        // Platform / community roles are never controlled by church roles.
        if ($role === UserRole::SYSTEM) {
            return ChurchPermission::defaultsForRole(UserRole::SYSTEM);
        }

        if ($role === UserRole::SUPERADMIN) {
            return ChurchPermission::defaultsForRole(UserRole::SUPERADMIN);
        }

        if (! is_string($churchId) || $churchId === '') {
            $churchId = ChurchAccess::homeChurchId($user);
        }

        if ($churchId === null || ! $this->churchAccess->canReachChurch($user, $churchId)) {
            return [];
        }

        $overrides = $user->profile?->permission_overrides;
        $overridesHash = is_array($overrides) ? md5((string) json_encode($overrides)) : 'none';
        $cacheKey = $user->id.':'.$churchId.':'.($user->profile?->church_role_id ?? 'default').':'.$overridesHash;

        if (array_key_exists($cacheKey, $this->grantCache)) {
            return $this->grantCache[$cacheKey];
        }

        $homeChurchId = ChurchAccess::homeChurchId($user);
        $validOwnerIds = $homeChurchId !== null
            ? [$homeChurchId, ...$this->ancestorIds($homeChurchId)]
            : [];

        $grants = null;

        // 1. Custom/assigned ChurchRole on user's profile (only if owned by home church or valid ancestor).
        $assignedRoleId = $user->profile?->church_role_id;
        if (is_string($assignedRoleId) && $assignedRoleId !== '' && $validOwnerIds !== []) {
            $assignedRole = ChurchRole::query()
                ->whereKey($assignedRoleId)
                ->whereIn('church_id', $validOwnerIds)
                ->first();

            if ($assignedRole instanceof ChurchRole) {
                $grants = $this->sanitizePermissions($assignedRole->permissions);
            }
        }

        // 2. Church or ancestor override for the user's built-in role slug.
        if ($grants === null && $validOwnerIds !== []) {
            $override = $this->findDefaultRoleOverride($validOwnerIds, $role->value);
            if ($override instanceof ChurchRole) {
                $grants = $this->sanitizePermissions($override->permissions);
            }
        }

        // 3. Fallback to legacy defaults matching current application behavior.
        if ($grants === null) {
            $grants = ChurchPermission::defaultsForRole($role);
        }

        // 4. Per-user permission overrides (+grant / -revoke) on top of the role.
        if (is_array($overrides)) {
            $extraGrants = $this->sanitizePermissions($overrides['grant'] ?? []);
            $revoked = $this->sanitizePermissions($overrides['revoke'] ?? []);

            if ($extraGrants !== []) {
                $grants = array_values(array_unique([...$grants, ...$extraGrants]));
            }
            if ($revoked !== []) {
                $grants = array_values(array_diff($grants, $revoked));
            }
        }

        // Financial isolation: treasury & payment gateways are only manageable in the user's own home church.
        if ($homeChurchId !== $churchId) {
            $grants = array_values(array_diff($grants, [
                ChurchPermission::TREASURY_MANAGE->value,
                ChurchPermission::PAYMENTS_MANAGE->value,
            ]));
        }

        return $this->grantCache[$cacheKey] = $grants;
    }

    public function hasPermission(?User $user, ?string $churchId, ChurchPermission|string $permission): bool
    {
        $key = $permission instanceof ChurchPermission ? $permission->value : $permission;

        return in_array($key, $this->permissionsFor($user, $churchId), true);
    }

    /**
     * @param  list<ChurchPermission|string>  $permissions
     */
    public function hasAnyPermission(?User $user, ?string $churchId, array $permissions): bool
    {
        $grants = $this->permissionsFor($user, $churchId);

        foreach ($permissions as $permission) {
            $key = $permission instanceof ChurchPermission ? $permission->value : $permission;
            if (in_array($key, $grants, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * All custom + overridden roles available to a church: its own roles plus
     * roles inherited from headquarters/ancestors in the network hierarchy.
     *
     * @return Collection<int, ChurchRole>
     */
    public function availableRolesForChurch(string $churchId): Collection
    {
        $ancestors = $this->ancestorIds($churchId);
        $ownerIds = [$churchId, ...$ancestors];

        $roles = ChurchRole::query()
            ->whereIn('church_id', $ownerIds)
            ->with('church:id,name')
            ->orderByDesc('is_system_default')
            ->orderBy('name')
            ->get();

        // If both a church and an ancestor define the same slug, prefer the closest one.
        $orderMap = array_flip($ownerIds);

        return $roles
            ->sortBy(fn (ChurchRole $role): int => $orderMap[$role->church_id] ?? 999)
            ->unique('slug')
            ->values();
    }

    /**
     * Validate that a church_role_id belongs to the target church or one of its
     * valid network ancestors (anti-bypass guard).
     */
    public function isRoleValidForChurch(string $churchRoleId, string $targetChurchId): bool
    {
        $ownerIds = [$targetChurchId, ...$this->ancestorIds($targetChurchId)];

        return ChurchRole::query()
            ->whereKey($churchRoleId)
            ->whereIn('church_id', $ownerIds)
            ->exists();
    }

    /** @return list<string> */
    public function ancestorIds(string $churchId): array
    {
        if (! array_key_exists($churchId, $this->ancestorCache)) {
            $this->ancestorCache[$churchId] = $this->network->ancestorIds($churchId);
        }

        return $this->ancestorCache[$churchId];
    }

    /**
     * @param  list<string>  $orderedOwnerIds
     */
    private function findDefaultRoleOverride(array $orderedOwnerIds, string $slug): ?ChurchRole
    {
        $candidates = ChurchRole::query()
            ->whereIn('church_id', $orderedOwnerIds)
            ->where('is_system_default', true)
            ->where('slug', $slug)
            ->get()
            ->keyBy('church_id');

        foreach ($orderedOwnerIds as $ownerId) {
            if ($candidates->has($ownerId)) {
                return $candidates->get($ownerId);
            }
        }

        return null;
    }

    /**
     * @param  mixed  $raw
     * @return list<string>
     */
    private function sanitizePermissions(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $allowed = ChurchPermission::allValues();

        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $v): string => (string) $v, $raw),
            static fn (string $perm): bool => in_array($perm, $allowed, true),
        )));
    }
}
