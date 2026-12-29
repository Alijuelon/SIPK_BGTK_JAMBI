# Activity Data Synchronization Across Roles Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make activity status, labels, assignments, rosters, and notifications identical across Admin BGTK, all four Panitia positions, Fasilitator, and Peserta.

**Architecture:** One PHP status helper (`ActivityStatus`) and one TS label map feed every role view. One notification service fans out to creator, committees, facilitators, and participants. One roster service keeps `class_sessions.facilitator_id`, `session_facilitators`, `activity_class_members`, and `class_session_participants` consistent across all write paths.

**Tech Stack:** Laravel 12, Inertia + Vue 3 + TypeScript, Pest, MySQL/SQLite test DB.

**Spec:** No separate spec file; this plan implements the four confirmed symptoms: status differs per role, changes do not reach other roles, assignments are not synced, and activity data is missing/duplicated in role lists.

## Global Constraints

- Repository is not a git repo: do not run `git` commands; verify each task with Pest/Pint and frontend checks.
- Preserve existing behavior and routes unless a task explicitly changes them.
- Notifications go through `NotificationDispatchService` (never raw `notifications` inserts for new code).
- Activity lifecycle statuses: `draft`, `pending_approval`, `approved`, `open`, `ongoing`, `completed`, `archived`, plus display-only `returned` (stored as `approval_status='returned'`, `status='draft'`).
- Canonical labels: Draf, Menunggu Persetujuan, Disetujui, Dibuka, Berjalan, Selesai, Diarsipkan, Dikembalikan.
- Canonical date stages: `upcoming` → Belum Berjalan, `ongoing` → Sedang Berjalan, `done` → Selesai.
- All Pest test helper functions must have unique names across the suite (prefix with `sync`).

## Review Focus

- A returned activity (`approval_status='returned'`) must still be editable, deletable, and resubmittable by its owner, and must appear in the admin `returned` filter and approval history.
- A participant who withdraws must disappear from class/session rosters while checked-in attendance history is preserved; replacing them must not leave duplicate stale roster rows.
- Assigning a facilitator through the legacy Participants page must make the session visible to that facilitator and in the Learning schedule page (both `facilitator_id` and `session_facilitators`).
- Approval or status transition notifications must reach committee, facilitator, and participant accounts (not just the creator), without duplicating recipients.
- Existing activities with `approval_status='approved'` must show their real lifecycle status (Dibuka/Berjalan/Selesai/Diarsipkan), not "Disetujui".

---

### Task 1: Shared PHP activity status helper

**Files:**
- Create: `app/Support/ActivityStatus.php`
- Test: `tests/Unit/ActivityStatusTest.php`

**Interfaces:**
- Produces:
  - `ActivityStatus::label(?string $status): string`
  - `ActivityStatus::display(?string $status, ?string $approvalStatus): string`
  - `ActivityStatus::stage(?string $status, ?string $startsAt, ?string $endsAt): string` (returns `upcoming|ongoing|done`)
  - `ActivityStatus::stageLabel(?string $stage): string`

- [ ] **Step 1: Write the failing test**

Create `tests/Unit/ActivityStatusTest.php`:

```php
<?php

use App\Support\ActivityStatus;

it('maps activity lifecycle statuses to one canonical label set', function () {
    expect(ActivityStatus::label('draft'))->toBe('Draf');
    expect(ActivityStatus::label('pending_approval'))->toBe('Menunggu Persetujuan');
    expect(ActivityStatus::label('approved'))->toBe('Disetujui');
    expect(ActivityStatus::label('open'))->toBe('Dibuka');
    expect(ActivityStatus::label('ongoing'))->toBe('Berjalan');
    expect(ActivityStatus::label('completed'))->toBe('Selesai');
    expect(ActivityStatus::label('archived'))->toBe('Diarsipkan');
    expect(ActivityStatus::label('returned'))->toBe('Dikembalikan');
});

it('shows returned approval status over the draft lifecycle status', function () {
    expect(ActivityStatus::display('draft', 'returned'))->toBe('returned');
    expect(ActivityStatus::display('ongoing', 'approved'))->toBe('ongoing');
    expect(ActivityStatus::display('open', 'draft'))->toBe('open');
});

it('derives date stage and stage labels consistently', function () {
    $today = now()->toDateString();
    $yesterday = now()->subDay()->toDateString();
    $tomorrow = now()->addDay()->toDateString();

    expect(ActivityStatus::stage('open', $yesterday, $tomorrow))->toBe('ongoing');
    expect(ActivityStatus::stage('open', $tomorrow, now()->addDays(2)->toDateString()))->toBe('upcoming');
    expect(ActivityStatus::stage('open', now()->subDays(3)->toDateString(), $yesterday))->toBe('done');
    expect(ActivityStatus::stage('completed', $today, $tomorrow))->toBe('done');
    expect(ActivityStatus::stage('draft', now()->subDays(3)->toDateString(), $yesterday))->toBe('upcoming');
    expect(ActivityStatus::stageLabel('upcoming'))->toBe('Belum Berjalan');
    expect(ActivityStatus::stageLabel('ongoing'))->toBe('Sedang Berjalan');
    expect(ActivityStatus::stageLabel('done'))->toBe('Selesai');
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/ActivityStatusTest.php --compact`
Expected: FAIL (class `App\Support\ActivityStatus` not found).

