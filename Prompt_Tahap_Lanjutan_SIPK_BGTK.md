# Paket Prompt Tahap Lanjutan: SIPK BGTK

Dokumen ini memuat seluruh prompt yang tersisa setelah: autentikasi, Super Admin, Admin BGTK, persetujuan kegiatan, pendaftaran, verifikasi dan penetapan, kelas dan sesi, presensi QR, tes/tugas/survei, kelulusan, fondasi Keuangan, serta TTE surat.

## Cara pakai
1. Simpan **Aturan Umum** di bawah sebagai `docs/AGENT_RULES.md`. Untuk setiap prompt, awali dengan: `Baca dan patuhi docs/AGENT_RULES.md.`
2. Kerjakan **berurutan**. Satu prompt = satu sesi. Setelah lolos: tinjau di browser, jalankan test, lalu `git commit`.
3. Prompt 1 sampai 6 adalah V1.1 dan V1.2 di PRD. Prompt 7 sampai 9 adalah penguatan dan rilis.

## Urutan dan ketergantungan
| No | Tahap | Bergantung pada |
|---|---|---|
| 1 | E-sertifikat, verifikasi publik, pencabutan | Kelulusan, TTE surat |
| 2 | RTL | Sertifikat terbit |
| 3 | Klaim transport | Presensi tervalidasi, tarif |
| 4 | Nominatif dan alur PPK, PPSPM, Bendahara | Klaim, presensi, tarif, pajak, komitmen |
| 5 | SPD, kuitansi, daftar hadir, bundel SPJ, ekspor SAKTI | Nominatif |
| 6 | Monitoring Admin, dashboard Pimpinan, laporan | Semua data di atas |
| 7 | Notifikasi WhatsApp/email dan integrasi asli | Akses dan kredensial resmi |
| 8 | Penguatan keamanan, performa, cadangan, rilis | Semua |
| 9 | Sinkronisasi dokumen dan PRD | Semua |

## Keputusan yang perlu diambil lebih dulu
1. Mekanisme resmi tanda tangan massal BSrE dan akses ke layanannya.
2. Akses API Dapodik dan mesin OCR yang dipakai (perhatikan perlindungan data pribadi).
3. Penyedia WhatsApp resmi (WhatsApp Business API) dan SMTP.
4. Tarif SBM dan aturan pajak berlaku, diisi dari dokumen resmi dan diverifikasi Keuangan.
5. Kasus uji keuangan dari Keuangan (`docs/finance_cases.md`): contoh perhitungan lengkap dengan hasil yang benar sampai rupiah terakhir.
6. Format nomor sertifikat dan surat, serta apakah nomor berasal dari sistem persuratan instansi.
7. Template resmi sertifikat, SPD, kuitansi, dan daftar hadir.
8. Apakah survei wajib bagi kelulusan, dan siapa yang menyetujui pagu.
9. Format berkas ekspor yang diterima SAKTI.

---

## Aturan Umum (`docs/AGENT_RULES.md`)
```
STACK: Laravel 13 fullstack, starter kit Vue (Inertia 3, Vue 3, TypeScript, Tailwind, shadcn-vue, Fortify), PostgreSQL, Redis (atau driver database bila tidak ada), tanpa Docker.

ACUAN: docs/PRD.md (fungsi, peran, skema), docs/DESIGN.md (tampilan), docs/SCREENS.md (daftar layar). Jika instruksi tugas bertentangan dengan PRD, laporkan dulu sebelum mengerjakan. Jika PRD ambigu, tandai sebagai asumsi dan tanyakan.

ATURAN KERJA
- Buat rencana dan rencana migration dulu, tunggu persetujuan saya. Jangan menjalankan migrate:fresh atau menghapus data. Jangan menimpa file tanpa izin.
- Gunakan konvensi dan komponen yang sudah ada (shell, GlassCard, DataTable, StatusBadge, dan lainnya). Warna hanya dari token, light mode saja.
- Otorisasi SELALU di server (Policy/Gate). Menyembunyikan menu tidak cukup.
- Perubahan penting dan aksi sensitif masuk audit log (pelaku, waktu, nilai sebelum dan sesudah, tanpa data rahasia).
- Data sensitif (NIK, rekening, NPWP, berkas identitas) terenkripsi, disamarkan di tampilan, dan tidak masuk log. Berkas sensitif di disk privat dan diunduh lewat route ber-Policy yang mencatat unduhan.
- Operasi yang berpotensi ganda atau serentak memakai transaksi dan penguncian baris. Aksi yang bisa diulang harus idempoten.
- Uang memakai numeric/decimal, tidak pernah float. Pembulatan ke rupiah dengan aturan yang tertulis dan diuji.
- Tanggal disimpan UTC, ditampilkan Asia/Jakarta dengan helper bersama.
- Layanan eksternal diakses lewat interface dan adapter (Mock hanya di local dan testing). Jangan memasang kredensial di kode.
- Fitur milik tahap lain tidak dibuat di luar ruang lingkup tugas.
- Seeder contoh hanya jalan di environment local.

SELESAI JIKA
- Test Pest untuk alur sukses, kegagalan, kasus tepi, dan akses ditolak tiap peran. Larastan, Pint, type check, dan build lolos. Tidak ada error console.
- Tampilan diuji di 360, 768, dan 1280 px. Jika bisa, simpan screenshot ke docs/ui-review/.
- Laporan akhir: perubahan, asumsi, daftar file, catatan untuk docs/BACKEND_TODO.md, lalu berhenti.
```

