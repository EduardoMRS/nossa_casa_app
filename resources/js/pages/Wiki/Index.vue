<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    Baby,
    BookMarked,
    BookOpen,
    CalendarCheck,
    ChevronRight,
    ClipboardList,
    FileText,
    GraduationCap,
    HardDrive,
    Lightbulb,
    Menu,
    MessageCircle,
    MessageSquareWarning,
    MessagesSquare,
    Network,
    Palette,
    Radio,
    Search,
    Share2,
    ShieldCheck,
    ShoppingBag,
    TicketPercent,
    Wallet,
    X,
} from '@lucide/vue';
import { computed, ref, watch, type Component } from 'vue';
import { useI18n, type SupportedLocale } from '@/lib/i18n';

type WikiCategoryId =
    | 'getting_started'
    | 'content_community'
    | 'communication_social'
    | 'lives_storage';

type WikiLevel = 'basic' | 'intermediate' | 'advanced';

type WikiArticleConfig = {
    id: string;
    category: WikiCategoryId;
    level: WikiLevel;
    icon: Component;
    stepsCount: number;
};

const props = defineProps<{
    activeSlug?: string | null;
}>();

const page = usePage<{
    locale?: string;
    branding?: {
        logo_url?: string;
        brand_name?: string;
    };
}>();

const { locale, setLocale, t } = useI18n();

watch(
    () => page.props.locale,
    (incomingLocale) => {
        if (
            incomingLocale === 'pt' ||
            incomingLocale === 'en' ||
            incomingLocale === 'es'
        ) {
            setLocale(incomingLocale);
        }
    },
    { immediate: true },
);

const branding = computed(
    () =>
        (page.props.branding as
            | { logo_url?: string; brand_name?: string }
            | undefined) ?? {},
);

const searchQuery = ref('');
const mobileMenuOpen = ref(false);

const categories: WikiCategoryId[] = [
    'getting_started',
    'content_community',
    'communication_social',
    'lives_storage',
];

const articleConfigs: WikiArticleConfig[] = [
    {
        id: 'identity',
        category: 'getting_started',
        level: 'basic',
        icon: Palette,
        stepsCount: 4,
    },
    {
        id: 'roles',
        category: 'getting_started',
        level: 'basic',
        icon: ShieldCheck,
        stepsCount: 4,
    },
    {
        id: 'network',
        category: 'getting_started',
        level: 'intermediate',
        icon: Network,
        stepsCount: 3,
    },
    {
        id: 'posts',
        category: 'content_community',
        level: 'basic',
        icon: FileText,
        stepsCount: 4,
    },
    {
        id: 'moderation',
        category: 'content_community',
        level: 'basic',
        icon: MessageSquareWarning,
        stepsCount: 3,
    },
    {
        id: 'events',
        category: 'content_community',
        level: 'basic',
        icon: CalendarCheck,
        stepsCount: 3,
    },
    {
        id: 'kids_checkin',
        category: 'content_community',
        level: 'intermediate',
        icon: Baby,
        stepsCount: 3,
    },
    {
        id: 'forms',
        category: 'content_community',
        level: 'intermediate',
        icon: ClipboardList,
        stepsCount: 3,
    },
    {
        id: 'classrooms',
        category: 'content_community',
        level: 'intermediate',
        icon: GraduationCap,
        stepsCount: 3,
    },
    {
        id: 'groups_chat',
        category: 'content_community',
        level: 'intermediate',
        icon: MessagesSquare,
        stepsCount: 3,
    },
    {
        id: 'library',
        category: 'content_community',
        level: 'basic',
        icon: BookOpen,
        stepsCount: 3,
    },
    {
        id: 'whatsapp',
        category: 'communication_social',
        level: 'advanced',
        icon: MessageCircle,
        stepsCount: 4,
    },
    {
        id: 'social',
        category: 'communication_social',
        level: 'advanced',
        icon: Share2,
        stepsCount: 3,
    },
    {
        id: 'treasury',
        category: 'lives_storage',
        level: 'intermediate',
        icon: Wallet,
        stepsCount: 3,
    },
    {
        id: 'store',
        category: 'lives_storage',
        level: 'intermediate',
        icon: ShoppingBag,
        stepsCount: 3,
    },
    {
        id: 'coupons',
        category: 'lives_storage',
        level: 'intermediate',
        icon: TicketPercent,
        stepsCount: 3,
    },
    {
        id: 'lives',
        category: 'lives_storage',
        level: 'advanced',
        icon: Radio,
        stepsCount: 4,
    },
    {
        id: 'storage',
        category: 'lives_storage',
        level: 'advanced',
        icon: HardDrive,
        stepsCount: 3,
    },
];

