<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BookOpen,
    CalendarDays,
    HandCoins,
    Image,
    LibraryBig,
    Menu,
    Newspaper,
    Network as NetworkIcon,
    Radio,
    ShoppingBag,
    Users,
    X,
} from '@lucide/vue';
import { computed, ref, watchEffect } from 'vue';
import PublicChurchNetworkController from '@/actions/App/Http/Controllers/PublicChurchNetworkController';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import UserAccountButton from '@/components/UserAccountButton.vue';
import { applyBranding, applyCustomCss } from '@/lib/branding';
import { useI18n } from '@/lib/i18n';
import { home, login } from '@/routes';
import { index as eventsIndex } from '@/routes/events';
import { index as galleryIndex } from '@/routes/gallery';
import { index as groupsIndex } from '@/routes/groups';
import { index as libraryIndex } from '@/routes/library';
import { index as publicPostsIndex } from '@/routes/posts/public';
import { show as treasuryShow } from '@/routes/treasury';

type PublicNavKey =
    | 'home'
    | 'network'
    | 'posts'
    | 'events'
    | 'groups'
    | 'gallery'
    | 'library'
    | 'store'
    | 'give'
    | 'classrooms';

const props = withDefaults(
    defineProps<{ active?: PublicNavKey; showLocale?: boolean }>(),
    {
        active: 'home',
        showLocale: false,
    },
);
const page = usePage();
const mobileOpen = ref(false);
const isAuthenticated = computed(() => Boolean(page.props.auth?.user));
const user = computed(() => page.props.auth?.user);
const hasNetworkConnections = computed(
    () =>
        (page.props.network as { hasConnections?: boolean } | undefined)
            ?.hasConnections === true,
);
const { locale, t } = useI18n();
const branding = computed(
    () => (page.props.branding ?? {}) as Record<string, string>,
);
const activeLiveStream = computed(
    () =>
        page.props.activeLiveStream as {
            id: string;
            name: string;
            started_at: string | null;
        } | null,
);
const hasChurchContext = computed(() =>
    Boolean(
        (
            page.props.churchContext as
                { church?: { id?: string } | null } | undefined
        )?.church,
    ),
);
const isForeignChurch = computed(() =>
    Boolean(
        (page.props.churchContext as { isForeignChurch?: boolean })
            ?.isForeignChurch,
    ),
);
const brandInitials = computed(() =>
    (branding.value.brand_name || t('portal.brand_name'))
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase())
        .join(''),
);

const portal = computed(
    () =>
        page.props.portal as
            | {
                  header_menu?: Array<{ key: string; enabled: boolean }>;
                  custom_css?: string;
              }
            | undefined,
);

watchEffect(() => {
    if (typeof document === 'undefined') {
        return;
    }

    applyBranding(branding.value);
    applyCustomCss(portal.value?.custom_css);
});

const allNavCatalog = computed(() => ({
    home: {
        key: 'home' as const,
        label: t('nav.home'),
        href: home(),
        icon: BookOpen,
    },
    network: {
        key: 'network' as const,
        label: t('nav.network'),
        href: PublicChurchNetworkController.url(),
        icon: NetworkIcon,
    },
    posts: {
        key: 'posts' as const,
        label: t('nav.posts'),
        href: publicPostsIndex(),
        icon: Newspaper,
    },
    events: {
        key: 'events' as const,
        label: t('nav.events'),
        href: eventsIndex(),
        icon: CalendarDays,
    },
    groups: {
        key: 'groups' as const,
        label: t('groups.title'),
        href: groupsIndex(),
        icon: Users,
    },
    gallery: {
        key: 'gallery' as const,
        label: t('nav.gallery'),
        href: galleryIndex(),
        icon: Image,
    },
    library: {
        key: 'library' as const,
        label: t('nav.library'),
        href: libraryIndex(),
        icon: LibraryBig,
    },
    store: {
        key: 'store' as const,
        label: t('nav.store'),
        href: `/${locale.value}/store`,
        icon: ShoppingBag,
    },
    give: {
        key: 'give' as const,
        label: t('treasury.title'),
        href: treasuryShow(),
        icon: HandCoins,
    },
}));

