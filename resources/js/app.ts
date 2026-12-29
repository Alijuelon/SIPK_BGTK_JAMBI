import { createInertiaApp } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import StandaloneLayout from '@/layouts/StandaloneLayout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { initializeNativeValidationMessages } from '@/lib/nativeValidation';
import { setPageTitle } from '@/lib/pageTitle';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => {
        setPageTitle(title ?? '');

        return title ? `${title} - ${appName}` : appName;
    },
    layout: (name) => {
        switch (true) {
            case name === 'Error':
                return StandaloneLayout;
            case ['Certificates/Index', 'auth/Login'].includes(name):
                return AuthLayout;
            case [
                'Welcome',
                'Programs/Index',
                'Programs/Show',
                'Announcements/Index',
                'Announcements/Show',
                'Styleguide',
            ].includes(name):
                return PublicLayout;
            case name.startsWith('auth/'):
                return PublicLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: 'var(--ds-primary)',
    },
});

// This will listen for flash toast data from the server...
initializeFlashToast();
initializeNativeValidationMessages();
