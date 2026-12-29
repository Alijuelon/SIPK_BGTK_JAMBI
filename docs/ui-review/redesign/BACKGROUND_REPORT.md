# Laporan Penerapan Latar Mesh Gradient (Tahap 5 — Background)

Tanggal: 23 Desember 2026

## 1. Ruang lingkup

Menerapkan bagian **Background** `DESIGN.md` ke seluruh aplikasi (publik, autentikasi, dan halaman setelah login). Hanya lapisan latar yang berubah: struktur, ukuran, warna komponen, teks, dan perilaku tidak disentuh. Tidak ada `migrate:fresh`, data tidak dihapus, dan seluruh perubahan mengikuti aturan `docs/AGENT_RULES.md` (warna dari token, mode terang, tanpa ungu, teks UI Indonesia).

## 2. Perubahan

| Berkas | Perubahan |
|---|---|
| `resources/css/tokens.css` | Tambah token `--ds-bg-base-top/mid/bottom` dan `--ds-bg-blob-blue/mint/peach/rose/gold`; hapus token lama `--ds-blob-blue`, `--ds-blob-teal`, `--ds-wave` (tidak dipakai lagi). |
| `resources/css/app.css` | Hapus gradasi + gelombang lama pada `body`/`body::before`; `body` kini fallback `background-color: var(--ds-bg-base-mid)`. Tambah kelas `.app-background` (fixed, inset 0, z-index -1, pointer-events none) berisi linear-gradient 160deg + 5 blob radial-gradient CSS. Registrasi token ke `@theme inline`. Mobile: radius blob ×0,7 dan drift dimatikan. `prefers-reduced-motion` mematikan drift. |
| `resources/js/components/AppBackground.vue` | Komponen baru: satu lapisan latar (container + 5 div blob), `aria-hidden="true"`. |
| `resources/js/layouts/PublicLayout.vue` | Pasang `<AppBackground />`. |
| `resources/js/layouts/AuthLayout.vue` | Pasang `<AppBackground />`. |
| `resources/js/layouts/app/AppSidebarLayout.vue` | Pasang `<AppBackground />` (dipakai `AppLayout` untuk semua halaman setelah login). |
| `resources/js/layouts/StandaloneLayout.vue` | Pasang `<AppBackground />` (halaman Error). |
| `resources/views/app.blade.php` | Warna boot `html` disamakan dengan `--ds-bg-base-mid` (`#E9F1FC`), tetap inline agar tidak berkedip sebelum CSS termuat. |
| `DESIGN.md` | Nilai alpha `bg-blob-*` di front matter dan teks Background diperbarui (lihat 2.1). |
| `tests/e2e/design/page-audit.js` | `baseBg` memakai token `bg-base-mid`; pemeriksaan `offPalette` dan ungu kini juga memindai warna pada `background-image` (stop gradient), sehingga gradient di luar palet/ungu ikut ditolak. Ambang kontras tidak dilonggarkan. |

Tidak ada hex/nilai warna baru di komponen Vue; semua warna berasal dari token di `tokens.css`.

### 2.1 Token latar final

| Token | Nilai | Keterangan |
|---|---|---|
| `bg-base-top` | `#F2F6FF` | sesuai DESIGN.md |
| `bg-base-mid` | `#E9F1FC` | sesuai DESIGN.md |
| `bg-base-bottom` | `#F8F0F3` | sesuai DESIGN.md |
| `bg-blob-blue` | `rgba(91,141,239,0.22)` | awal 0.30 → diturunkan |
| `bg-blob-mint` | `rgba(110,214,200,0.26)` | awal 0.32 → diturunkan |
| `bg-blob-gold` | `rgba(244,205,110,0.16)` | awal 0.22 → diturunkan |
| `bg-blob-peach` | `rgba(255,196,150,0.22)` | awal 0.34 → diturunkan |
| `bg-blob-rose` | `rgba(247,170,190,0.22)` | awal 0.28 → diturunkan |

Alasan penurunan alpha: pada pengukuran piksel di titik terburuk, tautan primer `#3767CA` 14px di atas latar (mis. "Lihat semua", "Program dibuka", email footer) turun di bawah 4,5:1 saat blob mencapai puncaknya (blue 3,62:1; mint 4,10:1; gold 4,38:1). Sesuai instruksi, yang diredupkan adalah blob, bukan teks. Visual mesh pastel tetap terbaca; posisi dan radius blob sesuai DESIGN.md.

### 2.2 Lapisan latar

