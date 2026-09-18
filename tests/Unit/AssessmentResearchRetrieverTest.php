<?php

namespace Tests\Unit;

use App\Services\AssessmentResearchRetriever;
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

        $result = (new AssessmentResearchRetriever($openAlex, $local, new ResearchResultRanker))->retrieve([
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

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
