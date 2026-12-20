import { createInertiaApp } from '@inertiajs/vue3';
import { configureEcho } from '@laravel/echo-vue';
import axios from 'axios';
import { createApp, Fragment, h } from 'vue';
import ChurchDistancePrompt from '@/components/ChurchDistancePrompt.vue';
import ConfirmDialogHost from '@/components/ConfirmDialogHost.vue';
import PwaBottomNavigation from '@/components/PwaBottomNavigation.vue';
import PwaChurchPrompt from '@/components/PwaChurchPrompt.vue';
import { Toaster } from '@/components/ui/sonner';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import ReaderLayout from '@/layouts/ReaderLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { applyBranding } from '@/lib/branding';
import { initializeFlashToast } from '@/lib/flashToast';
import { installI18n, supportedLocales } from '@/lib/i18n';
import { initializeInertiaErrorHandler } from '@/lib/inertiaErrors';
import { initializePwa } from '@/lib/pwa';
import { setUrlDefaults } from '@/wayfinder';

const browserLocation =
    typeof window !== 'undefined' ? window.location : undefined;
const echoUsesTls =
    browserLocation?.protocol === 'https:' ||
    (!browserLocation && import.meta.env.VITE_REVERB_SCHEME === 'https');
const echoHost = browserLocation?.hostname || import.meta.env.VITE_REVERB_HOST;
const echoPort = echoUsesTls
    ? 443
    : Number(
          browserLocation?.port ||
              (browserLocation ? 80 : import.meta.env.VITE_REVERB_PORT || 8080),
      );
const echoTransports: ('ws' | 'wss')[] = echoUsesTls ? ['wss'] : ['ws'];

configureEcho({
    broadcaster: 'reverb',
    authEndpoint: '/api/broadcasting/auth',
    wsHost: echoHost,
    wsPort: echoPort,
    wssPort: 443,
    forceTLS: echoUsesTls,
    enabledTransports: echoTransports,
});

axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

const appName =
    typeof document !== 'undefined'
        ? document
              .querySelector('meta[name="app-name"]')
              ?.getAttribute('content') ||
          import.meta.env.VITE_APP_NAME ||
          'Laravel'
        : import.meta.env.VITE_APP_NAME || 'Laravel';

setUrlDefaults(() => {
    const firstSegment = browserLocation?.pathname
        .split('/')
        .filter(Boolean)[0];
    const candidates = [
        firstSegment,
        typeof document !== 'undefined' ? document.documentElement.lang : null,
        typeof localStorage !== 'undefined'
            ? localStorage.getItem('ncapp.locale')
            : null,
    ];
    const locale = candidates
        .map((candidate) => candidate?.toLowerCase().split(/[-_]/)[0])
        .find((candidate): candidate is (typeof supportedLocales)[number] =>
            supportedLocales.includes(
                candidate as (typeof supportedLocales)[number],
            ),
        );

    return { locale: locale ?? 'en' };
});

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        const publicPages = [
            'Home',
            'Welcome',
            'Portal/Index',
            'Portal/CommunityShow',
            'ErrorPage',
            'Events/Index',
            'Events/Show',
            'Events/Register',
            'Events/PrivateArea',
            'Classrooms/Index',
            'Classrooms/Portal',
            'Posts/PublicIndex',
            'Posts/PublicShow',
            'Church/Network',
            'Admin/ClassroomLabels',
            'Gallery/Index',
            'Library/Index',
            'LiveStreams/Show',
            'Groups/Index',
            'Treasury/Contribute',
            'Store/Index',
            'Chat/Index',
            'Wiki/Index',
        ];

        switch (true) {
            case publicPages.includes(name):
                return null;
            case name === 'settings/Workspace':
                return null;
            case name === 'Library/Bible' || name === 'Library/Hymnal':
                return ReaderLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    progress: {
        color: '#4B5563',
    },
    setup: ({ el, App, props, plugin }) => {
        const app = createApp({
            render: () =>
                h(Fragment, [
                    h(App, props),
                    h(Toaster),
                    h(PwaBottomNavigation),
                    h(PwaChurchPrompt),
                    h(ChurchDistancePrompt),
                    h(ConfirmDialogHost),
                ]),
        });

        app.use(plugin);
        installI18n(app, props.initialPage.props.locale);
        applyBranding(props.initialPage.props.branding);
        initializePwa();
        app.mount(el as HTMLElement);
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();

// This will handle Inertia network and HTTP errors gracefully without showing debug dialog modals...
initializeInertiaErrorHandler();
