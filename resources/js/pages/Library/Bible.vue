<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import {
    BookOpen,
    CheckCircle2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    CloudDownload,
    Eraser,
    Highlighter,
    LoaderCircle,
    Search,
    WifiOff,
    X,
} from '@lucide/vue';
import axios from 'axios';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppModal from '@/components/AppModal.vue';
import { groupBibleVersionsByLanguage } from '@/lib/bibleLanguages';
import { useI18n } from '@/lib/i18n';
import {
    books as bibleBooks,
    chapter as bibleChapter,
    chapters as bibleChapters,
} from '@/routes/bible';

type BibleVersion = {
    id: string;
    name: string;
    abbreviation: string;
    language: string;
    language_code: string;
    scope: string;
    copyright: string;
    offline_available: boolean;
    offline_url: string | null;
};

type BibleBook = { slug: string; name: string };
type BibleVerse = {
    book: string;
    chapter: number;
    verse: number;
    text: string;
    heading?: string | null;
    note?: string | null;
};

type BibleSearchResult = {
    book_slug: string;
    book: string;
    book_index: number;
    chapter: number;
    verse: number;
    text: string;
};

type BibleCacheMessage = {
    type: string;
    completed?: number;
    total?: number;
    readyVersions?: string[];
};

type BibleReadingPosition = {
    version: string;
    book: string;
    chapter: number;
    book_index?: number | null;
    updated_at?: string | null;
};

type BibleHighlightColor = 'yellow' | 'green' | 'blue' | 'pink' | 'purple';
type BibleTextHighlight = {
    id: string;
    start: number;
    end: number;
    color: BibleHighlightColor;
};
type BibleHighlightFragment = {
    verse: number;
    start: number;
    end: number;
};
type PendingBibleHighlight = {
    text: string;
    fragments: BibleHighlightFragment[];
};
type BibleTextSegment = {
    key: string;
    text: string;
    color: BibleHighlightColor | null;
};

const bibleReadingPositionKey = 'nossa-casa:bible-reading-position:v1';
const bibleHighlightsKey = 'nossa-casa:bible-text-highlights:v2';
const highlightPalette: Array<{
    color: BibleHighlightColor;
    backgroundColor: string;
}> = [
    { color: 'yellow', backgroundColor: 'rgba(250, 204, 21, 0.38)' },
    { color: 'green', backgroundColor: 'rgba(74, 222, 128, 0.32)' },
    { color: 'blue', backgroundColor: 'rgba(96, 165, 250, 0.3)' },
    { color: 'pink', backgroundColor: 'rgba(244, 114, 182, 0.3)' },
    { color: 'purple', backgroundColor: 'rgba(192, 132, 252, 0.3)' },
];

const props = defineProps<{
    versions: BibleVersion[];
    defaultVersion: string | null;
    savedPosition?: BibleReadingPosition | null;
}>();

const page = usePage();
const isAuthenticated = computed(() => Boolean(page.props.auth?.user));
const { locale, t } = useI18n();
const matchesUserLanguage = (item: BibleVersion, lang: string): boolean => {
    const req = lang.toLowerCase().split(/[-_]/)[0];
    const code = (item.language_code ?? '').toLowerCase().split(/[-_]/)[0];
    const name = (item.language ?? '').toLowerCase();
    const idPrefix = (item.id ?? '').toLowerCase().split(/[-_]/)[0];

    if (req === 'pt') {
        return code === 'por' || code === 'pt' || idPrefix === 'pt' || name.includes('portugu');
    }
    if (req === 'en') {
        return code === 'eng' || code === 'en' || idPrefix === 'en' || name.includes('english') || name.includes('ingl');
    }
    if (req === 'es') {
        return code === 'spa' || code === 'es' || idPrefix === 'es' || name.includes('spanish') || name.includes('espa');
    }

    return code === req || idPrefix === req;
};
const orderedVersions = computed(() =>
    [...props.versions].sort((a, b) => {
        const aMatch = matchesUserLanguage(a, locale.value) ? 0 : 1;
        const bMatch = matchesUserLanguage(b, locale.value) ? 0 : 1;
        if (aMatch !== bMatch) {
            return aMatch - bMatch;
        }
        return 0;
    }),
);
const version = ref(
    orderedVersions.value.some((item) => item.id === props.defaultVersion)
        ? (props.defaultVersion ?? '')
        : (orderedVersions.value[0]?.id ?? ''),
);
const book = ref('');
const chapter = ref<number | null>(null);
const lastKnownBookIndex = ref<number>(-1);
let remoteSyncTimer: number | null = null;
const books = ref<BibleBook[]>([]);
const chapters = ref<number[]>([]);
const verses = ref<BibleVerse[]>([]);
const loading = ref(false);
const error = ref('');
const offlineState = ref<
    'checking' | 'idle' | 'downloading' | 'ready' | 'error'
>('checking');
const offlineProgress = ref({ completed: 0, total: 0 });
const readyOfflineVersions = ref<string[]>([]);
const isOnline = ref(true);
const selectorsExpanded = ref(false);
const automaticDownloadStarted = ref(false);
const textHighlights = ref<Record<string, BibleTextHighlight[]>>({});
const pendingHighlight = ref<PendingBibleHighlight | null>(null);
const readerTextRef = ref<HTMLElement | null>(null);
let selectionCaptureTimer: number | null = null;
let lastScrollPosition = 0;
const currentBookIndex = computed(() =>
    books.value.findIndex((item) => item.slug === book.value),
);
const currentChapterIndex = computed(() =>
    chapters.value.findIndex((item) => item === chapter.value),
);
const selectedVersion = computed(() =>
    props.versions.find((item) => item.id === version.value),
);
const selectedLanguageFilter = ref('all');
const baseSelectableVersions = computed(() =>
    isOnline.value
        ? orderedVersions.value
        : orderedVersions.value.filter((item) =>
              readyOfflineVersions.value.includes(item.id),
          ),
);
const availableVersionLanguages = computed(() =>
    groupBibleVersionsByLanguage(baseSelectableVersions.value, locale.value).map(
        (group) => group.language,
    ),
);
const selectableVersions = computed(() => {
    const base = isOnline.value
        ? orderedVersions.value
        : orderedVersions.value.filter((item) =>
              readyOfflineVersions.value.includes(item.id),
          );

    if (selectedLanguageFilter.value === 'all') {
        return base;
    }

    return base.filter((item) => item.language === selectedLanguageFilter.value);
});
const groupedSelectableVersions = computed(() =>
    groupBibleVersionsByLanguage(selectableVersions.value, locale.value),
);
const onChangeLanguageFilter = (): void => {
    if (
        selectableVersions.value.length > 0 &&
        !selectableVersions.value.some((item) => item.id === version.value)
    ) {
        version.value = selectableVersions.value[0].id;
        void changeVersion();
    }
};
const selectedVersionCanBeDownloaded = computed(() =>
    Boolean(
        selectedVersion.value?.offline_available &&
            selectedVersion.value.offline_url,
    ),
);
const selectedVersionOfflineReady = computed(() =>
    readyOfflineVersions.value.includes(version.value),
);
const downloadableVersions = computed(() =>
    props.versions.filter((item) => item.offline_available && item.offline_url),
);
const offlineReadyCount = computed(
    () =>
        downloadableVersions.value.filter((item) =>
            readyOfflineVersions.value.includes(item.id),
        ).length,
);
const offlineProgressPercentage = computed(() =>
    offlineProgress.value.total > 0
        ? Math.round(
              (offlineProgress.value.completed / offlineProgress.value.total) *
                  100,
          )
        : 0,
);
const isHighlightColor = (value: unknown): value is BibleHighlightColor =>
    highlightPalette.some((item) => item.color === value);
