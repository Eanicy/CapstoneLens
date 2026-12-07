<?php

namespace Tests\Feature;

use App\Models\Manuscript;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportManuscriptsCommandTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('framework/testing/manuscript-fixtures'));

        parent::tearDown();
    }

    public function test_imports_pdf_files_from_a_folder_into_private_storage(): void
    {
        Storage::fake('local');
        $sourceDirectory = $this->freshSourceDirectory();
        File::ensureDirectoryExists($sourceDirectory);
        File::put($sourceDirectory.DIRECTORY_SEPARATOR.'2608.22036v1.pdf', '%PDF-1.4 sample one');
        File::put($sourceDirectory.DIRECTORY_SEPARATOR.'notes.txt', 'ignore me');

        $this->artisan('manuscripts:import', ['path' => $sourceDirectory])
            ->assertSuccessful();

        $manuscript = Manuscript::firstOrFail();

        $this->assertSame('2608.22036v1', $manuscript->arxiv_id);
        $this->assertSame('arXiv 2608.22036v1', $manuscript->title);
        $this->assertSame('2608.22036v1.pdf', $manuscript->source_filename);
        Storage::disk('local')->assertExists($manuscript->file_path);
        $this->assertDatabaseCount('manuscripts', 1);
    }

    public function test_import_skips_previously_imported_pdf_checksums(): void
    {
        Storage::fake('local');
        $sourceDirectory = $this->freshSourceDirectory();
        File::ensureDirectoryExists($sourceDirectory);
        File::put($sourceDirectory.DIRECTORY_SEPARATOR.'2608.22081v1.pdf', '%PDF-1.4 repeatable');

        $this->artisan('manuscripts:import', ['path' => $sourceDirectory])
            ->assertSuccessful();
        $this->artisan('manuscripts:import', ['path' => $sourceDirectory])
            ->assertSuccessful();

        $this->assertDatabaseCount('manuscripts', 1);
    }

    public function test_import_skips_arxiv_version_duplicates_even_when_the_pdf_checksum_differs(): void
    {
        Storage::fake('local');
        $sourceDirectory = $this->freshSourceDirectory();
        File::put($sourceDirectory.DIRECTORY_SEPARATOR.'2608.22081v1.pdf', '%PDF-1.4 version one');
        File::put($sourceDirectory.DIRECTORY_SEPARATOR.'2608.22081v2.pdf', '%PDF-1.4 version two');

        $this->artisan('manuscripts:import', ['path' => $sourceDirectory])->assertSuccessful();

        $this->assertDatabaseCount('manuscripts', 1);
    }

    public function test_it_imports_arxiv_metadata_and_skips_non_computer_science_categories(): void
    {
        Storage::fake('local');
        $sourceDirectory = $this->freshSourceDirectory();
        File::put($sourceDirectory.DIRECTORY_SEPARATOR.'2609.12345v1.pdf', '%PDF-1.4 computer science');
        File::put($sourceDirectory.DIRECTORY_SEPARATOR.'2609.12346v1.pdf', '%PDF-1.4 cross-listed physics');
        File::put($sourceDirectory.DIRECTORY_SEPARATOR.'arxiv_metadata.json', json_encode([
            '2609.12345' => [
                'title' => 'A Computer Science Study',
                'authors' => ['Ada Researcher', 'Grace Researcher'],
                'published_year' => 2026,
                'abstract' => 'A real abstract for local research retrieval.',
                'primary_category' => 'cs.AI',
                'categories' => ['cs.AI', 'cs.LG'],
            ],
            '2609.12346' => [
                'title' => 'A Physics Study', 'authors' => ['Physicist'],
                'published_year' => 2026, 'abstract' => 'Physics abstract.',
                'primary_category' => 'cs.AI', 'categories' => ['cs.AI', 'physics.optics'],
            ],
        ], JSON_THROW_ON_ERROR));

        $this->artisan('manuscripts:import', ['path' => $sourceDirectory])
            ->expectsOutputToContain('Imported 1 manuscript(s); skipped 0 duplicate(s) and 1 non-CS paper(s).')
            ->assertSuccessful();

        $manuscript = Manuscript::firstOrFail();
        $this->assertSame('A Computer Science Study', $manuscript->title);
        $this->assertSame('Ada Researcher, Grace Researcher', $manuscript->authors);
        $this->assertSame('A real abstract for local research retrieval.', $manuscript->abstract);
        $this->assertSame(['cs.AI', 'cs.LG'], $manuscript->keywords);
        $this->assertSame('2609.12345v1', $manuscript->arxiv_id);
    }

    private function freshSourceDirectory(): string
    {
        $sourceDirectory = storage_path('framework/testing/manuscript-fixtures');

        File::deleteDirectory($sourceDirectory);
        File::ensureDirectoryExists($sourceDirectory);

        return $sourceDirectory;
    }
}
