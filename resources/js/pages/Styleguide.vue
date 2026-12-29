<script setup lang="ts">
import {
    CalendarDays,
    CircleAlert,
    CircleCheck,
    ClipboardCheck,
    Clock,
    Download,
    FileText,
    GraduationCap,
    Inbox,
    Layers3,
    Loader2,
    Lock,
    MessageSquareText,
    MousePointerClick,
    Palette,
    Plus,
    Save,
    Search,
    ShieldCheck,
    Table2,
    Tags,
    TextCursorInput,
    Trash2,
    Type,
    Users,
    UsersRound,
    X,
} from '@lucide/vue';
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import AlertError from '@/components/AlertError.vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, {
    type DataTableColumn,
    type DataTableRow,
} from '@/components/DataTable.vue';
import Drawer from '@/components/Drawer.vue';
import EmptyState from '@/components/EmptyState.vue';
import FileUpload from '@/components/FileUpload.vue';
import FilterPanel from '@/components/FilterPanel.vue';
import FormField from '@/components/FormField.vue';
import MemberRow from '@/components/MemberRow.vue';
import MessageCard from '@/components/MessageCard.vue';
import Modal from '@/components/Modal.vue';
import MultiSelect from '@/components/MultiSelect.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import ProgressBar from '@/components/ProgressBar.vue';
import RangeSlider from '@/components/RangeSlider.vue';
import StatCard from '@/components/StatCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import Stepper from '@/components/Stepper.vue';
import TagChip from '@/components/TagChip.vue';
import TaskCard from '@/components/TaskCard.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';

const primaryButton = ref(false);
const secondaryButton = ref(false);
const inputValue = ref('');
const focusInput = ref('');
const errorInput = ref('Nama kegiatan belum diisi');
const selectValue = ref('panitia');
const multiValue = ref<string[]>(['pembelajaran', 'tugas']);
const checked = ref(true);
const sliderValue = ref<number[]>([20, 80]);
const modalOpen = ref(false);
const drawerOpen = ref(false);
const memberRole = ref('panitia');
const filterOpen = ref(false);

const multiOptions = [
    { label: 'Pembelajaran', value: 'pembelajaran' },
    { label: 'Tugas', value: 'tugas' },
    { label: 'Survei', value: 'survei' },
    { label: 'RTL', value: 'rtl' },
];

const roleOptions = [
    { label: 'Panitia Kegiatan', value: 'panitia' },
    { label: 'Fasilitator', value: 'fasilitator' },
    { label: 'Peserta GTK', value: 'peserta' },
];

const columns: DataTableColumn[] = [
    { key: 'program', label: 'Program' },
    { key: 'participants', label: 'Peserta' },
    { key: 'status', label: 'Status' },
    { key: 'date', label: 'Tanggal' },
];

const rows: DataTableRow[] = Array.from({ length: 12 }, (_, index) => ({
    id: index + 1,
    program: `Pelatihan Pembelajaran Mendalam ${index + 1}`,
    participants: 24 + index * 2,
    status: index % 3 === 0 ? 'Peserta Aktif' : index % 3 === 1 ? 'Menunggu' : 'Lulus',
    date: `${String(index + 1).padStart(2, '0')}/01/2026`,
}));

const statusLabels = [
    'Draf',
    'Diajukan',
    'Perlu Revisi',
    'Valid',
    'Ditolak',
    'Calon Peserta',
    'Cadangan',
    'Konfirmasi Hadir',
    'Peserta Aktif',
    'Mundur',
    'Diganti',
    'Lulus',
    'Tidak Lulus',
    'Menunggu Persetujuan',
    'Dibuka',
    'Berjalan',
    'Selesai',
    'Diarsipkan',
];
</script>

