<?php

namespace App\Http\View\Composers;

use App\Models\Board;
use App\Models\TeacherApplication;
use App\Models\ReferralReward;
use App\Models\TopupRequest;
use Illuminate\View\View;

class AdminSidebarComposer
{
    /**
     * Bind data to the view.
     */
    public function compose(View $view): void
    {
        $view->with([
            'boards' => Board::with('grades')->get(),
            'pendingApplications' => TeacherApplication::where('status', 'pending')->count(),
            'pendingTopups' => TopupRequest::where('status', 'pending')->count(),
            'pendingReferrals' => ReferralReward::where('status', 'pending')->count(),
        ]);
    }
}