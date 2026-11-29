@extends(\App\Services\DeviceService::teacherLayout())

@section('page_title', 'Link Portal Monitoring Orang Tua Siswa')
@section('page_subtitle', 'Generate dan kelola tautan pemantauan PKL untuk orang tua siswa bimbingan atau rombel binaan Anda, serta ekspor file untuk dibagikan')
@section('hide_header', true)

@section('content')
    @include('parent-links._view', [
        'roleType' => 'guru',
        'routePrefix' => 'guru.parent-links',
        'students' => $students,
        'majors' => $majors,
        'classes' => $classes,
        'stats' => $stats,
        'filters' => $filters,
        'teacher' => $teacher,
    ])
@endsection
