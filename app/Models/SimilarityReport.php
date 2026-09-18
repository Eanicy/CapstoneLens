<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SimilarityReport extends Model
{
    protected $fillable = [
        'proposal_id', 'score', 'papers_analyzed', 'manuscripts_skipped', 'algorithm_version', 'matches', 'feature_matrix', 'score_components',
    ];

    protected function casts(): array
    {
        return [
            'matches' => 'array',
            'feature_matrix' => 'array',
            'score_components' => 'array',
        ];
    }

    public function proposal()
    {
        return $this->belongsTo(Proposal::class);
    }
}
