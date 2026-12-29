<script setup lang="ts">
import Panel from '@/components/Panel.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import gsap from 'gsap';
import {
    ArrowRight,
    CalendarDays,
    CheckCircle2,
    ChevronDown,
    FileCheck2,
    GraduationCap,
    Layers3,
    LogIn,
    Mail,
    MapPin,
    Megaphone,
    Users,
} from '@lucide/vue';
import { login, register } from '@/routes';
import StatCard from '@/components/StatCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import TagChip from '@/components/TagChip.vue';
import EmptyState from '@/components/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useRoleNav } from '@/composables/useRoleNav';

type Program = {
    id: number;
    title: string;
    mode: string;
    date: string;
    quota: string;
    status: string;
};
type Announcement = { id: number; title: string; date: string };
const props = defineProps<{
    programs: Program[];
    stats: { label: string; value: string }[];
    announcements: Announcement[];
    steps: string[];
    faqs: { question: string; answer: string }[];
}>();
const page = usePage();
const { homeHref } = useRoleNav();
const isAuthenticated = computed(() => Boolean(page.props.auth?.user));
const certificateNumber = ref('');
const statIcons = [Layers3, Users, MapPin, GraduationCap];
let revealObserver: IntersectionObserver | undefined;

onMounted(() => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    revealObserver = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                gsap.fromTo(
                    entry.target,
                    { opacity: 0, y: 16 },
                    {
                        opacity: 1,
                        y: 0,
                        duration: 0.55,
                        ease: 'power2.out',
                        clearProps: 'transform,opacity',
                    },
                );
                revealObserver?.unobserve(entry.target);
            });
        },
        { threshold: 0.12 },
    );

    document
        .querySelectorAll<HTMLElement>('.public-reveal, [data-scroll-reveal]')
        .forEach((element) => {
            gsap.set(element, { clearProps: 'opacity,transform' });
            revealObserver?.observe(element);
        });
});

