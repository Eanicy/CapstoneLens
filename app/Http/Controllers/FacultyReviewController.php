<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Models\ProposalReview;
use App\Models\ProposalReviewAssignment;
use App\Services\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FacultyReviewController extends Controller
{
    public function index(Request $request): View
    {
        $assignments = ProposalReviewAssignment::query()
            ->with(['proposal.owner', 'proposal.latestAssessment'])
            ->where('reviewer_id', $request->user()->id)
            ->latest('assigned_at')
            ->get();

        return view('faculty.reviews.index', compact('assignments'));
    }

    public function show(Request $request, Proposal $proposal): View
    {
        $assignment = $this->assignmentFor($request, $proposal);
        $proposal->load(['owner', 'teamMembers.skills', 'documents', 'pitch', 'latestAssessment', 'similarityReports']);
        $review = $proposal->reviews()
            ->where('reviewer_id', $request->user()->id)
            ->where('review_round', $assignment->review_round)
            ->first();

        return view('faculty.reviews.show', compact('proposal', 'assignment', 'review'));
    }

    public function store(Request $request, Proposal $proposal, AuditLogger $audit): RedirectResponse
    {
        $assignment = $this->assignmentFor($request, $proposal);

        if ($assignment->status !== ProposalReviewAssignment::STATUS_ASSIGNED || $proposal->status !== Proposal::STATUS_UNDER_REVIEW) {
            throw ValidationException::withMessages([
                'review' => 'This proposal is not awaiting your review.',
            ]);
        }

        $validated = $request->validate([
            'decision' => ['required', Rule::in([
                ProposalReview::DECISION_REVISION_REQUESTED,
                ProposalReview::DECISION_APPROVED,
                ProposalReview::DECISION_REJECTED,
            ])],
            'comments' => ['required', 'string', 'min:20', 'max:10000'],
        ]);

        DB::transaction(function () use ($proposal, $assignment, $validated, $request, $audit): void {
            $assessment = $proposal->latestAssessment;

            $proposal->reviews()->updateOrCreate(
                [
                    'reviewer_id' => $request->user()->id,
                    'review_round' => $assignment->review_round,
                ],
                [
                    'assignment_id' => $assignment->id,
                    'decision' => $validated['decision'],
                    'comments' => $validated['comments'],
                    'rubric_snapshot' => $assessment ? [
                        'assessment_id' => $assessment->id,
                        'engine' => $assessment->engine,
                        'overall_score' => $assessment->overall_score,
                        'decision' => $assessment->decision,
                        'criteria' => $assessment->criteria,
                    ] : null,
                    'submitted_at' => now(),
                ],
            );

            $assignment->forceFill([
                'status' => ProposalReviewAssignment::STATUS_COMPLETED,
                'completed_at' => now(),
            ])->save();

            $pendingReviews = $proposal->reviewAssignments()
                ->where('review_round', $assignment->review_round)
                ->where('status', ProposalReviewAssignment::STATUS_ASSIGNED)
                ->exists();

            if (! $pendingReviews) {
                $decisions = $proposal->reviews()
                    ->where('review_round', $assignment->review_round)
                    ->pluck('decision');

                $finalStatus = $decisions->contains(ProposalReview::DECISION_REJECTED)
                    ? Proposal::STATUS_REJECTED
                    : ($decisions->contains(ProposalReview::DECISION_REVISION_REQUESTED)
                        ? Proposal::STATUS_REVISION_REQUESTED
                        : Proposal::STATUS_APPROVED);

                $proposal->transitionTo($finalStatus);
            }

            $audit->record($request, 'proposal.review_submitted', $proposal, [
                'decision' => $validated['decision'],
                'review_round' => $assignment->review_round,
                'proposal_status' => $proposal->status,
            ]);
        });

        return redirect()->route('faculty.reviews.index')->with('success', 'Your review has been recorded.');
    }

    private function assignmentFor(Request $request, Proposal $proposal): ProposalReviewAssignment
    {
        return ProposalReviewAssignment::query()
            ->where('proposal_id', $proposal->id)
            ->where('reviewer_id', $request->user()->id)
            ->firstOr(fn () => abort(403));
    }
}
