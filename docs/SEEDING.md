# Seeding & Akun Pengembangan

Dokumen ini menjelaskan cara data awal SIPK BGTK dibuat setelah Fase 0. Semua akun yang dipakai untuk pengembangan dan pengujian berasal dari seeder database; tidak ada lagi akun atau halaman login demo statis.

## Prinsip

- `DatabaseSeeder` memanggil `RoleSeeder`, `SystemAccountSeeder`, lalu memilih seeder data sesuai `SEED_PROFILE`: `dev` (bawaan) memanggil `DevDataSeeder`, `manual` memanggil `ManualFlowSeeder`.
- `DevDataSeeder` dan `ManualFlowSeeder` hanya berjalan di `local` dan `testing`. Di production keduanya tidak melakukan apa pun.
- `SystemAccountSeeder` hanya berjalan di `production` dan membuat satu Super Admin pertama dari environment variable; tidak ada akun `@sipk.test` di production.
- Semua seeder idempoten: menjalankan ulang tidak menggandakan baris.
- Tidak ada kata sandi di source code. Seeder gagal dengan pesan jelas jika env wajib kosong.
- 2FA wajib aktif (`ENFORCE_2FA=true` secara bawaan dan selalu dipaksa di production).

## Environment variable

| Variabel | Lingkup | Wajib | Keterangan |
|---|---|---|---|
| `SEED_DEFAULT_PASSWORD` | local, testing | Ya untuk `DevDataSeeder` | Kata sandi semua akun `@sipk.test`. Minimal 12 karakter disarankan. |
| `SEED_2FA_SECRET` | local, testing | Opsional | Master secret base32 untuk menurunkan secret TOTP unik per akun. Bila kosong akun dev tidak diberi 2FA. |
| `SEED_2FA` | local, testing | Tidak | `true` (bawaan): akun dev diseed dengan 2FA. `false`: akun dev tidak diseed 2FA dan kolom 2FA akun dev dikosongkan. Sementara di `.env` lokal diset `false` bersama `ENFORCE_2FA=false` agar login dev tanpa TOTP. |
| `SEED_SCALE` | local, testing | Tidak | `full` (bawaan local: 50 kegiatan, 2.000 peserta massal) atau `small` (bawaan testing: 8 kegiatan, 30 peserta massal). Tidak dipakai profil `manual`. |
| `SEED_PROFILE` | local, testing | Tidak | `dev` (bawaan) menjalankan `DevDataSeeder`; `manual` menjalankan `ManualFlowSeeder` (satu alur uji + satu akun per peran aktif/posisi). |
| `SEED_SUPERADMIN_EMAIL` | production | Ya | Email Super Admin pertama. |
| `SEED_SUPERADMIN_PASSWORD` | production | Ya | Minimal 12 karakter; pengguna wajib mengganti kata sandi saat login pertama. |
| `SEED_SUPERADMIN_NAME` | production | Tidak | Nama tampilan Super Admin pertama. |
| `ENFORCE_2FA` | semua | Tidak | Bawaan `true`. Hanya boleh `false` di local/testing. Di production selalu dipaksa aktif oleh middleware. |

`.env` dan `.env.testing` diabaikan git. `.env.example` dan `.env.testing.example` hanya berisi nama variabel tanpa nilai.

## Menjalankan

```bash
# local (MySQL/PostgreSQL proyek) - butuh SEED_DEFAULT_PASSWORD terisi di .env
php artisan db:seed

# skala kecil untuk mesin lambat
SEED_SCALE=small php artisan db:seed

# profil manual: hapus semua data lalu seed satu alur uji
SEED_PROFILE=manual php artisan migrate:fresh --seed

# hanya referensi + role (tanpa akun dev)
php artisan db:seed --class=RoleSeeder
```

Untuk testing, Pest memakai SQLite `:memory:` dengan `.env.testing` (lihat `phpunit.xml`). Testing memakai `ENFORCE_2FA=false` agar test lama tetap relevan; perilaku 2FA diuji eksplisit di `tests/Feature/SeederTest.php` dan `tests/Feature/RoleAccessTest.php`.