---

## Prompt 1: E-sertifikat, verifikasi publik, pencabutan
```
Baca dan patuhi docs/AGENT_RULES.md.

Buat fitur e-sertifikat sampai berfungsi penuh (PRD F-10 dan F-11). Pakai ulang interface TteSigner, ManualSigner, FakeSigner, aturan passphrase, penomoran, dan antrean tanda tangan dari tahap TTE surat.

PEMBUATAN
- Dokumen sertifikat sudah dibuat sebagai pending saat Ketua/PJ mengajukan. Lengkapi: render PDF dari template sertifikat aktif (placeholder: nama, kegiatan, tanggal, jumlah JP, nomor, QR verifikasi), lewat antrean.
- Hanya untuk peserta berstatus passed dengan kelulusan final.
- Pratinjau, buat ulang sebelum ditandatangani, dan penguncian setelah masuk antrean TTE.

TTE (Pimpinan atau Plh aktif)
- Gunakan antrean tanda tangan yang sama dengan surat, dengan filter jenis sertifikat dan kegiatan. Penandatanganan massal dengan batching dari browser. Passphrase tidak disimpan di mana pun (database, antrean, session, cache, log, audit).
- Kelola kegagalan sebagian dan ulangi hanya yang gagal.

PESERTA
- Di Kegiatan Saya: status sertifikat, pratinjau, unduh PDF, tautan dan QR verifikasi. Notifikasi dalam aplikasi saat terbit.

VERIFIKASI PUBLIK
- Halaman Cek Sertifikat memakai data asli tte_documents. Tampilkan hanya jenis dokumen, nama, kegiatan, tanggal, status (valid, dicabut, tidak ditemukan). Rate limiter tetap aktif. Kode tidak mudah ditebak. Pencarian tidak membocorkan keberadaan data lewat perbedaan waktu respons.

PENCABUTAN DAN PENERBITAN ULANG
- Pimpinan/Plh mencabut dengan alasan wajib dan konfirmasi. Status revoked, tercatat revoked_by, revoked_at, revocation_reason, dan masuk audit log. Peserta dan Panitia diberi notifikasi.
- Penerbitan ulang membuat dokumen baru dengan nomor baru, bukan menimpa dokumen lama. Dokumen yang dicabut tidak bisa dipulihkan menjadi valid.
- Kelulusan yang sudah memiliki sertifikat signed tidak dapat dibuka kembali tanpa mencabut sertifikatnya.

SELESAI JIKA: sesuai Aturan Umum. Test mencakup render, TTE sukses dan gagal sebagian, passphrase tidak bocor, verifikasi (valid, dicabut, tidak ditemukan), pencabutan, penerbitan ulang, dan akses ditolak.
```

---

