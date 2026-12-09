<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Daftar 10 Jurusan Aktif SMKN 2 Garut (Tanpa DPIB)
    |--------------------------------------------------------------------------
    | Setiap kode memetakan ke berkas modular di:
    | resources/data/attendance_quotes/{key}.php
    | yang masing-masing memuat 50 quotes x 4 kondisi = 200 quotes unik.
    */
    'majors' => [
        'gp' => [
            'code' => 'GP',
            'name' => 'Teknik Geologi Pertambangan',
            'keywords' => ['geologi', 'pertambangan', 'tambang'],
        ],
        'tav' => [
            'code' => 'TAV',
            'name' => 'Teknik Audio Video',
            'keywords' => ['audio video', 'audio-video'],
        ],
        'fi' => [
            'code' => 'FI',
            'name' => 'Farmasi Industri',
            'keywords' => ['farmasi industri', 'farmasi'],
        ],
        'dkv' => [
            'code' => 'DKV',
            'name' => 'Desain Komunikasi Visual',
            'keywords' => ['komunikasi visual', 'desain komunikasi'],
        ],
        'tl' => [
            'code' => 'TL',
            'name' => 'Teknik Logistik',
            'keywords' => ['teknik logistik', 'logistik'],
        ],
        'tei' => [
            'code' => 'TEI',
            'name' => 'Teknik Elektronika Industri',
            'keywords' => ['elektronika industri', 'elektronika'],
        ],
        'tkr' => [
            'code' => 'TKR',
            'name' => 'Teknik Kendaraan Ringan Otomotif',
            'keywords' => ['kendaraan ringan', 'otomotif'],
        ],
        'titl' => [
            'code' => 'TITL',
            'name' => 'Teknik Instalasi Tenaga Listrik',
            'keywords' => ['instalasi tenaga listrik', 'tenaga listrik'],
        ],
        'tp' => [
            'code' => 'TP',
            'name' => 'Teknik Pemesinan',
            'keywords' => ['pemesinan', 'permesinan'],
        ],
        'pspt' => [
            'code' => 'PSPT',
            'name' => 'Produksi dan Siaran Program Televisi',
            'keywords' => ['siaran program televisi', 'broadcasting', 'perfilman', 'televisi'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Pemetaan Alias Kode Jurusan ke Kunci Utama
    |--------------------------------------------------------------------------
    */
    'aliases' => [
        'GP' => 'gp',
        'TAV' => 'tav',
        'FI' => 'fi',
        'TF' => 'fi',
        'DKV' => 'dkv',
        'TL' => 'tl',
        'LOG' => 'tl',
        'TLG' => 'tl',
        'TEI' => 'tei',
        'TKR' => 'tkr',
        'TKRO' => 'tkr',
        'TITL' => 'titl',
        'TP' => 'tp',
        'PSPT' => 'pspt',
        'BC' => 'pspt',
    ],

    /*
    |--------------------------------------------------------------------------
    | Kode Jurusan yang Dikecualikan Secara Eksplisit
    |--------------------------------------------------------------------------
    */
    'excluded_codes' => [
        'DPIB',
    ],

    /*
    |--------------------------------------------------------------------------
    | Fallback Pack untuk Siswa Tanpa Jurusan / Pengujian Umum
    |--------------------------------------------------------------------------
    */
    'fallback_key' => 'umum',

    /*
    |--------------------------------------------------------------------------
    | Variasi Label Tombol Tutup Santai
    |--------------------------------------------------------------------------
    */
    'cta_labels' => [
        'checkin' => [
            'Siap, Gas Kerja!',
            'Oke, Mode Magang Aktif!',
            'Mantap, Lanjut Beraksi!',
            'Valid, Mari Produktif!',
        ],
        'checkin_late' => [
            'Ampun, Besok Lebih Pagi!',
            'Siap, Langsung Tebus Kerja!',
            'Oke, Besok Pasang 5 Alarm!',
            'Valid, Langsung Fokus Gas!',
        ],
        'checkout' => [
            'Oke, OTW Pulang!',
            'Siap, Hati-hati di Jalan!',
            'Mantap, Waktunya Rebahan!',
            'Sip, Sampai Besok!',
        ],
        'all_complete' => [
            'Mantap! Pulang Tanpa Beban',
            '100% Tuntas, OTW Pulang!',
            'Lega Pol, Sampai Besok!',
            'Komplit! Saatnya Rehat',
        ],
    ],
];