const verseHighlightKey = (verseNumber: number): string =>
    [version.value, book.value, chapter.value, verseNumber]
        .map((part) => encodeURIComponent(String(part)))
        .join(':');
const selectionHasHighlight = computed(() =>
    Boolean(
        pendingHighlight.value?.fragments.some((fragment) =>
            (textHighlights.value[verseHighlightKey(fragment.verse)] ?? []).some(
                (highlight) =>
                    highlight.start < fragment.end &&
                    highlight.end > fragment.start,
            ),
        ),
    ),
);

const readStoredPosition = (): BibleReadingPosition | null => {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        const stored = window.localStorage.getItem(bibleReadingPositionKey);

        if (!stored) {
            return null;
        }

        const position = JSON.parse(stored) as Partial<BibleReadingPosition>;

        if (
            typeof position.version !== 'string' ||
            typeof position.book !== 'string' ||
            typeof position.chapter !== 'number' ||
            !Number.isInteger(position.chapter) ||
            position.chapter < 1
        ) {
            return null;
        }

        return position as BibleReadingPosition;
    } catch {
        return null;
    }
};

const isValidPosition = (
    position: Partial<BibleReadingPosition> | null | undefined,
): position is BibleReadingPosition =>
    Boolean(
        position &&
            typeof position.version === 'string' &&
            typeof position.book === 'string' &&
            typeof position.chapter === 'number' &&
            Number.isInteger(position.chapter) &&
            position.chapter >= 1,
    );

const restoreReadingPosition = (): void => {
    const localPosition = readStoredPosition();
    const serverPosition = isValidPosition(props.savedPosition)
        ? props.savedPosition
        : null;

    let position = localPosition;
    if (serverPosition && !localPosition) {
        position = serverPosition;
    } else if (serverPosition && localPosition) {
        const serverTime = serverPosition.updated_at
            ? Date.parse(serverPosition.updated_at)
            : 0;
        const localTime = localPosition.updated_at
            ? Date.parse(localPosition.updated_at)
            : 0;
        if (serverTime >= localTime) {
            position = serverPosition;
        }
    }

    if (!position) {
        return;
    }

    book.value = position.book;
    chapter.value = position.chapter;
    if (
        typeof position.book_index === 'number' &&
        Number.isInteger(position.book_index) &&
        position.book_index >= 0
    ) {
        lastKnownBookIndex.value = position.book_index;
    }

    if (props.versions.some((item) => item.id === position.version)) {
        version.value = position.version;
    }
};

const syncReadingPositionToServer = (payload: BibleReadingPosition): void => {
    if (!isAuthenticated.value || !isOnline.value) {
        return;
    }

    if (remoteSyncTimer !== null) {
        window.clearTimeout(remoteSyncTimer);
    }

    remoteSyncTimer = window.setTimeout(() => {
        void axios.put('/api/bible/reading-position', payload).catch(() => {
            // Silently ignore network errors; localStorage remains authoritative offline.
        });
    }, 500);
};

const persistReadingPosition = (): void => {
    if (
        typeof window === 'undefined' ||
        !version.value ||
        !book.value ||
        chapter.value === null
    ) {
        return;
    }

    const resolvedIndex =
        currentBookIndex.value >= 0
            ? currentBookIndex.value
            : lastKnownBookIndex.value >= 0
              ? lastKnownBookIndex.value
              : null;

    if (resolvedIndex !== null) {
        lastKnownBookIndex.value = resolvedIndex;
    }

    const payload: BibleReadingPosition = {
        version: version.value,
        book: book.value,
        chapter: chapter.value,
        book_index: resolvedIndex,
        updated_at: new Date().toISOString(),
    };

    try {
        window.localStorage.setItem(
            bibleReadingPositionKey,
            JSON.stringify(payload),
        );
    } catch {
        // Reading still works when storage is disabled or unavailable.
    }

    syncReadingPositionToServer(payload);
};

const loadTextHighlights = (): void => {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        const stored = window.localStorage.getItem(bibleHighlightsKey);
        const parsed = stored
            ? (JSON.parse(stored) as Record<string, unknown>)
            : {};
        const validHighlights: Record<string, BibleTextHighlight[]> = {};

        Object.entries(parsed).forEach(([key, value]) => {
            if (!Array.isArray(value)) {
                return;
            }

            const highlights = value.filter(
                (item): item is BibleTextHighlight =>
                    typeof item === 'object' &&
                    item !== null &&
                    typeof item.id === 'string' &&
                    typeof item.start === 'number' &&
                    typeof item.end === 'number' &&
                    item.start >= 0 &&
                    item.end > item.start &&
                    isHighlightColor(item.color),
            );

            if (highlights.length) {
                validHighlights[key] = highlights;
            }
        });

        textHighlights.value = validHighlights;
    } catch {
        textHighlights.value = {};
    }
};

const persistTextHighlights = (): void => {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.localStorage.setItem(
            bibleHighlightsKey,
            JSON.stringify(textHighlights.value),
        );
    } catch {
        // Highlighting remains available for the current session.
    }
};

const highlightColorLabel = (color: BibleHighlightColor): string =>
    t(`library.bible.highlight_colors.${color}`);

const highlightBackground = (color: BibleHighlightColor): string =>
    highlightPalette.find((item) => item.color === color)?.backgroundColor ??
    'transparent';

