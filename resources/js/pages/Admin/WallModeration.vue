<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { MessageSquare, Search, Trash2 } from '@lucide/vue';
import axios from 'axios';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useI18n } from '@/lib/i18n';

type CommentItem = {
    id: string;
    content: string;
    commentable_type: string;
    commentable_title: string;
    created_at: string;
    user?: { first_name: string; last_name: string } | null;
};
const props = defineProps<{
    comments: { data: CommentItem[] };
    stats: Array<{ label: string; value: number }>;
}>();
const comments = ref([...props.comments.data]);
const query = ref('');
const type = ref('');
const { locale, t } = useI18n();
const { confirm } = useConfirmDialog();
const filtered = computed(() =>
    comments.value.filter(
        (comment) =>
            (!type.value || comment.commentable_type === type.value) &&
            `${comment.content} ${comment.commentable_title} ${comment.user?.first_name ?? ''} ${comment.user?.last_name ?? ''}`
                .toLowerCase()
                .includes(query.value.toLowerCase()),
    ),
);
async function remove(comment: CommentItem): Promise<void> {
    if (
        !(await confirm({
            message: t('admin.wall.remove_confirm'),
            confirmLabel: t('actions.delete'),
            intent: 'danger',
        }))
    ) {
        return;
    }

    await axios.delete(`/api/comments/${comment.id}`);
    comments.value = comments.value.filter((item) => item.id !== comment.id);
    toast.success(t('admin.wall.removed'));
}
</script>

<template>
    <Head :title="t('admin.wall.title')" />
    <main class="space-y-4 p-3 sm:space-y-6 sm:p-4 md:p-8">
        <AdminPageHeader
            :kicker="t('admin.wall.kicker')"
            :title="t('admin.wall.title')"
            :description="t('admin.wall.description')"
        />

        <section class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 sm:gap-4">
            <article
                v-for="(stat, index) in stats"
                :key="stat.label"
                class="rounded-2xl border border-border bg-card p-3.5 text-card-foreground shadow-sm sm:p-5"
            >
                <p
                    class="truncate text-[11px] font-bold tracking-wider text-muted-foreground uppercase sm:text-xs"
                >
                    {{ t(`admin.wall.stats.${index}`) }}
                </p>
                <p class="mt-1.5 text-2xl font-black sm:mt-2 sm:text-3xl">
                    {{ stat.value }}
                </p>
            </article>
        </section>

        <section
            class="overflow-hidden rounded-2xl border border-border bg-card text-card-foreground shadow-sm"
        >
            <header
                class="flex flex-col gap-3 border-b border-border bg-muted/20 p-3.5 sm:p-4 md:flex-row md:items-center md:justify-between"
            >
                <div>
                    <h2 class="flex items-center gap-2 text-sm font-black sm:text-base">
                        <MessageSquare class="size-4 text-primary" />
                        {{ t('admin.wall.recent_comments') }}
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        {{
                            t('admin.wall.items_page', {
                                count: filtered.length,
                            })
                        }}
                    </p>
                </div>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <label class="relative block w-full sm:w-56">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <input
                            v-model="query"
                            class="h-10 w-full rounded-xl border border-input bg-background pr-3 pl-9 text-sm text-foreground sm:h-9 sm:rounded-lg"
                            :placeholder="t('admin.wall.search')"
                        />
                    </label>
                    <select
                        v-model="type"
                        class="h-10 w-full rounded-xl border border-input bg-background px-3 text-sm text-foreground sm:h-9 sm:w-auto sm:rounded-lg"
                    >
                        <option value="">
                            {{ t('admin.wall.all_types') }}
                        </option>
                        <option value="post">
                            {{ t('posts.index.title') }}
                        </option>
                        <option value="event">{{ t('nav.events') }}</option>
                        <option value="media">{{ t('nav.gallery') }}</option>
                    </select>
                </div>
            </header>

            <div v-if="filtered.length" class="divide-y divide-border">
                <article
                    v-for="comment in filtered"
                    :key="comment.id"
                    class="grid gap-3 p-3.5 sm:p-5 md:grid-cols-[12rem_minmax(0,1fr)_auto] md:gap-4"
                >
                    <div class="flex items-baseline justify-between gap-2 md:block">
                        <p class="text-sm font-bold text-card-foreground">
                            {{
                                comment.user
                                    ? `${comment.user.first_name} ${comment.user.last_name}`
                                    : t('admin.wall.removed_user')
                            }}
                        </p>
                        <p class="text-[11px] text-muted-foreground md:mt-1 md:text-xs">
                            {{
                                new Date(comment.created_at).toLocaleString(
                                    locale === 'pt' ? 'pt-BR' : 'en-US',
                                )
                            }}
                        </p>
                    </div>
                    <div class="min-w-0">
                        <span
                            class="inline-flex rounded-full bg-primary/10 px-2 py-0.5 text-[10px] font-black text-primary uppercase"
                        >
                            {{ comment.commentable_type }}
                        </span>
                        <p class="mt-1.5 text-xs font-bold text-muted-foreground">
                            {{ comment.commentable_title }}
                        </p>
                        <p class="mt-1.5 text-sm leading-6 break-words text-card-foreground">
                            {{ comment.content }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex min-h-9 w-full items-center justify-center gap-2 rounded-lg border border-destructive/30 px-3 py-2 text-xs font-bold text-destructive transition hover:bg-destructive/10 md:h-fit md:w-auto"
                        @click="remove(comment)"
                    >
                        <Trash2 class="size-4" />
                        {{ t('admin.common.remove') }}
                    </button>
                </article>
            </div>
            <p v-else class="p-10 text-center text-sm text-muted-foreground">
                {{ t('admin.wall.empty') }}
            </p>
        </section>
    </main>
</template>
