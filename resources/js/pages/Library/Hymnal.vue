<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    CloudDownload,
    LoaderCircle,
    Minus,
    Music,
    Plus,
    Search,
    WifiOff,
} from '@lucide/vue';
import axios from 'axios';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from '@/lib/i18n';

type HymnalCollection = {
    id: string;
    name: string;
    abbreviation: string;
    language: string;
    language_code: string;
    description: string;
    offline_available: boolean;
};

type HymnItem = {
    number: number;
    title: string;
    chorus: string | null;
    verses: string[];
};

const props = defineProps<{
    collections: HymnalCollection[];
    defaultCollection: string;
}>();

const { t } = useI18n();
const HYMNAL_CACHE_NAME = 'nossa-casa-hymnal-v1';

const selectedCollectionId = ref(
    props.collections.some((c) => c.id === props.defaultCollection)
        ? props.defaultCollection
        : (props.collections[0]?.id ?? 'pt-br-harpa'),
);
const hymns = ref<HymnItem[]>([]);
const selectedHymn = ref<HymnItem | null>(null);
const query = ref('');
const loading = ref(false);
const error = ref('');
const isOnline = ref(true);
const offlineReady = ref<Record<string, boolean>>({});
const savingOffline = ref(false);
const fontSize = ref(18);

const normalizeText = (value: string): string =>
    value
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');

const filteredHymns = computed(() => {
    const needle = normalizeText(query.value.trim());
    if (!needle) {
        return hymns.value;
    }

    return hymns.value.filter((hymn) => {
        if (String(hymn.number) === needle || String(hymn.number).startsWith(needle)) {
            return true;
        }
        if (normalizeText(hymn.title).includes(needle)) {
            return true;
        }
        if (hymn.chorus && normalizeText(hymn.chorus).includes(needle)) {
            return true;
        }
        return hymn.verses.some((verse) => normalizeText(verse).includes(needle));
    });
});

const selectedIndex = computed(() =>
    selectedHymn.value
        ? hymns.value.findIndex((h) => h.number === selectedHymn.value?.number)
        : -1,
);

const collectionUrl = (collectionId: string): string =>
    `/api/hymnal/${encodeURIComponent(collectionId)}/hymns`;

const readFromCache = async (collectionId: string): Promise<HymnItem[] | null> => {
    if (typeof caches === 'undefined') {
        return null;
    }

    try {
        const cache = await caches.open(HYMNAL_CACHE_NAME);
        const cached = await cache.match(collectionUrl(collectionId));
        if (!cached) {
            return null;
        }
        const data = (await cached.json()) as { hymns?: HymnItem[] };
        offlineReady.value = { ...offlineReady.value, [collectionId]: true };
        return Array.isArray(data.hymns) ? data.hymns : null;
    } catch {
        return null;
    }
};

const loadCollection = async (): Promise<void> => {
    const id = selectedCollectionId.value;
    if (!id) {
        return;
    }

    loading.value = true;
    error.value = '';
    selectedHymn.value = null;

    try {
        const cached = await readFromCache(id);
        if (cached && cached.length) {
            hymns.value = cached;
            if (!isOnline.value) {
                return;
            }
        }

        const response = await axios.get<{ hymns: HymnItem[] }>(collectionUrl(id));
        hymns.value = response.data.hymns ?? [];
    } catch {
        const cached = await readFromCache(id);
        if (cached && cached.length) {
            hymns.value = cached;
        } else {
            hymns.value = [];
            error.value = t('library.hymnal.load_error');
        }
    } finally {
        loading.value = false;
    }
};

const saveCollectionOffline = async (): Promise<void> => {
    const id = selectedCollectionId.value;
    if (!id || typeof caches === 'undefined') {
        return;
    }

    savingOffline.value = true;
    try {
        const response = await fetch(collectionUrl(id), {
            credentials: 'same-origin',
        });
        if (!response.ok) {
            throw new Error('fetch_failed');
        }
        const cache = await caches.open(HYMNAL_CACHE_NAME);
        await cache.put(collectionUrl(id), response.clone());
        const data = (await response.json()) as { hymns?: HymnItem[] };
        if (Array.isArray(data.hymns)) {
            hymns.value = data.hymns;
        }
        offlineReady.value = { ...offlineReady.value, [id]: true };
    } catch {
        error.value = t('library.hymnal.offline_error');
    } finally {
        savingOffline.value = false;
    }
};

