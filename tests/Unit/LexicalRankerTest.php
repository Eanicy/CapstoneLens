<?php

namespace Tests\Unit;

use App\Services\LexicalRanker;
use PHPUnit\Framework\TestCase;

class LexicalRankerTest extends TestCase
{
    public function test_it_preserves_technical_identifiers_hyphenated_terms_and_negation(): void
    {
        $terms = (new LexicalRanker)->terms('C++ C# Node.js privacy-preserving not offline');

        $this->assertSame(['c++', 'c#', 'node.js', 'privacy-preserving', 'not', 'offline'], $terms);
    }

    public function test_it_uses_source_id_as_a_stable_tie_breaker(): void
    {
        $ranked = (new LexicalRanker)->rank([
            ['source_id' => 'source:z', 'title' => 'Agriculture sensors'],
            ['source_id' => 'source:a', 'title' => 'Library archives'],
        ], ['title' => 'Quasar lattice']);

        $this->assertSame(['source:a', 'source:z'], array_column($ranked, 'source_id'));
        $this->assertSame([0.0, 0.0], array_column($ranked, 'lexical_relevance'));
    }
}