## Prompt 2: Laporan RTL (rencana tindak lanjut)
```
Baca dan patuhi docs/AGENT_RULES.md.

Buat fitur RTL sampai berfungsi penuh (PRD F-12). Gunakan evaluations_and_tasks dengan task_type rtl dan programs.rtl_due_date.

PESERTA
- Hanya peserta lulus dengan sertifikat terbit. Form laporan: judul, uraian rencana dan pelaksanaan, hasil, unggah bukti (beberapa file, validasi isi dan ukuran). Simpan draf, ajukan, ubah sampai tenggat, kunci setelah dinilai.
- State: belum dikirim, terkirim, terlambat, dinilai, perlu revisi. Tampilkan tenggat dan sisa hari.

PENILAIAN
- Fasilitator menilai RTL peserta pada kelas yang diampu: skor (rentang jelas), umpan balik, minta revisi (satu putaran ulang, tenggat revisi). Antrean belum dinilai dengan prioritas tenggat.
- Perubahan nilai setelah final tercatat di audit log.

PEMANTAUAN
- Panitia (semua posisi): kepatuhan RTL per kegiatan (belum kirim, terkirim, dinilai, terlambat), filter, ekspor Excel.
- Pengingat dalam aplikasi: 7 hari dan 1 hari sebelum tenggat, dan saat terlambat (kanal WhatsApp/email dikerjakan di Prompt 7).
- Data kepatuhan RTL disediakan untuk dashboard Pimpinan (Prompt 6).

ATURAN
- RTL tidak memengaruhi kelulusan atau sertifikat. Catat sebagai asumsi dan konfirmasikan kepada saya.
- Peserta hanya mengakses laporannya. Fasilitator hanya kelas yang diampunya.

SELESAI JIKA: sesuai Aturan Umum. Test mencakup pengajuan tepat waktu dan terlambat, penguncian, revisi, penilaian, pengingat terjadwal, dan akses ditolak.
```

---

## Prompt 3: Klaim transport
```
Baca dan patuhi docs/AGENT_RULES.md.

Buat fitur klaim perjalanan sampai berfungsi penuh (PRD F-15), memakai travel_claims dan travel_claim_receipts.

PESERTA DAN PENERIMA LAIN
- Hanya peserta aktif pada kegiatan luring atau hybrid yang punya presensi tervalidasi. Fasilitator dan panitia yang perlu transport mengikuti aturan yang sama, diinput oleh Staf Keuangan bila tidak mengakses sistem (jelaskan di rencana).
- Beberapa rute per kegiatan: asal, tujuan, nominal klaim. Setiap rute punya beberapa bukti (jenis, nominal, file).
- Jendela klaim: dibuka dan ditutup dengan tanggal yang diatur Panitia Keuangan atau Staf Keuangan.
- Aturan nominal (asumsi, jelaskan): nominal klaim tidak boleh melebihi total bukti dan tidak melebihi batas tarif transport yang berlaku untuk wilayahnya.

VERIFIKASI
- Panitia Keuangan memeriksa kelengkapan awal dan memberi catatan.
- Staf Keuangan memverifikasi: valid atau revision dengan catatan per klaim. Peserta memperbaiki dan mengajukan ulang. Klaim valid terkunci.
- Pratinjau bukti, status per rute, dan total ringkas.

KEAMANAN
- Bukti di disk privat. Peserta hanya melihat klaimnya. Unduhan dicatat. Audit log untuk perubahan status.

SELESAI JIKA: sesuai Aturan Umum. Test mencakup beberapa rute dan bukti, nominal melebihi batas, jendela ditutup, revisi, penguncian, dan akses ditolak.
```

---

