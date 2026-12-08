@props(['wiremeshEnabled' => true])

{{-- Modular Biometric Face Camera HUD (3D Wiremesh + Scanning Animations | Toggleable by School Admin) --}}
<div id="face-camera-hud"
     data-wiremesh="{{ $wiremeshEnabled ? '1' : '0' }}"
     data-hud-state="idle"
     class="vt-face-hud absolute inset-0 w-full h-full pointer-events-none z-[8]">

    <svg viewBox="0 0 360 380"
         preserveAspectRatio="xMidYMid meet"
         role="img"
         aria-label="Bingkai verifikasi wajah biometrik"
         class="w-full h-full block">
        <defs>
            <clipPath id="vt-hud-oval-clip">
                <ellipse cx="180" cy="190" rx="100" ry="120"/>
            </clipPath>

            <linearGradient id="vt-scan-wave-grad" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="currentColor" stop-opacity="0"/>
                <stop offset="48%" stop-color="currentColor" stop-opacity="0.16"/>
                <stop offset="52%" stop-color="currentColor" stop-opacity="0.55"/>
                <stop offset="56%" stop-color="currentColor" stop-opacity="0.16"/>
                <stop offset="100%" stop-color="currentColor" stop-opacity="0"/>
            </linearGradient>

            <radialGradient id="vt-mesh-vignette" cx="50%" cy="50%" r="55%">
                <stop offset="55%" stop-color="currentColor" stop-opacity="0.95"/>
                <stop offset="100%" stop-color="currentColor" stop-opacity="0.22"/>
            </radialGradient>

            <filter id="vt-hud-glow" x="-20%" y="-20%" width="140%" height="140%">
                <feGaussianBlur stdDeviation="2.2" result="blur"/>
                <feMerge>
                    <feMergeNode in="blur"/>
                    <feMergeNode in="SourceGraphic"/>
                </feMerge>
            </filter>
        </defs>

        {{-- Full-bleed soft dark vignette with balanced oval cutout --}}
        <path fill-rule="evenodd"
              fill="{{ $wiremeshEnabled ? 'rgba(6, 22, 18, 0.48)' : 'rgba(7, 25, 21, 0.44)' }}"
              d="M -1000 -1000 H 1360 V 1380 H -1000 Z M 180 70 A 100 120 0 1 0 180 310 A 100 120 0 1 0 180 70 Z"/>

        @if($wiremeshEnabled)
            {{-- 1. Clipped 3D Polygonal Face Wiremesh Topology + Biometric Landmark Nodes + Scan Wave --}}
            <g clip-path="url(#vt-hud-oval-clip)" class="vt-hud-tint">
                {{-- Low-poly 3D face wiremesh lattice --}}
                <g class="vt-wiremesh-lattice" fill="none" stroke="url(#vt-mesh-vignette)" stroke-width="0.95" stroke-linejoin="round" stroke-linecap="round">
                    {{-- Crown & Forehead Facets --}}
                    <path d="M180 84 L144 92 L114 114 L104 146 L142 126 L180 120 L218 126 L256 146 L246 114 L216 92 Z"/>
                    <path d="M180 84 L180 120 M144 92 L142 126 M216 92 L218 126 M114 114 L142 126 M246 114 L218 126"/>

                    {{-- Brow Ridge, Temples & Eye Socket Polygons --}}
                    <path d="M104 146 L122 162 L146 156 L166 160 L180 152 L194 160 L214 156 L238 162 L256 146"/>
                    <path d="M142 126 L146 156 L122 162 L142 126 M142 126 L166 160 L180 120 L180 152 L194 160 L218 126 L214 156 L238 162 L218 126"/>
                    <path d="M122 162 L146 168 L166 160 M194 160 L214 168 L238 162"/>

                    {{-- Nose Bridge, Tip & Cheekbone Triangulation --}}
                    <path d="M104 146 L102 184 L132 194 L146 168 L166 160 L165 198 L180 194 L195 198 L194 160 L214 168 L228 194 L258 184 L256 146"/>
                    <path d="M180 152 L180 194 M180 152 L165 198 M180 152 L195 198 M122 162 L132 194 L102 184 M238 162 L228 194 L258 184"/>
                    <path d="M132 194 L165 198 M228 194 L195 198"/>

                    {{-- Mid-face, Mouth Contour & Nasolabial Mesh --}}
                    <path d="M102 184 L110 222 L134 236 L156 232 L180 224 L204 232 L226 236 L250 222 L258 184"/>
                    <path d="M132 194 L110 222 M132 194 L134 236 L165 198 L156 232 L180 194 L180 224 L195 198 L204 232 L228 194 L226 236 L250 222 L228 194"/>
                    <path d="M156 232 L180 242 L204 232 M180 224 L180 242"/>

                    {{-- Jawline & Chin Facets --}}
                    <path d="M110 222 L124 260 L152 282 L180 292 L208 282 L236 260 L250 222"/>
                    <path d="M134 236 L124 260 L156 232 L152 282 L180 242 L180 292 L208 282 L204 232 L236 260 L226 236"/>
                    <path d="M134 236 L152 282 M226 236 L208 282"/>
                </g>

                {{-- Pulsing Biometric Landmark Nodes --}}
                <g class="vt-wiremesh-nodes" fill="currentColor" filter="url(#vt-hud-glow)">
                    <circle cx="180" cy="120" r="2.1" class="vt-hud-node vt-node-d1"/>
                    <circle cx="146" cy="158" r="2.4" class="vt-hud-node vt-node-d2"/>
                    <circle cx="214" cy="158" r="2.4" class="vt-hud-node vt-node-d2"/>
                    <circle cx="180" cy="152" r="2.0" class="vt-hud-node vt-node-d3"/>
                    <circle cx="132" cy="194" r="2.2" class="vt-hud-node vt-node-d1"/>
                    <circle cx="228" cy="194" r="2.2" class="vt-hud-node vt-node-d1"/>
                    <circle cx="180" cy="194" r="2.5" class="vt-hud-node vt-node-d3"/>
                    <circle cx="156" cy="232" r="2.0" class="vt-hud-node vt-node-d2"/>
                    <circle cx="204" cy="232" r="2.0" class="vt-hud-node vt-node-d2"/>
                    <circle cx="180" cy="242" r="2.1" class="vt-hud-node vt-node-d1"/>
                    <circle cx="124" cy="260" r="1.9" class="vt-hud-node vt-node-d3"/>
                    <circle cx="236" cy="260" r="1.9" class="vt-hud-node vt-node-d3"/>
                    <circle cx="180" cy="292" r="2.3" class="vt-hud-node vt-node-d2"/>
                </g>

                {{-- Continuous Biometric Laser Scan Wave (Ambient shimmer -> Fast laser when verifying) --}}
                <g class="vt-hud-scan-group">
                    <rect x="74" y="54" width="212" height="58" fill="url(#vt-scan-wave-grad)"/>
                    <line x1="80" y1="83" x2="280" y2="83" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" opacity="0.88" filter="url(#vt-hud-glow)"/>
                </g>
            </g>

            {{-- 2. Outer Segmented Biometric Telemetry Ring --}}
            <ellipse cx="180" cy="190" rx="108" ry="128"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.2"
                     stroke-dasharray="3 7 18 7"
                     stroke-linecap="round"
                     class="vt-hud-tint vt-hud-telemetry-ring"/>

            {{-- 3. Primary Luminous Face Guide Oval --}}
            <ellipse id="face-guide-oval"
                     cx="180" cy="190" rx="100" ry="120"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="2.1"
                     class="vt-hud-tint vt-hud-oval-ring transition-all duration-300"/>

            {{-- 4. Precision Tactical Corner Reticles (Cleanly positioned outside oval, clear of top/bottom pills) --}}
            <g class="vt-hud-tint vt-hud-brackets" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" filter="url(#vt-hud-glow)">
                <path d="M 64 90 L 64 68 Q 64 62 70 62 L 92 62"/>
                <path d="M 268 62 L 290 62 Q 296 62 296 68 L 296 90"/>
                <path d="M 64 290 L 64 312 Q 64 318 70 318 L 92 318"/>
                <path d="M 268 318 L 290 318 Q 296 318 296 312 L 296 290"/>
            </g>
        @else
            {{-- Minimalist Mode (When Admin Disables Wiremesh & Animations) --}}
            <ellipse cx="180" cy="190" rx="103" ry="123"
                     fill="none"
                     stroke="rgba(198,242,107,0.16)"
                     stroke-width="4"/>
            <ellipse id="face-guide-oval"
                     cx="180" cy="190" rx="100" ry="120"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="2.2"
                     stroke-dasharray="9 6"
                     stroke-linecap="round"
                     class="vt-hud-tint transition-all duration-300"/>
        @endif
    </svg>
</div>

@once
@push('styles')
<style>
    .vt-face-hud {
        color: #C6F26B;
    }
    .vt-face-hud[data-hud-state="error"] {
        color: #FF5A4D;
    }
    .vt-face-hud[data-hud-state="success"] {
        color: #C6F26B;
    }

    .vt-wiremesh-lattice {
        opacity: 0.42;
        animation: vt-mesh-breathe 4.2s ease-in-out infinite;
    }
    .vt-face-hud[data-hud-state="scanning"] .vt-wiremesh-lattice {
        opacity: 0.85;
        animation-duration: 1.4s;
    }
    .vt-face-hud[data-hud-state="error"] .vt-wiremesh-lattice {
        opacity: 0.78;
    }
    .vt-face-hud[data-hud-state="success"] .vt-wiremesh-lattice {
        opacity: 0.9;
    }

    .vt-hud-node {
        opacity: 0.45;
        animation: vt-node-pulse 2.8s ease-in-out infinite;
    }
    .vt-node-d1 { animation-delay: 0s; }
    .vt-node-d2 { animation-delay: 0.9s; }
    .vt-node-d3 { animation-delay: 1.8s; }
    .vt-face-hud[data-hud-state="scanning"] .vt-hud-node {
        animation-duration: 0.95s;
    }

    .vt-hud-scan-group {
        animation: vt-hud-scan-sweep 3.8s ease-in-out infinite;
        opacity: 0.65;
    }
    .vt-face-hud[data-hud-state="scanning"] .vt-hud-scan-group {
        animation-duration: 1.3s;
        opacity: 1;
    }
    .vt-face-hud[data-hud-state="error"] .vt-hud-scan-group {
        opacity: 0.25;
        animation-play-state: paused;
    }

    .vt-hud-telemetry-ring {
        opacity: 0.48;
        animation: vt-telemetry-drift 14s linear infinite;
    }
    .vt-face-hud[data-hud-state="scanning"] .vt-hud-telemetry-ring {
        opacity: 0.9;
        animation-duration: 4s;
    }

    .vt-hud-oval-ring {
        opacity: 0.75;
    }
    .vt-face-hud[data-hud-state="scanning"] .vt-hud-oval-ring,
    .vt-face-hud[data-hud-state="error"] .vt-hud-oval-ring,
    .vt-face-hud[data-hud-state="success"] .vt-hud-oval-ring {
        opacity: 1;
        stroke-width: 3;
    }

    .vt-hud-brackets {
        transform-box: fill-box;
        transform-origin: center;
        animation: vt-bracket-breathe 3.4s ease-in-out infinite;
    }
    .vt-face-hud[data-hud-state="scanning"] .vt-hud-brackets {
        animation: vt-bracket-lock 1.1s ease-in-out infinite;
    }

    @keyframes vt-mesh-breathe {
        0%, 100% { opacity: 0.32; }
        50%      { opacity: 0.56; }
    }
    @keyframes vt-node-pulse {
        0%, 100% { opacity: 0.3; }
        50%      { opacity: 1; }
    }
    @keyframes vt-hud-scan-sweep {
        0%   { transform: translateY(0px); opacity: 0.15; }
        15%  { opacity: 0.85; }
        50%  { transform: translateY(216px); opacity: 0.95; }
        85%  { opacity: 0.85; }
        100% { transform: translateY(0px); opacity: 0.15; }
    }
    @keyframes vt-telemetry-drift {
        0%   { stroke-dashoffset: 0; }
        100% { stroke-dashoffset: 180; }
    }
    @keyframes vt-bracket-breathe {
        0%, 100% { transform: scale(1); opacity: 0.82; }
        50%      { transform: scale(1.016); opacity: 1; }
    }
    @keyframes vt-bracket-lock {
        0%, 100% { transform: scale(0.985); opacity: 1; }
        50%      { transform: scale(1.01); opacity: 0.85; }
    }

    @media (prefers-reduced-motion: reduce) {
        .vt-wiremesh-lattice,
        .vt-hud-node,
        .vt-hud-scan-group,
        .vt-hud-telemetry-ring,
        .vt-hud-brackets {
            animation: none !important;
        }
    }
</style>
@endpush
@endonce
