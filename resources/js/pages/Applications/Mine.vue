<script setup lang="ts">
import DummyFillButton from '@/components/DummyFillButton.vue';
import Panel from '@/components/Panel.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, BookOpen, CalendarDays, Eye, IdCard, Layers3, Users } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusPill from '@/components/StatusPill.vue';
import { buttonVariants } from '@/components/ui/button';

defineProps<{ applications: any[] }>();
</script>

<template>
    <Head title="Kegiatan Saya" />
    <div>
        <PageHeader
            title="Kegiatan Saya"
            description="Pantau pendaftaran, kelas, presensi, penilaian, hasil kelulusan, dan status sertifikat."
            :icon="CalendarDays"
        >
            <DummyFillButton scope="peserta" menu="kegiatan-saya" label="Kegiatan Saya" />
        </PageHeader>

        <EmptyState
            v-if="!applications.length"
            title="Belum ada kegiatan diikuti"
            description="Jelajahi katalog program untuk mendaftar kegiatan BGTK."
            :icon="CalendarDays"
        >
            <Link href="/program" class="inline-flex min-h-11 items-center gap-1.5 rounded-button bg-primary px-5 text-button font-semibold text-primary-foreground shadow-item transition hover:bg-primary-dark">
                <BookOpen class="size-4" stroke-width="1.75" aria-hidden="true" />
                Lihat Program
            </Link>
        </EmptyState>

        <div v-else class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            <Panel v-for="a in applications" :key="a.id">
                <div class="card-surface flex h-full flex-col gap-2">
                    <div class="flex items-start justify-between gap-2">
                        <h2 class="min-w-0 text-card-title text-ink">{{ a.activity.title }}</h2>
                        <StatusPill :status="a.status" />
                    </div>

                    <p class="text-small text-ink-secondary">
                        {{ a.status_label }}<span v-if="a.registration_code"> · Kode {{ a.registration_code }}</span>
                    </p>

                    <p v-if="a.class_info" class="flex items-center gap-1.5 text-small text-ink-secondary">
                        <Layers3 class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        <span>Kelas: <span class="font-semibold text-ink">{{ a.class_info.name }}</span></span>
                    </p>

                    <p v-if="a.activity.group_link" class="flex items-center gap-1.5 text-small text-ink-secondary">
                        <Users class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        <a :href="a.activity.group_link" class="font-semibold text-primary hover:underline" target="_blank" rel="noopener">
                            Tautan grup koordinasi
                        </a>
                    </p>

                    <p
                        v-if="a.revision_note"
                        class="rounded-input border border-warning/30 bg-tag-amber-bg px-3 py-2 text-small text-tag-amber-text"
                    >
                        Catatan revisi: {{ a.revision_note }}
                    </p>

                    <div class="mt-auto flex flex-wrap gap-2 pt-2">
                        <Link
                            v-if="a.status === 'draft' || a.status === 'needs_revision'"
                            :href="`/kegiatan/${a.activity.id}/daftar`"
                            :class="buttonVariants({ size: 'sm' })"
                        >
                            <ArrowRight class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Lanjutkan Pendaftaran
                        </Link>
                        <Link
                            v-if="['selected', 'confirmed', 'active_participant', 'passed'].includes(a.status)"
                            :href="`/pendaftaran/${a.id}/kartu`"
                            :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                        >
                            <IdCard class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Kartu Peserta
                        </Link>
                        <Link :href="`/pendaftaran/${a.id}`" :class="buttonVariants({ variant: 'secondary', size: 'sm' })">
                            <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Detail Kegiatan
                        </Link>
                    </div>
                </div>
            </Panel>
        </div>
    </div>
</template>
