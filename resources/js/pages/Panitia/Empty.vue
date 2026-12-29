<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Users } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
</script>

<template>
    <Head title="Panitia Kegiatan" />
    <div class="dashboard-compact">
        <PageHeader
            title="Panitia Kegiatan"
            :icon="Users"
            description="Halaman panitia dibuka sesuai posisi kepanitiaan Anda pada kegiatan."
        />
        <EmptyState
            title="Belum ditugaskan sebagai panitia"
            description="Penugasan posisi (PJ, Ketua, Anggota, atau Keuangan) ditetapkan oleh Admin BGTK pada kegiatan. Hubungi Admin BGTK bila Anda seharusnya memiliki penugasan."
            :icon="Users"
        />
    </div>
</template>
