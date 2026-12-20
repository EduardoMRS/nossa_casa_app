<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    Baby,
    BookMarked,
    BookOpen,
    CalendarCheck,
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

const { t } = useI18n();

const searchQuery = ref('');
const selectedCategory = ref<'all' | WikiCategoryId>('all');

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
            title: t(`wiki.articles.${item.id}.title`),
            summary: t(`wiki.articles.${item.id}.summary`),
            tip: t(`wiki.articles.${item.id}.tip`),
            steps,
            categoryLabel: t(`wiki.categories.${item.category}`),
            levelLabel: t(`wiki.level_${item.level}`),
        };
    }),
);

const filteredArticles = computed(() => {
    const q = normalize(searchQuery.value.trim());

    return resolvedArticles.value.filter((article) => {
        if (
            selectedCategory.value !== 'all' &&
            article.category !== selectedCategory.value
        ) {
            return false;
        }

        if (!q) {
            return true;
        }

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

const levelBadgeClass = (level: WikiLevel): string => {
    if (level === 'basic') {
        return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800';
    }
    if (level === 'intermediate') {
        return 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-800';
    }

    return 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800';
};
</script>

<template>
    <div
        class="min-h-screen bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100"
    >
        <Head :title="t('wiki.kicker')" />

        <PortalHeader />

        <section
            class="border-b border-indigo-900/20 bg-gradient-to-br from-[#312e81] via-[#3730a3] to-indigo-950 text-white"
        >
            <div class="mx-auto max-w-6xl px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
                <div class="max-w-3xl">
                    <p
                        class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-bold tracking-wide text-indigo-100 uppercase"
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
                        class="mt-3 text-sm leading-relaxed text-indigo-100 sm:text-base"
                    >
                        {{ t('wiki.subtitle') }}
                    </p>
                </div>

                <div class="mt-6 max-w-2xl">
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-indigo-200"
                        />
                        <input
                            v-model="searchQuery"
                            type="search"
                            data-test="wiki-search-input"
                            :placeholder="t('wiki.search_placeholder')"
                            class="h-12 w-full rounded-2xl border border-white/20 bg-white/10 pr-4 pl-10 text-sm text-white placeholder:text-indigo-200/80 backdrop-blur focus:border-white focus:bg-white/15 focus:outline-none"
                        />
                    </div>
                </div>

                <div class="mt-5 flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="rounded-full px-3.5 py-1.5 text-xs font-bold transition"
                        :class="
                            selectedCategory === 'all'
                                ? 'bg-white text-indigo-950 shadow-sm'
                                : 'bg-white/10 text-indigo-100 hover:bg-white/20'
                        "
                        @click="selectedCategory = 'all'"
                    >
                        {{ t('wiki.all_categories') }}
                    </button>
                    <button
                        v-for="cat in categories"
                        :key="cat"
                        type="button"
                        class="rounded-full px-3.5 py-1.5 text-xs font-bold transition"
                        :class="
                            selectedCategory === cat
                                ? 'bg-white text-indigo-950 shadow-sm'
                                : 'bg-white/10 text-indigo-100 hover:bg-white/20'
                        "
                        @click="selectedCategory = cat"
                    >
                        {{ t(`wiki.categories.${cat}`) }}
                    </button>
                </div>
            </div>
        </section>

        <main
            class="mx-auto grid max-w-6xl gap-8 px-4 py-8 sm:px-6 sm:py-10 lg:grid-cols-[16rem_minmax(0,1fr)] lg:px-8"
        >
            <aside class="hidden lg:block">
                <nav
                    class="sticky top-6 space-y-1.5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                >
                    <p
                        class="px-2 pb-1 text-[11px] font-bold tracking-wider text-slate-400 uppercase"
                    >
                        {{ t('wiki.nav_label') }}
                    </p>
                    <a
                        v-for="article in filteredArticles"
                        :key="article.id"
                        :href="`#wiki-${article.id}`"
                        class="flex items-center gap-2 rounded-xl px-2.5 py-2 text-xs font-semibold text-slate-600 transition hover:bg-indigo-50 hover:text-indigo-700 dark:text-slate-300 dark:hover:bg-indigo-950/50 dark:hover:text-indigo-300"
                    >
                        <component
                            :is="article.icon"
                            class="size-3.5 shrink-0 text-indigo-600 dark:text-indigo-400"
                        />
                        <span class="truncate">{{ article.title }}</span>
                    </a>
                </nav>
            </aside>

            <section class="space-y-5">
                <p
                    v-if="!filteredArticles.length"
                    class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400"
                >
                    {{ t('wiki.empty_search') }}
                </p>

                <article
                    v-for="article in filteredArticles"
                    :id="`wiki-${article.id}`"
                    :key="article.id"
                    data-test="wiki-article-card"
                    class="scroll-mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-indigo-200 sm:p-6 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-indigo-800"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div class="flex items-start gap-3">
                            <span
                                class="grid size-10 shrink-0 place-items-center rounded-xl bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300"
                            >
                                <component :is="article.icon" class="size-5" />
                            </span>
                            <div>
                                <p
                                    class="text-[11px] font-bold tracking-wider text-indigo-600 uppercase dark:text-indigo-400"
                                >
                                    {{ article.categoryLabel }}
                                </p>
                                <h2
                                    class="mt-0.5 text-lg font-extrabold text-slate-900 sm:text-xl dark:text-white"
                                >
                                    {{ article.title }}
                                </h2>
                            </div>
                        </div>

                        <span
                            class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                            :class="levelBadgeClass(article.level)"
                        >
                            {{ article.levelLabel }}
                        </span>
                    </div>

                    <p
                        class="mt-3 text-sm leading-relaxed text-slate-600 dark:text-slate-300"
                    >
                        {{ article.summary }}
                    </p>

                    <ol class="mt-4 space-y-2.5">
                        <li
                            v-for="(step, idx) in article.steps"
                            :key="idx"
                            class="flex items-start gap-3 text-sm leading-6 text-slate-700 dark:text-slate-200"
                        >
                            <span
                                class="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full bg-indigo-600 text-[11px] font-bold text-white"
                            >
                                {{ idx + 1 }}
                            </span>
                            <span>{{ step }}</span>
                        </li>
                    </ol>

                    <div
                        class="mt-4 flex items-start gap-2.5 rounded-xl border border-amber-200/80 bg-amber-50/70 px-3.5 py-2.5 text-xs leading-5 text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200"
                    >
                        <Lightbulb
                            class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400"
                        />
                        <span>{{ article.tip }}</span>
                    </div>
                </article>
            </section>
        </main>
    </div>
</template>
