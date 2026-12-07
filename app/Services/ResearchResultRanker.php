<?php

namespace App\Services;

class ResearchResultRanker
{
    /**
     * @param  array<int, array<string, mixed>>  $onlineWorks
     * @param  array<int, array<string, mixed>>  $localSources
     * @param  array<string, mixed>  $proposalFields
     * @return array<int, array<string, mixed>>
     */
    public function prepare(array $onlineWorks, array $localSources, array $proposalFields, ?int $limit = null, bool $retainCandidatesForModelComparison = false): array
    {
        $sources = [
            ...array_map(fn (array $source): array => $this->normalizeLocal($source), $localSources),
            ...array_map(fn (array $work): array => $this->normalizeOnline($work), $onlineWorks),
        ];
        $sources = $this->deduplicate($sources);
        $ranker = new LexicalRanker;
        $hasQuery = $ranker->terms(implode(' ', $proposalFields)) !== [];
        $sources = $ranker->rank($sources, $proposalFields);
        if ($hasQuery) {
            // OpenAlex's semantic endpoint can return meaningfully related work
            // without sharing literal terms. Keep those provider-ranked sources;
            // lexical filtering remains appropriate for the local corpus only.
            $sources = array_values(array_filter($sources, fn (array $source): bool => ($source['source_type'] === 'online_academic'
                && is_numeric($source['openalex_semantic_score'] ?? null))
                || $source['lexical_relevance'] > 0
                || ($retainCandidatesForModelComparison && $source['source_type'] === 'local_manuscript')));
        }
        foreach ($sources as &$source) {
            $sourceTerms = $this->terms(implode(' ', [$source['title'], $source['abstract_excerpt']]));
            $sharedConcepts = $source['shared_concepts'];
            $source['matched_proposal_fields'] = $this->matchedFields($proposalFields, $sourceTerms);
            $source['shared_concepts'] = array_slice($sharedConcepts, 0, 8);
            $source['similarity_level'] = $this->relationship(count($sharedConcepts));
            $source['similarities'] = $sharedConcepts === []
                ? ['No material shared technical concept was identified in the available excerpts.']
                : ['Shared technical concepts: '.implode(', ', array_slice($sharedConcepts, 0, 5)).'.'];
            $source['differences'] = ['Contribution and implementation differences require qualitative assessment.'];
            $source['relevance_reason'] = $sharedConcepts === []
                ? 'Included for cautious comparison based on the available metadata.'
                : 'Included because its available metadata overlaps with proposal concepts.';
            $source['_rank'] = $source['source_type'] === 'online_academic' && is_numeric($source['openalex_semantic_score'] ?? null)
                ? (float) $source['openalex_semantic_score']
                : $source['lexical_relevance'];
        }
        unset($source);

        usort($sources, fn (array $left, array $right): int => ($right['_rank'] <=> $left['_rank'])
            ?: strnatcmp((string) $left['source_id'], (string) $right['source_id']));

        $ranked = array_map(function (array $source): array {
            unset($source['_rank']);

            return $source;
        }, $sources);

        return $limit === null
            ? $ranked
            : array_slice($ranked, 0, max(1, $limit));
    }

    /** @param array<string, mixed> $work */
    private function normalizeOnline(array $work): array
    {
        $providerId = (string) ($work['id'] ?? '');
        $providerId = basename(rtrim($providerId, '/'));
        $doi = $this->doi($work['doi'] ?? null);
        $url = $doi ? 'https://doi.org/'.$doi : $this->safeOnlineUrl($work['landing_page_url'] ?? null, $providerId);
        $pdfUrl = $this->safePdfUrl(data_get($work, 'best_oa_location.pdf_url'));
        $abstract = $this->rebuildAbstract($work['abstract_inverted_index'] ?? []);

        return $this->baseSource([
            'source_type' => 'online_academic',
            'provider' => 'openalex',
            'provider_id' => $providerId,
            'local_manuscript_id' => null,
            'source_id' => 'openalex:'.$providerId,
            'title' => (string) ($work['title'] ?? 'Untitled OpenAlex work'),
            'authors' => $this->onlineAuthors($work['authorships'] ?? []),
            'publication_year' => $work['publication_year'] ?? null,
            'venue' => data_get($work, 'primary_location.source.display_name'),
            'doi' => $doi,
            'url' => $url,
            'reader_url' => $pdfUrl ?? $url,
            'abstract_text' => $abstract,
            'abstract_excerpt' => $this->excerpt($abstract),
            'openalex_semantic_score' => is_numeric($work['relevance_score'] ?? null) ? (float) $work['relevance_score'] : null,
        ]);
    }

    /** @param array<string, mixed> $source */
    private function normalizeLocal(array $source): array
    {
        $id = (int) ($source['local_manuscript_id'] ?? 0);

        return $this->baseSource([
            'source_type' => 'local_manuscript',
            'provider' => 'capstonelens',
            'provider_id' => null,
            'local_manuscript_id' => $id,
            'source_id' => 'local-manuscript:'.$id,
            'title' => (string) ($source['title'] ?? 'Untitled CapstoneLens manuscript'),
            'authors' => is_array($source['authors'] ?? null) ? array_values($source['authors']) : [],
            'publication_year' => $source['publication_year'] ?? null,
            'venue' => $source['venue'] ?? null,
            'doi' => $this->doi($source['doi'] ?? null),
            'url' => $this->safeLocalUrl($source['url'] ?? null),
            'reader_url' => $this->safeLocalUrl($source['reader_url'] ?? null),
            'abstract_excerpt' => $this->excerpt((string) ($source['abstract_excerpt'] ?? '')),
            'abstract_text' => (string) ($source['abstract_text'] ?? $source['abstract_excerpt'] ?? ''),
        ]);
    }

