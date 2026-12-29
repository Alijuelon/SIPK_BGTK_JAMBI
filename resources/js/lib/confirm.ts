import { createVNode, defineComponent, h, reactive, render } from 'vue';
import Modal from '@/components/Modal.vue';
import { Button } from '@/components/ui/button';

type ConfirmVariant = 'default' | 'destructive';

type ConfirmState = {
    open: boolean;
    mode: 'confirm' | 'alert';
    title: string;
    description: string;
    confirmLabel: string;
    cancelLabel: string;
    variant: ConfirmVariant;
    resolve: ((value: boolean) => void) | null;
};

const state = reactive<ConfirmState>({
    open: false,
    mode: 'confirm',
    title: '',
    description: '',
    confirmLabel: 'Lanjutkan',
    cancelLabel: 'Batal',
    variant: 'default',
    resolve: null,
});

const settle = (value: boolean) => {
    state.open = false;
    const resolver = state.resolve;
    state.resolve = null;
    resolver?.(value);
};

const ConfirmHost = defineComponent({
    name: 'ConfirmHost',
    setup() {
        return () =>
            h(
                Modal,
                {
                    open: state.open,
                    title: state.title,
                    description: state.description,
                    'onUpdate:open': (open: boolean) => {
                        if (!open) settle(false);
                    },
                },
                {
                    footer: () =>
                        state.mode === 'confirm'
                            ? [
                                  h(
                                      Button,
                                      {
                                          type: 'button',
                                          variant: 'secondary',
                                          'data-test': 'confirm-dialog-cancel',
                                          onClick: () => settle(false),
                                      },
                                      () => state.cancelLabel,
                                  ),
                                  h(
                                      Button,
                                      {
                                          type: 'button',
                                          variant: state.variant,
                                          'data-test': 'confirm-dialog-confirm',
                                          onClick: () => settle(true),
                                      },
                                      () => state.confirmLabel,
                                  ),
                              ]
                            : [
                                  h(
                                      Button,
                                      {
                                          type: 'button',
                                          'data-test': 'alert-dialog-close',
                                          onClick: () => settle(true),
                                      },
                                      () => state.confirmLabel,
                                  ),
                              ],
                },
            );
    },
});

let mounted = false;

const ensureMounted = () => {
    if (mounted || typeof document === 'undefined') return;
    mounted = true;
    const host = document.createElement('div');
    host.id = 'confirm-dialog-host';
    document.body.appendChild(host);
    render(createVNode(ConfirmHost), host);
};

export function confirmAction(options: {
    title: string;
    description?: string;
    confirmLabel?: string;
    cancelLabel?: string;
    variant?: ConfirmVariant;
}): Promise<boolean> {
    ensureMounted();
    if (state.resolve) settle(false);

    state.mode = 'confirm';
    state.title = options.title;
    state.description = options.description ?? '';
    state.confirmLabel = options.confirmLabel ?? 'Lanjutkan';
    state.cancelLabel = options.cancelLabel ?? 'Batal';
    state.variant = options.variant ?? 'default';
    state.open = true;

    return new Promise<boolean>((resolve) => {
        state.resolve = resolve;
    });
}

export function alertAction(description: string, title = 'Perhatian'): Promise<void> {
    ensureMounted();
    if (state.resolve) settle(true);

    state.mode = 'alert';
    state.title = title;
    state.description = description;
    state.confirmLabel = 'Mengerti';
    state.cancelLabel = '';
    state.variant = 'default';
    state.open = true;

    return new Promise<void>((resolve) => {
        state.resolve = () => resolve();
    });
}
