<?php

namespace App\Services;

class AssessmentResearchRetriever
{
    private const TOP_ONLINE_SOURCES = 10;

    // Each model evaluates the same bounded candidate set. Keep this small
    // enough for predictable assessment latency and result storage.
    private const MAX_ONLINE_SOURCES = 50;

    private const TOP_LOCAL_SOURCES = 10;

    private const MAX_LOCAL_SOURCES = 50;

    public function __construct(
        private readonly OpenAlexClient $openAlex,
        private readonly LocalManuscriptRetriever $localManuscripts,
        private readonly ResearchResultRanker $ranker,
        private readonly ResearchSimilarityComparator $similarityComparator,
    ) {}

    /**
     * @param  array<string, mixed>  $proposal
     * @return array{online_sources: array<int, array<string, mixed>>, online_other_sources: array<int, array<string, mixed>>, local_sources: array<int, array<string, mixed>>, local_other_sources: array<int, array<string, mixed>>, metadata: array<string, mixed>}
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

        $localResponse = $this->localManuscripts->search(self::MAX_LOCAL_SOURCES, $assessmentFields, true);
        // OpenAlex supplies the candidate pool semantically; local candidates are
        // prepared consistently before both similarity models score the exact
        // same source text.
        $prepared = $this->ranker->prepare($onlineWorks, $localResponse['sources'], $assessmentFields, null, true);
        $onlineSources = array_values(array_filter($prepared, fn (array $source): bool => $source['source_type'] === 'online_academic'));
        $localSources = array_values(array_filter($prepared, fn (array $source): bool => $source['source_type'] === 'local_manuscript'));
        $modelComparison = $onlineSources === []
            ? ['sources' => [], 'warning' => null]
            : $this->similarityComparator->compare($onlineSources, $assessmentFields, 'Online academic');
        $onlineSources = $modelComparison['sources'];
        $localModelComparison = $localSources === []
            ? ['sources' => [], 'warning' => null]
            : $this->similarityComparator->compare($localSources, $assessmentFields, 'Local manuscript');
        $localSources = $localModelComparison['sources'];

        return [
            'online_sources' => array_slice($onlineSources, 0, self::TOP_ONLINE_SOURCES),
            'online_other_sources' => array_slice($onlineSources, self::TOP_ONLINE_SOURCES, self::MAX_ONLINE_SOURCES - self::TOP_ONLINE_SOURCES),
            'local_sources' => array_slice($localSources, 0, self::TOP_LOCAL_SOURCES),
            'local_other_sources' => array_slice($localSources, self::TOP_LOCAL_SOURCES, self::MAX_LOCAL_SOURCES - self::TOP_LOCAL_SOURCES),
            'metadata' => [
                'queries' => $queries,
                'online' => $onlineMetadata,
                'local' => $localResponse['metadata'],
                'warnings' => array_values(array_filter([
                    ...array_merge(...array_map(fn (array $metadata): array => $metadata['warnings'] ?? [], $onlineMetadata)),
                    ...($localResponse['metadata']['warnings'] ?? []),
                    $modelComparison['warning'],
                    $localModelComparison['warning'],
                ])),
                'model_comparison' => [
                    'online_academic' => $modelComparison['model_comparison'] ?? ['status' => 'not_run'],
                    'local_manuscripts' => $localModelComparison['model_comparison'] ?? ['status' => 'not_run'],
                ],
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
        // OpenAlex semantic search accepts natural-language descriptions and is
        // rate-limited to one request per second. One bounded brief produces a
        // richer query without issuing a burst of keyword searches.
        $labels = [
            'title' => 'Research title',
            'problem' => 'Problem',
            'research_gaps' => 'Research gap',
            'proposed_solution' => 'Proposed solution',
            'technologies' => 'Technologies',
            'methodology' => 'Methodology',
            'target_users' => 'Target users',
        ];
        $brief = collect($labels)
            ->map(fn (string $label, string $field): string => filled($fields[$field] ?? null)
                ? $label.': '.$fields[$field]
                : '')
            ->filter()
            ->implode("\n");

        return $brief === '' ? [] : [mb_substr($brief, 0, 2000)];
    }
}
