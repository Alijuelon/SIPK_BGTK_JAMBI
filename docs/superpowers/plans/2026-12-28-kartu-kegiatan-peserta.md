# Plan: Kartu Kegiatan Peserta + Perbaikan Tombol Daftar Program

Tanggal: 2026-12-28. Status: **selesai** (Pest 275 tes lulus, Pint/PHPStan controller bersih, types:check & build OK).

## Fitur 1: Scan Presensi / Riwayat Presensi / Sertifikat Saya per kegiatan

User menyetujui desain: tautan per kartu kegiatan dengan filter `activity_id`.

- Backend: `AttendanceController@scanPage`, `AttendanceController@history`, `CertificateController@mine` menerima `activity_id` opsional (`nullable|integer`) dan memfilter hasil. Tanpa parameter, perilaku lama persis sama.
- Frontend: `Dashboard.vue` (Kegiatan Saya) dan `Applications/Mine.vue` — setiap kartu kegiatan mendapat 3 tautan: `/presensi/scan?activity_id=…`, `/presensi/riwayat?activity_id=…`, `/sertifikat-saya?activity_id=…`.

## Fitur 2: Perbaikan tombol Daftar di halaman program

Akar masalah (systematic-debugging): `Programs/Show.vue` menaut tombol "Daftar" ke `register()` dari `@/routes` — itu halaman registrasi akun Fortify (`/register`), bukan wizard pendaftaran kegiatan `/kegiatan/{activity}/daftar`. Tipe `Program` lokal juga tidak punya `id` meski `ProgramResource` mengirim `id`.

Perbaikan: tambahkan `id` ke tipe `Program` di `Show.vue` dan ganti tautan ke `/kegiatan/${program.id}/daftar`.

## Verifikasi

- Test backend baru: filter `activity_id` di ketiga endpoint + kompatibilitas tanpa filter.
- Pest penuh, Pint, PHPStan file yang diubah, `npm run types:check`, build.

## Di luar cakupan

- Halaman `/presensi/scan` dan `/presensi/riwayat` tidak diubah UI-nya (hanya data terfilter).
- Tombol di kartu hanya tampil sebagai tautan; tidak ada shell dinamis.