const textOffsetWithin = (
    element: HTMLElement,
    node: Node,
    offset: number,
): number => {
    const offsetRange = document.createRange();

    offsetRange.selectNodeContents(element);
    offsetRange.setEnd(node, offset);

    return offsetRange.toString().length;
};

const captureTextSelection = (): void => {
    const selection = window.getSelection();
    const reader = readerTextRef.value;

    if (
        !selection ||
        selection.rangeCount === 0 ||
        selection.isCollapsed ||
        !reader
    ) {
        pendingHighlight.value = null;

        return;
    }

    const range = selection.getRangeAt(0);

    if (!reader.contains(range.commonAncestorContainer)) {
        pendingHighlight.value = null;

        return;
    }

    const fragments: BibleHighlightFragment[] = [];

    reader
        .querySelectorAll<HTMLElement>('[data-bible-verse-text]')
        .forEach((element) => {
            if (!range.intersectsNode(element)) {
                return;
            }

            const verseNumber = Number(element.dataset.verseNumber);
            const textLength = element.textContent?.length ?? 0;
            const start = element.contains(range.startContainer)
                ? textOffsetWithin(
                      element,
                      range.startContainer,
                      range.startOffset,
                  )
                : 0;
            const end = element.contains(range.endContainer)
                ? textOffsetWithin(element, range.endContainer, range.endOffset)
                : textLength;
            const safeStart = Math.max(0, Math.min(start, textLength));
            const safeEnd = Math.max(safeStart, Math.min(end, textLength));

            if (Number.isInteger(verseNumber) && safeEnd > safeStart) {
                fragments.push({
                    verse: verseNumber,
                    start: safeStart,
                    end: safeEnd,
                });
            }
        });

    const selectedText = selection.toString().trim();

    pendingHighlight.value =
        fragments.length && selectedText
            ? { text: selectedText, fragments }
            : null;
};

const queueTextSelectionCapture = (): void => {
    if (selectionCaptureTimer !== null) {
        window.clearTimeout(selectionCaptureTimer);
    }

    selectionCaptureTimer = window.setTimeout(() => {
        selectionCaptureTimer = null;
        captureTextSelection();
    }, 120);
};

const clearNativeSelection = (): void => {
    window.getSelection()?.removeAllRanges();
    pendingHighlight.value = null;
};

const splitHighlightsAroundRange = (
    highlights: BibleTextHighlight[],
    start: number,
    end: number,
): BibleTextHighlight[] =>
    highlights.flatMap((highlight) => {
        if (highlight.end <= start || highlight.start >= end) {
            return [highlight];
        }

        const remaining: BibleTextHighlight[] = [];

        if (highlight.start < start) {
            remaining.push({
                ...highlight,
                id: `${highlight.id}-left-${start}`,
                end: start,
            });
        }

        if (highlight.end > end) {
            remaining.push({
                ...highlight,
                id: `${highlight.id}-right-${end}`,
                start: end,
            });
        }

        return remaining;
    });

const createHighlightId = (): string =>
    `${Date.now()}-${Math.random().toString(36).slice(2)}`;

const setTextHighlight = (color: BibleHighlightColor): void => {
    const selection = pendingHighlight.value;

    if (!selection) {
        return;
    }

    const nextHighlights = { ...textHighlights.value };

    selection.fragments.forEach((fragment) => {
        const key = verseHighlightKey(fragment.verse);
        const retained = splitHighlightsAroundRange(
            nextHighlights[key] ?? [],
            fragment.start,
            fragment.end,
        );

        nextHighlights[key] = [
            ...retained,
            {
                id: createHighlightId(),
                start: fragment.start,
                end: fragment.end,
                color,
            },
        ].sort((left, right) => left.start - right.start);
    });

    textHighlights.value = nextHighlights;
    persistTextHighlights();
    clearNativeSelection();
};

const removeTextHighlight = (): void => {
    const selection = pendingHighlight.value;

    if (!selection) {
        return;
    }

    const nextHighlights = { ...textHighlights.value };

    selection.fragments.forEach((fragment) => {
        const key = verseHighlightKey(fragment.verse);
        const retained = splitHighlightsAroundRange(
            nextHighlights[key] ?? [],
            fragment.start,
            fragment.end,
        );

        if (retained.length) {
            nextHighlights[key] = retained;
        } else {
            delete nextHighlights[key];
        }
    });

    textHighlights.value = nextHighlights;
    persistTextHighlights();
    clearNativeSelection();
};

const verseTextSegments = (verse: BibleVerse): BibleTextSegment[] => {
    const highlights = [
        ...(textHighlights.value[verseHighlightKey(verse.verse)] ?? []),
    ].sort((left, right) => left.start - right.start);
    const segments: BibleTextSegment[] = [];
    let cursor = 0;

    highlights.forEach((highlight) => {
        const start = Math.max(
            cursor,
            Math.min(highlight.start, verse.text.length),
        );
        const end = Math.max(
            start,
            Math.min(highlight.end, verse.text.length),
        );

        if (start > cursor) {
            segments.push({
                key: `plain-${cursor}-${start}`,
                text: verse.text.slice(cursor, start),
                color: null,
            });
        }

        if (end > start) {
            segments.push({
                key: highlight.id,
                text: verse.text.slice(start, end),
                color: highlight.color,
            });
        }

        cursor = Math.max(cursor, end);
    });

    if (cursor < verse.text.length) {
        segments.push({
            key: `plain-${cursor}-${verse.text.length}`,
            text: verse.text.slice(cursor),
            color: null,
        });
    }

    return segments.length
        ? segments
        : [{ key: 'plain-full', text: verse.text, color: null }];
};

const getJson = async <T,>(url: string): Promise<T> => {
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    });

    if (!response.ok) {
        throw new Error(t('library.bible.load_error'));
    }

    return response.json() as Promise<T>;
};

const loadChapter = async (): Promise<void> => {
    pendingHighlight.value = null;

    if (!version.value || !book.value || chapter.value === null) {
        verses.value = [];

        return;
    }

    const payload = await getJson<{ verses: BibleVerse[] }>(
        bibleChapter.url({
            version: version.value,
            book: book.value,
            chapter: chapter.value,
        }),
    );
    verses.value = payload.verses;
    persistReadingPosition();
};

const loadChapters = async (
    preferredChapter: number | null = null,
): Promise<void> => {
    if (!version.value || !book.value) {
        chapters.value = [];
        verses.value = [];

        return;
    }

    const payload = await getJson<{ chapters: number[] }>(
        bibleChapters.url({ version: version.value, book: book.value }),
    );
    chapters.value = payload.chapters;
    chapter.value =
        preferredChapter !== null &&
        payload.chapters.includes(preferredChapter)
            ? preferredChapter
            : (payload.chapters[0] ?? null);
    await loadChapter();
};

