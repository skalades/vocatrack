<?php

use App\Http\Controllers\CompanyScheduleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Company Schedule Routes Helper
|--------------------------------------------------------------------------
| Dipanggil oleh grup rute admin-sekolah, kajur, dan dudi agar definisi
| rute jadwal shift & penugasan kelompok kerja tetap terpusat.
*/
return static function (string $baseUri, string $namePrefix): void {
    Route::get($baseUri, [CompanyScheduleController::class, 'index'])->name($namePrefix);
    Route::get($baseUri.'/export-excel', [CompanyScheduleController::class, 'exportMatrix'])->name($namePrefix.'.export');
    Route::post($baseUri.'/import-excel', [CompanyScheduleController::class, 'importMatrix'])->name($namePrefix.'.import');
    Route::post($baseUri.'/groups', [CompanyScheduleController::class, 'storeGroup'])->name($namePrefix.'.groups.store');
    Route::put($baseUri.'/groups/{group}', [CompanyScheduleController::class, 'updateGroup'])->name($namePrefix.'.groups.update');
    Route::delete($baseUri.'/groups/{group}', [CompanyScheduleController::class, 'destroyGroup'])->name($namePrefix.'.groups.destroy');
    Route::post($baseUri.'/assign', [CompanyScheduleController::class, 'assignStudents'])->name($namePrefix.'.assign');
    Route::delete($baseUri.'/assignments/{assignment}', [CompanyScheduleController::class, 'destroyAssignment'])->name($namePrefix.'.assignments.destroy');
    Route::post($baseUri.'/overrides', [CompanyScheduleController::class, 'storeOverride'])->name($namePrefix.'.overrides.store');
    Route::delete($baseUri.'/overrides/batch/{batchId}', [CompanyScheduleController::class, 'destroyOverrideBatch'])->name($namePrefix.'.overrides.destroy-batch');
    Route::delete($baseUri.'/overrides/{override}', [CompanyScheduleController::class, 'destroyOverride'])->name($namePrefix.'.overrides.destroy');
    Route::patch($baseUri.'/flexible-settings', [CompanyScheduleController::class, 'updateFlexibleSettings'])->name($namePrefix.'.flexible-settings');
};
