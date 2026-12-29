# Plan: Lengkapi Data Semua Kegiatan hingga Surat Menyurat

Tanggal: 2026-12-28. Status: disetujui user (cakupan "alur penuh per status", 8–12 peserta per kegiatan).

## Konteks

`DummyResetSeeder` saat ini hanya membuat 7 akun, 3 kegiatan (open/ongoing/completed), kelas, sesi, panitia, dan skor settings. DB lokal: 0 aplikasi, 0 TTE, 0 register surat, 0 dokumen kegiatan. User meminta semua kegiatan terisi data lengkap sampai surat menyurat.

## Keputusan (disetujui user)

- Cakupan: alur penuh per status kegiatan.
- Jumlah peserta: 8–12 orang per kegiatan (pool 12 akun peserta dummy yang dipakai lintas kegiatan).

## Desain

Perluasan `DummyResetSeeder` (tetap satu perintah, idempoten):

1. **Akun peserta**: pool 12 user dummy (`@gmail.com`, identitas guru realistis + `gtk_profiles`). Total akun = 19.
2. **Pendaftaran per kegiatan** sesuai status:
   - open (KEG-2026-001): 10 aplikasi — draft, needs_revision, under_review ×3, valid ×3, selected ×2.
   - ongoing (KEG-2026-002): 12 aplikasi — active_participant ×11, withdrawn ×1.
   - completed (KEG-2026-003): 10 aplikasi — passed ×7, failed ×2, withdrawn ×1.
   - Tiap aplikasi: `application_profiles` (NIK/NPWP terenkripsi), `application_documents` (file dummy di disk private), `participant_status_histories`, `activity_class_members` untuk yang aktif.
3. **Kehadiran & asesmen**:
   - `assessments` pre-test & post-test per kegiatan + `assessment_questions`/`question_options` dengan kunci.
   - ongoing: pre-test dinilai, post-test sebagian dikerjakan; `class_session_participants` dengan check-in.
   - completed: semua asesmen + `task_definitions`/`evaluations_and_tasks` selesai dinilai.
4. **RTL & kelulusan**: `rtl_reports` (queue/graded/revision sesuai status); completed: `graduation_results` (passed/failed, locked) + `facilitator_recap_submissions`.
5. **Surat menyurat** (`tte_documents` semua doc_type: `sk_panitia`, `surat_tugas`, `surat_pemanggilan`, `surat_undangan`, `surat_permohonan_narasumber`, `sertifikat`):
   - open: undangan + pemanggilan draft/pending_tte; sk_panitia signed.
   - ongoing: surat tugas + pemanggilan signed; sertifikat pending.
   - completed: semua jenis signed/revoked; sertifikat per peserta lulus (signed).
   - `outgoing_mail_registers` + `document_number_sequences` mengikuti dokumen signed; file PDF dummy di disk private.
6. **Dokumen & arsip kegiatan**: `activity_documents` (kak/tor/rab/dokumentasi/spj sesuai tahap), `activity_minutes` (notula sesi, signed untuk yang sudah lewat), `archive_bundles` (completed, verified).
7. File dummy: helper PDF minimal valid written ke `Storage::disk('private')` agar semua tautan pratinjau/unduhan berfungsi.

## Verifikasi

- Test: perbarui `DummyResetSeederTest` (jumlah akun 19) + test baru konten per status + idempotensi (run 2× sama).
- `php -d memory_limit=1024M vendor/bin/pest --compact`, Pint, PHPStan file yang diubah.
- Jalankan seeder di DB lokal dan cek hitungan tabel.

## Di luar cakupan

- Notifikasi in-app per peserta, undangan email, logistik/keuangan detail, paraf berjenjang penuh.