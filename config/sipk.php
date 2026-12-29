<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Wajib 2FA
    |--------------------------------------------------------------------------
    | Bawaannya true. Hanya boleh dimatikan di environment local; di production
    | nilai ini selalu dianggap true (lihat EnsureMandatoryTwoFactor).
    */
    'enforce_2fa' => env('ENFORCE_2FA', true),

    /*
    |--------------------------------------------------------------------------
    | Peran kanonik (PRD)
    |--------------------------------------------------------------------------
    */
    'roles' => [
        'super_admin',
        'admin_bgtk',
        'pimpinan',
        'panitia',
        'fasilitator',
        'peserta',
        'arsiparis',
    ],

    /*
    | Peran yang kodenya dipertahankan tetapi fiturnya ditunda: tidak
    | ditawarkan di UI maupun akun seed sampai diaktifkan kembali.
    */
    'pending_roles' => [
        'arsiparis',
    ],

    /*
    | Peran internal yang wajib 2FA di server.
    */
    'two_factor_roles' => [
        'super_admin',
        'admin_bgtk',
        'pimpinan',
        'arsiparis',
    ],

    /*
    | Peran keuangan yang boleh membuka area /keuangan (Panitia posisi Keuangan).
    */
    'finance_roles' => [
        'panitia',
    ],

    /*
    | Identitas balai pada kop surat. Dapat diubah Super Admin (Identitas Balai)
    | beserta nama pejabat penanda tangan.
    */
    'office' => [
        'province' => 'Jambi',
        'city' => 'Jambi',
    ],

    /*
    |--------------------------------------------------------------------------
    | Seeding
    |--------------------------------------------------------------------------
    | Dibaca lewat config agar aman saat config di-cache. Jangan isi nilai
    | rahasia di file contoh.
    */
    'seed' => [
        // dev = data pengembangan penuh (DevDataSeeder); manual = satu alur data
        // siap uji manual dengan satu akun per peran (ManualFlowSeeder).
        'profile' => env('SEED_PROFILE', 'dev'),
        'default_password' => env('SEED_DEFAULT_PASSWORD', ''),
        'two_factor_secret' => env('SEED_2FA_SECRET', ''),
        // Sementara ini boleh dimatikan di local (SEED_2FA=false) agar akun dev
        // tidak memakai 2FA. Di testing/production biarkan true (default).
        'seed_two_factor' => env('SEED_2FA', true),
        'scale' => env('SEED_SCALE'),
        'superadmin_email' => env('SEED_SUPERADMIN_EMAIL', ''),
        'superadmin_password' => env('SEED_SUPERADMIN_PASSWORD', ''),
        'superadmin_name' => env('SEED_SUPERADMIN_NAME', ''),
    ],
];
