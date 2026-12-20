<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Pencil, Plus, Tags, Trash2 } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import AdminDataTable from '@/components/AdminDataTable.vue';
import type { DataTableColumn } from '@/components/AdminDataTable.vue';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import AppModal from '@/components/AppModal.vue';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useI18n } from '@/lib/i18n';

type CategoryTypeOption = { value: string; label: string };
type CategoryItem = { id: string; name: string; slug: string; type: string };
const props = defineProps<{
    title: string;
    subtitle: string;
    description: string;
    types: CategoryTypeOption[];
    categories: CategoryItem[];
}>();
const { t } = useI18n();
const { confirm } = useConfirmDialog();
const modalOpen = ref(false);
const editingId = ref<string | null>(null);
const typeFilter = ref('');
const processing = ref(false);
const errors = ref<Record<string, string>>({});
const form = reactive({
    name: '',
    slug: '',
    type: props.types[0]?.value ?? 'post',
});
const filteredCategories = computed(() =>
    typeFilter.value
        ? props.categories.filter((item) => item.type === typeFilter.value)
        : props.categories,
);

const columns = computed<DataTableColumn[]>(() => [
    { key: 'name', label: t('admin.common.name'), sortable: true, primary: true },
    { key: 'slug', label: t('admin.common.slug'), sortable: true },
    { key: 'type', label: t('admin.common.type'), sortable: true },
]);
const slugify = (value: string): string =>
    value
        .toLowerCase()
        .trim()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9\s-]/g, '')
        .replace(/\s+/g, '-')
        .replace(/-+/g, '-');
watch(
    () => form.name,
    (value) => {
        if (!editingId.value) {
            form.slug = slugify(value);
        }
    },
);

const openEditor = (category?: CategoryItem): void => {
    editingId.value = category?.id ?? null;
    form.name = category?.name ?? '';
    form.slug = category?.slug ?? '';
    form.type =
        category?.type ?? typeFilter.value ?? props.types[0]?.value ?? 'post';
    errors.value = {};
    modalOpen.value = true;
};

const save = (): void => {
    processing.value = true;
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
    const payload = { ...form, slug: form.slug || slugify(form.name) };

    if (editingId.value) {
        router.put(`/api/categories/${editingId.value}`, payload, options);

        return;
    }

    router.post('/api/categories', payload, options);
};

const remove = async (category: CategoryItem): Promise<void> => {
    if (
        !(await confirm({
            message: t('admin.categories.delete_confirm', {
                name: category.name,
            }),
            confirmLabel: t('actions.delete'),
            intent: 'danger',
        }))
    ) {
        return;
    }

    router.delete(`/api/categories/${category.id}`, {
        preserveScroll: true,
        onSuccess: () => router.reload(),
    });
};
</script>

<template>
    <Head :title="t('admin.categories.title')" />
    <main class="space-y-4 p-3 sm:space-y-6 sm:p-4 md:p-8">
        <AdminPageHeader
            :kicker="t('admin.categories.subtitle')"
            :title="t('admin.categories.title')"
            :description="t('admin.categories.description')"
        >
            <button
                type="button"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary-foreground px-4 py-2.5 text-xs font-black text-primary transition hover:opacity-90 sm:text-sm"
                @click="openEditor()"
            >
                <Plus class="size-4 shrink-0" />
                <span>{{ t('admin.categories.new') }}</span>
            </button>
        </AdminPageHeader>

        <AdminDataTable
            :columns="columns"
            :rows="filteredCategories"
            :empty-message="t('admin.categories.empty')"
        >
            <template #toolbar>
                <div class="flex w-full items-center gap-2 sm:w-auto">
                    <Tags class="hidden size-4 text-primary sm:block" />
                    <select
                        v-model="typeFilter"
                        class="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm text-foreground sm:h-9 sm:w-auto sm:rounded-lg"
                    >
                        <option value="">
                            {{ t('admin.categories.all_types') }}
                        </option>
                        <option
                            v-for="type in types"
                            :key="type.value"
                            :value="type.value"
                        >
                            {{ t(`admin.categories.types.${type.value}`) }}
                        </option>
                    </select>
                </div>
            </template>

            <template #cell-name="{ row }">
                <p class="font-bold text-card-foreground">{{ row.name }}</p>
            </template>

            <template #cell-slug="{ row }">
                <span class="font-mono text-xs text-muted-foreground">
                    {{ row.slug }}
                </span>
            </template>

            <template #cell-type="{ row }">
                <span
                    class="inline-flex rounded-full bg-primary/10 px-2.5 py-1 text-[10px] font-bold text-primary uppercase"
                >
                    {{ t(`admin.categories.types.${row.type}`) }}
                </span>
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
            :title="
                editingId
                    ? t('admin.categories.edit')
                    : t('admin.categories.new')
            "
            scrollable
        >
            <form class="space-y-4" @submit.prevent="save">
                <label class="block text-xs font-bold text-foreground"
                    >{{ t('admin.common.name')
                    }}<input
                        v-model="form.name"
                        required
                        class="mt-1 w-full rounded-lg border-input bg-background text-foreground"
                /></label>
                <p v-if="errors.name" class="text-xs text-rose-600">
                    {{ errors.name }}
                </p>
                <label class="block text-xs font-bold text-foreground"
                    >{{ t('admin.common.slug')
                    }}<input
                        v-model="form.slug"
                        required
                        class="mt-1 w-full rounded-lg border-input bg-background text-foreground" /></label
                ><label class="block text-xs font-bold text-foreground"
                    >{{ t('admin.common.type')
                    }}<select
                        v-model="form.type"
                        class="mt-1 w-full rounded-lg border-input bg-background text-foreground"
                    >
                        <option
                            v-for="type in types"
                            :key="type.value"
                            :value="type.value"
                        >
                            {{ t(`admin.categories.types.${type.value}`) }}
                        </option>
                    </select></label
                >
                <div class="flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-lg px-4 py-2 text-sm font-bold text-muted-foreground hover:bg-muted"
                        @click="modalOpen = false"
                    >
                        {{ t('actions.cancel') }}</button
                    ><button
                        :disabled="processing"
                        class="rounded-lg bg-primary px-4 py-2 text-sm font-bold text-primary-foreground disabled:opacity-50"
                    >
                        {{ t('actions.save') }}
                    </button>
                </div>
            </form>
        </AppModal>
    </main>
</template>
