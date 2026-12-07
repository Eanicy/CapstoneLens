<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

class ResearchSimilarityComparator
{
    /**
     * Score one shared research candidate set with both models. MiniLM's rank is
     * used for the displayed research order; the CNN cosine/rank remains visible
     * as the from-scratch comparison baseline.
     *
     * @param array<int, array<string, mixed>> $sources
     * @param array<string, string> $proposalFields
     * @return array{sources: array<int, array<string, mixed>>, warning: ?string, model_comparison: array<string, mixed>}
     */
    public function compare(array $sources, array $proposalFields, string $sourceLabel = 'Research'): array
    {
        if ($sources === []) {
            return ['sources' => [], 'warning' => null, 'model_comparison' => $this->metadata('not_run')];
        }

        try {
            $input = json_encode([
                'proposal_text' => implode(' ', $proposalFields),
                'sources' => array_map(fn (array $source): array => [
                    'source_id' => $source['source_id'],
                    'title' => $source['title'] ?? '',
                    'abstract_text' => $source['abstract_text'] ?? '',
                    'abstract_excerpt' => $source['abstract_excerpt'] ?? '',
                ], $sources),
                'cnn_checkpoint' => (string) config('services.similarity.cnn_checkpoint'),
                'minilm_model' => (string) config('services.similarity.minilm_model'),
            ], JSON_THROW_ON_ERROR);

            $result = Process::path(base_path())
                ->timeout((int) config('services.assessment.research_rerank_timeout', 120))
                ->input($input)
                ->env($this->environment())
                ->run([$this->python(), base_path('scripts/compare_research_similarity.py')]);
            if ($result->failed()) {
                throw new RuntimeException(trim($result->errorOutput() ?: $result->output()));
            }
            $response = json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($response['items'] ?? null)) {
                throw new RuntimeException('The model comparison returned an invalid response.');
            }

            $byId = collect($sources)->keyBy('source_id');
            $scored = [];
            foreach ($response['items'] as $item) {
                $sourceId = $item['source_id'] ?? null;
                if (! is_string($sourceId) || ! $byId->has($sourceId)
                    || ! is_numeric($item['cnn_cosine_similarity'] ?? null)
                    || ! is_numeric($item['minilm_cosine_similarity'] ?? null)) {
                    throw new RuntimeException('The model comparison returned incomplete cosine similarities.');
                }
                $source = $byId->pull($sourceId);
                $source['similarity_models'] = [
                    'metric' => 'cosine_similarity',
                    'cnn' => ['cosine' => (float) $item['cnn_cosine_similarity'], 'rank' => (int) $item['cnn_rank']],
                    'minilm' => ['cosine' => (float) $item['minilm_cosine_similarity'], 'rank' => (int) $item['minilm_rank']],
                ];
                $source['relevance_reason'] = 'Ordered by MiniLM semantic similarity; compared with the from-scratch CNN on the same candidate set.';
                $scored[] = $source;
            }
            if ($byId->isNotEmpty()) {
                throw new RuntimeException('The model comparison omitted one or more sources.');
            }
            usort($scored, fn (array $left, array $right): int => ($left['similarity_models']['minilm']['rank'] <=> $right['similarity_models']['minilm']['rank'])
                ?: ($left['similarity_models']['cnn']['rank'] <=> $right['similarity_models']['cnn']['rank']));

            return ['sources' => $scored, 'warning' => null, 'model_comparison' => $this->metadata('complete', $response['models'] ?? [])];
        } catch (Throwable) {
            return [
                'sources' => $sources,
                'warning' => $sourceLabel.' candidates could not be compared with MiniLM and the from-scratch CNN. Their original retrieval order is shown.',
                'model_comparison' => $this->metadata('unavailable'),
            ];
        }
    }

    /** @return array<string, string> */
    private function environment(): array
    {
        $environment = getenv();
        $environment = is_array($environment) ? $environment : [];
        if (($pythonPath = config('services.similarity.python_path')) && is_string($pythonPath)) {
            $environment['PYTHONPATH'] = $pythonPath;
        }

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

    /** @param array<string, mixed> $details @return array<string, mixed> */
    private function metadata(string $status, array $details = []): array
    {
        return [
            'status' => $status,
            'display_order' => 'minilm',
            'metric' => 'cosine_similarity',
            'cnn' => ['label' => 'From-scratch CNN Siamese encoder', 'parameter_origin' => 'random initialization'],
            'minilm' => ['label' => 'MiniLM semantic encoder', 'parameter_origin' => 'pretrained'],
            ...$details,
        ];
    }
}
