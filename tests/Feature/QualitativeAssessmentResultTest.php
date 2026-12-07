<?php

namespace Tests\Feature;

use App\Models\Proposal;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class QualitativeAssessmentResultTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_it_renders_qualitative_evidence_without_scores_or_weights(): void
    {
        $this->withoutVite();
        $this->seed(RolesAndPermissionsSeeder::class);
        $student = User::factory()->create();
        $student->roles()->attach(Role::query()->where('name', 'student')->firstOrFail());
        $proposal = Proposal::create([
            'owner_id' => $student->id,
            'title' => 'Evidence-grounded capstone review',
            'status' => Proposal::STATUS_SUBMITTED,
        ]);
        $proposal->pitch()->create([
            'disk' => 'local', 'path' => 'proposals/1/pitch/pitch.mp4', 'original_filename' => 'pitch.mp4',
            'mime_type' => 'video/mp4', 'file_size' => 100, 'duration_seconds' => 30,
            'english_transcript' => 'The pitch explains the planned retrieval evaluation.',
        ]);
        $criterion = ['status' => 'adequate', 'finding' => 'The planned work is assessable.', 'evidence' => ['Proposal-field evidence.'], 'source_ids' => ['openalex:W1']];
        $assessment = $proposal->assessments()->create([
            'engine' => 'qualitative-rag-v1',
            'assessment_version' => 'qualitative-rag-v1',
            'overall_score' => null,
            'overall_recommendation' => 'conditionally_feasible',
            'decision' => 'conditionally_feasible',
            'criteria' => ['novelty' => $criterion, 'beyond_crud' => $criterion, 'duration' => $criterion, 'team_capacity' => $criterion],
            'strengths' => ['Evidence sources are separated.'],
            'risks' => ['Local coverage is limited.'],
            'recommendations' => ['Describe the evaluation protocol.'],
            'research_sources' => [
                'online_academic' => [[
                    'source_id' => 'openalex:W1', 'title' => 'Online retrieval evidence', 'authors' => ['Research Author'],
                    'publication_year' => 2025, 'venue' => 'Research Journal', 'url' => 'https://doi.org/10.1234/example',
                    'reader_url' => 'https://example.test/open-access-study.pdf',
                    'shared_concepts' => ['retrieval'], 'relevance_reason' => 'Related retrieval method.',
                    'similarity_models' => ['metric' => 'cosine_similarity', 'cnn' => ['cosine' => 0.705, 'rank' => 1], 'minilm' => ['cosine' => 0.812, 'rank' => 1]],
                ]],
                'local_manuscripts' => [[
                    'source_id' => 'local-manuscript:9', 'title' => 'Published local manuscript', 'authors' => ['Local Author'],
                    'publication_year' => 2024, 'url' => 'http://localhost/repository/published-local-manuscript',
                    'shared_concepts' => ['assessment'], 'relevance_reason' => 'Related local context.',
                    'similarity_models' => ['metric' => 'cosine_similarity', 'cnn' => ['cosine' => 0.684, 'rank' => 1], 'minilm' => ['cosine' => 0.791, 'rank' => 1]],
                ]],
            ],
            'retrieval_metadata' => [
                'warnings' => ['Academic search returned partial coverage.'],
                'similarity_review' => [
                    'online_literature' => [
                        'summary' => 'A related online paper was found.', 'highest_relationship' => 'related',
                        'source_comparisons' => [[
                            'source_id' => 'openalex:W1', 'similarity_level' => 'related',
                            'similarities' => ['Both retrieve research evidence.'], 'differences' => ['The proposal evaluates capstone feasibility.'],
                            'novelty_implication' => 'The capstone context remains to be evaluated.',
                        ]],
                    ],
                    'local_manuscripts' => ['summary' => 'One local manuscript was found.', 'highest_relationship' => 'loosely_related', 'source_comparisons' => []],
                ],
            ],
        ]);

        $this->actingAs($student)->get(route('assessment-result', ['assessment' => $assessment->id]))
            ->assertOk()
            ->assertSee('Conditionally feasible')
            ->assertSee('Pitch-derived evidence')
            ->assertSee('The pitch explains the planned retrieval evaluation.')
            ->assertSee('Similarity to Existing Research')
            ->assertSee('CNN vs MiniLM semantic comparison')
            ->assertSee('cosine +0.705')
            ->assertSee('cosine +0.812')
            ->assertSee('Online academic literature')
            ->assertSee('CapstoneLens manuscripts')
            ->assertSee('Both retrieve research evidence.')
            ->assertSee('Published local manuscript')
            ->assertSee('Academic search returned partial coverage.')
            ->assertSee('Read study')
            ->assertSee('https://example.test/open-access-study.pdf', false)
            ->assertDontSee('/100')
            ->assertDontSee('Weight:')
            ->assertSee('Study files are opened only when you select Read study')
            ->assertDontSee('Similarity Report History');
    }
}
