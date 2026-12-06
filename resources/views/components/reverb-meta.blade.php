@php
    $broadcastDriver = config('broadcasting.default');
    $reverbKey = config('reverb.apps.apps.0.key');
    $reverbHost = config('reverb.apps.apps.0.options.host');
    $reverbPort = config('reverb.apps.apps.0.options.port', 443);
    $reverbScheme = config('reverb.apps.apps.0.options.scheme', 'https');
    $reverbEnabled = $broadcastDriver === 'reverb' && !empty($reverbKey) && !empty($reverbHost);
    $authUser = auth()->user();
@endphp
@if($authUser)
    <meta name="vt-user-id" content="{{ $authUser->id }}">
    <meta name="vt-user-role" content="{{ $authUser->role }}">
    <meta name="vt-school-id" content="{{ $authUser->school_id ?? '' }}">
    @if($authUser->role === 'guru-pembimbing' && $authUser->teacher)
        <meta name="vt-teacher-id" content="{{ $authUser->teacher->id }}">
    @endif
@endif
@if($reverbEnabled)
    <meta name="reverb-enabled" content="1">
    <meta name="reverb-key" content="{{ $reverbKey }}">
    <meta name="reverb-host" content="{{ $reverbHost }}">
    <meta name="reverb-port" content="{{ $reverbPort }}">
    <meta name="reverb-scheme" content="{{ $reverbScheme }}">
@endif
