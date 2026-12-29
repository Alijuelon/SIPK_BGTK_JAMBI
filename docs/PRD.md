# PRD — Sistem Informasi Peningkatan Kompetensi GTK BGTK

## Informasi Dokumen

| Item | Isi |
| --- | --- |
| Nama proyek | Sistem Informasi Peningkatan Kompetensi GTK BGTK |
| Versi dokumen | 0.3 — Draft |
| Tanggal | 21-12-2026 |
| Pemilik produk | BGTK / Ali Juelon Sinaga |
| Penulis | Jarvis & Ali Juelon Sinaga |
| Status | Draft |
| Template dasar kode | Dari nol (Laravel API + Vue.js + PostgreSQL + Docker) |

## 1. Overview

Sistem Informasi Peningkatan Kompetensi GTK BGTK adalah aplikasi berbasis website untuk mengelola seluruh rangkaian program peningkatan kompetensi Guru dan Tenaga Kependidikan (GTK) di lingkungan Balai Guru dan Tenaga Kependidikan (BGTK). Saat ini [ASUMSI] proses pendaftaran peserta, verifikasi berkas, pencatatan kehadiran, penilaian, penerbitan sertifikat, hingga penyusunan pertanggungjawaban keuangan masih berjalan secara terpisah menggunakan formulir daring, spreadsheet, dan grup percakapan. Cara tersebut membuat proses verifikasi berkas lambat, data peserta rawan salah ketik, perhitungan biaya serta pajak memakan waktu lama, dan pimpinan sulit memantau perkembangan kegiatan maupun serapan anggaran secara langsung.

Aplikasi ini menyelesaikan masalah tersebut dengan cara:

- **Menyatukan alur kegiatan dari hulu ke hilir** — mengelola perencanaan, pendaftaran, seleksi, pelaksanaan, keuangan, hingga tindak lanjut dalam satu sistem terpadu.
- **Mempermudah pendaftaran dan validasi peserta** — mencocokkan sasaran GTK dengan data Dapodik/NUPTK setelah verifikasi OTP serta membaca data KTP dari foto secara otomatis untuk mengurangi salah ketik.
- **Mengelola proses belajar dan kelulusan secara rapi** — mencatat kehadiran berbasis sesi menggunakan kode QR dinamis, materi, soal tes, tugas, evaluasi, dan Rencana Tindak Lanjut (RTL) peserta beserta penilaian fasilitator.
- **Menghitung daftar nominatif dan bundel SPJ otomatis** — mengunci pagu anggaran, menghitung uang harian, transportasi, honor, serta pajak per komponen mengikuti alur persetujuan PPK, PPSPM, dan Bendahara.
- **Menyediakan persetujuan dan tanda tangan elektronik** — mempercepat pengesahan surat pemanggilan, surat tugas, dan sertifikat oleh pimpinan atau pelaksana harian (Plh) sekaligus menyediakan verifikasi sertifikat publik.

Tujuan utamanya sederhana: seluruh program peningkatan kompetensi GTK berjalan terintegrasi, transparan, akuntabel, aman, dan terdokumentasi secara digital dari awal hingga pasca-pelatihan.

### Indikator Keberhasilan

| Indikator | Kondisi sekarang | Target |
| --- | --- | --- |
| Waktu verifikasi berkas dan input biodata peserta | ± 5–10 menit per peserta [ASUMSI] | Kurang dari 1 menit per peserta [ASUMSI] |
| Akurasi perhitungan daftar nominatif dan pajak | Sering butuh koreksi manual [ASUMSI] | Seluruh kasus uji perhitungan dari Keuangan cocok sampai rupiah terakhir |
| Kapasitas presensi serentak pada jam sibuk | Rekap daftar hadir manual | Mampu menangani 1.000 peserta melakukan presensi dalam 10 menit tanpa kegagalan [ASUMSI] |
| Waktu penerbitan surat dan sertifikat setelah kegiatan selesai | ± 7–14 hari kerja [ASUMSI] | Maksimal 2 hari kerja [ASUMSI] |

## 2. Requirements

### Kebutuhan Umum

- Platform: Aplikasi web responsif yang dapat diakses melalui browser desktop maupun ponsel oleh seluruh peran.
- Akses: Gabungan internal dan publik terbatas — akun internal (Super Admin, Admin BGTK, Panitia, Fasilitator, Keuangan, Pimpinan/Plh) mendukung penugasan multi-peran; Peserta (GTK) membuat akun dengan verifikasi OTP sebelum memeriksa NUPTK/NIK.
- Cakupan: Satu Balai (BGTK) yang melayani banyak kabupaten/kota, jenjang pendidikan, serta mode kegiatan luring, daring, maupun campuran.
- Penyimpanan: Semua data, dokumen, nilai, dan arsip keuangan tersimpan terpusat dengan jejak audit dan kebijakan masa retensi.
- Bahasa, mata uang, dan waktu: Bahasa Indonesia, Rupiah (IDR), dan zona waktu WIB [ASUMSI].

### Kebutuhan Pengguna & Hak Akses

Satu akun pegawai internal dapat memiliki lebih dari satu peran (multi-peran) sesuai penugasan kegiatan.

