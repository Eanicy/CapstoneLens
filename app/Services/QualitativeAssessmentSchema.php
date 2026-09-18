<?php

namespace App\Services;

class QualitativeAssessmentSchema
{
    private const RECOMMENDATIONS = ['feasible', 'conditionally_feasible', 'needs_refinement'];

    private const RELATIONSHIPS = [
        'closely_related',
        'related',
        'loosely_related',
        'no_material_overlap_identified',
        'insufficient_evidence',
    ];

    private const STATUSES = ['strong', 'adequate', 'feasible', 'needs_clarification', 'insufficient_evidence'];

    private const CRITERIA = ['novelty', 'beyond_crud', 'duration', 'team_capacity'];

    /**
     * @param  array<string, mixed>  $response
     * @param  array<int, string>  $sourceIds
     * @return array<string, mixed>|null
     */
    public function validate(array $response, array $sourceIds): ?array
    {
        if (! in_array($response['overall_recommendation'] ?? null, self::RECOMMENDATIONS, true)) {
            return null;
        }
        $similarityReview = $response['similarity_review'] ?? null;
        $criteria = $response['criteria'] ?? null;
        if (! is_array($similarityReview) || ! is_array($criteria)) {
            return null;
        }

        $online = $this->review($similarityReview['online_literature'] ?? null, $sourceIds);
        $local = $this->review($similarityReview['local_manuscripts'] ?? null, $sourceIds);
        $normalizedCriteria = $this->criteria($criteria, $sourceIds);
        if ($online === null || $local === null || $normalizedCriteria === null) {
            return null;
        }

        return [
            'overall_recommendation' => $response['overall_recommendation'],
            'similarity_review' => [
                'online_literature' => $online,
                'local_manuscripts' => $local,
            ],
            'criteria' => $normalizedCriteria,
            'strengths' => $this->strings($response['strengths'] ?? []),
            'risks' => $this->strings($response['risks'] ?? []),
            'recommendations' => $this->strings($response['recommendations'] ?? []),
            'retrieval_warnings' => $this->strings($response['retrieval_warnings'] ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function fallback(array $context): array
    {
        $sourceIds = collect([
            ...($context['online_academic_sources'] ?? []),
            ...($context['local_manuscript_sources'] ?? []),
        ])->pluck('source_id')->filter()->values()->all();
        $pitchAvailable = (bool) data_get($context, 'pitch_evidence.available', false);
        $warnings = array_values(array_filter([
            ...((array) data_get($context, 'retrieval_metadata.warnings', [])),
            $pitchAvailable ? null : 'Pitch transcription was unavailable; findings are based on written proposal fields.',
        ]));

        return [
            'overall_recommendation' => 'needs_refinement',
            'similarity_review' => [
                'online_literature' => $this->fallbackReview($context['online_academic_sources'] ?? []),
                'local_manuscripts' => $this->fallbackReview($context['local_manuscript_sources'] ?? []),
            ],
            'criteria' => [
                'novelty' => [
                    'status' => $sourceIds === [] ? 'insufficient_evidence' : 'needs_clarification',
                    'finding' => 'Novelty requires a qualitative comparison with the available research evidence.',
                    'evidence' => $sourceIds === [] ? ['No research evidence was available for a novelty comparison.'] : ['Retrieved evidence requires faculty review of the proposal’s distinguishing contribution.'],
                    'source_ids' => $sourceIds,
                ],
                'beyond_crud' => $this->fallbackCriterion('needs_clarification', 'Explain the algorithmic, analytical, integration, or evaluation work beyond basic data management.'),
                'duration' => $this->fallbackCriterion('needs_clarification', 'Break the planned work into milestones and explain how the scope fits the stated duration.'),
                'team_capacity' => $this->fallbackCriterion('needs_clarification', 'Match required implementation, research, testing, and data skills to the submitted team roles.'),
            ],
            'strengths' => [],
            'risks' => ['The qualitative assessment generator did not return a valid response.'],
            'recommendations' => ['Clarify the proposed contribution, evaluation plan, scope, and team responsibilities before review.'],
            'retrieval_warnings' => $warnings,
        ];
    }

    /** @param mixed $review @param array<int, string> $sourceIds @return array<string, mixed>|null */
    private function review(mixed $review, array $sourceIds): ?array
    {
        if (! is_array($review) || ! is_string($review['summary'] ?? null) || ! in_array($review['highest_relationship'] ?? null, self::RELATIONSHIPS, true) || ! is_array($review['source_comparisons'] ?? null)) {
            return null;
        }
        $comparisons = [];
        foreach ($review['source_comparisons'] as $comparison) {
            if (! is_array($comparison) || ! in_array($comparison['similarity_level'] ?? null, self::RELATIONSHIPS, true)) {
                return null;
            }
            if (! in_array($comparison['source_id'] ?? null, $sourceIds, true)) {
                continue;
            }
            $similarities = $this->strings($comparison['similarities'] ?? []);
            $differences = $this->strings($comparison['differences'] ?? []);
            if ($similarities === [] || $differences === []) {
                return null;
            }
            $comparisons[] = [
                'source_id' => $comparison['source_id'],
                'similarity_level' => $comparison['similarity_level'],
                'similarities' => $similarities,
                'differences' => $differences,
                'novelty_implication' => is_string($comparison['novelty_implication'] ?? null) ? trim($comparison['novelty_implication']) : '',
            ];
        }

        return [
            'summary' => trim($review['summary']),
            'highest_relationship' => $review['highest_relationship'],
            'source_comparisons' => $comparisons,
        ];
    }

    /** @param array<string, mixed> $criteria @param array<int, string> $sourceIds @return array<string, array<string, mixed>>|null */
    private function criteria(array $criteria, array $sourceIds): ?array
    {
        $normalized = [];
        foreach (self::CRITERIA as $key) {
            $criterion = $criteria[$key] ?? null;
            if (! is_array($criterion) || ! in_array($criterion['status'] ?? null, self::STATUSES, true) || ! is_string($criterion['finding'] ?? null) || ! is_array($criterion['source_ids'] ?? null)) {
                return null;
            }
            $criterionSourceIds = array_values(array_filter(
                $criterion['source_ids'],
                fn (mixed $sourceId): bool => is_string($sourceId) && in_array($sourceId, $sourceIds, true),
            ));
            $normalized[$key] = [
                'status' => $criterion['status'],
                'finding' => trim($criterion['finding']),
                'evidence' => $this->strings($criterion['evidence'] ?? []),
                'source_ids' => $criterionSourceIds,
            ];
        }

        return $normalized;
    }

    /** @return array<int, string> */
    private function strings(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        return collect($values)->filter(fn ($value): bool => is_string($value))->map(fn (string $value): string => trim($value))->filter()->values()->all();
    }

    /** @param array<int, array<string, mixed>> $sources @return array<string, mixed> */
    private function fallbackReview(array $sources): array
    {
        return [
            'summary' => $sources === [] ? 'No comparison evidence was available.' : 'Evidence was retrieved but requires a completed qualitative comparison.',
            'highest_relationship' => $sources === [] ? 'insufficient_evidence' : 'insufficient_evidence',
            'source_comparisons' => [],
        ];
    }

    /** @return array<string, mixed> */
    private function fallbackCriterion(string $status, string $finding): array
    {
        return ['status' => $status, 'finding' => $finding, 'evidence' => [], 'source_ids' => []];
    }
}
