@extends('layouts.app')

@section('page_title', 'Analitik Kepatuhan PKL')
@section('page_subtitle', 'Pemantauan kepatuhan kelas berbasis jadwal mulai efektif perusahaan serta evaluasi keaktifan guru pembimbing')

@section('content')
    <x-compliance-analytics-dashboard
        :analytics="$analytics"
        :majors="$majors"
        portal="admin"
    />
@endsection
