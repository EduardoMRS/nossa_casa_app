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

    <main class="space-y-6 p-4 md:p-8">
        <header
            class="flex flex-col justify-between gap-5 rounded-2xl bg-gradient-to-br from-slate-900 to-indigo-900 p-7 text-white shadow-sm md:flex-row md:items-end"
        >
            <div>
                <p
                    class="text-xs font-black tracking-[0.18em] text-cyan-200 uppercase"
                >
                    {{ church.name }}
                </p>
                <h1 class="mt-2 text-3xl font-black">
                    {{ t('admin.social.title') }}
                </h1>
                <p class="mt-2 max-w-2xl text-sm text-indigo-100">
                    {{ t('admin.social.description') }}
                </p>
            </div>
            <div class="flex flex-col gap-2 sm:flex-row">
                <select
                    v-if="churches.length > 1"
                    v-model="selectedChurchId"
                    class="rounded-xl border-white/30 bg-slate-900 px-3 py-2 text-sm text-white"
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
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-white px-4 py-3 text-sm font-black text-slate-900 disabled:opacity-50"
                    @click="connectMeta"
                >
                    <Share2 class="size-4" />
                    {{ t('admin.social.connect_meta') }}
                </button>
            </div>
        </header>

        <section
            v-if="!metaConfigured"
            class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"
        >
            {{ t('admin.social.meta_not_configured') }}
        </section>

        <section
            v-if="pendingPages.length"
            class="space-y-3 rounded-2xl border border-indigo-200 bg-indigo-50 p-5"
        >
            <h2 class="text-sm font-black text-indigo-950">
                {{ t('admin.social.select_page_title') }}
            </h2>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <select
                    v-model="selectedPageId"
                    class="flex-1 rounded-xl border-indigo-200 bg-white text-sm"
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
                    class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-bold text-white"
                    @click="submitPendingPage"
                >
                    {{ t('admin.social.confirm_page') }}
                </button>
            </div>
        </section>

        <section class="grid gap-4 md:grid-cols-2">
            <article
                v-for="account in accounts"
                :key="account.id"
                class="flex items-center justify-between gap-4 rounded-2xl border bg-white p-5 shadow-sm"
            >
                <div class="min-w-0">
                    <span
                        class="inline-block rounded bg-slate-100 px-2 py-0.5 text-[11px] font-black uppercase text-slate-700"
                    >
                        {{ t(`admin.social.platforms.${account.platform}`) }}
                    </span>
                    <h2 class="mt-2 truncate text-base font-black text-slate-900">
                        {{ account.name }}
                    </h2>
                    <p v-if="account.username" class="text-xs text-slate-500">
                        @{{ account.username }}
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-rose-200 px-3 py-2 text-xs font-bold text-rose-700"
                    @click="disconnectAccount(account)"
                >
                    <Unlink class="size-3.5" />
                    {{ t('admin.social.disconnect') }}
                </button>
            </article>
            <p
                v-if="!accounts.length"
                class="col-span-full rounded-2xl border-2 border-dashed bg-white p-6 text-center text-sm text-slate-500"
            >
                {{ t('admin.social.no_accounts') }}
            </p>
        </section>

        <section class="rounded-2xl border bg-white shadow-sm">
            <header class="border-b p-5">
                <h2 class="text-base font-black text-slate-950">
                    {{ t('admin.social.publications_title') }}
                </h2>
            </header>
            <div v-if="publications.length" class="divide-y">
                <article
                    v-for="publication in publications"
                    :key="publication.id"
                    class="flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center"
                >
                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                class="rounded bg-slate-100 px-2 py-0.5 text-[10px] font-black uppercase text-slate-700"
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
                                    'bg-emerald-50 text-emerald-700':
                                        publication.status === 'published',
                                    'bg-amber-50 text-amber-700':
                                        publication.status === 'pending' ||
                                        publication.status === 'scheduled',
                                    'bg-rose-50 text-rose-700':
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
                        <p class="truncate font-bold text-slate-900">
                            {{ publication.post_title }}
                        </p>
                        <p class="text-xs text-slate-500">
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
                            class="text-xs font-medium text-rose-600"
                        >
                            {{ publication.error_message }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a
                            v-if="publication.permalink"
                            :href="publication.permalink"
                            target="_blank"
                            class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-xs font-bold text-indigo-700"
                        >
                            <ExternalLink class="size-3.5" />
                            {{ t('admin.social.view_post') }}
                        </a>
                        <button
                            v-if="publication.status === 'failed'"
                            type="button"
                            class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-xs font-bold"
                            @click="retryPublication(publication)"
                        >
                            <RotateCcw class="size-3.5" />
                            {{ t('admin.social.retry') }}
                        </button>
                        <button
                            v-if="publication.external_post_id"
                            type="button"
                            class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-xs font-bold"
                            @click="syncMetrics(publication)"
                        >
                            <RefreshCw class="size-3.5" />
                            {{ t('admin.social.sync_metrics') }}
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 rounded-lg border border-rose-200 px-2.5 py-1.5 text-xs font-bold text-rose-700"
                            @click="deletePublication(publication)"
                        >
                            <Trash2 class="size-3.5" />
                            {{ t('actions.delete') }}
                        </button>
                    </div>
                </article>
            </div>
            <p v-else class="p-6 text-center text-sm text-slate-500">
                {{ t('admin.social.no_publications') }}
            </p>
        </section>
    </main>
</template>
