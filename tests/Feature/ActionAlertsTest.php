<?php

use App\Models\User;
use App\Services\AlertService;
use App\Services\NotificationDispatchService;
use App\Support\AlertRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function alertUser(string $role, array $attributes = []): User
{
    $user = User::factory()->create(array_merge([
        'is_active' => true,
        'email_verified_at' => now(),
        'otp_verified_at' => now(),
        'gtk_check_verified_at' => now(),
    ], $attributes));
    $user->roles()->create(['role' => $role]);

    return $user;
}

/**
 * @return array<string, mixed>|null
 */
function resolveAlertFor(string $uri, string $method, User $actor): ?array
{
    $route = collect(Route::getRoutes())->first(
        fn ($route) => $route->uri() === $uri && in_array($method, $route->methods(), true)
    );

    expect($route)->not->toBeNull("Route {$method} {$uri} tidak ditemukan");

    $request = Request::create('/'.$uri, $method);
    $request->setRouteResolver(fn () => $route);
    $route->bind($request);
    $request->setUserResolver(fn () => $actor);

    return AlertRegistry::resolve($request, $actor);
}

it('mengirim alert ke pelaku, pengguna terdampak, dan role terkait saat akun dinonaktifkan', function () {
    $actor = alertUser('super_admin');
    $otherSuperAdmin = alertUser('super_admin');
    $adminBgtk = alertUser('admin_bgtk');
    $target = alertUser('peserta');

    $this->actingAs($actor)
        ->patch("/super-admin/accounts/{$target->id}/toggle")
        ->assertRedirect();

    expect($target->fresh()->is_active)->toBeFalse();

    $targetAlert = DB::table('notifications')
        ->where('user_id', $target->id)
        ->where('type', 'alert.account.toggled')
        ->first();
    expect($targetAlert)->not->toBeNull()
        ->and($targetAlert->title)->toBe('Akun Anda dinonaktifkan')
        ->and($targetAlert->body)->toContain($actor->name);

    foreach ([$actor, $otherSuperAdmin, $adminBgtk] as $recipient) {
        $row = DB::table('notifications')
            ->where('user_id', $recipient->id)
            ->where('type', 'alert.account.toggled')
            ->first();
        expect($row)->not->toBeNull("Notifikasi tidak diterima oleh {$recipient->name}")
            ->and($row->title)->toBe('Akun pengguna dinonaktifkan');
    }

    expect(DB::table('notifications')
        ->where('user_id', $target->id)
        ->where('title', 'Akun Anda dinonaktifkan')
        ->count())->toBe(1);
});

it('mengirim alert saat super admin mengaktifkan kembali akun pengguna', function () {
    $superAdmin = alertUser('super_admin');
    $target = alertUser('admin_bgtk', ['is_active' => false]);

    $this->actingAs($superAdmin)
        ->patch("/super-admin/accounts/{$target->id}/toggle")
        ->assertRedirect();

    expect($target->fresh()->is_active)->toBeTrue();

    expect(DB::table('notifications')
        ->where('user_id', $target->id)
        ->where('type', 'alert.account.toggled')
        ->value('title'))->toBe('Akun Anda diaktifkan');

    expect(DB::table('notifications')
        ->where('user_id', $superAdmin->id)
        ->where('type', 'alert.account.toggled')
        ->value('title'))->toBe('Akun pengguna diaktifkan');
});

it('menyaring notifikasi aksi sesuai peran aktif dan tetap menampilkan notifikasi pribadi', function () {
    $multi = alertUser('panitia');
    $multi->roles()->create(['role' => 'fasilitator']);
    $activity = \App\Models\Activity::factory()->create();
    \App\Models\ClassSession::create([
        'activity_id' => $activity->id,
        'title' => 'Sesi Uji',
        'starts_at' => now(),
        'ends_at' => now()->addHour(),
        'total_jp' => 2,
        'qr_secret_encrypted' => 'secret',
        'facilitator_id' => $multi->id,
    ]);
    $actor = alertUser('admin_bgtk');

    app(AlertService::class)->dispatch(
        actor: $actor,
        type: 'alert.class.created',
        title: 'Kelas pelatihan dibuat',
        body: 'Aksi dilakukan oleh Admin',
        roles: ['fasilitator'],
    );
    app(NotificationDispatchService::class)->send([$multi->id], null, 'personal.info', 'Info pribadi', 'Isi');

    expect(DB::table('notifications')->where('user_id', $multi->id)->where('role', 'fasilitator')->count())->toBe(1)
        ->and(DB::table('notifications')->where('user_id', $multi->id)->where('role', 'panitia')->count())->toBe(0)
        ->and(DB::table('notifications')->where('user_id', $multi->id)->whereNull('role')->count())->toBe(1);

    $this->actingAs($multi->fresh())
        ->withSession(['active_role' => 'panitia'])
        ->get('/notifikasi')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('notifications', 1)
            ->where('notifications.0.title', 'Info pribadi')
            ->where('unreadCount', 1));

    $this->actingAs($multi->fresh())
        ->withSession(['active_role' => 'fasilitator'])
        ->get('/notifikasi')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('notifications', 2)
            ->where('unreadCount', 2));

    $this->actingAs($multi->fresh())
        ->withSession(['active_role' => 'panitia'])
        ->get('/settings/profile')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('notifications.items', 1)
            ->where('notifications.items.0.title', 'Info pribadi')
            ->where('notifications.unread_count', 1));

    $this->actingAs($multi->fresh())
        ->withSession(['active_role' => 'fasilitator'])
        ->get('/settings/profile')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('notifications.items', 2)
            ->where('notifications.unread_count', 2));
});