## Prompt 4: Nominatif dan alur PPK, PPSPM, Bendahara
```
Baca dan patuhi docs/AGENT_RULES.md. Siapkan dulu docs/finance_cases.md berisi kasus uji dari Keuangan beserta hasil benar sampai rupiah terakhir. Jangan mengarang angka hasil yang diharapkan: pakai kasus tersebut, dan bila belum ada, berhenti dan minta kepada saya.

Buat nominatif dan alur pembayaran sampai berfungsi penuh (PRD F-14 sampai F-16), memakai nominative_lists, nominative_items, dan nominative_item_components.

PERHITUNGAN (service tersendiri dan dapat diuji)
- Panitia Keuangan menyiapkan draf (status calculated). Sumber data: presensi tervalidasi (jumlah hari), sesi dan JP fasilitator, klaim transport valid, tarif dan aturan pajak yang berlaku pada tanggal kegiatan, status penerima (ASN golongan, non-ASN dengan atau tanpa NPWP).
- Komponen: uang harian, transport, honor fasilitator, akomodasi bila ada. Setiap komponen memiliki jumlah, tarif satuan, subtotal, tarif pajak, pajak, dan neto. Pajak diterapkan per komponen sesuai tax_rules (komponen yang tidak dikenai pajak bertarif 0). Tarif pajak hanya dari tabel tax_rules, tidak ditulis di kode.
- Aturan pembulatan tertulis (ke rupiah, satu aturan konsisten), total daftar sama dengan jumlah item. Rincian dapat ditelusuri ke sumbernya.
- Peringatan: tarif tidak ditemukan, data penerima belum terverifikasi, tarif ganda pada masa berlaku, dan melebihi sisa anggaran.

ALUR (satu arah, dengan kembalikan di setiap tahap)
calculated, lalu verified (Staf Keuangan), ppk_approved (PPK), ppspm_tested (PPSPM), paid (Bendahara per item). Pengembalian (returned) wajib disertai catatan dan kembali ke tahap penyusun. Daftar terkunci (is_locked) setelah ppk_approved. Perubahan setelah itu hanya lewat pengembalian.
- Pemisahan tugas ditegakkan di server: satu orang tidak boleh melakukan dua tahap berurutan walau memegang beberapa peran (misalnya PPK dan Bendahara).
- Pembayaran: Bendahara menandai per item (paid, paid_at), dan realisasi di budget_lines bertambah dalam transaksi yang sama. Realisasi tidak boleh melebihi pagu. Komitmen yang bersangkutan dikonversi ke realisasi.
- Pemrosesan serentak tidak boleh membayar dua kali.

TAMPILAN
- Daftar nominatif, rincian komponen per penerima, linimasa tahap, catatan pengembalian, total bruto, pajak, neto, dan perbandingan dengan sisa anggaran. Nomor rekening dan NPWP disamarkan.
- Dashboard Keuangan menampilkan antrean per peran.

SELESAI JIKA: sesuai Aturan Umum. Test memakai kasus di docs/finance_cases.md (hasil harus sama sampai rupiah terakhir), ditambah pemisahan tugas, penguncian, pengembalian, pembayaran ganda serentak, realisasi melebihi pagu, dan akses ditolak.
```

---

## Prompt 5: SPD, kuitansi, daftar hadir, bundel SPJ, ekspor SAKTI
```
Baca dan patuhi docs/AGENT_RULES.md.

Buat dokumen pertanggungjawaban sampai berfungsi penuh (PRD F-17).

DOKUMEN
- Template HTML/Blade untuk SPD, kuitansi, dan daftar hadir dari document_templates aktif, dirender DomPDF. Dokumen per penerima atau per daftar sesuai jenisnya. Daftar hadir diambil dari presensi tervalidasi.
- Nomor dokumen dan verification_code memakai service yang sama. Pembuatan massal lewat antrean.
- Dokumen resmi yang membutuhkan tanda tangan basah atau TTE dicatat statusnya dengan ManualSigner (tanpa mengarang jalur tanda tangan baru).

BUNDEL SPJ
- Untuk daftar yang sudah paid: kumpulkan nominatif, SPD, kuitansi, daftar hadir, dan bukti klaim ke dalam satu ZIP per kegiatan, dibuat lewat antrean dengan indikator progres. Simpan di nominative_lists.spj_bundle_path pada disk privat. Pengunduhan dicatat.
- Pemeriksaan kelengkapan: daftar item yang belum punya dokumen atau bukti.

EKSPOR SAKTI
- Ekspor Excel/CSV untuk pencocokan dengan SAKTI (nominative_lists.sakti_export_path). Format kolom belum diketahui. Buat pemetaan kolom yang bisa dikonfigurasi, dan tandai format default sebagai asumsi untuk saya konfirmasi.

AKSES
- Dibuat dan diunduh oleh Staf Keuangan, PPK, PPSPM, dan Bendahara sesuai tahap. Panitia Keuangan melihat status. Peserta hanya melihat kuitansi miliknya.

SELESAI JIKA: sesuai Aturan Umum. Test mencakup render, ZIP lengkap dan tidak lengkap, ekspor dengan pemetaan, dan akses ditolak.
```

---

