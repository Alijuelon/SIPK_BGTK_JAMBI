<script setup lang="ts">
import { computed } from 'vue';
import TagChip, { type TagTone } from '@/components/TagChip.vue';
import { formatStatusLabel } from '@/lib/status';

const props = defineProps<{
    status?: string;
    label?: string;
    tone?: TagTone;
}>();

const toneMap: Record<string, TagTone> = {
    // Peserta
    draf: 'slate',
    diajukan: 'blue',
    'perlu revisi': 'amber',
    valid: 'green',
    ditolak: 'red',
    'calon peserta': 'blue',
    'calon peserta (ditetapkan)': 'blue',
    cadangan: 'amber',
    'konfirmasi hadir': 'blue',
    'peserta aktif': 'green',
    mundur: 'slate',
    diganti: 'slate',
    lulus: 'green',
    'tidak lulus': 'red',
    // Program
    'menunggu persetujuan': 'amber',
    dibuka: 'green',
    berjalan: 'blue',
    selesai: 'green',
    diarsipkan: 'slate',
    // Umum
    menunggu: 'amber',
    diproses: 'amber',
    manual: 'amber',
    cair: 'green',
    terhubung: 'green',
    gagal: 'red',
    dicabut: 'red',
    aktif: 'green',
    nonaktif: 'slate',
    'sedang diverifikasi': 'amber',
    'hadir': 'green',
    'tidak hadir': 'red',
    'disetujui pj': 'teal',
    notula: 'blue',
    'berita acara': 'teal',
    panitia: 'blue',
    narasumber: 'teal',
    spj: 'amber',
    'spj disahkan': 'green',
    'laporan akhir disahkan': 'green',
    selesai_kegiatan: 'green',
    ditutup: 'slate',
    closed: 'slate',
    graded: 'green',
    dinilai: 'green',
    'belum dinilai': 'amber',
    'menunggu verifikasi': 'amber',
    terverifikasi: 'green',
    'sk panitia': 'blue',
    'surat undangan': 'blue',
    kak: 'blue',
    tor: 'blue',
    'draf rab': 'amber',
    dokumentasi: 'blue',
    ruangan: 'blue',
    konsumsi: 'amber',
    'siap tte': 'amber',
    ditandatangani: 'green',
    upload: 'blue',
    'menunggu persetujuan kegiatan': 'amber',
    'uang harian': 'blue',
    'honor fasilitator': 'teal',
    transport: 'amber',
    akomodasi: 'blue',
    umum: 'slate',
};

const labelMap: Record<string, string> = {
    closed: 'Ditutup',
    graded: 'Dinilai',
    selesai_kegiatan: 'Selesai',
    ditutup: 'Ditutup',
};

const display = computed(() => {
    if (props.label) return props.label;
    const raw = props.status ?? '';
    const key = raw.trim().toLowerCase();
    return labelMap[key] ?? formatStatusLabel(raw);
});
const resolvedTone = computed<TagTone>(() => {
    if (props.tone) return props.tone;
    return toneMap[display.value.trim().toLowerCase()] ?? 'slate';
});
</script>

<template>
    <TagChip :tone="resolvedTone">{{ display }}</TagChip>
</template>