- [ ] **Step 3: Implement `app/Support/ActivityStatus.php`**

Implement the four static methods. `stage()` matches the existing date logic currently duplicated in `RoleDashboardController::activityStage` and `AdminBgtkController::statusCategory`: completed/archived or (non-draft and end date before today) → `done`; ongoing or (non-draft and start ≤ today ≤ end) → `ongoing`; otherwise `upcoming`. Compare dates with `substr($date, 0, 10)` against `now()->toDateString()`. `display()` returns `'returned'` when `$approvalStatus === 'returned'`, otherwise `(string) $status`. `label()` falls back to `ucfirst($status)` or `'-'` for empty.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/ActivityStatusTest.php --compact`
Expected: PASS (3 tests).

---

### Task 2: Replace duplicated status/stage maps in controllers

**Files:**
- Modify: `app/Http/Controllers/RoleDashboardController.php`
- Modify: `app/Http/Controllers/AdminBgtkController.php`
- Test: `tests/Feature/ActivityStatusSyncTest.php`

**Interfaces:**
- Consumes: `ActivityStatus::label`, `ActivityStatus::stage`, `ActivityStatus::stageLabel` (Task 1).
- Produces: all role payloads expose labels/stages from `ActivityStatus`.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/ActivityStatusSyncTest.php` with unique helper names (`syncAdmin`, `syncPanitia`, `syncActivity`) and `uses(TestCase::class, RefreshDatabase::class)`:

```php
it('shows identical activity labels and stage across admin and panitia payloads', function () {
    $admin = syncAdmin();
    $panitia = syncPanitia();
    $activity = syncActivity($admin, [
        'status' => 'open',
        'approval_status' => 'approved',
        'starts_at' => now()->subDay()->toDateString(),
        'ends_at' => now()->addDay()->toDateString(),
    ]);
    DB::table('activity_committees')->insert([
        'activity_id' => $activity->id,
        'user_id' => $panitia->id,
        'position' => 'ketua',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($panitia)->get('/panitia/kegiatan')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('activities.0.status_label', 'Dibuka')
            ->where('activities.0.stage', 'ongoing'));

    $this->actingAs($admin)->get('/admin-bgtk/monitoring')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('summaries.0.status_category', 'ongoing')
            ->where('summaries.0.status_category_label', 'Sedang Berjalan'));

    $this->actingAs($admin)->get('/admin-bgtk')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('charts.activityStatus.labels', fn ($labels) => collect($labels)->contains('Dibuka')));
});
```

