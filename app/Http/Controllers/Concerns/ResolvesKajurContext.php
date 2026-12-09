<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Major;
use Illuminate\Support\Facades\Auth;

trait ResolvesKajurContext
{
    protected function getSchoolId(): int
    {
        return (int) Auth::user()->school_id;
    }

    protected function getHeadedMajor(): Major
    {
        $schoolId = $this->getSchoolId();
        $headedMajors = Auth::user()->teacher?->headedMajors()
            ->where('school_id', $schoolId)
            ->orderBy('name')
            ->get() ?? collect();

        abort_if($headedMajors->isEmpty(), 403, 'Akses ditolak: Anda belum terdaftar sebagai Kepala Program Keahlian yang valid.');

        $requestedMajorId = request()->integer('headed_major_id') ?: (int) session('kajur_active_major_id', 0);
        $selected = $requestedMajorId > 0
            ? ($headedMajors->firstWhere('id', $requestedMajorId) ?? $headedMajors->first())
            : $headedMajors->first();

        if ($requestedMajorId > 0 && $selected && (int) $selected->id === $requestedMajorId) {
            session(['kajur_active_major_id' => $selected->id]);
        }

        view()->share('headedMajorsList', $headedMajors);

        return $selected;
    }
}
