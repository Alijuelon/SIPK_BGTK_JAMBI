# Admin Activity Table Implementation Plan
> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
**Goal:** Tampilkan daftar kegiatan admin dalam tabel responsif dengan paginasi yang mempertahankan filter.
**Architecture:** Ubah penyajian pada `Activities.vue` saja. Gunakan paginasi server yang sudah dikirim controller dan bungkus tabel dalam area gulir horizontal.
**Tech Stack:** Vue 3, TypeScript, Inertia, Tailwind CSS.
**Spec:** Desain disetujui di percakapan: tabel dengan gulir horizontal, filter/aksi tetap, paginasi server mempertahankan filter.
## Global Constraints
- Jangan ubah endpoint atau perilaku filter dan aksi yang sudah ada.
- Gunakan token dan pola komponen yang sudah ada.
- Tabel tetap bisa dioperasikan dengan keyboard dan layar kecil.
## Review Focus
- Daftar kosong tetap menampilkan empty state yang ada.
- Tombol paginasi mempertahankan query filter dan nonaktif di batas halaman.
- Aksi detail, ubah, ajukan, hapus tetap sesuai status kegiatan.
---
### Task 1: Ganti kartu daftar dengan tabel
**Files:**
- Modify: `resources/js/pages/AdminBgtk/Activities.vue`
**Interfaces:**
- Consumes: `activities`, `pagination`, filter dan handler yang sudah ada.
- Produces: tabel dengan kolom kegiatan, jenis/moda, pelaksanaan, status, pendaftar, dan aksi.
- [ ] Ganti `TaskCard` berulang dengan tabel semantik di wrapper `overflow-x-auto`, pertahankan `EmptyState`, seluruh aksi baris, dan kontrol paginasi.
- [ ] Jalankan pemeriksaan tipe/build proyek dan tes yang relevan; periksa tampilan daftar pada ukuran desktop dan mobile.
