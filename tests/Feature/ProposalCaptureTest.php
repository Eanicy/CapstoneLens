<?php

namespace Tests\Feature;

use App\Models\Proposal;
use App\Models\Role;
use App\Models\User;
use App\Services\AssessmentAnalyzer;
use App\Services\PitchProcessor;
use App\Services\SimilarityAnalyzer;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProposalCaptureTest extends TestCase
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
        $this->mock(SimilarityAnalyzer::class, fn ($mock) => $mock->shouldNotReceive('analyze'));
        $this->mock(PitchProcessor::class, function ($mock): void {
            $mock->shouldReceive('duration')->byDefault()->andReturn(60);
            $mock->shouldReceive('transcribe')->byDefault()->andReturnNull();
        });
        $this->mock(AssessmentAnalyzer::class, fn ($mock) => $mock->shouldReceive('assess')->byDefault()->andReturn($this->qualitativeAssessment()));
    }

    public function test_a_draft_can_capture_proposal_fields_and_multiple_members_with_skills(): void
    {
        $this->post('/submit-idea/draft', $this->completeProposalFields())->assertRedirect('/submit-idea');

        $proposal = Proposal::with('teamMembers.skills')->firstOrFail();
        $this->assertSame('draft', $proposal->status);
        $this->assertCount(2, $proposal->teamMembers);
        $this->assertSame(['Laravel', 'Python'], $proposal->teamMembers[0]->skills->pluck('name')->all());
    }

    public function test_a_complete_proposal_submits_without_pdf_or_docx_and_never_invokes_legacy_similarity(): void
    {
        Storage::fake('local');

        $response = $this->post('/submit-idea/submit', array_merge($this->completeProposalFields(), [
            'pitch' => UploadedFile::fake()->create('pitch.mp4', 100, 'video/mp4'),
        ]));

        $proposal = Proposal::with(['documents', 'pitch', 'latestAssessment'])->firstOrFail();
        $assessment = $proposal->latestAssessment;

        $response->assertRedirect(route('assessment-result'));
        $this->assertSame('submitted', $proposal->status);
        $this->assertCount(0, $proposal->documents);
        $this->assertSame('pitch.mp4', $proposal->pitch->original_filename);
        $this->assertNull($assessment->overall_score);
        $this->assertSame('qualitative-rag-v1', $assessment->assessment_version);
        $this->assertDatabaseCount('similarity_reports', 0);
    }

    public function test_pitch_transcription_and_english_translation_are_saved(): void
    {
        Storage::fake('local');
        $this->mock(PitchProcessor::class, function ($mock): void {
            $mock->shouldReceive('duration')->once()->andReturn(42);
            $mock->shouldReceive('transcribe')->once()->andReturn([
                'detected_language' => 'fil',
                'transcript' => 'Lokal na pagsusuri ng panukala.',
                'english_transcript' => 'Local proposal assessment.',
            ]);
        });

        $this->post('/submit-idea/submit', array_merge($this->completeProposalFields(), [
            'pitch' => UploadedFile::fake()->create('pitch.webm', 100, 'video/webm'),
        ]))->assertRedirect(route('assessment-result'));

        $pitch = Proposal::firstOrFail()->pitch;
        $this->assertSame(42, $pitch->duration_seconds);
        $this->assertSame('fil', $pitch->detected_language);
        $this->assertSame('Local proposal assessment.', $pitch->english_transcript);
    }

    public function test_final_submission_requires_a_pitch_but_not_a_document(): void
    {
        $this->postJson('/submit-idea/submit', $this->completeProposalFields())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pitch')
            ->assertJsonMissingValidationErrors('documents');

        $this->assertDatabaseCount('proposals', 0);
    }

    public function test_submission_rejects_a_video_when_duration_cannot_be_verified_before_storage(): void
    {
        Storage::fake('local');
        $this->mock(PitchProcessor::class, fn ($mock) => $mock->shouldReceive('duration')->once()->andReturnNull());

        $this->postJson('/submit-idea/submit', array_merge($this->completeProposalFields(), [
            'pitch' => UploadedFile::fake()->create('pitch.mp4', 100, 'video/mp4'),
        ]))->assertUnprocessable()->assertJsonValidationErrors('pitch');

        $this->assertDatabaseCount('proposals', 0);
        $this->assertDatabaseCount('proposal_pitches', 0);
    }

    public function test_submission_rejects_a_video_longer_than_three_minutes_before_storage(): void
    {
        Storage::fake('local');
        $this->mock(PitchProcessor::class, fn ($mock) => $mock->shouldReceive('duration')->once()->andReturn(181));

        $this->postJson('/submit-idea/submit', array_merge($this->completeProposalFields(), [
            'pitch' => UploadedFile::fake()->create('pitch.mov', 100, 'video/quicktime'),
        ]))->assertUnprocessable()->assertJsonValidationErrors('pitch');

        $this->assertDatabaseCount('proposals', 0);
        $this->assertDatabaseCount('proposal_pitches', 0);
    }

    /** @return array<string, mixed> */
    private function completeProposalFields(): array
    {
        return [
            'title' => 'Complete proposal',
            'problem' => 'Students need evidence-based project review.',
            'existing_solutions' => 'Manual review is slow.',
            'research_gaps' => 'Local manuscript comparison is missing.',
            'proposed_solution' => 'A semantic retrieval reviewer.',
            'objectives' => 'Retrieve, compare, assess, and explain related work.',
            'target_users' => 'Students and faculty',
            'technologies' => 'Laravel, local retrieval',
            'methodology' => 'Evaluate retrieval against a labelled manuscript set.',
            'expected_duration_weeks' => 16,
            'members' => [
                ['name' => 'Alex', 'role' => 'Developer', 'skills_text' => 'Laravel, Python'],
                ['name' => 'Sam', 'role' => 'Researcher', 'skills_text' => 'Research methods'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function qualitativeAssessment(): array
    {
        $criterion = ['status' => 'adequate', 'finding' => 'The proposal provides assessable detail.', 'evidence' => ['Written proposal evidence.'], 'source_ids' => []];

        return [
            'engine' => 'qualitative-rag-v1',
            'assessment_version' => 'qualitative-rag-v1',
            'overall_score' => null,
            'overall_recommendation' => 'conditionally_feasible',
            'decision' => 'conditionally_feasible',
            'criteria' => ['novelty' => $criterion, 'beyond_crud' => $criterion, 'duration' => $criterion, 'team_capacity' => $criterion],
            'strengths' => [], 'risks' => [], 'recommendations' => [],
            'research_sources' => ['online_academic' => [], 'local_manuscripts' => []],
            'retrieval_metadata' => ['warnings' => [], 'assessment_warnings' => [], 'similarity_review' => []],
        ];
    }
}
