import {
    Award,
    BookOpen,
    CircleHelp,
    ChartColumn,
    ClipboardCheck,
    FileCheck2,
    FileText,
    Home,
    Layers3,
    Settings2,
    ShieldCheck,
    UserRound,
    Users,
    WalletCards,
} from '@lucide/vue';
import type { Component } from 'vue';

export type MenuItem = {
    label: string;
    href?: string;
    icon: Component;
    soon?: boolean;
    badge?: number;
    action?: 'help';
};

export type MenuGroup = {
    label: string;
    items: MenuItem[];
};

export const panitiaPositions = ['pj', 'ketua', 'anggota', 'keuangan'] as const;

export const panitiaPositionLabels: Record<string, string> = {
    pj: 'Penanggung Jawab',
    ketua: 'Ketua',
    anggota: 'Anggota',
    keuangan: 'Keuangan',
};

const beranda: Record<string, string> = {
    peserta: '/dashboard',
    panitia: '/panitia',
    'panitia:pj': '/panitia',
    'panitia:ketua': '/panitia',
    'panitia:anggota': '/panitia',
    'panitia:keuangan': '/panitia',
    fasilitator: '/fasilitator',
    pimpinan: '/pimpinan',
    admin_bgtk: '/admin-bgtk',
    super_admin: '/super-admin',
};

const panitiaMenuItems: MenuItem[] = [
    { label: 'Kegiatan', href: '/panitia/kegiatan', icon: Layers3 },
    { label: 'Riwayat Kegiatan', href: '/panitia/riwayat', icon: FileCheck2 },
];

const roleItems: Record<string, MenuItem[]> = {
    fasilitator: [
        { label: 'Kelas & Kegiatan', href: '/fasilitator/kelas', icon: Layers3 },
        { label: 'Riwayat Mengajar', href: '/fasilitator/riwayat', icon: FileCheck2 },
        { label: 'Biodata & Data Penerima', href: '/fasilitator/pembayaran', icon: WalletCards },
    ],
    peserta: [
        { label: 'Program', href: '/program', icon: BookOpen },
        { label: 'Kegiatan Saya', href: '/kegiatan-saya', icon: Layers3 },
        { label: 'Surat & SPD', href: '/surat-saya', icon: FileText },
        { label: 'Sertifikat', href: '/sertifikat-saya', icon: Award },
    ],
    panitia: panitiaMenuItems,
    'panitia:pj': [],
    'panitia:ketua': panitiaMenuItems,
    'panitia:anggota': panitiaMenuItems,
    'panitia:keuangan': panitiaMenuItems,
    pimpinan: [
        { label: 'Persetujuan', href: '/pimpinan/persetujuan', icon: ClipboardCheck },
        { label: 'Monitoring Kegiatan', href: '/pimpinan/monitoring', icon: Layers3 },
        { label: 'Rekapitulasi', href: '/pimpinan/arsip', icon: FileCheck2 },
    ],
    admin_bgtk: [
        { label: 'Kegiatan', href: '/admin-bgtk/activities', icon: Layers3 },
        { label: 'Monitoring', href: '/admin-bgtk/monitoring', icon: ClipboardCheck },
        { label: 'Persuratan', href: '/persuratan', icon: FileText },
    ],
    super_admin: [
        { label: 'Kelola Akun', href: '/super-admin/accounts', icon: Users },
        { label: 'Master Data', href: '/super-admin/master/regions', icon: Settings2 },
        { label: 'Keamanan', href: '/super-admin/security', icon: ShieldCheck },
        { label: 'Integrasi', href: '/super-admin/integrations', icon: Layers3 },
        { label: 'Audit Log', href: '/super-admin/audit', icon: FileCheck2 },
    ],
};

function buildMenu(key: string): MenuGroup[] {
    const home = beranda[key] ?? beranda.peserta;
    const homeLabel =
        key.startsWith('panitia:') || key === 'panitia' || key === 'fasilitator'
            ? 'Dashboard'
            : 'Beranda';
    const items: MenuItem[] = [
        { label: homeLabel, href: home, icon: Home },
        ...(roleItems[key] ?? roleItems.peserta),
    ];

    if (key === 'panitia:pj') {
        return [
            { label: 'Monitoring Kegiatan', items: [
                { label: 'Daftar Semua Kegiatan', href: '/panitia/pj/kegiatan', icon: Layers3 },
                { label: 'Monitoring Kinerja Panitia', href: '/panitia/pj/monitoring', icon: ChartColumn },
            ] },
            { label: 'Persetujuan', items: [
                { label: 'Validasi Rencana Kegiatan', href: '/panitia/pj/persetujuan', icon: ClipboardCheck },
                { label: 'Validasi Kelulusan & Laporan', href: '/panitia/pj/persetujuan', icon: FileCheck2 },
            ] },
            { label: 'Evaluasi & Arsip', items: [
                { label: 'Rekap Evaluasi Penyelenggaraan', href: '/panitia/pj/evaluasi', icon: ChartColumn },
                { label: 'Arsip Kegiatan', href: '/panitia/pj/arsip', icon: FileText },
            ] },
        ];
    }

    return [{ label: 'Menu', items }];
}

export const roleMenus: Record<string, MenuGroup[]> = {
    peserta: buildMenu('peserta'),
    panitia: buildMenu('panitia'),
    'panitia:pj': buildMenu('panitia:pj'),
    'panitia:ketua': buildMenu('panitia:ketua'),
    'panitia:anggota': buildMenu('panitia:anggota'),
    'panitia:keuangan': buildMenu('panitia:keuangan'),
    fasilitator: buildMenu('fasilitator'),
    pimpinan: buildMenu('pimpinan'),
    admin_bgtk: buildMenu('admin_bgtk'),
    super_admin: buildMenu('super_admin'),
};

export const utilityGroups: MenuGroup[] = [
    {
        label: 'Pengaturan',
        items: [
            { label: 'Profil', href: '/settings/profile', icon: UserRound },
            { label: 'Keamanan Akun', href: '/settings/security', icon: ShieldCheck },
        ],
    },
];

export const helpItem: MenuItem = {
    label: 'Bantuan',
    icon: CircleHelp,
    action: 'help',
};

export const roleLabels: Record<string, string> = {
    super_admin: 'Super Admin',
    admin_bgtk: 'Admin BGTK',
    panitia: 'Panitia Kegiatan',
    fasilitator: 'Fasilitator',
    pimpinan: 'Pimpinan',
    peserta: 'Peserta GTK',
};
