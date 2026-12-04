<?php

namespace App\Http\Controllers;

use App\Services\InstanceLicenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InstanceLicenseController extends Controller
{
    public function __construct(
        protected InstanceLicenseService $licenseService
    ) {}

    public function locked(): View|RedirectResponse
    {
        $evaluation = $this->licenseService->evaluate(fresh: true);

        if ($evaluation['valid']) {
            return redirect('/');
        }

        return view('license.locked', [
            'evaluation' => $evaluation,
            'supportContact' => config('license.support_contact', 'Hubungi Developer VokaTrack'),
            'hasKeyConfigured' => trim((string) config('license.key', '')) !== '',
            'hasServerConfigured' => trim((string) config('license.server_url', '')) !== '',
        ]);
    }

    public function sync(Request $request): RedirectResponse
    {
        $result = $this->licenseService->syncWithServer();

        if ($result['ok']) {
            return redirect('/')->with('success', 'Lisensi instansi berhasil diverifikasi dan aplikasi kembali aktif.');
        }

        return redirect()
            ->route('license.locked')
            ->with('license_sync_error', $result['message']);
    }
}
