<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BookOpen,
    CalendarDays,
    ClipboardList,
    FolderGit2,
    Image,
    LayoutGrid,
    LibraryBig,
    ListChecks,
    Megaphone,
    MessageCircle,
    MessageSquareWarning,
    Network as NetworkIcon,
    Settings2,
    Sparkles,
    Users,
    UserRoundCog,
    Heart,
    School,
    PanelsTopLeft,
    Radio,
    Share2,
    ShieldCheck,
    ShoppingBag,
    TicketPercent,
    UserCheck,
    Wallet,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useI18n } from '@/lib/i18n';
import { useTerminology } from '@/composables/useTerminology';
import { dashboard, home } from '@/routes';
import { edit as brandingEdit } from '@/routes/admin/branding';
import { index as adminCategoriesIndex } from '@/routes/admin/categories';
import { index as adminClassroomsIndex } from '@/routes/admin/classrooms';
import { index as adminEventsIndex } from '@/routes/admin/events';
import { index as adminFormsIndex } from '@/routes/admin/forms';
import { index as adminGalleryModerationIndex } from '@/routes/admin/galleryModeration';
import { index as adminHighlightsIndex } from '@/routes/admin/highlights';
import { index as adminKidsMinistryIndex } from '@/routes/admin/kidsMinistry';
import { index as adminChurchNetworkIndex } from '@/routes/admin/churchNetwork';
import { index as adminLibraryVerseIndex } from '@/routes/admin/libraryVerse';
import { index as adminLogsMetricsIndex } from '@/routes/admin/logsMetrics';
import { index as adminMultiCongregationIndex } from '@/routes/admin/multiCongregation';
import { index as adminUserManagementIndex } from '@/routes/admin/userManagement';
import { index as adminWallModerationIndex } from '@/routes/admin/wallModeration';
import { index as myPrayersIndex } from '@/routes/myPrayers';
import { index as postsIndex } from '@/routes/posts';
import { ui as apiDocs } from '@/routes/scramble/docs';
import type { NavItem } from '@/types';

const { t, locale } = useI18n();
const { unitLabel } = useTerminology();
const brandingSection = (section: string): string =>
    `${brandingEdit().url}#settings-${section}`;

const page = usePage<{
    portalUrl?: string;
    auth?: {
        user?: {
            role?: string | { value?: string };
        };
    };
    separateKidsMinistry?: boolean;
    churchContext?: {
        isMainDomain?: boolean;
        isForeignChurch?: boolean;
        church?: { id: string } | null;
    };
    permissions?: {
        grants?: string[];
        manageBranding?: boolean;
        manageRoles?: boolean;
        manageUsers?: boolean;
        settingsSections?: {
            identity?: boolean;
            domain?: boolean;
            storage?: boolean;
            templates?: boolean;
        };
    };
}>();

const grants = computed<string[]>(() => page.props.permissions?.grants ?? []);
const can = (permission: string): boolean => grants.value.includes(permission);
const canAny = (permissions: string[]): boolean =>
    permissions.some((permission) => grants.value.includes(permission));

const enabledKidsMinistry = computed(() => {
    return page.props.separateKidsMinistry === true;
});

const role = computed(() => {
    const rawRole = page.props.auth?.user?.role;

    if (typeof rawRole === 'string') {
        return rawRole;
    }

    if (rawRole && typeof rawRole === 'object' && 'value' in rawRole) {
        return rawRole.value ?? '';
    }

    return '';
});

const isPlatformDashboard = computed(
    () =>
        page.props.churchContext?.isMainDomain === true &&
        ['superadmin', 'system'].includes(role.value),
);

// On the portal (main domain) the logo must return to the portal, not to a
// church home — otherwise it would open a church that is not the user's own.
const portalBaseUrl = computed(() =>
    String(page.props.portalUrl ?? '').replace(/\/+$/, ''),
);

const evolutionManagerHref = computed(() =>
    portalBaseUrl.value
        ? `${portalBaseUrl.value}/manager/evolution`
        : '/manager/evolution',
);

const homeHref = computed(() =>
    page.props.churchContext?.isMainDomain === true
        ? (page.props.portalUrl ?? home().url)
        : home().url,
);

const hasChurchContext = computed(() =>
    Boolean(page.props.churchContext?.church),
);

const canControlLiveStreams = computed(
    () => can('live_streams.manage') && hasChurchContext.value,
);

const canManageGroups = computed(
    () => can('groups.manage') && hasChurchContext.value,
);

// Billing is managed only by users with treasury/payment permissions on their own church.
const canManageTreasury = computed(
    () =>
        canAny(['treasury.view', 'treasury.manage', 'payments.manage']) &&
        hasChurchContext.value,
);

const canManageStore = computed(
    () =>
        canAny([
            'store.view',
            'store.create',
            'store.edit',
            'store.delete',
            'store.orders.manage',
        ]) && hasChurchContext.value,
);

const canManageCoupons = computed(
    () => can('coupons.manage') && hasChurchContext.value,
);

