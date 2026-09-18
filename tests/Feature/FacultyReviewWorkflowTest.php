<?php

namespace Tests\Feature;

use App\Models\Proposal;
use App\Models\ProposalReview;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class FacultyReviewWorkflowTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $administrator;

    private User $faculty;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->administrator = $this->userWithRole('administrator');
        $this->faculty = $this->userWithRole('faculty');
        $this->student = $this->userWithRole('student');
    }

    public function test_only_administrators_can_assign_a_faculty_member(): void
    {
        $proposal = Proposal::create([
            'owner_id' => $this->student->id,
            'title' => 'Submitted proposal',
            'status' => Proposal::STATUS_SUBMITTED,
        ]);

        $this->actingAs($this->student)
            ->post(route('admin.reviewer-assignments.store', $proposal), ['reviewer_id' => $this->faculty->id])
            ->assertForbidden();

        $this->actingAs($this->administrator)
            ->post(route('admin.reviewer-assignments.store', $proposal), ['reviewer_id' => $this->faculty->id])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('proposal_review_assignments', [
            'proposal_id' => $proposal->id,
            'reviewer_id' => $this->faculty->id,
            'status' => 'assigned',
            'review_round' => 1,
        ]);
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'status' => Proposal::STATUS_UNDER_REVIEW]);
    }

    public function test_assigned_faculty_member_can_submit_a_revision_request(): void
    {
        $proposal = $this->assignedProposal();

        $this->actingAs($this->faculty)
            ->post(route('faculty.reviews.store', $proposal), [
                'decision' => ProposalReview::DECISION_REVISION_REQUESTED,
                'comments' => 'Please clarify the data collection plan and explain how evaluation results will be validated.',
            ])
            ->assertRedirect(route('faculty.reviews.index'));

        $this->assertDatabaseHas('proposal_reviews', [
            'proposal_id' => $proposal->id,
            'reviewer_id' => $this->faculty->id,
            'decision' => ProposalReview::DECISION_REVISION_REQUESTED,
        ]);
        $this->assertDatabaseHas('proposal_review_assignments', [
            'proposal_id' => $proposal->id,
            'reviewer_id' => $this->faculty->id,
            'status' => 'completed',
        ]);
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'status' => Proposal::STATUS_REVISION_REQUESTED]);
    }

    public function test_unassigned_faculty_cannot_view_or_review_a_proposal(): void
    {
        $proposal = $this->assignedProposal();
        $unassignedFaculty = $this->userWithRole('faculty');

        $this->actingAs($unassignedFaculty)
            ->get(route('faculty.reviews.show', $proposal))
            ->assertForbidden();

        $this->actingAs($unassignedFaculty)
            ->post(route('faculty.reviews.store', $proposal), [
                'decision' => ProposalReview::DECISION_APPROVED,
                'comments' => 'This should not be accepted because the faculty member was never assigned.',
            ])
            ->assertForbidden();
    }

    private function assignedProposal(): Proposal
    {
        $proposal = Proposal::create([
            'owner_id' => $this->student->id,
            'title' => 'Faculty workflow proposal',
            'status' => Proposal::STATUS_SUBMITTED,
        ]);

        $this->actingAs($this->administrator)
            ->post(route('admin.reviewer-assignments.store', $proposal), ['reviewer_id' => $this->faculty->id]);

        return $proposal->fresh();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', $role)->firstOrFail());

        return $user;
    }
}
