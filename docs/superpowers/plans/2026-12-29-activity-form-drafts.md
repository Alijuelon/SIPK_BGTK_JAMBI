# Form Kegiatan: Duplikasi Panitia dan Draf Lokal Implementation Plan
> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
**Goal:** Confirm duplicate committee assignments and preserve/reset/restore admin activity form drafts locally.
**Architecture:** Keep behavior in `ActivityForm.vue`; use `localStorage` keyed by new/edit activity and existing reactive state. Keep submission endpoint and payload unchanged except duplicate confirmation.
**Tech Stack:** Vue 3, TypeScript, browser `localStorage`.
**Spec:** `docs/superpowers/specs/2026-12-29-activity-form-drafts-design.md`
## Global Constraints
- Draf hanya tersimpan lokal pada browser/perangkat yang sama.
- Jangan mengubah endpoint atau skema payload server.
- Tampilkan konfirmasi sebelum mengirim jika ID user panitia berulang.
## Review Focus
- JSON draf rusak atau tidak tersedia: form tetap memakai data awal.
- Klik batal pada konfirmasi duplikasi: request tidak dikirim.
- Submit gagal: draf tidak dihapus.
- Kosongkan lalu urungkan: seluruh field dan array pulih serentak.
- Form edit: aksi pemulihan awal mengembalikan snapshot data server, bukan draf terakhir.
---
### Task 1: Duplikasi panitia dan draf lokal
**Files:**
- Modify: `resources/js/pages/AdminBgtk/ActivityForm.vue`
- Test: `tests/js/activity-form-draft.test.ts` (atau lokasi tes JS/TS yang sudah dipakai proyek)
**Interfaces:**
- Draf mencakup `form`, `targets`, `requirements`, dan `committee`.
- Kunci localStorage berbeda untuk pembuatan baru dan setiap ID edit.
- [ ] Tambahkan test/helper assertions untuk deteksi duplikasi ID non-kosong dan siklus snapshot kosongkan/urungkan.
- [ ] Jalankan test baru dan pastikan gagal karena behavior belum ada.
- [ ] Implementasikan konfirmasi duplikasi, autosave/pemulihan lokal, kosongkan/urungkan, restore snapshot awal, dan bersihkan draf hanya pada submit sukses.
- [ ] Jalankan tes yang relevan, `npm run types:check`, build, dan Hallmark `sloplint` scoped pada file Vue.