onBeforeUnmount(() => revealObserver?.disconnect());
</script>
<template>
    <Head title="Sistem Informasi Peningkatan Kompetensi GTK BGTK" />

    <div class="space-y-2 pb-6">
        <section
            class="grid items-center gap-8 py-8 sm:py-12 lg:grid-cols-[1.1fr_.9fr] lg:py-16"
        >
            <div class="min-w-0">
                <TagChip tone="blue">Platform kompetensi GTK BGTK</TagChip>
                <h1
                    class="text-page-title mt-5 max-w-3xl leading-[1.08] font-bold tracking-[-.04em] text-ink sm:text-6xl"
                >
                    Tumbuh bersama, berdampak untuk pendidikan.
                </h1>
                <p
                    class="text-body sm:text-card-title mt-4 max-w-xl leading-8 text-ink-secondary"
                >
                    Kelola program peningkatan kompetensi Guru dan Tenaga
                    Kependidikan secara terarah, transparan, dan terdokumentasi.
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <Button size="lg" as-child>
                        <Link :href="isAuthenticated ? homeHref : register()">
                            {{
                                isAuthenticated
                                    ? 'Buka dashboard'
                                    : 'Mulai pendaftaran'
                            }}
                            <ArrowRight class="size-4" />
                        </Link>
                    </Button>
                    <Button
                        v-if="!isAuthenticated"
                        variant="secondary"
                        size="lg"
                        as-child
                    >
                        <Link :href="login()"
                            ><LogIn
                                class="size-4"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />Masuk ke sistem</Link
                        >
                    </Button>
                </div>
            </div>

            <Panel class="min-w-0">
                <div class="card-surface">
                    <div class="soft-inner p-5 sm:p-6">
                        <p class="text-body font-semibold text-ink">
                            Satu alur peningkatan kompetensi
                        </p>
                        <p class="text-body mt-2 leading-6 text-ink-secondary">
                            Dari pendaftaran hingga sertifikat, semua tersimpan
                            dalam satu sistem.
                        </p>
                        <ul class="mt-3 space-y-3">
                            <li
                                v-for="(step, index) in steps"
                                :key="step"
                                class="item-surface text-body flex items-center gap-3 p-3 font-medium text-ink"
                            >
                                <span
                                    class="text-tag inline-flex size-6 shrink-0 items-center justify-center rounded-pill bg-tag-blue-bg text-tag-blue-text"
                                >
                                    {{ index + 1 }}
                                </span>
                                <span class="min-w-0">{{ step }}</span>
                                <CheckCircle2
                                    class="ml-auto size-4 shrink-0 text-primary"
                                />
                            </li>
                        </ul>
                    </div>
                </div>
            </Panel>
        </section>

        <section id="program" class="py-8 sm:py-12">
            <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-body font-semibold text-primary">
                        Program dibuka
                    </p>
                    <h2 class="text-page-title mt-1 font-bold text-ink">
                        Pilih program yang sesuai
                    </h2>
                </div>
                <Link
                    href="/program"
                    class="text-body inline-flex min-h-11 items-center gap-1 font-semibold text-primary hover:text-primary-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                >
                    Lihat semua <ArrowRight class="size-4" />
                </Link>
            </div>

            <div
                v-if="programs.length"
                class="divide-y divide-border border-y border-border"
            >
                <article
                    v-for="program in programs"
                    :key="program.id"
                    class="grid gap-3 py-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center sm:gap-6"
                >
                    <div class="min-w-0" data-scroll-reveal>
                        <div class="flex flex-wrap items-center gap-2">
                            <StatusPill :status="program.status" />
                            <span class="text-small text-ink-muted">{{
                                program.mode
                            }}</span>
                        </div>
                        <h3
                            class="text-card-title mt-2 break-words text-ink sm:text-lg"
                        >
                            {{ program.title }}
                        </h3>
                        <div
                            class="text-body mt-2 flex flex-wrap gap-x-4 gap-y-1 text-ink-secondary"
                        >
                            <span class="inline-flex items-center gap-1.5">
                                <CalendarDays
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {{ program.date }}
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <Users
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {{ program.quota }}
                            </span>
                        </div>
                    </div>
                    <Link
                        :href="`/program/${program.id}`"
                        class="text-body inline-flex min-h-11 items-center gap-2 font-semibold text-primary hover:text-primary-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary sm:justify-self-end"
                    >
                        Lihat program <ArrowRight class="size-4" />
                    </Link>
                </article>
            </div>
            <EmptyState
                v-else
                :icon="CalendarDays"
                title="Belum ada program yang dibuka saat ini."
            />
        </section>

        <section class="grid gap-3 py-6 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard
                v-for="(stat, index) in stats"
                :key="stat.label"
                :label="stat.label"
                :value="stat.value"
                :icon="statIcons[index]"
                data-scroll-reveal
            />
        </section>

        <section
            id="pengumuman"
            class="grid gap-5 py-8 sm:py-12 lg:grid-cols-[.8fr_1.2fr]"
        >
            <div>
                <p class="text-body font-semibold text-primary">
                    Tetap terinformasi
                </p>
                <h2 class="text-page-title mt-1 font-bold text-ink">
                    Pengumuman terbaru
                </h2>
                <p class="text-body mt-3 leading-6 text-ink-secondary">
                    Informasi terbaru seputar program dan pelaksanaan kegiatan.
                </p>
            </div>

            <div
                v-if="announcements.length"
                class="divide-y divide-border border-y border-border"
            >
                <article
                    v-for="item in announcements"
                    :key="item.id"
                    class="flex items-center justify-between gap-3 py-4"
                >
                    <Link
                        :href="`/pengumuman/${item.id}`"
                        class="block min-w-0 flex-1 rounded-inner focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                    >
                        <p class="font-semibold break-words text-ink">
                            {{ item.title }}
                        </p>
                        <p class="text-small mt-1 text-ink-muted">
                            {{ item.date }}
                        </p>
                    </Link>
                    <ArrowRight class="size-4 shrink-0 text-primary" />
                </article>
            </div>
            <EmptyState
                v-else
                :icon="Megaphone"
                title="Belum ada pengumuman."
            />
        </section>

        <section id="sertifikat" class="py-8">
            <Panel>
                <div
                    class="rounded-card bg-primary p-6 text-primary-foreground shadow-card sm:p-10"
                >
                    <div
                        class="grid items-center gap-8 lg:grid-cols-[1fr_auto]"
                    >
                        <div>
                            <FileCheck2 class="size-8" />
                            <h2 class="text-page-title mt-4 font-bold">
                                Cek keaslian sertifikat
                            </h2>
                            <p
                                class="text-body mt-2 max-w-lg leading-6 text-primary-foreground"
                            >
                                Masukkan nomor sertifikat untuk memeriksa status
                                dokumen.
                            </p>
                        </div>
                        <form
                            method="get"
                            action="/cek-sertifikat"
                            class="flex w-full max-w-md flex-col gap-2 sm:flex-row"
                        >
                            <Input
                                v-model="certificateNumber"
                                name="code"
                                required
                                aria-label="Nomor sertifikat"
                                placeholder="Nomor sertifikat"
                                class="min-w-0 border-0 bg-surface text-ink sm:flex-1"
                            />
                            <Button
                                type="submit"
                                variant="secondary"
                                class="font-bold text-primary"
                            >
                                Cek
                            </Button>
                        </form>
                    </div>
                </div>
            </Panel>
        </section>

        <section class="py-8 sm:py-10">
            <h2 class="text-page-title text-center font-bold text-ink">
                Pertanyaan umum
            </h2>
            <div class="mx-auto mt-3 max-w-3xl space-y-3">
                <details
                    v-for="faq in faqs"
                    :key="faq.question"
                    class="soft-inner group p-4"
                >
                    <summary
                        class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 font-semibold text-ink"
                    >
                        <span>{{ faq.question }}</span>
                        <ChevronDown
                            class="size-4 shrink-0 text-ink-muted transition-transform group-open:rotate-180 motion-reduce:transition-none"
                        />
                    </summary>
                    <p class="text-body mt-3 leading-6 text-ink-secondary">
                        {{ faq.answer }}
                    </p>
                </details>
            </div>
        </section>

        <section class="py-8 text-center sm:py-10">
            <h2 class="text-page-title font-bold text-ink">Butuh bantuan?</h2>
            <p class="text-body mt-2 text-ink-secondary">
                Hubungi tim BGTK untuk informasi program dan pendaftaran.
            </p>
            <p
                class="mt-4 flex flex-wrap items-center justify-center gap-1.5 font-semibold text-primary"
            >
                <Mail class="size-4" stroke-width="1.75" aria-hidden="true" />
                info@bgtk.kemdikdasmen.go.id · (061) 123-4567
            </p>
        </section>
    </div>
</template>
