<?php

namespace App\Services;

use App\Models\Manuscript;

class LocalManuscriptRetriever
{
    /**
     * @return array{sources: array<int, array<string, mixed>>, metadata: array<string, mixed>}
     */
    public function search(int $limit = 25): array
    {
        $manuscripts = Manuscript::query()
            ->where('workflow_status', Manuscript::STATUS_PUBLISHED)
            ->latest('imported_at')
            ->latest('id')
            ->limit(min(100, max(1, $limit)))
            ->get();

        return [
            'sources' => $manuscripts->map(fn (Manuscript $manuscript): array => [
                'source_type' => 'local_manuscript',
                'provider' => 'capstonelens',
                'provider_id' => null,
                'local_manuscript_id' => $manuscript->id,
                'title' => $manuscript->title,
                'authors' => $this->authors($manuscript->authors),
                'publication_year' => $manuscript->published_year,
                'venue' => null,
                'doi' => null,
                'url' => route('repository.show', $manuscript),
                'abstract_excerpt' => $this->excerpt($manuscript->abstract),
                'keywords' => is_array($manuscript->keywords) ? array_values($manuscript->keywords) : [],
            ])->all(),
            'metadata' => [
                'provider' => 'capstonelens',
                'provider_status' => 'available',
                'candidate_count' => $manuscripts->count(),
                'warnings' => $manuscripts->isEmpty()
                    ? ['No published CapstoneLens manuscripts were available for comparison.']
                    : [],
            ],
        ];
    }

    /** @return array<int, string> */
    private function authors(?string $authors): array
    {
        return collect(preg_split('/\s*,\s*/', (string) $authors) ?: [])
            ->map(fn (string $author): string => trim($author))
            ->filter()
            ->values()
            ->all();
    }

    private function excerpt(?string $text): string
    {
        $normalized = preg_replace('/\s+/', ' ', trim((string) $text)) ?: '';

        return mb_strimwidth($normalized, 0, 600, '…');
    }
}
