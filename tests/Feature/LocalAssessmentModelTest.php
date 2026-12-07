<?php

namespace Tests\Feature;

use App\Services\LocalAssessmentModel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LocalAssessmentModelTest extends TestCase
{
    public function test_it_repairs_invalid_json_once_before_returning_a_valid_qualitative_assessment(): void
    {
        config()->set('services.assessment', array_merge(config('services.assessment'), [
            'enabled' => true,
            'base_url' => 'http://127.0.0.1:8081/v1',
            'generation_lock' => 'test-assessment-generation',
        ]));
        Http::fake([
            'http://127.0.0.1:8081/v1/chat/completions' => Http::sequence()
                ->push(['choices' => [['message' => ['content' => 'not JSON']]]])
                ->push(['choices' => [['message' => ['content' => json_encode($this->validResponse(), JSON_THROW_ON_ERROR)]]]]),
        ]);

        $assessment = app(LocalAssessmentModel::class)->generate($this->context());

        $this->assertSame('conditionally_feasible', $assessment['overall_recommendation']);
        $this->assertSame('related', $assessment['similarity_review']['online_literature']['highest_relationship']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'chat_template_kwargs.enable_thinking') === false
            && data_get($request->data(), 'response_format.type') === 'json_object'
            && ! array_key_exists('schema', data_get($request->data(), 'response_format', [])));
    }

    public function test_it_discards_unknown_model_source_ids_without_discarding_the_qualitative_assessment(): void
    {
        config()->set('services.assessment', array_merge(config('services.assessment'), [
            'enabled' => true,
            'base_url' => 'http://127.0.0.1:8081/v1',
            'generation_lock' => 'test-assessment-normalization',
        ]));
        $response = $this->validResponse();
        $response['criteria']['team_capacity']['status'] = 'feasible';
        $response['criteria']['team_capacity']['source_ids'] = ['untrusted:placeholder'];
        Http::fake(['http://127.0.0.1:8081/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => json_encode($response, JSON_THROW_ON_ERROR)]]],
        ])]);

        $assessment = app(LocalAssessmentModel::class)->generate($this->context());

        $this->assertSame('feasible', $assessment['criteria']['team_capacity']['status']);
        $this->assertSame([], $assessment['criteria']['team_capacity']['source_ids']);
        Http::assertSentCount(1);
    }

    /** @return array<string, mixed> */
    private function context(): array
    {
        return [
            'online_academic_sources' => [['source_id' => 'openalex:W1']],
            'local_manuscript_sources' => [],
            'pitch_evidence' => ['available' => true],
            'retrieval_metadata' => ['warnings' => []],
        ];
    }

    /** @return array<string, mixed> */
    private function validResponse(): array
    {
        $criterion = ['status' => 'adequate', 'finding' => 'The submitted detail is assessable.', 'evidence' => ['Written proposal evidence.'], 'source_ids' => []];

        return [
            'overall_recommendation' => 'conditionally_feasible',
            'similarity_review' => [
                'online_literature' => ['summary' => 'A related source was supplied.', 'highest_relationship' => 'related', 'source_comparisons' => [[
                    'source_id' => 'openalex:W1', 'similarity_level' => 'related', 'similarities' => ['Both use retrieval.'], 'differences' => ['The proposal assesses capstones.'], 'novelty_implication' => 'The scope differs.',
                ]]],
                'local_manuscripts' => ['summary' => 'No local source was supplied.', 'highest_relationship' => 'insufficient_evidence', 'source_comparisons' => []],
            ],
            'criteria' => [
                'novelty' => $criterion,
                'beyond_crud' => $criterion,
                'duration' => $criterion,
                'team_capacity' => $criterion,
            ],
            'strengths' => [], 'risks' => [], 'recommendations' => [], 'retrieval_warnings' => [],
        ];
    }
}
