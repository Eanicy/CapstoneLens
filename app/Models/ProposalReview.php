<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProposalReview extends Model
{
    public const DECISION_REVISION_REQUESTED = 'revision_requested';

    public const DECISION_APPROVED = 'approved';

    public const DECISION_REJECTED = 'rejected';

    protected $fillable = [
        'proposal_id',
        'reviewer_id',
        'assignment_id',
        'review_round',
        'decision',
        'comments',
        'rubric_snapshot',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'rubric_snapshot' => 'array',
            'submitted_at' => 'datetime',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(ProposalReviewAssignment::class, 'assignment_id');
    }
}
