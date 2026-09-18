<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class Proposal extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_UNDER_REVIEW = 'under_review';

    public const STATUS_REVISION_REQUESTED = 'revision_requested';

    public const STATUS_RESUBMITTED = 'resubmitted';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'owner_id',
        'title', 'problem', 'existing_solutions', 'research_gaps', 'proposed_solution',
        'objectives', 'target_users', 'technologies', 'methodology',
        'expected_duration_weeks', 'status',
    ];

    public function teamMembers()
    {
        return $this->hasMany(TeamMember::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function reviewAssignments()
    {
        return $this->hasMany(ProposalReviewAssignment::class);
    }

    public function reviews()
    {
        return $this->hasMany(ProposalReview::class);
    }

    public static function statuses(): array
    {
        return [
            self::STATUS_DRAFT,
            self::STATUS_SUBMITTED,
            self::STATUS_UNDER_REVIEW,
            self::STATUS_REVISION_REQUESTED,
            self::STATUS_RESUBMITTED,
            self::STATUS_APPROVED,
            self::STATUS_REJECTED,
        ];
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, match ($this->status) {
            self::STATUS_DRAFT => [self::STATUS_DRAFT, self::STATUS_SUBMITTED],
            self::STATUS_SUBMITTED => [self::STATUS_UNDER_REVIEW],
            self::STATUS_UNDER_REVIEW => [self::STATUS_REVISION_REQUESTED, self::STATUS_APPROVED, self::STATUS_REJECTED],
            self::STATUS_REVISION_REQUESTED => [self::STATUS_RESUBMITTED],
            self::STATUS_RESUBMITTED => [self::STATUS_UNDER_REVIEW],
            self::STATUS_APPROVED, self::STATUS_REJECTED => [],
            default => [],
        }, true);
    }

    public function transitionTo(string $status): void
    {
        if (! $this->canTransitionTo($status)) {
            throw new LogicException("Proposal {$this->id} cannot transition from {$this->status} to {$status}.");
        }

        $this->forceFill(['status' => $status])->save();
    }

    public function documents()
    {
        return $this->hasMany(ProposalDocument::class);
    }

    public function primaryDocument()
    {
        return $this->hasOne(ProposalDocument::class)
            ->where('is_primary', true)
            ->orderByDesc('id');
    }

    public function pitch()
    {
        return $this->hasOne(ProposalPitch::class);
    }

    public function assessments()
    {
        return $this->hasMany(ProposalAssessment::class);
    }

    public function latestAssessment()
    {
        return $this->hasOne(ProposalAssessment::class)->latestOfMany();
    }

    public function similarityReports()
    {
        return $this->hasMany(SimilarityReport::class);
    }

    public function latestSimilarityReport()
    {
        return $this->hasOne(SimilarityReport::class)->latestOfMany();
    }
}
