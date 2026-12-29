<?php

it('keeps notifikasi out of every role menu and uses the agreed menu labels', function () {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/config/role-menu.ts');

    expect($source)->not->toMatch("/label:\s*'Notifikasi'/i")
        ->and($source)->not->toContain("href: '/notifikasi'");

    foreach (['peserta', 'panitia', 'panitia:pj', 'panitia:ketua', 'panitia:anggota', 'panitia:keuangan', 'fasilitator', 'pimpinan', 'admin_bgtk', 'super_admin'] as $role) {
        expect($source)->toContain("buildMenu('{$role}')");
    }

    expect(substr_count($source, "label: 'Profil'"))->toBe(1)
        ->and($source)->toContain("{ label: 'Profil', href: '/settings/profile'");

    expect($source)->toContain("{ label: 'Persetujuan', href: '/pimpinan/persetujuan'")
        ->and($source)->not->toContain('Dashboard Eksekutif')
        ->and($source)->not->toContain("href: '/fasilitator/rtl'")
        ->and($source)->toContain("{ label: 'Keamanan Akun', href: '/settings/security'")
        ->and($source)->toContain("{ label: 'Keamanan', href: '/super-admin/security'")
        ->and($source)->not->toMatch("/label:\s*'Keamanan'[^}]*soon:\s*true/");
});

it('gives every panitia position the same three sidebar destinations', function () {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/config/role-menu.ts');

    foreach (['panitia', "'panitia:pj'", "'panitia:ketua'", "'panitia:anggota'", "'panitia:keuangan'"] as $key) {
        expect($source)->toContain("{$key}: panitiaMenuItems,");
    }

    expect($source)->toContain("{ label: 'Kegiatan', href: '/panitia/kegiatan'")
        ->and($source)->toContain("{ label: 'Riwayat Kegiatan', href: '/panitia/riwayat'")
        ->and($source)->not->toContain("href: '/panitia/pj/");
});
