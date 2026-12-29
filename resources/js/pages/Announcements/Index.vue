<script setup lang="ts">
import Panel from '@/components/Panel.vue';
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowRight, CalendarDays, Megaphone, Pin, Search, Tag, X } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import InputIcon from '@/components/InputIcon.vue';
import TagChip from '@/components/TagChip.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { show as announcementShow } from '@/routes/announcements';
type Announcement = { id:number|string; title:string; category:string; date:string; summary:string; pinned:boolean };
const props = defineProps<{ announcements:Announcement[]; categories:string[]; pagination:{page:number;total:number;per_page:number}; query:Record<string,string> }>(); const goToPage = (page:number) => apply(page); const applySearch = () => apply(1); const form = ref({ q:props.query.q ?? '', category:props.query.category ?? '' }); const loading = ref(false); const pages = () => Math.ceil(props.pagination.total / props.pagination.per_page); const apply = (page=1) => { loading.value=true; router.get('/pengumuman', {...form.value, page}, { preserveState:true, onFinish:()=>loading.value=false }); }; const reset=()=>{form.value={q:'',category:''};apply();};
const selectClass = 'h-11 w-full min-w-0 rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none transition-[border-color,box-shadow] focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';
</script>
<template>
    <Head title="Pengumuman" />

    <div class="space-y-3">
        <PageHeader title="Pengumuman" :icon="Megaphone" description="Informasi terbaru seputar program dan kegiatan BGTK">
            <TagChip tone="slate">
                <Megaphone class="size-3.5" stroke-width="2" aria-hidden="true" />
                {{ pagination.total }} pengumuman
            </TagChip>
        </PageHeader>

        <Panel>
            <div class="card-surface">
                <div class="grid gap-3 sm:grid-cols-[1fr_220px_auto]">
                    <label class="relative min-w-0">
                        <Search class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-muted" />
                        <Input
                            v-model="form.q"
                            class="pl-9"
                            placeholder="Cari pengumuman..."
                            aria-label="Cari pengumuman"
                            @keyup.enter="apply()"
                        />
                    </label>
                    <InputIcon :icon="Tag">
                        <select v-model="form.category" :class="selectClass" aria-label="Semua kategori">
                            <option value="">Semua kategori</option>
                            <option v-for="item in categories" :key="item">{{ item }}</option>
                        </select>
                    </InputIcon>
                    <div class="flex gap-2">
                        <Button type="button" class="flex-1 sm:flex-none" @click="applySearch">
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
            <div class="card-surface py-12 text-center text-body text-ink-muted">Memuat pengumuman...</div>
        </Panel>

        <div v-else-if="announcements.length" class="grid gap-3 md:grid-cols-2">
            <Panel
                v-for="item in announcements"
                :key="item.id"
                class="h-full"
                :class="item.pinned ? 'ring-2 ring-primary/25' : ''"
            >
                <div class="card-surface flex h-full flex-col">
                    <div v-if="item.pinned" class="mb-3">
                        <TagChip tone="blue">
                            <Pin class="size-3.5" stroke-width="2" aria-hidden="true" />
                            Disematkan
                        </TagChip>
                    </div>
                    <p class="inline-flex items-center gap-1.5 text-small font-semibold text-primary">
                        <Tag class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        {{ item.category }}
                        <span aria-hidden="true">·</span>
                        <CalendarDays class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        {{ item.date }}
                    </p>
                    <h2 class="mt-2 text-card-title text-ink">{{ item.title }}</h2>
                    <p class="mt-2 text-body leading-6 text-ink-secondary">{{ item.summary }}</p>
                    <div class="mt-auto pt-5">
                        <Button variant="secondary" class="w-full" as-child>
                            <Link :href="announcementShow(item.id)">
                                Baca selengkapnya
                                <ArrowRight class="size-4" />
                            </Link>
                        </Button>
                    </div>
                </div>
            </Panel>
        </div>

        <EmptyState
            v-else
            :icon="Megaphone"
            title="Pengumuman tidak ditemukan."
            description="Reset filter atau ubah pencarian."
        >
            <Button variant="secondary" @click="reset">Reset filter</Button>
        </EmptyState>

        <div v-if="pages() > 1" class="flex flex-wrap justify-center gap-2">
            <Button
                v-for="page in pages()"
                :key="page"
                type="button"
                size="sm"
                :variant="page === pagination.page ? 'default' : 'secondary'"
                class="min-w-10 rounded-pill tabular-nums"
                :aria-current="page === pagination.page ? 'page' : undefined"
                @click="goToPage(page)"
            >
                {{ page }}
            </Button>
        </div>
    </div>
</template>
