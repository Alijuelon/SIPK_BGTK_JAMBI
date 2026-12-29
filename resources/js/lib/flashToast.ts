import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { alertAction } from '@/lib/confirm';
import type { FlashToast } from '@/types/ui';

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const alert = flash?.alert as
            { title: string; message: string } | undefined;

        if (alert) {
            void alertAction(alert.message, alert.title);
        }

        const data = flash?.toast as FlashToast | undefined;

        if (!data) {
            return;
        }

        toast[data.type](data.message);
    });
}
