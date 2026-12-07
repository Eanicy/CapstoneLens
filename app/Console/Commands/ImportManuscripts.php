<?php

namespace App\Console\Commands;

use App\Models\Manuscript;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SplFileInfo;

#[Signature('manuscripts:import {path? : Folder containing PDF files}')]
#[Description('Import local PDF papers into the manuscript repository')]
class ImportManuscripts extends Command
{
    public function handle(): int
    {
        $path = $this->argument('path') ?? base_path('../computer_science_pdfs');

        if (! is_string($path) || ! File::isDirectory($path)) {
            $this->error('PDF source folder was not found: '.$path);

            return self::FAILURE;
        }

        $imported = 0;
        $skipped = 0;
        $skippedCategory = 0;
        $arxivIds = Manuscript::query()->whereNotNull('arxiv_id')->pluck('arxiv_id')
            ->map(fn (string $id): string => $this->canonicalArxivId($id))->flip()->all();
        $checksums = Manuscript::query()->pluck('checksum')->flip()->all();
        $metadataPath = rtrim($path, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'arxiv_metadata.json';
        $metadata = is_file($metadataPath) ? json_decode((string) File::get($metadataPath), true) : [];
        $metadata = is_array($metadata) ? $metadata : [];
        $seenFiles = [];

        foreach (File::files($path) as $file) {
            if (Str::lower($file->getExtension()) !== 'pdf') {
                continue;
            }

            $checksum = hash_file('sha256', $file->getPathname());

            if ($checksum === false) {
                $this->warn('Could not checksum '.$file->getFilename().'; skipping.');

                continue;
            }

            if (Manuscript::where('checksum', $checksum)->exists()) {
                $skipped++;

                continue;
            }

            $filename = $file->getFilename();
            $arxivId = $this->arxivIdFromFile($file);
            $canonicalId = $this->canonicalArxivId($arxivId);

            if (isset($seenFiles[$canonicalId]) || isset($arxivIds[$canonicalId]) || isset($checksums[$checksum])) {
                $skipped++;

                continue;
            }

            $seenFiles[$canonicalId] = true;
            $paper = $metadata[$canonicalId] ?? null;
            if (is_array($paper) && ! $this->isComputerScienceOnly($paper)) {
                $skippedCategory++;

                continue;
            }

            $destination = 'manuscripts/'.$filename;

            Storage::disk('local')->makeDirectory('manuscripts');
            File::copy($file->getPathname(), Storage::disk('local')->path($destination));

            Manuscript::create([
                'title' => is_string($paper['title'] ?? null) && trim($paper['title']) !== ''
                    ? trim($paper['title']) : $this->titleFromFile($file),
                'slug' => $this->uniqueSlug($file),
                'arxiv_id' => $arxivId,
                'authors' => is_array($paper['authors'] ?? null) && $paper['authors'] !== []
                    ? implode(', ', $paper['authors']) : 'Imported Research Corpus',
                'published_year' => (int) ($paper['published_year'] ?? $this->publishedYearFromFile($file)),
                'abstract' => is_string($paper['abstract'] ?? null) && trim($paper['abstract']) !== ''
                    ? trim($paper['abstract']) : 'Imported PDF awaiting metadata enrichment.',
                'keywords' => is_array($paper['categories'] ?? null) && $paper['categories'] !== []
                    ? array_values($paper['categories']) : ['Computer Science', 'Imported PDF'],
                'source_filename' => $filename,
                'file_path' => $destination,
                'checksum' => $checksum,
                'file_size' => $file->getSize(),
                'imported_at' => now(),
            ]);

            $imported++;
            $arxivIds[$canonicalId] = true;
            $checksums[$checksum] = true;
        }

        $this->info("Imported {$imported} manuscript(s); skipped {$skipped} duplicate(s) and {$skippedCategory} non-CS paper(s).");

        return self::SUCCESS;
    }

    private function arxivIdFromFile(SplFileInfo $file): string
    {
        return pathinfo($file->getFilename(), PATHINFO_FILENAME);
    }

    private function canonicalArxivId(string $id): string
    {
        return preg_replace('/v\d+$/i', '', trim($id)) ?? trim($id);
    }

    /** @param array<string, mixed> $paper */
    private function isComputerScienceOnly(array $paper): bool
    {
        $primary = $paper['primary_category'] ?? null;
        $categories = $paper['categories'] ?? null;

        return is_string($primary) && str_starts_with($primary, 'cs.')
            && is_array($categories) && $categories !== []
            && collect($categories)->every(fn ($category): bool => is_string($category) && str_starts_with($category, 'cs.'));
    }

    private function titleFromFile(SplFileInfo $file): string
    {
        return 'arXiv '.$this->arxivIdFromFile($file);
    }

    private function publishedYearFromFile(SplFileInfo $file): int
    {
        $prefix = Str::substr($this->arxivIdFromFile($file), 0, 2);

        return 2000 + (int) $prefix;
    }

    private function uniqueSlug(SplFileInfo $file): string
    {
        $baseSlug = Str::slug($this->titleFromFile($file));
        $slug = $baseSlug;
        $suffix = 2;

        while (Manuscript::where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
