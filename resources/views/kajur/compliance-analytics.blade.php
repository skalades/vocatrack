@extends(\App\Services\DeviceService::teacherLayout())

@section('page_title', 'Analitik Kepatuhan Jurusan ' . ($major->code ?: $major->name))
@section('page_subtitle', 'Pemantauan kepatuhan kelas, jadwal efektif DU/DI & evaluasi guru pembimbing jurusan ' . $major->name)
@section('hide_header', true)

@section('content')
    <x-compliance-analytics-dashboard
        :analytics="$analytics"
        :scopedMajor="$major"
        portal="kajur"
    />
@endsection
