<?php

namespace Tests\Feature;

use App\Services\ResearchSimilarityComparator;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class ResearchSimilarityComparatorTest extends TestCase
{
    public function test_it_keeps_both_model_scores_and_orders_sources_by_minilm_rank(): void
    {
        Process::fake(['*' => Process::result(output: json_encode([
            'items' => [
                ['source_id' => 'one', 'cnn_cosine_similarity' => 0.702, 'cnn_rank' => 1, 'minilm_cosine_similarity' => 0.713, 'minilm_rank' => 2],
                ['source_id' => 'two', 'cnn_cosine_similarity' => 0.664, 'cnn_rank' => 2, 'minilm_cosine_similarity' => 0.881, 'minilm_rank' => 1],
            ],
            'models' => ['cnn' => ['parameter_origin' => 'random initialization']],
        ]))]);

        $result = app(ResearchSimilarityComparator::class)->compare([
            ['source_id' => 'one', 'title' => 'First source', 'abstract_excerpt' => 'First excerpt'],
            ['source_id' => 'two', 'title' => 'Second source', 'abstract_excerpt' => 'Second excerpt'],
        ], ['title' => 'A proposal']);

        $this->assertNull($result['warning']);
        $this->assertSame('complete', $result['model_comparison']['status']);
        $this->assertSame('two', $result['sources'][0]['source_id']);
        $this->assertSame('cosine_similarity', $result['sources'][0]['similarity_models']['metric']);
        $this->assertSame(0.664, $result['sources'][0]['similarity_models']['cnn']['cosine']);
        $this->assertSame(0.881, $result['sources'][0]['similarity_models']['minilm']['cosine']);
    }
}
