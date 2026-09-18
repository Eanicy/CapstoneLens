<?php

namespace App\Models;

use Database\Factories\ManuscriptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Manuscript extends Model
{
    /** @use HasFactory<ManuscriptFactory> */
    use HasFactory;

    public const STATUS_METADATA_REVIEW = 'metadata_review';

    public const STATUS_SIMILARITY_REVIEW = 'similarity_review';

    public const STATUS_AWAITING_DECISION = 'awaiting_decision';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'title',
        'slug',
        'arxiv_id',
        'authors',
        'published_year',
        'abstract',
        'keywords',
        'source_filename',
        'file_path',
        'disk',
        'checksum',
        'file_size',
        'imported_at',
        'workflow_status',
        'submitted_by_id',
        'submitted_at',
        'metadata_verified_by_id',
        'metadata_verified_at',
        'decision_by_id',
        'decided_at',
        'rejection_reason',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'imported_at' => 'datetime',
            'submitted_at' => 'datetime',
            'metadata_verified_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function submittedBy()
    {
        return $this->belongsTo(User::class, 'submitted_by_id');
    }

    public function metadataVerifiedBy()
    {
        return $this->belongsTo(User::class, 'metadata_verified_by_id');
    }

    public function decidedBy()
    {
        return $this->belongsTo(User::class, 'decision_by_id');
    }

    public function similarityChecks()
    {
        return $this->hasMany(ManuscriptSimilarityCheck::class);
    }

    public function latestSimilarityCheck()
    {
        return $this->hasOne(ManuscriptSimilarityCheck::class)->latestOfMany('checked_at');
    }

    public function isPublished(): bool
    {
        return $this->workflow_status === self::STATUS_PUBLISHED;
    }
}