const hasPaymentMethod = computed(
    () => Boolean((page.props.churchContext as { hasPaymentMethod?: boolean } | undefined)?.hasPaymentMethod),
);

const hasActiveStore = computed(
    () => Boolean((page.props.churchContext as { hasActiveStore?: boolean } | undefined)?.hasActiveStore),
);

const navItems = computed(() => {
    const catalog = allNavCatalog.value;
    const configuredMenu = portal.value?.header_menu;

    const isAllowed = (key: string): boolean => {
        if (key === 'network' && !hasNetworkConnections.value) {
            return false;
        }
        if (key === 'groups' && !user.value) {
            return false;
        }
        if (key === 'give' && !hasPaymentMethod.value) {
            return false;
        }
        if (key === 'store' && !hasActiveStore.value) {
            return false;
        }
        return key in catalog;
    };

    if (Array.isArray(configuredMenu) && configuredMenu.length > 0) {
        const items = configuredMenu
            .filter((item) => item.enabled && isAllowed(item.key))
            .map((item) => catalog[item.key as keyof typeof catalog]);
        if (
            hasActiveStore.value &&
            !items.some((item) => item.key === 'store')
        ) {
            items.push(catalog.store);
        }
        return items;
    }

    return [
        catalog.home,
        ...(hasNetworkConnections.value ? [catalog.network] : []),
        catalog.posts,
        catalog.events,
        ...(user.value ? [catalog.groups] : []),
        catalog.gallery,
        catalog.library,
        ...(hasActiveStore.value ? [catalog.store] : []),
        ...(hasPaymentMethod.value ? [catalog.give] : []),
    ];
});
const desktopNavItems = computed(() =>
    navItems.value.filter((item) => item.key !== 'network'),
);

const navClass = (key: PublicNavKey): string =>
    props.active === key
        ? 'bg-indigo-950 text-white ring-1 ring-indigo-700'
        : 'text-indigo-100 hover:bg-indigo-800 hover:text-white';
</script>

