<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { KeyRound, Pencil, Plus, Trash2 } from '@lucide/vue';
import axios from 'axios';
import { computed, ref } from 'vue';
import AdminDataTable from '@/components/AdminDataTable.vue';
import type { DataTableColumn } from '@/components/AdminDataTable.vue';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import AppModal from '@/components/AppModal.vue';
import PhoneInput from '@/components/PhoneInput.vue';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useTerminology } from '@/composables/useTerminology';
import { useI18n } from '@/lib/i18n';

type PermissionOverrides = {
    grant?: string[];
    revoke?: string[];
};

type UserItem = {
    id: string;
    first_name: string;
    last_name: string;
    email: string;
    role: string | { value: string };
    birth_date: string | null;
    church?: { id: string; name: string } | null;
    profile?: {
        phone?: string | null;
        gender?: string | null;
        location_lang?: string | null;
        church_role_id?: string | null;
        church_role?: { id: string; name: string; slug: string } | null;
        permission_overrides?: PermissionOverrides | null;
    } | null;
};
type Option = { value: string; label: string };
type ChurchOption = { id: string; name: string };
type ChurchRoleOption = {
    id: string;
    name: string;
    slug: string;
    base_role: string;
    is_inherited: boolean;
    permissions?: string[];
};
const props = defineProps<{
    users: { data: UserItem[] };
    churches: ChurchOption[];
    roles: Option[];
    churchRoles?: ChurchRoleOption[];
    permissionCatalog?: Record<string, string[]>;
    roleDefaultPermissions?: Record<string, string[]>;
    actorPermissions?: string[];
    canManageUsers?: boolean;
    stats: Array<{ label: string; value: number }>;
}>();
const users = ref([...props.users.data]);
const { t } = useI18n();
const { confirm } = useConfirmDialog();
const { roleLabel } = useTerminology();
const editing = ref<UserItem | null>(null);
const open = ref(false);
const showOverrides = ref(false);
const canManage = computed(() => props.canManageUsers !== false);
const form = ref({
    first_name: '',
    last_name: '',
    email: '',
    role: 'member',
    church_role_id: '',
    permission_overrides: {
        grant: [] as string[],
        revoke: [] as string[],
    },
    birth_date: '',
    church_id: '',
    phone: '',
    gender: '',
    location_lang: 'pt-BR',
});

const roleBaselinePermissions = computed<Set<string>>(() => {
    const map = props.roleDefaultPermissions ?? {};
    if (form.value.church_role_id && map[form.value.church_role_id]) {
        return new Set(map[form.value.church_role_id]);
    }

    return new Set(map[form.value.role] ?? []);
});

const actorPermissionSet = computed<Set<string>>(
    () => new Set(props.actorPermissions ?? []),
);

const catalogEntries = computed(() =>
    Object.entries(props.permissionCatalog ?? {}),
);

const isPermissionEffectivelyEnabled = (perm: string): boolean => {
    if (form.value.permission_overrides.revoke.includes(perm)) {
        return false;
    }
    if (form.value.permission_overrides.grant.includes(perm)) {
        return true;
    }

    return roleBaselinePermissions.value.has(perm);
};

const permissionOverrideState = (
    perm: string,
): 'granted' | 'revoked' | 'inherited' | 'none' => {
    if (form.value.permission_overrides.grant.includes(perm)) {
        return 'granted';
    }
    if (form.value.permission_overrides.revoke.includes(perm)) {
        return 'revoked';
    }
    if (roleBaselinePermissions.value.has(perm)) {
        return 'inherited';
    }

    return 'none';
};

const canTogglePermissionOverride = (perm: string): boolean => {
    const fromRole = roleBaselinePermissions.value.has(perm);
    if (fromRole) {
        return true;
    }

    return actorPermissionSet.value.size === 0 || actorPermissionSet.value.has(perm);
};

