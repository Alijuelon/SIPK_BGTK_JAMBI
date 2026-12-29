# Bukti Desain DESIGN.md — 2026-12-23

Skrip: `tests/e2e/design/proof-design.mjs`
Data mentah: `docs/ui-review/design-proof.json` dan `docs/ui-review/design-proof-summary.json`

## Cakupan

- Login melalui formulir nyata (`/login`) untuk 14 akun peran: peserta, panitia PJ/Ketua/Anggota/Keuangan, fasilitator, admin_bgtk, super_admin, staf keuangan, PPK, PPSPM, bendahara, pimpinan, Plh pimpinan (`SEED_DEFAULT_PASSWORD` dari `.env`).
- Viewport wajib: `1280x656`, `1366x768`, `768x1024`, `360x740`.
- Total: 14 akun × 4 viewport = 56 pengukuran, 0 kegagalan; ditambah 42 pengukuran keadaan sidebar menciut.
- Halaman: dashboard peran masing-masing. Pengukuran input (`13px`, tinggi `40px`) di `/settings/profile`; tabel (`th 11px`, `td 12px`) di `/admin-bgtk/accounts`.

## Ringkasan hasil

| Aspek | Target DESIGN.md | Terukur | Status |
|---|---|---|---|
| Judul halaman | 20px | 20px | Lulus |
| Judul kartu | 14px | 14px | Lulus |
| Isi & input | 13px | 13px | Lulus |
| Teks kecil | 12px | 12px | Lulus |
| Kepala tabel | 11px | 11px | Lulus |
| Sel tabel | 12px | 12px | Lulus |
| Tag | 11px | 11px | Lulus |
| Angka statistik | 24px | 24px | Lulus |
| Label menu | 13px | 13px | Lulus |
| Tombol | 13px | 13px | Lulus |
| Body base | ≥ 12px | 13px | Lulus |
| Padding Panel | 6px | 6px | Lulus |
| Padding Card | 16px | 16px | Lulus |
| Inset Card dalam Panel | 7px (6+1 border) | 7px | Lulus |
| Gap grid & antar kartu | 12px | 12px | Lulus |
| Jarak top bar → header halaman | 20px | 20px | Lulus |
| Jarak header halaman → Panel pertama | 12px | 12px | Lulus |
| Tepi kiri konten dari tepi kanan bingkai sidebar | 20px | 20px (terbuka & menciut) | Lulus |
| Judul sejajar tepi kiri kartu putih | 0px | 0px | Lulus |
| Tombol utama sejajar tepi kanan kartu putih | 0px | 0px | Lulus |
| Warna tombol utama | `rgb(59, 111, 212)` | `rgb(59, 111, 212)` | Lulus |
| Warna ungu | 0 | 0 | Lulus |
| Notifikasi di sidebar/drawer/bottom nav | tidak ada | tidak ada | Lulus |
| Lonceng notifikasi top bar | ada (desktop & mobile) | ada | Lulus |

## Login → URL dashboard peran

| Peran | Akun | URL setelah login | Harapan |
|---|---|---|---|
| Peserta | `peserta@sipk.test` | `/dashboard` | `/dashboard` |
| Panitia PJ | `panitia.pj@sipk.test` | `/panitia` | `/panitia` |
| Panitia Ketua | `panitia.ketua@sipk.test` | `/panitia` | `/panitia` |
| Panitia Anggota | `panitia.anggota@sipk.test` | `/panitia` | `/panitia` |
| Panitia Keuangan | `panitia.keuangan@sipk.test` | `/panitia` | `/panitia` |
| Fasilitator | `fasilitator.1@sipk.test` | `/fasilitator/sesi` | `/fasilitator/sesi` |
| Admin BGTK | `admin.bgtk@sipk.test` | `/admin-bgtk` | `/admin-bgtk` |
| Super Admin | `super.admin@sipk.test` | `/super-admin` | `/super-admin` |
| Staf Keuangan | `staf.keuangan@sipk.test` | `/keuangan` | `/keuangan` |
| PPK | `ppk@sipk.test` | `/keuangan` | `/keuangan` |
| PPSPM | `ppspm@sipk.test` | `/keuangan` | `/keuangan` |
| Bendahara | `bendahara@sipk.test` | `/keuangan` | `/keuangan` |
| Pimpinan | `pimpinan.kasubbag@sipk.test` | `/pimpinan` | `/pimpinan` |
| Plh Pimpinan | `plh.pimpinan@sipk.test` | `/pimpinan` | `/pimpinan` |

Semua viewport mencatat `0` error console, `0` error halaman, dan `0` respons HTTP ≥ 400.

## Screenshot

- Sebelum (baseline 2026-12-22): `docs/ui-review/before/` — peserta, admin_bgtk, pimpinan (`1280x720`, `360x740`).
- Sesudah (bukti baru): `docs/ui-review/after/` — peserta, admin_bgtk, pimpinan pada `1280x656`, `1366x768`, `768x1024`, `360x740`.

## Pemeriksaan lain

- `php -d memory_limit=512M vendor/bin/pest`: lulus (termasuk `RoleLoginRedirectTest` 22 test dan `RoleMenuConfigTest`).
- `./vendor/bin/pint --test` untuk file PHP yang diubah: lulus.
- `./vendor/bin/phpstan analyse` untuk file PHP yang diubah: 0 error; baseline global masih 177 error lama (di luar perubahan ini).
- `npm run types:check`: lulus.
- `npm run build`: lulus.
