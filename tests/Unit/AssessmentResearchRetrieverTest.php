<?php

namespace Tests\Unit;

use App\Services\AssessmentResearchRetriever;
use App\Services\AcademicResearchReranker;
use App\Services\LocalManuscriptRetriever;
use App\Services\OpenAlexClient;
use App\Services\ResearchResultRanker;
use Mockery;
use PHPUnit\Framework\TestCase;

class AssessmentResearchRetrieverTest extends TestCase
{
    public function test_it_uses_only_technical_proposal_terms_for_openalex_queries(): void
    {
        $queries = [];
        $openAlex = Mockery::mock(OpenAlexClient::class);
        $openAlex->shouldReceive('search')->atLeast()->once()->andReturnUsing(function (string $query) use (&$queries): array {
            $queries[] = $query;

            return ['works' => [], 'metadata' => ['warnings' => []]];
        });
        $local = Mockery::mock(LocalManuscriptRetriever::class);
        $local->shouldReceive('search')->once()->andReturn([
            'sources' => [],
            'metadata' => ['warnings' => []],
        ]);

        $semantic = Mockery::mock(AcademicResearchReranker::class);
        $result = (new AssessmentResearchRetriever($openAlex, $local, new ResearchResultRanker, $semantic))->retrieve([
            'title' => 'Semantic retrieval assessment',
            'problem' => 'Review capstone proposals with academic evidence.',
            'research_gaps' => 'Published manuscript comparison is missing.',
            'proposed_solution' => 'Rank research evidence with semantic retrieval.',
            'technologies' => 'Laravel, OpenAlex, local retrieval',
            'methodology' => 'Evaluate retrieval quality.',
            'target_users' => 'Capstone faculty',
            'team_members' => [['name' => 'Jordan Doe', 'skills' => ['Laravel']]],
            'pitch_transcript' => 'Jordan Doe describes a private student project.',
        ]);

        $this->assertNotEmpty($queries);
        $this->assertLessThanOrEqual(4, count($queries));
        $this->assertStringNotContainsString('jordan', implode(' ', $queries));
        $this->assertStringNotContainsString('doe', implode(' ', $queries));
        $this->assertSame([], $result['online_sources']);
        $this->assertSame([], $result['local_sources']);
    }

    public function test_it_keeps_lower_ranked_online_results_separate_from_the_top_five(): void
    {
        $works = array_map(fn (int $number): array => [
            'id' => 'https://openalex.org/W'.$number,
            'title' => 'Semantic retrieval evidence '.$number,
            'publication_year' => 2025,
            'authorships' => [],
            'abstract_inverted_index' => ['Semantic' => [0], 'retrieval' => [1], 'evidence' => [2]],
        ], range(1, 101));

        $openAlex = Mockery::mock(OpenAlexClient::class);
        $openAlex->shouldReceive('search')->atLeast()->once()->andReturn([
            'works' => $works,
            'metadata' => ['warnings' => []],
        ]);
        $local = Mockery::mock(LocalManuscriptRetriever::class);
        $local->shouldReceive('search')->once()->andReturn([
            'sources' => [],
            'metadata' => ['warnings' => []],
        ]);

        $semantic = Mockery::mock(AcademicResearchReranker::class);
        $semantic->shouldReceive('rerank')->once()->andReturnUsing(fn (array $sources): array => [
            'sources' => array_reverse($sources),
            'warning' => null,
        ]);
        $result = (new AssessmentResearchRetriever($openAlex, $local, new ResearchResultRanker, $semantic))->retrieve([
            'title' => 'Semantic retrieval evidence',
        ]);

        $this->assertCount(10, $result['online_sources']);
        $this->assertCount(90, $result['online_other_sources']);
        $this->assertCount(100, array_unique(array_merge(
            array_column($result['online_sources'], 'source_id'),
            array_column($result['online_other_sources'], 'source_id'),
        )));
        $this->assertSame('openalex:W101', $result['online_sources'][0]['source_id']);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
