<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Pencil, Plus, Tags, Trash2, Users } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import AdminDataTable from '@/components/AdminDataTable.vue';
import type { DataTableColumn } from '@/components/AdminDataTable.vue';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import AppModal from '@/components/AppModal.vue';
import CategoryManagerModal from '@/components/CategoryManagerModal.vue';
import CategorySelector from '@/components/CategorySelector.vue';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useI18n } from '@/lib/i18n';

type Option = { id: string; name: string };
type CategoryOption = { id: string; name: string; slug: string; type: string };
type GroupAddress = {
    country?: string | null;
    state?: string | null;
    city?: string | null;
    neighborhood?: string | null;
    street?: string | null;
    number?: string | null;
    complement?: string | null;
    zipcode?: string | null;
};
type GroupItem = {
    id: string;
    name: string;
    slug: string;
    description: string | null;
    social_link: string | null;
    is_public: boolean;
    category_ids: string[];
    responsible_ids: string[];
    address: GroupAddress | null;
};

const props = defineProps<{
    groups: GroupItem[];
    categories: CategoryOption[];
    responsibleOptions: Option[];
}>();

const { t } = useI18n();
const { confirm } = useConfirmDialog();

const modalOpen = ref(false);
const editingId = ref<string | null>(null);
const processing = ref(false);
const errors = ref<Record<string, string>>({});
const categoriesOpen = ref(false);

const emptyAddress = (): GroupAddress => ({
    country: '',
    state: '',
    city: '',
    neighborhood: '',
    street: '',
    number: '',
    complement: '',
    zipcode: '',
});

const form = reactive<{
    name: string;
    description: string;
    social_link: string;
    is_public: boolean;
    category_ids: string[];
    responsible_ids: string[];
    address: GroupAddress;
}>({
    name: '',
    description: '',
    social_link: '',
    is_public: true,
    category_ids: [],
    responsible_ids: [],
    address: emptyAddress(),
});

const openEditor = (group?: GroupItem): void => {
    editingId.value = group?.id ?? null;
    form.name = group?.name ?? '';
    form.description = group?.description ?? '';
    form.social_link = group?.social_link ?? '';
    form.is_public = group?.is_public ?? true;
    form.category_ids = [...(group?.category_ids ?? [])];
    form.responsible_ids = [...(group?.responsible_ids ?? [])];
    form.address = { ...emptyAddress(), ...(group?.address ?? {}) };
    errors.value = {};
    modalOpen.value = true;
};

const save = (): void => {
    processing.value = true;
    const payload = { ...form };
    const options = {
        preserveScroll: true,
        onError: (values: Record<string, string>) => {
            errors.value = values;
        },
        onSuccess: () => {
            modalOpen.value = false;
            router.reload();
        },
        onFinish: () => {
            processing.value = false;
        },
    };

    if (editingId.value) {
        router.put(`/dashboard/groups/${editingId.value}`, payload, options);

        return;
    }

    router.post('/dashboard/groups', payload, options);
};

const remove = async (group: GroupItem): Promise<void> => {
    if (
        !(await confirm({
            message: t('admin.groups.delete_confirm', { name: group.name }),
            confirmLabel: t('actions.delete'),
            intent: 'danger',
        }))
    ) {
        return;
    }

    router.delete(`/dashboard/groups/${group.id}`, {
        preserveScroll: true,
        onSuccess: () => router.reload(),
    });
};

const responsibleNames = (group: GroupItem): string =>
    group.responsible_ids
        .map(
            (id) =>
                props.responsibleOptions.find((option) => option.id === id)
                    ?.name,
        )
        .filter(Boolean)
        .join(', ');

const columns = computed<DataTableColumn[]>(() => [
    { key: 'name', label: t('admin.groups.name'), sortable: true, primary: true },
    { key: 'responsibles_label', label: t('admin.groups.responsibles'), sortable: true },
]);

const tableRows = computed(() =>
    props.groups.map((group) => ({
        ...group,
        responsibles_label: responsibleNames(group) || '—',
    })),
);
</script>