```bash
php -d memory_limit=512M vendor/bin/pest
```

Memory limit dinaikkan karena suite penuh memuat banyak data seeder dalam satu proses.

## Akun pengembangan (`@sipk.test`)

Semua akun memakai kata sandi `SEED_DEFAULT_PASSWORD`, email & telepon terverifikasi, status aktif, dan (bila `SEED_2FA_SECRET` diisi) 2FA terkonfirmasi.

| Email | Peran | Dashboard awal |
|---|---|---|
| `super.admin@sipk.test` | super_admin | `/super-admin` |
| `admin.bgtk@sipk.test` | admin_bgtk | `/admin-bgtk` |
| `pimpinan.kasubbag@sipk.test` | pimpinan (`kasubbag`) | `/pimpinan` |
| `panitia.pj@sipk.test` | panitia (posisi `pj`) | `/panitia/pj` |
| `panitia.ketua@sipk.test` | panitia (posisi `ketua`) | `/panitia/ketua` |
| `panitia.anggota@sipk.test` | panitia (posisi `anggota`) | `/panitia/anggota` |
| `panitia.keuangan@sipk.test` | panitia (posisi `keuangan` di semua kegiatan) | `/panitia/keuangan` |
| `panitia.fasilitator@sipk.test` | panitia + fasilitator (multi-peran) | `/panitia` |
| `fasilitator.1@sipk.test` | fasilitator | `/fasilitator/sesi` |
| `fasilitator.2@sipk.test` | fasilitator | `/fasilitator/sesi` |
| `peserta@sipk.test` | peserta (aktif di kegiatan `open`, lulus di kegiatan `completed`) | `/dashboard` |
| `peserta.baru@sipk.test` | peserta (pendaftaran `submitted`) | `/dashboard` |
| `peserta.revisi@sipk.test` | peserta (`needs_revision`) | `/dashboard` |
| `peserta.cadangan@sipk.test` | peserta (`waitlisted`) | `/dashboard` |
| `peserta.lulus@sipk.test` | peserta (`passed`) | `/dashboard` |
| `peserta.undur@sipk.test` | peserta (`withdrawn`) | `/dashboard` |
| `peserta.0001@sipk.test` … | peserta massal (sesuai `SEED_SCALE`) | `/dashboard` |

Pengalih peran hanya tersedia untuk akun dengan lebih dari satu peran di database (`POST /pilih-peran`), bukan tombol demo.

### Data yang dibuat

- Referensi (`RoleSeeder`/`ReferenceDataSeeder`): role kanonik, wilayah, jenjang, sekolah contoh, tarif, aturan pajak, SBM, pengaturan sistem, integrasi (mode Mock di local/testing), template dokumen.
- Kegiatan: 6 status (`draft`, `pending_approval`, `approved`, `open`, `ongoing`, `completed`) + kegiatan massal; 50 kegiatan pada skala `full`.
- Kegiatan `Pelatihan Pembelajaran Mendalam SD` (status `open`): kelas, sesi, fasilitator sesi, tugas kelas, evaluasi & tugas, pre-test/post-test/survei berserta soal, peserta dengan berbagai status, presensi, anggaran, komitmen, klaim.
- Kegiatan `Workshop Numerasi SMP` berstatus `pending_approval` untuk alur persetujuan Pimpinan.
- Kegiatan selesai: hasil kelulusan final dan RTL.
- Profil GTK & profil keuangan terenkripsi (NIK, rekening, NPWP) dengan versi tersamar.
- Skala massal: peserta sintetis `peserta.0001@sipk.test` dst. dengan aplikasi, profil GTK, dan profil keuangan (100 pertama).

### Matikan 2FA sementara (lokal)

Untuk pengembangan lokal tanpa kode TOTP, `.env` lokal dapat berisi:

```
ENFORCE_2FA=false
SEED_2FA=false
```