const isEvolutionConfigured = computed(() =>
    Boolean(
        (page.props as { integrations?: { evolutionConfigured?: boolean } })
            .integrations?.evolutionConfigured,
    ),
);

const isMetaConfigured = computed(() =>
    Boolean(
        (page.props as { integrations?: { metaConfigured?: boolean } })
            .integrations?.metaConfigured,
    ),
);

// Chat is available to any member within their resolved church (not on the
// platform dashboard and not while visiting another church).
const canUseChat = computed(
    () =>
        Boolean(page.props.churchContext?.church) &&
        page.props.churchContext?.isForeignChurch !== true &&
        !isPlatformDashboard.value,
);

const mainNavItems = computed<NavItem[]>(() => {
    if (isPlatformDashboard.value) {
        return [
            {
                title: t('nav.dashboard'),
                href: dashboard(),
                icon: LayoutGrid,
            },
            {
                title: t('dashboard.module.multicongregation.title'),
                href: adminMultiCongregationIndex(),
                icon: PanelsTopLeft,
            },
            {
                title: t('dashboard.module.user_management.title'),
                href: adminUserManagementIndex(),
                icon: UserRoundCog,
            },
            {
                title: t('dashboard.module.live_streams.title'),
                href: '/dashboard/live-streams',
                icon: Radio,
            },
            {
                title: t('dashboard.module.logs_metrics.title'),
                href: adminLogsMetricsIndex(),
                icon: ListChecks,
            },
            ...(role.value === 'system' && isEvolutionConfigured.value
                ? [
                      {
                          title: t('admin.whatsapp.title'),
                          href: '/dashboard/whatsapp',
                          icon: MessageCircle,
                      },
                  ]
                : []),
            ...(role.value === 'system'
                ? [
                      {
                          title: 'Evolution Go',
                          href: evolutionManagerHref.value,
                          icon: MessageCircle,
                          external: true,
                          target: '_blank',
                      },
                  ]
                : []),
        ];
    }

    return [
        {
            title: t('nav.dashboard'),
            href: dashboard(),
            icon: LayoutGrid,
        },
        {
            title: t('admin.prayers.title'),
            href: myPrayersIndex(),
            icon: Heart,
        },
        ...(canControlLiveStreams.value
            ? [
                  {
                      title: t('dashboard.module.live_streams.title'),
                      href: '/dashboard/live-streams',
                      icon: Radio,
                  },
              ]
            : []),
        ...(canManageGroups.value
            ? [
                  {
                      title: t('nav.groups'),
                      href: '/dashboard/groups',
                      icon: Users,
                  },
              ]
            : []),
        ...(canManageTreasury.value
            ? [
                  {
                      title: t('nav.treasury'),
                      href: '/dashboard/treasury',
                      icon: Wallet,
                  },
              ]
            : []),
        ...(canManageStore.value
            ? [
                  {
                      title: t('nav.store'),
                      href: '/dashboard/store',
                      icon: ShoppingBag,
                  },
              ]
            : []),
        ...(canManageCoupons.value
            ? [
                  {
                      title: t('nav.coupons'),
                      href: '/dashboard/coupons',
                      icon: TicketPercent,
                  },
              ]
            : []),
        ...(canUseChat.value
            ? [
                  {
                      title: t('nav.chat'),
                      href: `/${locale.value}/chat`,
                      icon: MessageCircle,
                  },
              ]
            : []),
    ];
});

const communicationNavItems = computed<NavItem[]>(() => {
    if (!hasChurchContext.value || isPlatformDashboard.value) {
        return [];
    }

    return [
        ...(canAny(['posts.view', 'posts.create', 'posts.edit', 'posts.delete'])
            ? [
                  {
                      title: t('posts.index.title'),
                      href: postsIndex(),
                      icon: Megaphone,
                  },
              ]
            : []),
        ...(can('highlights.manage')
            ? [
                  {
                      title: t('navigation.highlights'),
                      href: adminHighlightsIndex(),
                      icon: Sparkles,
                  },
              ]
            : []),
        ...(canAny(['media.view', 'media.create', 'media.edit', 'media.delete'])
            ? [
                  {
                      title: t('admin.media.title'),
                      href: adminGalleryModerationIndex(),
                      icon: Image,
                  },
              ]
            : []),
        ...(can('wall.moderate')
            ? [
                  {
                      title: t('admin.wall.title'),
                      href: adminWallModerationIndex(),
                      icon: MessageSquareWarning,
                  },
              ]
            : []),
        ...(can('library.manage')
            ? [
                  {
                      title: t('admin.library.title'),
                      href: adminLibraryVerseIndex(),
                      icon: LibraryBig,
                  },
              ]
            : []),
        ...(page.props.permissions?.manageBranding
            ? [
                  {
                      title: t('admin.branding.title'),
                      href: brandingEdit(),
                      icon: Settings2,
                      children: [
                          'identity',
                          'domain',
                          'communication',
                          'location',
                          'templates',
                          'schedule',
                      ].map((section) => ({
                          title: t(`admin.branding.groups.${section}`),
                          href: brandingSection(section),
                      })),
                  },
              ]
            : []),
    ];
});

