@props([
    'variant' => 'mobile-tall',
    'class' => '',
])

@php
    $emblems = config('themes.vocational_emblems', []);

    $layouts = [
        'mobile-tall' => [
            'viewBox' => '0 0 390 260',
            'preserve' => 'xMaxYMin slice',
            'radius' => 15,
            'orbitA' => ['cx' => 350, 'cy' => 40, 'r1' => 64, 'r2' => 108, 'r3' => 152, 'wave' => 64],
            'orbitB' => ['cx' => 40, 'cy' => 240, 'r1' => 76, 'r2' => 118, 'wave' => 76],
            'connectors' => [
                'M 362 24 Q 332 16 302 24 T 244 34',
                'M 362 24 Q 368 52 358 80 T 304 96',
                'M 358 80 Q 370 114 358 146 T 348 212 Q 315 232 282 232',
                'M 28 86 Q 18 132 32 178 Q 84 224 146 238',
            ],
            'coords' => [
                'GP'   => [362, 24],
                'DPIB' => [302, 24],
                'TKR'  => [244, 34],
                'TP'   => [358, 80],
                'TITL' => [304, 96],
                'TEI'  => [358, 146],
                'TAV'  => [348, 212],
                'PSPT' => [282, 232],
                'DKV'  => [28, 86],
                'TL'   => [32, 178],
                'FI'   => [146, 238],
            ],
        ],
        'mobile-medium' => [
            'viewBox' => '0 0 390 220',
            'preserve' => 'xMaxYMin slice',
            'radius' => 13.5,
            'orbitA' => ['cx' => 350, 'cy' => 30, 'r1' => 55, 'r2' => 95, 'r3' => 135, 'wave' => 55],
            'orbitB' => ['cx' => 35, 'cy' => 210, 'r1' => 70, 'r2' => 110, 'wave' => 70],
            'connectors' => [
                'M 362 22 Q 333 14 304 22 T 246 30',
                'M 362 22 Q 370 48 360 74 T 306 86',
                'M 360 74 Q 372 104 360 134 T 346 186 Q 314 198 282 196',
                'M 28 72 Q 20 112 34 152 Q 86 188 152 198',
            ],
            'coords' => [
                'GP'   => [362, 22],
                'DPIB' => [304, 22],
                'TKR'  => [246, 30],
                'TP'   => [360, 74],
                'TITL' => [306, 86],
                'TEI'  => [360, 134],
                'TAV'  => [346, 186],
                'PSPT' => [282, 196],
                'DKV'  => [28, 72],
                'TL'   => [34, 152],
                'FI'   => [152, 198],
            ],
        ],
        'mobile-compact' => [
            'viewBox' => '0 0 390 176',
            'preserve' => 'xMaxYMin slice',
            'radius' => 13.5,
            'orbitA' => ['cx' => 332, 'cy' => 24, 'r1' => 48, 'r2' => 84, 'r3' => 122, 'wave' => 48],
            'orbitB' => ['cx' => 38, 'cy' => 152, 'r1' => 52, 'r2' => 86, 'wave' => 52],
            'connectors' => [
                'M 362 20 Q 334 12 306 20 T 250 26',
                'M 362 20 Q 372 44 362 68 T 310 76',
                'M 362 68 Q 372 95 360 122 Q 336 138 310 142 T 252 146 T 194 148 T 136 150 Q 82 152 34 138',
            ],
            'coords' => [
                'GP'   => [362, 20],
                'DPIB' => [306, 20],
                'TKR'  => [250, 26],
                'TP'   => [362, 68],
                'TITL' => [310, 76],
                'TEI'  => [360, 122],
                'TAV'  => [310, 142],
                'PSPT' => [252, 146],
                'DKV'  => [194, 148],
                'TL'   => [136, 150],
                'FI'   => [34, 138],
            ],
        ],
        'desktop-hero' => [
            'viewBox' => '0 0 1120 220',
            'preserve' => 'xMaxYMid slice',
            'radius' => 15,
            'orbitA' => ['cx' => 980, 'cy' => 54, 'r1' => 84, 'r2' => 142, 'r3' => 204, 'wave' => 84],
            'orbitB' => ['cx' => 865, 'cy' => 190, 'r1' => 68, 'r2' => 118, 'wave' => 68],
            'connectors' => [
                'M 1076 36 Q 1041 24 1006 34 T 936 44 T 864 36',
                'M 1062 108 Q 1027 104 992 114 T 922 118 T 846 108',
                'M 1048 178 Q 1008 188 968 182 T 884 180',
                'M 1076 36 Q 1082 72 1062 108 T 1048 178',
            ],
            'coords' => [
                'GP'   => [1076, 36],
                'DPIB' => [1006, 34],
                'TKR'  => [936, 44],
                'TP'   => [864, 36],
                'TITL' => [1062, 108],
                'TAV'  => [992, 114],
                'TEI'  => [922, 118],
                'DKV'  => [846, 108],
                'PSPT' => [1048, 178],
                'TL'   => [968, 182],
                'FI'   => [884, 180],
            ],
        ],
    ];

    $cfg = $layouts[$variant] ?? $layouts['mobile-tall'];
    $orbitA = $cfg['orbitA'];
    $orbitB = $cfg['orbitB'];
    $r = $cfg['radius'];