const runLoad = async (callback: () => Promise<void>): Promise<void> => {
    loading.value = true;
    error.value = '';

    try {
        await callback();
    } catch {
        error.value = isOnline.value
            ? t('library.bible.load_error')
            : t('library.bible.offline_missing');
    } finally {
        loading.value = false;
    }
};

const loadBooks = (
    preferredBook: string = book.value,
    preferredChapter: number | null = chapter.value,
    preferredBookIndex: number = currentBookIndex.value,
): Promise<void> =>
    runLoad(async () => {
        const fallbackIndex =
            preferredBookIndex >= 0
                ? preferredBookIndex
                : lastKnownBookIndex.value;
        books.value = [];
        chapters.value = [];
        verses.value = [];
        const payload = await getJson<{ books: BibleBook[] }>(
            bibleBooks.url(version.value),
        );
        books.value = payload.books;

        const matchingBook =
            payload.books.find((item) => item.slug === preferredBook) ??
            (preferredBookIndex >= 0
                ? payload.books[preferredBookIndex]
                : fallbackIndex >= 0
                  ? payload.books[fallbackIndex]
                  : undefined);

        book.value = matchingBook?.slug ?? payload.books[0]?.slug ?? '';
        const resolvedIdx = payload.books.findIndex(
            (item) => item.slug === book.value,
        );
        if (resolvedIdx >= 0) {
            lastKnownBookIndex.value = resolvedIdx;
        }
        await loadChapters(preferredChapter);
    });

const changeVersion = (): Promise<void> => loadBooks(book.value, chapter.value);
const changeBook = (): Promise<void> =>
    runLoad(() => loadChapters(null));
const changeChapter = (): Promise<void> => runLoad(loadChapter);

const moveChapter = (direction: -1 | 1): void => {
    const target = chapters.value[currentChapterIndex.value + direction];

    if (target !== undefined) {
        chapter.value = target;
        void changeChapter();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
};

const serviceWorker = async (): Promise<ServiceWorker | null> => {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) {
        return null;
    }

    const registration = await navigator.serviceWorker.ready;

    return navigator.serviceWorker.controller ?? registration.active;
};

const bibleMarkerUrl = (id: string): string =>
    `/api/bible/${encodeURIComponent(id)}/offline-ready`;

const checkOfflineStatus = async (): Promise<void> => {
    if (
        typeof window !== 'undefined' &&
        typeof caches !== 'undefined' &&
        downloadableVersions.value.length
    ) {
        try {
            const cacheKeys = await caches.keys();
            const bibleCacheKeys = cacheKeys.filter((k) =>
                k.includes('-bible-'),
            );
            const found: string[] = [];

            for (const cacheKey of bibleCacheKeys) {
                const cache = await caches.open(cacheKey);
                for (const item of downloadableVersions.value) {
                    if (found.includes(item.id)) {
                        continue;
                    }
                    const marker = await cache.match(bibleMarkerUrl(item.id));
                    const books = await cache.match(
                        `/api/bible/${encodeURIComponent(item.id)}/books`,
                    );
                    if (marker || books) {
                        found.push(item.id);
                    }
                }
            }

            if (found.length) {
                readyOfflineVersions.value = Array.from(
                    new Set([...readyOfflineVersions.value, ...found]),
                );
                if (
                    offlineReadyCount.value === downloadableVersions.value.length
                ) {
                    offlineState.value = 'ready';
                }
            }
        } catch {
            // Silently fall back to service worker messaging
        }
    }

    const worker = await serviceWorker();

    if (!worker || !downloadableVersions.value.length) {
        if (!readyOfflineVersions.value.length) {
            offlineState.value = 'idle';
        }

        return;
    }

    worker.postMessage({
        type: 'CHECK_BIBLE_CACHE',
        versions: downloadableVersions.value.map((item) => ({ id: item.id })),
    });
};

const downloadForOffline = async (
    targetVersions: BibleVersion[],
): Promise<void> => {
    if (!targetVersions.length) {
        return;
    }

    const worker = await serviceWorker();

    if (!worker) {
        offlineState.value = 'error';

        return;
    }

    offlineState.value = 'downloading';
    offlineProgress.value = { completed: 0, total: 0 };
    worker.postMessage({
        type: 'CACHE_BIBLES',
        readerUrl: window.location.pathname,
        versions: targetVersions.map((item) => ({
            id: item.id,
            url: item.offline_url,
        })),
    });
};

const downloadSelectedVersionForOffline = async (): Promise<void> => {
    const selected = selectedVersion.value;

    if (
        !selected?.offline_available ||
        !selected.offline_url ||
        !isOnline.value
    ) {
        return;
    }

    await downloadForOffline([selected]);
};

const downloadMissingOpenVersions = async (): Promise<void> => {
    const missingVersions = downloadableVersions.value.filter(
        (item) => !readyOfflineVersions.value.includes(item.id),
    );

    if (
        automaticDownloadStarted.value ||
        !isOnline.value ||
        !missingVersions.length
    ) {
        return;
    }

    automaticDownloadStarted.value = true;
    await downloadForOffline(missingVersions);
};

const handleScroll = (): void => {
    const currentScrollPosition = window.scrollY;

    if (
        selectorsExpanded.value &&
        currentScrollPosition > 24 &&
        currentScrollPosition > lastScrollPosition + 4
    ) {
        selectorsExpanded.value = false;
    }

    lastScrollPosition = currentScrollPosition;
};

const ensureSelectableVersion = async (): Promise<void> => {
    if (isOnline.value) {
        if (!version.value && props.versions.length) {
            version.value =
                props.versions.find(
                    (item) => item.id === props.defaultVersion,
                )?.id ??
                props.versions[0]?.id ??
                '';
            await loadBooks();
        }

        return;
    }

    let availableVersions = selectableVersions.value;

    if (!availableVersions.length) {
        await checkOfflineStatus();
        availableVersions = selectableVersions.value;
    }

    if (version.value && books.value.length > 0) {
        error.value = '';

        return;
    }

    if (!availableVersions.length) {
        if (selectedVersion.value?.offline_available) {
            error.value = '';
            try {
                await loadBooks();

                return;
            } catch {
                // Fall through to offline error
            }
        }

        version.value = '';
        books.value = [];
        chapters.value = [];
        verses.value = [];
        error.value = t('library.bible.offline_no_versions');

        return;
    }

    const nextVersion = availableVersions.some(
        (item) => item.id === version.value,
    )
        ? version.value
        : availableVersions[0].id;
    const shouldLoad = nextVersion !== version.value || !books.value.length;
    const preservedBook = book.value;
    const preservedChapter = chapter.value;
    const preservedBookIndex =
        currentBookIndex.value >= 0
            ? currentBookIndex.value
            : lastKnownBookIndex.value;

    version.value = nextVersion;
    error.value = '';

    if (shouldLoad) {
        await loadBooks(preservedBook, preservedChapter, preservedBookIndex);
    }
};