const ministriesNavItems = computed<NavItem[]>(() => {
    if (!hasChurchContext.value || isPlatformDashboard.value) {
        return [];
    }

    return [
        ...(canAny([
            'events.view',
            'events.create',
            'events.edit',
            'events.delete',
        ])
            ? [
                  {
                      title: t('nav.events'),
                      href: adminEventsIndex(),
                      icon: CalendarDays,
                  },
              ]
            : []),
        ...(can('forms.manage')
            ? [
                  {
                      title: t('admin.forms.title'),
                      href: adminFormsIndex(),
                      icon: ClipboardList,
                  },
              ]
            : []),
        ...(enabledKidsMinistry.value &&
        canAny([
            'classrooms.view',
            'classrooms.create',
            'classrooms.edit',
            'classrooms.delete',
        ])
            ? [
                  {
                      title: t('admin.classrooms.kids_title'),
                      href: adminKidsMinistryIndex(),
                      icon: School,
                  },
              ]
            : []),
        ...(can('kids_checkin.manage')
            ? [
                  {
                      title: t('admin.kids_checkin.title'),
                      href: '/dashboard/kids-checkin',
                      icon: UserCheck,
                  },
              ]
            : []),
        ...(isMetaConfigured.value && can('social.manage')
            ? [
                  {
                      title: t('admin.social.title'),
                      href: '/dashboard/social',
                      icon: Share2,
                  },
              ]
            : []),
        ...(isEvolutionConfigured.value &&
        canAny(['whatsapp.view', 'whatsapp.manage'])
            ? [
                  {
                      title: t('admin.whatsapp.title'),
                      href: '/dashboard/whatsapp',
                      icon: MessageCircle,
                  },
              ]
            : []),
    ];
});

const administrationNavItems = computed<NavItem[]>(() => {
    if (!hasChurchContext.value || isPlatformDashboard.value) {
        return [];
    }

    return [
        ...(canAny(['users.view', 'users.manage'])
            ? [
                  {
                      title: t('admin.users.title'),
                      href: adminUserManagementIndex(),
                      icon: UserRoundCog,
                  },
              ]
            : []),
        ...(can('roles.manage')
            ? [
                  {
                      title: t('admin.roles.title'),
                      href: '/dashboard/roles',
                      icon: ShieldCheck,
                  },
              ]
            : []),
        ...(can('categories.manage')
            ? [
                  {
                      title: t('admin.categories.title'),
                      href: adminCategoriesIndex(),
                      icon: FolderGit2,
                  },
              ]
            : []),
        ...(can('network.manage')
            ? [
                  {
                      title: t('admin.church_network.title', {
                          headquarters: unitLabel('headquarters'),
                          headquartersPlural: unitLabel(
                              'headquarters',
                              'plural',
                          ),
                          branch: unitLabel('branch'),
                          branchPlural: unitLabel('branch', 'plural'),
                      }),
                      href: adminChurchNetworkIndex(),
                      icon: NetworkIcon,
                  },
              ]
            : []),
        ...(['church_leader', 'superadmin', 'system'].includes(role.value)
            ? [
                  {
                      title: t('admin.multicongregation.title'),
                      href: adminMultiCongregationIndex(),
                      icon: Users,
                  },
              ]
            : []),
        ...(canAny([
            'classrooms.view',
            'classrooms.create',
            'classrooms.edit',
            'classrooms.delete',
        ])
            ? [
                  {
                      title: t('admin.classrooms.title'),
                      href: adminClassroomsIndex(),
                      icon: PanelsTopLeft,
                  },
              ]
            : []),
        ...(role.value === 'system'
            ? [
                  {
                      title: t('admin.logs.title'),
                      href: adminLogsMetricsIndex(),
                      icon: ListChecks,
                  },
                  {
                      title: 'Evolution Go',
                      href: evolutionManagerHref.value,
                      icon: MessageCircle,
                      external: true,
                      target: '_blank',
                  },
              ]
            : []),
    ];
});

const footerNavItems = computed<NavItem[]>(() => [
    {
        title: t('wiki.nav_label'),
        href: `/${locale.value}/wiki`,
        icon: BookOpen,
    },
    {
        title: t('navigation.documentation'),
        href: apiDocs(),
        icon: BookOpen,
    },
    {
        title: t('navigation.repository'),
        href: 'https://github.com/EduardoMRS/nossa_casa_app',
        icon: FolderGit2,
    },
]);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="homeHref">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" :label="t('navigation.shortcuts')" />

            <NavMain
                v-if="communicationNavItems.length"
                :items="communicationNavItems"
                :label="t('navigation.communication')"
            />
            <NavMain
                v-if="ministriesNavItems.length"
                :items="ministriesNavItems"
                :label="t('navigation.ministries')"
            />
            <NavMain
                v-if="administrationNavItems.length"
                :items="administrationNavItems"
                :label="t('navigation.administration')"
            />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
