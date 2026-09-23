<?php

namespace App\Services;

use App\Models\Proposal;

class AssessmentAnalyzer
{
    public function __construct(
        private readonly AssessmentResearchRetriever $researchRetriever,
        private readonly AssessmentContextBuilder $contextBuilder,
        private readonly LocalAssessmentModel $model,
    ) {}

    /**
     * The optional parameters retain compatibility until the controller’s
     * legacy submission call is removed. They are intentionally ignored.
     *
     * @param  array<int, mixed>  $legacySimilarityMatches
     * @return array<string, mixed>
     */
    public function assess(Proposal $proposal, ?LocalAssessmentModel $legacyModel = null, array $legacySimilarityMatches = []): array
    {
        $research = $this->researchRetriever->retrieve($proposal->only([
            'title', 'problem', 'existing_solutions', 'research_gaps', 'proposed_solution',
            'objectives', 'target_users', 'technologies', 'methodology', 'expected_duration_weeks',
        ]));
        $context = $this->contextBuilder->build($proposal, $research);
        $assessment = $this->model->generate($context);

        return [
            'engine' => 'qualitative-rag-v1',
            'assessment_version' => 'qualitative-rag-v1',
            'overall_score' => null,
            'overall_recommendation' => $assessment['overall_recommendation'],
            'decision' => $assessment['overall_recommendation'],
            'criteria' => $assessment['criteria'],
            'strengths' => $assessment['strengths'],
            'risks' => $assessment['risks'],
            'recommendations' => $assessment['recommendations'],
            'research_sources' => [
                'online_academic' => $context['online_academic_sources'],
                'online_academic_other' => $research['online_other_sources'] ?? [],
                'local_manuscripts' => $context['local_manuscript_sources'],
            ],
            'retrieval_metadata' => array_merge($context['retrieval_metadata'], [
                'similarity_review' => $assessment['similarity_review'],
                'assessment_warnings' => $assessment['retrieval_warnings'],
            ]),
        ];
    }
}
