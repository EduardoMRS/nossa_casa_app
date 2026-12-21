<?php

namespace App\Http\Controllers;

use App\Enums\ChurchPermission;
use App\Enums\UserRole;
use App\Models\ChurchRole;
use App\Models\User;
use App\Support\ChurchAccess;
use App\Support\ChurchDomainContext;
use App\Support\ChurchPermissionResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    /** @var array<int, UserRole> */
    private const USER_MANAGER_ROLES = [UserRole::CHURCH_LEADER];

    public function index(Request $request)
    {
        $user = $request->user();

        $users = User::with(['profile', 'church'])
            ->when(
                ! ChurchAccess::isSystem($user),
                fn ($query) => $query->whereHas(
                    'profile',
                    fn ($profile) => $profile->whereIn('church_id', $this->churchAccess()->scopeChurchIds($user)),
                ),
            )
            ->paginate(15);
        $users->getCollection()->each(fn (User $user) => $user->church?->localize());

        return response()->json($users);
    }

    public function store(Request $request)
    {
        $this->ensureRoleCanBeAssigned($request, (string) $request->input('role'));

        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'birth_date' => 'nullable|date',
            'role' => ['required', Rule::enum(UserRole::class)],
            'church_id' => 'nullable|string|exists:churches,id',
            'church_role_id' => 'nullable|string|exists:church_roles,id',
            'permission_overrides' => 'nullable|array',
            'permission_overrides.grant' => 'sometimes|array',
            'permission_overrides.grant.*' => ['string', Rule::in(ChurchPermission::allValues())],
            'permission_overrides.revoke' => 'sometimes|array',
            'permission_overrides.revoke.*' => ['string', Rule::in(ChurchPermission::allValues())],
            'phone' => ['nullable', 'string', 'max:30'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'location_lang' => ['nullable', 'string', 'max:10'],
        ]);

        // A user is always created inside a church the actor manages.
        $validated['church_id'] ??= ChurchAccess::homeChurchId($request->user());
        $this->ensureCanManageChurchUsers($request, $validated['church_id']);
        $validated = $this->applyValidatedChurchRole($request, $validated, $validated['church_id']);
        $validated = $this->applyValidatedPermissionOverrides($request, $validated, $validated['church_id']);

        $validated['password'] = Hash::make($validated['password']);
        $profile = collect($validated)->only(['church_id', 'church_role_id', 'permission_overrides', 'phone', 'gender', 'location_lang'])->all();
        unset($validated['church_id'], $validated['church_role_id'], $validated['permission_overrides'], $validated['phone'], $validated['gender'], $validated['location_lang']);

        $user = User::create($validated);
        $user->profile()->updateOrCreate(['user_id' => $user->id], $profile);

        return response()->json($user->load(['profile.churchRole', 'church']), 201);
    }

    public function show(Request $request, string $id)
    {
        $user = User::with(['profile.churchRole', 'church'])->findOrFail($id);
        $this->ensureCanManage($request, $user);
        $user->church?->localize();

        return response()->json($user);
    }

    public function update(Request $request, string $id)
    {
        $user = User::findOrFail($id);
        $this->ensureCanManage($request, $user);

        $validated = $request->validate([
            'first_name' => 'sometimes|required|string|max:255',
            'last_name' => 'sometimes|required|string|max:255',
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'password' => 'nullable|string|min:8|confirmed',
            'birth_date' => 'nullable|date',
            'role' => ['sometimes', 'required', Rule::enum(UserRole::class)],
            'church_id' => 'nullable|string|exists:churches,id',
            'church_role_id' => 'nullable|string|exists:church_roles,id',
            'permission_overrides' => 'nullable|array',
            'permission_overrides.grant' => 'sometimes|array',
            'permission_overrides.grant.*' => ['string', Rule::in(ChurchPermission::allValues())],
            'permission_overrides.revoke' => 'sometimes|array',
            'permission_overrides.revoke.*' => ['string', Rule::in(ChurchPermission::allValues())],
            'phone' => ['nullable', 'string', 'max:30'],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'location_lang' => ['nullable', 'string', 'max:10'],
        ]);

        if (isset($validated['role'])) {
            $this->ensureRoleCanBeAssigned($request, $validated['role']);
        }

        // Moving a user is only allowed into another church the actor manages.
        $targetChurchId = array_key_exists('church_id', $validated) && $validated['church_id'] !== null
            ? $validated['church_id']
            : ChurchAccess::homeChurchId($user);

        if (array_key_exists('church_id', $validated) && $validated['church_id'] !== null) {
            $this->ensureCanManageChurchUsers($request, $validated['church_id']);
        }

        $validated = $this->applyValidatedChurchRole($request, $validated, $targetChurchId);
        $validated = $this->applyValidatedPermissionOverrides($request, $validated, $targetChurchId);

        if (isset($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        }

        $profileKeys = ['church_id', 'church_role_id', 'permission_overrides', 'phone', 'gender', 'location_lang'];
        $profile = collect($validated)->only($profileKeys)->all();
        foreach ($profileKeys as $profileKey) {
            unset($validated[$profileKey]);
        }
        $user->update($validated);

        if ($profile !== []) {
            $user->profile()->updateOrCreate(['user_id' => $user->id], $profile);
        }

        return response()->json($user->load(['profile.churchRole', 'church']));
    }

    public function destroy(Request $request, string $id)
    {
        $user = User::findOrFail($id);
        $this->ensureCanManage($request, $user);
        abort_if(in_array($user->role, [UserRole::SYSTEM, UserRole::SUPERADMIN], true), 403, __('user.protected_delete'));
        $user->delete();

        return response()->json(null, 204);
    }

    /**
     * SYSTEM manages everyone. Church leadership manages users of its church
     * and descendant churches, never SYSTEM/SUPERADMIN accounts nor itself
     * through these endpoints.
     */
    private function ensureCanManage(Request $request, User $user): void
    {
        $actor = $request->user();

        if (ChurchAccess::isSystem($actor)) {
            return;
        }

        abort_if(in_array($user->role, [UserRole::SYSTEM, UserRole::SUPERADMIN], true), 403);
        $this->ensureCanManageChurchUsers($request, ChurchAccess::homeChurchId($user));
    }

    private function ensureCanManageChurchUsers(Request $request, ?string $churchId): void
    {
        abort_unless(
            $this->churchAccess()->hasPermission($request->user(), $churchId, ChurchPermission::USERS_MANAGE),
            403,
        );
    }

    /**
     * Validate church_role_id belongs to the user's target church or one of its
     * valid headquarters ancestors (preventing cross-church role bypass).
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function applyValidatedChurchRole(Request $request, array $validated, ?string $targetChurchId): array
    {
        if (! array_key_exists('church_role_id', $validated)) {
            return $validated;
        }

        $roleId = $validated['church_role_id'];
        if ($roleId === null || $roleId === '') {
            $validated['church_role_id'] = null;

            return $validated;
        }

        // Never attach a church role to SYSTEM or SUPERADMIN accounts.
        if (isset($validated['role']) && in_array($validated['role'], [UserRole::SYSTEM->value, UserRole::SUPERADMIN->value], true)) {
            $validated['church_role_id'] = null;

            return $validated;
        }

        abort_unless(
            is_string($targetChurchId)
            && $targetChurchId !== ''
            && app(ChurchPermissionResolver::class)->isRoleValidForChurch((string) $roleId, $targetChurchId),
            403,
        );

        $churchRole = ChurchRole::query()->findOrFail($roleId);
        $this->ensureRoleCanBeAssigned($request, $churchRole->base_role);
        $validated['role'] = $churchRole->base_role;

        return $validated;
    }

    /**
     * Validate and sanitize per-user permission overrides (+grant / -revoke).
     * Prevents privilege escalation: non-SYSTEM actors can only grant
     * permissions they themselves hold in the target church.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function applyValidatedPermissionOverrides(Request $request, array $validated, ?string $targetChurchId): array
    {
        if (! array_key_exists('permission_overrides', $validated)) {
            return $validated;
        }

        if (isset($validated['role']) && in_array($validated['role'], [UserRole::SYSTEM->value, UserRole::SUPERADMIN->value], true)) {
            $validated['permission_overrides'] = null;

            return $validated;
        }

        $raw = $validated['permission_overrides'];
        if (! is_array($raw)) {
            $validated['permission_overrides'] = null;

            return $validated;
        }

        $grant = array_values(array_unique(array_map('strval', is_array($raw['grant'] ?? null) ? $raw['grant'] : [])));
        $revoke = array_values(array_unique(array_map('strval', is_array($raw['revoke'] ?? null) ? $raw['revoke'] : [])));

        // Remove overlaps (revoke wins if accidentally sent in both).
        $grant = array_values(array_diff($grant, $revoke));

        $actor = $request->user();
        if (! ChurchAccess::isSystem($actor) && $grant !== []) {
            $actorGrants = $this->churchAccess()->permissionsFor($actor, $targetChurchId);
            $disallowed = array_diff($grant, $actorGrants);
            abort_if($disallowed !== [], 403);
        }

        $validated['permission_overrides'] = ($grant === [] && $revoke === [])
            ? null
            : ['grant' => $grant, 'revoke' => $revoke];

        return $validated;
    }

    /**
     * Only SYSTEM acting on the main portal dashboard may assign SYSTEM or
     * SUPERADMIN. Church interfaces can NEVER assign platform/support roles.
     */
    private function ensureRoleCanBeAssigned(Request $request, string $role): void
    {
        $isPortalSystem = ChurchAccess::isSystem($request->user())
            && app(ChurchDomainContext::class)->isMainDomain();

        abort_if(
            in_array($role, [UserRole::SYSTEM->value, UserRole::SUPERADMIN->value], true) && ! $isPortalSystem,
            403,
        );
    }
}
