<script setup lang="ts">
import Panel from '@/components/Panel.vue';
import BackButton from '@/components/BackButton.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, CalendarDays, Copy, Download, Megaphone, Paperclip, Tag } from '@lucide/vue';
import { ref } from 'vue';
import { show as announcementShow } from '@/routes/announcements';
import TagChip from '@/components/TagChip.vue';
import { Button } from '@/components/ui/button';
type Item={id:number|string;title:string;category:string;date:string;content:string;attachments:{name:string;url:string}[]}; const props=defineProps<{announcement:Item;related:Item[]}>(); const copied=ref(false); const copyLink=async()=>{await navigator.clipboard.writeText(window.location.href);copied.value=true;setTimeout(()=>copied.value=false,1500);};
</script>
<template>
    <Head :title="announcement.title" />

    <div class="space-y-3">
        <BackButton href="/pengumuman" />

        <Panel>
            <div class="card-surface">
                <div class="flex flex-wrap items-center gap-2">
                    <TagChip tone="blue">
                        <Tag class="size-3.5" stroke-width="2" aria-hidden="true" />
                        {{ announcement.category }}
                    </TagChip>
                    <span class="inline-flex items-center gap-1.5 text-small text-ink-muted">
                        <CalendarDays class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        {{ announcement.date }}
                    </span>
                </div>
                <div class="mt-3 flex items-start gap-3">
                    <span
                        class="mt-0.5 inline-flex size-10 shrink-0 items-center justify-center rounded-pill bg-tag-blue-bg text-tag-blue-text"
                        aria-hidden="true"
                    >
                        <Megaphone class="size-5" stroke-width="1.75" />
                    </span>
                    <h1 class="text-page-title text-ink">{{ announcement.title }}</h1>
                </div>
                <div class="my-6 h-px bg-border" />
                <p class="whitespace-pre-line text-body leading-8 text-ink">{{ announcement.content }}</p>

                <div v-if="announcement.attachments.length" class="mt-8">
                    <h2 class="flex items-center gap-2 text-card-title text-ink">
                        <Paperclip class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        Lampiran
                    </h2>
                    <div class="mt-3 space-y-2">
                        <a
                            v-for="file in announcement.attachments"
                            :key="file.url"
                            :href="file.url"
                            download
                            class="item-surface flex items-center justify-between gap-3 p-3 text-body font-medium text-primary transition-colors hover:bg-surface-soft"
                        >
                            <span class="flex min-w-0 items-center gap-2">
                                <Paperclip class="size-4 shrink-0" />
                                <span class="truncate">{{ file.name }}</span>
                            </span>
                            <Download class="size-4 shrink-0" />
                        </a>
                    </div>
                </div>

                <Button variant="secondary" class="mt-8" @click="copyLink">
                    <Copy class="size-4" />{{ copied ? 'Tautan tersalin' : 'Salin tautan' }}
                </Button>
            </div>
        </Panel>

        <section v-if="related.length">
            <h2 class="mb-4 flex items-center gap-2 text-card-title font-bold text-ink">
                <Megaphone class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Pengumuman terkait
            </h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <Panel v-for="item in related" :key="item.id" class="h-full">
                    <div class="card-surface flex h-full flex-col">
                        <p class="text-small text-ink-muted">{{ item.date }}</p>
                        <h3 class="mt-2 text-card-title text-ink">{{ item.title }}</h3>
                        <Link
                            :href="announcementShow(item.id)"
                            class="mt-auto inline-flex items-center gap-1 pt-4 text-body font-semibold text-primary hover:text-primary-dark"
                        >
                            Baca <ArrowLeft class="size-4 rotate-180" />
                        </Link>
                    </div>
                </Panel>
            </div>
        </section>
    </div>
</template>
