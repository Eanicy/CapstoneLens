<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProposalAssessment extends Model
{
    protected $fillable = [
        'proposal_id', 'engine', 'assessment_version', 'overall_score',
        'overall_recommendation', 'decision', 'criteria', 'strengths', 'risks',
        'recommendations', 'research_sources', 'retrieval_metadata',
    ];

    protected function casts(): array
    {
        return [
            'criteria' => 'array',
            'strengths' => 'array',
            'risks' => 'array',
            'recommendations' => 'array',
            'research_sources' => 'array',
            'retrieval_metadata' => 'array',
        ];
    }

    public function proposal()
    {
        return $this->belongsTo(Proposal::class);
    }
}
