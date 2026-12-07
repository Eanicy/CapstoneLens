<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Manuscript;
use App\Models\Role;
use App\Models\User;
use App\Services\SimilarityAnalyzer;
use App\Support\PdfPageRenderer;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinalManuscriptWorkflowTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config()->set('capstonelens.private_disk', 'local');
    }

    public function test_administrator_can_verify_check_and_publish_a_final_manuscript(): void
    {
        Storage::fake('local');
        $administrator = $this->userWithRole('administrator');

        $this->actingAs($administrator)
            ->post(route('repository.intake.store'), [
                'manuscript' => UploadedFile::fake()->create('capstone-final.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect();

        $manuscript = Manuscript::query()->sole();
        $this->assertSame(Manuscript::STATUS_METADATA_REVIEW, $manuscript->workflow_status);
        Storage::disk('local')->assertExists($manuscript->file_path);
        $this->get(route('repository.intake.show', $manuscript))
            ->assertOk()
            ->assertSee('Verify metadata')
            ->assertSee('Preview manuscript');

        $this->mock(PdfPageRenderer::class, function ($mock): void {
            $mock->shouldReceive('render')->once()->withArgs(fn (Manuscript $record, int $page): bool => $record->is($record) && $page === 1)->andReturn('manuscript-pages/1/page-1.png');
        });

        $this->put(route('repository.intake.metadata', $manuscript), [
            'title' => 'Private Campus Navigation Assistant',
            'authors' => 'Ella Lin, Kai Chen',
            'published_year' => 2026,
            'abstract' => 'A privacy-preserving assistant for helping students navigate campus services.',
            'keywords' => 'privacy, navigation, campus',
            'metadata_confirmed' => '1',
        ])->assertRedirect(route('repository.intake.show', Manuscript::query()->findOrFail($manuscript->id)));

        $manuscript->refresh();
        $this->assertSame(Manuscript::STATUS_SIMILARITY_REVIEW, $manuscript->workflow_status);
        $this->assertSame(['privacy', 'navigation', 'campus'], $manuscript->keywords);
        $metadataAudit = AuditLog::query()->where('event', 'manuscript.metadata_verified')->sole();
        $this->assertSame('Private Campus Navigation Assistant', $metadataAudit->metadata['metadata_snapshot']['title']);
        $this->get(route('repository.intake.show', $manuscript))
            ->assertOk()
            ->assertSee('Run similarity review');

        $this->mock(SimilarityAnalyzer::class, function ($mock): void {
            $mock->shouldReceive('analyze')->once()->andReturn([
                'score' => 17,
                'papers_analyzed' => 3,
                'matches' => [['title' => 'Related campus study', 'score' => 17]],
                'other_matches' => [['title' => 'Lower-ranked campus study', 'semantic_similarity' => 12]],
                'feature_matrix' => [],
            ]);
        });

        $this->post(route('repository.intake.similarity', $manuscript))
            ->assertRedirect(route('repository.intake.show', $manuscript));

        $manuscript->refresh();
        $this->assertSame(Manuscript::STATUS_AWAITING_DECISION, $manuscript->workflow_status);
        $this->get(route('repository.intake.show', $manuscript))
            ->assertOk()
            ->assertSee('Make publication decision')
            ->assertSee('Related campus study')
            ->assertSee('Top 10 local similarity matches')
            ->assertSee('Lower-ranked campus study');
        $this->assertDatabaseHas('manuscript_similarity_checks', [
            'manuscript_id' => $manuscript->id,
            'performed_by_id' => $administrator->id,
            'score' => 17,
        ]);

        $this->post(route('repository.intake.decision', $manuscript), ['decision' => 'accept'])
            ->assertRedirect(route('repository.show', $manuscript));

        $manuscript->refresh();
        $this->assertSame(Manuscript::STATUS_PUBLISHED, $manuscript->workflow_status);
        $this->assertNotNull($manuscript->decided_at);
        $this->assertDatabaseCount('audit_logs', 4);
        $this->assertDatabaseHas('audit_logs', ['event' => 'manuscript.published', 'auditable_id' => $manuscript->id]);

        $student = $this->userWithRole('student');
        $this->actingAs($student)
            ->get(route('repository.index', ['search' => 'Navigation']))
            ->assertOk()
            ->assertSee('Private Campus Navigation Assistant');
    }

    public function test_unpublished_manuscripts_are_private_and_rejection_requires_a_reason(): void
    {
        $administrator = $this->userWithRole('administrator');
        $manuscript = Manuscript::factory()->create([
            'workflow_status' => Manuscript::STATUS_AWAITING_DECISION,
            'submitted_by_id' => $administrator->id,
            'submitted_at' => now(),
        ]);
        $manuscript->similarityChecks()->create([
            'performed_by_id' => $administrator->id,
            'score' => 82,
            'papers_analyzed' => 1,
            'matches' => [],
            'checked_at' => now(),
        ]);

        $student = $this->userWithRole('student');
        $this->actingAs($student)
            ->get(route('repository.show', $manuscript))
            ->assertForbidden();
        $this->actingAs($student)
            ->get(route('repository.intake.index'))
            ->assertForbidden();

        $this->actingAs($administrator)
            ->post(route('repository.intake.decision', $manuscript), ['decision' => 'reject'])
            ->assertSessionHasErrors('rejection_reason');
        $this->post(route('repository.intake.decision', $manuscript), [
            'decision' => 'reject',
            'rejection_reason' => 'The review identified substantial overlap that needs revision before publication.',
        ])->assertRedirect(route('repository.intake.show', $manuscript));

        $this->assertDatabaseHas('manuscripts', [
            'id' => $manuscript->id,
            'workflow_status' => Manuscript::STATUS_REJECTED,
        ]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'manuscript.rejected', 'auditable_id' => $manuscript->id]);
    }

    public function test_metadata_verification_requires_a_preview_confirmation_and_renderable_pdf(): void
    {
        $administrator = $this->userWithRole('administrator');
        $manuscript = Manuscript::factory()->create([
            'workflow_status' => Manuscript::STATUS_METADATA_REVIEW,
            'submitted_by_id' => $administrator->id,
            'submitted_at' => now(),
        ]);

        $this->actingAs($administrator)
            ->put(route('repository.intake.metadata', $manuscript), $this->metadataPayload())
            ->assertSessionHasErrors('metadata_confirmed');

        $this->mock(PdfPageRenderer::class, function ($mock): void {
            $mock->shouldReceive('render')->once()->andThrow(new \RuntimeException('Invalid PDF'));
        });
        $this->put(route('repository.intake.metadata', $manuscript), $this->metadataPayload(['metadata_confirmed' => '1']))
            ->assertSessionHasErrors('manuscript');

        $this->assertSame(Manuscript::STATUS_METADATA_REVIEW, $manuscript->fresh()->workflow_status);
    }

    public function test_administrator_preview_returns_to_the_private_intake_review(): void
    {
        $administrator = $this->userWithRole('administrator');
        $manuscript = Manuscript::factory()->create([
            'workflow_status' => Manuscript::STATUS_METADATA_REVIEW,
            'submitted_by_id' => $administrator->id,
            'submitted_at' => now(),
        ]);
        $this->mock(PdfPageRenderer::class, function ($mock): void {
            $mock->shouldReceive('pageCount')->once()->andReturn(1);
        });

        $this->actingAs($administrator)
            ->get(route('repository.viewer', $manuscript))
            ->assertOk()
            ->assertSee('Back to intake review')
            ->assertSee(route('repository.intake.show', $manuscript), false);
    }

    public function test_empty_similarity_review_cannot_advance_or_support_acceptance(): void
    {
        Storage::fake('local');
        $administrator = $this->userWithRole('administrator');
        $manuscript = Manuscript::factory()->create([
            'workflow_status' => Manuscript::STATUS_SIMILARITY_REVIEW,
            'submitted_by_id' => $administrator->id,
            'submitted_at' => now(),
        ]);
        Storage::disk('local')->put($manuscript->file_path, 'private manuscript');
        $this->mock(SimilarityAnalyzer::class, function ($mock): void {
            $mock->shouldReceive('analyze')->once()->andReturn([
                'score' => 0,
                'papers_analyzed' => 0,
                'matches' => [],
                'feature_matrix' => [],
            ]);
        });

        $this->actingAs($administrator)
            ->post(route('repository.intake.similarity', $manuscript))
            ->assertSessionHasErrors('similarity');

        $this->assertSame(Manuscript::STATUS_SIMILARITY_REVIEW, $manuscript->fresh()->workflow_status);
        $this->assertDatabaseCount('manuscript_similarity_checks', 0);

        $manuscript->update(['workflow_status' => Manuscript::STATUS_AWAITING_DECISION]);
        $this->post(route('repository.intake.decision', $manuscript), ['decision' => 'accept'])
            ->assertSessionHasErrors('decision');
        $this->assertSame(Manuscript::STATUS_AWAITING_DECISION, $manuscript->fresh()->workflow_status);
    }

    private function metadataPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Verified manuscript',
            'authors' => 'Ella Lin',
            'published_year' => 2026,
            'abstract' => 'A verified final manuscript.',
            'keywords' => 'verification, repository',
        ], $overrides);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', $role)->firstOrFail());

        return $user;
    }
}
