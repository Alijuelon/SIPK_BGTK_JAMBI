<script setup lang="ts">
import { Head, Form } from '@inertiajs/vue3';
import { Briefcase, GraduationCap, Hash, IdCard, MapPin, Pencil, ScanSearch, School, Search, UserRound } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import TagChip from '@/components/TagChip.vue';
type Result={state:string;name?:string;school?:string;level?:string;region?:string;gtk_type?:string;reason?:string}; defineProps<{attemptsLeft:number;result?:Result}>(); const type=ref('nuptk');
defineOptions({layout:{title:'Cek GTK',description:'Periksa kesesuaian data GTK melalui layanan Dapodik'}});
</script>
<template>
    <Head title="Cek GTK" />

    <div class="mx-auto w-full max-w-3xl space-y-3">
        <PageHeader title="Cek GTK" description="Periksa kesesuaian data GTK melalui layanan Dapodik" :icon="ScanSearch" />

        <Panel>
            <div class="card-surface space-y-3">
                <div class="grid grid-cols-2 gap-1 rounded-pill bg-surface-soft p-1" role="tablist" aria-label="Jenis identitas">
                    <button
                        v-for="item in ['nuptk','nik']"
                        :key="item"
                        type="button"
                        role="tab"
                        :aria-selected="type === item"
                        class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-pill px-4 text-body font-semibold transition-colors"
                        :class="
                            type === item
                                ? 'bg-primary text-primary-foreground shadow-item'
                                : 'text-ink-secondary hover:text-ink'
                        "
                        @click="type = item"
                    >
                        <component :is="item === 'nuptk' ? IdCard : Hash" class="size-4" stroke-width="1.75" aria-hidden="true" />
                        {{ item.toUpperCase() }}
                    </button>
                </div>

                <Form method="post" action="/cek-gtk" class="space-y-3" v-slot="{ errors, processing }">
                    <input type="hidden" name="type" :value="type" />
                    <div class="grid gap-2">
                        <Label for="identity">{{ type.toUpperCase() }} (16 digit)</Label>
                        <Input
                            id="identity"
                            name="identity"
                            inputmode="numeric"
                            maxlength="16"
                            pattern="[0-9]{16}"
                            required
                            placeholder="Masukkan 16 digit"
                            class="tabular-nums"
                            :icon="type === 'nuptk' ? IdCard : Hash"
                        />
                        <InputError :message="errors.identity" />
                    </div>
                    <p class="text-body text-ink-muted">
                        Sisa percobaan: <strong class="text-ink tabular-nums">{{ attemptsLeft }}</strong>
                    </p>
                    <Button class="w-full" :disabled="processing || attemptsLeft === 0">
                        <Search class="size-4" stroke-width="1.75" aria-hidden="true" />
                        {{ processing ? 'Memeriksa...' : 'Periksa' }}
                    </Button>
                </Form>

                <div v-if="result" class="soft-inner p-4">
                    <TagChip
                        :tone="
                            result.state === 'eligible'
                                ? 'green'
                                : result.state === 'ineligible'
                                  ? 'amber'
                                  : result.state === 'blocked'
                                    ? 'red'
                                    : 'blue'
                        "
                    >
                        {{
                            result.state === 'eligible'
                                ? 'Memenuhi sasaran'
                                : result.state === 'ineligible'
                                  ? 'Tidak memenuhi sasaran'
                                  : result.state === 'outage'
                                    ? 'Layanan Dapodik gangguan'
                                    : result.state === 'blocked'
                                      ? 'Diblokir sementara'
                                      : 'Tidak ditemukan'
                        }}
                    </TagChip>
                    <p v-if="result.reason" class="mt-3 text-body text-ink-secondary">{{ result.reason }}</p>
                    <dl v-if="result.state === 'eligible'" class="mt-3 grid gap-2 text-body sm:grid-cols-2">
                        <div class="item-surface p-3">
                            <dt class="flex items-center gap-1.5 text-small text-ink-muted"><UserRound class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />Nama</dt>
                            <dd class="mt-1 font-semibold text-ink">{{ result.name }}</dd>
                        </div>
                        <div class="item-surface p-3">
                            <dt class="flex items-center gap-1.5 text-small text-ink-muted"><School class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />Sekolah</dt>
                            <dd class="mt-1 font-semibold text-ink">{{ result.school }}</dd>
                        </div>
                        <div class="item-surface p-3">
                            <dt class="flex items-center gap-1.5 text-small text-ink-muted"><GraduationCap class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />Jenjang</dt>
                            <dd class="mt-1 font-semibold text-ink">{{ result.level }}</dd>
                        </div>
                        <div class="item-surface p-3">
                            <dt class="flex items-center gap-1.5 text-small text-ink-muted"><MapPin class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />Wilayah</dt>
                            <dd class="mt-1 font-semibold text-ink">{{ result.region }}</dd>
                        </div>
                        <div class="item-surface p-3 sm:col-span-2">
                            <dt class="flex items-center gap-1.5 text-small text-ink-muted"><Briefcase class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />Jenis GTK</dt>
                            <dd class="mt-1 font-semibold text-ink">{{ result.gtk_type }}</dd>
                        </div>
                    </dl>
                    <Button
                        v-if="['not_found','outage'].includes(result.state)"
                        variant="secondary"
                        class="mt-4"
                        as-child
                    >
                        <a href="/settings/profile"><Pencil class="size-4" stroke-width="1.75" aria-hidden="true" />Isi data manual</a>
                    </Button>
                </div>
            </div>
        </Panel>
    </div>
</template>
