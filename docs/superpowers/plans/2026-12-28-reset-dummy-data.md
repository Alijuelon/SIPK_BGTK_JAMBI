# Reset Data Dummy SIPK BGTK — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Kosongkan seluruh data lokal kecuali akun Super Admin & Admin BGTK, lalu isi 3 kegiatan dummy (tahap belum / sedang proses / selesai) plus akun panitia (4 posisi) dan fasilitator dengan identitas realistis.

**Architecture:** Satu seeder lokal (`DummyResetSeeder`) yang di-run manual, tidak dihubungkan ke `DatabaseSeeder`. Seeder menghapus semua tabel data (FK dimatikan), menjalankan `RoleSeeder` untuk data referensi, memastikan dua akun kunci tetap, lalu membuat akun baru + 3 kegiatan beserta komite/kelas/sesi.

**Tech Stack:** Laravel 13, MySQL (lokal) / SQLite in-memory (test), Pest.

**Spec:** Keputusan desain disetujui di percakapan (reset operasional+master, 3 tahap kegiatan, 4 panitia + 1 fasilitator, email @bgtk.go.id, NIP/NUPTK fasilitator, siap uji alur).

## Global Constraints
-Seeder hanya jalan di `local`/`testing`; throw `RuntimeException` di production.
- Sandi akun baru = `config('sipk.seed.default_password')` (`SEED_DEFAULT_PASSWORD`); kosong → throw.
- Akun kunci: `super.admin@sipk.test` (super_admin), `admin.bgtk@sipk.test` (admin_bgtk). Baris `users` & `user_roles` mereka dipertahankan utuh.
- Email baru domain `@bgtk.go.id`; `tipe_user='internal'`; `must_change_password=false`; `is_active=true`; terverifikasi.
- Fasilitator punya `gtk_profiles` (nip, nuptk, employment_status, rank_grade, school_id). Panitia tidak.
- 3 kegiatan: `open`/`approved` (belum), `ongoing` (sedang), `completed` (selesai). Kode `KEG-2026-00x`.
- Tiap kegiatan: 4 komite (pj/ketua/anggota/keuangan), 1 kelas "Kelas A", 3 sesi dgn fasilitator, bobot nilai.
- Tidak membuat peserta, nilai, pagu, atau assessment.

## Task 1: Seeder + test

**Files:**
- Create: `database/seeders/DummyResetSeeder.php`
- Test: `tests/Feature/DummyResetSeederTest.php`

**Interfaces:**
- Consumes: `RoleSeeder`, `App\Models\{User,Activity,ActivityClass,ClassSession}`, `App\Models\UserRole`, `DB`, `Schema`.
- Produces: `DummyResetSeeder::run()` idempoten; seeder dapat dipanggil via `php artisan db:seed --class=DummyResetSeeder`.

- [x] **Step 1: Tulis test gagal** `tests/Feature/DummyResetSeederTest.php` (RefreshDatabase, set `config('sipk.seed.default_password')`). Assertion: 7 user (2 kunci dipertahankan + 5 baru), peran benar, fasilitator punya gtk_profile, 3 kegiatan dengan status open/ongoing/completed, 12 komite, 3 kelas, 9 sesi, idempoten (run 2x → jumlah sama).
- [x] **Step 2: Jalankan test, verifikasi GAGAL** (`DummyResetSeeder` belum ada).
- [x] **Step 3: Implementasi `DummyResetSeeder`** — wipe (FK off), RoleSeeder, pastikan akun kunci, buat 5 akun, foundation (kota+sekolah), 3 kegiatan + komite/kelas/sesi/bobot.
- [x] **Step 4: Jalankan test, verifikasi LULUS.**
- [x] **Step 5: Jalankan seeder di DB lokal** `php artisan db:seed --class=DummyResetSeeder --force`.
- [x] **Step 6: Verifikasi data lokal** (jumlah user/kegiatan/komite/kelas/sesi via tinker).
