<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    ExternalLink,
    RefreshCw,
    RotateCcw,
    Share2,
    Trash2,
    Unlink,
} from '@lucide/vue';
import { ref } from 'vue';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useI18n } from '@/lib/i18n';

type SocialAccountItem = {
    id: string;
    church_id: string;
    platform: string;
    external_id: string;
    name: string;
    username: string | null;
    is_active: boolean;
    token_expires_at: string | null;
};

type SocialPublicationItem = {
    id: string;
    post_id: string;
    post_title: string;
    platform: string;
    external_post_id: string | null;
    permalink: string | null;
    status: string;
    scheduled_at: string | null;
    published_at: string | null;
    error_message: string | null;
    metrics: { likes?: number; comments?: number; shares?: number } | null;
    metrics_synced_at: string | null;
};

type PendingPageItem = {
    id: string;
    name: string;
    instagram_username: string | null;
};

const props = defineProps<{
    church: { id: string; name: string };
    churches: Array<{ id: string; name: string }>;
    metaConfigured: boolean;
    accounts: SocialAccountItem[];
    publications: SocialPublicationItem[];
    pendingPages: PendingPageItem[];
}>();

const { locale, t } = useI18n();
const { confirm } = useConfirmDialog();
const selectedChurchId = ref(props.church.id);
const selectedPageId = ref(props.pendingPages[0]?.id ?? '');

const switchChurch = (): void => {
    router.get('/dashboard/social', { church_id: selectedChurchId.value });
};

const connectMeta = (): void => {
    window.location.href = `/dashboard/social/oauth/redirect?church_id=${encodeURIComponent(props.church.id)}`;
};

const submitPendingPage = (): void => {
    if (!selectedPageId.value) {
        return;
    }

    router.post('/dashboard/social/connect-page', {
        church_id: props.church.id,
        page_id: selectedPageId.value,
    });
};

const disconnectAccount = async (account: SocialAccountItem): Promise<void> => {
    if (
        !(await confirm({
            message: t('admin.social.disconnect_confirm', {
                name: account.name,
            }),
            intent: 'danger',
        }))
    ) {
        return;
    }

    router.delete(`/dashboard/social/accounts/${account.id}`);
};

const retryPublication = (publication: SocialPublicationItem): void => {
    router.post(`/dashboard/social/publications/${publication.id}/retry`);
};

const syncMetrics = (publication: SocialPublicationItem): void => {
    router.post(`/dashboard/social/publications/${publication.id}/sync-metrics`);
};

const deletePublication = async (
    publication: SocialPublicationItem,
): Promise<void> => {
    if (
        !(await confirm({
            message: t('admin.social.delete_publication_confirm', {
                title: publication.post_title,
            }),
            intent: 'danger',
        }))
    ) {
        return;
    }

    router.delete(`/dashboard/social/publications/${publication.id}`);
};

const formatDate = (value: string | null): string =>
    value
        ? new Intl.DateTimeFormat(locale.value, {
              dateStyle: 'short',
              timeStyle: 'short',
          }).format(new Date(value))
        : '—';
</script>

