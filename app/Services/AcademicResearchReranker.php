<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

class AcademicResearchReranker
{
    /**
     * @param  array<int, array<string, mixed>>  $sources
     * @param  array<string, string>  $proposalFields
     * @return array{sources: array<int, array<string, mixed>>, warning: ?string}
     */
    public function rerank(array $sources, array $proposalFields): array
    {
        if ($sources === [] || ! config('services.assessment.research_reranker_enabled', true)) {
            return ['sources' => $sources, 'warning' => null];
        }

        try {
            $input = json_encode([
                'proposal_text' => implode(' ', $proposalFields),
                'rerank_limit' => (int) config('services.assessment.research_rerank_limit', 50),
                'sources' => array_map(fn (array $source): array => [
                    'source_id' => $source['source_id'],
                    'title' => $source['title'],
                    'abstract_excerpt' => $source['abstract_excerpt'],
                ], $sources),
            ], JSON_THROW_ON_ERROR);

            $result = Process::path(base_path())
                ->timeout((int) config('services.assessment.research_rerank_timeout', 120))
                ->input($input)
                ->env($this->environment())
                ->run([$this->python(), base_path('scripts/rerank_academic_research.py')]);

            if ($result->failed()) {
                throw new RuntimeException(trim($result->errorOutput() ?: $result->output()));
            }

            $ranked = json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($ranked)) {
                throw new RuntimeException('The academic reranker returned an invalid response.');
            }

            $byId = collect($sources)->keyBy('source_id');
            $ordered = [];
            foreach ($ranked as $item) {
                $sourceId = $item['source_id'] ?? null;
                if (! is_string($sourceId) || ! $byId->has($sourceId)) {
                    throw new RuntimeException('The academic reranker returned an unknown source.');
                }
                $source = $byId->pull($sourceId);
                $source['relevance_reason'] = ($item['reranked'] ?? false)
                    ? 'Selected through semantic retrieval and detailed cross-encoder reranking.'
                    : 'Selected through semantic retrieval from the available academic metadata.';
                $ordered[] = $source;
            }

            if ($byId->isNotEmpty()) {
                throw new RuntimeException('The academic reranker omitted one or more sources.');
            }

            return ['sources' => $ordered, 'warning' => null];
        } catch (Throwable) {
            return [
                'sources' => $sources,
                'warning' => 'Academic candidates used keyword ranking because local semantic reranking was unavailable.',
            ];
        }
    }

    /** @return array<string, string> */
    private function environment(): array
    {
        $environment = getenv();
        $environment = is_array($environment) ? $environment : [];
        $pythonPath = config('services.similarity.python_path');
        if (is_string($pythonPath) && $pythonPath !== '') {
            $environment['PYTHONPATH'] = $pythonPath;
        }
        $environment['SIMILARITY_RERANKER'] = config('services.similarity.reranker');

        return $environment;
    }

    private function python(): string
    {
        $configured = (string) config('services.similarity.python', 'python');
        if ($configured !== 'python') {
            return $configured;
        }

        $bundled = base_path('../tools/python/python.exe');

        return is_file($bundled) ? $bundled : $configured;
    }
}