The monitoring summary lives under `summaries` (not `activities`); `activities` only has raw activity rows.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/ActivityStatusSyncTest.php --compact`
Expected: FAIL (panitia status_label is "Akan Datang", monitoring label uses duplicated logic, dashboard chart uses "Dibuka" already but role map differs).

- [ ] **Step 3: Replace duplicated maps**

In `RoleDashboardController`:
- `panitiaAssignments`: delete local `$statusLabels` (lines ~672-680); set `'status_label' => ActivityStatus::label((string) $row->status)`.
- `pimpinanMonitoring`/`pimpinanActivityDetail`/`pimpinanArchive` local `$statusLabels` maps (lines ~1275, ~1451, ~1675): replace lookups with `ActivityStatus::label(...)`.
- `adminBgtk`: build chart labels via `ActivityStatus::label($key)` for keys `draft`, `pending_approval`, `approved`, `open`, `ongoing`, `completed`, `archived`.
- `activityStage()`: delete private method and replace its call at line ~912 with `ActivityStatus::stage((string) $activity->status, $activity->starts_at, $activity->ends_at)`.

In `AdminBgtkController`:
- PDF method line ~86: delete local `$statusLabels`; use `ActivityStatus::label($summary['status'])` for the activity status. For the per-participant status cell at line ~99, use `ParticipantStatus::label($row['status'])` (that row is an application status, not an activity status).
- `monitoring()` line ~223-245: use `ActivityStatus::stage($activity->status, $activity->starts_at, $activity->ends_at)` and `ActivityStatus::stageLabel($category)`.
- Delete private `statusCategory()`.

Import `App\Support\ActivityStatus` (and `App\Support\ParticipantStatus` in `AdminBgtkController`) in both controllers.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/ActivityStatusSyncTest.php --compact`
Expected: PASS.

---

### Task 3: Fix returned activity lifecycle consistency

**Files:**
- Modify: `app/Services/ActivityApprovalService.php`
- Modify: `app/Services/ActivityService.php`
- Modify: `app/Policies/ActivityPolicy.php`
- Modify: `app/Http/Controllers/ActivityApprovalController.php`
- Modify: `tests/Feature/ActivityManagementTest.php`

**Interfaces:**
- Produces: returned activities have `approval_status='returned'`, `status='draft'`; edit/submit/delete guards accept `approval_status` in `['draft','returned']`; admin filter `status=returned` matches them.

- [ ] **Step 1: Update the existing test to pin the corrected behavior**

In `tests/Feature/ActivityManagementTest.php` line ~350 change:

```php
expect($returned->approval_status)->toBe('returned');
expect($returned->status)->toBe('draft');
```

Also assert the admin list filter finds it before editing:

```php
$this->actingAs($admin)->get('/admin-bgtk/activities?status=returned')
    ->assertOk()
    ->assertInertia(fn (Assert $page) => $page
        ->where('pagination.total', 1)
        ->where('activities.0.id', $returnable->id));
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/ActivityManagementTest.php --compact`
Expected: FAIL (`approval_status` is `draft`, filter returns 0).

- [ ] **Step 3: Implement returned status**

- `ActivityApprovalService::returnActivity`: update `approval_status` to `'returned'` (keep `status` => `'draft'`).
- `ActivityPolicy::update`, `submit`, `delete`: allow `in_array($activity->approval_status, ['draft', 'returned'], true)` instead of `=== 'draft'`.
- `ActivityService::update`: guard allows `$locked->status === 'draft' && in_array($locked->approval_status, ['draft','returned'], true)`; reset `approval_status` to `'draft'` on update? No — keep `'returned'` until resubmitted so the admin still sees "Dikembalikan" after edits. Only `submit()` changes it to `pending_approval`.
- `ActivityService::submit`: same guard; on submit set both `status` and `approval_status` to `pending_approval` and clear `return_reason`? Keep existing submit fields; do not clear `return_reason` (history/detail shows prior note) — set `approval_status='pending_approval'`, `status='pending_approval'`.
- `ActivityService::delete`: same guard.
- `ActivityApprovalController::index`: history query `whereIn('approval_status', ['approved', 'draft', 'returned'])`.
- `ActivityService::paginate` already filters `status=returned` by `approval_status='returned'`; leave as is.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/ActivityManagementTest.php --compact`
Expected: PASS (including resubmission flow after return).

---

### Task 4: Activity notification service and lifecycle notifications

**Files:**
- Create: `app/Services/ActivityNotificationService.php`
- Modify: `app/Services/ActivityApprovalService.php`
- Modify: `app/Http/Controllers/GraduationController.php`
- Test: `tests/Feature/ActivityNotificationSyncTest.php`

**Interfaces:**
- Consumes: `NotificationDispatchService::send(iterable $userIds, ?int $activityId, string $type, string $title, string $body, ?string $role = null)`.
- Produces:
  - `ActivityNotificationService::stakeholderIds(Activity $activity): array<int, string>` (creator + committees + session facilitators from both `class_sessions.facilitator_id` and `session_facilitators`)
  - `ActivityNotificationService::participantIds(Activity $activity): array<int, string>` (applications with status in `selected`, `confirmed`, `active_participant`, `passed`, `failed`)
  - `ActivityNotificationService::notify(Activity $activity, string $type, string $title, string $body, ?User $actor = null, bool $includeParticipants = false, array $extraUserIds = []): void`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/ActivityNotificationSyncTest.php` with unique helpers and `uses(TestCase::class, RefreshDatabase::class)`. Test setup: activity with committee user, facilitator user assigned to a `ClassSession`, participant application with status `active_participant`.

