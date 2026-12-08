<?php

namespace App\Http\Controllers\AdminSekolah;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

abstract class BaseAdminSekolahController extends Controller
{
    protected function getSchoolId(): int
    {
        return Auth::user()->school_id;
    }

    /**
     * Kembalikan context flash untuk membuka kembali modal detail perusahaan pada tab aktif.
     */
    protected function companyReturnContext(Request $request): array
    {
        if (! $request->filled('_reopen_company_id')) {
            return [];
        }

        $allowedTabs = ['tab-profile', 'tab-students', 'tab-teachers', 'tab-mentors'];
        $tab = (string) $request->input('_reopen_company_tab', 'tab-profile');

        return [
            'reopen_company_id' => $request->integer('_reopen_company_id'),
            'reopen_company_tab' => in_array($tab, $allowedTabs, true) ? $tab : 'tab-profile',
        ];
    }
}
