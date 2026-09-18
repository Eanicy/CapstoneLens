<?php

namespace Tests\Feature;

use App\Models\Manuscript;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\SimilarityReport;
use App\Models\User;
use App\Services\SimilarityAnalyzer;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SimilarityAnalysisTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->student = User::factory()->create();
        $this->student->roles()->attach(Role::query()->where('name', 'student')->firstOrFail());
        $this->actingAs($this->student);
    }

    public function test_submit_idea_includes_the_qualitative_retrieval_loading_state_without_document_controls(): void
    {
        $this->withoutVite();
        $this->get(route('submit-idea'))
            ->assertOk()
            ->assertSee('id="analysis-loading"', false)
            ->assertSee('Assessing your proposal')
            ->assertSee('Processing the video pitch')
            ->assertSee('Searching academic research')
            ->assertSee('Searching the local manuscript repository')
            ->assertDontSee('id="document"', false)
            ->assertDontSee('similarity.upload', false)
            ->assertDontSee("evaluationData.delete('documents[]')", false);
    }

    public function test_document_upload_finishes_before_evaluation_starts(): void
    {
        Storage::fake('local');

        $this->postJson(route('similarity.upload'), [
            'document' => UploadedFile::fake()->create('proposal.pdf', 100, 'application/pdf'),
        ])
            ->assertOk()
            ->assertJson(['uploaded' => true, 'filename' => 'proposal.pdf']);

        $pendingPath = session('similarity_pending_upload');
        $this->assertIsString($pendingPath);
        Storage::disk('local')->assertExists($pendingPath);
    }

    public function test_uploaded_document_is_analyzed_and_results_are_rendered(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $manuscript = Manuscript::factory()->create();

        $this->mock(SimilarityAnalyzer::class, function ($mock) use ($manuscript): void {
            $mock->shouldReceive('analyze')->once()->andReturn([
                'score' => 78,
                'papers_analyzed' => 1,
                'manuscripts_skipped' => 2,
                'algorithm_version' => 'composite-v2',
                'score_components' => ['weights' => ['semantic' => 50, 'passage' => 30, 'feature' => 20]],
                'matches' => [[
                    'slug' => $manuscript->slug,
                    'title' => $manuscript->title,
                    'authors' => $manuscript->authors,
                    'score' => 78,
                    'semantic_similarity' => 84,
                    'passage_similarity' => 76,
                    'feature_similarity' => 50,
                    'excerpt' => 'A matching research excerpt.',
                    'category' => 'Strong topical overlap',
                    'reason' => 'Both passages discuss semantic search and document embeddings.',
                    'shared_concepts' => ['semantic', 'embeddings'],
                    'source_excerpt' => 'The proposal uses semantic search for research documents.',
                    'source_page' => 'Page 2',
                    'reference_excerpt' => 'The manuscript uses document embeddings for semantic retrieval.',
                    'reference_page' => 'Page 4',
                ]],
                'feature_matrix' => [[
                    'slug' => $manuscript->slug,
                    'title' => $manuscript->title,
                    'score' => 78,
                    'semantic_similarity' => 84,
                    'passage_similarity' => 76,
                    'feature_similarity' => 50,
                    'features' => [[
                        'feature' => 'Technology',
                        'proposed' => 'python',
                        'related' => 'php',
                        'overlap' => false,
                    ]],
                ]],
            ]);
        });

        $this->post(route('similarity.analyze'), [
            'title' => 'My proposal',
            'document' => UploadedFile::fake()->create('proposal.pdf', 100, 'application/pdf'),
        ])
            ->assertRedirect(route('similarity-result'));

        $this->get(route('similarity-result'))
            ->assertOk()
            ->assertSee('78% Similarity Index')
            ->assertSee('Strong topical overlap')
            ->assertSee($manuscript->title)
            ->assertSee('Why It Is Similar')
            ->assertSee('Both passages discuss semantic search and document embeddings.')
            ->assertSee('Your document, Page 2')
            ->assertSee('Repository manuscript, Page 4')
            ->assertSee('Comparative Feature Matrix')
            ->assertSee('Features: 50%')
            ->assertSee('Components: semantic 84% · passage 76% · features 50%')
            ->assertSee('2 unavailable manuscript(s) were skipped.')
            ->assertSee('50% semantic relevance, 30% passage relevance, and 20% capstone-feature overlap.')
            ->assertSee('Technology')
            ->assertSee('Similarity Review')
            ->assertDontSee('Novelty Score');
    }

    public function test_json_evaluation_returns_a_result_redirect(): void
    {
        Storage::fake('local');

        $this->mock(SimilarityAnalyzer::class, function ($mock): void {
            $mock->shouldReceive('analyze')->once()->andReturn([
                'score' => 42,
                'papers_analyzed' => 1,
                'matches' => [],
            ]);
        });

        $this->postJson(route('similarity.analyze'), [
            'document' => UploadedFile::fake()->create('proposal.pdf', 100, 'application/pdf'),
        ])
            ->assertOk()
            ->assertJsonPath('redirect', route('similarity-result'))
            ->assertSessionHas('analysis.score', 42);
    }

    public function test_similarity_results_are_persisted_for_the_active_proposal(): void
    {
        Storage::fake('local');
        $proposal = Proposal::create(['title' => 'Persisted similarity proposal', 'owner_id' => $this->student->id]);

        $this->mock(SimilarityAnalyzer::class, function ($mock): void {
            $mock->shouldReceive('analyze')->once()->andReturn([
                'score' => 64,
                'papers_analyzed' => 253,
                'manuscripts_skipped' => 4,
                'algorithm_version' => 'composite-v2',
                'matches' => [['slug' => 'paper-one', 'score' => 64]],
                'feature_matrix' => [['title' => 'Paper One', 'feature_similarity' => 40, 'features' => []]],
                'score_components' => ['weights' => ['semantic' => 50, 'passage' => 30, 'feature' => 20]],
            ]);
        });

        $this->withSession(['active_proposal_id' => $proposal->id])
            ->post(route('similarity.analyze'), [
                'document' => UploadedFile::fake()->create('proposal.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect(route('similarity-result'));

        $this->assertDatabaseHas('similarity_reports', [
            'proposal_id' => $proposal->id,
            'score' => 64,
            'papers_analyzed' => 253,
            'manuscripts_skipped' => 4,
            'algorithm_version' => 'composite-v2',
        ]);
        $this->assertSame(
            ['weights' => ['semantic' => 50, 'passage' => 30, 'feature' => 20]],
            $proposal->fresh()->latestSimilarityReport->score_components,
        );
    }

    public function test_saved_similarity_reports_have_history_and_csv_export(): void
    {
        $this->withoutVite();
        $proposal = Proposal::create(['title' => 'History proposal', 'owner_id' => $this->student->id]);
        $report = SimilarityReport::create([
            'proposal_id' => $proposal->id,
            'score' => 71,
            'papers_analyzed' => 253,
            'manuscripts_skipped' => 1,
            'algorithm_version' => 'composite-v2',
            'matches' => [['title' => 'Related paper', 'score' => 71, 'semantic_similarity' => 70, 'passage_similarity' => 72, 'feature_similarity' => 50, 'category' => 'Methodological overlap']],
            'feature_matrix' => [['title' => 'Related paper', 'features' => []]],
            'score_components' => ['weights' => ['semantic' => 50, 'passage' => 30, 'feature' => 20]],
        ]);

        $this->withSession(['active_proposal_id' => $proposal->id])
            ->get(route('similarity-history'))
            ->assertOk()
            ->assertSee('Report #'.$report->id)
            ->assertSee('History proposal')
            ->assertSee(route('similarity-result', ['report' => $report->id]), false);

        $export = $this->get(route('similarity-report.export', [$report, 'format' => 'csv']));
        $export->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Related paper', $export->streamedContent());
        $this->assertStringContainsString('Algorithm Version', $export->streamedContent());
    }

    public function test_explicit_report_link_overrides_current_session_analysis(): void
    {
        $this->withoutVite();
        $proposal = Proposal::create(['title' => 'Report selection proposal', 'owner_id' => $this->student->id]);
        $historical = $proposal->similarityReports()->create([
            'score' => 31,
            'papers_analyzed' => 10,
            'matches' => [['title' => 'Historical Related Project', 'score' => 31]],
            'feature_matrix' => [],
        ]);

        $this->withSession([
            'active_proposal_id' => $proposal->id,
            'analysis' => [
                'score' => 94,
                'papers_analyzed' => 10,
                'matches' => [['title' => 'Current Session Project', 'score' => 94]],
                'feature_matrix' => [],
            ],
        ])->get(route('similarity-result', ['report' => $historical->id]))
            ->assertOk()
            ->assertSee('31% Similarity Index')
            ->assertSee('Historical Related Project')
            ->assertDontSee('Current Session Project')
            ->assertSee(route('similarity-report.export', [$historical, 'format' => 'csv']), false);
    }

    public function test_json_evaluation_returns_a_visible_error_when_analysis_fails(): void
    {
        Storage::fake('local');

        $this->mock(SimilarityAnalyzer::class, function ($mock): void {
            $mock->shouldReceive('analyze')->once()->andThrow(new \RuntimeException('Local model error'));
        });

        $this->postJson(route('similarity.analyze'), [
            'document' => UploadedFile::fake()->create('proposal.pdf', 100, 'application/pdf'),
        ])
            ->assertUnprocessable()
            ->assertJson([
                'message' => 'The document could not be analyzed locally. Please check the file and try again.',
            ]);
    }

    public function test_similarity_upload_requires_a_pdf_or_docx_document(): void
    {
        $this->post(route('similarity.analyze'), [])
            ->assertInvalid(['document']);
    }
}