const handleServiceWorkerMessage = (event: MessageEvent): void => {
    const message = event.data as BibleCacheMessage;

    if (!message || typeof message.type !== 'string') {
        return;
    }

    if (message.type === 'BIBLE_CACHE_STATUS') {
        readyOfflineVersions.value = message.readyVersions ?? [];
        offlineState.value =
            offlineReadyCount.value === downloadableVersions.value.length &&
            downloadableVersions.value.length > 0
                ? 'ready'
                : 'idle';
        void downloadMissingOpenVersions();

        if (!isOnline.value) {
            void ensureSelectableVersion();
        }
    }

    if (message.type === 'BIBLE_CACHE_PROGRESS') {
        offlineState.value = 'downloading';
        offlineProgress.value = {
            completed: message.completed ?? 0,
            total: message.total ?? 0,
        };
    }

    if (message.type === 'BIBLE_CACHE_READY') {
        readyOfflineVersions.value = message.readyVersions ?? [];
        offlineState.value =
            offlineReadyCount.value === downloadableVersions.value.length
                ? 'ready'
                : 'idle';

        if (!isOnline.value) {
            void ensureSelectableVersion();
        }
    }

    if (message.type === 'BIBLE_CACHE_ERROR') {
        offlineState.value = 'error';
    }
};

const handleOnline = (): void => {
    isOnline.value = true;
    automaticDownloadStarted.value = false;
    error.value = '';
    void ensureSelectableVersion();
    void checkOfflineStatus();
};

const handleOffline = (): void => {
    isOnline.value = false;
    void (async () => {
        await checkOfflineStatus();
        await ensureSelectableVersion();
    })();
};

const searchOpen = ref(false);
const searchQuery = ref('');
const searchLoading = ref(false);
const searchPerformed = ref(false);
const searchResults = ref<BibleSearchResult[]>([]);

const normalizeSearchText = (value: string): string =>
    value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();

const searchOfflineCache = async (
    targetVersion: string,
    query: string,
    limit = 40,
): Promise<BibleSearchResult[]> => {
    if (typeof window === 'undefined' || typeof caches === 'undefined') {
        return [];
    }

    const needle = normalizeSearchText(query);
    if (!needle) {
        return [];
    }

    const results: BibleSearchResult[] = [];
    const encodedVersion = encodeURIComponent(targetVersion);
    const chapterUrlPrefix = `/api/bible/${encodedVersion}/books/`;
    const bookIndexMap = new Map<string, number>();
    books.value.forEach((b, idx) => bookIndexMap.set(b.slug, idx));

    try {
        const cacheKeys = await caches.keys();
        const bibleCacheKeys = cacheKeys.filter((k) => k.includes('-bible-'));

        for (const cacheKey of bibleCacheKeys) {
            const cache = await caches.open(cacheKey);
            const requests = await cache.keys();

            for (const req of requests) {
                const url = new URL(req.url);
                if (
                    !url.pathname.startsWith(chapterUrlPrefix) ||
                    !url.pathname.includes('/chapters/')
                ) {
                    continue;
                }

                const response = await cache.match(req);
                if (!response) {
                    continue;
                }

                const payload = (await response.json()) as {
                    verses?: BibleVerse[];
                };
                const matchParts = url.pathname.match(
                    /\/books\/([^/]+)\/chapters\/(\d+)/,
                );
                const bookSlug = matchParts ? decodeURIComponent(matchParts[1]) : '';
                const chapterNum = matchParts ? Number(matchParts[2]) : 1;

                for (const v of payload.verses ?? []) {
                    if (normalizeSearchText(v.text).includes(needle)) {
                        results.push({
                            book_slug: bookSlug,
                            book: v.book || bookSlug,
                            book_index: bookIndexMap.get(bookSlug) ?? 0,
                            chapter: v.chapter || chapterNum,
                            verse: v.verse,
                            text: v.text,
                        });

                        if (results.length >= limit) {
                            return results;
                        }
                    }
                }
            }
        }
    } catch {
        return results;
    }

    return results;
};

const runBibleSearch = async (): Promise<void> => {
    const trimmed = searchQuery.value.trim();
    if (trimmed.length < 2 || !version.value) {
        searchResults.value = [];
        searchPerformed.value = false;

        return;
    }

    searchLoading.value = true;
    searchPerformed.value = true;

    try {
        if (isOnline.value) {
            const { data } = await axios.get<{ results?: BibleSearchResult[] }>(
                `/api/bible/${encodeURIComponent(version.value)}/search`,
                {
                    params: { q: trimmed },
                },
            );
            searchResults.value = data.results ?? [];
        } else {
            searchResults.value = await searchOfflineCache(
                version.value,
                trimmed,
            );
        }
    } catch {
        searchResults.value = await searchOfflineCache(version.value, trimmed);
    } finally {
        searchLoading.value = false;
    }
};

const jumpToSearchResult = async (result: BibleSearchResult): Promise<void> => {
    searchOpen.value = false;
    await loadBooks(result.book_slug, result.chapter, result.book_index);
};

onMounted(async () => {
    restoreReadingPosition();
    loadTextHighlights();
    document.addEventListener('selectionchange', queueTextSelectionCapture);
    isOnline.value = navigator.onLine;
    selectorsExpanded.value = window.matchMedia('(min-width: 640px)').matches;
    lastScrollPosition = window.scrollY;
    navigator.serviceWorker?.addEventListener(
        'message',
        handleServiceWorkerMessage,
    );
    window.addEventListener('scroll', handleScroll, { passive: true });
    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);

    await checkOfflineStatus();

    if (version.value && isOnline.value) {
        void loadBooks();
    } else {
        await ensureSelectableVersion();
    }

    if (isOnline.value) {
        void downloadMissingOpenVersions();
    }
});

