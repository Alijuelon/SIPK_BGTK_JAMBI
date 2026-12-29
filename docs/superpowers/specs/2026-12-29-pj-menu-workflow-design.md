# Rancangan Menu dan Alur PJ

## Tujuan
Susun ulang menu peran Panitia posisi PJ agar mendukung pemantauan kegiatan, persetujuan rencana, validasi hasil akhir, evaluasi, dan arsip.

## Sasaran
- Tampilkan enam tujuan baru dalam tiga kelompok menu sesuai daftar pengguna.
- Batasi setiap data dan aksi ke kegiatan yang menugaskan pengguna sebagai PJ.
- Wajibkan persetujuan PJ sebelum Keuangan dapat memproses pagu.
- Pertahankan fungsi backend yang masih sesuai, hilangkan navigasi PJ lama.

## Bukan sasaran
- Mengubah menu untuk Ketua, Anggota, Keuangan, Admin, atau Pimpinan selain aturan gerbang KAK yang diperlukan.
- Menghapus data kegiatan, dokumen, atau endpoint bersama.
- Mengubah proses pengesahan akhir oleh Pimpinan/TTE.

## Pendekatan
1. Membangun ulang semua proses PJ akan menduplikasi layanan, tabel, dan alur yang sudah berjalan.
2. Mengganti navigasi dan menyambungkan fitur yang ada, lalu menambah gerbang KAK serta halaman Evaluasi dan Arsip yang belum tersedia untuk PJ. Dipilih karena menjaga perilaku bersama dan mengurangi risiko migrasi.

## Struktur menu dan perilaku
- Monitoring Kegiatan: Daftar Semua Kegiatan, Monitoring Kinerja Panitia.
- Persetujuan: Validasi Rencana Kegiatan, Validasi Kelulusan & Laporan.
- Evaluasi & Arsip: Rekap Evaluasi Penyelenggaraan, Arsip Kegiatan.
- Admin mengirim KAK ke antrean PJ. PJ menyetujui atau mengembalikan dengan catatan. Keuangan tidak dapat memproses pagu sebelum persetujuan PJ.
- Kinerja memakai status aktual verifikasi peserta, presensi, dan penyelesaian SPJ.
- Rekap survei dan arsip hanya membaca data kegiatan penugasan PJ; unduhan menggunakan endpoint privat yang sudah tersedia atau endpoint terotorisasi.
- Validasi kelulusan/laporan memakai proses saat ini. Pengesahan final Pimpinan/TTE tidak berubah.

## Keputusan visual
Pakai shell dan token desain aplikasi yang ada. Susun navigasi PJ dalam tiga kelompok semantik agar enam tujuan mudah dipindai. Tidak menambah aset atau metrik statis; angka hanya berasal dari query data kegiatan.

## Keputusan implementasi
Laravel/Inertia/Vue yang sudah ada. Pertahankan endpoint lintas peran; tambahkan otorisasi PJ berbasis assignment pada fitur baru dan gerbang proses KAK/pagu. Tambah feature tests untuk role access, status/alur, serta menu.

## Catatan builder
Jika kolom status persetujuan KAK belum tersedia, pilih perubahan skema terkecil dan migration yang tidak menghapus data. Halaman survei harus membedakan belum ada respons dari hasil nol. Dokumen di arsip hanya dapat diunduh melalui otorisasi kegiatan PJ.