<template>
    <header
        data-test="public-top-navigation"
        class="public-top-navigation sticky top-0 z-[80] border-b border-indigo-950 bg-[#342f87] text-white shadow-sm"
        :style="{ backgroundColor: 'var(--church-primary, #342f87)' }"
    >
        <div
            class="mx-auto flex h-14 max-w-6xl items-center justify-between gap-2 px-2.5 sm:h-16 sm:gap-3 sm:px-6 lg:gap-4 lg:px-8"
        >
            <Link
                :href="home()"
                data-pwa-clear-church
                class="group flex min-w-0 max-w-[min(42vw,18rem)] shrink items-center gap-2 sm:gap-3"
            >
                <span
                    class="grid size-8 shrink-0 place-items-center overflow-hidden rounded-xl border border-white/25 bg-white/10 text-base font-black transition group-hover:scale-105 sm:size-10 sm:text-lg"
                >
                    <img
                        v-if="branding.logo_url"
                        :src="branding.logo_url"
                        :alt="branding.brand_name || t('portal.brand_name')"
                        class="h-full w-full bg-white object-contain p-1"
                    />
                    <template v-else>{{ brandInitials }}</template>
                </span>
                <span class="min-w-0 flex-1">
                    <strong class="block truncate text-base leading-tight">
                        {{ branding.brand_name || t('portal.brand_name') }}</strong>
                    <small
                        class="hidden truncate font-mono text-[9px] font-bold tracking-[0.2em] text-indigo-200 uppercase sm:block"
                        >{{ branding.tagline || t('nav.faith_community') }}</small
                    >
                </span>
            </Link>

            <nav
                v-if="hasChurchContext"
                class="hidden min-w-0 flex-1 items-center justify-center gap-0.5 overflow-x-auto md:flex lg:gap-1"
            >
                <Link
                    v-for="item in desktopNavItems"
                    :key="item.key"
                    :href="item.href"
                    :class="navClass(item.key)"
                    class="flex shrink-0 items-center gap-1.5 rounded-lg px-2.5 py-2 text-xs font-semibold whitespace-nowrap transition lg:gap-2 lg:px-3 lg:text-sm"
                >
                    <component :is="item.icon" class="size-4 shrink-0" />
                    <span>{{ item.label }}</span>
                </Link>
            </nav>

            <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
                <LocaleSwitcher v-if="showLocale" />
                <UserAccountButton
                    v-if="isAuthenticated && user"
                    variant="header"
                    trigger-class="hidden md:flex"
                />
                <Link
                    v-else
                    :href="login({ query: { redirect: page.url } })"
                    class="hidden rounded-lg bg-white px-3 py-2 text-xs font-bold text-indigo-950 shadow-sm transition hover:bg-indigo-50 sm:px-4 md:inline-flex"
                    >{{ t('nav.login') }}</Link
                >
                <button
                    v-if="hasChurchContext"
                    type="button"
                    class="grid size-10 place-items-center rounded-xl text-indigo-100 transition hover:bg-white/10 md:hidden"
                    :aria-label="t('nav.menu')"
                    @click="mobileOpen = !mobileOpen"
                >
                    <X v-if="mobileOpen" class="size-5" />
                    <Menu v-else class="size-5" />
                </button>
            </div>
        </div>

        <Link
            v-if="activeLiveStream"
            :href="`/live-streams/${activeLiveStream.id}`"
            class="flex items-center justify-center gap-2 border-t border-white/15 bg-rose-600 px-3 py-2 text-xs font-black text-white transition hover:bg-rose-700 sm:gap-3 sm:px-4 sm:text-sm"
        >
            <span class="relative flex size-3">
                <span
                    class="absolute inline-flex h-full w-full animate-ping rounded-full bg-white opacity-60"
                />
                <span
                    class="relative inline-flex size-3 rounded-full bg-white"
                />
            </span>
            <Radio class="size-4" />
            <span class="truncate">{{
                t('nav.live_now', { name: activeLiveStream.name })
            }}</span>
            <span class="hidden text-xs font-bold underline sm:inline">{{
                t('nav.watch')
            }}</span>
        </Link>

        <template v-if="hasChurchContext">
            <nav
                v-if="mobileOpen"
                class="max-h-[calc(100dvh-7rem)] overflow-y-auto overscroll-contain border-t border-indigo-800 bg-indigo-950 p-2.5 md:hidden"
            >
                <div class="grid grid-cols-2 gap-2">
                    <Link
                        v-for="item in navItems"
                        :key="item.key"
                        :href="item.href"
                        :class="navClass(item.key)"
                        class="flex min-h-11 items-center gap-2 rounded-xl px-3 py-2.5 text-xs font-semibold sm:text-sm"
                        @click="mobileOpen = false"
                    >
                        <component :is="item.icon" class="size-4 shrink-0" />
                        <span class="truncate">{{ item.label }}</span>
                    </Link>
                </div>

                <div
                    class="mt-3 border-t border-white/15 pt-3"
                    data-test="mobile-account-section"
                >
                    <UserAccountButton
                        v-if="isAuthenticated && user"
                        variant="mobile-full"
                        :show-email="true"
                        :show-chevron="true"
                    />
                    <Link
                        v-else
                        :href="login({ query: { redirect: page.url } })"
                        class="flex min-h-11 w-full items-center justify-center rounded-xl border border-white/20 bg-white/10 px-3 py-2.5 text-sm font-bold text-white transition hover:bg-white/20"
                        @click="mobileOpen = false"
                    >
                        {{ t('nav.login') }}
                    </Link>
                </div>
            </nav>
        </template>
    </header>
</template>
