<script setup lang="ts">
import Panel from '@/components/Panel.vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    BookOpen,
    CalendarDays,
    CalendarRange,
    ChartColumn,
    CheckCircle2,
    ClipboardCheck,
    ClipboardList,
    Clock,
    FileText,
    GraduationCap,
    MapPin,
    Paperclip,
    Target,
    UserPlus,
    Users,
} from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { index as programsIndex } from '@/routes/programs';
type Program = { id:number; title:string; description:string; type:string; mode:string; date:string; registration_period:string; deadline:string; location:string; quota:number; registered:number; status:string; target:string; requirements:string[]; attendance:string; passing_score:string };
const props = defineProps<{ program:Program }>(); const label = (s:string) => s === 'belum dibuka' ? 'Belum dibuka' : s === 'dibuka' ? 'Dibuka' : s === 'penuh' ? 'Penuh' : 'Ditutup'; const button = { dibuka:'Daftar', 'belum dibuka':'Belum dibuka', penuh:'Kuota penuh', ditutup:'Pendaftaran ditutup' }[props.program.status];
</script>
<template>
    <Head :title="program.title" />

    <div class="space-y-3">
        <Link
            :href="programsIndex()"
            class="inline-flex items-center gap-2 text-body font-semibold text-primary hover:text-primary-dark"
        >
            <ArrowLeft class="size-4" />Kembali ke program
        </Link>

        <PageHeader :title="program.title" :description="`${program.type} · ${program.mode}`" :icon="BookOpen">
            <StatusPill :status="label(program.status)" />
        </PageHeader>

        <div class="grid gap-3 lg:grid-cols-[1fr_320px]">
            <div class="min-w-0 space-y-3">
                <Panel>
                    <div class="card-surface">
                        <h2 class="flex items-center gap-2 text-card-title text-ink">
                            <FileText class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            Deskripsi
                        </h2>
                        <p class="mt-3 text-body leading-7 text-ink-secondary">{{ program.description }}</p>
                    </div>
                </Panel>

                <Panel>
                    <div class="card-surface">
                        <h2 class="flex items-center gap-2 text-card-title text-ink">
                            <ClipboardList class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            Informasi program
                        </h2>
                        <div class="mt-4 grid gap-3 sm:grid-cols-2">
                            <div class="soft-inner flex gap-3 p-4">
                                <CalendarDays class="size-5 shrink-0 text-primary" />
                                <div class="min-w-0">
                                    <p class="text-small text-ink-muted">Jadwal</p>
                                    <p class="mt-1 text-body font-semibold text-ink">{{ program.date }}</p>
                                </div>
                            </div>
                            <div class="soft-inner flex gap-3 p-4">
                                <MapPin class="size-5 shrink-0 text-primary" />
                                <div class="min-w-0">
                                    <p class="text-small text-ink-muted">Lokasi</p>
                                    <p class="mt-1 text-body font-semibold text-ink">{{ program.location }}</p>
                                </div>
                            </div>
                            <div class="soft-inner flex gap-3 p-4">
                                <CalendarRange class="size-5 shrink-0 text-primary" />
                                <div class="min-w-0">
                                    <p class="text-small text-ink-muted">Masa pendaftaran</p>
                                    <p class="mt-1 text-body font-semibold text-ink">{{ program.registration_period }}</p>
                                </div>
                            </div>
                            <div class="soft-inner flex gap-3 p-4">
                                <Users class="size-5 shrink-0 text-primary" />
                                <div class="min-w-0">
                                    <p class="text-small text-ink-muted">Kuota</p>
                                    <p class="mt-1 text-body font-semibold text-ink">
                                        {{ program.quota - program.registered }} tersisa dari {{ program.quota }}
                                    </p>
                                </div>
                            </div>
                            <div class="soft-inner flex gap-3 p-4 sm:col-span-2">
                                <Target class="size-5 shrink-0 text-primary" />
                                <div class="min-w-0">
                                    <p class="text-small text-ink-muted">Sasaran</p>
                                    <p class="mt-1 text-body font-semibold text-ink">{{ program.target }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </Panel>

                <Panel>
                    <div class="card-surface">
                        <h2 class="flex items-center gap-2 text-card-title text-ink">
                            <Paperclip class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            Berkas wajib
                        </h2>
                        <ul class="mt-4 space-y-2">
                            <li
                                v-for="item in program.requirements"
                                :key="item"
                                class="item-surface flex items-center gap-3 p-3 text-body text-ink"
                            >
                                <CheckCircle2 class="size-5 shrink-0 text-success" />
                                <span class="min-w-0">{{ item }}</span>
                            </li>
                        </ul>
                    </div>
                </Panel>
            </div>

            <aside class="min-w-0">
                <Panel class="lg:sticky lg:top-24">
                    <div class="card-surface">
                        <p class="flex items-center gap-2 text-body font-semibold text-ink">
                            <GraduationCap class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            Ketentuan kelulusan
                        </p>
                        <div class="soft-inner mt-4 space-y-2 p-3 text-body">
                            <div class="flex items-center justify-between gap-3">
                                <span class="inline-flex items-center gap-1.5 text-ink-secondary">
                                    <ClipboardCheck class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                    Minimal kehadiran
                                </span>
                                <strong class="text-ink tabular-nums">{{ program.attendance }}</strong>
                            </div>
                            <div class="flex items-center justify-between gap-3 border-t border-border pt-2">
                                <span class="inline-flex items-center gap-1.5 text-ink-secondary">
                                    <ChartColumn class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                    Nilai lulus
                                </span>
                                <strong class="text-ink tabular-nums">{{ program.passing_score }}</strong>
                            </div>
                        </div>

                        <Button v-if="program.status === 'dibuka'" class="mt-5 w-full" as-child>
                            <Link :href="`/kegiatan/${program.id}/daftar`">
                                <UserPlus class="size-4" stroke-width="1.75" aria-hidden="true" />
                                {{ button }}
                            </Link>
                        </Button>
                        <Button v-else variant="secondary" disabled class="mt-5 w-full cursor-not-allowed">
                            <UserPlus class="size-4" stroke-width="1.75" aria-hidden="true" />
                            {{ button }}
                        </Button>

                        <p class="mt-3 flex items-center justify-center gap-1.5 text-small text-ink-muted">
                            <Clock class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            Batas daftar: {{ program.deadline }}
                        </p>
                    </div>
                </Panel>
            </aside>
        </div>
    </div>
</template>
