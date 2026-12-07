<?php

namespace App\Services;

use App\Models\Proposal;

class AssessmentAnalyzer
{
    private const MODEL_SOURCES_PER_GROUP = 2;

    private const MODEL_FIELD_CHARS = 700;

    private const MODEL_EVIDENCE_CHARS = 350;

    private const MODEL_PITCH_CHARS = 1200;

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
        // Keep the qualitative prompt below the local model's 8k context window.
        // The complete top-ten lists are still persisted for the assessment page;
        // this only bounds the evidence submitted to the LLM.
        $modelContext = $this->compactModelContext($context);
        $assessment = $this->model->generate($modelContext);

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
                // Preserve the complete display/audit source data, including
                // MiniLM and scratch-CNN scores. The prompt context above is
                // intentionally kept score-free.
                'online_academic' => $research['online_sources'] ?: $context['online_academic_sources'],
                'online_academic_other' => $research['online_other_sources'] ?? [],
                'local_manuscripts' => $research['local_sources'] ?: $context['local_manuscript_sources'],
                'local_manuscripts_other' => $research['local_other_sources'] ?? [],
            ],
            'retrieval_metadata' => array_merge($context['retrieval_metadata'], [
                'similarity_review' => $assessment['similarity_review'],
                'assessment_warnings' => $assessment['retrieval_warnings'],
            ]),
        ];
    }

    /** @param array<string, mixed> $context @return array<string, mixed> */
    private function compactModelContext(array $context): array
    {
        $sources = fn (string $group): array => collect($context[$group] ?? [])
            ->take(self::MODEL_SOURCES_PER_GROUP)
            ->map(fn (array $source): array => [
                'source_id' => $source['source_id'] ?? null,
                'title' => $this->truncate($source['title'] ?? null, 300),
                'authors' => array_slice(array_values($source['authors'] ?? []), 0, 3),
                'publication_year' => $source['publication_year'] ?? null,
                'venue' => $this->truncate($source['venue'] ?? null, 120),
                'evidence_excerpt' => $this->truncate($source['evidence_excerpt'] ?? null, self::MODEL_EVIDENCE_CHARS),
            ])
            ->values()
            ->all();

        return [
            'proposal_fields' => collect($context['proposal_fields'] ?? [])
                ->map(fn ($value): string|int|null => is_string($value) ? $this->truncate($value, self::MODEL_FIELD_CHARS) : $value)
                ->all(),
            'team_capabilities' => collect($context['team_capabilities'] ?? [])
                ->map(fn (array $member): array => [
                    'role' => $this->truncate($member['role'] ?? null, 120),
                    'skills' => array_slice(array_values($member['skills'] ?? []), 0, 5),
                ])
                ->values()
                ->all(),
            'pitch_evidence' => [
                'label' => 'Pitch-derived evidence',
                'available' => (bool) data_get($context, 'pitch_evidence.available'),
                'transcript' => $this->truncate(data_get($context, 'pitch_evidence.transcript'), self::MODEL_PITCH_CHARS),
                'warning' => data_get($context, 'pitch_evidence.warning'),
            ],
            'online_academic_sources' => $sources('online_academic_sources'),
            'local_manuscript_sources' => $sources('local_manuscript_sources'),
            'retrieval_metadata' => ['warnings' => data_get($context, 'retrieval_metadata.warnings', [])],
        ];
    }

    private function truncate(mixed $value, int $limit): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        return mb_strimwidth(preg_replace('/\s+/', ' ', trim($value)) ?: '', 0, $limit, '…');
    }
}
