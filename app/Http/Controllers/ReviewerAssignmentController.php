<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Models\ProposalReviewAssignment;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewerAssignmentController extends Controller
{
    public function index(): View
    {
        $proposals = Proposal::query()
            ->with(['owner', 'reviewAssignments.reviewer'])
            ->whereIn('status', [
                Proposal::STATUS_SUBMITTED,
                Proposal::STATUS_RESUBMITTED,
                Proposal::STATUS_UNDER_REVIEW,
            ])
            ->latest('updated_at')
            ->get();

        $reviewers = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('name', 'faculty'))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('admin.reviewer-assignments.index', compact('proposals', 'reviewers'));
    }

    public function store(Request $request, Proposal $proposal, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'reviewer_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $reviewer = User::query()->findOrFail($validated['reviewer_id']);

        if (! $reviewer->is_active || ! $reviewer->hasRole('faculty')) {
            throw ValidationException::withMessages([
                'reviewer_id' => 'Select an active faculty account.',
            ]);
        }

        if ($proposal->owner_id === $reviewer->id) {
            throw ValidationException::withMessages([
                'reviewer_id' => 'A student cannot review their own proposal.',
            ]);
        }

        if (! in_array($proposal->status, [
            Proposal::STATUS_SUBMITTED,
            Proposal::STATUS_RESUBMITTED,
            Proposal::STATUS_UNDER_REVIEW,
        ], true)) {
            throw ValidationException::withMessages([
                'reviewer_id' => 'Only submitted or resubmitted proposals can be assigned for review.',
            ]);
        }

        DB::transaction(function () use ($proposal, $reviewer, $request, $audit): void {
            if ($proposal->status === Proposal::STATUS_RESUBMITTED) {
                $proposal->reviewAssignments()
                    ->where('status', ProposalReviewAssignment::STATUS_COMPLETED)
                    ->update([
                        'status' => ProposalReviewAssignment::STATUS_ASSIGNED,
                        'review_round' => DB::raw('review_round + 1'),
                        'assigned_by' => $request->user()->id,
                        'assigned_at' => now(),
                        'completed_at' => null,
                        'updated_at' => now(),
                    ]);

                $proposal->transitionTo(Proposal::STATUS_UNDER_REVIEW);
            } elseif ($proposal->status === Proposal::STATUS_SUBMITTED) {
                $proposal->transitionTo(Proposal::STATUS_UNDER_REVIEW);
            }

            $assignment = $proposal->reviewAssignments()
                ->where('reviewer_id', $reviewer->id)
                ->first();

            if (! $assignment) {
                $assignment = new ProposalReviewAssignment([
                    'reviewer_id' => $reviewer->id,
                    'review_round' => 1,
                    'assigned_by' => $request->user()->id,
                    'status' => ProposalReviewAssignment::STATUS_ASSIGNED,
                    'assigned_at' => now(),
                ]);
                $proposal->reviewAssignments()->save($assignment);
            }

            $assignment->forceFill([
                'assigned_by' => $request->user()->id,
                'status' => ProposalReviewAssignment::STATUS_ASSIGNED,
                'assigned_at' => now(),
                'completed_at' => null,
            ])->save();

            $audit->record($request, 'proposal.reviewer_assigned', $proposal, [
                'reviewer_id' => $reviewer->id,
                'reviewer_name' => $reviewer->name,
                'review_round' => $assignment->review_round,
            ]);
        });

        return back()->with('success', "{$reviewer->name} has been assigned to review this proposal.");
    }
}
