<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManuscriptSimilarityCheck extends Model
{
    protected $fillable = [
        'manuscript_id', 'performed_by_id', 'score', 'papers_analyzed', 'manuscripts_skipped', 'algorithm_version', 'matches', 'other_matches', 'feature_matrix', 'score_components', 'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'matches' => 'array',
            'other_matches' => 'array',
            'feature_matrix' => 'array',
            'score_components' => 'array',
            'checked_at' => 'datetime',
        ];
    }

    public function manuscript(): BelongsTo
    {
        return $this->belongsTo(Manuscript::class);
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by_id');
    }
}
