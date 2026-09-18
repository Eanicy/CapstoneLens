<?php

namespace Tests\Unit;

use App\Services\QualitativeAssessmentSchema;
use PHPUnit\Framework\TestCase;

class QualitativeAssessmentSchemaTest extends TestCase
{
    public function test_it_discards_unknown_source_citations_and_preserves_only_qualitative_fields(): void
    {
        $schema = new QualitativeAssessmentSchema;
        $response = $this->validResponse();
        $response['similarity_review']['online_literature']['source_comparisons'][0]['source_id'] = 'openalex:invented';

        $normalized = $schema->validate($response, ['openalex:W1']);
        $this->assertSame([], $normalized['similarity_review']['online_literature']['source_comparisons']);

        $validated = $schema->validate($this->validResponse(), ['openalex:W1']);
        $this->assertSame('adequate', $validated['criteria']['beyond_crud']['status']);
        $this->assertArrayNotHasKey('score', $validated['criteria']['beyond_crud']);
        $this->assertArrayNotHasKey('weight', $validated['criteria']['beyond_crud']);
    }

    public function test_it_builds_a_safe_fallback_when_generation_fails(): void
    {
        $fallback = (new QualitativeAssessmentSchema)->fallback([
            'online_academic_sources' => [],
            'local_manuscript_sources' => [],
            'pitch_evidence' => ['available' => false],
            'retrieval_metadata' => ['warnings' => ['Academic search was unavailable.']],
        ]);

        $this->assertSame('insufficient_evidence', $fallback['criteria']['novelty']['status']);
        $this->assertContains('Academic search was unavailable.', $fallback['retrieval_warnings']);
        $this->assertContains('Pitch transcription was unavailable; findings are based on written proposal fields.', $fallback['retrieval_warnings']);
    }

    /** @return array<string, mixed> */
    private function validResponse(): array
    {
        $criterion = ['status' => 'adequate', 'finding' => 'The proposal provides sufficient detail.', 'evidence' => ['Written proposal evidence.'], 'source_ids' => []];

        return [
            'overall_recommendation' => 'conditionally_feasible',
            'similarity_review' => [
                'online_literature' => [
                    'summary' => 'A related paper was retrieved.',
                    'highest_relationship' => 'related',
                    'source_comparisons' => [[
                        'source_id' => 'openalex:W1',
                        'similarity_level' => 'related',
                        'similarities' => ['Both retrieve evidence.'],
                        'differences' => ['The proposal assesses capstone feasibility.'],
                        'novelty_implication' => 'The contribution remains distinct if the assessment workflow is evaluated.',
                    ]],
                ],
                'local_manuscripts' => [
                    'summary' => 'No local manuscript was available.',
                    'highest_relationship' => 'insufficient_evidence',
                    'source_comparisons' => [],
                ],
            ],
            'criteria' => [
                'novelty' => $criterion,
                'beyond_crud' => $criterion,
                'duration' => $criterion,
                'team_capacity' => $criterion,
            ],
            'strengths' => ['Evidence is structured.'],
            'risks' => [],
            'recommendations' => ['Evaluate the system.'],
        ];
    }
}