| Peran | Deskripsi | Boleh | Tidak boleh |
| --- | --- | --- | --- |
| Super Admin | Pengelola teknis tertinggi dan keamanan sistem | Mengatur konfigurasi sistem & keamanan, integrasi eksternal (Dapodik, OCR, BSrE, WA/email), kebijakan masa retensi data, melihat seluruh jejak audit, membuat/mengelola akun Admin BGTK, serta memulihkan akses akun internal | Menandatangani dokumen secara elektronik atas nama pimpinan; menyetujui atau mencairkan anggaran; mengubah nilai akademik atau memverifikasi berkas peserta |
| Admin BGTK | Pengelola operasional program dan data master | Membuat kegiatan, mengatur jadwal, kuota, sasaran, dan syarat kegiatan, menugaskan panitia, mengatur delegasi Plh Pimpinan, mengelola master wilayah/jenjang/sekolah/profil GTK/tarif/pajak/template dokumen, mengelola akun internal operasional (selain Super Admin), serta memantau presensi, kelengkapan data peserta, dan rekap nilai kegiatan | Menandatangani dokumen secara elektronik atas nama pimpinan; menyetujui pencairan anggaran; mengubah konfigurasi keamanan inti atau menghapus jejak audit |
| Panitia Kegiatan | Pegawai BGTK ber-role Panitia yang ditugaskan pada kegiatan sebagai PJ, Ketua, Anggota, atau Keuangan kegiatan | Mengelola kegiatan yang menjadi tanggung jawabnya sesuai posisi kepanitiaan (PJ, Ketua, Anggota, atau Keuangan kegiatan): jadwal sesi, kuota, sasaran & syarat, verifikasi per berkas, menetapkan peserta/cadangan/pengganti, pembagian kelas, penentuan fasilitator, draf surat, pantau presensi & tugas, kelulusan, ajukan sertifikat, serta menyiapkan pengajuan keuangan kegiatan ke tahap PPK | Mengelola kegiatan lain yang tidak ditugaskan kepadanya; mengubah pagu anggaran DIPA/POK; melakukan persetujuan PPK, pengujian PPSPM, atau pencairan Bendahara |
| Peserta (GTK) | Guru atau tenaga kependidikan peserta program | Daftar akun (OTP), cek sasaran Dapodik/NUPTK, unggah/pindai KTP, lengkapi biodata/rekening/NPWP, unggah dokumen persyaratan (seperti surat tugas), pantau status, konfirmasi hadir/mundur, unduh surat pemanggilan, presensi QR sesi, ikut tes/tugas/survei, unggah klaim transport, pantau pencairan, unduh sertifikat, lapor RTL | Mengubah status verifikasi atau kelulusan sendiri; melihat data sensitif peserta lain |
| Fasilitator | Pengajar pada sesi pelatihan | Melihat jadwal sesi, kelas, dan daftar peserta; mengelola materi pembelajaran dan mengunggah bahan tayang; memvalidasi presensi sesi; menilai soal uraian, tugas, dan RTL peserta | Mengubah kuota kegiatan; memverifikasi pendaftaran awal peserta; menghitung, mengunggah data honor, atau mencairkan dana |
| Keuangan (PPK, PPSPM & Bendahara) | Pengelola anggaran, pengujian, dan pencairan | Memvalidasi pagu dan komitmen DIPA/POK; memverifikasi rekening, NPWP, klaim transport, dan presensi; menghitung nominatif; menyetujui (PPK), menguji (PPSPM), dan membayar/mencairkan (Bendahara); mengembalikan berkas dengan catatan; mengunduh SPJ & ekspor pencocokan SAKTI | Mengubah nilai akademik atau kelulusan peserta; menandatangani sertifikat |
| Pimpinan (Kepala Balai / Kasubbag / Plh) | Pengambil keputusan dan pengesahan | Melihat dashboard statistik, sebaran wilayah, kelulusan, dan serapan anggaran; menyetujui (approve) usulan kegiatan sebelum dibuka (khususnya oleh Kasubbag); menyetujui penetapan peserta; melakukan TTE untuk surat pemanggilan, surat tugas, dan sertifikat (termasuk oleh Plh saat pimpinan definitif berhalangan); mencabut sertifikat bila diperlukan | Mengubah data mentah presensi atau rincian nilai peserta secara langsung |

- Pembuat dan penonaktif akun: Super Admin untuk akun Admin BGTK dan pemulihan akses; Admin BGTK untuk akun internal operasional; Peserta mendaftar mandiri melalui verifikasi OTP.
- Jejak audit: Setiap perubahan status pendaftaran, penetapan kelulusan, koreksi presensi manual, alur keuangan (hitung/verifikasi/PPK/PPSPM/Bendahara), TTE, pencabutan sertifikat, serta setiap unduhan dokumen sensitif dicatat lengkap dengan pelaku, waktu, serta nilai sebelum dan sesudahnya.

### Kebutuhan Fungsional Utama

1. Manajemen kegiatan terpusat: pengaturan jenis, mode (luring/daring), lokasi, jadwal buka-tutup pendaftaran, minimal kehadiran, nilai lulus, sasaran (jenjang, wilayah, jenis GTK), daftar berkas wajib, dan penguncian kuota di level transaksi.
2. Pendaftaran aman dan cerdas: pembuatan akun dengan OTP sebelum cek NUPTK/NIK, pembatasan percobaan cek data, pemindaian foto KTP otomatis, verifikasi per berkas, serta dukungan status berjenjang hingga peserta cadangan dan pengganti.
3. Pelaksanaan pembelajaran berbasis sesi: jadwal sesi (tanggal, jam, JP, fasilitator), presensi kode QR dinamis yang berganti berkala dan berbatas waktu (plus koreksi manual berjejak audit), bank soal tes, tugas, survei evaluasi, serta pelaporan RTL pasca-sertifikat dengan tenggat dan penilai yang jelas.
4. Pengelolaan keuangan bertahap dan SPJ digital: tarif SBM dan aturan pajak bertanggal berlaku, pencatatan pagu/komitmen/realisasi per akun anggaran, klaim perjalanan multi-rute/multi-bukti, perhitungan nominatif per komponen, alur berjenjang `hitung → verifikasi → persetujuan PPK → pengujian PPSPM → pembayaran Bendahara`, template SPD/kuitansi/daftar hadir, bundel SPJ digital, dan ekspor data untuk pencocokan dengan SAKTI.
5. Pengesahan elektronik dan verifikasi publik: dukungan Pelaksana Harian (Plh) Pimpinan, TTE tanpa menyimpan passphrase di sistem, halaman verifikasi sertifikat publik beserta status "dicabut", serta notifikasi WhatsApp dan email.

### Kebutuhan Non-Fungsional

| Aspek | Kebutuhan |
| --- | --- |
| Kecepatan | Halaman daftar dan dashboard merespons maksimal 2 detik; mampu melayani 1.000 peserta melakukan presensi dalam 10 menit [ASUMSI]; proses pembuatan bundel SPJ dan sertifikat massal berjalan di latar belakang |
| Keamanan | Wajib 2FA untuk Super Admin, Admin BGTK, Keuangan (PPK/PPSPM/Bendahara), dan Pimpinan/Plh; enkripsi pada NIK, rekening, NPWP, dan berkas identitas; pencatatan setiap unduhan berkas sensitif; passphrase TTE tidak pernah disimpan (termasuk di antrean); pembatasan percobaan OTP dan cek NUPTK/NIK |
| Retensi & Ketersediaan | Penetapan masa retensi untuk berkas identitas dan arsip SPJ sesuai ketentuan arsip instansi; pencadangan data harian [ASUMSI] |
| Kompatibilitas | Berjalan baik di browser modern pada komputer maupun ponsel |
| Privasi data | Data pribadi peserta dilindungi enkripsi dan hanya dapat diakses sesuai hak akses dan penugasan kegiatan |

### Di Luar Cakupan Versi Pertama (Out of Scope)

- Aplikasi mobile native (Android/iOS) terpisah; akses lewat ponsel menggunakan tampilan web responsif [ASUMSI].
- Pengelolaan multi-balai (lebih dari satu BGTK dalam satu instansi induk) [ASUMSI].
- Transfer dana otomatis langsung ke rekening bank melalui payment gateway; transfer tetap dilakukan bendahara melalui perbankan/SAKTI lalu statusnya diperbarui di sistem [ASUMSI].

