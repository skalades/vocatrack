<?php

namespace App\Http\Controllers;

use App\Services\StudentLeaderboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StudentLeaderboardController extends Controller
{
    public function __construct(
        protected StudentLeaderboardService $leaderboardService
    ) {}

    /**
     * Halaman khusus Leaderboard Kedisiplinan & Status Harian Rekan Satu Perusahaan (DU/DI).
     */
    public function index(Request $request)
    {
        $student = Auth::user()->student?->load('class.major');
        $spkl = $student?->resolveActivePkl() ?? $student?->studentPkls()->latest('id')->first();

        $activeTab = $request->query('tab') === 'rekan' ? 'rekan' : 'leaderboard';
        $scope = $request->query('scope') === 'school' ? 'school' : 'company';
        $period = $request->query('period') === 'all' ? 'all' : 'month';

        $todayPeers = null;
        $leaderboard = null;
        $hasCompany = (bool) $spkl?->company_id;

        if ($spkl) {
            $spkl->loadMissing(['company', 'student.class']);
            if ($hasCompany) {
                $todayPeers = $this->leaderboardService->getCompanyPeersTodayStatus($spkl);
            }
            $effectiveScope = $hasCompany ? $scope : 'school';
            $limit = $effectiveScope === 'company' ? 100 : 30;
            $leaderboard = $this->leaderboardService->getLeaderboard($spkl, $effectiveScope, $period, $limit);
            $scope = $effectiveScope;
        }

        return view('student.leaderboard', compact(
            'student',
            'spkl',
            'hasCompany',
            'activeTab',
            'scope',
            'period',
            'todayPeers',
            'leaderboard'
        ));
    }
}
