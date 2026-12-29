<script setup lang="ts">
import DummyFillButton from '@/components/DummyFillButton.vue';
import Panel from '@/components/Panel.vue';
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { BookOpen, Eye, Layers3, MapPin, RefreshCw, Search, SlidersHorizontal, Users, Video, X } from '@lucide/vue';
import InputIcon from '@/components/InputIcon.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusPill from '@/components/StatusPill.vue';
import EmptyState from '@/components/EmptyState.vue';
import TagChip from '@/components/TagChip.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { show as programShow } from '@/routes/programs';
type Program = { id:string|number; title:string; type:string; mode:string; level:string; region:string; gtk_type:string; location:string; date:string; deadline:string; quota:number; registered:number; status:string };
const props = defineProps<{ programs:Program[]; filters:Record<string,string[]>; pagination:{page:number;total:number;per_page:number}; query:Record<string,string> }>();
const form = ref({ q: props.query.q ?? '', level: props.query.level ?? '', region: props.query.region ?? '', gtk_type: props.query.gtk_type ?? '', mode: props.query.mode ?? '' }); const open = ref(false); const loading = ref(false); const pages = () => Math.ceil(props.pagination.total / props.pagination.per_page);
const apply = (page = 1) => { loading.value = true; router.get('/program', { ...form.value, page }, { preserveState: true, onFinish: () => loading.value = false }); }; const reset = () => { form.value = { q:'', level:'', region:'', gtk_type:'', mode:'' }; apply(); };
const label = (s:string) => s === 'belum dibuka' ? 'Belum dibuka' : s === 'dibuka' ? 'Dibuka' : s === 'penuh' ? 'Penuh' : 'Ditutup';
const selectClass = 'h-11 w-full min-w-0 rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none transition-[border-color,box-shadow] focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';
</script>
<template>
    <Head title="Daftar Program" />

    <div class="space-y-3">
        <PageHeader title="Daftar Program" description="Temukan program peningkatan kompetensi GTK" :icon="BookOpen">
            <DummyFillButton scope="peserta" menu="program" label="Program" />
            <TagChip tone="slate">{{ pagination.total }} program</TagChip>
        </PageHeader>

        <Button variant="secondary" class="w-full md:hidden" @click="open = !open">
            <SlidersHorizontal class="size-4" />Filter
        </Button>

        <Panel v-show="open || true">
            <div class="card-surface">
                <div class="grid gap-3 md:grid-cols-[1.4fr_repeat(4,1fr)_auto]">
                    <label class="relative min-w-0">
                        <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-muted" />
                        <Input
                            v-model="form.q"
                            class="pl-9"
                            placeholder="Cari program..."
                            aria-label="Cari program"
                            @keyup.enter="apply()"
                        />
                    </label>
                    <InputIcon :icon="Layers3">
                        <select v-model="form.level" :class="selectClass" aria-label="Semua jenjang">
                            <option value="">Semua jenjang</option>
                            <option v-for="v in filters.levels" :key="v">{{ v }}</option>
                        </select>
                    </InputIcon>
                    <InputIcon :icon="MapPin">
                        <select v-model="form.region" :class="selectClass" aria-label="Semua wilayah">
                            <option value="">Semua wilayah</option>
                            <option v-for="v in filters.regions" :key="v">{{ v }}</option>
                        </select>
                    </InputIcon>
                    <InputIcon :icon="Users">
                        <select v-model="form.gtk_type" :class="selectClass" aria-label="Semua jenis GTK">
                            <option value="">Semua jenis GTK</option>
                            <option v-for="v in filters.gtk_types" :key="v">{{ v }}</option>
                        </select>
                    </InputIcon>
                    <InputIcon :icon="Video">
                        <select v-model="form.mode" :class="selectClass" aria-label="Semua mode">
                            <option value="">Semua mode</option>
                            <option v-for="v in filters.modes" :key="v">{{ v }}</option>
                        </select>
                    </InputIcon>
                    <div class="flex gap-2">
                        <Button type="button" class="flex-1 md:flex-none" @click="apply()">
                            <Search class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Cari
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            size="icon"
                            aria-label="Reset filter"
                            @click="reset"
                        >
                            <X class="size-4" />
                        </Button>
                    </div>
                </div>
            </div>
        </Panel>

        <Panel v-if="loading">
            <div class="card-surface py-12 text-center text-body text-ink-muted">Memuat program...</div>
        </Panel>

        <div v-else-if="programs.length" class="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
            <Panel v-for="program in programs" :key="program.id" class="h-full">
                <div class="card-surface flex h-full flex-col">
                    <div class="flex items-start justify-between gap-2">
                        <span class="min-w-0 text-small text-ink-muted">{{ program.type }} · {{ program.mode }}</span>
                        <StatusPill :status="label(program.status)" />
                    </div>
                    <h2 class="mt-3 text-card-title text-ink">{{ program.title }}</h2>
                    <p class="mt-2 text-body text-ink-secondary">{{ program.location }} · {{ program.date }}</p>
                    <p class="mt-1 text-body text-ink-secondary">Batas daftar: {{ program.deadline }}</p>
                    <p class="mt-3 text-body font-semibold text-ink">
                        Sisa kuota: <span class="tabular-nums">{{ program.quota - program.registered }}</span>
                    </p>
                    <div class="mt-auto pt-5">
                        <Button variant="secondary" class="w-full" as-child>
                            <Link :href="programShow(program.id)">
                                <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Lihat detail
                            </Link>
                        </Button>
                    </div>
                </div>
            </Panel>
        </div>

        <EmptyState
            v-else
            title="Program tidak ditemukan."
            description="Reset filter atau ubah pencarian."
            :icon="Search"
        >
            <Button variant="secondary" @click="reset">
                <RefreshCw class="size-4" stroke-width="1.75" aria-hidden="true" />
                Reset filter
            </Button>
        </EmptyState>

        <div v-if="pages() > 1" class="flex flex-wrap justify-center gap-2">
            <Button
                v-for="p in pages()"
                :key="p"
                type="button"
                size="sm"
                :variant="p === pagination.page ? 'default' : 'secondary'"
                class="min-w-10 rounded-pill tabular-nums"
                :aria-current="p === pagination.page ? 'page' : undefined"
                @click="apply(p)"
            >
                {{ p }}
            </Button>
        </div>
    </div>
</template>
