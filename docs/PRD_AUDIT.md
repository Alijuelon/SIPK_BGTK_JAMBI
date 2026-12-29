# Audit Kesesuaian Fitur terhadap PRD

Tanggal: 2026-12-25. Acuan: `PRD.md` (F-01…F-17, Alur 1–7), `docs/DECISIONS.md` (D1–D57), `routes/web.php`, `role-menu.ts`, controller/policy, dan test Pest.

## 1. Ringkasan

- **Pest**: 203 tes / 7.601 assertion lolos (termasuk `PrdAuditFixTest` 5 tes baru).
- **Pint** file diubah lolos; **PHPStan** `FinanceController`, `ParticipantController` 0 error.
- Seluruh fitur Must V1.0–V1.2 ada dan berfungsi; sisa celah utama bersifat keputusan/blocker eksternal (Keuangan, kredensial) atau pekerjaan non-fungsional.

## 2. Kesesuaian per fitur PRD

| ID | Fitur | Status | Catatan |
| --- | --- | --- | --- |
| F-01 | Login, 2FA, multi-peran, delegasi Plh | Sebagian | Login baru email (PRD menyebut email/username); 2FA, pengalih peran, delegasi Plh aktif & tervalidasi |
| F-01B | Keamanan, retensi, audit, pemulihan akses | Sesuai | `system_settings`, `audit:purge` manual, audit filter/paginasi/ekspor, `recover` |
| F-02 | Master wilayah/sekolah/GTK/template | Sesuai | Di `/super-admin/master/*` (D50); template resmi menunggu Keuangan (D5) |
| F-03 | Manajemen kegiatan + persetujuan Kasubbag | Sesuai | Validasi pagu (D39) → approve Pimpinan; kuota terkunci; panitia 4 posisi |
| F-03B | Monitoring Admin BGTK | Sesuai | `/admin-bgtk/monitoring` + ekspor |
| F-04 | OTP, cek GTK, OCR KTP | Sesuai | Adapter Mock local / fail-closed production (D4) |
| F-06 | Verifikasi per berkas & siklus status | Sesuai | Review/select/withdraw/cadangan/ganti; select & usulan kini hanya PJ/Ketua |
| F-07 | Kelas, sesi, materi, soal, tugas, survei | Sesuai | — |
| F-08 | Presensi QR dinamis & koreksi manual | Sesuai | Token rotasi HMAC, rate limit, validasi/tolak/koreksi ber-audit |
| F-09 | Integrasi & notifikasi | Sebagian | 7 provider + kredensial terenkripsi; kanal WA/email mode manual/queued (D4/D30) |
| F-10 | TTE surat & e-sertifikat | Sebagian | Alur penuh + antrean/batch/ZIP; signer BSrE masih stub (D4) |
| F-11 | Verifikasi sertifikat publik + dicabut | Sesuai | — |
| F-12 | RTL & penilaian | Sesuai | — |
| F-13 | Dashboard & laporan Pimpinan | Sesuai | Filter server, grafik lazy, ekspor CSV/PDF |
| F-14 | Tarif SBM & pajak bertanggal | Sebagian | Sumber tunggal `tariff_rates`/`tax_rules`; angka resmi menunggu Keuangan (D5) |
| F-15 | Pagu, komitmen, realisasi, klaim | Sesuai (asumsi D42) | Klaim multi-rute/bukti, jendela klaim, cap tarif, pajak per status penerima, reveal ber-audit, SoD |
| F-16 | Nominatif & alur PPK→PPSPM→Bendahara | Sesuai (asumsi D42) | SoD antar tahap, komitmen dilepas saat cair, honor per fasilitator, terkunci saat paid |
| F-17 | SPD/kuitansi/daftar hadir, bundel SPJ, SAKTI | Sebagian | Template resmi Keuangan diterapkan (D55), bundel ZIP memuat 4 PDF + manifest/CSV; format SAKTI masih contoh |

## 3. Temuan & perbaikan audit ini

1. `transitionNominative` belum menegakkan pemisahan tugas → **diperbaiki** (D56).
2. Nominatif `paid` menambah realisasi tanpa melepas komitmen → sisa pagu ganda → **diperbaiki** (D56).
3. Baris honor fasilitator memakai `user_id` staf keuangan yang men-generate, bukan fasilitator → **diperbaiki** (D56).
4. Pajak klaim selalu 2% (query kolom legacy) → kini dari `tax_rules.rate_pct` sesuai `recipient_tax_status` (D56).
5. `select`/`proposeSelection` bisa dilakukan semua anggota komite termasuk keuangan → dibatasi PJ/Ketua sesuai Alur 2 (D56).
6. `/nominatif` menampilkan semua kegiatan ke staf keuangan → dibatasi pada penugasan (D56).
7. Bundel SPJ hanya manifest + CSV → kini menyertakan `spd.pdf`, `kuitansi.pdf`, `daftar_hadir.pdf`, `nominatif.pdf` (D56).
8. Seeder menempatkan komitmen 1,5 jt di baris pagu transport padahal `budget_commitments` menunjuk uang_harian → **diperbaiki** (D57).

## 4. Celah tersisa / butuh keputusan

- Login memakai username (PRD) — perlu kolom/identitas username atau keputusan bahwa email = username.
- Kewenangan persetujuan pagu oleh Pimpinan/Plh (saat ini Keuangan/PPK memvalidasi, Pimpinan menyetujui kegiatan).
- Tarif/pajak resmi, `docs/finance_cases.md`, format ekspor SAKTI, masa retensi resmi (Keuangan/Super Admin).
- Kredensial Dapodik/OCR/BSrE/WhatsApp/SMTP & API SINDE/SRIKANDI (D4).
- Data master pelengkap template SPJ (NIP PPK/Bendahara, alamat/kode satker, tingkat biaya) — tampil `-` sampai diisi.
- E2E Playwright per alur kunci, uji beban/performa, dokumen PRD_v0.4/RUNBOOK/UAT (Prompt 9).