const toggleUserPermission = (perm: string): void => {
    if (!canTogglePermissionOverride(perm)) {
        return;
    }

    const fromRole = roleBaselinePermissions.value.has(perm);
    const currentlyEnabled = isPermissionEffectivelyEnabled(perm);
    const nextGrant = form.value.permission_overrides.grant.filter(
        (p) => p !== perm,
    );
    const nextRevoke = form.value.permission_overrides.revoke.filter(
        (p) => p !== perm,
    );

    if (currentlyEnabled) {
        // Turning OFF: if it came from the role, add to revoke; otherwise just remove from grant.
        if (fromRole) {
            nextRevoke.push(perm);
        }
    } else {
        // Turning ON: if it did not come from the role, add to grant; otherwise just remove from revoke.
        if (!fromRole) {
            nextGrant.push(perm);
        }
    }

    form.value.permission_overrides = {
        grant: nextGrant,
        revoke: nextRevoke,
    };
};

const resetUserOverrides = (): void => {
    form.value.permission_overrides = { grant: [], revoke: [] };
};

const overrideSummaryCount = computed(
    () =>
        form.value.permission_overrides.grant.length +
        form.value.permission_overrides.revoke.length,
);

function roleValue(user: UserItem): string {
    return typeof user.role === 'string' ? user.role : user.role.value;
}

const columns = computed<DataTableColumn[]>(() => [
    { key: 'full_name', label: t('admin.common.name'), sortable: true, primary: true },
    { key: 'email', label: t('admin.branding.email'), sortable: true },
    { key: 'role_display', label: t('admin.common.type'), sortable: true },
]);

const tableRows = computed(() =>
    users.value.map((user) => ({
        ...user,
        full_name: `${user.first_name} ${user.last_name}`.trim(),
        role_display:
            user.profile?.church_role?.name || roleLabel(roleValue(user)),
        role_code: roleValue(user),
        extra_grants_count: user.profile?.permission_overrides?.grant?.length ?? 0,
        revoked_count: user.profile?.permission_overrides?.revoke?.length ?? 0,
    })),
);

function start(user?: UserItem): void {
    editing.value = user ?? null;
    const grants = [...(user?.profile?.permission_overrides?.grant ?? [])];
    const revokes = [...(user?.profile?.permission_overrides?.revoke ?? [])];
    showOverrides.value = grants.length > 0 || revokes.length > 0;
    form.value = user
        ? {
              first_name: user.first_name,
              last_name: user.last_name,
              email: user.email,
              role: typeof user.role === 'string' ? user.role : user.role.value,
              church_role_id: user.profile?.church_role_id ?? '',
              permission_overrides: {
                  grant: grants,
                  revoke: revokes,
              },
              birth_date: user.birth_date ?? '',
              church_id: user.church?.id ?? '',
              phone: user.profile?.phone ?? '',
              gender: user.profile?.gender ?? '',
              location_lang: user.profile?.location_lang ?? 'pt-BR',
          }
        : {
              first_name: '',
              last_name: '',
              email: '',
              role: 'member',
              church_role_id: '',
              permission_overrides: {
                  grant: [],
                  revoke: [],
              },
              birth_date: '',
              church_id: '',
              phone: '',
              gender: '',
              location_lang: 'pt-BR',
          };
    open.value = true;
}

function sendReset(user: UserItem): void {
    router.post(
        `/dashboard/user-management/${user.id}/password-reset`,
        {},
        { preserveScroll: true },
    );
}

async function remove(user: UserItem): Promise<void> {
    if (
        ['system', 'superadmin'].includes(roleValue(user)) ||
        !(await confirm({
            message: t('admin.users.delete_confirm', {
                name: `${user.first_name} ${user.last_name}`,
            }),
            confirmLabel: t('actions.delete'),
            intent: 'danger',
        }))
    ) {
        return;
    }

    await axios.delete(`/api/users/${user.id}`);
    users.value = users.value.filter((item) => item.id !== user.id);
}

