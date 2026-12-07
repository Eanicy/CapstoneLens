<?php

namespace Tests\Integration;

use App\Models\Manuscript;
use App\Services\LocalAssessmentModel;
use App\Services\PitchProcessor;
use App\Services\SimilarityAnalyzer;
use App\Support\PdfPageRenderer;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RealProcessorIntegrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! config('capstonelens.integration_tests')) {
            $this->markTestSkipped('Run this suite through composer test:integration.');
        }
    }

    public function test_real_pdf_extraction_and_lexical_reranking(): void
    {
        $this->requirePythonRuntime();
        $referencePath = $this->storeFixture('reference.pdf');
        $manuscript = Manuscript::factory()->create([
            'file_path' => $referencePath,
            'checksum' => hash_file('sha256', Storage::disk('local')->path($referencePath)),
        ]);

        $analysis = app(SimilarityAnalyzer::class)->analyze($this->fixturePath(), [
            'title' => 'Open-source public-service data quality assistant',
            'problem' => 'Public service teams need reliable data-quality feedback.',
            'proposed_solution' => 'A searchable data-quality assistant using local retrieval.',
            'methodology' => 'Evaluate retrieval quality with representative documents.',
        ]);

        $this->assertSame(1, $analysis['papers_analyzed']);
        $this->assertArrayHasKey('score_components', $analysis);
        $this->assertSame('lexical', data_get($analysis, 'score_components.backend.retrieval'));
        $this->assertSame('lexical', data_get($analysis, 'score_components.backend.passage_reranker'));
        $this->assertArrayHasKey('feature_matrix', $analysis);
        $this->assertIsArray($analysis['matches']);
    }

    public function test_real_qwen_assessment_returns_the_expected_rubric_shape(): void
    {
        $this->requirePythonRuntime();
        $assessment = app(LocalAssessmentModel::class)->analyze([
            'proposal' => [
                'title' => 'Public-service data quality assistant',
                'problem' => 'Data stewards need quicker feedback about unreliable catalog records.',
                'proposed_solution' => 'Use local retrieval to explain likely data-quality issues.',
            ],
            'team' => [['name' => 'Test Student', 'skills' => ['PHP', 'Python']]],
            'document_paths' => [$this->fixturePath()],
            'related_manuscripts' => [],
        ]);

        $this->assertIsArray($assessment);
        $this->assertArrayHasKey('criteria', $assessment);
        $this->assertArrayHasKey('novelty', $assessment['criteria']);
    }

    public function test_real_ffmpeg_and_poppler_processors_handle_the_fixture_corpus(): void
    {
        $fixture = $this->fixturePath();
        $manuscriptPath = $this->storeFixture('viewer.pdf');
        $manuscript = Manuscript::factory()->create(['file_path' => $manuscriptPath]);

        $renderer = app(PdfPageRenderer::class);
        $this->assertGreaterThanOrEqual(1, $renderer->pageCount($manuscript));
        $renderedPath = $renderer->render($manuscript, 1);
        Storage::disk('local')->assertExists($renderedPath);

        $duration = app(PitchProcessor::class)->duration(base_path('test-fixtures/realworld-proposals/phase8-acceptance-state/english-pitch.wav'));
        $this->assertNotNull($duration, 'Install or configure FFmpeg before running the integration suite.');
        $this->assertGreaterThan(0, $duration);
        $this->assertFileExists($fixture);

        Storage::disk('local')->put('integration/corrupt.pdf', 'not a PDF');
        $corrupt = Manuscript::factory()->create(['file_path' => 'integration/corrupt.pdf']);
        try {
            $renderer->render($corrupt, 1);
            $this->fail('A corrupt manuscript must not render as a completed page preview.');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_real_similarity_returns_an_honest_empty_corpus_result(): void
    {
        $this->requirePythonRuntime();

        $analysis = app(SimilarityAnalyzer::class)->analyze($this->fixturePath(), [
            'title' => 'Empty corpus check',
        ]);

        $this->assertSame(0, $analysis['papers_analyzed']);
        $this->assertSame([], $analysis['matches']);
    }

    public function test_processor_unavailable_fails_closed(): void
    {
        $missingPython = storage_path('framework/testing/missing-python');
        config()->set('services.similarity.python', $missingPython);

        $this->expectException(RuntimeException::class);
        app(SimilarityAnalyzer::class)->analyze($this->fixturePath(), ['title' => 'Unavailable processor check']);
    }

    private function fixturePath(): string
    {
        $path = base_path('test-fixtures/realworld-proposals/03_ckan_data_quality.pdf');
        $this->assertFileExists($path, 'The documented non-sensitive integration fixture corpus is missing.');

        return $path;
    }

    private function storeFixture(string $filename): string
    {
        $path = 'integration/'.$filename;
        Storage::disk('local')->put($path, File::get($this->fixturePath()));

        return $path;
    }

    private function requirePythonRuntime(): void
    {
        $python = (string) config('services.similarity.python', 'python');
        $executable = (new ExecutableFinder)->find($python);

        $this->assertIsString(
            $executable,
            'The integration suite requires SIMILARITY_PYTHON to point to Python with pypdf and python-docx installed.',
        );
        $this->assertStringNotContainsString(
            'windowsapps',
            strtolower($executable),
            'SIMILARITY_PYTHON resolves to a WindowsApps launcher alias. Configure a real Python executable instead.',
        );

        $process = new Process([$executable, '--version']);
        $process->setTimeout(10);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            $this->fail('SIMILARITY_PYTHON did not respond within 10 seconds. Configure a real Python executable instead of a launcher alias.');
        }

        $this->assertTrue(
            $process->isSuccessful(),
            'The integration suite requires SIMILARITY_PYTHON to point to Python with pypdf and python-docx installed.',
        );
    }
}
