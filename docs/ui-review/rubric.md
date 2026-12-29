# Rubrik Visual 0/1/2 per Halaman × Viewport

Kriteria: **0** = halaman gagal/blank (500/404 error) atau horizontal scroll; **1** = tampil tetapi ada temuan khusus halaman (overflow, tabel bukan kartu di mobile, input tanpa label, pelanggaran axe/kontras non-global, teks Inggris/enum mentah, >1 tombol primary, permukaan form 60%, warna luar palet halaman, target sentuh <44px, skip link, urutan heading, dll.); **2** = tampil dan bebas temuan khusus halaman. Temuan global (rail luar palet, ikon topbar 40px, hydration mismatch) dicatat di REPORT.md dan tidak menurunkan skor halaman. N/A = 403 pembatasan peran atau rute uji tidak valid.

Skor berasal dari metrik otomatis + pemeriksaan manual sampel screenshot (beranda, login, dashboard peserta, admin, keuangan, panitia, kegiatan, TTE antrean, kelulusan, pengaturan, error 403/404/419/429, kosong, settings).

| Peran | Halaman | 360x740 | 768x1024 | 1280x720 | 1440x900 | Catatan temuan | Screenshot |
|---|---|---|---|---|---|---|---|
| admin_bgtk | `/admin-bgtk` | 1 | 1 | 1 | 1 | tombol-primary>1(2); kontras(3):#15803d/#e3f0e8=4.26,#b45309/#f6eae1=4.25; touch<44(4) | `docs/ui-review/screens/admin_bgtk/admin-bgtk-1280x720.png` |
| admin_bgtk | `/admin-bgtk/accounts` | 1 | 1 | 1 | 1 | input-tanpa-label(3); enum-mentah:admin_bgtk,plh_pimpinan; form-surface-60%; touch<44(29) | `docs/ui-review/screens/admin_bgtk/admin-bgtk-accounts-1280x720.png` |
| admin_bgtk | `/admin-bgtk/activities` | 1 | 1 | 1 | 1 | enum-mentah:pending_approval; touch<44(5) | `docs/ui-review/screens/admin_bgtk/admin-bgtk-activities-1280x720.png` |
| admin_bgtk | `/admin-bgtk/activities/create` | 1 | 1 | 1 | 1 | input-tanpa-label(6); form-surface-60%; touch<44(4) | `docs/ui-review/screens/admin_bgtk/admin-bgtk-activities-create-1280x720.png` |
| admin_bgtk | `/admin-bgtk/announcements` | 1 | 1 | 1 | 1 | input-tanpa-label(5); touch<44(6) | `docs/ui-review/screens/admin_bgtk/admin-bgtk-announcements-1280x720.png` |
| admin_bgtk | `/admin-bgtk/delegations` | 1 | 2 | 2 | 2 | touch<44(4) | `docs/ui-review/screens/admin_bgtk/admin-bgtk-delegations-1280x720.png` |
| admin_bgtk | `/admin-bgtk/master/regions` | 1 | 1 | 1 | 1 | input-tanpa-label(4); form-surface-60%; touch<44(10) | `docs/ui-review/screens/admin_bgtk/admin-bgtk-master-regions-1280x720.png` |
| admin_bgtk | `/keuangan` | 1 | 1 | 1 | 1 | tombol-primary>1(2); kontras(2):#15803d/#dfeee7=4.17,#b45309/#f2e8e1=4.17; touch<44(4) | `docs/ui-review/screens/admin_bgtk/keuangan-1280x720.png` |
| admin_bgtk | `/settings/profile` | 1 | 1 | 1 | 1 | urutan-heading; teks-inggris; kontras(2):#e7000b/#fef2f2=4.36; warna-luar-palet:#e7000b,#fef2f2,#ffe2e2; form-surface-60%; touch<44(11) | `docs/ui-review/screens/admin_bgtk/settings-profile-1280x720.png` |
| admin_bgtk | `/settings/security` | 2 | 2 | 2 | 2 |  | `docs/ui-review/screens/admin_bgtk/settings-security-1280x720.png` |
| bendahara | `/keuangan` | 1 | 1 | 1 | 1 | tombol-primary>1(2); kontras(2):#15803d/#dfeee7=4.17,#b45309/#f2e8e1=4.17; touch<44(4) | `docs/ui-review/screens/bendahara/keuangan-1280x720.png` |
| errors | `/halaman-tidak-ada` | 0 | 0 | 0 | 0 | halaman error tampil kosong/crash | `docs/ui-review/screens/errors/halaman-tidak-ada-1280x720.png` |
| errors | `/kegiatan/999999/kelulusan` | 0 | 0 | 0 | 0 | halaman error tampil kosong/crash | `docs/ui-review/screens/errors/kegiatan-999999-kelulusan-1280x720.png` |
| errors | `/super-admin` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/errors/super-admin-1280x720.png` |
| fasilitator | `/fasilitator/rtl` | 1 | 1 | 1 | 1 | input-tanpa-label(2); touch<44(7) | `docs/ui-review/screens/fasilitator/fasilitator-rtl-1280x720.png` |
| fasilitator | `/fasilitator/sesi` | 1 | 1 | 1 | 1 | tombol-primary>1(2); touch<44(4) | `docs/ui-review/screens/fasilitator/fasilitator-sesi-1280x720.png` |
| fasilitator | `/fasilitator/sesi/1/materi` | 1 | 1 | 1 | 1 | overflow(3); input-tanpa-label(2); form-surface-60%; touch<44(5) | `docs/ui-review/screens/fasilitator/fasilitator-sesi-1-materi-1280x720.png` |
| fasilitator | `/fasilitator/sesi/1/peserta` | 1 | 1 | 1 | 1 | enum-mentah:active_participant; touch<44(5) | `docs/ui-review/screens/fasilitator/fasilitator-sesi-1-peserta-1280x720.png` |
| fasilitator | `/fasilitator/sesi/1/rekap` | 1 | 1 | 1 | 1 | input-tanpa-label(1); touch<44(6) | `docs/ui-review/screens/fasilitator/fasilitator-sesi-1-rekap-1280x720.png` |
| fasilitator | `/settings/profile` | 1 | 1 | 1 | 1 | urutan-heading; teks-inggris; kontras(2):#e7000b/#fef2f2=4.36; warna-luar-palet:#e7000b,#fef2f2,#ffe2e2; form-surface-60%; touch<44(11) | `docs/ui-review/screens/fasilitator/settings-profile-1280x720.png` |
| kepala_balai | `/pimpinan` | 1 | 1 | 1 | 1 | overflow(5); tombol-primary>1(2); kontras(3):#15803d/#e3f0e8=4.26,#3b6fd4/#eef4ff=4.31,#b45309/#f6eae1=4.25; touch<44(5) | `docs/ui-review/screens/kepala_balai/pimpinan-1280x720.png` |
| kepala_balai | `/tte/antrean` | 1 | 1 | 1 | 1 | overflow(5); tabel-bukan-kartu; input-tanpa-label(2); tombol-primary>1(2); touch<44(14) | `docs/ui-review/screens/kepala_balai/tte-antrean-1280x720.png` |
| keuangan | `/kegiatan/1/keuangan` | 1 | 1 | 1 | 1 | input-tanpa-label(4); enum-mentah:honor_fasilitator,uang_harian; kontras(1):#15803d/#e3f0e8=4.26; form-surface-60%; touch<44(5) | `docs/ui-review/screens/keuangan/kegiatan-1-keuangan-1280x720.png` |
| keuangan | `/keuangan` | 1 | 1 | 1 | 1 | tombol-primary>1(2); kontras(2):#15803d/#dfeee7=4.17,#b45309/#f2e8e1=4.17; touch<44(4) | `docs/ui-review/screens/keuangan/keuangan-1280x720.png` |
| keuangan | `/settings/profile` | 1 | 1 | 1 | 1 | urutan-heading; teks-inggris; kontras(2):#e7000b/#fef2f2=4.36; warna-luar-palet:#e7000b,#fef2f2,#ffe2e2; form-surface-60%; touch<44(11) | `docs/ui-review/screens/keuangan/settings-profile-1280x720.png` |
| panitia_anggota | `/kegiatan/1/kelulusan` | 1 | 1 | 2 | 2 | overflow(5); tabel-bukan-kartu; kontras(2):#15803d/#daeae7=4.04,#15803d/#e3f0e8=4.26; touch<44(5) | `docs/ui-review/screens/panitia_anggota/kegiatan-1-kelulusan-1280x720.png` |
| panitia_anggota | `/kegiatan/1/keuangan` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/panitia_anggota/kegiatan-1-keuangan-1280x720.png` |
| panitia_anggota | `/kegiatan/1/pendaftar` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/panitia_anggota/kegiatan-1-pendaftar-1280x720.png` |
| panitia_anggota | `/kegiatan/1/surat` | 1 | 1 | 1 | 1 | overflow(3); input-tanpa-label(3); enum-mentah:pending_tte,surat_pemanggilan; form-surface-60%; touch<44(6) | `docs/ui-review/screens/panitia_anggota/kegiatan-1-surat-1280x720.png` |
| panitia_anggota | `/panitia` | 1 | 1 | 1 | 1 | tombol-primary>1(2); kontras(2):#15803d/#dfeee7=4.17,#b45309/#f2e8e1=4.17; touch<44(4) | `docs/ui-review/screens/panitia_anggota/panitia-1280x720.png` |
| panitia_anggota | `/tte/antrean` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/panitia_anggota/tte-antrean-1280x720.png` |
| panitia_ketua | `/kegiatan/1/kelulusan` | 1 | 1 | 2 | 2 | overflow(5); tabel-bukan-kartu; kontras(2):#15803d/#daeae7=4.04,#15803d/#e3f0e8=4.26; touch<44(5) | `docs/ui-review/screens/panitia_ketua/kegiatan-1-kelulusan-1280x720.png` |
| panitia_ketua | `/kegiatan/1/keuangan` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/panitia_ketua/kegiatan-1-keuangan-1280x720.png` |
| panitia_ketua | `/kegiatan/1/pendaftar` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/panitia_ketua/kegiatan-1-pendaftar-1280x720.png` |
| panitia_ketua | `/kegiatan/1/surat` | 1 | 1 | 1 | 1 | overflow(3); input-tanpa-label(3); enum-mentah:pending_tte,surat_pemanggilan; form-surface-60%; touch<44(6) | `docs/ui-review/screens/panitia_ketua/kegiatan-1-surat-1280x720.png` |
| panitia_ketua | `/panitia` | 1 | 1 | 1 | 1 | tombol-primary>1(2); kontras(2):#15803d/#dfeee7=4.17,#b45309/#f2e8e1=4.17; touch<44(4) | `docs/ui-review/screens/panitia_ketua/panitia-1280x720.png` |
| panitia_ketua | `/tte/antrean` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/panitia_ketua/tte-antrean-1280x720.png` |
| panitia_keuangan | `/kegiatan/1/kelulusan` | 1 | 1 | 2 | 2 | overflow(5); tabel-bukan-kartu; kontras(2):#15803d/#daeae7=4.04,#15803d/#e3f0e8=4.26; touch<44(5) | `docs/ui-review/screens/panitia_keuangan/kegiatan-1-kelulusan-1280x720.png` |
| panitia_keuangan | `/kegiatan/1/keuangan` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/panitia_keuangan/kegiatan-1-keuangan-1280x720.png` |
| panitia_keuangan | `/kegiatan/1/pendaftar` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/panitia_keuangan/kegiatan-1-pendaftar-1280x720.png` |
| panitia_keuangan | `/kegiatan/1/surat` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/panitia_keuangan/kegiatan-1-surat-1280x720.png` |
| panitia_keuangan | `/panitia` | 1 | 1 | 1 | 1 | tombol-primary>1(2); kontras(2):#15803d/#dfeee7=4.17,#b45309/#f2e8e1=4.17; touch<44(4) | `docs/ui-review/screens/panitia_keuangan/panitia-1280x720.png` |
| panitia_keuangan | `/tte/antrean` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/panitia_keuangan/tte-antrean-1280x720.png` |
| panitia_pj | `/kegiatan/1/kelulusan` | 1 | 1 | 2 | 2 | overflow(5); tabel-bukan-kartu; kontras(2):#15803d/#daeae7=4.04,#15803d/#e3f0e8=4.26; touch<44(5) | `docs/ui-review/screens/panitia_pj/kegiatan-1-kelulusan-1280x720.png` |
| panitia_pj | `/kegiatan/1/keuangan` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/panitia_pj/kegiatan-1-keuangan-1280x720.png` |
| panitia_pj | `/kegiatan/1/presensi/rekap` | 1 | 2 | 2 | 2 | touch<44(4) | `docs/ui-review/screens/panitia_pj/kegiatan-1-presensi-rekap-1280x720.png` |
| panitia_pj | `/kegiatan/1/surat` | 1 | 1 | 1 | 1 | overflow(3); input-tanpa-label(3); enum-mentah:pending_tte,surat_pemanggilan; form-surface-60%; touch<44(6) | `docs/ui-review/screens/panitia_pj/kegiatan-1-surat-1280x720.png` |
| panitia_pj | `/kegiatan/3/kelulusan` | 1 | 1 | 1 | 2 | overflow(5); tabel-bukan-kartu; kontras(3):#15803d/#e3f0e8=4.26,#3b6fd4/#eef4ff=4.31,#b45309/#ede5e1=4.03; touch<44(12) | `docs/ui-review/screens/panitia_pj/kegiatan-3-kelulusan-1280x720.png` |
| panitia_pj | `/panitia` | 1 | 1 | 1 | 1 | tombol-primary>1(2); kontras(2):#15803d/#dfeee7=4.17,#b45309/#f2e8e1=4.17; touch<44(4) | `docs/ui-review/screens/panitia_pj/panitia-1280x720.png` |
| panitia_pj | `/panitia/assessment/1/preview` | 0 | 0 | 0 | 0 | halaman gagal (500) | `docs/ui-review/screens/panitia_pj/panitia-assessment-1-preview-1280x720.png` |
| panitia_pj | `/panitia/kegiatan/1/bank-soal` | 1 | 2 | 2 | 2 | touch<44(4) | `docs/ui-review/screens/panitia_pj/panitia-kegiatan-1-bank-soal-1280x720.png` |
| panitia_pj | `/panitia/kegiatan/1/pembelajaran` | 1 | 1 | 1 | 1 | overflow(5); input-tanpa-label(6); tombol-primary>1(2); form-surface-60%; touch<44(4) | `docs/ui-review/screens/panitia_pj/panitia-kegiatan-1-pembelajaran-1280x720.png` |
| panitia_pj | `/panitia/kegiatan/1/pendaftar` | 1 | 1 | 1 | 1 | overflow(5); input-tanpa-label(6); enum-mentah:active_participant; tombol-primary>1(4); kontras(1):#3b6fd4/#ebf1fb=4.19; touch<44(24) | `docs/ui-review/screens/panitia_pj/panitia-kegiatan-1-pendaftar-1280x720.png` |
| panitia_pj | `/panitia/kegiatan/1/penilaian` | 1 | 1 | 1 | 1 | warna-luar-palet:#1447e6; touch<44(5) | `docs/ui-review/screens/panitia_pj/panitia-kegiatan-1-penilaian-1280x720.png` |
| panitia_pj | `/panitia/kegiatan/1/rekap-nilai` | 1 | 2 | 2 | 2 | touch<44(4) | `docs/ui-review/screens/panitia_pj/panitia-kegiatan-1-rekap-nilai-1280x720.png` |
| panitia_pj | `/panitia/kegiatan/1/tugas` | 0 | 0 | 0 | 0 | halaman gagal (500) | `docs/ui-review/screens/panitia_pj/panitia-kegiatan-1-tugas-1280x720.png` |
| panitia_pj | `/panitia/survei/1/hasil` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/panitia_pj/panitia-survei-1-hasil-1280x720.png` |
| panitia_pj | `/pendaftaran/1/hasil-kelulusan` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/panitia_pj/pendaftaran-1-hasil-kelulusan-1280x720.png` |
| panitia_pj | `/sesi/1/presensi/rekap` | 0 | 0 | 0 | 0 | halaman gagal (500) | `docs/ui-review/screens/panitia_pj/sesi-1-presensi-rekap-1280x720.png` |
| panitia_pj | `/sesi/1/presensi/review` | 0 | 0 | 0 | 0 | halaman gagal (500) | `docs/ui-review/screens/panitia_pj/sesi-1-presensi-review-1280x720.png` |
| panitia_pj | `/sesi/1/qr` | 0 | 0 | 0 | 0 | halaman gagal (500) | `docs/ui-review/screens/panitia_pj/sesi-1-qr-1280x720.png` |
| panitia_pj | `/tte/antrean` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/panitia_pj/tte-antrean-1280x720.png` |
| peserta | `/dashboard` | 1 | 2 | 2 | 2 | kontras(1):#15803d/#e3f0e8=4.26; touch<44(7) | `docs/ui-review/screens/peserta/dashboard-1280x720.png` |
| peserta | `/kegiatan-saya` | 1 | 2 | 1 | 2 | kontras(3):#15803d/#dfeee7=4.17,#15803d/#e3f0e8=4.26,#3b6fd4/#eef4ff=4.31; touch<44(10) | `docs/ui-review/screens/peserta/kegiatan-saya-1280x720.png` |
| peserta | `/kegiatan/1/daftar` | 1 | 1 | 1 | 1 | input-tanpa-label(6); form-surface-60%; touch<44(4) | `docs/ui-review/screens/peserta/kegiatan-1-daftar-1280x720.png` |
| peserta | `/kegiatan/1/klaim` | 1 | 1 | 1 | 1 | overflow(5); input-tanpa-label(5); touch<44(5) | `docs/ui-review/screens/peserta/kegiatan-1-klaim-1280x720.png` |
| peserta | `/kegiatan/1/nilai` | 1 | 1 | 1 | 1 | enum-mentah:active_participant; touch<44(4) | `docs/ui-review/screens/peserta/kegiatan-1-nilai-1280x720.png` |
| peserta | `/pendaftaran/1/hasil-kelulusan` | 1 | 2 | 2 | 2 | kontras(1):#15803d/#dfeee7=4.17; touch<44(6) | `docs/ui-review/screens/peserta/pendaftaran-1-hasil-kelulusan-1280x720.png` |
| peserta | `/pendaftaran/1/rtl` | 1 | 1 | 1 | 1 | input-tanpa-label(1); touch<44(4) | `docs/ui-review/screens/peserta/pendaftaran-1-rtl-1280x720.png` |
| peserta | `/presensi/riwayat` | 1 | 2 | 2 | 2 | touch<44(4) | `docs/ui-review/screens/peserta/presensi-riwayat-1280x720.png` |
| peserta | `/presensi/scan` | 1 | 1 | 1 | 1 | form-surface-60%; touch<44(4) | `docs/ui-review/screens/peserta/presensi-scan-1280x720.png` |
| peserta | `/sesi/1/tugas` | 1 | 1 | 1 | 1 | input-tanpa-label(1); touch<44(6) | `docs/ui-review/screens/peserta/sesi-1-tugas-1280x720.png` |
| peserta | `/settings/profile` | 1 | 1 | 1 | 1 | urutan-heading; teks-inggris; kontras(2):#e7000b/#fef2f2=4.36; warna-luar-palet:#e7000b,#fef2f2,#ffe2e2; form-surface-60%; touch<44(11) | `docs/ui-review/screens/peserta/settings-profile-1280x720.png` |
| peserta | `/settings/security` | 2 | 2 | 2 | 2 |  | `docs/ui-review/screens/peserta/settings-security-1280x720.png` |
| peserta | `/survei/1` | 0 | 0 | 0 | 0 | halaman gagal (500) | `docs/ui-review/screens/peserta/survei-1-1280x720.png` |
| peserta | `/tes/1` | 0 | 0 | 0 | 0 | halaman gagal (500) | `docs/ui-review/screens/peserta/tes-1-1280x720.png` |
| peserta_kosong | `/dashboard` | 1 | 2 | 2 | 2 | touch<44(4) | `docs/ui-review/screens/peserta_kosong/dashboard-1280x720.png` |
| peserta_kosong | `/kegiatan-saya` | 1 | 2 | 2 | 2 | touch<44(4) | `docs/ui-review/screens/peserta_kosong/kegiatan-saya-1280x720.png` |
| pimpinan | `/approval/activities` | 1 | 1 | 1 | 1 | input-tanpa-label(1); enum-mentah:pending_approval; touch<44(8) | `docs/ui-review/screens/pimpinan/approval-activities-1280x720.png` |
| pimpinan | `/approval/activities/2` | 1 | 1 | 1 | 1 | overflow(4); input-tanpa-label(2); enum-mentah:pending_approval; touch<44(9) | `docs/ui-review/screens/pimpinan/approval-activities-2-1280x720.png` |
| pimpinan | `/kegiatan/1/keuangan` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/pimpinan/kegiatan-1-keuangan-1280x720.png` |
| pimpinan | `/kegiatan/1/surat` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/pimpinan/kegiatan-1-surat-1280x720.png` |
| pimpinan | `/kegiatan/3/kelulusan` | N/A | N/A | N/A | N/A | N/A (akses ditolak / rute uji tidak valid) | `docs/ui-review/screens/pimpinan/kegiatan-3-kelulusan-1280x720.png` |
| pimpinan | `/pimpinan` | 1 | 1 | 1 | 1 | overflow(5); tombol-primary>1(2); kontras(3):#15803d/#e3f0e8=4.26,#3b6fd4/#eef4ff=4.31,#b45309/#f6eae1=4.25; touch<44(5) | `docs/ui-review/screens/pimpinan/pimpinan-1280x720.png` |
| pimpinan | `/tte/antrean` | 1 | 1 | 1 | 1 | overflow(5); tabel-bukan-kartu; input-tanpa-label(2); tombol-primary>1(2); touch<44(14) | `docs/ui-review/screens/pimpinan/tte-antrean-1280x720.png` |
| plh | `/approval/activities` | 1 | 1 | 1 | 1 | input-tanpa-label(1); enum-mentah:pending_approval; touch<44(8) | `docs/ui-review/screens/plh/approval-activities-1280x720.png` |
| plh | `/pimpinan` | 1 | 1 | 1 | 1 | overflow(5); tombol-primary>1(2); kontras(4):#15803d/#daeae7=4.04,#15803d/#e3f0e8=4.26,#3b6fd4/#eef4ff=4.31; touch<44(5) | `docs/ui-review/screens/plh/pimpinan-1280x720.png` |
| plh | `/tte/antrean` | 1 | 1 | 1 | 1 | overflow(5); tabel-bukan-kartu; input-tanpa-label(2); tombol-primary>1(2); touch<44(14) | `docs/ui-review/screens/plh/tte-antrean-1280x720.png` |
| ppk | `/keuangan` | 1 | 1 | 1 | 1 | tombol-primary>1(2); kontras(2):#15803d/#dfeee7=4.17,#b45309/#f2e8e1=4.17; touch<44(4) | `docs/ui-review/screens/ppk/keuangan-1280x720.png` |
| ppspm | `/keuangan` | 1 | 1 | 1 | 1 | tombol-primary>1(2); kontras(2):#15803d/#dfeee7=4.17,#b45309/#f2e8e1=4.17; touch<44(4) | `docs/ui-review/screens/ppspm/keuangan-1280x720.png` |
| publik | `/` | 1 | 1 | 1 | 1 | tanpa-skip-link; tombol-primary>1(2); kontras(6):#3b6fd4/#e5effd=4.1,#dbeafe/#3b6fd4=3.9; warna-luar-palet:#dbeafe; touch<44(7) | `docs/ui-review/screens/publik/home-1280x720.png` |
| publik | `/cek-nuptk-nik` | 1 | 1 | 1 | 1 | tanpa-skip-link; tombol-primary>1(2); form-surface-60%; touch<44(2) | `docs/ui-review/screens/publik/cek-nuptk-nik-1280x720.png` |
| publik | `/cek-sertifikat` | 1 | 1 | 1 | 1 | tanpa-skip-link; tombol-primary>1(2); form-surface-60%; touch<44(2) | `docs/ui-review/screens/publik/cek-sertifikat-1280x720.png` |
| publik | `/login` | 2 | 2 | 2 | 2 |  | `docs/ui-review/screens/publik/login-1280x720.png` |
| publik | `/pengumuman` | 1 | 1 | 1 | 1 | tanpa-skip-link; input-tanpa-label(1); tombol-primary>1(9); kontras(6):#3b6fd4/#f5f9fe=4.49; touch<44(14) | `docs/ui-review/screens/publik/pengumuman-1280x720.png` |
| publik | `/pengumuman/pengumuman-01` | 1 | 1 | 1 | 1 | tanpa-skip-link; kontras(3):#3b6fd4/#e5effd=4.1,#3b6fd4/#f5f9fe=4.49; touch<44(6) | `docs/ui-review/screens/publik/pengumuman-pengumuman-01-1280x720.png` |
| publik | `/program` | 1 | 1 | 1 | 1 | tanpa-skip-link; input-tanpa-label(4); tombol-primary>1(10); touch<44(11) | `docs/ui-review/screens/publik/program-1280x720.png` |
| publik | `/program/program-01` | 1 | 1 | 1 | 1 | tanpa-skip-link; tombol-primary>1(2); touch<44(3) | `docs/ui-review/screens/publik/program-program-01-1280x720.png` |
| publik | `/register` | 2 | 2 | 2 | 2 |  | `docs/ui-review/screens/publik/register-1280x720.png` |
| publik | `/sertifikat/verifikasi/A1A1A1A1A1A1A1A1A1A1A1A1A1A1A1A1A1A1A1A1` | 1 | 1 | 1 | 1 | tanpa-skip-link; tombol-primary>1(2); form-surface-60%; touch<44(2) | `docs/ui-review/screens/publik/sertifikat-verifikasi-A1A1A1A1A1A1A1A1A1A1A1A1A1A1A1A1A1A1A1A1-1280x720.png` |
| publik | `/sertifikat/verifikasi/C3C3C3C3C3C3C3C3C3C3C3C3C3C3C3C3C3C3C3C3` | 1 | 1 | 1 | 1 | tanpa-skip-link; tombol-primary>1(2); form-surface-60%; touch<44(2) | `docs/ui-review/screens/publik/sertifikat-verifikasi-C3C3C3C3C3C3C3C3C3C3C3C3C3C3C3C3C3C3C3C3-1280x720.png` |
| super_admin | `/settings/security` | 2 | 2 | 2 | 2 |  | `docs/ui-review/screens/super_admin/settings-security-1280x720.png` |
| super_admin | `/super-admin` | 1 | 1 | 1 | 1 | tombol-primary>1(2); kontras(1):#b45309/#f3e5da=4.08; touch<44(4) | `docs/ui-review/screens/super_admin/super-admin-1280x720.png` |
| super_admin | `/super-admin/admins` | 1 | 1 | 1 | 1 | overflow(5); tabel-bukan-kartu; input-tanpa-label(2); form-surface-60%; touch<44(6) | `docs/ui-review/screens/super_admin/super-admin-admins-1280x720.png` |
| super_admin | `/super-admin/audit` | 1 | 2 | 2 | 2 | touch<44(4) | `docs/ui-review/screens/super_admin/super-admin-audit-1280x720.png` |
| super_admin | `/super-admin/integrations` | 1 | 2 | 2 | 2 | touch<44(4) | `docs/ui-review/screens/super_admin/super-admin-integrations-1280x720.png` |