### Asumsi & Batasan

- [ASUMSI] Akses API resmi Dapodik dan BSrE (TTE) belum aktif saat perancangan awal, sehingga sistem disiapkan dengan adapter fleksibel dan mode cadangan manual sambil menunggu pengecekan ketersediaan akses resmi.
- [ASUMSI] Posisi RTL ditetapkan sebagai tindak lanjut pasca-sertifikat: e-sertifikat diterbitkan setelah peserta dinyatakan lulus pelatihan, lalu peserta wajib melaporkan RTL sebelum tenggat yang ditentukan untuk dinilai oleh fasilitator penilai.
- [ASUMSI] Rencana rilis dibagi menjadi tiga tahap (V1.0, V1.1, V1.2) dan masing-masing diuji pada kegiatan nyata; khusus modul keuangan dijalankan paralel dengan perhitungan manual hingga cocok sampai rupiah terakhir.

### Pertanyaan Terbuka

| Pertanyaan | Penanggung jawab | Tenggat |
| --- | --- | --- |
| Pengesahan alur pembayaran (PPK, PPSPM, Bendahara), tarif SBM, aturan pajak, dan format ekspor pencocokan SAKTI melalui lokakarya | Keuangan (PPK, Bendahara, PPSPM) | Sebelum pengembangan V1.2 |
| Kepastian akses API Dapodik dan mekanisme resmi BSrE untuk tanda tangan elektronik massal tanpa menyimpan passphrase | Super Admin / Tim Teknis | Sebelum pengembangan integrasi |
| Penetapan masa retensi berkas identitas (KTP/NPWP) dan format baku SPD, kuitansi, daftar hadir, surat, serta sertifikat | Super Admin & Admin BGTK | Sebelum rilis V1.0 / V1.1 |

## 3. Core Features

### A. Fondasi, Akses & Data Master

- **Login, 2FA & Multi-Peran** — Masuk dengan email/username dan kata sandi. Peran Super Admin, Admin BGTK, Keuangan, dan Pimpinan/Plh wajib mengaktifkan autentikasi dua faktor (2FA). Satu akun internal dapat memegang beberapa peran sekaligus.
- **Konfigurasi Sistem, Keamanan & Audit (Super Admin)** — Super Admin mengelola pengaturan keamanan inti, kebijakan masa retensi arsip/berkas identitas, pemantauan seluruh jejak audit (`audit_logs`), pembuatan/penonaktifan akun Admin BGTK, serta pemulihan akses akun internal.
- **Delegasi Plh Pimpinan & Manajemen Akun Operasional (Admin BGTK)** — Admin BGTK mengelola akun internal operasional (selain Super Admin) serta menetapkan Pelaksana Harian (Plh) untuk Pimpinan dengan rentang tanggal berlaku tertentu agar proses persetujuan dan TTE tidak terhambat saat pimpinan definitif berhalangan.
- **Manajemen Kegiatan: Jadwal, Kuota & Syarat (Admin BGTK) + Persetujuan Kasubbag** — Admin BGTK (sebagai Admin Kegiatan) membuat kegiatan (jenis, mode luring/daring, lokasi), mengatur jadwal buka-tutup pendaftaran dan tanggal pelaksanaan, menetapkan kuota beserta penguncian kuota transaksi, menentukan sasaran (jenjang, wilayah, jenis GTK), minimal kehadiran, nilai lulus, daftar berkas syarat wajib, serta menugaskan susunan panitia kegiatan (seluruhnya dari role Panitia) dengan posisi **PJ**, **Ketua**, **Anggota**, dan **Keuangan**. Kegiatan yang diajukan wajib mendapat persetujuan (**approve**) dari **Kasubbag** sebelum statusnya dibuka (`open`) untuk pendaftaran peserta.
- **Pemantauan Presensi, Kelengkapan Data & Nilai (Admin BGTK)** — Admin BGTK dapat melihat rekap presensi peserta per sesi/kelas, memantau status kelengkapan biodata dan berkas pendaftaran peserta, serta melihat rekap nilai (pre-test, post-test, tugas, evaluasi, dan RTL) di seluruh kegiatan.
- **Master Sekolah, Profil GTK, Tarif & Pajak** — Admin BGTK mengelola data sekolah (NPSN), profil GTK (NIP, status ASN/non-ASN, golongan), master wilayah/jenjang, template dokumen (surat pemanggilan, surat tugas, sertifikat, SPD, kuitansi, daftar hadir), serta tabel tarif SBM dan aturan pajak yang memiliki tanggal mulai berlaku.

### B. Pendaftaran, Verifikasi & Penetapan Peserta

- **Pendaftaran Akun dengan OTP & Cek Sasaran** — Calon peserta memverifikasi nomor HP/email menggunakan kode OTP sebelum memeriksa kesesuaian sasaran melalui NUPTK/NIK (dengan batas jumlah percobaan untuk mencegah penyalahgunaan).
- **Pemindaian KTP & Unggah Berkas Terenkripsi** — Peserta memotret/mengunggah KTP untuk pengisian biodata otomatis serta mengunggah dokumen persyaratan kegiatan (seperti **Surat Tugas**); file KTP, NIK, rekening, dan NPWP disimpan terenkripsi.
- **Verifikasi Per Berkas & Siklus Status Lengkap** — Panitia memeriksa tiap berkas syarat dengan status dan catatan per berkas. Siklus status peserta: `draf → diajukan → perlu revisi / valid / ditolak → calon peserta (ditetapkan) / cadangan → konfirmasi hadir → peserta aktif (lewat scan barcode/QR) → lulus / tidak lulus`, ditambah status `mundur` dan `diganti` (mengambil dari daftar cadangan).
- **Penguncian Kuota & Surat Pemanggilan/Tugas** — Saat penetapan peserta, sistem mengunci kuota di level transaksi agar tidak melebihi batas. Setelah komitmen pagu dicek Keuangan dan disetujui Pimpinan/Plh, surat pemanggilan dan surat tugas ditandatangani secara elektronik.

### C. Pelaksanaan Pembelajaran, Presensi & Tindak Lanjut

