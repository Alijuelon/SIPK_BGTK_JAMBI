# Klaim Transport Panitia Keuangan Implementation Plan
> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
**Goal:** Tampilkan klaim transport aktual sebagai tabel dinamis pada beranda Keuangan panitia.
**Architecture:** Controller memetakan klaim untuk activity IDs yang sudah diotorisasi menjadi satu row per route. Vue menampilkan row dari props, dengan status kosong dan layout mobile bertumpuk.
**Tech Stack:** Laravel, Inertia, Vue 3, TypeScript, Tailwind.
**Spec:** `docs/superpowers/specs/2026-12-28-panitia-finance-transport-claims-design.md`
## Global Constraints
- Jangan tampilkan klaim di luar kegiatan yang ditugaskan kepada role Keuangan.
- Satu baris per item route; hanya klaim dengan rincian transport.
- Tanpa pencarian, filter, aksi, rute, atau dependency baru.
- Gunakan token dan pola SIPK BGTK; tabel berubah menjadi label-nilai pada layar sempit.
## Review Focus
- Kegiatan tanpa klaim transport: hasil kosong dengan pesan yang jelas.
- Rute malformed/null: tidak merusak render; tidak membuat row palsu.
- Klaim lintas kegiatan yang tidak ditugaskan: tidak ikut payload.
- Claim tanpa nama user / route endpoint yang kosong: tampilkan fallback aman, tidak error.
- Klaim dengan beberapa route: setiap route muncul tepat sekali.
---

### Task 1: Payload klaim transport terotorisasi
**Files:**
- Modify: `app/Http/Controllers/RoleDashboardController.php`
- Test: `tests/Feature/RoleDashboardControllerTest.php` (atau file test panitia yang sudah tersedia)
**Interface:** Tambahkan prop `transportClaims`, list berisi `activity_title`, `claimant_name`, `from`, `to`, `amount`, `status`.
- [ ] Tulis test yang memastikan tiap route klaim pada activity yang ditugaskan muncul, rute klaim yang bukan transport/tidak ada tidak muncul, dan data activity lain tidak ikut.
- [ ] Jalankan test dan pastikan gagal karena prop belum tersedia.
- [ ] Query klaim berdasarkan activity IDs hasil otorisasi yang sudah dipakai controller, decode `routes` dengan aman, lalu map setiap route menjadi row; jaga status klaim dan nominal dari data asli.
- [ ] Jalankan test terkait dan pastikan lulus.

### Task 2: Tabel responsif di halaman Keuangan
**Files:**
- Modify: `resources/js/pages/Panitia/Keuangan.vue`
**Interface:** Terima `transportClaims` dari Task 1; format nominal dengan `formatRupiah` dan status dengan pola status yang tersedia.
- [ ] Tambah assertion/tes komponen bila harness Vue tersedia untuk kolom data serta empty state.
- [ ] Render tabel dinamis dengan kolom kegiatan, peserta, asal, tujuan, nominal, status; satu row per payload row.
- [ ] Buat tampilan mobile label-nilai bertumpuk tanpa overflow; empty state menyebut belum ada rincian klaim transport.
- [ ] Jalankan lint dan type-check pada file yang berubah.

### Task 3: Verifikasi akhir
- [ ] Jalankan test terkait dan suite test proyek.
- [ ] Jalankan `npm run types:check`, lint file Vue, `npm run build`, dan sloplint pada halaman yang disentuh.
- [ ] Periksa akses query: hanya activity IDs yang terotorisasi menjadi sumber payload.