async function save(): Promise<void> {
    const hasOverrides =
        form.value.permission_overrides.grant.length > 0 ||
        form.value.permission_overrides.revoke.length > 0;
    const payload = {
        ...form.value,
        church_role_id: form.value.church_role_id || null,
        permission_overrides: hasOverrides
            ? form.value.permission_overrides
            : null,
    };

    if (editing.value) {
        await axios.put(`/api/users/${editing.value.id}`, payload);
    } else {
        await axios.post('/api/users', {
            ...payload,
            password: 'ChangeMe123!',
            password_confirmation: 'ChangeMe123!',
        });
    }

    window.location.reload();
}
</script>

<template>
    <Head :title="t('admin.users.title')" />
    <main class="space-y-4 p-3 sm:space-y-6 sm:p-4 md:p-8">
        <AdminPageHeader
            :kicker="t('admin.users.kicker')"
            :title="t('admin.users.title')"
            :description="t('admin.users.description')"
        >
            <button
                v-if="canManage"
                type="button"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary-foreground px-4 py-2.5 text-xs font-black text-primary transition hover:opacity-90 sm:text-sm"
                @click="start()"
            >
                <Plus class="size-4 shrink-0" />
                <span>{{ t('admin.users.new') }}</span>
            </button>
        </AdminPageHeader>

        <section class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 sm:gap-4">
            <article
                v-for="(stat, index) in props.stats"
                :key="stat.label"
                class="rounded-2xl border border-border bg-card p-3.5 text-card-foreground shadow-sm sm:p-5"
            >
                <p
                    class="truncate text-[11px] font-bold tracking-wider text-muted-foreground uppercase sm:text-xs"
                >
                    {{ t(`admin.users.stats.${index}`) }}
                </p>
                <p class="mt-1.5 text-2xl font-black sm:mt-2 sm:text-3xl">
                    {{ stat.value }}
                </p>
            </article>
        </section>

        <AdminDataTable
            :columns="columns"
            :rows="tableRows"
            :search-placeholder="t('admin.users.search_placeholder')"
        >
            <template #cell-full_name="{ row }">
                <div class="flex items-center gap-2.5">
                    <div
                        class="grid size-9 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-black text-primary"
                    >
                        {{ row.first_name.charAt(0) }}
                    </div>
                    <div class="min-w-0">
                        <p class="truncate font-bold text-card-foreground">
                            {{ row.full_name }}
                        </p>
                        <p
                            v-if="row.church?.name"
                            class="truncate text-xs text-muted-foreground"
                        >
                            {{ row.church.name }}
                        </p>
                    </div>
                </div>
            </template>

            <template #cell-email="{ row }">
                <span class="break-all text-xs text-muted-foreground sm:text-sm">
                    {{ row.email }}
                </span>
            </template>

            <template #cell-role_display="{ row }">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span
                        class="inline-flex rounded-full bg-primary/10 px-2.5 py-0.5 text-[10px] font-black text-primary uppercase"
                    >
                        {{ row.role_display }}
                    </span>
                    <span
                        v-if="row.extra_grants_count > 0"
                        class="inline-flex rounded-full bg-emerald-500/15 px-2 py-0.5 text-[10px] font-black text-emerald-700 dark:text-emerald-300"
                    >
                        +{{ row.extra_grants_count }}
                    </span>
                    <span
                        v-if="row.revoked_count > 0"
                        class="inline-flex rounded-full bg-rose-500/15 px-2 py-0.5 text-[10px] font-black text-rose-700 dark:text-rose-300"
                    >
                        -{{ row.revoked_count }}
                    </span>
                </div>
            </template>

            <template #actions="{ row }">
                <template v-if="canManage">
                <button
                    type="button"
                    class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-border px-2.5 py-1.5 text-xs font-bold text-primary transition hover:bg-primary/10"
                    :title="t('actions.edit')"
                    @click="start(row)"
                >
                    <Pencil class="size-3.5" />
                    <span class="md:hidden">{{ t('actions.edit') }}</span>
                </button>
                <button
                    type="button"
                    class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-amber-500/30 px-2.5 py-1.5 text-xs font-bold text-amber-700 transition hover:bg-amber-500/10 dark:text-amber-300"
                    :title="t('admin.users.reset_password')"
                    @click="sendReset(row)"
                >
                    <KeyRound class="size-3.5" />
                    <span class="hidden xl:inline">{{ t('admin.users.reset_password') }}</span>
                </button>
                <button
                    v-if="!['system', 'superadmin'].includes(row.role_code)"
                    type="button"
                    class="grid size-9 place-items-center rounded-lg border border-destructive/30 text-destructive transition hover:bg-destructive/10"
                    :title="t('actions.delete')"
                    @click="remove(row)"
                >
                    <Trash2 class="size-4" />
                </button>
                <span
                    v-else
                    class="rounded-lg bg-muted px-2.5 py-1.5 text-[10px] font-bold text-muted-foreground uppercase"
                >
                    {{ t('admin.users.protected') }}
                </span>
                </template>
            </template>
        </AdminDataTable>

        <AppModal
            v-model:open="open"
            :title="editing ? t('admin.users.edit') : t('admin.users.new')"
            size="lg"
            scrollable
        >
            <form class="space-y-4" @submit.prevent="save">
                <div class="grid gap-3 md:grid-cols-2">
                    <input
                        v-model="form.first_name"
                        required
                        class="w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground"
                        :placeholder="t('admin.users.first_name')"
                    />
                    <input
                        v-model="form.last_name"
                        required
                        class="w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground"
                        :placeholder="t('admin.users.last_name')"
                    />
                    <input
                        v-model="form.email"
                        required
                        type="email"
                        class="w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground md:col-span-2"
                        :placeholder="t('admin.branding.email')"
                    />
                    <select
                        v-model="form.role"
                        class="w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground"
                    >
                        <option
                            v-for="role in props.roles"
                            :key="role.value"
                            :value="role.value"
                        >
                            {{ role.label || roleLabel(role.value) }}
                        </option>
                    </select>
                    <select
                        v-if="props.churchRoles?.length && !['system', 'superadmin'].includes(form.role)"
                        v-model="form.church_role_id"
                        class="w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground"
                        :aria-label="t('admin.users.custom_role')"
                    >
                        <option value="">
                            {{ t('admin.users.custom_role_none') }}
                        </option>
                        <option
                            v-for="churchRole in props.churchRoles"
                            :key="churchRole.id"
                            :value="churchRole.id"
                        >
                            {{ churchRole.name }}
                        </option>
                    </select>
                    <select
                        v-model="form.church_id"
                        class="w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground"
                    >
                        <option value="">
                            {{ t('admin.users.no_church') }}
                        </option>
                        <option
                            v-for="church in props.churches"
                            :key="church.id"
                            :value="church.id"
                        >
                            {{ church.name }}
                        </option>
                    </select>
                    <input
                        v-model="form.birth_date"
                        type="date"
                        class="w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground"
                    />
                    <PhoneInput
                        v-model="form.phone"
                        :placeholder="t('admin.branding.phone')"
                    />
                    <select
                        v-model="form.gender"
                        class="w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground"
                    >
                        <option value="">
                            {{ t('admin.classrooms.gender.none') }}
                        </option>
                        <option value="male">
                            {{ t('admin.classrooms.gender.male') }}
                        </option>
                        <option value="female">
                            {{ t('admin.classrooms.gender.female') }}
                        </option>
                    </select>
                    <input
                        v-model="form.location_lang"
                        class="w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground"
                        placeholder="pt-BR"
                    />
                </div>

                <div
                    v-if="catalogEntries.length && !['system', 'superadmin'].includes(form.role)"
                    class="space-y-3 rounded-xl border border-border bg-muted/20 p-3.5"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <button
                            type="button"
                            class="text-left text-xs font-black text-foreground hover:text-primary"
                            @click="showOverrides = !showOverrides"
                        >
                            {{ t('admin.users.user_overrides_title') }}
                            <span
                                v-if="overrideSummaryCount > 0"
                                class="ml-1.5 rounded-full bg-primary/15 px-2 py-0.5 text-[10px] text-primary"
                            >
                                {{ overrideSummaryCount }}
                            </span>
                        </button>
                        <button
                            v-if="overrideSummaryCount > 0"
                            type="button"
                            class="text-[11px] font-bold text-muted-foreground hover:text-foreground hover:underline"
                            @click="resetUserOverrides"
                        >
                            {{ t('admin.users.user_overrides_reset') }}
                        </button>
                    </div>
                    <p class="text-[11px] text-muted-foreground">
                        {{ t('admin.users.user_overrides_hint') }}
                    </p>
                    <div
                        v-if="showOverrides"
                        class="max-h-72 space-y-2.5 overflow-y-auto pr-1"
                    >
                        <section
                            v-for="[groupKey, perms] in catalogEntries"
                            :key="groupKey"
                            class="rounded-xl border border-border bg-background p-2.5"
                        >
                            <p class="mb-2 text-[11px] font-black tracking-wide text-muted-foreground uppercase">
                                {{ t(`admin.roles.groups.${groupKey}`) }}
                            </p>
                            <div class="grid gap-1.5 sm:grid-cols-2">
                                <label
                                    v-for="perm in perms"
                                    :key="perm"
                                    class="flex items-center justify-between gap-2 rounded-lg border px-2 py-1.5 text-xs"
                                    :class="{
                                        'border-emerald-500/40 bg-emerald-500/10':
                                            permissionOverrideState(perm) === 'granted',
                                        'border-rose-500/40 bg-rose-500/10':
                                            permissionOverrideState(perm) === 'revoked',
                                        'border-transparent hover:bg-muted/50':
                                            permissionOverrideState(perm) === 'inherited' ||
                                            permissionOverrideState(perm) === 'none',
                                        'opacity-50': !canTogglePermissionOverride(perm),
                                    }"
                                >
                                    <span class="flex min-w-0 items-center gap-2">
                                        <input
                                            type="checkbox"
                                            :checked="isPermissionEffectivelyEnabled(perm)"
                                            :disabled="!canTogglePermissionOverride(perm)"
                                            class="rounded border-input"
                                            @change="toggleUserPermission(perm)"
                                        />
                                        <span class="truncate">{{ t(`admin.roles.perms.${perm}`) }}</span>
                                    </span>
                                    <span
                                        v-if="permissionOverrideState(perm) === 'granted'"
                                        class="shrink-0 rounded bg-emerald-600 px-1.5 py-0.5 text-[9px] font-black text-white"
                                    >
                                        {{ t('admin.users.override_granted') }}
                                    </span>
                                    <span
                                        v-else-if="permissionOverrideState(perm) === 'revoked'"
                                        class="shrink-0 rounded bg-rose-600 px-1.5 py-0.5 text-[9px] font-black text-white"
                                    >
                                        {{ t('admin.users.override_revoked') }}
                                    </span>
                                </label>
                            </div>
                        </section>
                    </div>
                </div>
                <div class="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        class="min-h-10 rounded-xl border border-border px-4 py-2 text-sm font-bold text-muted-foreground hover:bg-muted sm:min-h-9"
                        @click="open = false"
                    >
                        {{ t('actions.cancel') }}
                    </button>
                    <button
                        class="min-h-10 rounded-xl bg-primary px-4 py-2 text-sm font-bold text-primary-foreground hover:opacity-90 sm:min-h-9"
                    >
                        {{ t('actions.save') }}
                    </button>
                </div>
            </form>
        </AppModal>
    </main>
</template>