const normalize = (value: string): string =>
    value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();

const resolvedArticles = computed(() =>
    articleConfigs.map((item) => {
        const steps = Array.from({ length: item.stepsCount }, (_, idx) =>
            t(`wiki.articles.${item.id}.step_${idx + 1}`),
        );

        return {
            ...item,
            href: `/${locale.value}/wiki/${item.id}`,
            title: t(`wiki.articles.${item.id}.title`),
            summary: t(`wiki.articles.${item.id}.summary`),
            tip: t(`wiki.articles.${item.id}.tip`),
            steps,
            categoryLabel: t(`wiki.categories.${item.category}`),
            levelLabel: t(`wiki.level_${item.level}`),
        };
    }),
);

const activeArticle = computed(() => {
    if (!props.activeSlug) {
        return null;
    }

    return (
        resolvedArticles.value.find((item) => item.id === props.activeSlug) ??
        null
    );
});

const activeIndex = computed(() =>
    activeArticle.value
        ? resolvedArticles.value.findIndex(
              (item) => item.id === activeArticle.value?.id,
          )
        : -1,
);

const previousArticle = computed(() =>
    activeIndex.value > 0
        ? resolvedArticles.value[activeIndex.value - 1]
        : null,
);

const nextArticle = computed(() =>
    activeIndex.value >= 0 &&
    activeIndex.value < resolvedArticles.value.length - 1
        ? resolvedArticles.value[activeIndex.value + 1]
        : null,
);

const searchResults = computed(() => {
    const q = normalize(searchQuery.value.trim());
    if (!q) {
        return [];
    }

    return resolvedArticles.value.filter((article) => {
        const haystack = normalize(
            [
                article.title,
                article.summary,
                article.categoryLabel,
                article.tip,
                ...article.steps,
            ].join(' '),
        );

        return haystack.includes(q);
    });
});

const groupedCategories = computed(() =>
    categories.map((catId) => ({
        id: catId,
        label: t(`wiki.categories.${catId}`),
        articles: resolvedArticles.value.filter((a) => a.category === catId),
    })),
);

const levelBadgeClass = (level: WikiLevel): string => {
    if (level === 'basic') {
        return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800';
    }
    if (level === 'intermediate') {
        return 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-800';
    }

    return 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800';
};

const switchLocale = (targetLocale: SupportedLocale): void => {
    setLocale(targetLocale);
    const suffix = props.activeSlug ? `/wiki/${props.activeSlug}` : '/wiki';
    router.visit(`/${targetLocale}${suffix}`);
};
</script>

