<?php

namespace App\Services;

use App\Models\Manuscript;

class LocalManuscriptRetriever
{
    /**
     * @return array{sources: array<int, array<string, mixed>>, metadata: array<string, mixed>}
     */
    public function search(int $limit = 25, array $proposalFields = [], bool $retainCandidatesForModelComparison = false): array
    {
        $manuscripts = Manuscript::query()
            ->where('workflow_status', Manuscript::STATUS_PUBLISHED)
            ->get();

        $sources = $manuscripts->map(fn (Manuscript $manuscript): array => [
            'source_type' => 'local_manuscript',
            'provider' => 'capstonelens',
            'provider_id' => null,
            'local_manuscript_id' => $manuscript->id,
            'source_id' => 'local-manuscript:'.$manuscript->id,
            'title' => $manuscript->title,
            'authors' => $this->authors($manuscript->authors),
            'publication_year' => $manuscript->published_year,
            'venue' => null,
            'doi' => null,
            'url' => route('repository.show', $manuscript),
            'reader_url' => route('repository.viewer', $manuscript),
            'abstract_excerpt' => $this->excerpt($manuscript->abstract),
            'abstract_text' => (string) $manuscript->abstract,
            'keywords' => is_array($manuscript->keywords) ? array_values($manuscript->keywords) : [],
        ])->all();
        $ranker = new LexicalRanker;
        $hasQuery = $ranker->terms(implode(' ', $proposalFields)) !== [];
        $sources = $ranker->rank($sources, $proposalFields);
        if ($hasQuery && ! $retainCandidatesForModelComparison) {
            $sources = array_values(array_filter($sources, fn (array $source): bool => $source['lexical_relevance'] > 0));
        }
        $sources = array_slice($sources, 0, max(1, $limit));

        return [
            'sources' => $sources,
            'metadata' => [
                'provider' => 'capstonelens',
                'provider_status' => 'available',
                'candidate_count' => $manuscripts->count(),
                'returned_count' => count($sources),
                'retrieval_backend' => $retainCandidatesForModelComparison ? 'lexical-candidate-pool' : 'lexical',
                'warnings' => $manuscripts->isEmpty()
                    ? ['No published CapstoneLens manuscripts were available for comparison.']
                    : ($hasQuery && $sources === []
                        ? ['No published CapstoneLens manuscripts shared a lexical concept with this proposal.']
                        : []),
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
