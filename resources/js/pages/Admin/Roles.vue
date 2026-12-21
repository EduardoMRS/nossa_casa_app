<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Eye, Lock, Pencil, Plus, ShieldCheck, Trash2 } from '@lucide/vue';
import axios from 'axios';
import { computed, ref, watch } from 'vue';
import AdminDataTable from '@/components/AdminDataTable.vue';
import type { DataTableColumn } from '@/components/AdminDataTable.vue';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import AppModal from '@/components/AppModal.vue';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useI18n } from '@/lib/i18n';

type RoleItem = {
    id: string;
    slug: string;
    name: string;
    description: string;
    base_role: string;
    is_system_default: boolean;
    is_customized: boolean;
    is_inherited: boolean;
    source_church_name: string;
    can_edit: boolean;
    can_delete: boolean;
    permissions: string[];
    members_count: number;
};

type BaseRoleOption = {
    value: string;
    label: string;
};

type RolePreset = {
    key: string;
    base_role: string;
    permissions: string[];
};

const props = defineProps<{
    church: { id: string; name: string };
    roles: RoleItem[];
    catalog: Record<string, string[]>;
    presets?: RolePreset[];
    baseRoles: BaseRoleOption[];
    hasBranches: boolean;
    hasParent: boolean;
}>();

const { t } = useI18n();
const { confirm } = useConfirmDialog();

const rolesList = ref<RoleItem[]>([...props.roles]);
watch(
    () => props.roles,
    (next) => {
        rolesList.value = [...next];
    },
);

const modalOpen = ref(false);
const editing = ref<RoleItem | null>(null);
const saving = ref(false);
const errorMessage = ref('');

const form = ref({
    name: '',
    description: '',
    base_role: 'leader',
    permissions: [] as string[],
});

const readOnly = computed(() => editing.value !== null && !editing.value.can_edit);

const columns = computed<DataTableColumn[]>(() => [
    { key: 'name', label: t('admin.roles.name'), sortable: true, primary: true },
    { key: 'origin', label: t('admin.common.type'), sortable: true },
    {
        key: 'permissions_count',
        label: t('admin.roles.permissions_count'),
        sortable: true,
    },
    {
        key: 'members_count',
        label: t('admin.roles.members_count'),
        sortable: true,
    },
]);

const tableRows = computed(() =>
    rolesList.value.map((role) => ({
        ...role,
        origin: role.is_inherited
            ? t('admin.roles.badge_inherited', { church: role.source_church_name })
            : role.is_system_default
              ? t('admin.roles.badge_default')
              : t('admin.roles.badge_custom'),
        permissions_count: role.permissions.length,
    })),
);

const catalogEntries = computed(() => Object.entries(props.catalog));

const openCreate = (): void => {
    editing.value = null;
    errorMessage.value = '';
    form.value = {
        name: '',
        description: '',
        base_role: 'leader',
        permissions: ['dashboard.access'],
    };
    modalOpen.value = true;
};

const openFromPreset = (preset: RolePreset): void => {
    editing.value = null;
    errorMessage.value = '';
    form.value = {
        name: t(`admin.roles.presets.${preset.key}.name`),
        description: t(`admin.roles.presets.${preset.key}.description`),
        base_role: preset.base_role,
        permissions: [...preset.permissions],
    };
    modalOpen.value = true;
};

const openEdit = (role: RoleItem): void => {
    editing.value = role;
    errorMessage.value = '';
    form.value = {
        name: role.name,
        description: role.description ?? '',
        base_role: role.base_role,
        permissions: [...role.permissions],
    };
    modalOpen.value = true;
};

const togglePermission = (perm: string): void => {
    if (readOnly.value) {
        return;
    }

    if (form.value.permissions.includes(perm)) {
        form.value.permissions = form.value.permissions.filter((p) => p !== perm);
    } else {
        form.value.permissions = [...form.value.permissions, perm];
    }
};

const selectGroup = (perms: string[]): void => {
    if (readOnly.value) {
        return;
    }

    const merged = new Set([...form.value.permissions, ...perms]);
    form.value.permissions = Array.from(merged);
};

const clearGroup = (perms: string[]): void => {
    if (readOnly.value) {
        return;
    }

    const toRemove = new Set(perms);
    form.value.permissions = form.value.permissions.filter((p) => !toRemove.has(p));
};