<template>
    <div
        class="flex min-h-screen flex-col bg-white text-slate-900 dark:bg-slate-950 dark:text-slate-100"
    >
        <Head
            :title="
                activeArticle
                    ? `${activeArticle.title} · ${t('wiki.kicker')}`
                    : t('wiki.kicker')
            "
        />

        <header
            data-test="wiki-docs-header"
            class="sticky top-0 z-30 border-b border-slate-200/90 bg-white/90 backdrop-blur dark:border-slate-800 dark:bg-slate-950/90"
        >
            <div
                class="mx-auto flex h-16 max-w-[90rem] items-center justify-between gap-3 px-4 sm:px-6 lg:px-8"
            >
                <div class="flex min-w-0 items-center gap-2.5">
                    <button
                        type="button"
                        class="inline-flex size-9 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100 lg:hidden dark:border-slate-800 dark:text-slate-300 dark:hover:bg-slate-900"
                        :aria-label="t('wiki.menu_topics')"
                        @click="mobileMenuOpen = !mobileMenuOpen"
                    >
                        <X v-if="mobileMenuOpen" class="size-4" />
                        <Menu v-else class="size-4" />
                    </button>

                    <Link
                        :href="`/${locale}/wiki`"
                        class="flex min-w-0 items-center gap-2.5"
                    >
                        <span
                            class="grid size-9 shrink-0 place-items-center overflow-hidden rounded-xl bg-[#312e81] p-1.5 shadow-xs"
                        >
                            <img
                                :src="branding.logo_url || '/branding/logo'"
                                :alt="
                                    branding.brand_name ||
                                    t('portal.brand_name')
                                "
                                class="size-full object-contain"
                            />
                        </span>
                        <span class="min-w-0">
                            <span
                                class="flex items-center gap-2 truncate text-sm font-black tracking-tight text-slate-950 dark:text-white"
                            >
                                <span>{{
                                    branding.brand_name ||
                                    t('portal.brand_name')
                                }}</span>
                                <span
                                    class="rounded-md bg-indigo-50 px-2 py-0.5 text-[10px] font-extrabold tracking-wider text-indigo-700 uppercase dark:bg-indigo-950 dark:text-indigo-300"
                                >
                                    {{ t('wiki.nav_label') }}
                                </span>
                            </span>
                        </span>
                    </Link>
                </div>

                <div class="hidden max-w-md flex-1 md:block">
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400"
                        />
                        <input
                            v-model="searchQuery"
                            type="search"
                            data-test="wiki-search-input"
                            :placeholder="t('wiki.search_placeholder')"
                            class="h-9 w-full rounded-xl border border-slate-200 bg-slate-50 pr-3 pl-9 text-xs text-slate-900 placeholder:text-slate-400 transition focus:border-indigo-500 focus:bg-white focus:outline-none dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100"
                        />
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <div
                        class="inline-flex items-center rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-[11px] font-bold dark:border-slate-800 dark:bg-slate-900"
                    >
                        <button
                            v-for="lang in ['pt', 'en', 'es'] as const"
                            :key="lang"
                            type="button"
                            class="rounded-md px-2 py-1 uppercase transition"
                            :class="
                                locale === lang
                                    ? 'bg-white text-indigo-700 shadow-xs dark:bg-slate-800 dark:text-indigo-300'
                                    : 'text-slate-500 hover:text-slate-800 dark:text-slate-400'
                            "
                            @click="switchLocale(lang)"
                        >
                            {{ lang }}
                        </button>
                    </div>

                    <Link
                        :href="`/${locale}`"
                        class="hidden items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-bold text-slate-700 transition hover:border-indigo-300 hover:text-indigo-700 sm:inline-flex dark:border-slate-800 dark:text-slate-200 dark:hover:text-indigo-300"
                    >
                        <ArrowLeft class="size-3.5" />
                        {{ t('wiki.back_to_portal') }}
                    </Link>
                </div>
            </div>

            <div
                v-if="mobileMenuOpen"
                class="max-h-[70vh] overflow-y-auto border-t border-slate-200 bg-white px-4 py-4 lg:hidden dark:border-slate-800 dark:bg-slate-950"
            >
                <div class="relative mb-4 md:hidden">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400"
                    />
                    <input
                        v-model="searchQuery"
                        type="search"
                        :placeholder="t('wiki.search_placeholder')"
                        class="h-10 w-full rounded-xl border border-slate-200 bg-slate-50 pr-3 pl-9 text-sm text-slate-900 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100"
                    />
                </div>
                <nav class="space-y-4">
                    <div
                        v-for="group in groupedCategories"
                        :key="group.id"
                        class="space-y-1"
                    >
                        <p
                            class="px-2 text-[11px] font-bold tracking-wider text-slate-400 uppercase"
                        >
                            {{ group.label }}
                        </p>
                        <Link
                            v-for="item in group.articles"
                            :key="item.id"
                            :href="item.href"
                            class="flex items-center gap-2 rounded-lg px-2.5 py-2 text-sm font-medium transition"
                            :class="
                                item.id === activeArticle?.id
                                    ? 'bg-indigo-50 font-bold text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300'
                                    : 'text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-900'
                            "
                            @click="mobileMenuOpen = false"
                        >
                            <component :is="item.icon" class="size-4 shrink-0" />
                            <span class="truncate">{{ item.title }}</span>
                        </Link>
                    </div>
                </nav>
            </div>
        </header>

        <div
            class="mx-auto grid w-full max-w-[90rem] flex-1 lg:grid-cols-[17.5rem_minmax(0,1fr)]"
        >
            <aside
                class="hidden border-r border-slate-200/80 px-4 py-6 lg:block dark:border-slate-800"
            >
                <nav class="sticky top-22 max-h-[calc(100vh-7rem)] space-y-6 overflow-y-auto pr-1">
                    <Link
                        :href="`/${locale}/wiki`"
                        class="flex items-center gap-2 rounded-xl px-2.5 py-2 text-xs font-bold transition"
                        :class="
                            !activeArticle
                                ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300'
                                : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-900'
                        "
                    >
                        <BookMarked class="size-4 shrink-0" />
                        <span>{{ t('wiki.back_to_index') }}</span>
                    </Link>

                    <div
                        v-for="group in groupedCategories"
                        :key="group.id"
                        class="space-y-1"
                    >
                        <p
                            class="px-2.5 text-[11px] font-extrabold tracking-wider text-slate-400 uppercase"
                        >
                            {{ group.label }}
                        </p>
                        <Link
                            v-for="item in group.articles"
                            :key="item.id"
                            :href="item.href"
                            class="flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-[13px] transition"
                            :class="
                                item.id === activeArticle?.id
                                    ? 'bg-indigo-50 font-bold text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300'
                                    : 'font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-900 dark:hover:text-white'
                            "
                        >
                            <component
                                :is="item.icon"
                                class="size-4 shrink-0 opacity-80"
                            />
                            <span class="truncate">{{ item.title }}</span>
                        </Link>
                    </div>
                </nav>
            </aside>

            <main class="min-w-0 px-4 py-8 sm:px-8 lg:px-12">
                <section v-if="searchQuery.trim()" class="mx-auto max-w-4xl space-y-5">
                    <p
                        v-if="!searchResults.length"
                        class="rounded-2xl border border-dashed border-slate-300 p-10 text-center text-sm text-slate-500 dark:border-slate-700"
                    >
                        {{ t('wiki.empty_search') }}
                    </p>
                    <div v-else class="grid gap-4 sm:grid-cols-2">
                        <Link
                            v-for="article in searchResults"
                            :key="article.id"
                            :href="article.href"
                            data-test="wiki-article-card"
                            class="flex flex-col rounded-2xl border border-slate-200 p-5 transition hover:border-indigo-300 hover:bg-indigo-50/30 dark:border-slate-800 dark:hover:border-indigo-700"
                            @click="searchQuery = ''"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span
                                    class="text-[11px] font-bold tracking-wider text-indigo-600 uppercase dark:text-indigo-400"
                                >
                                    {{ article.categoryLabel }}
                                </span>
                                <span
                                    class="rounded-full border px-2 py-0.5 text-[10px] font-bold"
                                    :class="levelBadgeClass(article.level)"
                                >
                                    {{ article.levelLabel }}
                                </span>
                            </div>
                            <h2 class="mt-2 text-base font-extrabold">
                                {{ article.title }}
                            </h2>
                            <p
                                class="mt-1.5 flex-1 text-xs leading-5 text-slate-600 dark:text-slate-300"
                            >
                                {{ article.summary }}
                            </p>
                        </Link>
                    </div>
                </section>

                <div
                    v-else-if="activeArticle"
                    class="mx-auto grid max-w-5xl gap-10 xl:grid-cols-[minmax(0,1fr)_13rem]"
                >
                    <article
                        data-test="wiki-article-card"
                        class="min-w-0 space-y-8"
                    >
                        <header
                            id="overview"
                            class="space-y-3 border-b border-slate-200 pb-6 dark:border-slate-800"
                        >
                            <div
                                class="flex flex-wrap items-center gap-1.5 text-xs font-semibold text-slate-500"
                            >
                                <Link
                                    :href="`/${locale}/wiki`"
                                    class="text-indigo-600 hover:underline dark:text-indigo-400"
                                >
                                    {{ t('wiki.nav_label') }}
                                </Link>
                                <ChevronRight class="size-3.5" />
                                <span>{{ activeArticle.categoryLabel }}</span>
                                <span
                                    class="ml-auto inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                                    :class="levelBadgeClass(activeArticle.level)"
                                >
                                    {{ activeArticle.levelLabel }}
                                </span>
                            </div>

                            <div class="flex items-center gap-3 pt-1">
                                <span
                                    class="grid size-11 shrink-0 place-items-center rounded-2xl bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300"
                                >
                                    <component
                                        :is="activeArticle.icon"
                                        class="size-5"
                                    />
                                </span>
                                <h1
                                    class="text-2xl font-black tracking-tight sm:text-3xl"
                                >
                                    {{ activeArticle.title }}
                                </h1>
                            </div>

                            <p
                                class="text-base leading-7 text-slate-600 dark:text-slate-300"
                            >
                                {{ activeArticle.summary }}
                            </p>
                        </header>

                        <section id="steps" class="space-y-4">
                            <h2
                                class="text-sm font-extrabold tracking-wider text-slate-400 uppercase"
                            >
                                {{ t('wiki.section_steps') }}
                            </h2>
                            <ol class="space-y-4">
                                <li
                                    v-for="(step, idx) in activeArticle.steps"
                                    :key="idx"
                                    class="flex items-start gap-4 rounded-2xl border border-slate-200/80 bg-slate-50/60 p-4 text-sm leading-7 text-slate-700 sm:text-[15px] dark:border-slate-800 dark:bg-slate-900/50 dark:text-slate-200"
                                >
                                    <span
                                        class="mt-0.5 grid size-7 shrink-0 place-items-center rounded-full bg-[#312e81] text-xs font-black text-white"
                                    >
                                        {{ idx + 1 }}
                                    </span>
                                    <span>{{ step }}</span>
                                </li>
                            </ol>
                        </section>

                        <section
                            id="tip"
                            class="flex items-start gap-3.5 rounded-2xl border border-indigo-200 bg-indigo-50/60 p-5 text-sm leading-6 text-indigo-950 dark:border-indigo-900/60 dark:bg-indigo-950/30 dark:text-indigo-200"
                        >
                            <Lightbulb
                                class="mt-0.5 size-5 shrink-0 text-indigo-600 dark:text-indigo-400"
                            />
                            <div>
                                <p
                                    class="text-xs font-extrabold tracking-wider text-indigo-700 uppercase dark:text-indigo-300"
                                >
                                    {{ t('wiki.section_tip') }}
                                </p>
                                <p class="mt-1">{{ activeArticle.tip }}</p>
                            </div>
                        </section>

                        <footer
                            class="grid gap-3 border-t border-slate-200 pt-6 sm:grid-cols-2 dark:border-slate-800"
                        >
                            <Link
                                v-if="previousArticle"
                                :href="previousArticle.href"
                                class="flex items-center gap-3 rounded-xl border border-slate-200 p-4 text-left transition hover:border-indigo-300 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-900"
                            >
                                <ArrowLeft
                                    class="size-4 shrink-0 text-indigo-600"
                                />
                                <div class="min-w-0">
                                    <p
                                        class="text-[11px] font-bold text-slate-400"
                                    >
                                        {{ t('wiki.previous_guide') }}
                                    </p>
                                    <p class="truncate text-sm font-bold">
                                        {{ previousArticle.title }}
                                    </p>
                                </div>
                            </Link>
                            <div v-else />
                            <Link
                                v-if="nextArticle"
                                :href="nextArticle.href"
                                class="flex items-center justify-end gap-3 rounded-xl border border-slate-200 p-4 text-right transition hover:border-indigo-300 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-900"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="text-[11px] font-bold text-slate-400"
                                    >
                                        {{ t('wiki.next_guide') }}
                                    </p>
                                    <p class="truncate text-sm font-bold">
                                        {{ nextArticle.title }}
                                    </p>
                                </div>
                                <ArrowRight
                                    class="size-4 shrink-0 text-indigo-600"
                                />
                            </Link>
                        </footer>
                    </article>

                    <aside class="hidden xl:block">
                        <div class="sticky top-24 space-y-3 text-xs">
                            <p
                                class="font-extrabold tracking-wider text-slate-400 uppercase"
                            >
                                {{ t('wiki.on_this_page') }}
                            </p>
                            <ul
                                class="space-y-2 border-l border-slate-200 pl-3 font-medium text-slate-600 dark:border-slate-800 dark:text-slate-400"
                            >
                                <li>
                                    <a
                                        href="#overview"
                                        class="hover:text-indigo-600 dark:hover:text-indigo-400"
                                        >{{ t('wiki.section_overview') }}</a
                                    >
                                </li>
                                <li>
                                    <a
                                        href="#steps"
                                        class="hover:text-indigo-600 dark:hover:text-indigo-400"
                                        >{{ t('wiki.section_steps') }}</a
                                    >
                                </li>
                                <li>
                                    <a
                                        href="#tip"
                                        class="hover:text-indigo-600 dark:hover:text-indigo-400"
                                        >{{ t('wiki.section_tip') }}</a
                                    >
                                </li>
                            </ul>
                        </div>
                    </aside>
                </div>

                <div v-else class="mx-auto max-w-4xl space-y-8">
                    <header
                        class="rounded-3xl bg-gradient-to-br from-[#312e81] via-[#3730a3] to-indigo-950 p-6 text-white shadow-sm sm:p-10"
                    >
                        <p
                            class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3 py-1 text-[11px] font-bold tracking-wider text-indigo-100 uppercase"
                        >
                            <BookMarked class="size-3.5" />
                            {{ t('wiki.kicker') }}
                        </p>
                        <h1
                            class="mt-4 text-2xl font-black tracking-tight sm:text-4xl"
                        >
                            {{ t('wiki.title') }}
                        </h1>
                        <p
                            class="mt-3 max-w-2xl text-sm leading-6 text-indigo-100 sm:text-base"
                        >
                            {{ t('wiki.subtitle') }}
                        </p>
                        <div class="relative mt-6 max-w-xl md:hidden">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-indigo-200"
                            />
                            <input
                                v-model="searchQuery"
                                type="search"
                                :placeholder="t('wiki.search_placeholder')"
                                class="h-11 w-full rounded-xl border border-white/20 bg-white/10 pr-4 pl-10 text-sm text-white placeholder:text-indigo-200/80 focus:border-white focus:outline-none"
                            />
                        </div>
                    </header>

                    <section class="grid gap-5 md:grid-cols-2">
                        <div
                            v-for="group in groupedCategories"
                            :key="group.id"
                            data-test="wiki-category-card"
                            class="flex flex-col rounded-2xl border border-slate-200 bg-white p-5 transition hover:border-indigo-200 dark:border-slate-800 dark:bg-slate-900"
                        >
                            <div
                                class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800"
                            >
                                <h2
                                    class="text-base font-black text-slate-900 dark:text-white"
                                >
                                    {{ group.label }}
                                </h2>
                                <span
                                    class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-[11px] font-bold text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300"
                                >
                                    {{
                                        t('wiki.articles_count', {
                                            count: group.articles.length,
                                        })
                                    }}
                                </span>
                            </div>

                            <ul
                                class="mt-2 divide-y divide-slate-100 dark:divide-slate-800/70"
                            >
                                <li
                                    v-for="article in group.articles"
                                    :key="article.id"
                                >
                                    <Link
                                        :href="article.href"
                                        data-test="wiki-article-card"
                                        class="group flex items-center justify-between gap-3 py-2.5"
                                    >
                                        <div
                                            class="flex min-w-0 items-center gap-2.5"
                                        >
                                            <component
                                                :is="article.icon"
                                                class="size-4 shrink-0 text-indigo-600 dark:text-indigo-400"
                                            />
                                            <span
                                                class="truncate text-sm font-semibold text-slate-700 group-hover:text-indigo-700 dark:text-slate-200 dark:group-hover:text-indigo-300"
                                            >
                                                {{ article.title }}
                                            </span>
                                        </div>
                                        <ChevronRight
                                            class="size-4 shrink-0 text-slate-400 transition group-hover:translate-x-0.5 group-hover:text-indigo-600"
                                        />
                                    </Link>
                                </li>
                            </ul>
                        </div>
                    </section>
                </div>
            </main>
        </div>

        <footer
            class="border-t border-slate-200/80 py-5 text-center text-xs text-slate-400 dark:border-slate-800"
        >
            {{ branding.brand_name || t('portal.brand_name') }} ·
            {{ t('wiki.kicker') }}
        </footer>
    </div>
</template>
