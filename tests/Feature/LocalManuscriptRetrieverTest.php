<?php

namespace Tests\Feature;

use App\Models\Manuscript;
use App\Services\LocalManuscriptRetriever;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class LocalManuscriptRetrieverTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_it_retrieves_only_published_local_manuscripts(): void
    {
        $published = Manuscript::factory()->create([
            'title' => 'Published evidence source',
            'workflow_status' => Manuscript::STATUS_PUBLISHED,
        ]);
        Manuscript::factory()->create([
            'title' => 'Unpublished draft source',
            'workflow_status' => Manuscript::STATUS_AWAITING_DECISION,
        ]);

        $result = app(LocalManuscriptRetriever::class)->search();

        $this->assertSame('available', $result['metadata']['provider_status']);
        $this->assertSame([$published->id], array_column($result['sources'], 'local_manuscript_id'));
        $this->assertSame('local_manuscript', $result['sources'][0]['source_type']);
        $this->assertArrayNotHasKey('score', $result['sources'][0]);
    }

    public function test_it_ranks_every_published_record_before_applying_the_limit(): void
    {
        $related = Manuscript::factory()->create([
            'title' => 'Privacy-preserving campus wayfinding',
            'abstract' => 'A navigation service protects student privacy on campus.',
            'workflow_status' => Manuscript::STATUS_PUBLISHED,
            'imported_at' => now()->subYear(),
        ]);
        Manuscript::factory()->create([
            'title' => 'Recent agriculture sensor study',
            'abstract' => 'Sensors measure soil moisture for farms.',
            'workflow_status' => Manuscript::STATUS_PUBLISHED,
            'imported_at' => now(),
        ]);

        $result = app(LocalManuscriptRetriever::class)->search(1, [
            'title' => 'Private campus navigation for students',
        ]);

        $this->assertSame([$related->id], array_column($result['sources'], 'local_manuscript_id'));
        $this->assertSame('lexical', $result['metadata']['retrieval_backend']);
        $this->assertSame(2, $result['metadata']['candidate_count']);
    }

    public function test_it_does_not_return_zero_overlap_records_as_matches(): void
    {
        Manuscript::factory()->create([
            'title' => 'Agriculture sensor study',
            'abstract' => 'Soil sensors monitor crop moisture.',
            'workflow_status' => Manuscript::STATUS_PUBLISHED,
        ]);

        $result = app(LocalManuscriptRetriever::class)->search(25, [
            'title' => 'Quasar lattice campus wayfinding',
        ]);

        $this->assertSame([], $result['sources']);
        $this->assertContains('No published CapstoneLens manuscripts shared a lexical concept with this proposal.', $result['metadata']['warnings']);
    }
}
