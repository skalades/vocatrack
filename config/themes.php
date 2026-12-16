<?php

return [
    'default' => 'forest',

    'setting_key' => 'system_theme',

    'themes' => [
        'forest' => [
            'name' => 'Hijau Hutan & Lime (Bawaan)',
            'short_name' => 'Forest Lime',
            'badge' => 'BAWAAN',
            'description' => 'Palet bawaan VokaTrack bernuansa hijau hutan gelap dengan aksen hijau lime kontras tinggi.',
            'meta_color' => '#0B2B25',
            'background_color' => '#F1F4EC',
            'swatches' => [
                ['label' => 'Primer', 'hex' => '#0B2B25'],
                ['label' => 'Aksen', 'hex' => '#C6F26B'],
                ['label' => 'Sekunder', 'hex' => '#0F7A66'],
                ['label' => 'Kanvas', 'hex' => '#F1F4EC'],
            ],
            'preview' => [
                'primary' => '#0B2B25',
                'primary_dark' => '#071E1A',
                'accent' => '#C6F26B',
                'accent_ink' => '#0B2B25',
                'heritage' => '#0F7A66',
                'canvas' => '#F1F4EC',
                'muted' => '#A9C2B9',
            ],
        ],

        'royal-gold' => [
            'name' => 'Biru Royal, Emas & Merah Patriot (Palet Logo)',
            'short_name' => 'Royal Gold Patriot',
            'badge' => 'PALET LOGO',
            'description' => 'Palet warna resmi terinspirasi logo sekolah: biru royal kobalt (#124890), emas emblem (#FCAE3C), dan aksen merah patriot (#EA1824) dengan kontras tinggi WCAG AA/AAA.',
            'meta_color' => '#0D356E',
            'background_color' => '#F4F7FC',
            'swatches' => [
                ['label' => 'Biru Royal', 'hex' => '#124890'],
                ['label' => 'Emas Emblem', 'hex' => '#FCAE3C'],
                ['label' => 'Merah Patriot', 'hex' => '#EA1824'],
                ['label' => 'Kanvas', 'hex' => '#F4F7FC'],
            ],
            'preview' => [
                'primary' => '#0D356E',
                'primary_dark' => '#08234A',
                'accent' => '#FCAE3C',
                'accent_ink' => '#08234A',
                'heritage' => '#EA1824',
                'canvas' => '#F4F7FC',
                'muted' => '#B8CBE6',
            ],
        ],
    ],

    'vocational_emblems' => [
        [
            'code' => 'DPIB',
            'name' => 'Desain Pemodelan dan Informasi Bangunan',
            'tone' => 'primary',
        ],
        [
            'code' => 'GP',
            'name' => 'Teknik Geologi Pertambangan',
            'tone' => 'accent',
        ],
        [
            'code' => 'TKR',
            'name' => 'Teknik Kendaraan Ringan Otomotif',
            'tone' => 'primary',
        ],
        [
            'code' => 'TP',
            'name' => 'Teknik Pemesinan',
            'tone' => 'accent',
        ],
        [
            'code' => 'TITL',
            'name' => 'Teknik Instalasi Tenaga Listrik',
            'tone' => 'accent',
        ],
        [
            'code' => 'TAV',
            'name' => 'Teknik Audio Video',
            'tone' => 'primary',
        ],
        [
            'code' => 'TEI',
            'name' => 'Teknik Elektronika Industri',
            'tone' => 'heritage',
        ],
        [
            'code' => 'DKV',
            'name' => 'Desain Komunikasi Visual',
            'tone' => 'heritage',
        ],
        [
            'code' => 'PSPT',
            'name' => 'Produksi dan Siaran Program Televisi',
            'tone' => 'accent',
        ],
        [
            'code' => 'TL',
            'name' => 'Teknik Logistik',
            'tone' => 'primary',
        ],
        [
            'code' => 'FI',
            'name' => 'Farmasi Industri',
            'tone' => 'heritage',
        ],
    ],
];
