<?php

namespace App\Services;

class AssessmentResearchRetriever
{
    private const TOP_ONLINE_SOURCES = 10;

    private const MAX_ONLINE_SOURCES = 100;

    public function __construct(
        private readonly OpenAlexClient $openAlex,
        private readonly LocalManuscriptRetriever $localManuscripts,
        private readonly ResearchResultRanker $ranker,
        private readonly AcademicResearchReranker $academicReranker,
    ) {}

    /**
     * @param  array<string, mixed>  $proposal
     * @return array{online_sources: array<int, array<string, mixed>>, online_other_sources: array<int, array<string, mixed>>, local_sources: array<int, array<string, mixed>>, metadata: array<string, mixed>}
     */
    public function retrieve(array $proposal): array
    {
        $assessmentFields = $this->assessmentFields($proposal);
        $queries = $this->queries($assessmentFields);
        $onlineWorks = [];
        $onlineMetadata = [];

        foreach ($queries as $query) {
            $response = $this->openAlex->search($query);
            $onlineWorks = [...$onlineWorks, ...$response['works']];
            $onlineMetadata[] = $response['metadata'];
        }

        $localResponse = $this->localManuscripts->search();
        // Retain a bounded, transparent candidate set while limiting the AI
        // comparison to the strongest matches.
        $prepared = $this->ranker->prepare($onlineWorks, $localResponse['sources'], $assessmentFields);
        $onlineSources = array_values(array_filter($prepared, fn (array $source): bool => $source['source_type'] === 'online_academic'));
        $localSources = array_values(array_filter($prepared, fn (array $source): bool => $source['source_type'] === 'local_manuscript'));
        $semanticRanking = $onlineSources === []
            ? ['sources' => [], 'warning' => null]
            : $this->academicReranker->rerank($onlineSources, $assessmentFields);
        $onlineSources = $semanticRanking['sources'];

        return [
            'online_sources' => array_slice($onlineSources, 0, self::TOP_ONLINE_SOURCES),
            'online_other_sources' => array_slice($onlineSources, self::TOP_ONLINE_SOURCES, self::MAX_ONLINE_SOURCES - self::TOP_ONLINE_SOURCES),
            'local_sources' => array_slice($localSources, 0, 3),
            'metadata' => [
                'queries' => $queries,
                'online' => $onlineMetadata,
                'local' => $localResponse['metadata'],
                'warnings' => array_values(array_filter([
                    ...array_merge(...array_map(fn (array $metadata): array => $metadata['warnings'] ?? [], $onlineMetadata)),
                    ...($localResponse['metadata']['warnings'] ?? []),
                    $semanticRanking['warning'],
                ])),
            ],
        ];
    }

    /** @param array<string, mixed> $proposal @return array<string, string> */
    private function assessmentFields(array $proposal): array
    {
        $allowed = ['title', 'problem', 'research_gaps', 'proposed_solution', 'technologies', 'methodology', 'target_users'];

        return collect($allowed)
            ->mapWithKeys(fn (string $field): array => [$field => trim((string) ($proposal[$field] ?? ''))])
            ->filter()
            ->all();
    }

    /** @param array<string, string> $fields @return array<int, string> */
    private function queries(array $fields): array
    {
        $terms = [];
        foreach (['technologies', 'methodology', 'proposed_solution', 'research_gaps', 'problem', 'target_users', 'title'] as $field) {
            preg_match_all('/[a-z0-9+#.-]{3,}/i', mb_strtolower($fields[$field] ?? ''), $matches);
            foreach ($matches[0] as $term) {
                if (! in_array($term, $this->stopWords(), true) && ! in_array($term, $terms, true)) {
                    $terms[] = $term;
                }
            }
        }

        return collect(array_chunk($terms, 4))
            ->take(4)
            ->map(fn (array $chunk): string => implode(' ', $chunk))
            ->filter()
            ->values()
            ->all();
    }

    /** @return array<int, string> */
    private function stopWords(): array
    {
        return ['about', 'and', 'are', 'for', 'from', 'into', 'our', 'that', 'the', 'this', 'using', 'with', 'will'];
    }
}