## Prompt 6: Monitoring Admin, dashboard Pimpinan, laporan
```
Baca dan patuhi docs/AGENT_RULES.md.

Ganti semua kartu "Segera hadir" pada dashboard dengan data asli, dan buat laporan (PRD F-03B dan F-13). Tidak ada data baru yang diada-adakan.

ADMIN BGTK (baca saja, semua kegiatan)
- Monitoring presensi per kegiatan, kelas, dan sesi.
- Kelengkapan data peserta dan berkas wajib.
- Rekap nilai: pretest, posttest, tugas, nilai akhir, RTL.

PIMPINAN/PLH
- Dashboard: pendaftar, sebaran wilayah dan jenjang, kelulusan, kepatuhan RTL, pagu, komitmen, realisasi dan serapan, antrean persetujuan dan TTE.
- Laporan per kegiatan dan per periode, filter wilayah dan jenjang, ekspor Excel dan PDF.

DASHBOARD PERAN LAIN
- Peserta, Panitia (per posisi), Fasilitator, Keuangan, dan Super Admin diperbarui dengan data nyata. "Perlu tindakan saya" selalu menampilkan tindakan konkret dengan jumlah.

PERFORMA
- Query teragregasi dengan indeks yang tepat, tanpa N+1, cache ringkasan dengan masa berlaku singkat, widget berat memakai deferred props, ECharts dimuat lazy. Laporkan waktu muat sebelum dan sesudah dengan data seeder besar (misalnya 2.000 peserta).
- Data lintas wilayah hanya untuk peran yang berhak.

SELESAI JIKA: sesuai Aturan Umum. Test memastikan angka dashboard sama dengan data sumber dan akses ditolak tiap peran.
```

---

## Prompt 7: Notifikasi WhatsApp/email dan integrasi asli
```
Baca dan patuhi docs/AGENT_RULES.md.

Hubungkan kanal notifikasi dan integrasi eksternal. Kerjakan HANYA bagian yang dokumentasi API resmi dan kredensialnya sudah tersedia. Bagian lain tetap memakai mock, dicatat di docs/BACKEND_TODO.md, dan jangan menebak endpoint atau format.

NOTIFIKASI (notification_logs)
- NotificationService dengan kanal dalam aplikasi, email (SMTP), dan WhatsApp (adapter). Antrean, percobaan ulang dengan jeda, status queued/sent/failed, ringkasan pesan tanpa data sensitif.
- Kegiatan yang sudah mengirim notifikasi dalam aplikasi (jadwal, hasil, surat terbit, pengingat RTL, penetapan) ditambah kanal ini, dengan template pesan yang bisa diatur Super Admin.
- Pengiriman OTP asli lewat OtpSender (WhatsApp atau email) dengan kode berhash, masa berlaku, dan pembatasan sudah ada. Jangan mencatat kode OTP.
- Gunakan penyedia WhatsApp resmi. Hindari gateway tidak resmi yang berisiko diblokir. Jelaskan pilihan sebelum memasang.
- Pengguna yang gagal dikirimi pesan tetap melihat notifikasi di aplikasi.

INTEGRASI (pengaturan Super Admin, kredensial terenkripsi)
- Dapodik: adapter sungguhan di balik DapodikService, memakai respons terstruktur, batas waktu, percobaan ulang terbatas, dan snapshot hasil. Gangguan layanan memunculkan jalur isi manual yang sudah ada.
- OCR KTP: adapter sungguhan di balik OcrService. Pertimbangkan perlindungan data pribadi: jelaskan di mana gambar diproses, jangan mengirim data ke pihak ketiga tanpa persetujuan saya, dan hapus gambar sementara.
- BSrE: lengkapi BsreSigner sesuai dokumentasi resmi, tetap tanpa menyimpan passphrase. Jika mekanisme massal belum dikonfirmasi, pertahankan ManualSigner.
- Uji koneksi, status terakhir, dan mode manual per integrasi di halaman Super Admin. Jangan menampilkan rahasia, dan catat perubahan konfigurasi di audit log.

SELESAI JIKA: sesuai Aturan Umum. Test memakai fake HTTP untuk sukses, timeout, gagal, dan percobaan ulang. Kredensial tidak muncul di log atau respons.
```

---