    /** @param array<string, mixed> $source @return array<string, mixed> */
    private function baseSource(array $source): array
    {
        return $source + [
            'matched_proposal_fields' => [],
            'shared_concepts' => [],
            'similarity_level' => 'insufficient_evidence',
            'similarities' => [],
            'differences' => [],
            'relevance_reason' => null,
        ];
    }

    /** @param array<int, array<string, mixed>> $sources @return array<int, array<string, mixed>> */
    private function deduplicate(array $sources): array
    {
        $deduplicated = [];
        $keys = [];
        foreach ($sources as $source) {
            $matches = array_filter([
                filled($source['doi']) ? 'doi:'.$source['doi'] : null,
                filled($source['provider_id']) ? 'provider:'.$source['provider_id'] : null,
                filled($source['local_manuscript_id']) ? 'local:'.$source['local_manuscript_id'] : null,
                'title-year:'.$this->titleKey($source['title'], $source['publication_year']),
            ]);
            $existingIndex = null;
            foreach ($matches as $key) {
                if (isset($keys[$key])) {
                    $existingIndex = $keys[$key];
                    break;
                }
            }
            if ($existingIndex === null) {
                $deduplicated[] = $source;
                $existingIndex = array_key_last($deduplicated);
            } elseif ($source['source_type'] === 'local_manuscript') {
                $deduplicated[$existingIndex] = $this->mergeMissing($source, $deduplicated[$existingIndex]);
            } else {
                $deduplicated[$existingIndex] = $this->mergeMissing($deduplicated[$existingIndex], $source);
            }
            foreach ($matches as $key) {
                $keys[$key] = $existingIndex;
            }
        }

        return array_values($deduplicated);
    }

    /** @param array<string, mixed> $preferred @param array<string, mixed> $supplement @return array<string, mixed> */
    private function mergeMissing(array $preferred, array $supplement): array
    {
        foreach ($supplement as $key => $value) {
            if (($preferred[$key] ?? null) === null || $preferred[$key] === '' || $preferred[$key] === []) {
                $preferred[$key] = $value;
            }
        }

        return $preferred;
    }

    /** @param array<string, mixed> $proposalFields @param array<int, string> $sourceTerms @return array<int, string> */
    private function matchedFields(array $proposalFields, array $sourceTerms): array
    {
        return collect($proposalFields)
            ->filter(fn ($value): bool => is_scalar($value))
            ->filter(fn ($value): bool => array_intersect($this->terms((string) $value), $sourceTerms) !== [])
            ->keys()
            ->values()
            ->all();
    }

    /** @return array<int, string> */
    private function onlineAuthors(mixed $authorships): array
    {
        return collect(is_array($authorships) ? $authorships : [])
            ->map(fn (array $authorship): ?string => data_get($authorship, 'author.display_name'))
            ->filter()
            ->values()
            ->all();
    }

    private function rebuildAbstract(mixed $invertedIndex): string
    {
        if (! is_array($invertedIndex)) {
            return '';
        }
        $words = [];
        foreach ($invertedIndex as $word => $positions) {
            foreach ((array) $positions as $position) {
                $words[(int) $position] = $word;
            }
        }
        ksort($words);

        return implode(' ', $words);
    }

    /** @return array<int, string> */
    private function terms(string $text): array
    {
        preg_match_all('/[a-z0-9]{3,}/i', mb_strtolower($text), $matches);
        $stopWords = ['and', 'are', 'for', 'from', 'into', 'that', 'the', 'this', 'with', 'using', 'your'];

        return array_values(array_unique(array_diff($matches[0], $stopWords)));
    }

    private function relationship(int $sharedConceptCount): string
    {
        return match (true) {
            $sharedConceptCount >= 4 => 'closely_related',
            $sharedConceptCount >= 2 => 'related',
            $sharedConceptCount >= 1 => 'loosely_related',
            default => 'no_material_overlap_identified',
        };
    }

    private function doi(mixed $doi): ?string
    {
        $doi = preg_replace('#^https?://(?:dx\.)?doi\.org/#i', '', trim((string) $doi));

        return is_string($doi) && preg_match('/^10\.\d{4,9}\/.+$/i', $doi) === 1 ? strtolower($doi) : null;
    }

    private function safeOnlineUrl(mixed $url, string $providerId): ?string
    {
        $url = filter_var($url, FILTER_VALIDATE_URL);

        return is_string($url) && str_starts_with($url, 'https://') && str_ends_with(parse_url($url, PHP_URL_HOST) ?: '', 'openalex.org')
            ? $url
            : ($providerId !== '' ? 'https://openalex.org/'.$providerId : null);
    }

    private function safeLocalUrl(mixed $url): ?string
    {
        $url = filter_var($url, FILTER_VALIDATE_URL);

        return is_string($url) && str_starts_with($url, 'http') ? $url : null;
    }

    private function safePdfUrl(mixed $url): ?string
    {
        $url = filter_var($url, FILTER_VALIDATE_URL);

        return is_string($url) && str_starts_with($url, 'https://') ? $url : null;
    }

    private function excerpt(string $text): string
    {
        return mb_strimwidth(preg_replace('/\s+/', ' ', trim($text)) ?: '', 0, 600, '…');
    }

    private function titleKey(string $title, mixed $year): string
    {
        return preg_replace('/[^a-z0-9]+/', '', mb_strtolower($title)).':'.(string) $year;
    }
}