```php
it('notifies committee, facilitator and participants when an activity is approved', function () {
    // build pending_approval activity with budget_validated_at set, creator, committee, facilitator, participant
    app(\App\Services\ActivityApprovalService::class)->approve($activity, $kasubbag);

    expect(DB::table('notifications')->where('activity_id', $activity->id)->where('type', 'activity_approved')->where('user_id', $committee->id)->exists())->toBeTrue();
    expect(DB::table('notifications')->where('activity_id', $activity->id)->where('type', 'activity_approved')->where('user_id', $facilitator->id)->exists())->toBeTrue();
    expect(DB::table('notifications')->where('activity_id', $activity->id)->where('type', 'activity_approved')->where('user_id', $participant->id)->exists())->toBeTrue();
});

it('notifies committee and facilitator when a returned activity is re-opened for revision', function () {
    // pending_approval activity; call returnActivity($activity, $kasubbag, 'Lengkapi berkas')
    expect(DB::table('notifications')->where('type', 'activity_returned')->where('user_id', $committee->id)->exists())->toBeTrue();
    expect(DB::table('notifications')->where('type', 'activity_returned')->where('user_id', $facilitator->id)->exists())->toBeTrue();
    expect(DB::table('notifications')->where('type', 'activity_returned')->where('user_id', $participant->id)->exists())->toBeFalse();
});

it('notifies all activity stakeholders when the lifecycle status changes', function () {
    // activity open/approved; acting as admin/ketua with transition permission, PATCH /kegiatan/{id}/status status=ongoing
    expect(DB::table('notifications')->where('type', 'activity_status_changed')->where('user_id', $committee->id)->exists())->toBeTrue();
    expect(DB::table('notifications')->where('type', 'activity_status_changed')->where('user_id', $facilitator->id)->exists())->toBeTrue();
    expect(DB::table('notifications')->where('type', 'activity_status_changed')->where('user_id', $participant->id)->exists())->toBeTrue();
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/ActivityNotificationSyncTest.php --compact`
Expected: FAIL (no notifications for facilitator/participant; transition sends none).

- [ ] **Step 3: Implement the service and wire it**

- Create `ActivityNotificationService` as specified. `stakeholderIds` queries: `activities.created_by`, `activity_committees.user_id`, `class_sessions.facilitator_id` where activity, `session_facilitators.user_id` joined `class_sessions` where activity; unique string IDs, filter empty.
- `notify`: merge `stakeholderIds`, optional `participantIds`, and `$extraUserIds`; remove `$actor?->id`; call `$this->notifier->send($ids, $activity->id, $type, $title, $body)` only when non-empty.
- `ActivityApprovalService`: add constructor `public function __construct(private readonly ActivityNotificationService $notifications) {}`; replace the direct notification insert loop in `record()` with `$this->notifications->notify($activity, 'activity_'.$action, $action === 'approved' ? 'Kegiatan disetujui' : 'Kegiatan dikembalikan', $note ?? 'Status kegiatan diperbarui.', $actor, $action === 'approved')`.
- `GraduationController::transitionStatus`: add `ActivityNotificationService $notifications` parameter; after `$activity->update($update)`, call `$notifications->notify($activity->fresh(), 'activity_status_changed', $title, $body, $request->user(), true)` with title/body per target: ongoing → 'Kegiatan dimulai' / 'Kegiatan "'.$activity->title.'" telah berlangsung.'; completed → 'Kegiatan selesai' / ...; archived → 'Kegiatan diarsipkan' / ...

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/ActivityNotificationSyncTest.php --compact`
Expected: PASS.

---

### Task 5: Committee sync upsert and notifications

**Files:**
- Modify: `app/Services/ActivityService.php`
- Test: `tests/Feature/ActivityCommitteeSyncTest.php`

**Interfaces:**
- Consumes: `ActivityNotificationService::notify` (Task 4), `PanitiaPosition::label` (existing).
- Produces: `ActivityService::syncCommittees(int $activityId, array $committee): void` preserves unchanged rows, updates changed positions/ST fields, inserts additions, deletes removals, and notifies added/removed users.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/ActivityCommitteeSyncTest.php`:

