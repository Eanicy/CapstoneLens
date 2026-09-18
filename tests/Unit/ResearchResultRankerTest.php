<?php

namespace Tests\Unit;

use App\Services\ResearchResultRanker;
use PHPUnit\Framework\TestCase;

class ResearchResultRankerTest extends TestCase
{
    public function test_it_prefers_a_local_record_when_title_and_year_duplicate_an_online_work(): void
    {
        $sources = (new ResearchResultRanker)->prepare(
            [[
                'id' => 'https://openalex.org/W123',
                'title' => 'Semantic Retrieval for Capstone Assessment',
                'publication_year' => 2025,
                'doi' => 'https://doi.org/10.1234/example',
                'authorships' => [['author' => ['display_name' => 'Online Author']]],
                'abstract_inverted_index' => ['Semantic' => [0], 'retrieval' => [1]],
            ]],
            [[
                'local_manuscript_id' => 9,
                'title' => 'Semantic Retrieval for Capstone Assessment',
                'publication_year' => 2025,
                'authors' => ['Local Author'],
                'url' => 'https://capstonelens.test/repository/local-source',
                'abstract_excerpt' => 'Semantic retrieval for published capstone manuscripts.',
            ]],
            ['title' => 'Semantic retrieval assessment'],
        );

        $this->assertCount(1, $sources);
        $this->assertSame('local_manuscript', $sources[0]['source_type']);
        $this->assertSame('local-manuscript:9', $sources[0]['source_id']);
        $this->assertSame('10.1234/example', $sources[0]['doi']);
        $this->assertContains($sources[0]['similarity_level'], ['closely_related', 'related', 'loosely_related']);
        $this->assertArrayNotHasKey('_rank', $sources[0]);
    }
}
