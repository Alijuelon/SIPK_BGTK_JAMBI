import { usePage } from '@inertiajs/vue3';

export type ActivityBackSection =
    | 'operasional'
    | 'keuangan'
    | 'nominatif'
    | 'surat'
    | 'presensi'
    | 'pembelajaran'
    | 'bank-soal'
    | 'rekap-nilai'
    | 'tugas'
    | 'penilaian'
    | 'pendaftar'
    | 'undangan';

type PanitiaPosition = 'pj' | 'ketua' | 'anggota' | 'keuangan';

const panitiaTargets: Record<PanitiaPosition, Record<ActivityBackSection, string>> = {
    pj: {
        operasional: '/panitia/pj/kegiatan',
        keuangan: '/panitia/pj/monitoring',
        nominatif: '/panitia/pj/monitoring',
        surat: '/panitia/pj/kegiatan',
        presensi: '/panitia/pj/kegiatan',
        pembelajaran: '/panitia/pj/kegiatan',
        'bank-soal': '/panitia/pj/kegiatan',
        'rekap-nilai': '/panitia/pj/kegiatan',
        tugas: '/panitia/pj/kegiatan',
        penilaian: '/panitia/pj/kegiatan',
        pendaftar: '/panitia/pj/kegiatan',
        undangan: '/panitia/pj/kegiatan',
    },
    ketua: {
        operasional: '/panitia/ketua/kegiatan',
        keuangan: '/panitia/ketua/kegiatan',
        nominatif: '/panitia/ketua/kegiatan',
        surat: '/panitia/ketua/kegiatan',
        presensi: '/panitia/ketua/kegiatan',
        pembelajaran: '/panitia/ketua/kegiatan',
        'bank-soal': '/panitia/ketua/kegiatan',
        'rekap-nilai': '/panitia/ketua/kegiatan',
        tugas: '/panitia/ketua/kegiatan',
        penilaian: '/panitia/ketua/kegiatan',
        pendaftar: '/panitia/ketua/peserta',
        undangan: '/panitia/ketua/peserta',
    },
    anggota: {
        operasional: '/panitia/anggota/tugas-saya',
        keuangan: '/panitia/anggota/kegiatan',
        nominatif: '/panitia/anggota/kegiatan',
        surat: '/panitia/anggota/kegiatan',
        presensi: '/panitia/anggota/kegiatan',
        pembelajaran: '/panitia/anggota/kegiatan',
        'bank-soal': '/panitia/anggota/tugas-saya',
        'rekap-nilai': '/panitia/anggota/kegiatan',
        tugas: '/panitia/anggota/tugas-saya',
        penilaian: '/panitia/anggota/tugas-saya',
        pendaftar: '/panitia/anggota/peserta',
        undangan: '/panitia/anggota/peserta',
    },
    keuangan: {
        operasional: '/panitia/keuangan/spj',
        keuangan: '/panitia/keuangan/kegiatan',
        nominatif: '/panitia/keuangan/transaksi',
        surat: '/panitia/keuangan/kegiatan',
        presensi: '/panitia/keuangan/kegiatan',
        pembelajaran: '/panitia/keuangan/kegiatan',
        'bank-soal': '/panitia/keuangan/kegiatan',
        'rekap-nilai': '/panitia/keuangan/kegiatan',
        tugas: '/panitia/keuangan/kegiatan',
        penilaian: '/panitia/keuangan/kegiatan',
        pendaftar: '/panitia/keuangan/kegiatan',
        undangan: '/panitia/keuangan/kegiatan',
    },
};

export function useActivityBack() {
    const page = usePage();

    return (activityId: number | string | null | undefined, section: ActivityBackSection): string => {
        const qs = page.url.split('?')[1]?.split('#')[0] ?? '';
        const params = new URLSearchParams(qs);
        const dari = params.get('dari');
        const hasActivitySelection = params.has('kegiatan');

        const auth = (page.props.auth ?? {}) as {
            roles?: string[];
            active_role?: string | null;
            panitia_position?: string | null;
            panitia_positions?: string[];
        };
        const panitiaContext = (page.props as { panitiaContext?: { position?: string | null } | null }).panitiaContext;
        const role = auth.active_role ?? auth.roles?.[0] ?? null;

        if (dari === 'riwayat') {
            if (role === 'panitia') return '/panitia/riwayat';
            if (role === 'fasilitator') return '/fasilitator/riwayat';
        }
        if (dari === 'dashboard') {
            if (role === 'panitia') return '/panitia';
            if (role === 'fasilitator') return '/fasilitator';
        }
        if (dari === 'monitoring') return '/admin-bgtk/monitoring';
        if (dari === 'rekap') return '/pimpinan/arsip';
        if (role === 'panitia' && hasActivitySelection) return '/panitia/kegiatan';

        if (role === 'admin_bgtk') {
            return activityId != null ? `/admin-bgtk/activities/${activityId}` : '/admin-bgtk/activities';
        }
        if (role === 'panitia') {
            const position = (panitiaContext?.position ?? auth.panitia_position ?? auth.panitia_positions?.[0] ?? 'ketua') as PanitiaPosition;
            if (position === 'ketua' && activityId != null && section !== 'pendaftar' && section !== 'undangan') {
                return `/panitia/ketua/kegiatan/${activityId}`;
            }
            return panitiaTargets[position]?.[section] ?? '/panitia';
        }
        if (role === 'fasilitator') {
            return '/fasilitator/kelas';
        }
        if (role === 'pimpinan') {
            return '/pimpinan';
        }
        if (role === 'peserta') {
            return '/kegiatan-saya';
        }

        return '/dashboard';
    };
}