- Satu elemen `.app-background`: `position: fixed; inset: 0; z-index: -1`, berada di dalam stacking context `#app` (`position: relative; z-index: 1`), sehingga selalu di belakang konten dan tidak ikut scroll.
- Hanya CSS gradient: linear 160deg (`bg-base-top` 0% → `bg-base-mid` 50% → `bg-base-bottom` 100%) + 5 `radial-gradient(circle closest-side ..., var(--blob-color) 0%, transparent 60%)`. Tanpa gambar, tanpa `filter: blur`.
- Posisi/ukuran: blue 12%/8% r 45vw, mint 88%/12% r 40vw, gold 50%/45% r 26vw, peach 85%/80% r 42vw, rose 10%/88% r 38vw. Mobile (<768px): radius ×0,7.
- Drift blob: `transform` saja, durasi 47–66 detik (`alternate`). Aktif di ≥768px, dimatikan di mobile dan saat `prefers-reduced-motion: reduce`.
- Panel kaca, Card, dan fallback `@supports not (backdrop-filter)` tidak diubah dan tetap berfungsi (kelas `.panel`, `.card-surface`, `.app-rail-frame`, `.app-rail` tidak disentuh).

## 3. Pembuktian kontras teks

### 3.1 Metode

- Halaman: beranda (`/`), login (`/login`), dashboard peserta (`/dashboard`), dashboard panitia (`/panitia`), dashboard admin (`/admin-bgtk`), masing-masing pada 360×800 dan 1280×900.
- Semua elemen teks yang terlihat (406 elemen setelah deduplikasi) diambil; teks warna dibuat transparan, lalu diambil dua screenshot (teks tampil vs transparan) untuk membentuk mask piksel glyph. Untuk setiap piksel glyph, warna latar aktual (termasuk panel kaca yang dikomposisikan) diukur dari screenshot, lalu rasio kontras dihitung terhadap warna teks (alpha dikomposisikan). Nilai yang dilaporkan adalah piksel terburuk pada elemen tersebut. Mask glyph menghindari false positive dari ikon/border di sekitar teks.
- Ambang: 4,5:1 teks normal, 3:1 teks besar (≥24px atau ≥18,66px bold), sesuai WCAG AA.
- "Sebelum" diukur dengan menginjeksikan ulang latar lama (gradasi + wave) pada halaman yang sama sehingga perbandingan setara.

### 3.2 Hasil terburuk per halaman (teks langsung di atas latar / panel kaca)

| Halaman | Lebar | Sebelum | Sesudah | Piksel latar terburuk | Ambang | Elemen |
|---|---:|---:|---:|---|---:|---|
| Beranda | 360 | 4,45 ❌ | **4,65 ✅** | `#ebf0fa` | 4,5 | email footer `info@bgtk...` |
| Beranda | 1280 | 4,44 ❌ | **4,54 ✅** | `#ebedf4` | 4,5 | tautan "Lihat semua" |
| Login (panel kaca) | 360 | 4,79 ✅ | **4,79 ✅** | `#f3f6fc` | 4,5 | "Pilih akun peran..." (12px, muted) |
| Login (panel kaca) | 1280 | 4,79 ✅ | **4,79 ✅** | `#f3f6fc` | 4,5 | "Pilih akun peran..." (12px, muted) |
| Dashboard peserta | 360 | 4,97 ✅ | **5,18 ✅** | `#ffffff` | 4,5 | "Total pendaftaran Anda" |
| Dashboard peserta | 1280 | 4,79 ✅ | **4,79 ✅** | `#f3f6fc` | 4,5 | placeholder pencarian (muted) |
| Dashboard panitia | 360 | 4,82 ✅ | **4,82 ✅** | `#fdf0dc` | 4,5 | "Diproses" (tag ambang) |
| Dashboard panitia | 1280 | 4,79 ✅ | **4,79 ✅** | `#f3f6fc` | 4,5 | placeholder pencarian (muted) |
| Dashboard admin | 360 | 4,82 ✅ | **4,82 ✅** | `#fdf0dc` | 4,5 | "Diproses" (tag ambang) |
| Dashboard admin | 1280 | 4,79 ✅ | **4,79 ✅** | `#f3f6fc` | 4,5 | placeholder pencarian (muted) |

Contoh elemen kunci sesudah:

| Halaman | Elemen | Ukuran | Rasio | Latar terburuk |
|---|---|---|---:|---|
| Beranda 1280 | Judul "Tumbuh bersama..." | 60px/700 | 12,45 ✅ | `#dbe6fa` |
| Beranda 1280 | Subjudul "Kelola program..." | 18px/400 | 6,01 ✅ | `#e9eceb` |
| Login 1280 | Judul "Masuk ke akun" | 24px/700 | 15,65 ✅ | `#ffffff` (Card solid di dalam Panel) |
| Login 1280 | Subjudul "Masukkan email dan kata sandi Anda" | 14px/400 | 7,14 ✅ | `#ffffff` |
| Dashboard peserta 1280 | Judul "Selamat datang..." | 24px/700 | 10,42 ✅ | `#c4d3f5` |
| Dashboard peserta 1280 | Subjudul "Peran aktif: Peserta GTK" | 14px/400 | 4,97 ✅ | `#c8d8f7` |
| Dashboard panitia/admin 1280 | Judul dashboard | 24px/700 | 10,40 ✅ | `#c3d3f5` |

Ringkasan: **406 elemen diperiksa; seluruh teks non-putih lolos** (terendah 4,54:1). Dua kegagalan sebelum (4,44 dan 4,45) kini lolos. Semua teks di panel kaca (auth dan dashboard) ≥ 4,79:1.