## Prompt 8: Penguatan keamanan, performa, cadangan, rilis
```
Baca dan patuhi docs/AGENT_RULES.md.

Lakukan penguatan menyeluruh sebelum uji pada kegiatan nyata. Mulai dengan audit dan laporan temuan (docs/HARDENING.md), tunggu persetujuan, baru perbaiki.

KEAMANAN
- Tinjau terhadap OWASP Top 10: akses objek antar peran dan antar kegiatan (IDOR), mass assignment, validasi unggahan (tipe isi, ukuran, nama file, path traversal), XSS, CSRF, SSRF pada adapter, penyimpanan rahasia, pesan error, header keamanan dan CSP, cookie aman.
- Pastikan setiap route sensitif memiliki Policy. Buat test yang menelusuri seluruh route dan memastikan tidak ada route tanpa otorisasi atau throttle yang seharusnya ada.
- Pemaksaan 2FA di server untuk Super Admin, Admin BGTK, Keuangan (PPK, PPSPM, Bendahara, Staf), Pimpinan, dan Plh.
- Pastikan NIK, rekening, NPWP, dan berkas identitas terenkripsi, tidak ada di log, dan unduhannya tercatat. Cek dengan pencarian pada log dan dump database uji.
- Pindai kerentanan dependensi (composer audit, npm audit) dan laporkan.

DATA DAN CADANGAN
- Job retensi sesuai pengaturan Super Admin (hapus atau anonimkan berkas identitas dan data yang melewati masa simpan), dengan jejak audit.
- Cadangan database terjadwal dan cadangan berkas privat, terenkripsi. Dokumentasikan pemulihan dan uji pemulihan pada salinan. Tetapkan target RPO dan RTO bersama saya.

PERFORMA
- Indeks pada kolom pencarian dan filter, hilangkan N+1, antrean untuk pekerjaan berat. Uji beban presensi: 1.000 peserta memindai QR dalam 10 menit (angka contoh, konfirmasi target dengan saya) dan laporkan hasilnya.
- Pastikan kunci baris dan constraint unik mencegah presensi, komitmen, dan pembayaran ganda dalam permintaan serentak.

OPERASIONAL TANPA DOCKER
- Panduan penerapan di server: Nginx, PHP-FPM, Supervisor untuk queue worker dan scheduler, Redis, PostgreSQL, HTTPS, pengaturan environment produksi, cache konfigurasi, dan rotasi log.
- Pemantauan error dan kesehatan (endpoint health, pengingat saat antrean macet).
- Nonaktifkan seeder dan akun demo di produksi. Daftar cek rilis.

KUALITAS
- Jalankan CI (test, Pint, Larastan, type check, build) di setiap commit.
- Pemeriksaan aksesibilitas pada alur utama setiap peran, kontras WCAG AA, dan keyboard.
- Skenario UAT per peran di docs/UAT.md untuk satu kegiatan nyata dari pembukaan sampai SPJ, termasuk rencana migrasi data awal dan pelatihan pengguna.

SELESAI JIKA: laporan temuan beserta status perbaikan, semua test lolos, dan daftar risiko yang tersisa.
```

---

## Prompt 9: Sinkronisasi dokumen dan PRD
```
Baca dan patuhi docs/AGENT_RULES.md.

Sinkronkan dokumentasi dengan sistem yang sudah dibangun. Jangan mengubah kode.

1. Bandingkan docs/PRD.md dengan implementasi (skema database, peran, status, alur, route). Buat docs/PRD_CHANGELOG.md: apa yang berbeda, mengapa, dan keputusan yang diambil.
2. Susun docs/PRD_v0.4.md: perbarui arsitektur (Laravel fullstack Inertia, tanpa Docker), tambahan skema (pengumuman, usulan penetapan dan riwayat persetujuan, definisi tugas, pengaturan tes, riwayat komitmen, verifikasi data penerima, jabatan Kasubbag, dan lainnya), aturan bisnis yang diputuskan, serta asumsi yang masih terbuka.
3. Perbarui docs/SCREENS.md sesuai halaman yang ada, dan docs/BACKEND_TODO.md menjadi daftar sisa pekerjaan nyata.
4. Buat docs/ARCHITECTURE.md (diagram alur data, peran dan izin dalam matriks) dan docs/RUNBOOK.md (menjalankan, cadangan, pemulihan, penanganan insiden).
5. Daftar semua asumsi yang masih menunggu keputusan manusia, urut prioritas.
```
