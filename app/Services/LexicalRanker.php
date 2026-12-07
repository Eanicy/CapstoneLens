<?php

namespace App\Services;

class LexicalRanker
{
    /** @return array<int, string> */
    public function terms(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+(?:(?:[+#]+)|(?:[.\/-][\p{L}\p{N}]+))*/u', mb_strtolower($text), $matches);

        return array_values(array_filter($matches[0], fn (string $term): bool => mb_strlen($term) >= 2 && ! in_array($term, $this->stopWords(), true)));
    }

    /**
     * @param  array<int, array<string, mixed>>  $sources
     * @param  array<string, string>  $proposalFields
     * @return array<int, array<string, mixed>>
     */
    public function rank(array $sources, array $proposalFields): array
    {
        if ($sources === []) {
            return [];
        }

        $query = $this->terms(implode(' ', $proposalFields));
        $documents = array_map(fn (array $source): array => $this->document($source), $sources);
        $count = count($documents);
        $averageLengths = [];
        $frequencies = [];
        foreach (['title', 'abstract', 'keywords'] as $field) {
            $averageLengths[$field] = array_sum(array_map(fn (array $document): int => count($document[$field]), $documents)) / max(1, $count);
            $frequencies[$field] = [];
            foreach ($documents as $document) {
                foreach (array_unique($document[$field]) as $term) {
                    $frequencies[$field][$term] = ($frequencies[$field][$term] ?? 0) + 1;
                }
            }
        }

        foreach ($sources as $index => &$source) {
            $score = 0.0;
            foreach (['title' => 3.0, 'abstract' => 1.0, 'keywords' => 2.0] as $field => $weight) {
                $tokens = $documents[$index][$field];
                $termCounts = array_count_values($tokens);
                foreach (array_unique($query) as $term) {
                    if (! isset($termCounts[$term])) {
                        continue;
                    }
                    $documentFrequency = $frequencies[$field][$term] ?? 0;
                    $idf = log(1 + (($count - $documentFrequency + 0.5) / ($documentFrequency + 0.5)));
                    $normalizer = $termCounts[$term] + 1.2 * (1 - 0.75 + 0.75 * count($tokens) / max(1.0, $averageLengths[$field]));
                    $score += $weight * $idf * (($termCounts[$term] * 2.2) / $normalizer);
                }
            }
            $source['lexical_relevance'] = round($score, 6);
            $source['shared_concepts'] = array_values(array_slice(array_unique(array_intersect($query, $documents[$index]['all'])), 0, 8));
        }
        unset($source);

        usort($sources, fn (array $left, array $right): int => ($right['lexical_relevance'] <=> $left['lexical_relevance']) ?: strcmp((string) ($left['source_id'] ?? $left['local_manuscript_id'] ?? ''), (string) ($right['source_id'] ?? $right['local_manuscript_id'] ?? '')));

        return $sources;
    }

    /** @return array{title: array<int, string>, abstract: array<int, string>, keywords: array<int, string>, all: array<int, string>} */
    private function document(array $source): array
    {
        $title = $this->terms((string) ($source['title'] ?? ''));
        $abstract = $this->terms((string) ($source['abstract_text'] ?? $source['abstract_excerpt'] ?? ''));
        $keywords = $this->terms(implode(' ', is_array($source['keywords'] ?? null) ? $source['keywords'] : []));

        return compact('title', 'abstract', 'keywords') + ['all' => array_merge($title, $abstract, $keywords)];
    }

    /** @return array<int, string> */
    private function stopWords(): array
    {
        return ['about', 'and', 'are', 'for', 'from', 'into', 'our', 'that', 'the', 'this', 'using', 'with', 'will'];
    }
}
