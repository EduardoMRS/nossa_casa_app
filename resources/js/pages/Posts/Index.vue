<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Clock,
    Edit,
    Eye,
    Heart,
    MessageCircle,
    Plus,
    Tags,
    Trash,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import { destroy } from '@/actions/App/Http/Controllers/PostController';
import AdminDataTable from '@/components/AdminDataTable.vue';
import type { DataTableColumn } from '@/components/AdminDataTable.vue';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import CategoryManagerModal from '@/components/CategoryManagerModal.vue';
import type { ManagedCategory } from '@/components/CategoryManagerModal.vue';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useI18n } from '@/lib/i18n';
import { create, edit, show } from '@/routes/posts';

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface User {
    id: string;
    first_name: string;
    last_name: string;
    email: string;
}

export interface PostMetrics {
    comments_count: number;
    reactions_count: number;
}

export interface Post {
    id: string;
    title: string;
    slug: string;
    content: string;
    published_at: string | null;
    expires_at: string | null;
    author: User;
    metrics: PostMetrics;
    translations: Record<string, string> | any[];
}

const props = defineProps<{
    posts: {
        data: Post[];
        links: PaginationLink[];
        from: number | null;
        to: number | null;
        total: number;
    };
    categories: ManagedCategory[];
}>();
const { locale, t } = useI18n();
const { confirm } = useConfirmDialog();
const categoriesOpen = ref(false);

const columns = computed<DataTableColumn[]>(() => [
    { key: 'title', label: t('posts.index.content'), sortable: true, primary: true },
    { key: 'author_name', label: t('posts.index.author'), sortable: true },
    { key: 'engagement', label: t('posts.index.engagement') },
    { key: 'published_at', label: t('posts.index.status'), sortable: true },
]);

const getTitle = (post: Post) => {
    if (!Array.isArray(post.translations) && post.translations?.title) {
        return post.translations.title;
    }

    return post.title;
};

const tableRows = computed(() =>
    props.posts.data.map((post) => ({
        ...post,
        display_title: getTitle(post),
        author_name: `${post.author.first_name} ${post.author.last_name}`.trim(),
    })),
);

const deletePost = async (id: string): Promise<void> => {
    if (
        await confirm({
            message: t('posts.shared.delete_confirm'),
            confirmLabel: t('actions.delete'),
            intent: 'danger',
        })
    ) {
        router.delete(destroy.url({ post: id }));
    }
};

const formatDate = (dateString: string | null) => {
    if (!dateString) {
        return null;
    }

    return new Date(dateString).toLocaleDateString(
        locale.value === 'pt' ? 'pt-BR' : 'en-US',
        {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        },
    );
};
</script>

<template>
    <main class="min-h-screen space-y-4 p-3 sm:space-y-6 sm:p-4 md:p-8">
        <Head :title="t('posts.index.meta_title')" />

        <div class="mx-auto max-w-7xl space-y-4 sm:space-y-6">
            <AdminPageHeader
                :kicker="t('navigation.communication')"
                :title="t('posts.index.title')"
                :description="t('posts.index.description')"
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
                    <span>{{ t('posts.index.new') }}</span>
                </Link>
            </AdminPageHeader>

            <AdminDataTable
                :columns="columns"
                :rows="tableRows"
                :empty-message="t('posts.index.empty')"
            >
                <template #cell-title="{ row }">
                    <p class="max-w-md truncate font-bold text-card-foreground">
                        {{ row.display_title }}
                    </p>
                    <p class="mt-0.5 truncate font-mono text-xs text-muted-foreground">
                        /{{ row.slug }}
                    </p>
                </template>

                <template #cell-author_name="{ row }">
                    <div class="inline-flex items-center gap-2 md:flex">
                        <div
                            class="hidden h-8 w-8 shrink-0 place-items-center rounded-full border border-border bg-muted text-xs font-bold text-foreground md:grid"
                        >
                            {{ row.author.first_name.charAt(0) }}{{ row.author.last_name.charAt(0) }}
                        </div>
                        <span class="text-foreground">{{ row.author_name }}</span>
                    </div>
                </template>

                <template #cell-engagement="{ row }">
                    <div class="inline-flex items-center gap-3 text-muted-foreground">
                        <span class="inline-flex items-center gap-1 text-xs">
                            <Heart class="h-3.5 w-3.5" />
                            {{ row.metrics.reactions_count }}
                        </span>
                        <span class="inline-flex items-center gap-1 text-xs">
                            <MessageCircle class="h-3.5 w-3.5" />
                            {{ row.metrics.comments_count }}
                        </span>
                    </div>
                </template>

                <template #cell-published_at="{ row }">
                    <div class="inline-flex items-center gap-1.5 text-xs sm:text-sm">
                        <Clock
                            class="h-3.5 w-3.5 shrink-0"
                            :style="{
                                color: row.published_at
                                    ? 'var(--primary)'
                                    : 'var(--muted-foreground)',
                            }"
                        />
                        <span class="text-foreground">
                            {{ formatDate(row.published_at) ?? t('posts.index.draft') }}
                        </span>
                    </div>
                </template>

                <template #actions="{ row }">
                    <Link
                        :href="show({ post: row.id })"
                        class="grid size-9 place-items-center rounded-lg border border-border text-muted-foreground transition hover:bg-muted hover:text-foreground"
                        :title="t('actions.view')"
                    >
                        <Eye class="h-4 w-4" />
                    </Link>
                    <Link
                        :href="edit({ post: row.id })"
                        class="grid size-9 place-items-center rounded-lg border border-border text-primary transition hover:bg-primary/10"
                        :title="t('actions.edit')"
                    >
                        <Edit class="h-4 w-4" />
                    </Link>
                    <button
                        type="button"
                        class="grid size-9 place-items-center rounded-lg border border-destructive/30 text-destructive transition hover:bg-destructive/10"
                        :title="t('actions.delete')"
                        @click="deletePost(row.id)"
                    >
                        <Trash class="h-4 w-4" />
                    </button>
                </template>

                <template #pagination>
                    <nav class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                        <Link
                            v-for="link in props.posts.links"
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
                category-type="post"
                :categories="categories"
                @close="categoriesOpen = false"
            />
        </div>
    </main>
</template>
