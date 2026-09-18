<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Models\ProposalReviewAssignment;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();

        if ($user->hasPermission('user.manage')) {
            return $this->administratorDashboard();
        }

        if ($user->hasPermission('proposal.view-assigned')) {
            return $this->facultyDashboard($user);
        }

        return $this->studentDashboard($user);
    }

    private function studentDashboard(User $user): View
    {
        $proposals = Proposal::query()
            ->where('owner_id', $user->id)
            ->with(['latestAssessment', 'latestSimilarityReport'])
            ->latest('updated_at')
            ->get();

        return view('dashboard.student', [
            'proposals' => $proposals,
            'draftCount' => $proposals->where('status', Proposal::STATUS_DRAFT)->count(),
            'reviewCount' => $proposals->whereIn('status', [Proposal::STATUS_SUBMITTED, Proposal::STATUS_UNDER_REVIEW, Proposal::STATUS_RESUBMITTED])->count(),
        ]);
    }

    private function facultyDashboard(User $user): View
    {
        $assignments = ProposalReviewAssignment::query()
            ->with(['proposal.owner', 'proposal.latestAssessment'])
            ->where('reviewer_id', $user->id)
            ->latest('assigned_at')
            ->get();

        return view('dashboard.faculty', [
            'assignments' => $assignments,
            'pendingCount' => $assignments->where('status', ProposalReviewAssignment::STATUS_ASSIGNED)->count(),
        ]);
    }

    private function administratorDashboard(): View
    {
        return view('dashboard.administrator', [
            'userCount' => User::query()->count(),
            'proposalCount' => Proposal::query()->count(),
            'manuscriptCount' => Manuscript::query()->count(),
            'awaitingAssignmentCount' => Proposal::query()->whereIn('status', [Proposal::STATUS_SUBMITTED, Proposal::STATUS_RESUBMITTED])->count(),
            'reviewCount' => Proposal::query()->where('status', Proposal::STATUS_UNDER_REVIEW)->count(),
        ]);
    }
}