- **Jadwal Sesi, Kelas, Materi & Bahan Tayang** — Panitia membagi peserta ke dalam kelas dan menyusun jadwal sesi (tanggal, jam, JP, fasilitator). Fasilitator mengelola materi pembelajaran serta mengunggah bahan tayang per kelas/sesi.
- **Presensi & Pembaruan Status via Scan Barcode/QR** — Sistem menyediakan barcode/QR untuk check-in kegiatan dan presensi per sesi (yang berganti berkala dan berbatas waktu). Saat peserta memindai barcode/QR, statusnya otomatis diperbarui (misalnya dari `calon peserta` menjadi `peserta` aktif serta tercatat hadir pada sesi berjalan). Fasilitator/Panitia memvalidasi kehadiran; koreksi manual wajib disertai alasan dan tercatat di jejak audit.
- **Tes Terstruktur, Tugas & Survei Evaluasi** — Pengelolaan bank soal dan opsi jawaban untuk pre-test/post-test, pengumpulan tugas, serta survei evaluasi pelaksanaan beserta penilaian oleh fasilitator.
- **Pelaporan RTL Pasca-Sertifikat** — Setelah pelatihan selesai dan sertifikat terbit, peserta melaporkan pelaksanaan RTL di sekolah sesuai tenggat waktu yang ditetapkan, dan fasilitator penilai yang ditugaskan memberikan penilaian serta umpan balik.

### D. Keuangan, Pengujian & Pertanggungjawaban (SPJ)

- **Pagu, Komitmen & Realisasi Anggaran** — Pengelolaan akun anggaran (`budget_lines`) yang mencatat pagu awal, komitmen saat peserta ditetapkan, dan realisasi setelah pembayaran.
- **Klaim Perjalanan & Kelengkapan Pencairan** — Peserta mengajukan klaim perjalanan yang mendukung beberapa rute dan beberapa bukti transportasi dalam satu perjalanan.
- **Perhitungan Nominatif & Alur Persetujuan Berjenjang** — Sistem menghitung rincian per komponen (`jumlah × tarif SBM` berlaku saat tanggal kegiatan serta potongan pajak per komponen). Alur pembayaran berjalan berjenjang: `hitung → verifikasi → persetujuan PPK → pengujian PPSPM → pembayaran Bendahara`. Setiap tahap dapat mengembalikan daftar dengan catatan perbaikan, dan data terkunci otomatis setelah disetujui.
- **SPD, Kuitansi, Daftar Hadir, SPJ & Ekspor SAKTI** — Menghasilkan dokumen pendukung (SPD, kuitansi, daftar hadir), bundel arsip SPJ digital terstruktur, serta file ekspor data untuk pencocokan dengan aplikasi SAKTI.

### E. E-Sertifikat, Verifikasi Publik & Dashboard

- **TTE Tanpa Simpan Passphrase & E-Sertifikat** — Pimpinan/Plh menandatangani dokumen secara elektronik dengan memasukkan passphrase langsung pada sesi penandatanganan (tidak disimpan di sistem maupun antrean).
- **Halaman Verifikasi Sertifikat Publik** — Siapa saja dapat memindai QR atau memasukkan nomor sertifikat di halaman publik untuk melihat keaslian sertifikat beserta status aktif atau **"dicabut"**.
- **Dashboard Pimpinan & Laporan Wilayah** — Menampilkan statistik pendaftar, sebaran wilayah, tingkat kelulusan, kepatuhan RTL, serta pagu, komitmen, dan realisasi serapan anggaran.

### Ringkasan Fitur & Prioritas

| ID | Fitur | Peran Utama | Prioritas | Tahap Rilis |
| --- | --- | --- | --- | --- |
| F-01 | Login, 2FA Wajib, Multi-Peran & Delegasi Plh | Super Admin, Admin BGTK, Keuangan, Pimpinan | Must | V1.0 |
| F-01B | Konfigurasi Keamanan, Masa Retensi, Audit Log & Pemulihan Akses | Super Admin | Must | V1.0 |
| F-02 | Master Wilayah, Sekolah, Profil GTK & Template Dokumen | Admin BGTK | Must | V1.0 |
| F-03 | Manajemen Kegiatan (Jadwal, Kuota Terkunci, Sasaran, Syarat & Persetujuan Kasubbag) | Admin BGTK, Kasubbag, Panitia | Must | V1.0 |
| F-03B | Pemantauan Presensi, Kelengkapan Data & Rekap Nilai Kegiatan | Admin BGTK | Must | V1.0 |
| F-04 | Pendaftaran Akun OTP, Cek NUPTK/NIK (Rate-Limited) & OCR KTP | Peserta | Must | V1.0 |
| F-06 | Verifikasi Per Berkas & Siklus Status Lengkap (Cadangan/Mundur/Diganti) | Panitia | Must | V1.0 |
| F-07 | Kelas, Jadwal Sesi (JP), Materi & Bahan Tayang, Soal Tes, Tugas & Survei | Panitia, Fasilitator, Peserta | Must | V1.0 |
| F-08 | Presensi QR Dinamis Berbatas Waktu & Koreksi Berjejak Audit | Peserta, Fasilitator, Panitia | Must | V1.0 |
| F-09 | Pengaturan Integrasi & Notifikasi WhatsApp/Email | Super Admin | Should | V1.0 |
| F-10 | TTE Surat & E-Sertifikat (Tanpa Simpan Passphrase) + Mekanisme Massal BSrE | Pimpinan/Plh, Panitia | Must | V1.1 |
| F-11 | Halaman Verifikasi Sertifikat Publik & Status Dicabut | Publik, Pimpinan | Must | V1.1 |
| F-12 | Pelaporan & Penilaian RTL Pasca-Sertifikat (Tenggat & Penilai) | Peserta, Fasilitator | Must | V1.1 |
| F-13 | Dashboard Pimpinan & Laporan Sebaran/Kelulusan/Serapan | Pimpinan/Plh | Must | V1.1 |
| F-14 | Master Tarif SBM & Aturan Pajak Bertanggal Berlaku | Admin, Keuangan | Must | V1.2 |
| F-15 | Pagu, Komitmen, Realisasi Anggaran & Klaim Transport Multi-Bukti | Keuangan, Peserta | Must | V1.2 |
| F-16 | Perhitungan Nominatif Per Komponen & Alur PPK → PPSPM → Bendahara | Keuangan, Pimpinan | Must | V1.2 |
| F-17 | Template SPD/Kuitansi/Daftar Hadir, Bundel SPJ Digital & Ekspor SAKTI | Keuangan | Must | V1.2 |

## 4. User Flow

### Alur 1 — Peserta (GTK) mendaftar hingga sertifikat dan pelaporan RTL (alur terpenting)

