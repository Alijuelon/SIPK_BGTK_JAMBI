# Baseline visual

- `manifest.json` berisi SHA-256 + ukuran **seluruh 435 screenshot** di `docs/ui-review/screens/` (audit 22 Desember 2026, viewport 360×740, 768×1024, 1280×720, 1440×900).
- 44 file `*.png` di direktori ini adalah salinan kunci (`<peran>__<slug>__<viewport>.png`) untuk halaman utama, publik, login, program, verifikasi sertifikat, peserta kosong, admin, keuangan, panitia, pimpinan, settings.
- Screenshot bersifat full-page dan diambil dari aplikasi lokal (`http://localhost:8000`) dengan data fixture fiktif (`tests/e2e/design/seed-audit-data.php`).

## Membandingkan setelah perbaikan

1. Jalankan ulang audit dengan data fixture yang sama.
2. Bandingkan screenshot baru secara piksel dengan baseline (setelah `@playwright/test` tersedia, gunakan `toHaveScreenshot`; sementara ini bisa dibandingkan hash pada `manifest.json` atau alat diff gambar).
3. Perbedaan status 500/404 kosong, menu, dan token warna yang disengaja akan muncul sebagai diff — perbarui baseline hanya setelah perubahan disetujui.

Catatan: temuan global (hydration mismatch, ikon 40px, rail luar palet) memengaruhi banyak halaman sekaligus; lihat `docs/ui-review/REPORT.md` untuk daftar temuan dan prioritas.
