# Role Fasilitator Dinamis — Design

## Intent
Menerapkan rancangan Role Fasilitator/Narasumber: kendali tipe akun internal/eksternal oleh Super Admin/Admin, akses terikat kegiatan/kelas, navigasi ringkas (Dashboard, Kelas & Kegiatan, Riwayat Mengajar), kartu kelas, portofolio mengajar, serta pembatasan wewenang akademik vs operasional.

## Goals
- Kolom `users.tipe_user` (`internal`/`eksternal`, nullable). Akun eksternal dikunci hanya peran `fasilitator`; validasi di pengelolaan akun Super Admin.
- Mode Fasilitator untuk akun internal hanya muncul jika punya penugasan mengajar; tombol pindah peran mengikuti aturan ini.
- Landing `/fasilitator` = Dashboard (statistik JP tahun berjalan, jadwal terdekat, antrean penilaian).
- `/fasilitator/kelas` = kartu kelas/kegiatan aktif (dari sesi yang diampu); `/fasilitator/riwayat` = arsip read-only kegiatan selesai/arsip.
- Penugasan tetap diturunkan dari sesi (`facilitator_id` / `session_facilitators`); tanpa tabel penugasan kelas baru.
- Rekap nilai dapat diajukan fasilitator ke Ketua Panitia (`facilitator_recap_submissions`), tampil status di kartu dan halaman rekap.
- Fasilitator dapat mengelola Bank Soal dan Tugas (route akademik dibuka untuk peran fasilitator) dan tetap menilai.
- Presensi bagi fasilitator hanya lihat; validasi/koreksi tetap wewenang panitia (ketua/anggota).

## Non-goals
- Tidak mengubah halaman fitur lama (`/fasilitator/sesi/...`, `/fasilitator/rtl`, `/fasilitator/pembayaran`).
- Tidak menambah tabel penugasan kelas terpisah; kelas dihitung dari sesi yang diampu.
- Tidak mengubah skema bank soal per kelas (assessment tetap tingkat kegiatan).
- Tidak membuat unggah berkas ST fasilitator; tautan surat tugas memakai halaman Surat Saya yang ada.

## Approaches
- Sumber penugasan: sesi yang ada (dipilih) vs tabel kelas baru (ditolak—duplikasi data & butuh alur admin baru).
- Rekap: tabel pengajuan ringan per kegiatan/kelas/pengguna (dipilih) vs kolom status di activities (ditolak—tidak per kelas/fasilitator).
- Menu: 3 menu baru dengan halaman lama tetap hidup (dipilih).
