<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Edit3, Plus, Tags, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import { destroy } from '@/actions/App/Http/Controllers/FormController';
import AdminDataTable from '@/components/AdminDataTable.vue';
import type { DataTableColumn } from '@/components/AdminDataTable.vue';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import CategoryManagerModal from '@/components/CategoryManagerModal.vue';
import type { ManagedCategory } from '@/components/CategoryManagerModal.vue';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useI18n } from '@/lib/i18n';
import { create, edit } from '@/routes/admin/forms';

type Linkable = { id: string; title: string };
type Category = { id: string; name: string };
type ManagedForm = {
    id: string;
    title: string;
    description: string | null;
    events: Linkable[];
    posts: Linkable[];
    categories?: Category[];
    responses_count: number;
};
type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

const props = defineProps<{
    forms: {
        data: ManagedForm[];
        links: PaginationLink[];
        from: number | null;
        to: number | null;
        total: number;
    };
    categories: ManagedCategory[];
}>();
const { t } = useI18n();
const { confirm } = useConfirmDialog();
const categoriesOpen = ref(false);

const columns = computed<DataTableColumn[]>(() => [
    { key: 'title', label: t('admin.forms.title'), sortable: true, primary: true },
    { key: 'links_count', label: t('admin.forms.links'), sortable: true },
    { key: 'responses_count', label: t('admin.forms.responses'), sortable: true },
]);

const tableRows = computed(() =>
    props.forms.data.map((form) => ({
        ...form,
        links_count: form.events.length + form.posts.length,
    })),
);

const remove = async (form: ManagedForm): Promise<void> => {
    if (
        !(await confirm({
            message: t('admin.forms.delete_confirm', { title: form.title }),
            confirmLabel: t('actions.delete'),
            intent: 'danger',
        }))
    ) {
        return;
    }

    router.delete(destroy.url({ form: form.id }));
};
</script>

<template>
    <Head :title="t('admin.forms.title')" />
    <main class="space-y-4 p-3 sm:space-y-6 sm:p-4 md:p-8">
        <AdminPageHeader
            :kicker="t('navigation.ministries')"
            :title="t('admin.forms.title')"
            :description="t('admin.forms.description')"
        >
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-xl border border-primary-foreground/30 px-3.5 py-2.5 text-xs font-black text-primary-foreground transition hover:bg-primary-foreground/10 sm:px-4 sm:text-sm"
                @click="categoriesOpen = true"
            >
                <Tags class="size-4 shrink-0" />
                <span>{{ t('admin.categories.title') }}</span>
            </button>
            <Link
                :href="create()"
                class="inline-flex items-center gap-2 rounded-xl bg-primary-foreground px-3.5 py-2.5 text-xs font-black text-primary transition hover:opacity-90 sm:px-4 sm:text-sm"
            >
                <Plus class="size-4 shrink-0" />
                <span>{{ t('admin.forms.new') }}</span>
            </Link>
        </AdminPageHeader>

        <AdminDataTable
            :columns="columns"
            :rows="tableRows"
            :empty-message="t('admin.forms.empty')"
        >
            <template #cell-title="{ row }">
                <p class="font-bold text-card-foreground">{{ row.title }}</p>
                <p class="mt-0.5 max-w-md truncate text-xs text-muted-foreground">
                    {{ row.description || t('admin.forms.no_description') }}
                </p>
            </template>

            <template #actions="{ row }">
                <Link
                    :href="edit({ form: row.id })"
                    class="grid size-9 place-items-center rounded-lg border border-border text-primary transition hover:bg-primary/10"
                    :title="t('actions.edit')"
                >
                    <Edit3 class="size-4" />
                </Link>
                <button
                    type="button"
                    class="grid size-9 place-items-center rounded-lg border border-destructive/30 text-destructive transition hover:bg-destructive/10"
                    :title="t('actions.delete')"
                    @click="remove(row)"
                >
                    <Trash2 class="size-4" />
                </button>
            </template>

            <template #pagination>
                <nav class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                    <Link
                        v-for="link in props.forms.links"
                        :key="link.label"
                        :href="link.url ?? '#'"
                        :class="[
                            'inline-flex min-h-9 min-w-9 items-center justify-center rounded-lg border px-3 py-1.5 text-xs font-bold transition',
                            link.active
                                ? 'border-transparent bg-primary text-primary-foreground'
                                : 'border-border bg-card text-muted-foreground hover:bg-muted',
                            !link.url && 'pointer-events-none opacity-40',
                        ]"
                    >
                        <span v-html="link.label" />
                    </Link>
                </nav>
            </template>
        </AdminDataTable>

        <CategoryManagerModal
            :open="categoriesOpen"
            category-type="form"
            :categories="categories"
            @close="categoriesOpen = false"
        />
    </main>
</template>