<template>
    <Head :title="t('admin.groups.title')" />
    <main class="space-y-4 p-3 sm:space-y-6 sm:p-4 md:p-8">
        <AdminPageHeader
            :kicker="t('admin.groups.kicker')"
            :title="t('admin.groups.title')"
            :description="t('admin.groups.description')"
        >
            <button
                type="button"
                class="inline-flex items-center justify-center gap-2 rounded-xl border border-primary-foreground/30 px-3.5 py-2.5 text-xs font-black text-primary-foreground transition hover:bg-primary-foreground/10 sm:px-4 sm:text-sm"
                @click="categoriesOpen = true"
            >
                <Tags class="size-4 shrink-0" />
                <span>{{ t('admin.categories.title') }}</span>
            </button>
            <button
                type="button"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary-foreground px-3.5 py-2.5 text-xs font-black text-primary transition hover:opacity-90 sm:px-4 sm:text-sm"
                @click="openEditor()"
            >
                <Plus class="size-4 shrink-0" />
                <span>{{ t('admin.groups.new') }}</span>
            </button>
        </AdminPageHeader>

        <AdminDataTable
            :columns="columns"
            :rows="tableRows"
            :empty-message="t('admin.groups.empty')"
        >
            <template #cell-name="{ row }">
                <div class="flex items-center gap-2">
                    <Users class="hidden size-4 shrink-0 text-primary sm:block" />
                    <span class="font-bold text-card-foreground">{{ row.name }}</span>
                </div>
            </template>

            <template #actions="{ row }">
                <button
                    type="button"
                    class="grid size-9 place-items-center rounded-lg border border-border text-primary transition hover:bg-primary/10"
                    :title="t('actions.edit')"
                    @click="openEditor(row)"
                >
                    <Pencil class="size-4" />
                </button>
                <button
                    type="button"
                    class="grid size-9 place-items-center rounded-lg border border-destructive/30 text-destructive transition hover:bg-destructive/10"
                    :title="t('actions.delete')"
                    @click="remove(row)"
                >
                    <Trash2 class="size-4" />
                </button>
            </template>
        </AdminDataTable>

        <AppModal
            v-model:open="modalOpen"
            :title="editingId ? t('admin.groups.edit') : t('admin.groups.new')"
            scrollable
        >
            <form class="space-y-4" @submit.prevent="save">
                <label class="block text-xs font-bold text-foreground"
                    >{{ t('admin.groups.name') }}
                    <input
                        v-model="form.name"
                        required
                        class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                /></label>
                <p v-if="errors.name" class="text-xs text-destructive">
                    {{ errors.name }}
                </p>

                <label class="block text-xs font-bold text-foreground"
                    >{{ t('admin.groups.description_field') }}
                    <textarea
                        v-model="form.description"
                        rows="3"
                        class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                    ></textarea>
                </label>

                <label class="block text-xs font-bold text-foreground"
                    >{{ t('admin.groups.social_link') }}
                    <input
                        v-model="form.social_link"
                        type="url"
                        inputmode="url"
                        placeholder="https://chat.whatsapp.com/..."
                        class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                /></label>
                <p v-if="errors.social_link" class="text-xs text-destructive">
                    {{ errors.social_link }}
                </p>

                <div class="space-y-1.5">
                    <CategorySelector
                        v-model="form.category_ids"
                        :categories="categories"
                        :label="t('admin.groups.category')"
                    />
                    <div class="flex items-center justify-between pt-1">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 text-xs font-bold text-primary hover:underline"
                            @click="categoriesOpen = true"
                        >
                            <Tags class="size-3.5" />
                            {{ t('admin.groups.manage_categories') }}
                        </button>
                        <span class="text-[11px] text-muted-foreground">
                            {{ t('admin.groups.categories_optional_hint') }}
                        </span>
                    </div>
                </div>

                <label class="block text-xs font-bold text-foreground"
                    >{{ t('admin.groups.responsibles') }}
                    <select
                        v-model="form.responsible_ids"
                        multiple
                        class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs transition-colors focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                    >
                        <option
                            v-for="option in responsibleOptions"
                            :key="option.id"
                            :value="option.id"
                        >
                            {{ option.name }}
                        </option>
                    </select></label
                >

                <fieldset class="grid grid-cols-2 gap-2">
                    <legend class="text-xs font-bold text-foreground">
                        {{ t('admin.groups.location') }}
                    </legend>
                    <input
                        v-model="form.address.street"
                        :placeholder="t('admin.groups.location')"
                        class="col-span-2 rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                    />
                    <input
                        v-model="form.address.number"
                        placeholder="Nº"
                        class="rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                    />
                    <input
                        v-model="form.address.neighborhood"
                        class="rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                    />
                    <input
                        v-model="form.address.city"
                        class="rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                    />
                    <input
                        v-model="form.address.state"
                        class="rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                    />
                    <input
                        v-model="form.address.zipcode"
                        placeholder="CEP"
                        class="rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                    />
                </fieldset>

                <label
                    class="flex items-center gap-2 text-xs font-bold text-foreground cursor-pointer"
                >
                    <input
                        v-model="form.is_public"
                        type="checkbox"
                        class="h-4 w-4 rounded border-input text-primary focus:ring-primary"
                    />
                    {{ t('admin.groups.visibility') }}
                </label>

                <div class="flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-lg px-4 py-2 text-sm font-bold text-muted-foreground hover:bg-muted"
                        @click="modalOpen = false"
                    >
                        {{ t('actions.cancel') }}
                    </button>
                    <button
                        :disabled="processing"
                        class="rounded-lg bg-primary px-4 py-2 text-sm font-bold text-primary-foreground disabled:opacity-50"
                    >
                        {{ t('actions.save') }}
                    </button>
                </div>
            </form>
        </AppModal>
        <CategoryManagerModal
            :open="categoriesOpen"
            category-type="group"
            :categories="categories"
            @close="categoriesOpen = false"
        />
    </main>
</template>
