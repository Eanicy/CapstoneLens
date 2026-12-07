<?php

namespace Tests\Feature;

use App\Models\Proposal;
use App\Services\AcademicResearchReranker;
use App\Services\AssessmentContextBuilder;
use App\Services\AssessmentEvidenceCompressor;
use App\Services\ResearchResultRanker;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class AssessmentEvidenceCompressionTest extends TestCase
{
    private function source(): array
    {
        return ['source_id' => 'openalex:W1', 'title' => 'Mobile classification',
            'abstract_text' => str_repeat('Background information. ', 30).'Café models require connectivity.',
            'abstract_excerpt' => 'Background information.'];
    }

    private function selection(array $source): array
    {
        $text = 'Café models require connectivity.';
        $start = mb_strpos($source['abstract_text'], $text);

        return ['status' => 'selected', 'excerpt' => $text, 'spans' => [
            ['start' => $start, 'end' => $start + mb_strlen($text), 'text' => $text],
        ]];
    }

    public function test_reranker_passes_full_abstract_and_preserves_verified_selection(): void
    {
        $source = $this->source();
        Process::fake(['*' => Process::result(output: json_encode([
            ['source_id' => $source['source_id'], 'reranked' => true, 'compression' => $this->selection($source)],
        ]))]);
        $result = app(AcademicResearchReranker::class)->rerank([$source], ['methodology' => 'Mobile models']);
        $this->assertNull($result['warning']);
        $selected = $result['sources'][0];
        $this->assertSame('selected', $selected['evidence_compression']['status']);
        Process::assertRan(fn ($process) => str_contains($process->input, 'abstract_text')
            && str_contains($process->input, 'proposal_fields'));

        $proposal = new Proposal(['title' => 'Mobile models']);
        $proposal->setRelation('teamMembers', collect());
        $proposal->setRelation('pitch', null);
        $context = app(AssessmentContextBuilder::class)->build($proposal, ['online_sources' => [$selected]]);
        $this->assertSame('Café models require connectivity.', $context['online_academic_sources'][0]['evidence_excerpt']);
        $this->assertArrayNotHasKey('abstract_text', $context['online_academic_sources'][0]);

        config(['services.assessment.compression_enabled' => false]);
        $context = app(AssessmentContextBuilder::class)->build($proposal, ['online_sources' => [$selected]]);
        $this->assertSame($source['abstract_excerpt'], $context['online_academic_sources'][0]['evidence_excerpt']);
    }

    public function test_fabricated_and_over_budget_selections_are_rejected(): void
    {
        $source = $this->source();
        $selection = $this->selection($source);
        $selection['spans'][0]['text'] = 'Invented evidence.';
        $compressor = app(AssessmentEvidenceCompressor::class);
        $this->assertSame('fallback', $compressor->validate($source, $selection)['status']);
        $source['abstract_text'] = str_repeat('x', 601);
        $selection = ['status' => 'selected', 'excerpt' => $source['abstract_text'],
            'spans' => [['start' => 0, 'end' => 601, 'text' => $source['abstract_text']]]];
        $this->assertSame('fallback', $compressor->validate($source, $selection)['status']);
    }

    public function test_failed_compression_keeps_successful_ranking(): void
    {
        $source = $this->source();
        Process::fake(['*' => Process::result(output: json_encode([
            ['source_id' => $source['source_id'], 'reranked' => true,
                'compression' => ['status' => 'fallback', 'reason' => 'compression_unavailable']],
        ]))]);
        $result = app(AcademicResearchReranker::class)->rerank([$source], ['title' => 'Mobile models']);
        $this->assertNull($result['warning']);
        $this->assertSame('fallback', $result['sources'][0]['evidence_compression']['status']);
        $this->assertSame($source['source_id'], $result['sources'][0]['source_id']);
    }

    public function test_pretrained_backend_request_is_rejected_before_running_python(): void
    {
        config()->set('services.retrieval.requested_encoder_backend', 'minilm');
        config()->set('services.retrieval.requested_reranker_backend', 'minilm');

        $result = app(AcademicResearchReranker::class)->rerank([$this->source()], ['title' => 'Mobile models']);

        $this->assertStringContainsString('rejected by the no-pretrained policy', $result['warning']);
        $this->assertSame('minilm', $result['backend_selection']['requested_encoder']);
        $this->assertSame('lexical', $result['backend_selection']['actual_encoder']);
    }

    public function test_failed_model_free_reranking_reports_the_retained_lexical_fallback(): void
    {
        Process::fake(['*' => Process::result(exitCode: 1)]);

        $result = app(AcademicResearchReranker::class)->rerank([$this->source()], ['title' => 'Mobile models']);

        $this->assertStringContainsString('retained lexical ranking', $result['warning']);
        $this->assertSame('lexical', $result['backend_selection']['actual_encoder']);
        $this->assertSame('none', $result['backend_selection']['actual_reranker']);
    }

    public function test_normalization_retains_full_abstracts_for_both_providers(): void
    {
        $text = str_repeat('Background ', 80).'Late finding.';
        $index = [];
        foreach (explode(' ', $text) as $position => $word) {
            $index[$word][] = $position;
        }
        $sources = (new ResearchResultRanker)->prepare(
            [['id' => 'W1', 'title' => 'Online', 'abstract_inverted_index' => $index]],
            [['local_manuscript_id' => 1, 'title' => 'Local', 'abstract_text' => $text, 'abstract_excerpt' => 'Background']],
            ['title' => 'Finding'],
        );
        foreach ($sources as $source) {
            $this->assertSame($text, $source['abstract_text']);
            $this->assertLessThanOrEqual(600, mb_strwidth($source['abstract_excerpt']));
        }
    }
}
