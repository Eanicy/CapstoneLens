<?php

namespace Tests\Feature;

use App\Models\Proposal;
use App\Models\Role;
use App\Models\User;
use App\Services\AssessmentAnalyzer;
use App\Services\PitchProcessor;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrivateFileStorageTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_new_proposal_pitch_uses_the_configured_private_disk(): void
    {
        Storage::fake('private-proposals');
        config(['capstonelens.private_disk' => 'private-proposals']);
        $student = User::factory()->create();
        $student->roles()->attach(Role::query()->where('name', 'student')->value('id'));

        $this->mock(PitchProcessor::class, function ($mock): void {
            $mock->shouldReceive('duration')->once()->andReturn(30);
            $mock->shouldReceive('transcribe')->once()->andReturnNull();
        });
        $this->mock(AssessmentAnalyzer::class, fn ($mock) => $mock->shouldReceive('assess')->once()->andReturn($this->qualitativeAssessment()));

        $this->actingAs($student)->post(route('proposal.submit'), [
            'title' => 'Private storage proof',
            'problem' => 'Students need research evidence.',
            'existing_solutions' => 'Manual review is slow.',
            'research_gaps' => 'Local comparison is missing.',
            'proposed_solution' => 'Retrieve related research.',
            'objectives' => 'Retrieve and compare sources.',
            'target_users' => 'Students',
            'technologies' => 'Laravel',
            'methodology' => 'Evaluate retrieval.',
            'expected_duration_weeks' => 16,
            'members' => [['name' => 'Alex', 'role' => 'Developer', 'skills_text' => 'Laravel']],
            'pitch' => UploadedFile::fake()->create('pitch.mp4', 20, 'video/mp4'),
        ])->assertRedirect(route('assessment-result'));

        $pitch = Proposal::firstOrFail()->pitch;

        $this->assertSame('private-proposals', $pitch->disk);
        Storage::disk('private-proposals')->assertExists($pitch->path);
        $this->assertFalse(Storage::disk('local')->exists($pitch->path));
    }

    public function test_staging_cleanup_is_a_dry_run_until_force_is_provided(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('similarity-uploads/expired.pdf', 'staged');

        $this->artisan('files:purge-stale-uploads', ['--hours' => 0])
            ->assertSuccessful();
        Storage::disk('local')->assertExists('similarity-uploads/expired.pdf');

        $this->artisan('files:purge-stale-uploads', ['--hours' => 0, '--force' => true])
            ->assertSuccessful();
        Storage::disk('local')->assertMissing('similarity-uploads/expired.pdf');
    }

    /** @return array<string, mixed> */
    private function qualitativeAssessment(): array
    {
        $criterion = ['status' => 'adequate', 'finding' => 'Assessable.', 'evidence' => [], 'source_ids' => []];

        return [
            'engine' => 'qualitative-rag-v1',
            'assessment_version' => 'qualitative-rag-v1',
            'overall_score' => null,
            'overall_recommendation' => 'conditionally_feasible',
            'decision' => 'conditionally_feasible',
            'criteria' => ['novelty' => $criterion, 'beyond_crud' => $criterion, 'duration' => $criterion, 'team_capacity' => $criterion],
            'strengths' => [],
            'risks' => [],
            'recommendations' => [],
            'research_sources' => ['online_academic' => [], 'local_manuscripts' => []],
            'retrieval_metadata' => ['warnings' => [], 'assessment_warnings' => [], 'similarity_review' => []],
        ];
    }
}