const saveRole = async (): Promise<void> => {
    if (readOnly.value || saving.value) {
        return;
    }

    saving.value = true;
    errorMessage.value = '';

    try {
        const payload = {
            name: form.value.name,
            description: form.value.description || null,
            base_role: form.value.base_role,
            permissions: form.value.permissions,
        };

        if (editing.value) {
            await axios.put(
                `/dashboard/roles/${encodeURIComponent(editing.value.id)}`,
                payload,
            );
        } else {
            await axios.post('/dashboard/roles', payload);
        }

        modalOpen.value = false;
        router.reload({ only: ['roles'] });
    } catch (error: unknown) {
        if (axios.isAxiosError(error)) {
            errorMessage.value =
                (error.response?.data as { message?: string } | undefined)
                    ?.message ?? t('common.errors.unexpected');
        } else {
            errorMessage.value = t('common.errors.unexpected');
        }
    } finally {
        saving.value = false;
    }
};

const deleteRole = async (role: RoleItem): Promise<void> => {
    if (!role.can_delete) {
        return;
    }

    const confirmed = await confirm({
        message: t('admin.roles.delete_confirm', { name: role.name }),
        confirmLabel: t('actions.delete'),
        intent: 'danger',
    });

    if (!confirmed) {
        return;
    }

    await axios.delete(`/dashboard/roles/${encodeURIComponent(role.id)}`);
    router.reload({ only: ['roles'] });
};
</script>

