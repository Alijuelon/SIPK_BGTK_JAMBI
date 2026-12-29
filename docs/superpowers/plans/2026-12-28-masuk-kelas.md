# Masuk Kelas Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Kartu kegiatan fasilitator hanya punya satu tombol "Masuk Kelas" yang membuka satu halaman kelas dengan menu dinamis (Ringkasan, Materi, Bank Soal, Tugas & LK, Penilaian, Rekap Nilai, RTL).

**Architecture:** `FacilitatorDashboardController@show` tetap melayani `/fasilitator/kelas/{activity}/{class?}` dan JSON detail yang sudah ada. Query `?menu=` memilih section; controller memakai payload builder dari controller fitur yang sudah ada, lalu `ClassDetail.vue` merender komponen fitur itu di area konten yang sama. `Classes.vue` menyisakan satu tombol "Masuk Kelas".

**Tech Stack:** Laravel, Inertia + Vue 3 + TypeScript, Pest.

**Spec:** Permintaan pengguna "Masuk Kelas" (disetujui lewat brainstorming).

## Global Constraints

- Jangan ubah respons JSON `GET /fasilitator/kelas/{activity}/{class?}` (dipakai `ClassDetailModal` di Riwayat).
- Jangan hapus halaman fitur lama; deep link dan peran panitia tetap berjalan.
- Menu valid: `ringkasan`, `materi`, `bank-soal`, `tugas`, `penilaian`, `rekap-nilai`, `rtl`; nilai lain jatuh ke `ringkasan`.
- Session materi harus session kelas yang diampu; session asing jatuh ke session pertama kelas.
- Tidak ada dependency baru.

## Review Focus

- Session `?session=` dari kelas lain tidak boleh membocorkan/mengubah data; fallback ke session kelas.
- Menu tak dikenal tidak boleh error 500; fallback `ringkasan`.
- Aksi fitur (unggah materi, buat soal/tugas, nilai, kirim rekap) tetap mengarah ke URL halaman kelas saat dirender embedded.
- Kelas selesai (`read_only`) tetap bisa dibuka; aksi tulis mengikuti aturan controller lama.
- JSON detail tetap tanpa field shell (`menu`, `section`).

---

### Task 1: Section payload dan menu routing di controller kelas

**Files:**
- Modify: `app/Http/Controllers/FacilitatorDashboardController.php`
- Modify: `app/Http/Controllers/FacilitatorController.php`
- Modify: `app/Http/Controllers/AssessmentManagementController.php`
- Modify: `app/Http/Controllers/TaskDefinitionController.php`
- Modify: `app/Http/Controllers/AssessmentGradingController.php`
- Modify: `app/Http/Controllers/RtlController.php`
- Test: `tests/Feature/FacilitatorDinamisTest.php`

- [ ] Tambah test: tiap `menu` mengembalikan component `Facilitator/ClassDetail` dengan `menu` dan `section` yang sesuai; session materi bisa dipilih; session kelas lain fallback; menu asing fallback `ringkasan`.
- [ ] Jalankan test, pastikan gagal.
- [ ] Ekstrak payload builder publik di controller fitur (`materialsPayload`, `payload`, `queuePayload`, `recapPayload`, `facilitatorPayload`), lalu panggil dari `show`.
- [ ] Jalankan test, pastikan lulus.

### Task 2: Halaman kelas dinamis dan tombol kartu

**Files:**
- Modify: `resources/js/pages/Facilitator/ClassDetail.vue`
- Modify: `resources/js/pages/Facilitator/Classes.vue`
- Modify: `resources/js/pages/Facilitator/Materials.vue`
- Modify: `resources/js/pages/Panitia/BankSoal.vue`
- Modify: `resources/js/pages/Panitia/Tasks.vue`
- Modify: `resources/js/pages/Facilitator/GradingQueue.vue`
- Modify: `resources/js/pages/Panitia/ScoreRecap.vue`
- Modify: `resources/js/pages/Facilitator/Rtl.vue`

- [ ] `ClassDetail.vue` menampilkan menu `?menu=`, merender `ClassDetailPanel` untuk ringkasan dan komponen fitur embedded untuk menu lain, plus aksi Kirim Rekap/status rekap di header serta pemilih sesi untuk Materi.
- [ ] `Classes.vue` hanya punya tombol "Masuk Kelas" menuju halaman kelas.
- [ ] Halaman fitur menerima prop `embedded` untuk menyembunyikan header/back/navigasi lama dan menjaga tab/filter RTL tetap di halaman kelas.

### Task 3: Verifikasi

- [ ] `php -d memory_limit=1024M vendor/bin/pest --compact`
- [ ] `vendor/bin/pint --dirty` / file diubah
- [ ] `php -d memory_limit=1G vendor/bin/phpstan analyse --no-progress` (file diubah)
- [ ] `npm run types:check`
- [ ] `npm run build` bila perlu memastikan impor Vue valid.
