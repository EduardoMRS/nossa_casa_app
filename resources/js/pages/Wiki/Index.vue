<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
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
} from '@lucide/vue';
import { computed, ref, type Component } from 'vue';
import PortalHeader from '@/components/PortalHeader.vue';
import PublicFooter from '@/components/PublicFooter.vue';
import { useI18n } from '@/lib/i18n';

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

const { locale, t } = useI18n();

const searchQuery = ref('');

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

const onSelectMobileGuide = (event: Event): void => {
    const slug = (event.target as HTMLSelectElement).value;
    if (!slug) {
        router.visit(`/${locale.value}/wiki`);
    } else {
        router.visit(`/${locale.value}/wiki/${slug}`);
    }
};
</script>

<template>
    <div
        class="flex min-h-screen flex-col bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100"
    >
        <Head
            :title="
                activeArticle
                    ? `${activeArticle.title} · ${t('wiki.kicker')}`
                    : t('wiki.kicker')
            "
        />

        <PortalHeader />

        <section
            class="border-b border-indigo-900/20 bg-gradient-to-br from-[#312e81] via-[#3730a3] to-indigo-950 text-white"
        >
            <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 sm:py-12 lg:px-8">
                <div class="max-w-3xl">
                    <Link
                        :href="`/${locale}/wiki`"
                        class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-bold tracking-wide text-indigo-100 uppercase transition hover:bg-white/20"
                    >
                        <BookMarked class="size-3.5" />
                        {{ t('wiki.kicker') }}
                    </Link>
                    <h1
                        class="mt-3 text-2xl font-black tracking-tight sm:text-4xl"
                    >
                        {{ activeArticle ? activeArticle.title : t('wiki.title') }}
                    </h1>
                    <p
                        class="mt-2.5 text-sm leading-relaxed text-indigo-100 sm:text-base"
                    >
                        {{
                            activeArticle
                                ? activeArticle.summary
                                : t('wiki.subtitle')
                        }}
                    </p>
                </div>

                <div class="mt-5 max-w-2xl">
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-indigo-200"
                        />
                        <input
                            v-model="searchQuery"
                            type="search"
                            data-test="wiki-search-input"
                            :placeholder="t('wiki.search_placeholder')"
                            class="h-11 w-full rounded-2xl border border-white/20 bg-white/10 pr-4 pl-10 text-sm text-white placeholder:text-indigo-200/80 backdrop-blur focus:border-white focus:bg-white/15 focus:outline-none"
                        />
                    </div>
                </div>
            </div>
        </section>

        <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6 lg:px-8">
            <section v-if="searchQuery.trim()" class="space-y-4">
                <p
                    v-if="!searchResults.length"
                    class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400"
                >
                    {{ t('wiki.empty_search') }}
                </p>
                <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <Link
                        v-for="article in searchResults"
                        :key="article.id"
                        :href="article.href"
                        data-test="wiki-article-card"
                        class="flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-300 hover:shadow-md dark:border-slate-800 dark:bg-slate-900"
                        @click="searchQuery = ''"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span
                                class="grid size-9 place-items-center rounded-xl bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300"
                            >
                                <component :is="article.icon" class="size-4" />
                            </span>
                            <span
                                class="rounded-full border px-2 py-0.5 text-[10px] font-bold"
                                :class="levelBadgeClass(article.level)"
                            >
                                {{ article.levelLabel }}
                            </span>
                        </div>
                        <p
                            class="mt-3 text-[11px] font-bold tracking-wider text-indigo-600 uppercase dark:text-indigo-400"
                        >
                            {{ article.categoryLabel }}
                        </p>
                        <h2 class="mt-1 text-base font-extrabold">
                            {{ article.title }}
                        </h2>
                        <p
                            class="mt-1.5 flex-1 text-xs leading-5 text-slate-600 dark:text-slate-300"
                        >
                            {{ article.summary }}
                        </p>
                        <span
                            class="mt-3 inline-flex items-center gap-1 text-xs font-bold text-indigo-600 dark:text-indigo-400"
                        >
                            {{ t('wiki.read_guide') }}
                            <ChevronRight class="size-3.5" />
                        </span>
                    </Link>
                </div>
            </section>

            <div
                v-else-if="activeArticle"
                class="grid gap-8 lg:grid-cols-[17rem_minmax(0,1fr)]"
            >
                <aside class="hidden lg:block">
                    <nav
                        class="sticky top-6 max-h-[calc(100vh-4rem)] space-y-5 overflow-y-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                    >
                        <Link
                            :href="`/${locale}/wiki`"
                            class="inline-flex items-center gap-1.5 text-xs font-bold text-indigo-600 hover:underline dark:text-indigo-400"
                        >
                            <ArrowLeft class="size-3.5" />
                            {{ t('wiki.back_to_index') }}
                        </Link>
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
                                class="flex items-center gap-2 rounded-xl px-2.5 py-2 text-xs font-semibold transition"
                                :class="
                                    item.id === activeArticle.id
                                        ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300'
                                        : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'
                                "
                            >
                                <component
                                    :is="item.icon"
                                    class="size-3.5 shrink-0"
                                />
                                <span class="truncate">{{ item.title }}</span>
                            </Link>
                        </div>
                    </nav>
                </aside>

                <article
                    data-test="wiki-article-card"
                    class="space-y-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8 dark:border-slate-800 dark:bg-slate-900"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800"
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
                        </div>

                        <span
                            class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                            :class="levelBadgeClass(activeArticle.level)"
                        >
                            {{ activeArticle.levelLabel }}
                        </span>
                    </div>

                    <div class="lg:hidden">
                        <label class="grid gap-1 text-xs font-bold text-slate-500">
                            {{ t('wiki.jump_to_guide') }}
                            <select
                                :value="activeArticle.id"
                                class="h-10 rounded-xl border border-slate-300 bg-slate-50 px-3 text-sm font-semibold text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
                                @change="onSelectMobileGuide"
                            >
                                <option value="">
                                    {{ t('wiki.back_to_index') }}
                                </option>
                                <optgroup
                                    v-for="group in groupedCategories"
                                    :key="group.id"
                                    :label="group.label"
                                >
                                    <option
                                        v-for="item in group.articles"
                                        :key="item.id"
                                        :value="item.id"
                                    >
                                        {{ item.title }}
                                    </option>
                                </optgroup>
                            </select>
                        </label>
                    </div>

                    <ol class="space-y-4">
                        <li
                            v-for="(step, idx) in activeArticle.steps"
                            :key="idx"
                            class="flex items-start gap-3.5 text-sm leading-7 text-slate-700 sm:text-base dark:text-slate-200"
                        >
                            <span
                                class="mt-0.5 grid size-7 shrink-0 place-items-center rounded-full bg-indigo-600 text-xs font-black text-white shadow-xs"
                            >
                                {{ idx + 1 }}
                            </span>
                            <span>{{ step }}</span>
                        </li>
                    </ol>

                    <div
                        class="flex items-start gap-3 rounded-2xl border border-amber-200/80 bg-amber-50/70 p-4 text-sm leading-6 text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200"
                    >
                        <Lightbulb
                            class="mt-0.5 size-5 shrink-0 text-amber-600 dark:text-amber-400"
                        />
                        <span>{{ activeArticle.tip }}</span>
                    </div>

                    <footer
                        class="grid gap-3 border-t border-slate-200 pt-5 sm:grid-cols-2 dark:border-slate-800"
                    >
                        <Link
                            v-if="previousArticle"
                            :href="previousArticle.href"
                            class="flex items-center gap-3 rounded-xl border border-slate-200 p-3.5 text-left transition hover:border-indigo-300 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50"
                        >
                            <ArrowLeft
                                class="size-4 shrink-0 text-indigo-600"
                            />
                            <div class="min-w-0">
                                <p class="text-[11px] font-bold text-slate-400">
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
                            class="flex items-center justify-end gap-3 rounded-xl border border-slate-200 p-3.5 text-right transition hover:border-indigo-300 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50"
                        >
                            <div class="min-w-0">
                                <p class="text-[11px] font-bold text-slate-400">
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
            </div>

            <section v-else class="grid gap-6 md:grid-cols-2">
                <div
                    v-for="group in groupedCategories"
                    :key="group.id"
                    data-test="wiki-category-card"
                    class="flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-slate-800 dark:bg-slate-900"
                >
                    <div
                        class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800"
                    >
                        <h2 class="text-lg font-black text-slate-900 dark:text-white">
                            {{ group.label }}
                        </h2>
                        <span
                            class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-bold text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300"
                        >
                            {{
                                t('wiki.articles_count', {
                                    count: group.articles.length,
                                })
                            }}
                        </span>
                    </div>

                    <ul class="mt-3 divide-y divide-slate-100 dark:divide-slate-800/70">
                        <li v-for="article in group.articles" :key="article.id">
                            <Link
                                :href="article.href"
                                data-test="wiki-article-card"
                                class="group flex items-center justify-between gap-3 py-3 transition"
                            >
                                <div class="flex min-w-0 items-center gap-3">
                                    <span
                                        class="grid size-8 shrink-0 place-items-center rounded-lg bg-indigo-50 text-indigo-700 transition group-hover:bg-indigo-600 group-hover:text-white dark:bg-indigo-950/60 dark:text-indigo-300"
                                    >
                                        <component
                                            :is="article.icon"
                                            class="size-4"
                                        />
                                    </span>
                                    <div class="min-w-0">
                                        <p
                                            class="truncate text-sm font-bold text-slate-900 group-hover:text-indigo-700 dark:text-slate-100 dark:group-hover:text-indigo-300"
                                        >
                                            {{ article.title }}
                                        </p>
                                        <p
                                            class="truncate text-xs text-slate-500 dark:text-slate-400"
                                        >
                                            {{ article.summary }}
                                        </p>
                                    </div>
                                </div>
                                <ChevronRight
                                    class="size-4 shrink-0 text-slate-400 transition group-hover:translate-x-0.5 group-hover:text-indigo-600"
                                />
                            </Link>
                        </li>
                    </ul>
                </div>
            </section>
        </main>

        <PublicFooter show-locale />
    </div>
</template>
