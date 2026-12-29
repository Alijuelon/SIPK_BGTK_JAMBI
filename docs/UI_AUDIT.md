# UI/UX Audit Area Login

Tanggal: 2026-12-22  
Cakupan: `AppLayout`, sidebar/header, navigasi role, dashboard yang tersedia. Halaman publik/auth tidak diaudit.

## Catatan acuan

`docs/DESIGN.md` dan `docs/PRD.md` belum tersedia di repository saat audit. Aturan menu final per role perlu divalidasi setelah dokumen acuan ditambahkan.

## Ringkasan

Fondasi UI sudah cukup: komponen shadcn-vue sidebar tersedia, layout sidebar/header terpisah, komponen `PageHeader`, `StatCard`, `GlassCard`, `EmptyState`, `StatusBadge`, `Skeleton`, serta `vue-sonner` sudah ada. Namun shell saat ini belum memenuhi spesifikasi sidebar kaca melayang, menu role tunggal, navigasi mobile, pencarian global, role switcher, badge tindakan, dan pola dashboard tindakan-dulu.

## Temuan shell aplikasi

### P0 — navigasi dan akses

- `resources/js/components/AppHeader.vue` masih memakai top navigation pada layout header. Ini bertentangan dengan aturan area login yang meminta sidebar sebagai navigasi utama.
- `resources/js/composables/useRoleNav.ts` memiliki satu daftar menu bercabang berdasarkan prioritas role. Pengguna multi-role tidak memperoleh gabungan menu/role switcher yang jelas.
- Beberapa item mengarah ke anchor dashboard (`/pimpinan#penetapan`, `/panitia#peserta`) atau halaman yang bukan route mandiri. Ini rapuh untuk navigasi, active state, deep-link, dan mobile.
- Menu belum memiliki grup, badge jumlah tindakan, status nonaktif `Segera`, atau sumber konfigurasi tunggal yang eksplisit.
- Tidak ada skip link yang terlihat pada shell.
- Tooltip sidebar/icon mode belum diverifikasi untuk seluruh item.

### P1 — struktur visual

- `AppSidebar.vue` sudah memakai komponen shadcn-vue `Sidebar`, tetapi belum memiliki grup menu, label peran, kartu pengguna khusus di bawah, atau gaya kaca melayang yang konsisten.
- `AppSidebarHeader.vue` hanya menampilkan breadcrumb, nama singkat, dan ikon lonceng. Belum ada judul halaman, pencarian global Ctrl+K, role switcher, jumlah notifikasi, dan menu profil lengkap.
- Shell belum memiliki top bar tipis + bottom navigation maksimal 5 item + drawer `Lainnya` untuk mobile.
- `AppLayout.vue` memakai container tetap `max-w-7xl`; perlu diuji terhadap halaman tabel/form lebar.
- Warna masih banyak hard-coded (`#3B6FD4`, `#17233C`, dan lainnya), bukan token desain tunggal.
- Glass styling memakai `backdrop-blur` tanpa fallback solid yang eksplisit.

### P1 — responsif dan aksesibilitas

- Sidebar provider mendukung mobile state, tetapi implementasi sidebar/mobile navigation belum diaudit di 360px.
- Target sentuh sebagian besar sudah sekitar 40–44px, namun belum ada verifikasi menyeluruh.
- Fokus keyboard, focus-visible, aria-label, dan urutan tab belum konsisten diuji.
- Kontras warna perlu pengukuran WCAG AA, terutama teks sekunder pada background kaca.
- Tidak ada bukti pengujian reduced motion.

### P2 — performa

- `echarts` tersedia sebagai dependency; pola lazy loading halaman belum diverifikasi.
- Belum ada laporan ukuran bundle sebelum/sesudah.
- Belum ada bukti penggunaan deferred/partial props untuk widget berat.
- Sidebar memuat ikon secara statis dari `@lucide/vue`; dampak kecil, tetapi konfigurasi menu dapat dipusatkan agar render dan pemeliharaan lebih sederhana.

## Temuan dashboard

### Peserta — `resources/js/pages/Dashboard.vue`

- Sudah memakai komponen bersama serta state kosong.
- Urutan masih ringkasan statistik dahulu, bukan `Perlu tindakan saya` dahulu.
- Belum ada langkah berikutnya, linimasa status pendaftaran, program sesuai sasaran, dan blok notifikasi khusus.
- Ada shortcut lintas-role pada dashboard; ini membingungkan untuk pengguna multi-role dan bukan pengganti role switcher.
- Beberapa action tampil bersamaan tanpa prioritas tunggal.

### Panitia — `resources/js/pages/Panitia/Dashboard.vue`

- Perlu verifikasi terhadap kebutuhan: kegiatan + posisi, antrean verifikasi, kuota terisi, penetapan menunggu persetujuan.
- Pola tindakan utama dan empty state perlu distandarkan dengan dashboard lain.

### Fasilitator — `resources/js/pages/Facilitator/Index.vue`

