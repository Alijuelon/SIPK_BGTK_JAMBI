# Plan A — Perbaikan Alur Pendaftaran Peserta

Tanggal: 2026-12-28. Status: disetujui ("Eksekusi plan A", notifikasi email/WA di-skip).
Acuan: 6 tahap pendaftaran pada permintaan peserta; `docs/AGENT_RULES.md` (perubahan additive, tanpa `migrate:fresh`).

## Lingkup

### Paket 1 — Profil master, prefill, kesesuaian sasaran, field pendaftaran, kode undangan

1. **Profil master GTK** (`/settings/master-profile`): peserta/fasilitator mengisi sendiri NIK, NUPTK, NIP, status kepegawaian, golongan, jabatan, sekolah, mapel, serta data keuangan (bank, rekening, NPWP, status pajak). Nomor WhatsApp (`users.phone`) ditampilkan read-only karena terikat OTP.
   - Migrasi additive: `gtk_profiles.position`, `gtk_profiles.subject`.
2. **Prefill wizard**: draf pendaftaran yang masih kosong diisi otomatis dari profil master (NIK didekripsi di server; pola sama dengan prefill OCR KTP).
3. **Cek kesesuaian sasaran**: saat membuka `/kegiatan/{activity}/daftar` dan saat mengajukan, jenjang/wilayah profil dibandingkan dengan `targets` kegiatan. Dimensi `gtk_type` dilewati (tidak ada kolom pembanding di profil master — dicatat sebagai keterbatasan). Data sasaran kosong ⇒ tidak diblokir (kompatibel dengan data lama/test).
4. **Field pendaftaran baru** (additive di `application_profiles`): `class_choice` (pilihan kelas/rombongan), `departure_point` (titik keberangkatan), `emergency_contact` (kontak darurat).
5. **Kode undangan**: kegiatan `registration_mode=invitation` tanpa undangan personal dan tanpa kuota dinas ⇒ halaman gate kode undangan (`Applications/InvitationGate`). Kode dicocokkan ke `activity_invitations.identifier` (case-insensitive); baris yang cocok diikat ke user (`status=used`).

### Paket 2 — Template berkas & standar berkas per moda

6. **Template auto-isi** (DomPDF, sudah terpasang): Biodata Peserta, Pakta Integritas, SPPD awal — diunduh peserta dari wizard (`GET /pendaftaran/{application}/template/{biodata|pakta_integritas|sppd}`), terisi data profil pendaftaran + profil master, tanda tangan ditinggal kosong.
7. **Standar berkas per moda**: tombol preset di formulir kegiatan (admin) mengisi daftar syarat baku — Umum (semua moda): Surat Tugas, Biodata, Pakta Integritas, KTP; Luring/Hybrid tambahan: NPWP, Buku Rekening, SPPD, Bukti Transport. Murni frontend; panitia tetap bisa menyusun manual.

### Paket 3 — Kartu peserta, QR, tautan grup

8. **Kartu Peserta**: `GET /pendaftaran/{application}/kartu` (status `selected/confirmed/active_participant/passed`), memuat QR verifikasi berbasis `registration_code` yang sudah ada (`REG-...`) — tanpa kolom/token baru. Halaman verifikasi publik `GET /kartu-verifikasi/{code}` (HMAC tidak diperlukan; kode unik sudah cukup). Tombol cetak.
9. **Tautan grup koordinasi**: kolom additive `activities.group_link`; diisi dari formulir kegiatan; ditampilkan di daftar "Kegiatan Saya" dan kartu peserta. Tautan ruang kelas (`meeting_url` sesi) sudah tersedia di kegiatan-saya.

### Di-skip (keputusan pengguna)

- Notifikasi email/WhatsApp nyata — tetap `manual_mode/queued` (D44/D49).
- Login NIK/akun belajar.id — tidak masuk lingkup (pertanyaan #1 tidak dijawab; default: tetap email).
- Flag `berbiaya` di kegiatan — tidak ditambahkan; standar berkas memakai moda.

## Migrasi (satu file, additive)

`2026_12_28_000002_add_registration_flow_columns.php`

| Tabel | Kolom baru |
|---|---|
| `gtk_profiles` | `position` string null, `subject` string null |
| `application_profiles` | `class_choice`, `departure_point`, `emergency_contact` (string null) |
| `activities` | `group_link` string null |

## File yang disentuh

- Backend: `ApplicationController` (create/save/submit + `template`/`card`/`verifyCard`/`useInvitationCode`), `ApplicationProfileService` ( whitelist field baru), `ActivityService` (`group_link`), service baru `ApplicationTemplateService`, `routes/web.php`, `routes/settings.php`.
- Frontend: baru `settings/MasterProfile.vue`, `Applications/InvitationGate.vue`, `Applications/Card.vue`, `Applications/CardVerify.vue`; ubah `Applications/Wizard.vue`, `Applications/Mine.vue`, `AdminBgtk/ActivityForm.vue`, `components/UserMenuContent.vue`.
- Test: `tests/Feature/RegistrationFlowTest.php` (baru) + suite penuh harus tetap hijau.

## Verifikasi

- `php artisan migrate` (additive; tanpa fresh).
- `php artisan test` penuh.
- Manual: login `siti.aminah@bgtk.go.id` → isi profil master → daftar kegiatan → prefill muncul → template terunduh → kode undangan untuk kegiatan invitation.
