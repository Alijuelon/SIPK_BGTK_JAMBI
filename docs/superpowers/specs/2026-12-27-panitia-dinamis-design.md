# Panitia Dinamis & Riwayat Kegiatan — Design

**Tanggal:** 2026-12-27
**Sumber:** Spesifikasi_Panitia_Dinamis_Aplikasi_BGTK.pdf

## Intent
Menyelaraskan area Panitia dengan spesifikasi: satu akun dengan peran dinamis per kegiatan
(PJ/Ketua/Keuangan/Anggota), navigasi 3 menu (Dashboard, Kegiatan, Riwayat Kegiatan),
card kegiatan sesuai peran + metadata Surat Tugas, dan arsip read-only untuk kegiatan selesai.

## Scope
1. Tambah kolom nullable `nomor_st`, `tgl_st`, `file_st_url` di `activity_committees`.
2. Form/detail kegiatan Admin BGTK dapat mengisi & menampilkan metadata ST.
3. Area panitia terpadu:
   - `GET /panitia` → Dashboard lintas peran (ringkasan aktif/selesai, sebaran peran, tindakan).
   - `GET /panitia/kegiatan` → daftar card kegiatan aktif per penugasan (filter peran).
   - `GET /panitia/riwayat` → daftar card arsip read-only kegiatan `completed`/`archived`.
4. Sidebar panitia menjadi 3 menu tersebut untuk semua posisi.
5. Route posisi lama (`/panitia/{position}/...`) tetap berjalan untuk halaman fitur.

## Non-goals
- Upload file ST ke storage (disimpan sebagai tautan `file_st_url`; bisa ditingkatkan).
- Menulis ulang seluruh UI tombol di dalam halaman fitur lama; aksi card mengarah ke route yang sudah ada.
- Perubahan matriks izin backend yang sudah ada.

## Keputusan
- Data lama `activity_committees` tidak di-backfill; field ST nullable.
- Kegiatan aktif = status selain `completed`/`archived`.
- Aksi dashboard dihitung per penugasan dari data yang ada (pendaftar, presensi, klaim, kelulusan, laporan akhir).
