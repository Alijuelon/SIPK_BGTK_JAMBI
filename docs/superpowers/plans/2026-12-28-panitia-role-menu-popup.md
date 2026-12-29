# Popup Menu Kegiatan Panitia Implementation Plan
> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
**Goal:** Halaman kegiatan menampilkan tombol menu yang membuka popup berisi fitur sesuai posisi Panitia.
**Architecture:** Pertahankan detail dan navigasi halaman role yang ada. Popup hanya mengelompokkan tautan fitur yang telah tersedia dan menggunakan komponen Modal proyek.
**Tech Stack:** Vue 3, TypeScript, Inertia, komponen UI lokal.
**Spec:** `docs/superpowers/specs/2026-12-28-panitia-role-menu-popup-design.md`
## Global Constraints
- Tidak menambah fitur, rute, atau mengubah otorisasi.
- Isi menu mengikuti fitur tersedia per peran serta aksi dokumen yang kompatibel.
- Gunakan pola visual, aksesibilitas, dan komponen yang sudah ada.
## Review Focus
- Aktivitas tanpa sesi atau data tambahan tetap bisa membuka popup; tombol menu tidak bergantung pada data opsional.
- Aksi dokumen yang bergantung pada posisi tidak muncul untuk posisi yang tidak kompatibel.
- Semua tautan yang kini ada di halaman peran tetap tersedia dalam popup.
- Popup dapat dibuka dan ditutup lewat keyboard serta tidak memutus konteks halaman kegiatan.
- Tombol Masuk tetap membuka kegiatan yang dipilih, bukan kegiatan pertama.
---

### Task 1: Menu popup bersama untuk halaman kegiatan peran
**Files:**
- Create: `resources/js/components/PanitiaActivityMenu.vue`
- Modify: `resources/js/pages/Panitia/Pj/Kegiatan.vue`
- Modify: `resources/js/pages/Panitia/Ketua/Kegiatan.vue`
- Modify: `resources/js/pages/Panitia/Anggota/Kegiatan.vue`
- Modify: `resources/js/pages/Panitia/Keuangan/Kegiatan.vue`
**Interfaces:**
- Consumes: kegiatan terpilih `a` dari halaman yang ada.
- Produces: tombol berlabel `Menu kegiatan` yang membuka Modal dan menampilkan tautan fitur yang dipasok per halaman.
- [ ] Tuliskan pemeriksaan kecil yang memastikan tiap halaman mendaftarkan tautan fitur yang saat ini ada, termasuk aksi dokumen yang kompatibel.
- [ ] Jalankan pemeriksaan untuk memastikan kasus hilangnya tautan bisa dideteksi.
- [ ] Buat komponen popup bersama dengan daftar tautan yang diterima lewat props dan tombol aksesibel.
- [ ] Pindahkan seluruh tautan aksi dari empat halaman ke popup masing-masing, pertahankan detail dan data ringkasan di halaman.
- [ ] Jalankan `npm run types:check`, `npm run build`, dan Hallmark sloplint pada lima file UI.