const moveHymn = (delta: -1 | 1): void => {
    const next = hymns.value[selectedIndex.value + delta];
    if (next) {
        selectedHymn.value = next;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
};

const handleOnline = (): void => {
    isOnline.value = true;
};
const handleOffline = (): void => {
    isOnline.value = false;
};

onMounted(() => {
    isOnline.value = navigator.onLine;
    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);
    void loadCollection();
});

onBeforeUnmount(() => {
    window.removeEventListener('online', handleOnline);
    window.removeEventListener('offline', handleOffline);
});
</script>

<template>
    <div class="mx-auto max-w-4xl px-3 py-5 sm:px-6 sm:py-8">
        <Head :title="t('library.hymnal.title')" />

        <header class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2.5">
                    <span
                        class="grid size-10 place-items-center rounded-xl bg-[var(--church-primary,#4f46e5)] text-white shadow-sm"
                    >
                        <Music class="size-5" />
                    </span>
                    <div>
                        <h1 class="text-xl font-black sm:text-2xl">
                            {{ t('library.hymnal.title') }}
                        </h1>
                        <p class="text-xs text-[var(--reader-muted)]">
                            {{ t('library.hymnal.hymns_count', { count: hymns.length }) }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <span
                        v-if="!isOnline"
                        class="inline-flex items-center gap-1 rounded-full bg-amber-500/15 px-2.5 py-1 text-xs font-bold text-amber-700"
                    >
                        <WifiOff class="size-3.5" />
                        Offline
                    </span>
                    <button
                        type="button"
                        :disabled="savingOffline || !isOnline"
                        class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-[var(--church-primary,#4f46e5)] px-3.5 py-2 text-xs font-bold text-white transition hover:brightness-110 disabled:opacity-60"
                        @click="saveCollectionOffline"
                    >
                        <LoaderCircle
                            v-if="savingOffline"
                            class="size-4 animate-spin"
                        />
                        <CheckCircle2
                            v-else-if="offlineReady[selectedCollectionId]"
                            class="size-4"
                        />
                        <CloudDownload v-else class="size-4" />
                        <span>
                            {{
                                savingOffline
                                    ? t('library.hymnal.offline_saving')
                                    : offlineReady[selectedCollectionId]
                                      ? t('library.hymnal.offline_saved')
                                      : t('library.hymnal.offline_download')
                            }}
                        </span>
                    </button>
                </div>
            </div>

            <div class="grid gap-2.5 sm:grid-cols-[14rem_minmax(0,1fr)]">
                <select
                    v-model="selectedCollectionId"
                    class="h-10 rounded-xl border border-[var(--reader-border)] bg-[var(--reader-surface)] px-3 text-sm font-semibold text-[var(--reader-text)]"
                    @change="loadCollection"
                >
                    <option
                        v-for="item in collections"
                        :key="item.id"
                        :value="item.id"
                    >
                        {{ item.name }} ({{ item.language }})
                    </option>
                </select>
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-[var(--reader-muted)]"
                    />
                    <input
                        v-model="query"
                        type="search"
                        class="h-10 w-full rounded-xl border border-[var(--reader-border)] bg-[var(--reader-surface)] pr-3 pl-9 text-sm text-[var(--reader-text)] placeholder:text-[var(--reader-muted)]"
                        :placeholder="t('library.hymnal.search_placeholder')"
                        @input="selectedHymn = null"
                    />
                </div>
            </div>
        </header>

        <p
            v-if="error"
            class="mt-6 rounded-2xl border border-rose-300/60 bg-rose-500/10 p-4 text-center text-sm font-semibold text-rose-700"
        >
            {{ error }}
        </p>

        <div
            v-else-if="loading && !hymns.length"
            class="mt-10 flex justify-center"
        >
            <LoaderCircle class="size-8 animate-spin text-[var(--reader-muted)]" />
        </div>

        <!-- Hymn Reading View -->
        <article
            v-else-if="selectedHymn"
            class="mt-5 rounded-2xl border border-[var(--reader-border)] bg-[var(--reader-surface)] p-4 shadow-sm sm:p-7"
        >
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--reader-border)] pb-4">
                <button
                    type="button"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-[var(--reader-border)] px-3 py-1.5 text-xs font-bold"
                    @click="selectedHymn = null"
                >
                    <ArrowLeft class="size-3.5" />
                    {{ t('library.hymnal.back_to_list') }}
                </button>
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        class="grid size-9 place-items-center rounded-lg border border-[var(--reader-border)]"
                        @click="fontSize = Math.max(14, fontSize - 2)"
                    >
                        <Minus class="size-4" />
                    </button>
                    <button
                        type="button"
                        class="grid size-9 place-items-center rounded-lg border border-[var(--reader-border)]"
                        @click="fontSize = Math.min(28, fontSize + 2)"
                    >
                        <Plus class="size-4" />
                    </button>
                </div>
            </div>

            <div class="mt-5 text-center">
                <span
                    class="inline-block rounded-full bg-[var(--church-primary,#4f46e5)]/15 px-3 py-0.5 font-mono text-xs font-black text-[var(--church-primary,#4f46e5)]"
                >
                    #{{ selectedHymn.number }}
                </span>
                <h2 class="mt-2 text-2xl font-black sm:text-3xl">
                    {{ selectedHymn.title }}
                </h2>
            </div>

            <div
                class="mx-auto mt-6 max-w-2xl space-y-6 font-serif leading-relaxed"
                :style="{ fontSize: `${fontSize}px` }"
            >
                <div
                    v-if="selectedHymn.chorus"
                    class="rounded-xl border-l-4 border-[var(--church-primary,#4f46e5)] bg-[var(--reader-bg)] p-4 italic"
                >
                    <p class="mb-1 font-sans text-[11px] font-black tracking-wider uppercase text-[var(--church-primary,#4f46e5)] not-italic">
                        {{ t('library.hymnal.chorus') }}
                    </p>
                    <p class="whitespace-pre-line">{{ selectedHymn.chorus }}</p>
                </div>

                <div
                    v-for="(verse, idx) in selectedHymn.verses"
                    :key="idx"
                    class="space-y-1"
                >
                    <p class="font-sans text-xs font-black text-[var(--reader-muted)]">
                        {{ idx + 1 }}
                    </p>
                    <p class="whitespace-pre-line">{{ verse }}</p>
                </div>
            </div>

            <footer class="mt-8 flex items-center justify-between gap-3 border-t border-[var(--reader-border)] pt-5">
                <button
                    type="button"
                    :disabled="selectedIndex <= 0"
                    class="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-[var(--reader-border)] px-4 py-2 text-xs font-bold disabled:opacity-30"
                    @click="moveHymn(-1)"
                >
                    <ChevronLeft class="size-4" />
                    {{ t('library.hymnal.previous') }}
                </button>
                <button
                    type="button"
                    :disabled="selectedIndex < 0 || selectedIndex >= hymns.length - 1"
                    class="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-[var(--reader-border)] px-4 py-2 text-xs font-bold disabled:opacity-30"
                    @click="moveHymn(1)"
                >
                    {{ t('library.hymnal.next') }}
                    <ChevronRight class="size-4" />
                </button>
            </footer>
        </article>

        <!-- Hymn List -->
        <section v-else class="mt-5">
            <div
                v-if="filteredHymns.length"
                class="grid gap-2 sm:grid-cols-2"
            >
                <button
                    v-for="hymn in filteredHymns"
                    :key="hymn.number"
                    type="button"
                    class="flex items-center gap-3 rounded-xl border border-[var(--reader-border)] bg-[var(--reader-surface)] p-3.5 text-left transition hover:border-[var(--church-primary,#4f46e5)]"
                    @click="selectedHymn = hymn"
                >
                    <span
                        class="grid size-10 shrink-0 place-items-center rounded-lg bg-[var(--church-primary,#4f46e5)]/12 font-mono text-sm font-black text-[var(--church-primary,#4f46e5)]"
                    >
                        {{ hymn.number }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-bold">
                            {{ hymn.title }}
                        </p>
                        <p
                            v-if="hymn.chorus || hymn.verses[0]"
                            class="mt-0.5 truncate text-xs text-[var(--reader-muted)]"
                        >
                            {{ (hymn.chorus || hymn.verses[0]).split('\n')[0] }}
                        </p>
                    </div>
                </button>
            </div>
            <p
                v-else
                class="mt-8 rounded-2xl border border-dashed border-[var(--reader-border)] p-8 text-center text-sm text-[var(--reader-muted)]"
            >
                {{ t('library.hymnal.empty') }}
            </p>
        </section>
    </div>
</template>