- `SEED_2FA=false` membuat `DevDataSeeder` tidak mengisi 2FA dan mengosongkan `two_factor_secret`/`two_factor_recovery_codes`/`two_factor_confirmed_at` akun `@sipk.test` (termasuk saat `db:seed` dijalankan ulang).
- `ENFORCE_2FA=false` mematikan kewajiban 2FA di middleware untuk local.
- Kode yang sudah terlanjur punya 2FA dapat dibersihkan tanpa seed ulang: `DB::table('users')->where('email','like','%@sipk.test')->update(['two_factor_secret'=>null,'two_factor_recovery_codes'=>null,'two_factor_confirmed_at'=>null])`.
- Testing (`phpunit.xml`) tidak memakai `SEED_2FA=false`, jadi test 2FA tetap berjalan. Production selalu memaksa 2FA melalui `EnsureMandatoryTwoFactor` dan `SystemAccountSeeder` tidak menyentuh akun `@sipk.test`.

### 2FA pengembangan

Secret TOTP tiap akun diturunkan secara deterministik dari `SEED_2FA_SECRET`:

```
secret_akun = Base32_Upper( HMAC-SHA256(key = SEED_2FA_SECRET, message = email)[0..20) )
```

Hal ini dilakukan karena proteksi replay Fortify mengunci berdasarkan hash secret; jika semua akun memakai satu secret, hanya satu login per langkah waktu yang berhasil. Script E2E dan test memakai penurunan yang sama (`DevDataSeeder::twoFactorSecretFor`).

## Data lengkap (`DataLengkapSeeder`)

Satu seeder untuk semua data contoh: akun setiap peran, kegiatan di setiap tahap, dan isi semua menu. Hanya di `local`/`testing`, butuh `SEED_DEFAULT_PASSWORD`, tidak menghapus apa pun, dan aman dijalankan ulang.

```bash
# menambahkan ke database yang ada
php artisan db:seed --class=DataLengkapSeeder

# mulai dari kosong: SEMUA data lama terhapus
php artisan migrate:fresh --seeder=DataLengkapSeeder
```

`SEED_PROFILE=lengkap` membuat `php artisan db:seed` memakai seeder ini.

| Akun | Peran |
|---|---|
| `super.admin@sipk.test` | super_admin |
| `admin.bgtk@sipk.test` | admin_bgtk |
| `pimpinan@sipk.test` | pimpinan (`kasubbag`) |
| `agus.setiawan@bgtk.go.id` | panitia, PJ |
| `dedi.supriadi@bgtk.go.id` | panitia, Ketua |
| `nurul.aini@bgtk.go.id` | panitia, Anggota |
| `rina.marlina@bgtk.go.id` | panitia, Keuangan |
| `hendra.gunawan@bgtk.go.id` | fasilitator |
| `agus.salim@gmail.com` dan 15 akun lain | peserta |

| Kegiatan | Keadaan |
|---|---|
| `DUMMY-KEGIATAN-1` | Draf: KAK menunggu PJ, surat masih draf |
| `DUMMY-USULAN-1` | Menunggu persetujuan Pimpinan |
| `DUMMY-PROGRAM-LURING-1`, `-DARING-1` | Pendaftaran dibuka; program luring berisi antrean pendaftar |
| `DUMMY-BERJALAN-1` | Berjalan: jawaban menunggu dinilai, nominatif menunggu verifikasi |
| `DUMMY-PENUTUPAN-1` | Usai: kelulusan dan laporan menunggu PJ, nominatif siap dibayar |
| `DUMMY-SELESAI-1` | Selesai: sertifikat bertanda tangan contoh, nominatif dibayar |

## Profil manual (`SEED_PROFILE=manual`)

Untuk uji manual end-to-end dipakai satu kegiatan contoh dan satu akun per peran aktif (9 akun `@sipk.test`, semua memakai `SEED_DEFAULT_PASSWORD`). Jalankan:

```bash
SEED_PROFILE=manual php artisan migrate:fresh --seed
```

Profil ini menghapus seluruh data lama (via `migrate:fresh`), lalu membuat referensi, fondasi keuangan lokal, akun, dan **satu kegiatan draf** `KEG-<tahun>-001` atas nama `admin.bgtk@sipk.test`. Idempoten bila dijalankan ulang dengan `db:seed`, tetapi tanggal tidak diperbarui otomatis — jalankan `migrate:fresh --seed` lagi untuk mengulang uji pada hari lain.