- Perlu verifikasi jadwal mengajar dan total JP.
- Jika data belum tersedia, perlu kartu `Segera hadir`, bukan angka default.

### Admin BGTK — `resources/js/pages/AdminBgtk/Dashboard.vue`

- Sudah memiliki pintasan `Buat Kegiatan`, ringkasan status, daftar kegiatan responsif.
- Belum ada blok tindakan teratas.
- Belum ada metrik kegiatan dikembalikan dan kelengkapan data.
- Tabel sudah berubah menjadi kartu pada mobile; pola ini perlu dijadikan standar.
- Terdapat action `Kelulusan`/`Keuangan` pada daftar kegiatan tanpa konteks status atau prioritas.

### Super Admin — `resources/js/pages/SuperAdmin/Dashboard.vue`

- Perlu verifikasi kesehatan integrasi, akun tanpa 2FA, aktivitas sensitif, dan audit terbaru.
- Perlu state kosong, badge tindakan, serta prioritas tindakan.

### Pimpinan/Plh — `resources/js/pages/Pimpinan/Dashboard.vue`

- Sudah memiliki agregat approval, peserta, anggaran, sertifikat.
- Perlu memindahkan persetujuan menunggu ke blok pertama.
- Anchor section pada menu perlu diganti dengan navigasi yang stabil atau action card yang jelas.
- Plh perlu label otoritas aktif/masa delegasi yang mudah terlihat.

### Keuangan — `resources/js/pages/Keuangan/Dashboard.vue`

- Sudah memiliki ringkasan pagu, komitmen, realisasi, klaim tertunda.
- Perlu urutan tindakan dulu serta pemisahan konteks per role (`keuangan`, `ppk`, `ppspm`, `bendahara`).
- Fitur yang belum ada harus memakai kartu `Segera hadir`, bukan placeholder angka.

## Masalah lintas halaman

- Tidak ada standar formal untuk `PageHeader` dengan judul kiri + satu CTA utama kanan.
- Skeleton tersedia, tetapi penggunaan saat loading belum konsisten.
- Toast tersedia, tetapi hasil aksi belum diverifikasi konsisten.
- Error state tersedia secara umum, tetapi pesan per aksi perlu diuji.
- Motion GSAP/Motion belum terintegrasi sebagai pola bersama; jangan menambah animasi sebelum reduced-motion fallback tersedia.
- Tabel mobile sudah diterapkan pada sebagian halaman, belum menjadi aturan semua tabel.
- Form panjang belum diverifikasi memiliki action bar sticky pada mobile.

## Rencana perbaikan bertahap

### Tahap 1 — shell, berhenti untuk review

1. Verifikasi/tambahkan token warna dan fallback solid.
2. Pusatkan konfigurasi menu role dalam satu file, tanpa mengubah route/policy/backend.
3. Bangun ulang `AppSidebar` menggunakan komponen shadcn-vue yang sudah ada:
   - logo
   - label peran
   - grup menu
   - ikon garis
   - active indicator
   - tooltip icon mode
   - kartu pengguna
4. Sempurnakan top bar:
   - skip link
   - judul + breadcrumb
   - Ctrl+K search UI
   - role switcher UI
   - notification count
   - profile menu
5. Tambahkan layout tablet/mobile:
   - overlay sidebar tablet
   - top bar mobile
   - bottom navigation 5 item
   - drawer `Lainnya`
6. Tambahkan test menu berdasarkan role.
7. Jalankan type check/build/test.
8. Uji 360/768/1280px, console, horizontal overflow, kontras.
9. Berhenti dan minta review.

### Tahap 2 — dashboard bersama, berhenti untuk review

1. Standarkan `PageHeader`, `StatCard`, `GlassCard`, `TaskList`, `EmptyState`.
2. Urutkan semua dashboard: tindakan → ringkasan → grafik.
3. Tambahkan skeleton, empty state, toast, reduced-motion.
4. Perbaiki dashboard Peserta, Panitia, Fasilitator, Admin, Super Admin, Pimpinan/Plh, Keuangan.
5. Lazy-load ECharts hanya pada halaman grafik.
6. Uji screenshot seluruh role pada 360/768/1280px.
7. Berhenti dan minta review.

### Tahap 3 — optimasi

1. Ukur bundle baseline.
2. Terapkan lazy/deferred props hanya pada widget yang memang berat.
3. Audit query/N+1 tanpa mengubah kontrak bisnis.
4. Ukur bundle akhir.
5. Lengkapi dokumentasi screenshot dan hasil QA.

## Batasan yang harus dijaga

- Tidak mengubah route.
- Tidak mengubah policy atau middleware.
- Tidak mengubah logika bisnis.
- Tidak mengubah skema database.
- Tidak mengubah halaman publik/auth.
- Tidak menampilkan angka palsu untuk fitur yang belum tersedia.
- Berhenti setelah shell sebelum mengerjakan dashboard.

## Persetujuan yang diperlukan

Audit selesai. Implementasi belum dimulai. Mohon review/approve Tahap 1 — shell sebelum perubahan kode.
