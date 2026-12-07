<?php

namespace Tests\Unit;

use App\Models\Proposal;
use App\Services\AssessmentAnalyzer;
use App\Services\AssessmentContextBuilder;
use App\Services\AssessmentResearchRetriever;
use App\Services\LocalAssessmentModel;
use Mockery;
use PHPUnit\Framework\TestCase;

class AssessmentAnalyzerTest extends TestCase
{
    public function test_it_returns_only_the_qualitative_persistence_contract(): void
    {
        $proposal = new Proposal(['title' => 'Qualitative evidence review']);
        $research = ['online_sources' => [], 'online_other_sources' => [['source_id' => 'openalex:W2']], 'local_sources' => [], 'local_other_sources' => [['source_id' => 'local-manuscript:2']], 'metadata' => ['warnings' => []]];
        $context = [
            'online_academic_sources' => [['source_id' => 'openalex:W1']],
            'local_manuscript_sources' => [],
            'retrieval_metadata' => ['queries' => ['evidence review']],
        ];
        $retriever = Mockery::mock(AssessmentResearchRetriever::class);
        $retriever->shouldReceive('retrieve')->once()->andReturn($research);
        $builder = Mockery::mock(AssessmentContextBuilder::class);
        $builder->shouldReceive('build')->with($proposal, $research)->once()->andReturn($context);
        $model = Mockery::mock(LocalAssessmentModel::class);
        $model->shouldReceive('generate')->with(Mockery::on(function (array $modelContext): bool {
            return data_get($modelContext, 'online_academic_sources.0.source_id') === 'openalex:W1'
                && data_get($modelContext, 'retrieval_metadata.warnings') === [];
        }))->once()->andReturn($this->assessment());

        $payload = (new AssessmentAnalyzer($retriever, $builder, $model))->assess($proposal);

        $this->assertNull($payload['overall_score']);
        $this->assertSame('qualitative-rag-v1', $payload['assessment_version']);
        $this->assertSame(['openalex:W1'], array_column($payload['research_sources']['online_academic'], 'source_id'));
        $this->assertSame(['openalex:W2'], array_column($payload['research_sources']['online_academic_other'], 'source_id'));
        $this->assertSame(['local-manuscript:2'], array_column($payload['research_sources']['local_manuscripts_other'], 'source_id'));
        $this->assertSame(['Source coverage was partial.'], $payload['retrieval_metadata']['assessment_warnings']);
        $this->assertSame('related', $payload['retrieval_metadata']['similarity_review']['online_literature']['highest_relationship']);
        $this->assertArrayNotHasKey('weight', $payload['criteria']['novelty']);
    }

    public function test_it_limits_each_research_group_to_two_sources_for_the_local_model(): void
    {
        $proposal = new Proposal(['title' => 'Qualitative evidence review']);
        $research = ['online_sources' => [], 'local_sources' => [], 'metadata' => ['warnings' => []]];
        $localSources = array_map(fn (int $number): array => ['source_id' => 'local-manuscript:'.$number], range(1, 10));
        $context = [
            'online_academic_sources' => [],
            'local_manuscript_sources' => $localSources,
            'retrieval_metadata' => [],
        ];
        $retriever = Mockery::mock(AssessmentResearchRetriever::class);
        $retriever->shouldReceive('retrieve')->once()->andReturn($research);
        $builder = Mockery::mock(AssessmentContextBuilder::class);
        $builder->shouldReceive('build')->with($proposal, $research)->once()->andReturn($context);
        $model = Mockery::mock(LocalAssessmentModel::class);
        $model->shouldReceive('generate')->once()->with(Mockery::on(function (array $modelContext): bool {
            return count($modelContext['local_manuscript_sources']) === 2
                && $modelContext['local_manuscript_sources'][1]['source_id'] === 'local-manuscript:2';
        }))->andReturn($this->assessment());

        $payload = (new AssessmentAnalyzer($retriever, $builder, $model))->assess($proposal);

        $this->assertCount(10, $payload['research_sources']['local_manuscripts']);
    }

    /** @return array<string, mixed> */
    private function assessment(): array
    {
        $criterion = ['status' => 'adequate', 'finding' => 'Evidence is available.', 'evidence' => ['Proposal field evidence.'], 'source_ids' => []];

        return [
            'overall_recommendation' => 'conditionally_feasible',
            'similarity_review' => [
                'online_literature' => ['summary' => 'Related evidence was found.', 'highest_relationship' => 'related', 'source_comparisons' => []],
                'local_manuscripts' => ['summary' => 'No local evidence was found.', 'highest_relationship' => 'insufficient_evidence', 'source_comparisons' => []],
            ],
            'criteria' => ['novelty' => $criterion, 'beyond_crud' => $criterion, 'duration' => $criterion, 'team_capacity' => $criterion],
            'strengths' => [],
            'risks' => [],
            'recommendations' => [],
            'retrieval_warnings' => ['Source coverage was partial.'],
        ];
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
