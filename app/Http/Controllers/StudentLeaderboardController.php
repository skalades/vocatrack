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

        if ($spkl) {
            $spkl->loadMissing(['company', 'student.class']);
            $todayPeers = $this->leaderboardService->getCompanyPeersTodayStatus($spkl);
            $leaderboard = $this->leaderboardService->getLeaderboard($spkl, $scope, $period, 30);
        }

        return view('student.leaderboard', compact(
            'student',
            'spkl',
            'activeTab',
            'scope',
            'period',
            'todayPeers',
            'leaderboard'
        ));
    }
}
