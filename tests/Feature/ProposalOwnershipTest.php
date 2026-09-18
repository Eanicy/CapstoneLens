<?php

namespace Tests\Feature;

use App\Models\Proposal;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ProposalOwnershipTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_authenticated_student_owns_a_saved_draft(): void
    {
        $student = $this->student();

        $this->actingAs($student)
            ->post(route('proposal.draft'), ['title' => 'Owned draft'])
            ->assertRedirect(route('submit-idea'));

        $this->assertDatabaseHas('proposals', [
            'title' => 'Owned draft',
            'owner_id' => $student->id,
            'status' => Proposal::STATUS_DRAFT,
        ]);
    }

    public function test_a_student_cannot_edit_another_students_active_proposal(): void
    {
        $owner = $this->student();
        $otherStudent = $this->student();
        $proposal = Proposal::create([
            'owner_id' => $owner->id,
            'title' => 'Owner draft',
            'status' => Proposal::STATUS_DRAFT,
        ]);

        $this->actingAs($otherStudent)
            ->withSession(['active_proposal_id' => $proposal->id])
            ->post(route('proposal.draft'), ['title' => 'Attempted replacement'])
            ->assertRedirect(route('submit-idea'));

        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'title' => 'Owner draft']);
        $this->assertDatabaseHas('proposals', [
            'title' => 'Attempted replacement',
            'owner_id' => $otherStudent->id,
        ]);
    }

    public function test_submitted_proposals_cannot_be_returned_to_draft(): void
    {
        $student = $this->student();
        $proposal = Proposal::create([
            'owner_id' => $student->id,
            'title' => 'Submitted proposal',
            'status' => Proposal::STATUS_SUBMITTED,
        ]);

        $this->actingAs($student)
            ->withSession(['active_proposal_id' => $proposal->id])
            ->from(route('submit-idea'))
            ->post(route('proposal.draft'), ['title' => 'Changed after submit'])
            ->assertRedirect(route('submit-idea'))
            ->assertSessionHasErrors('proposal');

        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'title' => 'Submitted proposal']);
    }

    public function test_a_student_cannot_view_another_students_assessment(): void
    {
        $owner = $this->student();
        $otherStudent = $this->student();
        $proposal = Proposal::create([
            'owner_id' => $owner->id,
            'title' => 'Private assessment proposal',
        ]);
        $assessment = $proposal->assessments()->create([
            'engine' => 'rubric-v1',
            'overall_score' => 70,
            'decision' => 'needs_refinement',
            'criteria' => [],
            'strengths' => [],
            'risks' => [],
            'recommendations' => [],
        ]);

        $this->actingAs($otherStudent)
            ->get(route('assessment-result', ['assessment' => $assessment->id]))
            ->assertForbidden();
    }

    public function test_lifecycle_allows_only_defined_transitions(): void
    {
        $proposal = new Proposal(['status' => Proposal::STATUS_DRAFT]);

        $this->assertTrue($proposal->canTransitionTo(Proposal::STATUS_SUBMITTED));
        $this->assertFalse($proposal->canTransitionTo(Proposal::STATUS_APPROVED));
    }

    private function student(): User
    {
        $student = User::factory()->create();
        $student->roles()->attach(Role::query()->where('name', 'student')->firstOrFail());

        return $student;
    }
}
