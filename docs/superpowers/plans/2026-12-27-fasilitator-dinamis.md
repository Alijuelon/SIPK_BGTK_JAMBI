# Fasilitator Dinamis Implementation Plan

**Goal:** Terapkan rancangan Role Fasilitator (tipe akun, mode terbatas penugasan, 3 menu, kartu kelas, riwayat mengajar, pengajuan rekap, presensi view-only).

**Architecture:** Turunkan kartu kelas dari sesi yang diampu; tambah tabel pengajuan rekap ringan; halaman baru di controller `FacilitatorDashboardController`; buka route akademik untuk peran fasilitator; batasi tulis presensi ke panitia.

**Tech Stack:** Laravel, Inertia + Vue 3, Pest.

**Spec:** `docs/superpowers/specs/2026-12-27-fasilitator-dinamis-design.md`

## Review Focus
- Akun eksternal tidak bisa punya peran selain fasilitator walau request dimanipulasi.
- Akun internal dengan beberapa peran tanpa penugasan tidak diarahkan/berpindah ke mode fasilitator.
- Fasilitator luar tidak bisa melihat, mengirim rekap, atau menilai kelas yang bukan miliknya.
- Kegiatan selesai/arsip tidak muncul di kartu aktif dan sebaliknya.
- Validasi presensi oleh fasilitator ditolak, tetapi panitia tetap bisa.

---

### Task 1: Tipe akun & aturan mode Fasilitator

**Files:** migration `database/migrations/2026_12_27_000005_add_tipe_user_to_users.php`; `app/Models/User.php`; `app/Http/Controllers/SuperAdminAccountController.php`; `app/Http/Controllers/ActiveRoleController.php`; `app/Support/CommitteeAccess.php`; `app/Support/RoleHome.php`; `app/Http/Middleware/HandleInertiaRequests.php`; `app/Http/Responses/LoginResponse.php`; `app/Http/Responses/TwoFactorLoginResponse.php`; `app/Http/Controllers/PasswordChangeController.php`; `resources/js/pages/SuperAdmin/Accounts.vue`; `resources/js/composables/useRoleNav.ts`.

- [ ] Migration + fillable `tipe_user`.
- [ ] `SuperAdminAccountController`: validasi `tipe_user in:internal,eksternal`; eksternal wajib roles `['fasilitator']`; simpan; kirim di props accounts.
- [ ] `CommitteeAccess::hasFacilitatorAssignment(User $user): bool`.
- [ ] `ActiveRoleController`: tolak beralih ke fasilitator bila akun punya peran lain dan tidak punya penugasan; eksternal hanya fasilitator.
- [ ] `RoleHome`: `PATHS['fasilitator'] = '/fasilitator'`; `preferredRole($roles, $lastActive, ?User $user)` lewati fasilitator tanpa penugasan bila ada peran lain; update pemanggil.
- [ ] `HandleInertiaRequests`: `auth.has_facilitator_assignment`.
- [ ] `useRoleNav`: sembunyikan opsi fasilitator untuk multi-peran tanpa penugasan; tambah `/fasilitator` ke rootPaths.
- [ ] `Accounts.vue`: field Tipe Fasilitator (Internal/Eksternal) di form buat & ubah peran; eksternal mengunci centang peran ke fasilitator; badge tipe.
- [ ] Test: `tests/Feature/FasilitatorDinamisTest.php` (aturan akun & mode).

### Task 2: Data rekap & controller fasilitator

**Files:** migration `database/migrations/2026_12_27_000006_create_facilitator_recap_submissions.php`; `app/Http/Controllers/FacilitatorDashboardController.php`; `app/Http/Controllers/AssessmentGradingController.php`; `routes/web.php`.

- [ ] Tabel `facilitator_recap_submissions` unik `(activity_id, activity_class_id, user_id)`.
- [ ] `FacilitatorDashboardController`: `dashboard`, `classes`, `history`, `submitRecap`; kartu dikelompokkan per kegiatan+kelas dari sesi yang diampu; hitung JP, sesi, peserta, materi, progres penilaian, status pengajuan rekap.
- [ ] `AssessmentGradingController::recap`: kirim `recapSubmissions` (panitia) dan `recapTargets` (fasilitator).
- [ ] Route `/fasilitator` (dashboard), `/fasilitator/kelas`, `/fasilitator/riwayat`, `POST /fasilitator/kegiatan/{activity}/rekap-nilai/kirim`.
- [ ] Test: kartu aktif/riwayat, scoping fasilitator lain, pengajuan rekap.

### Task 3: Menu & halaman fasilitator

**Files:** `resources/js/config/role-menu.ts`; `resources/js/pages/Facilitator/Dashboard.vue`; `resources/js/pages/Facilitator/Classes.vue`; `resources/js/pages/Facilitator/History.vue`; `resources/js/pages/Panitia/ScoreRecap.vue`.

- [ ] Menu fasilitator: Dashboard, Kelas & Kegiatan, Riwayat Mengajar.
- [ ] Halaman Dashboard/Classes/History dengan kartu & tombol aksi; tautan Data Penerima di Dashboard.
- [ ] ScoreRecap: daftar target pengajuan + tombol kirim untuk fasilitator; daftar pengajuan untuk panitia.

### Task 4: Wewenang akademik & presensi

**Files:** `routes/web.php`; `app/Policies/ClassSessionPolicy.php`; `app/Http/Controllers/FacilitatorController.php`; `app/Http/Controllers/AttendanceReviewController.php`; `resources/js/pages/Facilitator/Participants.vue`; `resources/js/pages/Attendance/Review.vue` (bila perlu).

- [ ] Pindahkan route Bank Soal/Tugas/Penilaian ke grup `role:panitia,fasilitator` (prefix `/panitia` tetap).
- [ ] Hapus validasi presensi fasilitator: route tulis `/sesi/{session}/presensi/*` ke `role:panitia`; policy `validateAttendance/correctAttendance` hanya `canManageAttendance`; `canValidate/canCorrect` di Review hanya panitia; hapus route & method `validateAttendance` fasilitator; Participants.vue view-only.
- [ ] Test: fasilitator bisa akses bank soal kegiatan yang diampu (403 untuk yang bukan), tidak bisa validasi presensi, panitia tetap bisa.

### Task 5: Verifikasi

- [ ] Perbarui test lama yang mengunci redirect `/fasilitator/sesi` dan validasi presensi fasilitator.
- [ ] `npm run types:check`, `npm run build`, `php -d memory_limit=1G vendor/bin/pest --compact`.