```php
it('updates committees in place and notifies added and removed panitia', function () {
    $admin = syncCommitteeAdmin();
    $keep = syncCommitteePanitia();
    $remove = syncCommitteePanitia();
    $add = syncCommitteePanitia();

    $activity = syncCommitteeActivity($admin, [
        ['user_id' => $keep->id, 'position' => 'pj'],
        ['user_id' => $remove->id, 'position' => 'anggota'],
    ]);
    $keepRowId = DB::table('activity_committees')->where('activity_id', $activity->id)->where('user_id', $keep->id)->value('id');

    $this->actingAs($admin)->patch("/admin-bgtk/activities/{$activity->id}", syncCommitteePayload($activity, [
        ['user_id' => $keep->id, 'position' => 'ketua'],
        ['user_id' => $add->id, 'position' => 'keuangan'],
    ]))->assertRedirect('/admin-bgtk/activities');

    expect(DB::table('activity_committees')->where('activity_id', $activity->id)->where('user_id', $keep->id)->value('id'))->toBe($keepRowId);
    expect(DB::table('activity_committees')->where('activity_id', $activity->id)->where('user_id', $keep->id)->value('position'))->toBe('ketua');
    expect(DB::table('activity_committees')->where('activity_id', $activity->id)->where('user_id', $remove->id)->exists())->toBeFalse();
    expect(DB::table('activity_committees')->where('activity_id', $activity->id)->where('user_id', $add->id)->exists())->toBeTrue();
    expect(DB::table('notifications')->where('activity_id', $activity->id)->where('type', 'committee_assigned')->where('user_id', $add->id)->exists())->toBeTrue();
    expect(DB::table('notifications')->where('activity_id', $activity->id)->where('type', 'committee_removed')->where('user_id', $remove->id)->exists())->toBeTrue();
});
```

Reuse the payload builder from `ActivityManagementTest` by defining a local `syncCommitteePayload` mirroring `activityPayload` with `committee` overridden (do not call functions defined in another test file).

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/ActivityCommitteeSyncTest.php --compact`
Expected: FAIL (row id changes due to delete+reinsert, no notifications).

- [ ] **Step 3: Implement upsert + notifications**

- Add constructor `public function __construct(private readonly ActivityNotificationService $notifications) {}` to `ActivityService`.
- Rewrite `syncCommittees`: load existing rows keyed by `user_id`; for each incoming member update existing row (`position`, `nomor_st`, `tgl_st`, `file_st_url`, `updated_at`) or insert; collect added user IDs with their position and removed user IDs; delete rows whose `user_id` not in incoming list. After diff, load `$activity = Activity::find($activityId)`; if found, for each added call `$this->notifications->notify($activity, 'committee_assigned', 'Penugasan panitia', 'Anda ditugaskan sebagai '.PanitiaPosition::label($position).' pada kegiatan "'.$activity->title.'".', null, false, [$userId])`, and for removed call `$this->notifications->notify($activity, 'committee_removed', 'Penugasan dicabut', 'Penugasan Anda pada kegiatan "'.$activity->title.'" telah dicabut.', null, false, [$userId])`.
- Ensure create flow still inserts all members (added notifications on create are acceptable).

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/ActivityCommitteeSyncTest.php --compact`
Expected: PASS.

---

### Task 6: Unified facilitator and class/session roster sync

**Files:**
- Create: `app/Services/LearningRosterService.php`
- Modify: `app/Http/Controllers/LearningScheduleController.php`
- Modify: `app/Http/Controllers/ParticipantController.php`
- Modify: `app/Http/Controllers/ActivityController.php`
- Test: `tests/Feature/AssignmentSyncTest.php`

