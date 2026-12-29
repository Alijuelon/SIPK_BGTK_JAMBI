<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { FlaskConical } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { dummyMenus } from '@/config/dummy';
import { alertAction, confirmAction } from '@/lib/confirm';

/** Mengisi data contoh untuk satu menu saja; tersembunyi di luar lingkungan lokal. */
const props = defineProps<{
    /** Peran aktif, posisi panitia, atau `kelas` untuk halaman kelas fasilitator. */
    scope: string;
    menu: string;
    label: string;
    /** Alamat khusus kegiatan/kelas; bawaan memakai alamat per peran. */
    url?: string;
}>();

const page = usePage();
const busy = ref(false);
const description = computed(() => dummyMenus[`${props.scope}.${props.menu}`]);
const visible = computed(
    () =>
        Boolean(page.props.dummyEnabled && description.value) &&
        (props.url !== undefined || page.props.auth?.active_role === props.scope),
);

const fill = async () => {
    const ok = await confirmAction({
        title: `Isi data dummy ${props.label}?`,
        description: `${description.value} Data yang sudah ada tidak ditimpa.`,
        confirmLabel: 'Isi data',
    });

    if (!ok) return;

    busy.value = true;
    router.post(
        props.url ?? `/data-dummy/${props.scope}/${props.menu}`,
        props.url ? { menu: props.menu } : {},
        {
            preserveScroll: true,
            onError: (errors) =>
                void alertAction(
                    Object.values(errors).join('\n'),
                    'Data dummy belum dapat diisi',
                ),
            onFinish: () => (busy.value = false),
        },
    );
};
</script>

<template>
    <Button
        v-if="visible"
        type="button"
        size="sm"
        variant="secondary"
        :disabled="busy"
        @click="fill"
    >
        <FlaskConical class="size-3.5" stroke-width="1.75" aria-hidden="true" />
        {{ busy ? 'Mengisi data...' : `Isi Dummy ${label}` }}
    </Button>
</template>