onBeforeUnmount(() => {
    navigator.serviceWorker?.removeEventListener(
        'message',
        handleServiceWorkerMessage,
    );
    window.removeEventListener('scroll', handleScroll);
    window.removeEventListener('online', handleOnline);
    window.removeEventListener('offline', handleOffline);
    document.removeEventListener('selectionchange', queueTextSelectionCapture);

    if (selectionCaptureTimer !== null) {
        window.clearTimeout(selectionCaptureTimer);
    }
});
</script>

<template>
    <div class="mx-auto w-full max-w-5xl px-4 py-6 sm:px-6 sm:py-10">
        <Head :title="t('library.bible.title')" />

        <header class="mx-auto max-w-3xl text-center">
            <BookOpen
                class="mx-auto size-9 text-[var(--church-primary,#6750a4)]"
            />
            <p
                class="mt-3 text-xs font-bold uppercase tracking-[0.22em] text-[var(--reader-muted)]"
            >
                {{ t('library.bible.type') }}
            </p>
            <h1 class="mt-2 font-serif text-3xl font-bold sm:text-4xl">
                {{ t('library.bible.title') }}
            </h1>
            <p class="mt-3 text-sm leading-6 text-[var(--reader-muted)]">
                {{ t('library.bible.description') }}
            </p>
        </header>

        <section
            v-if="versions.length"
            class="bg-[color:var(--reader-surface)]/95 sticky top-14 z-30 mt-5 overflow-hidden rounded-2xl border border-[var(--reader-border)] shadow-lg shadow-black/5 backdrop-blur sm:top-16 sm:mt-7"
        >
            <button
                type="button"
                class="flex w-full items-center justify-between gap-3 px-3 py-2.5 text-left sm:px-4"
                :aria-expanded="selectorsExpanded"
                @click="selectorsExpanded = !selectorsExpanded"
            >
                <span class="min-w-0">
                    <span
                        class="block text-xs font-bold uppercase text-[var(--reader-muted)]"
                    >
                        {{ t('library.bible.navigation') }}
                    </span>
                    <span class="block truncate text-sm font-semibold">
                        {{ selectedVersion?.abbreviation
                        }}<template v-if="verses[0]">
                            · {{ verses[0].book }} {{ chapter }}</template
                        >
                    </span>
                </span>
                <ChevronDown
                    class="size-5 shrink-0 transition-transform"
                    :class="{ 'rotate-180': selectorsExpanded }"
                />
            </button>

            <div
                v-show="selectorsExpanded"
                class="grid gap-3 border-t border-[var(--reader-border)] p-3 sm:p-4 md:grid-cols-[1.4fr_1fr_0.65fr_auto_auto]"
            >
                <label
                    v-if="availableVersionLanguages.length > 1"
                    class="grid gap-1 text-xs font-bold text-[var(--reader-muted)]"
                >
                    {{ t('library.bible.filter_language') }}
                    <select
                        v-model="selectedLanguageFilter"
                        data-test="bible-language-filter"
                        class="h-10 rounded-lg border border-[var(--reader-border)] bg-[var(--reader-bg)] px-3 text-sm text-[var(--reader-text)]"
                        @change="onChangeLanguageFilter"
                    >
                        <option value="all">
                            {{ t('library.bible.all_languages') }}
                        </option>
                        <option
                            v-for="langLabel in availableVersionLanguages"
                            :key="langLabel"
                            :value="langLabel"
                        >
                            {{ langLabel }}
                        </option>
                    </select>
                </label>
                <label
                    class="grid gap-1 text-xs font-bold text-[var(--reader-muted)]"
                >
                    {{ t('library.bible.version') }}
                    <select
                        v-model="version"
                        :disabled="!selectableVersions.length"
                        class="h-10 rounded-lg border border-[var(--reader-border)] bg-[var(--reader-bg)] px-3 text-sm text-[var(--reader-text)] disabled:opacity-50"
                        @change="changeVersion"
                    >
                        <option
                            v-if="!selectableVersions.length"
                            disabled
                            value=""
                        >
                            {{ t('library.bible.offline_no_versions') }}
                        </option>
                        <template v-else-if="groupedSelectableVersions.length <= 1">
                            <option
                                v-for="item in selectableVersions"
                                :key="item.id"
                                :value="item.id"
                            >
                                {{ item.abbreviation }} · {{ item.name }}
                            </option>
                        </template>
                        <optgroup
                            v-for="group in groupedSelectableVersions"
                            v-else
                            :key="group.language"
                            :label="group.language"
                        >
                            <option
                                v-for="item in group.versions"
                                :key="item.id"
                                :value="item.id"
                            >
                                {{ item.abbreviation }} · {{ item.name }}
                            </option>
                        </optgroup>
                    </select>
                </label>
                <label
                    class="grid gap-1 text-xs font-bold text-[var(--reader-muted)]"
                >
                    {{ t('library.bible.book') }}
                    <select
                        v-model="book"
                        :disabled="loading || !books.length"
                        class="h-10 rounded-lg border border-[var(--reader-border)] bg-[var(--reader-bg)] px-3 text-sm text-[var(--reader-text)] disabled:opacity-50"
                        @change="changeBook"
                    >
                        <option
                            v-for="item in books"
                            :key="item.slug"
                            :value="item.slug"
                        >
                            {{ item.name }}
                        </option>
                    </select>
                </label>
                <label
                    class="grid gap-1 text-xs font-bold text-[var(--reader-muted)]"
                >
                    {{ t('library.bible.chapter') }}
                    <select
                        v-model="chapter"
                        :disabled="loading || !chapters.length"
                        class="h-10 rounded-lg border border-[var(--reader-border)] bg-[var(--reader-bg)] px-3 text-sm text-[var(--reader-text)] disabled:opacity-50"
                        @change="changeChapter"
                    >
                        <option
                            v-for="item in chapters"
                            :key="item"
                            :value="item"
                        >
                            {{ item }}
                        </option>
                    </select>
                </label>

                <button
                    type="button"
                    class="mt-auto inline-flex h-10 items-center justify-center gap-2 rounded-lg border border-[var(--reader-border)] bg-[var(--reader-bg)] px-3 text-xs font-bold text-[var(--reader-text)] transition hover:border-[var(--church-primary,#6750a4)]"
                    :disabled="!version"
                    :title="t('library.bible.search_title')"
                    data-test="bible-search-open"
                    @click="searchOpen = true"
                >
                    <Search class="size-4" />
                    <span>{{ t('library.bible.search_button') }}</span>
                </button>

                <button
                    v-if="selectedVersionCanBeDownloaded"
                    type="button"
                    class="mt-auto inline-flex h-10 items-center justify-center gap-2 rounded-lg bg-[var(--church-primary,#6750a4)] px-3 text-xs font-bold text-white transition hover:brightness-110 disabled:cursor-default disabled:opacity-70"
                    :disabled="
                        offlineState === 'downloading' ||
                        !isOnline ||
                        selectedVersionOfflineReady
                    "
                    :title="t('library.bible.offline_download_description')"
                    @click="downloadSelectedVersionForOffline"
                >
                    <LoaderCircle
                        v-if="offlineState === 'downloading'"
                        class="size-4 animate-spin"
                    />
                    <CheckCircle2
                        v-else-if="selectedVersionOfflineReady"
                        class="size-4"
                    />
                    <CloudDownload v-else class="size-4" />
                    <span>
                        {{
                            selectedVersionOfflineReady
                                ? t('library.bible.offline_ready')
                                : t('library.bible.offline_download')
                        }}
                    </span>
                </button>
            </div>

            <div
                v-if="offlineState === 'downloading'"
                class="mx-3 mb-3 grid gap-1 sm:mx-4 sm:mb-4"
            >
                <div class="flex justify-between gap-3 text-xs font-semibold">
                    <span>{{ t('library.bible.offline_downloading') }}</span>
                    <span>{{ offlineProgressPercentage }}%</span>
                </div>
                <div
                    class="h-1.5 overflow-hidden rounded-full bg-[var(--reader-border)]"
                >
                    <div
                        class="h-full rounded-full bg-[var(--church-primary,#6750a4)] transition-[width]"
                        :style="{ width: `${offlineProgressPercentage}%` }"
                    />
                </div>
            </div>
            <p
                v-else-if="offlineState === 'error'"
                class="mx-3 mb-3 flex items-center gap-2 text-xs font-semibold text-rose-600 sm:mx-4 sm:mb-4"
            >
                <WifiOff class="size-4" />
                {{ t('library.bible.offline_error') }}
            </p>
            <p
                v-else-if="downloadableVersions.length < versions.length && selectorsExpanded"
                class="mx-3 mb-3 text-xs leading-5 text-[var(--reader-muted)] sm:mx-4 sm:mb-4"
            >
                {{
                    t('library.bible.offline_open_versions', {
                        count: downloadableVersions.length,
                    })
                }}
            </p>
        </section>

        <p
            v-if="selectedVersion?.copyright"
            class="mx-auto mt-3 max-w-3xl text-center text-xs leading-5 text-[var(--reader-muted)]"
        >
            {{ t('library.bible.copyright_notice') }}:
            {{ selectedVersion.copyright }}
        </p>

        <p
            v-if="!versions.length"
            class="mt-10 rounded-2xl border border-dashed border-[var(--reader-border)] p-10 text-center text-[var(--reader-muted)]"
        >
            {{ t('library.bible.no_versions') }}
        </p>
        <p
            v-else-if="error"
            class="mt-8 rounded-xl border border-rose-300/50 bg-rose-500/10 p-4 text-center text-sm font-bold text-rose-600"
        >
            {{ error }}
        </p>
        <div v-else-if="loading" class="grid min-h-80 place-items-center">
            <LoaderCircle
                class="size-8 animate-spin text-[var(--church-primary,#6750a4)]"
            />
        </div>
        <article
            v-else-if="verses.length"
            class="mx-auto mt-7 max-w-3xl sm:mt-10"
        >
            <header class="flex items-center justify-between gap-4">
                <button
                    type="button"
                    :disabled="currentChapterIndex <= 0"
                    class="rounded-full border border-[var(--reader-border)] bg-[var(--reader-surface)] p-2.5 disabled:opacity-25"
                    :title="t('library.bible.previous_chapter')"
                    @click="moveChapter(-1)"
                >
                    <ChevronLeft class="size-5" />
                </button>
                <div class="text-center">
                    <p
                        class="text-xs font-bold uppercase text-[var(--reader-muted)]"
                    >
                        {{ selectedVersion?.abbreviation }}
                    </p>
                    <h2 class="mt-1 font-serif text-2xl font-bold sm:text-3xl">
                        {{ verses[0]?.book }} {{ chapter }}
                    </h2>
                </div>
                <button
                    type="button"
                    :disabled="currentChapterIndex >= chapters.length - 1"
                    class="rounded-full border border-[var(--reader-border)] bg-[var(--reader-surface)] p-2.5 disabled:opacity-25"
                    :title="t('library.bible.next_chapter')"
                    @click="moveChapter(1)"
                >
                    <ChevronRight class="size-5" />
                </button>
            </header>

            <p
                class="mt-6 flex items-center justify-center gap-2 text-center text-xs font-semibold text-[var(--reader-muted)]"
            >
                <Highlighter class="size-4" />
                {{ t('library.bible.highlight_hint') }}
            </p>

            <div
                ref="readerTextRef"
                class="mt-3 select-text font-serif text-[1.08rem] leading-8 sm:mt-4 sm:text-xl sm:leading-10"
                data-test="bible-selectable-text"
                @mouseup="queueTextSelectionCapture"
                @touchend="queueTextSelectionCapture"
            >
                <p class="text-pretty">
                    <span
                        v-for="item in verses"
                        :key="item.verse"
                        class="mr-1.5 inline"
                    >
                        <span
                            v-if="item.heading"
                            class="mt-4 mb-1.5 block font-sans text-sm font-bold tracking-wide text-[var(--church-primary,#6750a4)]"
                            data-test="bible-verse-heading"
                        >
                            {{ item.heading }}
                        </span>
                        <sup
                            class="mr-1.5 select-none font-sans text-xs font-black text-[var(--church-primary,#6750a4)]"
                        >
                            {{ item.verse }}
                        </sup>
                        <span
                            data-bible-verse-text
                            :data-verse-number="item.verse"
                        ><template
                                v-for="segment in verseTextSegments(item)"
                                :key="segment.key"
                            ><mark
                                    v-if="segment.color"
                                    class="rounded-sm px-0.5 text-inherit"
                                    :style="{
                                        backgroundColor:
                                            highlightBackground(segment.color),
                                    }"
                                >{{ segment.text }}</mark><template v-else>{{
                                    segment.text
                                }}</template></template></span>
                        <span
                            v-if="item.note"
                            class="my-2 block rounded-lg border-l-2 border-[var(--church-primary,#6750a4)] bg-[var(--reader-surface)] px-3 py-1.5 font-sans text-xs leading-5 text-[var(--reader-muted)]"
                            data-test="bible-verse-note"
                        >
                            <strong class="mr-1 font-bold"
                                >{{ t('library.bible.study_note') }}:</strong
                            >{{ item.note }}
                        </span>
                    </span>
                </p>
            </div>

            <aside
                v-if="pendingHighlight"
                class="fixed inset-x-3 bottom-[max(0.75rem,env(safe-area-inset-bottom))] z-80 mx-auto max-w-2xl rounded-2xl border border-[var(--reader-border)] bg-[var(--reader-surface)] p-3 shadow-2xl shadow-black/20 sm:bottom-4 sm:p-4"
                data-test="bible-highlight-toolbar"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="flex items-center gap-2 text-sm font-bold">
                            <Highlighter
                                class="size-4 text-[var(--church-primary,#6750a4)]"
                            />
                            {{ t('library.bible.highlight_selection') }}
                        </p>
                        <p
                            class="mt-1 line-clamp-2 text-xs italic leading-5 text-[var(--reader-muted)]"
                        >
                            “{{ pendingHighlight.text }}”
                        </p>
                    </div>
                    <button
                        type="button"
                        class="shrink-0 rounded-full p-1.5 text-[var(--reader-muted)] transition hover:bg-[var(--reader-border)]"
                        :title="t('library.bible.highlight_close')"
                        @click="clearNativeSelection"
                    >
                        <X class="size-4" />
                    </button>
                </div>

                <p class="mt-2 text-xs leading-5 text-[var(--reader-muted)]">
                    {{ t('library.bible.highlight_saved_local') }}
                </p>

                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <button
                        v-for="paletteItem in highlightPalette"
                        :key="paletteItem.color"
                        type="button"
                        class="size-9 rounded-full border-2 border-[var(--reader-border)] transition hover:scale-105"
                        :style="{
                            backgroundColor: paletteItem.backgroundColor,
                        }"
                        :title="highlightColorLabel(paletteItem.color)"
                        :aria-label="highlightColorLabel(paletteItem.color)"
                        @click="setTextHighlight(paletteItem.color)"
                    />
                    <button
                        v-if="selectionHasHighlight"
                        type="button"
                        class="ml-auto inline-flex h-9 items-center gap-2 rounded-full border border-[var(--reader-border)] px-3 text-xs font-bold text-[var(--reader-muted)] transition hover:text-rose-600"
                        @click="removeTextHighlight"
                    >
                        <Eraser class="size-4" />
                        {{ t('library.bible.highlight_remove') }}
                    </button>
                </div>
            </aside>

            <footer
                class="mt-12 flex items-center justify-between gap-4 border-t border-[var(--reader-border)] pt-6"
            >
                <button
                    type="button"
                    :disabled="currentChapterIndex <= 0"
                    class="inline-flex items-center gap-2 rounded-full border border-[var(--reader-border)] bg-[var(--reader-surface)] px-4 py-2 text-sm font-bold disabled:opacity-25"
                    @click="moveChapter(-1)"
                >
                    <ChevronLeft class="size-4" />
                    {{ t('library.bible.previous_chapter') }}
                </button>
                <button
                    type="button"
                    :disabled="currentChapterIndex >= chapters.length - 1"
                    class="inline-flex items-center gap-2 rounded-full border border-[var(--reader-border)] bg-[var(--reader-surface)] px-4 py-2 text-sm font-bold disabled:opacity-25"
                    @click="moveChapter(1)"
                >
                    {{ t('library.bible.next_chapter') }}
                    <ChevronRight class="size-4" />
                </button>
            </footer>
        </article>

        <AppModal
            v-model:open="searchOpen"
            :title="t('library.bible.search_title')"
            size="lg"
        >
            <div class="grid gap-4">
                <form
                    class="flex flex-col gap-2 sm:flex-row"
                    @submit.prevent="runBibleSearch"
                >
                    <input
                        v-model="searchQuery"
                        type="search"
                        :placeholder="t('library.bible.search_placeholder')"
                        class="h-11 flex-1 rounded-xl border border-slate-300 bg-white px-3.5 text-sm text-slate-900 focus:border-[var(--church-primary,#6750a4)] focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                        data-test="bible-search-input"
                    />
                    <button
                        type="submit"
                        :disabled="searchLoading || searchQuery.trim().length < 2"
                        class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-[var(--church-primary,#6750a4)] px-4 text-sm font-bold text-white transition hover:brightness-110 disabled:opacity-50"
                    >
                        <LoaderCircle
                            v-if="searchLoading"
                            class="size-4 animate-spin"
                        />
                        <Search v-else class="size-4" />
                        <span>{{ t('library.bible.search_button') }}</span>
                    </button>
                </form>

                <p
                    v-if="!searchPerformed"
                    class="text-center text-xs text-slate-500 dark:text-slate-400"
                >
                    {{ t('library.bible.search_min_chars') }}
                </p>

                <div
                    v-else-if="searchLoading"
                    class="flex items-center justify-center gap-2 py-8 text-sm text-slate-500"
                >
                    <LoaderCircle class="size-5 animate-spin" />
                    <span>{{ t('library.bible.search_loading') }}</span>
                </div>

                <p
                    v-else-if="!searchResults.length"
                    class="rounded-xl border border-dashed border-slate-300 py-8 text-center text-sm text-slate-500 dark:border-slate-700 dark:text-slate-400"
                >
                    {{ t('library.bible.search_empty') }}
                </p>

                <div
                    v-else
                    class="grid max-h-[55vh] gap-2 overflow-y-auto pr-1"
                >
                    <p
                        class="text-xs font-semibold text-slate-500 dark:text-slate-400"
                    >
                        {{
                            t('library.bible.search_results_count', {
                                count: searchResults.length,
                            })
                        }}
                    </p>
                    <button
                        v-for="item in searchResults"
                        :key="`${item.book_slug}-${item.chapter}-${item.verse}`"
                        type="button"
                        class="grid gap-1 rounded-xl border border-slate-200 p-3 text-left transition hover:border-[var(--church-primary,#6750a4)] hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50"
                        @click="jumpToSearchResult(item)"
                    >
                        <span
                            class="text-xs font-bold text-[var(--church-primary,#6750a4)]"
                        >
                            {{ item.book }} {{ item.chapter }}:{{ item.verse }}
                        </span>
                        <span
                            class="line-clamp-3 text-sm leading-6 text-slate-700 dark:text-slate-200"
                        >
                            {{ item.text }}
                        </span>
                    </button>
                </div>
            </div>
        </AppModal>
    </div>
</template>