<template>
    <Head :title="t('admin.social.title')" />

    <main class="space-y-4 p-3 sm:space-y-6 sm:p-4 md:p-8">
        <AdminPageHeader
            :kicker="church.name"
            :title="t('admin.social.title')"
            :description="t('admin.social.description')"
        >
            <select
                v-if="churches.length > 1"
                v-model="selectedChurchId"
                class="min-h-10 w-full rounded-xl border border-primary-foreground/30 bg-primary-foreground/10 px-3 py-2 text-xs font-bold text-primary-foreground sm:w-auto sm:text-sm"
                :aria-label="t('admin.social.select_church')"
                @change="switchChurch"
            >
                <option
                    v-for="option in churches"
                    :key="option.id"
                    :value="option.id"
                    class="text-slate-950"
                >
                    {{ option.name }}
                </option>
            </select>
            <button
                type="button"
                :disabled="!metaConfigured"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary-foreground px-4 py-2.5 text-xs font-black text-primary transition hover:opacity-90 disabled:opacity-50 sm:text-sm"
                @click="connectMeta"
            >
                <Share2 class="size-4 shrink-0" />
                <span>{{ t('admin.social.connect_meta') }}</span>
            </button>
        </AdminPageHeader>

        <section
            v-if="!metaConfigured"
            class="rounded-2xl border border-amber-300/60 bg-amber-50/90 p-4 text-sm text-amber-950 dark:border-amber-500/30 dark:bg-amber-950/30 dark:text-amber-200"
        >
            {{ t('admin.social.meta_not_configured') }}
        </section>

        <section
            v-if="pendingPages.length"
            class="space-y-3 rounded-2xl border border-primary/30 bg-primary/5 p-4 sm:p-5"
        >
            <h2 class="text-sm font-black text-foreground">
                {{ t('admin.social.select_page_title') }}
            </h2>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <select
                    v-model="selectedPageId"
                    class="h-10 flex-1 rounded-xl border border-input bg-background px-3 text-sm text-foreground"
                >
                    <option
                        v-for="page in pendingPages"
                        :key="page.id"
                        :value="page.id"
                    >
                        {{ page.name }}
                        <template v-if="page.instagram_username">
                            (@{{ page.instagram_username }})
                        </template>
                    </option>
                </select>
                <button
                    type="button"
                    class="min-h-10 rounded-xl bg-primary px-4 py-2 text-sm font-bold text-primary-foreground"
                    @click="submitPendingPage"
                >
                    {{ t('admin.social.confirm_page') }}
                </button>
            </div>
        </section>

        <section class="grid gap-3 sm:gap-4 md:grid-cols-2">
            <article
                v-for="account in accounts"
                :key="account.id"
                class="flex flex-col justify-between gap-3 rounded-2xl border border-border bg-card p-4 text-card-foreground shadow-sm sm:flex-row sm:items-center sm:p-5"
            >
                <div class="min-w-0">
                    <span
                        class="inline-block rounded bg-muted px-2 py-0.5 text-[11px] font-black text-muted-foreground uppercase"
                    >
                        {{ t(`admin.social.platforms.${account.platform}`) }}
                    </span>
                    <h2 class="mt-2 truncate text-base font-black text-card-foreground">
                        {{ account.name }}
                    </h2>
                    <p v-if="account.username" class="truncate text-xs text-muted-foreground">
                        @{{ account.username }}
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex min-h-9 shrink-0 items-center justify-center gap-1.5 rounded-lg border border-destructive/30 px-3 py-2 text-xs font-bold text-destructive transition hover:bg-destructive/10"
                    @click="disconnectAccount(account)"
                >
                    <Unlink class="size-3.5" />
                    {{ t('admin.social.disconnect') }}
                </button>
            </article>
            <p
                v-if="!accounts.length"
                class="col-span-full rounded-2xl border-2 border-dashed border-border bg-card p-6 text-center text-sm text-muted-foreground"
            >
                {{ t('admin.social.no_accounts') }}
            </p>
        </section>

        <section class="overflow-hidden rounded-2xl border border-border bg-card text-card-foreground shadow-sm">
            <header class="border-b border-border bg-muted/20 p-4 sm:p-5">
                <h2 class="text-base font-black text-card-foreground">
                    {{ t('admin.social.publications_title') }}
                </h2>
            </header>
            <div v-if="publications.length" class="divide-y divide-border">
                <article
                    v-for="publication in publications"
                    :key="publication.id"
                    class="flex flex-col justify-between gap-3 p-4 sm:flex-row sm:items-center sm:gap-4 sm:p-5"
                >
                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="rounded bg-muted px-2 py-0.5 text-[10px] font-black text-muted-foreground uppercase"
                            >
                                {{
                                    t(
                                        `admin.social.platforms.${publication.platform}`,
                                    )
                                }}
                            </span>
                            <span
                                class="rounded px-2 py-0.5 text-[10px] font-black uppercase"
                                :class="{
                                    'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300':
                                        publication.status === 'published',
                                    'bg-amber-500/15 text-amber-800 dark:text-amber-300':
                                        publication.status === 'pending' ||
                                        publication.status === 'scheduled',
                                    'bg-destructive/15 text-destructive':
                                        publication.status === 'failed',
                                }"
                            >
                                {{
                                    t(
                                        `admin.social.status.${publication.status}`,
                                    )
                                }}
                            </span>
                        </div>
                        <p class="truncate font-bold text-card-foreground">
                            {{ publication.post_title }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{
                                formatDate(
                                    publication.published_at ??
                                        publication.scheduled_at,
                                )
                            }}
                            <template v-if="publication.metrics">
                                ·
                                {{
                                    t('admin.social.metrics_summary', {
                                        likes: publication.metrics.likes ?? 0,
                                        comments:
                                            publication.metrics.comments ?? 0,
                                        shares: publication.metrics.shares ?? 0,
                                    })
                                }}
                            </template>
                        </p>
                        <p
                            v-if="publication.error_message"
                            class="text-xs font-medium text-destructive"
                        >
                            {{ publication.error_message }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-1.5 sm:gap-2">
                        <a
                            v-if="publication.permalink"
                            :href="publication.permalink"
                            target="_blank"
                            class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-border px-2.5 py-1.5 text-xs font-bold text-primary hover:bg-primary/10"
                        >
                            <ExternalLink class="size-3.5" />
                            {{ t('admin.social.view_post') }}
                        </a>
                        <button
                            v-if="publication.status === 'failed'"
                            type="button"
                            class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-border px-2.5 py-1.5 text-xs font-bold text-foreground hover:bg-muted"
                            @click="retryPublication(publication)"
                        >
                            <RotateCcw class="size-3.5" />
                            {{ t('admin.social.retry') }}
                        </button>
                        <button
                            v-if="publication.external_post_id"
                            type="button"
                            class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-border px-2.5 py-1.5 text-xs font-bold text-foreground hover:bg-muted"
                            @click="syncMetrics(publication)"
                        >
                            <RefreshCw class="size-3.5" />
                            {{ t('admin.social.sync_metrics') }}
                        </button>
                        <button
                            type="button"
                            class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-destructive/30 px-2.5 py-1.5 text-xs font-bold text-destructive hover:bg-destructive/10"
                            @click="deletePublication(publication)"
                        >
                            <Trash2 class="size-3.5" />
                            {{ t('actions.delete') }}
                        </button>
                    </div>
                </article>
            </div>
            <p v-else class="p-6 text-center text-sm text-muted-foreground">
                {{ t('admin.social.no_publications') }}
            </p>
        </section>
    </main>
</template>