1. Peserta membuka website, memilih program yang sedang dibuka, lalu mendaftar akun dan memverifikasi kode **OTP**.
2. Peserta memasukkan NUPTK/NIK (dengan batas percobaan) untuk memeriksa kesesuaian sasaran Dapodik berdasarkan jenjang, wilayah, dan jenis GTK.
3. Peserta memotret/mengunggah KTP → sistem membaca data identitas otomatis dan menyimpannya secara terenkripsi.
4. Peserta melengkapi biodata, mengunggah dokumen persyaratan wajib (termasuk **Surat Tugas**), rekening, dan NPWP, lalu menekan **Ajukan Pendaftaran** (status berubah dari `draf` ke `diajukan`).
5. Jika panitia menandai berkas tertentu `perlu revisi`, peserta memperbaiki berkas tersebut dan mengirim ulang.
6. Setelah status menjadi `calon peserta (ditetapkan)`, peserta melakukan **Konfirmasi Hadir** (atau `mundur` jika berhalangan sehingga kuota diisi peserta `cadangan`).
7. Peserta mengunduh **Surat Pemanggilan** ber-TTE, hadir di kegiatan, lalu melakukan **scan barcode/QR** untuk memperbarui status dari `calon peserta` menjadi `peserta` aktif sekaligus mencatat **Presensi** pada tiap sesi, mengerjakan tes/tugas, mengisi survei, serta mengunggah klaim/bukti transportasi multi-rute bila ada.
8. Setelah dinyatakan `lulus`, peserta mengunduh **E-Sertifikat** ber-TTE (yang keasliannya dapat dicek di halaman verifikasi publik) dan memantau pencairan hak keuangan hingga status dibayar Bendahara.
9. Sebelum tenggat berakhir, peserta mengunggah laporan **RTL** dari sekolahnya untuk dinilai oleh fasilitator penilai.

**Kasus khusus:** Kuota penuh saat penetapan → sistem mengunci kuota di transaksi dan menempatkan pendaftar valid berikutnya ke status `cadangan`; peserta mengundurkan diri → status menjadi `mundur` dan satu peserta `cadangan` dipromosikan dengan status `diganti`.

### Alur 2 — Panitia Kegiatan (PJ, Ketua, Anggota, Keuangan) mengelola seleksi, sesi, presensi, dan lanjut ke keuangan