<template>
    <Head title="Styleguide" />
    <div class="space-y-3">
        <PageHeader
            title="Styleguide"
            description="Komponen visual SIPK BGTK sesuai DESIGN.md — semua state"
            :icon="Palette"
        >
            <Button><Plus class="size-4" stroke-width="1.75" aria-hidden="true" />Tombol utama</Button>
        </PageHeader>

        <!-- StatCard -->
        <section class="space-y-3">
            <h2 class="text-card-title text-ink">StatCard</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard
                    label="Program berjalan"
                    :value="12"
                    detail="Bulan ini"
                    :trend="{ direction: 'up', label: '12%' }"
                    :icon="CalendarDays"
                />
                <StatCard
                    label="Peserta aktif"
                    :value="1248"
                    detail="+12% dari bulan lalu"
                    :trend="{ direction: 'up', label: 'Naik' }"
                    :icon="Users"
                />
                <StatCard
                    label="Kelulusan"
                    value="94%"
                    detail="Target tercapai"
                    :trend="{ direction: 'down', label: '3%' }"
                    :icon="GraduationCap"
                />
                <StatCard label="Menunggu verifikasi" :value="36" detail="Perlu ditinjau" :icon="ShieldCheck" />
            </div>
        </section>

        <!-- Tag & StatusPill -->
        <section class="grid gap-3 lg:grid-cols-2">
            <Panel>
                <div class="card-surface">
                    <CardHeader
                        title="TagChip"
                        subtitle="Tujuh tone pastel dan varian removable"
                        more
                        :icon="Tags"
                    />

                    <div class="flex flex-wrap items-center gap-2">
                        <TagChip tone="blue">Pembelajaran</TagChip>
                        <TagChip tone="teal">Fasilitator</TagChip>
                        <TagChip tone="amber">Menunggu</TagChip>
                        <TagChip tone="rose">Khusus</TagChip>
                        <TagChip tone="green">Lulus</TagChip>
                        <TagChip>Netral</TagChip>
                        <TagChip tone="red">Ditolak</TagChip>
                        <TagChip removable>Removable</TagChip>
                    </div>
                </div>
            </Panel>

            <Panel>
                <div class="card-surface">
                    <CardHeader
                        title="StatusPill"
                        subtitle="Status peserta dan program, selalu berlabel"
                        :icon="CircleCheck"
                    />
                    <div class="flex flex-wrap items-center gap-2">
                        <StatusPill
                            v-for="status in statusLabels"
                            :key="status"
                            :status="status"
                        />
                    </div>
                </div>
            </Panel>
        </section>

        <!-- Button -->
        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="Button"
                    subtitle="Primary, secondary, icon, destructive, lebar penuh dengan plus"
                    :icon="MousePointerClick"
                />

                <div class="space-y-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <Button>
                            <Plus class="size-4" stroke-width="2" />
                            Tambah data
                        </Button>
                        <Button variant="secondary">Secondary</Button>
                        <Button variant="outline">Outline</Button>
                        <Button variant="destructive"><Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />Hapus</Button>
                        <Button variant="ghost">Ghost</Button>
                        <Button variant="link">Tautan</Button>
                        <Button variant="icon" size="icon" aria-label="Lihat detail">
                            <Search class="size-4" stroke-width="1.75" />
                        </Button>
                    </div>

                    <div class="flex flex-wrap items-end gap-2">
                        <Button size="sm">Kecil</Button>
                        <Button>Default</Button>
                        <Button size="lg">Besar</Button>
                        <Button disabled>Nonaktif</Button>
                        <Button disabled>
                            <Loader2 class="size-4 animate-spin" />
                            Memuat
                        </Button>
                        <Button class="bg-primary-dark">Hover</Button>
                        <Button class="ring-2 ring-primary/35">Fokus</Button>
                    </div>

                    <div class="max-w-xs">
                        <Button variant="full">
                            <Plus class="size-4" stroke-width="2" />
                            Tambah kegiatan
                        </Button>
                    </div>
                </div>
            </div>
        </Panel>

        <!-- Input & field -->
        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="Input, Select, MultiSelect, Checkbox, RangeSlider"
                    subtitle="State default, fokus, galat, nonaktif"
                    :icon="TextCursorInput"
                />

                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <FormField label="Nama program" for-id="sg-name" hint="Tampil di halaman publik">
                        <Input id="sg-name" v-model="inputValue" placeholder="Contoh: Kelas Digital GTK" :icon="Type" />
                    </FormField>

                    <FormField label="Sedang fokus" for-id="sg-focus">
                        <Input
                            id="sg-focus"
                            v-model="focusInput"
                            class="border-primary ring-2 ring-primary/35"
                            placeholder="Fokus"
                            :icon="TextCursorInput"
                        />
                    </FormField>

                    <FormField
                        label="Nama kegiatan"
                        for-id="sg-error"
                        :error="errorInput"
                    >
                        <Input
                            id="sg-error"
                            aria-invalid="true"
                            placeholder="Isi nama kegiatan"
                            :icon="CircleAlert"
                        />
                    </FormField>

                    <FormField label="Nonaktif" for-id="sg-disabled">
                        <Input id="sg-disabled" disabled value="Tidak dapat diubah" :icon="Lock" />
                    </FormField>

                    <FormField label="Kategori" for-id="sg-select">
                        <Select v-model="selectValue">
                            <SelectTrigger id="sg-select" class="w-full">
                                <SelectValue placeholder="Pilih kategori" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="panitia">Panitia Kegiatan</SelectItem>
                                <SelectItem value="fasilitator">Fasilitator</SelectItem>
                                <SelectItem value="peserta">Peserta GTK</SelectItem>
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField label="Pencarian" for-id="sg-search">
                        <div class="relative">
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-muted"
                                stroke-width="1.75"
                            />
                            <Input
                                id="sg-search"
                                type="search"
                                class="pl-9"
                                placeholder="Cari peserta..."
                            />
                        </div>
                    </FormField>

                    <FormField label="Catatan" for-id="sg-note">
                        <Textarea id="sg-note" placeholder="Tulis catatan..." />
                    </FormField>

                    <MultiSelect
                        v-model="multiValue"
                        :options="multiOptions"
                        label="Lingkup pembelajaran"
                        hint="Pilihan tampil sebagai chip removable"
                    />

                    <RangeSlider
                        v-model="sliderValue"
                        label="Rentang nilai"
                        hint="Nilai 0 sampai 100"
                    />

                    <div class="space-y-3">
                        <label class="flex min-h-11 items-center gap-2 text-body font-semibold text-ink">
                            <Checkbox v-model="checked" aria-label="Centang contoh" />
                            Checkbox tercentang
                        </label>
                        <label class="flex min-h-11 items-center gap-2 text-body font-semibold text-ink">
                            <Checkbox aria-label="Centang nonaktif" disabled />
                            Checkbox nonaktif
                        </label>
                        <div class="pt-2">
                            <ProgressBar :value="72" label="Progres pengisian" />
                        </div>
                    </div>
                </div>
            </div>
        </Panel>

        <!-- FilterPanel -->
        <FilterPanel
            title="Filter Panel"
            subtitle="Seksi berlabel dan footer Reset / Terapkan"
            :open="filterOpen"
            @reset="filterOpen = false"
        >
            <FormField label="Status" for-id="sg-filter-status">
                <Select v-model="selectValue">
                    <SelectTrigger id="sg-filter-status" class="w-full">
                        <SelectValue placeholder="Semua status" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="panitia">Aktif</SelectItem>
                        <SelectItem value="fasilitator">Selesai</SelectItem>
                        <SelectItem value="peserta">Draft</SelectItem>
                    </SelectContent>
                </Select>
            </FormField>
            <FormField label="Cari" for-id="sg-filter-search">
                <Input id="sg-filter-search" placeholder="Nama kegiatan" :icon="Search" />
            </FormField>
            <FormField label="Tanggal" for-id="sg-filter-date">
                <Input id="sg-filter-date" type="date" :icon="CalendarDays" />
            </FormField>
        </FilterPanel>

        <!-- DataTable -->
        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="DataTable"
                    subtitle="Toolbar, sort, checkbox, paginasi, dan kartu di mobile"
                    more
                    :icon="Table2"
                >
                    <template #actions>
                        <Button variant="secondary" size="sm">
                            <Plus class="size-4" />
                            Tambah
                        </Button>
                    </template>
                </CardHeader>

                <DataTable
                    :columns="columns"
                    :rows="rows"
                    :page-size="5"
                    selectable
                    search-placeholder="Cari program..."
                >
                    <template #toolbar>
                        <Select v-model="selectValue">
                            <SelectTrigger class="w-full sm:w-44" aria-label="Filter status">
                                <SelectValue placeholder="Semua status" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="panitia">Semua status</SelectItem>
                                <SelectItem value="fasilitator">Aktif</SelectItem>
                                <SelectItem value="peserta">Selesai</SelectItem>
                            </SelectContent>
                        </Select>
                    </template>
                    <template #cell-status="{ row }">
                        <StatusPill :status="String(row.status)" />
                    </template>
                </DataTable>
            </div>
        </Panel>

        <!-- TaskCard & MemberRow -->
        <section class="grid gap-3 lg:grid-cols-2">
            <Panel>
                <div class="card-surface">
                    <CardHeader title="TaskCard" subtitle="Kartu tugas/kegiatan di dalam card" :icon="ClipboardCheck" />
                    <div class="space-y-3">
                        <TaskCard
                            title="Rancangan Modul Ajar"
                            description="Susun modul ajar berdiferensiasi untuk kelas yang Anda ampu, lalu unggah dalam format PDF."
                            :tags="[
                                { label: 'Tugas', tone: 'blue' },
                                { label: 'Wajib', tone: 'amber' },
                            ]"
                            :members="[
                                { name: 'Ayu Lestari' },
                                { name: 'Budi Santoso' },
                            ]"
                            :counters="[
                                { icon: Users, label: '32 peserta' },
                                { icon: Clock, label: '5 hari lagi' },
                            ]"
                            time-left="Tenggat 28/12/2026"
                        >
                            <div class="flex flex-wrap gap-2">
                                <Button size="sm">Buka tugas</Button>
                                <Button size="sm" variant="secondary"><Download class="size-4" stroke-width="1.75" aria-hidden="true" />Unduh panduan</Button>
                            </div>
                        </TaskCard>

                        <TaskCard
                            title="Survei Kepuasan Peserta"
                            description="Isi survei anonim satu kali untuk menilai pelaksanaan kegiatan."
                            :tags="[{ label: 'Survei', tone: 'teal' }]"
                            :counters="[{ icon: FileText, label: '8 pertanyaan' }]"
                        />
                    </div>
                </div>
            </Panel>

            <Panel>
                <div class="card-surface">
                    <CardHeader
                        title="MemberRow"
                        subtitle="Avatar 32px, nama/email, dropdown peran ringkas"
                        more
                        :icon="UsersRound"
                    />
                    <div class="space-y-2">
                        <MemberRow
                            v-model="memberRole"
                            name="Rina Kusuma"
                            email="rina@sekolah.example"
                            :roles="roleOptions"
                        />
                        <MemberRow
                            name="Ahmad Fauzi"
                            email="ahmad@sekolah.example"
                            :roles="roleOptions"
                            model-value="fasilitator"
                        />
                        <MemberRow
                            name="Siti Aminah"
                            email="siti@sekolah.example"
                            role-label="Peserta GTK"
                            :roles="roleOptions"
                            model-value="peserta"
                        />
                    </div>

                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <Avatar class="size-8">
                            <AvatarFallback class="text-tag font-semibold">AL</AvatarFallback>
                        </Avatar>
                        <Avatar class="size-10">
                            <AvatarFallback class="text-small font-semibold">BS</AvatarFallback>
                        </Avatar>
                    </div>
                </div>
            </Panel>
        </section>

        <!-- Message, Skeleton, Empty -->
        <section class="grid gap-3 lg:grid-cols-3">
            <Panel>
                <div class="card-surface">
                    <CardHeader title="MessageCard" subtitle="Gradien putih ke surface-soft, radius 16px" :icon="MessageSquareText" />
                    <MessageCard title="Ringkasan kegiatan">
                        <p class="text-body text-ink-secondary">
                            Kegiatan akan berlangsung 12 Januari 2026 di BGTK dan daring. Peserta wajib
                            hadir minimal 80%.
                        </p>
                    </MessageCard>
                </div>
            </Panel>

            <Panel>
                <div class="card-surface">
                    <CardHeader title="Skeleton" subtitle="Shimmer lembut di surface-soft" :icon="Loader2" />
                    <div class="space-y-3">
                        <div class="flex items-center gap-3">
                            <Skeleton class="size-8 rounded-pill" />
                            <div class="flex-1 space-y-2">
                                <Skeleton class="h-3 w-1/2" />
                                <Skeleton class="h-3 w-1/3" />
                            </div>
                        </div>
                        <Skeleton class="h-20 w-full" />
                        <Skeleton class="h-3 w-2/3" />
                    </div>
                </div>
            </Panel>

            <Panel>
                <div class="card-surface">
                    <CardHeader title="EmptyState" subtitle="Ikon, teks pendek, satu aksi" :icon="Inbox" />
                    <EmptyState
                        bare
                        :icon="FileText"
                        title="Belum ada data"
                        description="Data contoh akan tampil di sini setelah tersedia."
                    >
                        <Button size="sm">
                            <Plus class="size-4" />
                            Tambah data
                        </Button>
                    </EmptyState>
                </div>
            </Panel>
        </section>

        <!-- Tooltip, Modal, Drawer, Stepper, FileUpload, Alert -->
        <section class="grid gap-3 lg:grid-cols-2">
            <Panel>
                <div class="card-surface">
                    <CardHeader title="Modal, Drawer, Tooltip" subtitle="Berbingkai Panel di dalam Card" :icon="Layers3" />
                    <div class="flex flex-wrap items-center gap-2">
                        <Button variant="secondary" @click="modalOpen = true">Buka Modal</Button>
                        <Button variant="secondary" @click="drawerOpen = true">Buka Drawer</Button>
                        <TooltipProvider>
                            <Tooltip>
                                <TooltipTrigger as-child>
                                    <Button variant="icon" size="icon" aria-label="Info peserta">
                                        <Users class="size-4" stroke-width="1.75" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>Lihat daftar peserta</TooltipContent>
                            </Tooltip>
                        </TooltipProvider>
                    </div>

                    <div class="mt-5 space-y-3">
                        <Stepper :steps="['Data diri', 'Berkas', 'Ajukan']" :current="1" />
                        <FileUpload label="Unggah surat tugas" accept=".pdf,.jpg,.png" />
                    </div>

                    <div class="mt-4">
                        <AlertError
                            title="Periksa kembali data"
                            :errors="['Email wajib diisi.', 'NIK harus 16 digit.']"
                        />
                    </div>

                    <div class="mt-4">
                        <EmptyState
                            bare
                            :icon="Inbox"
                            title="Tidak ada notifikasi"
                            description="Notifikasi baru akan muncul di sini."
                        />
                    </div>
                </div>
            </Panel>
        </section>

        <Modal
            v-model:open="modalOpen"
            title="Konfirmasi simpan"
            description="Modal memakai Panel sebagai bingkai dan Card sebagai isi."
        >
            <p class="text-body text-ink-secondary">
                Perubahan akan disimpan dan tercatat di audit log.
            </p>
            <template #footer>
                <Button variant="secondary" @click="modalOpen = false"><X class="size-4" stroke-width="1.75" aria-hidden="true" />Batal</Button>
                <Button @click="modalOpen = false"><Save class="size-4" stroke-width="1.75" aria-hidden="true" />Simpan</Button>
            </template>
        </Modal>

        <Drawer
            v-model:open="drawerOpen"
            title="Menu lainnya"
            description="Drawer dari sisi kanan dengan bingkai Panel."
        >
            <div class="space-y-2">
                <p class="text-body text-ink-secondary">
                    Berisi menu lengkap untuk navigasi mobile.
                </p>
                <div class="flex flex-wrap gap-2">
                    <TagChip tone="blue">Beranda</TagChip>
                    <TagChip tone="blue">Kegiatan</TagChip>
                    <TagChip tone="slate">Segera</TagChip>
                </div>
            </div>
        </Drawer>
    </div>
</template>
