<?php

use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('redirects the legacy nuptk/nik check to cek-gtk without static test codes', function () {
    $this->get('/cek-nuptk-nik')->assertRedirect('/cek-gtk');
    $this->post('/cek-nuptk-nik', ['code' => 'SASARAN123'])->assertRedirect('/cek-gtk');
});

it('renders public pages with empty database', function () {
    foreach (['/', '/program', '/pengumuman', '/cek-sertifikat', '/styleguide'] as $route) {
        $this->get($route)->assertOk();
    }

    $this->get('/program')->assertInertia(fn (Assert $page) => $page
        ->component('Programs/Index')
        ->where('programs', [])
        ->where('pagination.total', 0));

    $this->get('/pengumuman')->assertInertia(fn (Assert $page) => $page
        ->component('Announcements/Index')
        ->where('announcements', [])
        ->where('pagination.total', 0));
});

it('renders public program detail from published activities only', function () {
    $open = Activity::factory()->open()->create([
        'title' => 'Pelatihan Pembelajaran Berdampak',
        'level' => 'SD',
        'region' => 'Kota Bandung',
    ]);
    $draft = Activity::factory()->create();
    $pending = Activity::factory()->create(['approval_status' => 'pending_approval', 'status' => 'pending_approval']);

    $this->get('/program/'.$open->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Programs/Show')
            ->where('program.id', $open->id)
            ->where('program.title', 'Pelatihan Pembelajaran Berdampak')
            ->where('program.status', 'dibuka')
            ->where('program.requirements', ['Surat Tugas', 'KTP']));

    $this->get('/program/'.$draft->id)->assertNotFound();
    $this->get('/program/'.$pending->id)->assertNotFound();
    $this->get('/program/tidak-ada')->assertNotFound();
});

it('filters, searches and paginates programs on the server', function () {
    Activity::factory()->open()->create(['title' => 'Pelatihan Literasi', 'level' => 'SD', 'region' => 'Kota Bandung', 'mode' => 'Luring']);
    Activity::factory()->open()->create(['title' => 'Workshop Numerasi', 'level' => 'SMP', 'region' => 'Kota Cimahi', 'mode' => 'Daring']);
    Activity::factory()->open()->create(['title' => 'Seminar Kepemimpinan', 'level' => 'SMA', 'region' => 'Kota Bandung', 'mode' => 'Hybrid']);

    $this->get('/program?level=SMP')->assertInertia(fn (Assert $page) => $page
        ->where('programs', fn ($programs) => count($programs) === 1 && $programs[0]['title'] === 'Workshop Numerasi')
        ->where('pagination.total', 1));

    $this->get('/program?q=literasi')->assertInertia(fn (Assert $page) => $page
        ->where('pagination.total', 1)
        ->where('programs.0.title', 'Pelatihan Literasi'));

    $this->get('/program?region=Kota%20Bandung')->assertInertia(fn (Assert $page) => $page
        ->where('pagination.total', 2));

    $this->get('/program')->assertInertia(fn (Assert $page) => $page
        ->has('programs', 3)
        ->where('filters.levels', ['SD', 'SMA', 'SMP']));
});

it('counts registered seats and hides full quota status correctly', function () {
    $activity = Activity::factory()->open()->create(['quota' => 1]);
    Application::factory()->activeParticipant()->create(['activity_id' => $activity->id]);

    $this->get('/program/'.$activity->id)->assertInertia(fn (Assert $page) => $page
        ->where('program.registered', 1)
        ->where('program.status', 'penuh'));
});

it('shows real statistics and latest published announcements on the homepage', function () {
    $activity = Activity::factory()->open()->create(['region' => 'Kota Bandung']);
    Announcement::factory()->published()->create(['title' => 'Pengumuman Terbaru']);
    Announcement::factory()->create(['title' => 'Draf Internal']);

    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Welcome')
        ->has('programs', 1)
        ->has('announcements', 1)
        ->where('announcements.0.title', 'Pengumuman Terbaru')
        ->where('stats.0.label', 'Program terlaksana')
        ->where('stats.0.value', '1'));
});