**Interfaces:**
- Consumes: `ActivityNotificationService::stakeholderIds` / `notify` (Task 4).
- Produces:
  - `LearningRosterService::syncFacilitator(ClassSession $session, ?string $facilitatorId): void` — updates `class_sessions.facilitator_id` and replaces `session_facilitators` rows for that session.
  - `LearningRosterService::syncClassParticipants(ClassSession $session): void` — upserts all `activity_class_members` of the session's class into `class_session_participants` with the application's current status, and deletes non-checked-in `class_session_participants` rows whose `user_id` is no longer a class member.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/AssignmentSyncTest.php`:

```php
it('assigns a facilitator to both facilitator sources from the participants page', function () {
    // activity + class + session without facilitator + facilitator user + ketua committee
    $this->actingAs($ketua)->post("/panitia/kegiatan/{$activity->id}/fasilitator", [
        'class_session_id' => $session->id,
        'user_id' => $facilitator->id,
    ])->assertRedirect();

    expect(DB::table('class_sessions')->where('id', $session->id)->value('facilitator_id'))->toBe($facilitator->id);
    expect(DB::table('session_facilitators')->where('class_session_id', $session->id)->where('user_id', $facilitator->id)->exists())->toBeTrue();

    $this->actingAs($facilitator)->get('/fasilitator')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Facilitator/Classes'));
});

it('removes stale session participants when a class member is moved or removed', function () {
    // class A with member, session in class A synced; move member to class B via POST /panitia/kelas/{classB}/peserta
    expect(DB::table('class_session_participants')->where('class_session_id', $sessionA->id)->where('user_id', $member->id)->exists())->toBeFalse();
    expect(DB::table('class_session_participants')->where('class_session_id', $sessionB->id)->where('user_id', $member->id)->exists())->toBeTrue();
});

it('keeps session facilitator rows aligned when the schedule facilitator changes', function () {
    // session assigned to facilitator A; PATCH /panitia/jadwal-sesi/{session} with facilitator B
    expect(DB::table('session_facilitators')->where('class_session_id', $session->id)->pluck('user_id')->all())->toBe([$facilitatorB->id]);
    expect(DB::table('class_sessions')->where('id', $session->id)->value('facilitator_id'))->toBe($facilitatorB->id);
});

