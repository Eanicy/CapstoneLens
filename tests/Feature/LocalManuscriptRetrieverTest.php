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
}
