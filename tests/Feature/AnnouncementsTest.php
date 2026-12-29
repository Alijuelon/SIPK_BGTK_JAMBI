<?php

use App\Models\Announcement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('renders announcement list and detail from published announcements', function () {
    $published = Announcement::factory()->published()->create([
        'title' => 'Pendaftaran Program Dibuka',
        'category' => 'Pendaftaran',
    ]);
    Announcement::factory()->published()->create([
        'title' => 'Pendaftaran Program Berikutnya',
        'category' => 'Pendaftaran',
    ]);

    $this->get('/pengumuman')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Announcements/Index')
            ->has('announcements', 2)
            ->where('categories', ['Pendaftaran']));

    $this->get('/pengumuman/'.$published->id)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Announcements/Show')
            ->where('announcement.title', 'Pendaftaran Program Dibuka')
            ->where('announcement.content', $published->body)
            ->has('related', 1));

    $this->get('/pengumuman/'.$published->slug)->assertOk();

    $this->get('/pengumuman/tidak-ada')->assertNotFound();
});

it('hides draft announcements and unlists future publications', function () {
    $draft = Announcement::factory()->create(['title' => 'Draf Internal']);
    $scheduled = Announcement::factory()->create([
        'status' => 'published',
        'published_at' => now()->addDay(),
        'title' => 'Terbit Nanti',
    ]);
    Announcement::factory()->pinned()->published()->create(['title' => 'Disematkan']);

    $this->get('/pengumuman')->assertInertia(fn (Assert $page) => $page
        ->has('announcements', 1)
        ->where('announcements.0.title', 'Disematkan'));

    $this->get('/pengumuman/'.$draft->id)->assertNotFound();
    $this->get('/pengumuman/'.$scheduled->id)->assertNotFound();
});

it('filters and paginates announcements on the server', function () {
    Announcement::factory()->published()->create(['title' => 'Berita Satu', 'category' => 'Jadwal']);
    Announcement::factory()->published()->create(['title' => 'Berita Dua', 'category' => 'Kebijakan']);
    Announcement::factory()->published()->create(['title' => 'Berita Tiga', 'category' => 'Jadwal']);

    $this->get('/pengumuman?category=Jadwal')->assertInertia(fn (Assert $page) => $page
        ->where('pagination.total', 2)
        ->has('announcements', 2));

    $this->get('/pengumuman?q=Kebijakan')->assertInertia(fn (Assert $page) => $page
        ->where('pagination.total', 0));

    $this->get('/pengumuman?q=Dua')->assertInertia(fn (Assert $page) => $page
        ->where('pagination.total', 1)
        ->where('announcements.0.title', 'Berita Dua'));
});