it('notifies committee and facilitator when a session is scheduled', function () {
    // POST /panitia/kegiatan/{activity}/jadwal-sesi
    expect(DB::table('notifications')->where('type', 'schedule_created')->where('user_id', $ketua->id)->exists())->toBeTrue();
    expect(DB::table('notifications')->where('type', 'schedule_created')->where('user_id', $facilitator->id)->exists())->toBeTrue();
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/AssignmentSyncTest.php --compact`
Expected: FAIL (`facilitator_id` stays null on legacy route; stale session participants remain; panitia gets no schedule notification).

- [ ] **Step 3: Implement shared roster service and wire controllers**

- Create `LearningRosterService` with the two methods above. In `syncClassParticipants`, update existing rows' `application_id`, `status`, `updated_at`; insert missing rows with `created_at`/`updated_at`; delete rows for that session where `checked_in_at` is null and `user_id` not in member user IDs. When session has no `activity_class_id`, do nothing (keep existing guard).
- `LearningScheduleController`: inject `LearningRosterService` (constructor or method parameters); replace calls to private `syncSessionFacilitator`/`syncClassParticipantsToSession` with service calls; delete those private methods. In `storeSession`/`updateSession`, build notification recipients as `collect($activityNotifications->stakeholderIds($activity))->merge(ActivityClassMember::where('activity_class_id', $session->activity_class_id)->pluck('user_id'))->unique()->values()` and pass to `$notifier->send(...)`.
- `ParticipantController::assignFacilitator`: accept `LearningRosterService $roster` and `ActivityNotificationService $activityNotifications`; validate then load session and call `$roster->syncFacilitator($session, $v['user_id'])`; notify the facilitator via `$activityNotifications->notify($session->activity, 'facilitator_assigned', 'Penugasan fasilitator', 'Anda ditugaskan sebagai fasilitator sesi "'.$session->title.'".', $r->user(), false, [$v['user_id']])` (guard `$session->activity` null-safe; use `Activity::find($session->activity_id)`).
- `ActivityController::assignFacilitator`: same sync via injected `LearningRosterService` and notify facilitator.
- `ParticipantController::enrollSession`: accept `LearningRosterService $roster`; after inserting/updating the participant row with `status => $app->status` (not hardcoded `confirmed`), if the session has `activity_class_id`, also `updateOrInsert` `activity_class_members` for that class/application/user, then call `$roster->syncClassParticipants($session)` so the class roster and session roster agree.
- `ParticipantController::createSession`: accept optional `activity_class_id` (nullable, must belong to activity); default to the activity's first `activity_classes` id when omitted; create session; call `$roster->syncClassParticipants($session)`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/AssignmentSyncTest.php --compact`
Expected: PASS.

---

### Task 7: Sync participant status transitions to rosters and notify stakeholders

**Files:**
- Modify: `app/Services/ParticipantStatusService.php`
- Modify: `app/Services/AttendanceConfirmationService.php`
- Modify: `app/Http/Controllers/ParticipantController.php`
- Test: `tests/Feature/AssignmentSyncTest.php` (add cases)

**Interfaces:**
- Consumes: `ActivityNotificationService` (Task 4).
- Produces: `ParticipantStatusService::applyLocked` updates `class_session_participants.status` for the application and, on `withdrawn`, removes non-checked-in session rows and the `activity_class_members` row; withdrawal/replacement notify committee and facilitator.

- [ ] **Step 1: Add failing tests**

Append to `tests/Feature/AssignmentSyncTest.php`:

```php
it('updates session roster status when a participant status changes', function () {
    // confirmed application in class/session; manager withdraws via POST /pendaftaran/{application}/mundur
    expect(DB::table('class_session_participants')->where('application_id', $application->id)->exists())->toBeFalse();
    expect(DB::table('activity_class_members')->where('application_id', $application->id)->exists())->toBeFalse();
    expect(DB::table('notifications')->where('activity_id', $activity->id)->where('user_id', $ketua->id)->where('type', 'participant_withdrawn')->exists())->toBeTrue();
    expect(DB::table('notifications')->where('activity_id', $activity->id)->where('user_id', $facilitator->id)->where('type', 'participant_withdrawn')->exists())->toBeTrue();
});

it('notifies stakeholders when a participant is replaced', function () {
    // waitlisted replacement + selected withdrawn; POST /kegiatan/{activity}/ganti-peserta
    expect(DB::table('notifications')->where('activity_id', $activity->id)->where('type', 'participant_replaced')->where('user_id', $ketua->id)->exists())->toBeTrue();
    expect(DB::table('notifications')->where('activity_id', $activity->id)->where('type', 'participant_replaced')->where('user_id', $facilitator->id)->exists())->toBeTrue();
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/AssignmentSyncTest.php --compact`
Expected: FAIL (session/class rows remain; no stakeholder notifications).

- [ ] **Step 3: Implement roster sync and notifications**

- In `ParticipantStatusService::applyLocked`, after updating `applications.status`: `DB::table('class_session_participants')->where('application_id', $app->id)->update(['status' => $toStatus, 'updated_at' => now()])`. When `$toStatus === ParticipantStatus::WITHDRAWN`: delete `class_session_participants` rows for that application where `checked_in_at` is null, and delete `activity_class_members` where `application_id = $app->id`.
- In `AttendanceConfirmationService`, add `ActivityNotificationService $activityNotifications` to constructor. In `withdraw`, after status updates, load `Activity::find($application->activity_id)` and notify stakeholders: `$this->activityNotifications->notify($activity, 'participant_withdrawn', 'Peserta mengundurkan diri', 'Peserta pada kegiatan "'.$activity->title.'" mengundurkan diri: '.$reason, $actor)`. Also notify promoted participant? Existing applicant notification remains.
- In `ParticipantController::replaceParticipant`, after status changes, call injected `ActivityNotificationService::notify($activity, 'participant_replaced', 'Peserta diganti', 'Peserta pada kegiatan "'.$activity->title.'" telah diganti.', $actor)`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/AssignmentSyncTest.php --compact`
Expected: PASS.

---

### Task 8: Align frontend status labels, stage labels, and Admin activity display

**Files:**
- Modify: `resources/js/lib/status.ts`
- Modify: `resources/js/components/StatusPill.vue`
- Modify: `resources/js/pages/AdminBgtk/Activities.vue`
- Modify: `resources/js/pages/AdminBgtk/Monitoring.vue`
- Modify: `resources/js/pages/AdminBgtk/ActivityApproval.vue`
- Modify: `resources/js/pages/AdminBgtk/ActivityReview.vue`
- Modify: `resources/js/pages/Panitia/Ketua/Kegiatan.vue`

**Interfaces:**
- Consumes: PHP labels from Task 1/2 (same strings).
- Produces: `formatStatusLabel` returns canonical activity labels; `formatActivityStage(stage)` returns Belum Berjalan/Sedang Berjalan/Selesai.

- [ ] **Step 1: Add failing check (type-level assertion)**

There is no JS test runner in this repo. Use a quick runtime assertion via Node after editing? To keep TDD, first add a small check script? Skip new deps: verify with `npm run types:check` and a `grep` that no local activity status maps remain. Before editing, run:

Run: `grep -n "open: 'Valid'\|ongoing: 'Diproses'\|completed: 'Valid'" resources/js/lib/status.ts`
Expected: matches present (current wrong labels).

- [ ] **Step 2: Update `status.ts` and `StatusPill.vue`**

- In `LABELS` set: `open: 'Dibuka'`, `ongoing: 'Berjalan'`, `completed: 'Selesai'`, `archived: 'Diarsipkan'`, `approved: 'Disetujui'`, `pending_approval: 'Menunggu Persetujuan'`, `returned: 'Dikembalikan'`, `draft: 'Draf'`. Leave all other keys untouched.
- Export `formatActivityStage(raw?: string | null): string` mapping `upcoming` → `Belum Berjalan`, `ongoing` → `Sedang Berjalan`, `done` → `Selesai`, default `'-'`.
- In `StatusPill.vue` `toneMap` add `'dikembalikan': 'amber'`, `'disetujui': 'green'`, `'menunggu persetujuan': 'amber'`.

- [ ] **Step 3: Update pages**

- `AdminBgtk/Activities.vue`: import `formatStatusLabel` from `@/lib/status`; replace local `statusLabel` map with `formatStatusLabel`; change `displayStatus` to `(activity: ActivityRow): string => (activity.approval_status === 'returned' ? 'returned' : activity.status)`; update `statusTone` so `returned` → amber, `pending_approval` → amber, `draft` → slate, `open|ongoing|completed|approved` → green, else blue.
- `AdminBgtk/Monitoring.vue`: remove local `statusLabel` map and import `formatStatusLabel`; keep local `statusTone` or adjust for returned amber.
- `AdminBgtk/ActivityApproval.vue`: remove local `statusLabel` map and use `formatStatusLabel` for `approval_status` labels.
- `AdminBgtk/ActivityReview.vue`: remove local `statusLabel` map and use `formatStatusLabel` for `approval_status`/`status` labels.
- `Panitia/Ketua/Kegiatan.vue`: remove local `stageLabels` and import `formatActivityStage`; template uses `formatActivityStage(String(row.stage))`.

- [ ] **Step 4: Verify frontend**

Run: `npm run types:check && npm run build`
Expected: both exit 0. Also run `grep -n "open: 'Valid'\|ongoing: 'Diproses'" resources/js/lib/status.ts` and expect no matches.

---

### Task 9: Full verification and regression run

**Files:** none new; verify all touched areas.

- [ ] **Step 1: Run targeted Pest suite**

Run: `php artisan test tests/Unit/ActivityStatusTest.php tests/Feature/ActivityStatusSyncTest.php tests/Feature/ActivityManagementTest.php tests/Feature/ActivityNotificationSyncTest.php tests/Feature/ActivityCommitteeSyncTest.php tests/Feature/AssignmentSyncTest.php tests/Feature/AdminActivityAccessTest.php tests/Feature/PanitiaPositionMatrixTest.php tests/Feature/FacilitatorDinamisTest.php tests/Feature/FacilitatorTest.php tests/Feature/ParticipantActivityDetailTest.php tests/Feature/ParticipantLifecycleTest.php tests/Feature/DashboardTest.php tests/Feature/RoleCompletionTest.php tests/Feature/RoleWorkflowWave3Test.php tests/Feature/WorkflowSecurityTest.php --compact`
Expected: all pass.

- [ ] **Step 2: Run full Pest suite**

Run: `php artisan test --compact`
Expected: all pass. If failures appear in unrelated tests due to label changes, inspect whether the test asserted old label text and update it to the canonical label only when the assertion is about activity status labels.

- [ ] **Step 3: Run Pint and frontend checks**

Run: `./vendor/bin/pint --test && npm run types:check && npm run build`
Expected: all exit 0.
