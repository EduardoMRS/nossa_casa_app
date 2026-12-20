<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CalendarDays,
    Edit3,
    Eye,
    Plus,
    Tags,
    Trash2,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { destroy as destroyEvent } from '@/actions/App/Http/Controllers/EventController';
import AdminDataTable from '@/components/AdminDataTable.vue';
import type { DataTableColumn } from '@/components/AdminDataTable.vue';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import CategoryManagerModal from '@/components/CategoryManagerModal.vue';
import type { ManagedCategory } from '@/components/CategoryManagerModal.vue';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useI18n } from '@/lib/i18n';
import { show as showAdminEvent } from '@/routes/admin/events';
import { create as createEvent, edit as editEvent } from '@/routes/events';

type EventItem = {
    id: string;
    title: string;
    slug: string;
    start_time: string;
    end_time: string;
    users_count: number;
    forms_count: number;
};

const props = defineProps<{
    events: {
        data: EventItem[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    categories: ManagedCategory[];
}>();

const { locale, t } = useI18n();
const { confirm } = useConfirmDialog();
const categoriesOpen = ref(false);

const columns = computed<DataTableColumn[]>(() => [
    { key: 'title', label: t('admin.events.event'), sortable: true, primary: true },
    { key: 'start_time', label: t('admin.events.schedule'), sortable: true },
    { key: 'users_count', label: t('admin.events.registration'), sortable: true },
]);

const formatDate = (value: string): string =>
    new Date(value).toLocaleString(locale.value === 'pt' ? 'pt-BR' : 'en-US');

const remove = async (event: EventItem): Promise<void> => {
    if (
        await confirm({
            message: t('admin.events.delete_confirm', { title: event.title }),
            confirmLabel: t('actions.delete'),
            intent: 'danger',
        })
    ) {
        router.delete(destroyEvent.url({ event: event.id }));
    }
};
</script>

<template>
    <Head :title="t('admin.events.title')" />
    <main class="space-y-4 p-3 sm:space-y-6 sm:p-4 md:p-8">
        <AdminPageHeader
            :kicker="t('admin.events.kicker')"
            :title="t('admin.events.title')"
            :description="t('admin.events.description')"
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
                :href="createEvent()"
                class="inline-flex items-center gap-2 rounded-xl bg-primary-foreground px-3.5 py-2.5 text-xs font-black text-primary transition hover:opacity-90 sm:px-4 sm:text-sm"
            >
                <Plus class="size-4 shrink-0" />
                <span>{{ t('admin.events.new') }}</span>
            </Link>
        </AdminPageHeader>

        <AdminDataTable
            :columns="columns"
            :rows="props.events.data"
            :empty-message="t('admin.events.empty')"
        >
            <template #cell-title="{ row }">
                <p class="font-bold text-card-foreground">{{ row.title }}</p>
                <p class="mt-0.5 truncate font-mono text-xs text-muted-foreground">
                    /{{ row.slug }}
                </p>
            </template>

            <template #cell-start_time="{ row }">
                <span class="inline-flex items-center gap-1.5 text-xs sm:text-sm">
                    <CalendarDays class="size-4 shrink-0 text-primary" />
                    {{ formatDate(row.start_time) }}
                </span>
            </template>

            <template #cell-users_count="{ row }">
                <span class="inline-flex items-center gap-1.5 text-xs sm:text-sm">
                    <Users class="size-4 shrink-0 text-emerald-600" />
                    {{
                        t('admin.events.registration_summary', {
                            users: row.users_count,
                            forms: row.forms_count,
                        })
                    }}
                </span>
            </template>

            <template #actions="{ row }">
                <Link
                    :href="showAdminEvent(row.id)"
                    class="grid size-9 place-items-center rounded-lg border border-border text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    :title="t('actions.view')"
                >
                    <Eye class="size-4" />
                </Link>
                <Link
                    :href="editEvent({ event: row.id })"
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
                        v-for="link in props.events.links"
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
            category-type="event"
            :categories="categories"
            @close="categoriesOpen = false"
        />
    </main>
</template>