it('mencatat alert untuk pelaku saat mengubah profil dan tidak mencatat untuk aksi baca notifikasi', function () {
    $user = alertUser('peserta');

    $this->actingAs($user)
        ->patch('/settings/profile', ['name' => 'Nama Baru', 'email' => $user->email])
        ->assertRedirect();

    expect(DB::table('notifications')
        ->where('user_id', $user->id)
        ->where('type', 'alert.profile.updated')
        ->count())->toBe(1);

    $notificationId = DB::table('notifications')->insertGetId([
        'user_id' => $user->id,
        'activity_id' => null,
        'type' => 'test',
        'title' => 'Tes',
        'body' => 'Tes',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $before = DB::table('notifications')->count();

    $this->actingAs($user)
        ->post("/notifikasi/{$notificationId}/baca")
        ->assertRedirect();

    expect(DB::table('notifications')->count())->toBe($before);
});

it('tidak mengirim alert ketika aksi gagal validasi', function () {
    $actor = alertUser('admin_bgtk');

    $this->actingAs($actor)
        ->post('/admin-bgtk/announcements', [])
        ->assertSessionHasErrors();

    expect(DB::table('notifications')->count())->toBe(0);
});

it('memetakan aksi utama setiap role ke alert dengan role penerima yang relevan', function () {
    $actor = alertUser('super_admin');

    $rules = [
        ['super-admin/accounts/{user}/toggle', 'PATCH', 'alert.account.toggled', ['super_admin', 'admin_bgtk']],
        ['super-admin/accounts/{user}', 'DELETE', 'alert.account.deleted', ['super_admin', 'admin_bgtk']],
        ['super-admin/users/{user}/recover', 'POST', 'alert.account.recovered', ['super_admin', 'admin_bgtk']],
        ['super-admin/master/{table}/{id}', 'DELETE', 'alert.master.deleted', ['super_admin', 'admin_bgtk']],
        ['super-admin/audit/{id}', 'DELETE', 'alert.audit_logs.deleted', ['super_admin']],
        ['super-admin/audit', 'DELETE', 'alert.audit_logs.cleared', ['super_admin']],
        ['admin-bgtk/announcements', 'POST', 'alert.announcement.created', ['peserta', 'panitia', 'pimpinan']],
        ['approval/activities/{activity}/approve', 'POST', 'alert.activity.approved', ['pimpinan', 'panitia']],
        ['admin-bgtk/activities/{activity}/submit', 'POST', 'alert.activity.submitted', ['pimpinan', 'admin_bgtk', 'panitia']],
        ['panitia/kegiatan/{activity}/kelas', 'POST', 'alert.class.created', ['panitia', 'fasilitator']],
        ['fasilitator/sesi/{session}/materi', 'POST', 'alert.material.uploaded', ['fasilitator', 'panitia']],
        ['pendaftaran/{application}/ajukan', 'POST', 'alert.application.submitted', ['panitia', 'admin_bgtk']],
        ['sesi/{session}/presensi', 'POST', 'alert.attendance.scanned', ['fasilitator', 'panitia']],
        ['kegiatan/{activity}/keuangan/pagu', 'POST', 'alert.finance.budget_set', ['panitia', 'admin_bgtk', 'pimpinan']],
        ['kegiatan/{activity}/kelulusan/massal', 'POST', 'alert.graduation.bulk_decided', ['pimpinan', 'panitia']],
        ['sertifikat/{application}/terbitkan', 'POST', 'alert.certificate.issued', ['pimpinan', 'panitia']],
        ['tte/{document}/tandatangani', 'POST', 'alert.document.signed', ['panitia', 'admin_bgtk']],
        ['settings/profile', 'PATCH', 'alert.profile.updated', []],
    ];

    foreach ($rules as [$uri, $method, $type, $roles]) {
        $alert = resolveAlertFor($uri, $method, $actor);

        expect($alert)->not->toBeNull("Aksi {$uri} tidak memiliki alert")
            ->and($alert['type'])->toBe($type)
            ->and($alert['roles'])->toContain(...$roles)
            ->and($alert['title'])->not->toBe('');
    }

    expect(resolveAlertFor('notifikasi/{notification}/baca', 'POST', $actor))->toBeNull()
        ->and(resolveAlertFor('login', 'POST', $actor))->toBeNull();
});