### 3.3 Temuan tersisa (di luar latar, sudah ada sebelumnya)

Label navigasi bawah mobile (`Notifikasi`, putih 10px di atas `.app-rail` biru yang disorot gradient putih) terukur 4,20–4,46:1 (sebelum: 4,25:1). Ini berada di permukaan rail komponen (bukan di atas latar/panel kaca) dan sudah gagal sebelum perubahan latar; karena tugas ini hanya latar belakang, komponen tidak diubah. Disarankan ditangani terpisah (mis. kurangi highlight rail atau perbesar label).

## 4. Performa (viewport mobile 360×800, CPU throttle 4×)

Pengukuran serial sebelum/sesudah menghasilkan angka yang berisik karena Vite dev + beban mesin (FCP beranda sesudah bervariasi 640–1.144 ms pada pengulangan). Karena itu dilakukan pengukuran A/B bergantian pada sesi yang sama, dengan latar lama diinjeksikan ulang (7 kali muat, 5 kali scroll per halaman, median):

| Metrik | Beranda — lama | Beranda — baru | Dashboard — lama | Dashboard — baru |
|---|---:|---:|---:|---:|
| FCP (ms) | 812 | 804 | 948 | 820 |
| DCL (ms) | 1187 | 1236 | 1557 | 1295 |
| Load (ms) | 1189 | 1239 | 1557 | 1297 |
| Rata-rata frame scroll (ms) | 17,04 | 17,41 | 19,30 | 19,74 |
| FPS scroll | 58,69 | 57,44 | 51,81 | 50,66 |
| Frame >25ms (dari 90/38) | 2 | 4 | 6 | 7 |

Kesimpulan performa:
- Muat halaman: tidak ada regresi berarti (selisih dalam rentang noise dev server).
- Kelancaran scroll: setara dengan latar lama (selisih <1,5 fps, dalam variasi antar-pengulangan). Menguji lapisan latar disembunyikan menghasilkan 54,3 fps pada dashboard — menunjukkan sisa jitter dashboard berasal dari beban/komponen lain, bukan dari lapisan latar. Karena itu **drift dimatikan di mobile** dan dimatikan secara otomatis pada `prefers-reduced-motion`; di desktop drift tetap aktif (47–66 detik, transform saja).

## 5. Audit desain

- `rules.ts` sudah membaca token `bg-base-*` dan `bg-blob-*` dari front matter `DESIGN.md` (39 warna palet).
- `page-audit.js`: `baseBg` = `bg-base-mid`; warna di dalam `background-image` (linear/radial gradient) kini diperiksa terhadap palet dan aturan ungu. Uji sisipan membuktikan gradient ungu `#8b5cf6` (hue 258) terdeteksi sebagai `offPalette` + `purple`, sedangkan gradient blob biru tidak menjadi false positive. Ambang kontras tidak diubah.
- Runner 18 peran diregenerasi (`.playwright-mcp/audit-runs/`) memakai aturan baru. Sweep ulang dijalankan untuk 4 peran: **publik (44 audit halaman), peserta (56), admin_bgtk (40), panitia_pj (76)** → **0 masalah** (0 off-palette, 0 ungu, 0 kontras, 0 error).
- Pemeriksaan statis: tidak ada hue 250–310 (saturasi >15%) di `tokens.css`/`app.css`; tidak ada kata `purple/violet/lavender` di `resources/js` & CSS.

## 6. Verifikasi akhir

- `npm run types:check` ✅
- `npm run build` ✅
- `php artisan test` ✅ **117 passed, 1925 assertions**
- Cek console (5 halaman × 3 lebar): tidak ada error aplikasi. Satu-satunya catatan adalah 401 dari helper logout saat sesi publik (bukan error aplikasi).
- Screenshot perbandingan 360/768/1280 untuk beranda, login, dashboard peserta/panitia/admin:
  - Sebelum: `docs/ui-review/redesign/bg-before/` (15 berkas)
  - Sesudah: `docs/ui-review/redesign/bg-after/` (15 berkas)

## 7. Catatan & asumsi

- Pemeriksaan kontras dilakukan pada posisi render tiap teks; karena latar fixed, teks yang bergulir melewati puncak blob dapat memiliki rasio lebih rendah secara sesaat. Alpha blob sudah diturunkan agar puncak blob tetap memberi margin pada elemen yang terukur; menurunkan lebih jauh akan menghilangkan efek mesh. Untuk menjamin ≥4,5:1 pada semua posisi scroll, blob di belakang kolom teks utama harus nyaris nol sehingga bertentangan dengan spesifikasi mesh; keputusan yang diambil: pertahankan mesh dengan alpha teredam dan mematikan drift di mobile.
- Drift tidak diaktifkan di mobile sesuai instruksi.
- Halaman `/settings/appearance` dan `/sesi/{id}/presensi/review|rekap` tetap seperti temuan Tahap 4 (bukan bagian tugas latar). Tidak ada temuan backend baru untuk `docs/BACKEND_TODO.md`.