### Akun (satu per peran aktif)

| Email | Peran | Catatan |
|---|---|---|
| `super.admin@sipk.test` | `super_admin` | Master data, akun operasional |
| `admin.bgtk@sipk.test` | `admin_bgtk` | Pembuat kegiatan draf; ajukan, ubah, hapus; persuratan |
| `pimpinan@sipk.test` | `pimpinan` (`kasubbag`) | Menyetujui kegiatan & usulan seleksi (passphrase ≥ 6 karakter) |
| `panitia.pj@sipk.test` | `panitia` | Komite posisi `pj` |
| `panitia.ketua@sipk.test` | `panitia` | Komite posisi `ketua` |
| `panitia.anggota@sipk.test` | `panitia` | Komite posisi `anggota` |
| `panitia.keuangan@sipk.test` | `panitia` | Komite posisi `keuangan`; validasi pagu, cek komitmen, seluruh tahap keuangan |
| `fasilitator@sipk.test` | `fasilitator` | Pengampu ketiga sesi, penilai tugas/uraian |
| `peserta@sipk.test` | `peserta` | Belum punya pendaftaran; mulai dari `/program` atau `/kegiatan-saya` |

Semua akun aktif, email/telepon/OTP/cek GTK terverifikasi, dan `must_change_password=false`; 2FA mengikuti `SEED_2FA`/`ENFORCE_2FA` (di `.env` lokal saat ini dimatikan sehingga login tanpa TOTP).

### Isi data

- Kegiatan draf `KEG-<tahun>-001` "Pelatihan Pembelajaran Mendalam Uji Manual" (jenis Pelatihan, Luring, kuota 30, minimal kehadiran 80%, nilai lulus 70), sasaran Guru Kelas SD Kota Bandung, syarat `Surat Tugas`, panitia 4 baris (pj, ketua, anggota, keuangan).
- Tanggal relatif terhadap hari seed: pendaftaran dibuka dan ditutup **hari seed**, pelaksanaan **hari seed** (1 hari), tenggat RTL +14 hari, jendela klaim hari seed s.d. +14 hari.
- Pagu 4 baris: `524111` transport (9.000.000), `524113` uang harian (6.000.000), `524119` honor fasilitator (2.000.000), dan `CONTOH-AKOMODASI` akomodasi (15.000.000). Total pagu 32.000.000 ≥ estimasi 26.400.000 untuk kuota 30 (tarif lokal: uang harian 150.000, transport 250.000, akomodasi 450.000, honor 150.000/JP × 6 JP).
- Konten: kelas "Kelas A", 3 sesi hari seed (08:00–10:00, 10:30–12:30, 13:00–15:00; total 6 JP, fasilitator `fasilitator@sipk.test`, jendela QR lebar ±4 jam sehingga token dapat diuji 04:00–19:00), 1 tugas "Rancangan Modul Ajar" (tenggat +7 hari), pre-test, post-test, dan survei kepuasan beserta soal; bobot nilai 20/40/40.
- Nilai contoh yang belum resmi: kode `MAK-CONTOH-<tahun>`, `SINDE-CONTOH-<tahun>`, dan akun pagu `CONTOH-AKOMODASI` adalah placeholder lokal (D5/D23); tarif/pajak adalah angka uji lokal yang wajib disahkan Keuangan.

### Urutan uji manual singkat

