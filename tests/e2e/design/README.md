# Audit desain — harness MCP

Direktori ini adalah perkakas **audit read-only** UI terhadap `DESIGN.md` dan `PRD.md` di root proyek. Tidak ada kode aplikasi yang diubah. Audit dijalankan melalui Playwright MCP (`browser_run_code_unsafe`) karena `@playwright/test`, `@axe-core/playwright`, dan `otplib` tidak dipasang (instruksi user: gunakan MCP yang sudah ada).

## Isi

| Berkas | Fungsi |
|---|---|
| `pages.mjs` | Rencana halaman × 18 peran + fixture ID dari `audit-fixtures.json` |
| `page-audit.js` | Fungsi audit di browser: layout, token/gaya, kontras, a11y, konten, screenshot |
| `build-runner.mjs` | Generator kode runner MCP ke `.runners/run-<peran>.js` |
| `rules.ts` | Parser front matter & bagian teks `DESIGN.md` + enum/status `PRD.md` |
| `seed-audit-data.php` | Seeder fixture audit (idempoten, hanya `APP_ENV=local`) |
| `vendor/axe.min.js` | axe-core 4.10.2 untuk disuntik via `page.addScriptTag` |
| `extract-raw.py` | Ambil data hasil audit dari cookie chunk → `docs/ui-review/raw/<peran>.json` |
| `analyze.py` | Agregasi temuan dari raw JSON |
| `.runners/` | Kode runner yang di-generate `build-runner.mjs` (artefak audit, bukan test mandiri) |

## Hasil audit

- `docs/ui-review/REPORT.md` — laporan utama
- `docs/ui-review/report.json` — data terstruktur (temuan, ringkasan, rubrik 424 record)
- `docs/ui-review/rubric.md` — rubrik 0/1/2 per halaman × viewport + path screenshot
- `docs/ui-review/screens/` — 435 screenshot full-page
- `docs/ui-review/baseline/` — 44 screenshot kunci + `manifest.json` SHA-256 seluruh screenshot
- `docs/ui-review/raw/*.json` — data mentah per peran

## Menjalankan ulang via MCP

1. Pastikan aplikasi lokal berjalan (`http://127.0.0.1:8123` atau `E2E_BASE_URL`, Vite dev di `127.0.0.1:5173`, DB lokal — **jangan** `migrate:fresh`).
2. Generate runner untuk peran tertentu:
   `node tests/e2e/design/build-runner.mjs peserta`
4. Jalankan file `.runners/run-<peran>.js` melalui Playwright MCP `browser_run_code_unsafe`.
   Runner menyimpan screenshot ke `docs/ui-review/screens/<peran>/` dan menulis state ke `/tmp/opencode/audit-raw/` + cookie chunk `audit_*` pada `/__audit`.
5. Ekstrak data mentah:
   `python3 tests/e2e/design/extract-raw.py`
6. Agregasi:
   `python3 tests/e2e/design/analyze.py`

Catatan teknis:
- Login memakai akun seeder nyata `@sipk.test` dengan `SEED_DEFAULT_PASSWORD`. Halaman login butuh waktu hidrasi Vite; runner menunggu ±900 ms lalu memakai `requestSubmit()` pada form.
- `browser_run_code_unsafe` hanya menerima file di dalam root proyek; persistensi di luar sandbox memakai `context.storageState()` ke `/tmp/opencode/audit-raw/`.
- Di lingkungan lokal, 2FA dimatikan sementara lewat `ENFORCE_2FA=false`; production tetap mewajibkan 2FA sesuai peran.
- `/settings/security` membutuhkan konfirmasi kata sandi (`RequirePassword`).

## `npm run test:design`

Belum dapat dijalankan karena test runner Playwright tidak boleh dipasang dan `package.json` tidak diubah. Untuk mengaktifkannya nanti:

```bash
npm i -D @playwright/test @axe-core/playwright
# tambahkan skrip "test:design": "playwright test --config tests/e2e/design/playwright.config.ts"
```

Bukti desain terbaru dapat dijalankan lewat `node tests/e2e/design/proof-design.mjs` (login formulir nyata semua peran × 4 viewport, mengukur tipografi, jarak, tepi, warna, dan menu).

Spesifikasi test perlu memakai `pages.mjs` (daftar peran/halaman), fungsi `page-audit.js` (dieksekusi via `page.evaluate`), dan `vendor/axe.min.js` (via `page.addScriptTag`). Setelah tersedia, jalankan 3× untuk memeriksa kestabilan dan bandingkan screenshot dengan `docs/ui-review/baseline/` (atau bandingkan hash `baseline/manifest.json`).

## Keterbatasan yang diketahui

- Event keyboard nyata (`Tab`/`Esc`) tidak diterima di sesi MCP ini; manajemen fokus hanya diverifikasi via `document.activeElement`.
- Pemeriksaan axe penuh hanya dijalankan pada 1280px; viewport lain memakai pemeriksaan DOM terbatas.
- `APP_DEBUG=true` di lokal menampilkan halaman debug Laravel untuk 500.
- `pages.mjs` sudah dikoreksi untuk path panitia `/panitia/kegiatan/{activity}/pendaftar`; fixture assessment survei belum ada sehingga `/panitia/survei/{id}/hasil` masih 404.
