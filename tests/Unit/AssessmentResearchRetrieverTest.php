<?php

namespace Tests\Unit;

use App\Services\AssessmentResearchRetriever;
use App\Services\LocalManuscriptRetriever;
use App\Services\OpenAlexClient;
use App\Services\ResearchSimilarityComparator;
use App\Services\ResearchResultRanker;
use Mockery;
use PHPUnit\Framework\TestCase;

class AssessmentResearchRetrieverTest extends TestCase
{
    public function test_it_uses_one_private_data_free_natural_language_brief_for_openalex_semantic_search(): void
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

        $comparison = Mockery::mock(ResearchSimilarityComparator::class);
        $result = (new AssessmentResearchRetriever($openAlex, $local, new ResearchResultRanker, $comparison))->retrieve([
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
        $this->assertCount(1, $queries);
        $this->assertStringContainsString('Proposed solution: Rank research evidence with semantic retrieval.', $queries[0]);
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
            'relevance_score' => 1 - ($number / 1000),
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

        $comparison = Mockery::mock(ResearchSimilarityComparator::class);
        $comparison->shouldReceive('compare')->once()->andReturnUsing(fn (array $sources): array => [
            'sources' => array_reverse($sources),
            'warning' => null,
        ]);
        $result = (new AssessmentResearchRetriever($openAlex, $local, new ResearchResultRanker, $comparison))->retrieve([
            'title' => 'Semantic retrieval evidence',
        ]);

        $this->assertCount(10, $result['online_sources']);
        $this->assertCount(40, $result['online_other_sources']);
        $this->assertCount(50, array_unique(array_merge(
            array_column($result['online_sources'], 'source_id'),
            array_column($result['online_other_sources'], 'source_id'),
        )));
        $this->assertSame('openalex:W101', $result['online_sources'][0]['source_id']);
    }

    public function test_it_keeps_lower_ranked_local_results_separate_from_the_top_ten(): void
    {
        $openAlex = Mockery::mock(OpenAlexClient::class);
        $openAlex->shouldReceive('search')->atLeast()->once()->andReturn(['works' => [], 'metadata' => ['warnings' => []]]);
        $local = Mockery::mock(LocalManuscriptRetriever::class);
        $local->shouldReceive('search')->once()->with(50, ['title' => 'Local retrieval evidence'], true)->andReturn([
            'sources' => array_map(fn (int $number): array => [
                'local_manuscript_id' => $number,
                'title' => 'Local retrieval evidence '.$number,
                'publication_year' => 2025,
                'authors' => [],
                'url' => 'https://capstonelens.test/repository/local-'.$number,
            ], range(1, 101)),
            'metadata' => ['warnings' => []],
        ]);
        $comparison = Mockery::mock(ResearchSimilarityComparator::class);
        $comparison->shouldReceive('compare')->once()->withArgs(function (array $sources, array $fields, string $sourceLabel): bool {
            return count($sources) === 101
                && $sourceLabel === 'Local manuscript'
                && $fields['title'] === 'Local retrieval evidence';
        })->andReturnUsing(fn (array $sources): array => [
            'sources' => array_reverse($sources),
            'warning' => null,
        ]);

        $result = (new AssessmentResearchRetriever($openAlex, $local, new ResearchResultRanker, $comparison))->retrieve([
            'title' => 'Local retrieval evidence',
        ]);

        $this->assertCount(10, $result['local_sources']);
        $this->assertCount(40, $result['local_other_sources']);
        $this->assertCount(50, array_unique(array_merge(
            array_column($result['local_sources'], 'source_id'),
            array_column($result['local_other_sources'], 'source_id'),
        )));
        $this->assertSame('local-manuscript:101', $result['local_sources'][0]['source_id']);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