<template>
    <div>
        <Head :title="t('admin.roles.title')" />

        <main class="space-y-5 p-3 sm:p-4 md:p-6">
            <AdminPageHeader
                :kicker="t('admin.roles.kicker')"
                :title="t('admin.roles.title')"
                :description="t('admin.roles.description')"
            >
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl bg-primary-foreground px-4 py-2.5 text-xs font-black text-primary transition hover:opacity-90"
                    @click="openCreate"
                >
                    <Plus class="size-4 shrink-0" />
                    <span>{{ t('admin.roles.new') }}</span>
                </button>
            </AdminPageHeader>

            <div class="grid gap-3 md:grid-cols-2">
                <div
                    v-if="hasBranches"
                    class="flex items-start gap-2.5 rounded-2xl border border-emerald-500/30 bg-emerald-500/10 p-3.5 text-xs text-emerald-950 dark:text-emerald-100"
                >
                    <ShieldCheck class="mt-0.5 size-4 shrink-0 text-emerald-600 dark:text-emerald-300" />
                    <p>{{ t('admin.roles.branches_notice') }}</p>
                </div>
                <div
                    v-if="hasParent"
                    class="flex items-start gap-2.5 rounded-2xl border border-sky-500/30 bg-sky-500/10 p-3.5 text-xs text-sky-950 dark:text-sky-100"
                >
                    <Lock class="mt-0.5 size-4 shrink-0 text-sky-600 dark:text-sky-300" />
                    <p>{{ t('admin.roles.inherited_notice') }}</p>
                </div>
                <div
                    class="flex items-start gap-2.5 rounded-2xl border border-border bg-muted/40 p-3.5 text-xs text-muted-foreground"
                >
                    <Lock class="mt-0.5 size-4 shrink-0" />
                    <p>{{ t('admin.roles.platform_guard') }}</p>
                </div>
            </div>

            <section
                v-if="presets?.length"
                class="space-y-2.5 rounded-2xl border border-border bg-card p-4 shadow-sm"
            >
                <p class="text-xs font-black tracking-wide text-muted-foreground uppercase">
                    {{ t('admin.roles.presets_title') }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="preset in presets"
                        :key="preset.key"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-border bg-background px-3 py-1.5 text-xs font-bold text-foreground transition hover:border-primary/50 hover:bg-primary/5 hover:text-primary"
                        @click="openFromPreset(preset)"
                    >
                        <Plus class="size-3.5 shrink-0" />
                        <span>{{ t(`admin.roles.presets.${preset.key}.name`) }}</span>
                    </button>
                </div>
            </section>

            <AdminDataTable
                :columns="columns"
                :rows="tableRows"
                row-key="id"
            >
                <template #cell-name="{ row }">
                    <div class="min-w-0">
                        <p class="truncate font-bold text-foreground">
                            {{ row.name }}
                        </p>
                        <p
                            v-if="row.description"
                            class="truncate text-xs text-muted-foreground"
                        >
                            {{ row.description }}
                        </p>
                    </div>
                </template>
                <template #cell-origin="{ row }">
                    <span
                        class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                        :class="
                            row.is_inherited
                                ? 'bg-sky-500/15 text-sky-700 dark:text-sky-300'
                                : row.is_system_default
                                  ? 'bg-muted text-muted-foreground'
                                  : 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                        "
                    >
                        {{ row.origin }}
                    </span>
                </template>
                <template #actions="{ row }">
                    <div class="flex items-center justify-end gap-1.5">
                        <button
                            type="button"
                            class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs font-bold text-foreground hover:bg-muted"
                            @click="openEdit(row as unknown as RoleItem)"
                        >
                            <Pencil v-if="row.can_edit" class="size-3.5" />
                            <Eye v-else class="size-3.5" />
                            <span>{{
                                row.can_edit
                                    ? t('actions.edit')
                                    : t('admin.roles.view')
                            }}</span>
                        </button>
                        <button
                            v-if="row.can_delete"
                            type="button"
                            class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-rose-300 bg-rose-50 px-2.5 py-1.5 text-xs font-bold text-rose-700 hover:bg-rose-100 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300"
                            @click="deleteRole(row as unknown as RoleItem)"
                        >
                            <Trash2 class="size-3.5" />
                        </button>
                    </div>
                </template>
            </AdminDataTable>

            <AppModal
                v-model:open="modalOpen"
                size="xl"
                :title="
                    readOnly
                        ? t('admin.roles.view')
                        : editing
                          ? t('admin.roles.edit')
                          : t('admin.roles.new')
                "
            >
                <form class="space-y-4" @submit.prevent="saveRole">
                    <div
                        v-if="errorMessage"
                        class="rounded-xl border border-rose-300 bg-rose-50 p-3 text-xs font-bold text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300"
                    >
                        {{ errorMessage }}
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block text-xs font-bold">
                            {{ t('admin.roles.name') }}
                            <input
                                v-model="form.name"
                                type="text"
                                required
                                :disabled="readOnly"
                                class="mt-1 w-full rounded-xl border border-input bg-background px-3 py-2 text-sm font-normal disabled:opacity-60"
                                :placeholder="t('admin.roles.name_placeholder')"
                            />
                        </label>
                        <label class="block text-xs font-bold">
                            {{ t('admin.roles.base_role') }}
                            <select
                                v-model="form.base_role"
                                :disabled="readOnly || Boolean(editing?.is_system_default)"
                                class="mt-1 w-full rounded-xl border border-input bg-background px-3 py-2 text-sm font-normal disabled:opacity-60"
                            >
                                <option
                                    v-for="opt in baseRoles"
                                    :key="opt.value"
                                    :value="opt.value"
                                >
                                    {{ opt.label }}
                                </option>
                            </select>
                        </label>
                    </div>

                    <label class="block text-xs font-bold">
                        {{ t('admin.roles.description_label') }}
                        <input
                            v-model="form.description"
                            type="text"
                            :disabled="readOnly"
                            class="mt-1 w-full rounded-xl border border-input bg-background px-3 py-2 text-sm font-normal disabled:opacity-60"
                            :placeholder="t('admin.roles.description_placeholder')"
                        />
                    </label>

                    <div class="max-h-[50vh] space-y-3 overflow-y-auto pr-1">
                        <section
                            v-for="[groupKey, perms] in catalogEntries"
                            :key="groupKey"
                            class="rounded-2xl border border-border bg-muted/20 p-3.5"
                        >
                            <div class="mb-2.5 flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-xs font-black tracking-wide uppercase text-foreground">
                                    {{ t(`admin.roles.groups.${groupKey}`) }}
                                </h3>
                                <div v-if="!readOnly" class="flex gap-2">
                                    <button
                                        type="button"
                                        class="text-[11px] font-bold text-primary hover:underline"
                                        @click="selectGroup(perms)"
                                    >
                                        {{ t('admin.roles.select_all') }}
                                    </button>
                                    <button
                                        type="button"
                                        class="text-[11px] font-bold text-muted-foreground hover:underline"
                                        @click="clearGroup(perms)"
                                    >
                                        {{ t('admin.roles.clear_group') }}
                                    </button>
                                </div>
                            </div>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <label
                                    v-for="perm in perms"
                                    :key="perm"
                                    class="flex cursor-pointer items-center gap-2 rounded-lg border border-transparent px-2 py-1.5 text-xs hover:bg-muted/60"
                                    :class="{
                                        'border-primary/30 bg-primary/5 font-semibold':
                                            form.permissions.includes(perm),
                                    }"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="form.permissions.includes(perm)"
                                        :disabled="readOnly"
                                        class="rounded border-input"
                                        @change="togglePermission(perm)"
                                    />
                                    <span>{{ t(`admin.roles.perms.${perm}`) }}</span>
                                </label>
                            </div>
                        </section>
                    </div>

                    <div class="flex justify-end gap-2 border-t border-border pt-3">
                        <button
                            type="button"
                            class="rounded-xl border border-border px-4 py-2 text-xs font-bold"
                            @click="modalOpen = false"
                        >
                            {{ t('actions.cancel') }}
                        </button>
                        <button
                            v-if="!readOnly"
                            type="submit"
                            :disabled="saving || !form.name.trim()"
                            class="rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground disabled:opacity-50"
                        >
                            {{ t('actions.save') }}
                        </button>
                    </div>
                </form>
            </AppModal>
        </main>
    </div>
</template>
