<?php

namespace Tests\Feature;

use App\Models\Proposal;
use App\Models\Role;
use App\Models\SimilarityReport;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_guests_cannot_open_similarity_or_repository_routes(): void
    {
        $this->get(route('similarity-result'))->assertRedirect(route('login'));
        $this->get(route('repository.index'))->assertRedirect(route('login'));
    }

    public function test_student_cannot_view_or_export_another_students_similarity_report(): void
    {
        $owner = $this->student();
        $otherStudent = $this->student();
        $proposal = Proposal::create(['owner_id' => $owner->id, 'title' => 'Private proposal']);
        $report = SimilarityReport::create([
            'proposal_id' => $proposal->id,
            'score' => 55,
            'papers_analyzed' => 2,
            'matches' => [],
            'feature_matrix' => [],
        ]);

        $this->actingAs($otherStudent)
            ->get(route('similarity-result', ['report' => $report->id]))
            ->assertRedirect(route('assessment-result'));
        $this->actingAs($otherStudent)
            ->get(route('similarity-report.export', $report))
            ->assertForbidden();
    }

    public function test_proposal_documents_are_served_only_to_the_owner_or_assigned_reviewer(): void
    {
        Storage::fake('local');
        $owner = $this->student();
        $otherStudent = $this->student();
        $proposal = Proposal::create(['owner_id' => $owner->id, 'title' => 'Private document']);
        $document = $proposal->documents()->create([
            'disk' => 'local',
            'path' => 'proposals/'.$proposal->id.'/documents/private.pdf',
            'original_filename' => 'private.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 12,
        ]);
        Storage::disk('local')->put($document->path, UploadedFile::fake()->create('private.pdf', 12)->getContent());

        $this->actingAs($otherStudent)
            ->get(route('proposal.documents.show', [$proposal, $document]))
            ->assertForbidden();
        $this->actingAs($owner)
            ->get(route('proposal.documents.show', [$proposal, $document]))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    private function student(): User
    {
        $student = User::factory()->create();
        $student->roles()->attach(Role::query()->where('name', 'student')->firstOrFail());

        return $student;
    }
}