1. Login `admin.bgtk@sipk.test` → menu Kegiatan → buka `KEG-<tahun>-001` → Ajukan.
2. Login `panitia.keuangan@sipk.test` (panitia posisi keuangan) → `/kegiatan/{id}/keuangan` → Validasi Pagu (pagu sudah tersedia; estimasi 26.400.000).
3. Login `pimpinan@sipk.test` → menu Persetujuan → setujui dengan passphrase ≥ 6 karakter (kegiatan menjadi `open`).
4. Login `peserta@sipk.test` → `/program` atau `/kegiatan-saya` → daftar, lengkapi data, unggah Surat Tugas (PDF contoh), ajukan.
5. Login `panitia.ketua@sipk.test` → `/panitia/kegiatan/{id}/pendaftar` → verifikasi berkas hingga `valid` → tetapkan `selected` (atau usulan seleksi `propose` lalu login `pimpinan@sipk.test` untuk menyetujui usulan; `panitia.keuangan` melakukan cek komitmen sebelum persetujuan).
6. Login `peserta@sipk.test` → detail pendaftaran → konfirmasi kehadiran (`selected` → `confirmed`). Panitia menempatkan peserta ke Kelas A di menu Pembelajaran.
7. Login `panitia.ketua@sipk.test` → Pembelajaran → buka layar QR sesi 1. Login `peserta@sipk.test` → `/presensi/scan` → pindai QR (status menjadi `active_participant`). Fasilitator memvalidasi presensi.
8. Login `peserta@sipk.test` → kerjakan pre-test, unggah tugas, post-test, dan survei di detail pendaftaran; fasilitator menilai uraian/tugas lewat antrean penilaian.
9. Panitia menetapkan kelulusan dan memfinalkan; peserta mengisi RTL; lanjutkan verifikasi profil keuangan penerima, klaim, nominatif (draft → verified → paid), dan bundel SPJ di area keuangan.

## Pengujian

- `tests/Feature/SeederTest.php`: idempotensi, kewajiban env, tidak ada akun `@sipk.test`/kegiatan di production, tidak ada password hardcoded, default `ENFORCE_2FA` true dan production selalu memaksa 2FA.
- `tests/Feature/ManualFlowSeederTest.php`: profil manual — 9 akun mencakup peran aktif, satu kegiatan draf lengkap (panitia 4 posisi, pagu cukup terhadap estimasi, kelas/sesi/tugas/asesmen), idempotensi, alur ajukan → validasi pagu → setujui → wizard pendaftaran terbuka, serta gagal jelas tanpa `SEED_DEFAULT_PASSWORD` dan tidak berjalan di production.
- `tests/Feature/ActorSimplificationTest.php`: 4 halaman posisi panitia + redirect `/panitia` & `/keuangan`, tab multi-posisi, penghapusan peran lama dan infrastruktur delegasi, penolakan peran lama pada manajemen akun, alur keuangan panitia posisi keuangan.
- `tests/Feature/RoleAccessTest.php`: tiap akun seeder hanya dapat mengakses area perannya, multi-peran dapat berpindah peran via database, wajib ganti kata sandi login pertama, login formulir + TOTP mendarat di dashboard peran.
- `tests/e2e/roles/login-roles.mjs`: Playwright login formulir nyata untuk 22 akun inti, TOTP via `otplib` (secret dari `.env.testing`), memastikan URL akhir sesuai dashboard peran.

Menjalankan E2E (server lokal `php artisan serve` + Vite harus aktif, DB lokal sudah di-seed):

```bash
NODE_PATH=/tmp/opencode/node_modules node tests/e2e/roles/login-roles.mjs
```

## Production

1. Isi `SEED_SUPERADMIN_EMAIL` dan `SEED_SUPERADMIN_PASSWORD`.
2. Jalankan `php artisan db:seed --class=RoleSeeder` lalu `php artisan db:seed --class=SystemAccountSeeder` (atau `php artisan db:seed`; `DevDataSeeder` tidak berjalan di production).
3. Super Admin pertama wajib mengganti kata sandi di login pertama dan mengaktifkan 2FA sebelum mengakses area Super Admin.

## Catatan

- Akun lama `@demo.local` yang sudah ada di database pengembangan lokal dinonaktifkan (`is_active = false`), tidak dibuat lagi oleh seeder. Penghapusan permanen baris lama tidak dilakukan untuk menjaga data turunan dan jejak audit.
- `tests/e2e/design/` adalah harness audit desain historis (bukan test aplikasi) dan masih menyimpan referensi akun demo lama; tidak dipakai oleh aplikasi maupun test Fase 0.
