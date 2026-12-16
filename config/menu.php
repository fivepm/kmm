<?php

declare(strict_types=1);

return [
    [
        'label' => 'Dashboard',
        'icon' => 'dashboard',
        'route' => '/dashboard',
        'resource' => null,
        'ability' => 'R',
    ],
    [
        'label' => 'Data Master',
        'icon' => 'database',
        'children' => [
            ['label' => 'Kelompok', 'route' => '/kelompok', 'resource' => 'kelompok', 'ability' => 'R'],
            ['label' => 'Peserta', 'route' => '/peserta', 'resource' => 'peserta', 'ability' => 'R'],
            ['label' => 'Permohonan Foto', 'route' => '/foto', 'resource' => 'foto_peserta', 'ability' => 'R'],
            ['label' => 'Kategori Usia', 'route' => '/kategori-usia', 'resource' => 'kategori_usia', 'ability' => 'R'],
            ['label' => 'Akun', 'route' => '/akun', 'resource' => 'akun', 'ability' => 'R'],
        ],
    ],
    [
        'label' => 'Pengajian',
        'icon' => 'calendar',
        'children' => [
            ['label' => 'Jadwal Rutin', 'route' => '/event/rutin', 'resource' => 'event', 'ability' => 'R'],
            ['label' => 'Event Besar', 'route' => '/event/besar', 'resource' => 'event', 'ability' => 'R'],
            ['label' => 'Presensi', 'route' => '/presensi', 'resource' => 'presensi', 'ability' => 'R'],
            ['label' => 'Perizinan', 'route' => '/izin', 'resource' => 'izin', 'ability' => 'R'],
        ],
    ],
    [
        'label' => 'Notulensi',
        'icon' => 'file-text',
        'route' => '/notulensi',
        'resource' => 'notulensi',
        'ability' => 'R',
    ],
    [
        'label' => 'Keuangan',
        'icon' => 'wallet',
        'children' => [
            ['label' => 'Kas Desa', 'route' => '/kas', 'resource' => 'kas_desa', 'ability' => 'R'],
            ['label' => 'Tabungan Peserta', 'route' => '/tabungan', 'resource' => 'tabungan', 'ability' => 'R'],
            ['label' => 'Shodaqoh', 'route' => '/shodaqoh', 'resource' => 'shodaqoh_kas', 'ability' => 'R'],
        ],
    ],
    [
        'label' => 'Pengaturan',
        'icon' => 'settings',
        'children' => [
            ['label' => 'Nama & Logo Web', 'route' => '/pengaturan/situs', 'resource' => 'pengaturan_situs', 'ability' => 'R'],
            ['label' => 'QRIS', 'route' => '/pengaturan/qris', 'resource' => 'pengaturan_situs', 'ability' => 'R'],
            [
                'label' => 'Notifikasi WhatsApp',
                'resource' => 'wa',
                'ability' => 'R',
                'children' => [
                    ['label' => 'Template Pesan', 'route' => '/wa/template', 'resource' => 'wa', 'ability' => 'R'],
                    ['label' => 'Riwayat Pengiriman', 'route' => '/wa/riwayat', 'resource' => 'wa', 'ability' => 'R'],
                    ['label' => 'Pengaturan', 'route' => '/wa/pengaturan', 'resource' => 'wa', 'ability' => 'R'],
                ],
            ],
            ['label' => 'Log Aktivitas', 'route' => '/log', 'resource' => 'log_aktivitas', 'ability' => 'R'],
            ['label' => 'Profil', 'route' => '/profil', 'resource' => null, 'ability' => 'R'],
            ['label' => 'Passkey', 'route' => '/passkey', 'resource' => null, 'ability' => 'R'],
        ],
    ],
];