1. Setelah Admin BGTK membuat kegiatan dan menugaskan susunan panitia (masing-masing ber-role **Panitia** sebagai **PJ**, **Ketua**, **Anggota**, dan **Keuangan**), panitia membuka kegiatan yang menjadi tanggung jawabnya.
2. **Anggota** dan **Ketua** memeriksa berkas pendaftaran satu per satu (`valid`, `perlu revisi` dengan catatan, atau `ditolak`), membagi kelas, menyusun jadwal sesi (JP dan fasilitator), serta menyiapkan draf surat pemanggilan dan surat tugas.
3. **Ketua** dengan pengawasan **PJ** menetapkan peserta lolos (`ditetapkan`) dan daftar `cadangan` dengan penguncian kuota.
4. Selama kegiatan, Panitia memantau presensi QR tiap sesi; bila ada kendala teknis peserta, Panitia/Fasilitator melakukan koreksi presensi manual dengan mengisi alasan yang tercatat di jejak audit.
5. Di akhir pelatihan, **Ketua**/**PJ** menetapkan status `lulus`/`tidak lulus` dan mengajukan penerbitan e-sertifikat, lalu pekerjaan dilanjutkan ke **Keuangan** (panitia bagian keuangan pada kegiatan tersebut) untuk menyiapkan rekap presensi tervalidasi, klaim transport, dan draf nominatif sebelum diproses ke tahap PPK, PPSPM, dan Bendahara.

### Alur 3 — Fasilitator mengelola materi, bahan tayang, presensi sesi, dan menilai

1. Fasilitator masuk ke sistem untuk melihat jadwal sesi mengajar, jumlah JP, kelas, dan daftar peserta.
2. Fasilitator mengelola materi pembelajaran, mengunggah bahan tayang, serta memeriksa/memvalidasi presensi QR pada setiap sesi yang diampunya.
3. Fasilitator menilai soal uraian, tugas, dan laporan RTL pasca-sertifikat sebelum tenggat penilaian berakhir.

### Alur 4 — Keuangan (PPK, PPSPM, Bendahara) mengelola pagu, nominatif, dan SPJ

1. Keuangan memeriksa ketersediaan pagu pada akun anggaran (`budget_lines`) dan mencatat komitmen anggaran sebelum surat pemanggilan diterbitkan.
2. Setelah kegiatan berjalan/selesai, sistem menghitung rincian nominatif per komponen (`jumlah × tarif SBM` bertanggal berlaku dan pajak per komponen) berdasarkan presensi tervalidasi dan klaim perjalanan multi-bukti.
3. Staf Keuangan memverifikasi rekening, NPWP, bukti transport, dan hasil hitungan (`verifikasi`), lalu mengajukan ke **PPK** untuk persetujuan (`persetujuan PPK`).
4. **PPSPM** menguji kelengkapan dan kesesuaian tagihan (`pengujian PPSPM`); bila ada kekurangan, PPSPM/PPK dapat mengembalikan ke tahap sebelumnya dengan catatan perbaikan.
5. Setelah disetujui (data otomatis terkunci), **Bendahara** melakukan pembayaran, memperbarui status pencairan, mengunduh bundel SPJ digital (termasuk SPD, kuitansi, daftar hadir), dan mengekspor data untuk pencocokan dengan **SAKTI**.

### Alur 5 — Pimpinan (Kepala Balai/Kasubbag/Plh) menyetujui kegiatan, penetapan, TTE, dan mencabut bila perlu

1. Pimpinan (Kepala Balai/Kasubbag atau **Plh** yang aktif sesuai rentang delegasi) masuk dengan 2FA dan meninjau dashboard statistik, sebaran wilayah, kelulusan, dan realisasi anggaran.
2. **Kasubbag** memeriksa usulan kegiatan baru dari Admin BGTK (jadwal, kuota, sasaran, syarat, dan susunan panitia) lalu melakukan persetujuan (**approve**) agar kegiatan dapat dibuka, atau mengembalikannya dengan catatan perbaikan.
3. Pimpinan menyetujui daftar penetapan peserta, lalu melakukan TTE pada surat pemanggilan, surat tugas, dan e-sertifikat dengan memasukkan passphrase langsung (tidak disimpan sistem).
4. Apabila ditemukan kekeliruan fatal pasca-terbit, Pimpinan dapat mengubah status sertifikat menjadi **"dicabut"** disertai alasan yang langsung tercermin di halaman verifikasi publik.

### Alur 6 — Super Admin mengelola keamanan, integrasi, audit, dan akun Admin BGTK

1. Super Admin masuk dengan 2FA, memeriksa jejak audit (`audit_logs`) untuk memantau aktivitas sensitif (unduhan berkas, perubahan status, TTE, dan transaksi keuangan).
2. Super Admin mengatur konfigurasi keamanan, masa retensi berkas identitas/SPJ, serta integrasi eksternal (Dapodik, OCR, BSrE, dan gateway notifikasi WhatsApp/email).
3. Super Admin membuat/menonaktifkan akun Admin BGTK dan melakukan pemulihan akses akun internal bila diperlukan.

### Alur 7 — Admin BGTK mengelola kegiatan (jadwal, kuota, syarat), master data, dan delegasi

1. Admin BGTK masuk dengan 2FA, mengelola akun internal operasional beserta multi-peran, serta mengatur delegasi Plh Pimpinan saat dibutuhkan.
2. Admin BGTK mengelola master wilayah, sekolah (NPSN), profil GTK, tarif SBM, aturan pajak bertanggal berlaku, dan template dokumen.
3. Admin BGTK membuat kegiatan baru, mengatur jadwal pendaftaran & pelaksanaan, menetapkan kuota serta syarat berkas/sasaran kegiatan, menugaskan susunan panitia kegiatan (masing-masing ber-role Panitia sebagai **PJ**, **Ketua**, **Anggota**, dan **Keuangan**), lalu mengajukannya untuk disetujui (**approve**) oleh **Kasubbag** sebelum dibuka.
4. Selama dan setelah kegiatan berjalan, Admin BGTK memantau progres kelengkapan data/berkas peserta, rekap presensi tiap sesi, serta daftar nilai peserta.

## 5. Architecture

Aplikasi memakai pola **Vue.js (Frontend) → Laravel API (Backend) → PostgreSQL (Database)** dengan antrean proses latar belakang (Queue Worker) dan dijalankan bersama melalui **Docker Compose**.

```
+------------------+       HTTPS/JSON       +----------------------+       SQL       +----------------+
|   Vue.js Web     | ---------------------> |  Laravel API         | --------------> |   PostgreSQL   |
|  (Browser User)  | <--------------------- | (2FA, RBAC, Rules)   | <-------------- | (Data + Audit) |
+------------------+                        +----------------------+                 +----------------+
                                               |               |
                                    Queue Job  v               v Adapter Integrasi
                                     +---------------+   +-----------------------------+
                                     | Worker & PDF/ |   | Dapodik | OCR | BSrE | WA   |
                                     | SPJ/SAKTI Exp |   | (Tanpa simpan passphrase)   |
                                     +---------------+   +-----------------------------+
```

### Komponen

| Lapisan | Teknologi | Tanggung jawab |
| --- | --- | --- |
| Frontend | Vue.js 3 (Vite, Pinia, Vue Router) | Antarmuka per peran (mendukung pindah konteks multi-peran), form OTP/OCR, pemindai/tampilan QR dinamis, halaman verifikasi sertifikat publik, dan dashboard |
| Backend API | Laravel (PHP 8.x, Sanctum) | Autentikasi + 2FA, pengecekan multi-peran/Plh/penugasan, enkripsi kolom sensitif, penguncian transaksi kuota & pagu, perhitungan nominatif & pajak, ekspor SAKTI |
| Queue & Storage | Laravel Queue (Redis) + Storage Terenkripsi | Pemrosesan OCR, generate PDF (surat, sertifikat, SPD, kuitansi, daftar hadir), bundel ZIP SPJ, notifikasi WA/email, dan manajemen retensi file |
| Database | PostgreSQL | Penyimpanan data relasional, batasan unik (`(program_id, user_id)`, `(session_id, user_id)`), transaksi terkunci, dan `audit_logs` |
| Integrasi Eksternal | Adapter API (Dapodik, OCR KTP, TTE BSrE, WA Gateway/SMTP) | Cek GTK, ekstraksi KTP, tanda tangan elektronik massal/tunggal (tanpa menyimpan passphrase), dan notifikasi |

### Alur Teknis Fitur Terpenting

**A. Pendaftaran OTP, Penguncian Kuota & Enkripsi:**
1. Calon peserta meminta OTP (`POST /api/auth/register-otp`) sebelum diizinkan memanggil cek NUPTK/NIK (`POST /api/dapodik/check`) yang dibatasi oleh rate limiter per IP dan per akun.
2. Data NIK, rekening, NPWP dienkripsi di aplikasi sebelum masuk ke PostgreSQL; file KTP disimpan di storage privat terenkripsi dan setiap akses unduhan dicatat di `audit_logs`.
3. Saat Panitia menetapkan peserta, Backend membuka transaksi database dengan penguncian baris pada `programs` sehingga kuota tidak pernah terlampaui.

**B. Presensi QR Dinamis & Perhitungan Nominatif:**
1. Setiap sesi menghasilkan token QR bertanda waktu (mis. berganti tiap 30–60 detik) yang divalidasi di `POST /api/sessions/{id}/attendances` dengan unique constraint `(session_id, user_id)`.
2. Keuangan memicu kalkulasi nominatif (`POST /api/programs/{id}/nominatives/calculate`); Backend mengambil tarif dari `tariff_rates` dan `tax_rules` yang berlaku pada tanggal kegiatan, menghitung per komponen (`nominative_item_components`), lalu mengunci data setelah disetujui PPK/PPSPM/Bendahara.

**C. TTE Aman & Verifikasi Publik:**
1. Passphrase TTE dikirim langsung dari sesi Pimpinan/Plh ke adapter BSrE saat permintaan tanda tangan dan tidak pernah ditulis ke database, log, maupun payload queue.
2. Halaman publik `GET /api/public/certificates/{verification_code}` hanya mengembalikan informasi non-sensitif (nama, kegiatan, tanggal, status `signed` atau `revoked`).

## 6. Database Schema

**Aturan umum**

- Kolom `id` memakai `uuid`; setiap tabel memiliki `created_at` dan `updated_at`.
- Penamaan tabel dan kolom memakai `snake_case`; tabel berbentuk jamak.
- Batasan unik wajib: `(program_id, user_id)` pada `registrations` dan `(session_id, user_id)` pada `attendances`.
- Nilai uang dan tarif memakai `numeric`, bukan `float`.
- Data sensitif (`nik`, `bank_account_number`, `npwp`) disimpan dalam format terenkripsi di aplikasi.

### 1. users, user_roles & audit_logs — akun, multi-peran, Plh & audit

- `users`: `id` (uuid PK), `name`, `email` (unik), `phone` (diindeks), `password_hash`, `two_factor_secret` (nullable), `two_factor_enabled` (boolean), `is_active` (boolean), `created_at`, `updated_at`.
- `user_roles`: `id` (uuid PK), `user_id` (FK → users), `role` (`enum('super_admin','admin_bgtk','panitia','peserta','fasilitator','ppk','ppspm','bendahara','staf_keuangan','pimpinan','plh_pimpinan')`), `delegated_from_user_id` (uuid FK → users, nullable), `valid_from` (timestamp, nullable), `valid_until` (timestamp, nullable), `is_active` (boolean), `created_at`, `updated_at`.
- `audit_logs`: `id` (uuid PK), `actor_id` (FK → users), `action` (varchar: `status_change`, `manual_attendance`, `file_download`, `tte_sign`, `certificate_revoke`, `finance_transition`), `entity_type` (varchar), `entity_id` (uuid), `before_values` (jsonb, nullable), `after_values` (jsonb, nullable), `notes` (text, nullable), `ip_address` (varchar), `created_at`.

### 2. schools, gtk_profiles, regencies, education_levels, document_templates

- `regencies`: `id` (uuid PK), `code`, `name`, `is_active`, `created_at`, `updated_at`.
- `education_levels`: `id` (uuid PK), `name`, `is_active`, `created_at`, `updated_at`.
- `schools`: `id` (uuid PK), `npsn` (varchar unik), `name`, `regency_id` (FK → regencies), `education_level_id` (FK → education_levels), `is_active`, `created_at`, `updated_at`.
- `gtk_profiles`: `id` (uuid PK), `user_id` (FK → users, unik), `nik_encrypted` (text), `nuptk` (varchar, diindeks), `nip` (varchar, nullable), `employment_status` (`enum('asn_pns','asn_pppk','non_asn')`), `rank_grade` (varchar, nullable — golongan), `school_id` (FK → schools, nullable), `created_at`, `updated_at`.
- `document_templates`: `id` (uuid PK), `type` (`enum('surat_pemanggilan','surat_tugas','sertifikat','spd','kuitansi','daftar_hadir')`), `name`, `file_path`, `is_active`, `created_at`, `updated_at`.

### 3. programs, program_targets, program_requirements, program_committees

- `programs`: `id` (uuid PK), `code` (unik), `title`, `program_type` (varchar), `mode` (`enum('luring','daring','hybrid')`), `location` (varchar), `description` (text), `registration_open_at` (timestamp), `registration_close_at` (timestamp), `start_date` (date), `end_date` (date), `quota` (integer), `min_attendance_pct` (numeric), `passing_score` (numeric), `rtl_due_date` (date, nullable), `status` (`enum('draft','pending_approval','open','ongoing','completed','archived')`), `created_by` (FK → users), `approved_by` (FK → users, nullable — Kasubbag/Plh), `approved_at` (timestamp, nullable), `approval_notes` (text, nullable), `created_at`, `updated_at`.
- `program_targets`: `id` (uuid PK), `program_id` (FK → programs), `regency_id` (FK → regencies, nullable), `education_level_id` (FK → education_levels, nullable), `gtk_type` (varchar, nullable).
- `program_requirements`: `id` (uuid PK), `program_id` (FK → programs), `document_name` (varchar), `is_mandatory` (boolean), `allowed_formats` (varchar).
- `program_committees`: `id` (uuid PK), `program_id` (FK → programs), `user_id` (FK → users — pengguna ber-role `panitia`), `committee_role` (`enum('pj','ketua','anggota','keuangan')`).

### 4. registrations & registration_documents

- `registrations`: `id` (uuid PK), `registration_code` (unik), `program_id` (FK → programs), `user_id` (FK → users), `ktp_image_path_encrypted` (varchar), `ocr_raw_data` (jsonb), `dapodik_snapshot` (jsonb), `status` (`enum('draft','submitted','revision','valid','rejected','selected','waitlisted','confirmed','active_participant','withdrawn','replaced','passed','failed')`), `replaced_by_registration_id` (uuid, nullable), `status_notes` (text, nullable), `created_at`, `updated_at`. **UNIQUE `(program_id, user_id)`**.
- `registration_documents`: `id` (uuid PK), `registration_id` (FK → registrations), `requirement_id` (FK → program_requirements), `file_path` (varchar), `verification_status` (`enum('pending','valid','revision','rejected')`), `verification_notes` (text, nullable), `verified_by` (FK → users, nullable), `retention_until` (date, nullable), `created_at`, `updated_at`.

### 5. classes, sessions, attendances, learning_materials

- `classes`: `id` (uuid PK), `program_id` (FK → programs), `name`, `created_at`, `updated_at`.
- `class_members`: `id` (uuid PK), `class_id` (FK → classes), `registration_id` (FK → registrations).
- `sessions`: `id` (uuid PK), `class_id` (FK → classes), `facilitator_id` (FK → users), `title` (varchar), `session_date` (date), `start_time` (time), `end_time` (time), `jp_count` (numeric), `qr_secret` (varchar), `created_at`, `updated_at`.
- `attendances`: `id` (uuid PK), `session_id` (FK → sessions), `user_id` (FK → users), `method` (`enum('qr_dynamic','manual_correction')`), `checked_in_at` (timestamp), `validation_status` (`enum('pending','validated','rejected')`), `validated_by` (FK → users, nullable), `correction_reason` (text, nullable), `created_at`, `updated_at`. **UNIQUE `(session_id, user_id)`**.
- `learning_materials`: `id` (uuid PK), `class_id` (FK → classes), `uploaded_by` (FK → users), `material_type` (`enum('materi','bahan_tayang')`), `title`, `file_path`, `created_at`, `updated_at`.

### 6. questions, question_options & evaluations_and_tasks

- `questions`: `id` (uuid PK), `program_id` (FK → programs), `task_type` (`enum('pretest','posttest','survey')`), `question_text` (text), `question_format` (`enum('multiple_choice','essay','scale')`), `weight` (numeric), `created_at`, `updated_at`.
- `question_options`: `id` (uuid PK), `question_id` (FK → questions), `option_text` (text), `is_correct` (boolean).
- `evaluations_and_tasks`: `id` (uuid PK), `class_id` (FK → classes), `registration_id` (FK → registrations), `task_type` (`enum('pretest','posttest','task','survey','rtl')`), `submission_path` (varchar, nullable), `answers_json` (jsonb, nullable), `score` (numeric, nullable), `feedback` (text, nullable), `due_at` (timestamp, nullable), `evaluator_id` (FK → users, nullable), `created_at`, `updated_at`.

### 7. tariff_rates, tax_rules, budget_lines, travel_claims

- `tariff_rates`: `id` (uuid PK), `component_type` (`enum('uang_harian','transport','honor_fasilitator','akomodasi')`), `region_scope` (varchar), `unit` (varchar), `amount` (numeric), `effective_from` (date), `effective_to` (date, nullable), `is_active` (boolean).
- `tax_rules`: `id` (uuid PK), `recipient_status` (`enum('asn_gol_1_2','asn_gol_3','asn_gol_4','non_asn_npwp','non_asn_non_npwp')`), `tax_type` (varchar), `rate_pct` (numeric), `effective_from` (date), `effective_to` (date, nullable), `is_active` (boolean).
- `budget_lines`: `id` (uuid PK), `program_id` (FK → programs), `account_code` (varchar — kode akun DIPA/POK), `account_name` (varchar), `ceiling_amount` (numeric — pagu), `committed_amount` (numeric — komitmen), `realized_amount` (numeric — realisasi), `updated_at`.
- `travel_claims`: `id` (uuid PK), `program_id` (FK → programs), `user_id` (FK → users), `origin` (varchar), `destination` (varchar), `claimed_amount` (numeric), `verification_status` (`enum('pending','valid','revision')`), `verified_by` (FK → users, nullable).
- `travel_claim_receipts`: `id` (uuid PK), `travel_claim_id` (FK → travel_claims), `receipt_type` (varchar), `file_path` (varchar), `amount` (numeric).

### 8. financial_profiles, nominative_lists, nominative_items, nominative_item_components

- `financial_profiles`: `id` (uuid PK), `user_id` (FK → users, unik), `bank_name` (varchar), `account_number_encrypted` (text), `account_holder` (varchar), `npwp_encrypted` (text, nullable), `updated_at`.
- `nominative_lists`: `id` (uuid PK), `program_id` (FK → programs), `budget_line_id` (FK → budget_lines), `status` (`enum('calculated','verified','ppk_approved','ppspm_tested','paid','returned')`), `return_notes` (text, nullable), `is_locked` (boolean), `total_gross` (numeric), `total_tax` (numeric), `total_net` (numeric), `spj_bundle_path` (varchar, nullable), `sakti_export_path` (varchar, nullable), `created_at`, `updated_at`.
- `nominative_items`: `id` (uuid PK), `nominative_list_id` (FK → nominative_lists), `user_id` (FK → users), `recipient_role` (`enum('peserta','fasilitator','panitia')`), `gross_amount` (numeric), `tax_amount` (numeric), `net_amount` (numeric), `disbursement_status` (`enum('pending','paid')`), `paid_at` (timestamp, nullable).
- `nominative_item_components`: `id` (uuid PK), `nominative_item_id` (FK → nominative_items), `tariff_rate_id` (FK → tariff_rates, nullable), `component_name` (varchar), `quantity` (numeric), `unit_rate` (numeric), `subtotal` (numeric), `tax_rate_pct` (numeric), `tax_amount` (numeric), `net_amount` (numeric).

### 9. tte_documents & notification_logs

- `tte_documents`: `id` (uuid PK), `program_id` (FK → programs), `user_id` (FK → users, nullable), `doc_type` (`enum('surat_pemanggilan','surat_tugas','sertifikat','spd','kuitansi','daftar_hadir')`), `document_number` (varchar unik), `verification_code` (varchar unik), `file_path` (varchar), `tte_status` (`enum('draft','pending_tte','signed','failed','revoked')`), `signed_by` (FK → users, nullable), `signed_at` (timestamp, nullable), `revoked_by` (FK → users, nullable), `revoked_at` (timestamp, nullable), `revocation_reason` (text, nullable).
- `notification_logs`: `id` (uuid PK), `user_id` (FK → users), `channel` (`enum('whatsapp','email')`), `target` (varchar), `message_summary` (text), `status` (`enum('queued','sent','failed')`), `sent_at` (timestamp, nullable).

## 7. Tech Stack

Proyek ini dibangun dari nol menggunakan arsitektur terpisah antara API dan antarmuka web agar mudah dirawat, diuji per tahap, dan dikembangkan lebih lanjut.

### Frontend

- **Vue.js 3 (Vite), Vue Router & Pinia** — antarmuka responsif dengan dukungan pindah konteks multi-peran dan manajemen state sesi.
- **Chart.js / Apache ECharts** — visualisasi statistik pendaftar, sebaran wilayah, kelulusan, dan serapan anggaran.

### Backend

- **Laravel (PHP 8.x) + Laravel Sanctum + Fortify/2FA** — REST API terstruktur, 2FA wajib untuk peran berisiko tinggi, enkripsi kolom sensitif (`Crypt`), rate limiter OTP/Dapodik, serta Policy per peran dan penugasan kegiatan.
- **Laravel Queue + Redis** — pemrosesan asinkron OCR KTP, pengiriman notifikasi, pembuatan dokumen massal, dan pengemasan ZIP SPJ.
- **DomPDF / Snappy PDF & Maatwebsite Excel/CSV** — render template surat, sertifikat, SPD, kuitansi, daftar hadir, serta ekspor pencocokan SAKTI.

### Database & Deployment

- **PostgreSQL** — penyimpanan relasional dengan dukungan unique constraints, penguncian transaksi (`FOR UPDATE`), `numeric` presisi keuangan, dan `jsonb`.
- **Docker & Docker Compose** — menjalankan layanan Nginx + Vue, PHP-FPM Laravel, Queue Worker, Redis, dan PostgreSQL dengan volume data permanen.

## 8. Rencana Rilis

Pengembangan dibagi menjadi tiga tahap rilis. Setiap tahap diuji langsung pada minimal satu kegiatan nyata sebelum lanjut ke tahap berikutnya.

| Tahap | Ruang Lingkup | Kriteria Uji Nyata |
| --- | --- | --- |
| **V1.0 — Pendaftaran & Pelaksanaan** | Fondasi, 2FA, Multi-peran, Master (Sekolah, GTK, Wilayah), Kegiatan (Sasaran, Syarat, Kuota terkunci), Pendaftaran OTP + Cek Dapodik + OCR KTP, Verifikasi per berkas, Siklus status peserta lengkap, Kelas, Sesi (JP), QR Presensi dinamis, Materi, Soal Tes, Tugas, Survei | Diuji pada 1 kegiatan nyata dari pembukaan pendaftaran hingga selesai pelaksanaan pembelajaran; target beban presensi terpenuhi |
| **V1.1 — Pengesahan TTE, Sertifikat & RTL** | Delegasi Plh Pimpinan, TTE surat & e-sertifikat (tanpa simpan passphrase, konfirmasi mekanisme massal BSrE), Halaman verifikasi sertifikat publik + status dicabut, Pelaporan & penilaian RTL pasca-sertifikat, Dashboard Pimpinan | Diuji pada 1 kegiatan nyata hingga seluruh sertifikat terbit, terverifikasi publik, dan laporan RTL dinilai |
| **V1.2 — Keuangan, SPJ & SAKTI** | Tarif SBM & aturan pajak bertanggal berlaku, `budget_lines` (pagu/komitmen/realisasi), Klaim perjalanan multi-bukti, Nominatif per komponen, Alur PPK → PPSPM → Bendahara, Template SPD/kuitansi/daftar hadir, Bundel SPJ digital, Ekspor SAKTI | Dijalankan paralel dengan perhitungan manual Keuangan pada 1 kegiatan nyata sampai seluruh kasus uji cocok hingga rupiah terakhir |
