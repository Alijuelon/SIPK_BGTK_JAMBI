import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const dir = dirname(fileURLToPath(import.meta.url));
export const fixtures = JSON.parse(readFileSync(resolve(dir, 'audit-fixtures.json'), 'utf8'));

const f = fixtures;
const open = f.activities.open;
const pend = f.activities.pending;
const grad = f.activities.graduation;
const app = f.applications.peserta;
const sopen = f.sessions.open;
const pre = f.assessments.pre_test;

export const PANITIA_FULL = [
    '/panitia',
    `/panitia/kegiatan/${open}/pendaftar`,
    `/panitia/kegiatan/${open}/pembelajaran`,
    `/panitia/kegiatan/${open}/bank-soal`,
    `/panitia/kegiatan/${open}/tugas`,
    `/panitia/kegiatan/${open}/penilaian`,
    `/panitia/kegiatan/${open}/rekap-nilai`,
    `/panitia/assessment/${pre}/preview`,
    `/panitia/survei/${pre}/hasil`,
    `/kegiatan/${open}/kelulusan`,
    `/kegiatan/${grad}/kelulusan`,
    `/kegiatan/${open}/surat`,
    '/tte/antrean',
    `/kegiatan/${open}/presensi/rekap`,
    `/sesi/${sopen}/presensi/review`,
    `/sesi/${sopen}/presensi/rekap`,
    `/sesi/${sopen}/qr`,
    `/kegiatan/${open}/keuangan`,
    `/pendaftaran/${app}/hasil-kelulusan`,
];

export const rolePlans = {
    publik: {
        label: 'Publik (tanpa login)',
        internal: false,
        login: false,
        pages: [
            '/',
            '/program',
            '/program/program-01',
            '/pengumuman',
            '/pengumuman/pengumuman-01',
            '/cek-sertifikat',
            `/sertifikat/verifikasi/${f.certificates.signed_token}`,
            `/sertifikat/verifikasi/${f.certificates.revoked_token}`,
            '/cek-nuptk-nik',
            '/login',
            '/register',
        ],
    },
    peserta: {
        label: 'Peserta', internal: false, login: true, email: f.accounts.peserta,
        pages: [
            '/dashboard', '/kegiatan-saya', `/kegiatan/${open}/daftar`, `/pendaftaran/${app}/rtl`,
            `/kegiatan/${open}/klaim`, `/kegiatan/${open}/nilai`, `/pendaftaran/${app}/hasil-kelulusan`,
            `/sesi/${sopen}/tugas`, `/tes/${pre}`, `/survei/${pre}`, '/presensi/scan', '/presensi/riwayat',
            '/settings/profile', '/settings/security', '/notifikasi',
        ],
    },
    peserta_kosong: {
        label: 'Peserta (data kosong)', internal: false, login: true, email: f.accounts.peserta_kosong,
        pages: ['/dashboard', '/kegiatan-saya', '/notifikasi'],
    },
    panitia_pj: {
        label: 'Panitia — PJ', internal: true, login: true, email: f.accounts.panitia_pj, pages: PANITIA_FULL,
    },
    panitia_ketua: {
        label: 'Panitia — Ketua', internal: true, login: true, email: f.accounts.panitia_ketua,
        pages: ['/panitia', `/panitia/kegiatan/${open}/pendaftar`, `/kegiatan/${open}/kelulusan`, `/kegiatan/${open}/surat`, '/tte/antrean', `/kegiatan/${open}/keuangan`],
    },
    panitia_anggota: {
        label: 'Panitia — Anggota', internal: true, login: true, email: f.accounts.panitia_anggota,
        pages: ['/panitia', `/panitia/kegiatan/${open}/pendaftar`, `/kegiatan/${open}/kelulusan`, `/kegiatan/${open}/surat`, '/tte/antrean', `/kegiatan/${open}/keuangan`],
    },
    panitia_keuangan: {
        label: 'Panitia — Keuangan', internal: true, login: true, email: f.accounts.panitia_keuangan,
        pages: ['/panitia', `/panitia/kegiatan/${open}/pendaftar`, `/kegiatan/${open}/kelulusan`, `/kegiatan/${open}/surat`, '/tte/antrean', `/kegiatan/${open}/keuangan`],
    },
    fasilitator: {
        label: 'Fasilitator', internal: true, login: true, email: f.accounts.fasilitator,
        pages: ['/fasilitator/sesi', `/fasilitator/sesi/${sopen}/peserta`, `/fasilitator/sesi/${sopen}/rekap`, `/fasilitator/sesi/${sopen}/materi`, '/fasilitator/rtl', '/settings/profile'],
    },
    admin_bgtk: {
        label: 'Admin BGTK', internal: true, login: true, email: f.accounts.admin_bgtk,
        pages: ['/admin-bgtk', '/admin-bgtk/activities', '/admin-bgtk/activities/create', '/admin-bgtk/accounts', '/admin-bgtk/announcements', '/admin-bgtk/delegations', '/admin-bgtk/master/regions', '/keuangan', '/settings/profile', '/settings/security'],
    },
    super_admin: {
        label: 'Super Admin', internal: true, login: true, email: f.accounts.super_admin,
        pages: ['/super-admin', '/super-admin/accounts', '/super-admin/security', '/super-admin/integrations', '/super-admin/audit', '/settings/security', '/notifikasi'],
    },
    keuangan: {
        label: 'Keuangan', internal: true, login: true, email: f.accounts.keuangan,
        pages: ['/keuangan', `/kegiatan/${open}/keuangan`, '/settings/profile', '/notifikasi'],
    },
    ppk: { label: 'Keuangan — PPK', internal: true, login: true, email: f.accounts.ppk, pages: ['/keuangan'] },
    ppspm: { label: 'Keuangan — PPSPM', internal: true, login: true, email: f.accounts.ppspm, pages: ['/keuangan'] },
    bendahara: { label: 'Keuangan — Bendahara', internal: true, login: true, email: f.accounts.bendahara, pages: ['/keuangan'] },
    pimpinan: {
        label: 'Pimpinan — Kasubbag', internal: true, login: true, email: f.accounts.pimpinan,
        pages: ['/pimpinan', '/approval/activities', `/approval/activities/${pend}`, `/kegiatan/${grad}/kelulusan`, `/kegiatan/${open}/surat`, '/tte/antrean', `/kegiatan/${open}/keuangan`],
    },
    kepala_balai: {
        label: 'Pimpinan — Kepala Balai', internal: true, login: true, email: f.accounts.kepala_balai,
        pages: ['/pimpinan', '/tte/antrean'],
    },
    plh: {
        label: 'Plh Pimpinan', internal: true, login: true, email: f.accounts.plh,
        pages: ['/pimpinan', '/approval/activities', '/tte/antrean'],
    },
    errors: {
        label: 'Error 403/404', internal: false, login: true, email: f.accounts.peserta,
        pages: ['/super-admin', '/halaman-tidak-ada', `/kegiatan/999999/kelulusan`],
    },
};
