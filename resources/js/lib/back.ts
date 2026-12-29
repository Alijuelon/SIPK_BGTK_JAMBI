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
        };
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
            // `menu` menerima nama bagian; server memilih tab yang sesuai posisi.
            return activityId != null ? `/panitia/kegiatan/${activityId}?menu=${section}` : '/panitia/kegiatan';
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
