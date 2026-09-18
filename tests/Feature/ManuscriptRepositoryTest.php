<?php

namespace Tests\Feature;

use App\Models\Manuscript;
use App\Models\Role;
use App\Models\User;
use App\Support\PdfPageRenderer;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ManuscriptRepositoryTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->student = User::factory()->create([
            'name' => 'Repository Reader',
            'email' => 'reader@example.test',
        ]);
        $this->student->roles()->attach(Role::query()->where('name', 'student')->firstOrFail());
        $this->actingAs($this->student);
    }

    public function test_repository_lists_imported_manuscripts(): void
    {
        $this->withoutVite();
        Manuscript::factory()->create([
            'title' => 'arXiv 2608.22036v1',
            'arxiv_id' => '2608.22036v1',
            'source_filename' => '2608.22036v1.pdf',
        ]);

        $this->get('/repository')
            ->assertSee('Manuscript Repository')
            ->assertSee('arXiv 2608.22036v1')
            ->assertSee('2608.22036v1.pdf');
    }

    public function test_repository_searches_published_manuscript_metadata_and_keeps_unpublished_records_private(): void
    {
        $this->withoutVite();
        $published = Manuscript::factory()->create([
            'title' => 'Published campus navigation study',
            'authors' => 'Avery Researcher',
            'abstract' => 'A privacy-preserving wayfinding system for university campuses.',
            'keywords' => ['privacy', 'wayfinding'],
            'source_filename' => 'campus-navigation-final.pdf',
            'arxiv_id' => 'CAP-2026-041',
            'published_year' => 2026,
        ]);
        $pending = Manuscript::factory()->create([
            'title' => 'Pending privacy manuscript',
            'abstract' => 'A privacy-preserving wayfinding system awaiting review.',
            'keywords' => ['privacy', 'wayfinding'],
            'published_year' => 2026,
            'workflow_status' => Manuscript::STATUS_AWAITING_DECISION,
        ]);
        $rejected = Manuscript::factory()->create([
            'title' => 'Rejected privacy manuscript',
            'keywords' => ['privacy', 'wayfinding'],
            'published_year' => 2026,
            'workflow_status' => Manuscript::STATUS_REJECTED,
        ]);

        $this->get(route('repository.index', ['search' => 'privacy-preserving']))
            ->assertOk()
            ->assertSee($published->title)
            ->assertDontSee($pending->title)
            ->assertDontSee($rejected->title);

        $this->get(route('repository.index', ['keyword' => 'wayfinding']))
            ->assertOk()
            ->assertSee($published->title)
            ->assertDontSee($pending->title)
            ->assertDontSee($rejected->title);

        $this->get(route('repository.index', ['year' => 2026]))
            ->assertOk()
            ->assertSee($published->title)
            ->assertDontSee($pending->title)
            ->assertDontSee($rejected->title);
    }

    public function test_repository_searches_each_supported_metadata_field(): void
    {
        $this->withoutVite();
        $manuscript = Manuscript::factory()->create([
            'title' => 'Knowledge Graph Discovery',
            'authors' => 'Morgan Scholar',
            'abstract' => 'Ontology alignment helps researchers find related work.',
            'keywords' => ['semantic retrieval'],
            'source_filename' => 'knowledge-graph-thesis.pdf',
            'arxiv_id' => 'CAP-2025-019',
        ]);

        foreach (['Knowledge Graph', 'Morgan Scholar', 'Ontology alignment', 'semantic retrieval', 'knowledge-graph-thesis', 'CAP-2025-019'] as $search) {
            $this->get(route('repository.index', ['search' => $search]))
                ->assertOk()
                ->assertSee($manuscript->title);
        }
    }

    public function test_repository_detail_renders_imported_manuscript(): void
    {
        $this->withoutVite();
        $manuscript = Manuscript::factory()->create([
            'title' => 'arXiv 2608.22081v1',
            'slug' => 'arxiv-2608-22081v1',
            'arxiv_id' => '2608.22081v1',
            'source_filename' => '2608.22081v1.pdf',
        ]);

        $this->get(route('repository.show', $manuscript))
            ->assertSee('arXiv 2608.22081v1')
            ->assertSee('Reference ID: 2608.22081v1')
            ->assertSee('2608.22081v1.pdf')
            ->assertSee('Open Viewer')
            ->assertDontSee('Download PDF');
    }

    public function test_manuscript_pdf_download_route_is_not_available(): void
    {
        $manuscript = Manuscript::factory()->create([
            'source_filename' => '2608.22036v1.pdf',
            'file_path' => 'manuscripts/2608.22036v1.pdf',
        ]);

        $this->get("/repository/{$manuscript->slug}/download")
            ->assertNotFound();
    }

    public function test_manuscript_viewer_renders_without_exposing_pdf_controls(): void
    {
        $this->withoutVite();
        $manuscript = Manuscript::factory()->create([
            'slug' => 'arxiv-2608-22036v1',
            'source_filename' => '2608.22036v1.pdf',
            'file_path' => 'manuscripts/2608.22036v1.pdf',
        ]);

        $this->get(route('repository.viewer', $manuscript))
            ->assertOk()
            ->assertSee('PDF Viewer')
            ->assertSee('session-bound image preview')
            ->assertSee('data-protected-viewer', false)
            ->assertSee('/viewer/pages/1?', false)
            ->assertDontSee('Download PDF')
            ->assertDontSee('<iframe', false)
            ->assertDontSee('<object', false)
            ->assertDontSee('<embed', false);
    }

    public function test_manuscript_viewer_page_serves_a_session_bound_watermarked_preview(): void
    {
        Storage::fake('local');
        $manuscript = Manuscript::factory()->create([
            'source_filename' => '2608.22036v1.pdf',
            'file_path' => 'manuscripts/2608.22036v1.pdf',
        ]);
        Storage::disk('local')->put(
            "manuscript-pages/{$manuscript->id}/page-1.png",
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=')
        );

        $viewer = $this->get(route('repository.viewer', $manuscript))->assertOk();
        preg_match('/class="viewer-page-image"[^>]*src="([^"]+)"/s', $viewer->getContent(), $matches);
        $pageUrl = html_entity_decode($matches[1]);

        $response = $this->get($pageUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8')
            ->assertHeader('Content-Disposition', 'inline; filename="manuscript-page-preview.svg"')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; img-src data:; style-src 'unsafe-inline'")
            ->assertSee('Repository Reader')
            ->assertSee('reader@example.test');

        $cacheControl = $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);
        $this->assertStringContainsString('must-revalidate', $cacheControl);
        $this->assertStringNotContainsString('public', $cacheControl);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $this->student->id,
            'event' => 'manuscript.viewer_opened',
            'auditable_id' => $manuscript->id,
        ]);
        Storage::disk('public')->assertMissing("manuscript-pages/{$manuscript->id}/page-1.png");
        $this->get("/storage/manuscript-pages/{$manuscript->id}/page-1.png")->assertForbidden();
    }

    public function test_manuscript_viewer_rejects_expired_modified_and_other_user_page_urls(): void
    {
        $manuscript = Manuscript::factory()->create();
        $viewer = $this->get(route('repository.viewer', $manuscript))->assertOk();
        preg_match('/class="viewer-page-image"[^>]*src="([^"]+)"/s', $viewer->getContent(), $matches);
        $pageUrl = html_entity_decode($matches[1]);

        $this->get(str_replace('/pages/1?', '/pages/2?', $pageUrl))->assertForbidden();

        $expiredUrl = URL::temporarySignedRoute('repository.viewer.page', now()->subMinute(), [
            'manuscript' => $manuscript,
            'page' => 1,
            'viewer' => $this->student->id,
            'session' => hash_hmac('sha256', (string) $this->app['session']->get('manuscript_viewer_binding'), (string) config('app.key')),
        ]);
        $this->get($expiredUrl)->assertForbidden();

        $otherStudent = User::factory()->create();
        $otherStudent->roles()->attach(Role::query()->where('name', 'student')->firstOrFail());
        $this->actingAs($otherStudent)->get($pageUrl)->assertForbidden();
    }

    public function test_manuscript_viewer_renders_all_pages_in_one_scrollable_reader(): void
    {
        $this->withoutVite();
        $manuscript = Manuscript::factory()->create();
        $this->mock(PdfPageRenderer::class, function ($mock): void {
            $mock->shouldReceive('pageCount')->once()->andReturn(3);
        });

        $this->get(route('repository.viewer', $manuscript))
            ->assertOk()
            ->assertSee('3 pages')
            ->assertSee('/viewer/pages/1?', false)
            ->assertSee('/viewer/pages/2?', false)
            ->assertSee('/viewer/pages/3?', false)
            ->assertSee('contextmenu', false)
            ->assertSee("'dragstart'", false)
            ->assertSee("'selectstart'", false)
            ->assertSee("'copy'", false)
            ->assertSee("['c', 'p', 's', 'u']", false)
            ->assertSee('loading="lazy"', false);
    }
}
