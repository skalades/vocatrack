@props([
    'teacherUser' => null,
    'label' => 'Login As Guru',
])

@php
    $impersonationService = app(\App\Services\ImpersonationService::class);
    $viewer = auth()->user();
    $canImpersonate = $viewer instanceof \App\Models\User
        && $teacherUser instanceof \App\Models\User
        && ! $impersonationService->isImpersonating()
        && $impersonationService->canImpersonate($viewer, $teacherUser);
@endphp

@if($canImpersonate)
    <form action="{{ route('impersonate.start', $teacherUser) }}"
          method="POST"
          class="inline shrink-0"
          data-teacher-name="{{ $teacherUser->name }}"
          onsubmit="return confirm('Masuk sebagai Guru Pembimbing ' + this.dataset.teacherName + ' (Mode Impersonasi)?')">
        @csrf
        <button type="submit"
                title="Login As Guru Pembimbing: {{ $teacherUser->name }}"
                aria-label="Login As Guru Pembimbing {{ $teacherUser->name }}"
                class="inline-flex items-center gap-1.5 px-2 sm:px-3 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white text-[10.5px] sm:text-[11px] font-extrabold transition-colors shrink-0 cursor-pointer">
            <svg class="w-3.5 h-3.5 shrink-0 text-[#C6F26B]" fill="none" stroke="currentColor" stroke-width="2.1" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/>
            </svg>
            <span class="hidden sm:inline">{{ $label }}</span>
        </button>
    </form>
@endif