@endphp

<svg viewBox="{{ $cfg['viewBox'] }}"
     preserveAspectRatio="{{ $cfg['preserve'] }}"
     aria-hidden="true"
     {{ $attributes->merge(['class' => trim("vt-majors-bg hdr-rings absolute inset-0 w-full h-full pointer-events-none select-none {$class}")]) }}>

    <!-- Orbital Blueprint Rings & Subtle Radar Pulses -->
    <g class="hdr-ring-group hdr-ring-group--a vt-backdrop-orbit-a" style="transform-origin: {{ $orbitA['cx'] }}px {{ $orbitA['cy'] }}px">
        <circle class="vt-backdrop-ring" cx="{{ $orbitA['cx'] }}" cy="{{ $orbitA['cy'] }}" r="{{ $orbitA['r1'] }}" fill="none" stroke="#1C4A3E" stroke-width="1.6"/>
        <circle class="vt-backdrop-ring" cx="{{ $orbitA['cx'] }}" cy="{{ $orbitA['cy'] }}" r="{{ $orbitA['r2'] }}" fill="none" stroke="#1C4A3E" stroke-width="1.5"/>
        <circle class="vt-backdrop-ring" cx="{{ $orbitA['cx'] }}" cy="{{ $orbitA['cy'] }}" r="{{ $orbitA['r3'] }}" fill="none" stroke="#1C4A3E" stroke-width="1.5" stroke-dasharray="6 10"/>
        <circle class="hdr-ring-wave vt-backdrop-wave" cx="{{ $orbitA['cx'] }}" cy="{{ $orbitA['cy'] }}" r="{{ $orbitA['wave'] }}" fill="none" stroke="#C6F26B" stroke-width="1.4"/>
    </g>

    <g class="hdr-ring-group hdr-ring-group--b vt-backdrop-orbit-b" style="transform-origin: {{ $orbitB['cx'] }}px {{ $orbitB['cy'] }}px">
        <circle class="vt-backdrop-ring" cx="{{ $orbitB['cx'] }}" cy="{{ $orbitB['cy'] }}" r="{{ $orbitB['r1'] }}" fill="none" stroke="#1C4A3E" stroke-width="1.5"/>
        <circle class="vt-backdrop-ring" cx="{{ $orbitB['cx'] }}" cy="{{ $orbitB['cy'] }}" r="{{ $orbitB['r2'] }}" fill="none" stroke="#1C4A3E" stroke-width="1.5" stroke-dasharray="4 12"/>
        <circle class="hdr-ring-wave hdr-ring-wave--late vt-backdrop-wave vt-backdrop-wave--alt" cx="{{ $orbitB['cx'] }}" cy="{{ $orbitB['cy'] }}" r="{{ $orbitB['wave'] }}" fill="none" stroke="#C6F26B" stroke-width="1.4"/>
    </g>

    <!-- Vocational Constellation Connector Arcs -->
    <g fill="none">
        @foreach($cfg['connectors'] as $pathD)
            <path d="{{ $pathD }}" class="vt-backdrop-connector" stroke="#1C4A3E" stroke-width="1.15"/>
        @endforeach
    </g>

    <!-- 11 Jurusan Resmi SMKN 2 Garut -->
    <g>
        @foreach($emblems as $index => $emblem)
            @php
                $code = $emblem['code'];
                $tone = $emblem['tone'] ?? 'primary';
                [$x, $y] = $cfg['coords'][$code] ?? [0, 0];
                $slot = $index + 1;
            @endphp
            <g class="vt-major-node vt-major-node--{{ $slot }} vt-major-tone-{{ $tone }}"
               data-major="{{ $code }}"
               transform="translate({{ $x }}, {{ $y }})">
                <g class="vt-major-node-inner">
                    <circle class="vt-major-badge" cx="0" cy="0" r="{{ $r }}" stroke-width="1.15"/>
                    <g class="vt-major-icon" transform="translate(-8.2, -10.8) scale(0.68)" fill="none" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round">
                        @switch($code)
                            @case('DPIB')
                                {{-- Arsitektur & Pemodelan Bangunan --}}
                                <path d="M3 10.5L12 3l9 7.5"/>
                                <path d="M5 9.5V20h14V9.5"/>
                                <path d="M9.5 20v-6h5v6"/>
                                <path d="M8 10h8"/>
                                @break

                            @case('GP')
                                {{-- Geologi Pertambangan: Pegunungan & Kristal Mineral --}}
                                <path d="M2.5 19L8.5 8.5l4.2 6.2 3.3-4.7 5.5 9z"/>
                                <path d="M15.5 4.5l2.5-2 2.5 2-2.5 3.5-2.5-3.5z"/>
                                @break

                            @case('TKR')
                                {{-- Teknik Kendaraan Ringan: Kemudi Otomotif --}}
                                <circle cx="12" cy="12" r="8.5"/>
                                <circle cx="12" cy="12" r="2.2"/>
                                <path d="M4.2 10.5h5.7M14.1 10.5h5.7M12 14.2v6.3"/>
                                @break

                            @case('TP')
                                {{-- Teknik Pemesinan: Roda Gigi Presisi --}}
                                <circle cx="12" cy="12" r="3"/>
                                <path d="M12 2.8v2.2M12 19v2.2M4.8 12H2.8M21.2 12h-2M6.2 6.2L4.8 4.8M19.2 19.2l-1.4-1.4M17.8 6.2l1.4-1.4M4.8 19.2l1.4-1.4"/>
                                <circle cx="12" cy="12" r="6.8"/>
                                @break

                            @case('TITL')
                                {{-- Teknik Instalasi Tenaga Listrik: Petir Tegangan Tinggi --}}
                                <path d="M13.5 2.5L5.5 13h6l-1 8.5 8-10.5h-6l1-8.5z"/>
                                @break

                            @case('TAV')
                                {{-- Teknik Audio Video: Gelombang Equalizer Akustik --}}
                                <path d="M4 10v4M8 6.5v11M12 4v16M16 7.5v9M20 10.5v3"/>
                                @break

                            @case('TEI')
                                {{-- Teknik Elektronika Industri: Mikrokontroler / IC Chip --}}
                                <rect x="7" y="7" width="10" height="10" rx="1.8"/>
                                <rect x="10" y="10" width="4" height="4" rx="0.6"/>
                                <path d="M9.5 3v4M14.5 3v4M9.5 17v4M14.5 17v4M3 9.5h4M3 14.5h4M17 9.5h4M17 14.5h4"/>
                                @break

                            @case('DKV')
                                {{-- Desain Komunikasi Visual: Pena Vektor Bezier --}}
                                <path d="M12 3l6.5 9.5-3.5 5.5H9l-3.5-5.5L12 3z"/>
                                <path d="M12 3v7.5"/>
                                <circle cx="12" cy="12.5" r="1.4"/>
                                <path d="M7.5 21h9"/>
                                @break

                            @case('PSPT')
                                {{-- Broadcasting & Perfilman: Kamera Siaran & Sinyal --}}
                                <rect x="3" y="8" width="12.5" height="9" rx="2"/>
                                <path d="M15.5 10.5l5-2.8v9.6l-5-2.8"/>
                                <path d="M6 5.5a7 7 0 0 1 6 0"/>
                                @break

                            @case('TL')
                                {{-- Teknik Logistik: Kubus Kargo Isometrik --}}
                                <path d="M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3z"/>
                                <path d="M12 12l8-4.5M12 12v9M12 12L4 7.5"/>
                                <path d="M8.5 5.1l7.8 4.4"/>
                                @break

                            @case('FI')
                                {{-- Farmasi Industri: Labu Erlenmeyer & Reaksi --}}
                                <path d="M9 3h6M10.5 3v5.5L5.2 18.2A2 2 0 0 0 7 21h10a2 2 0 0 0 1.8-2.8L13.5 8.5V3"/>
                                <path d="M7.3 15.5h9.4"/>
                                <circle cx="11" cy="18" r="0.8"/>
                                @break
                        @endswitch
                    </g>
                    <text class="vt-major-label"
                          x="0"
                          y="{{ $r >= 15 ? 11.2 : 10.2 }}"
                          text-anchor="middle"
                          font-size="{{ $r >= 15 ? '4.7' : '4.3' }}"
                          font-weight="800"
                          letter-spacing="0.06em"
                          font-family="'Space Grotesk', system-ui, sans-serif">{{ $code }}</text>
                </g>
            </g>
        @endforeach
    </g>
</svg>
