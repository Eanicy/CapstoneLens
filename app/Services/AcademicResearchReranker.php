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
     * @return array{sources: array<int, array<string, mixed>>, warning: ?string, backend_selection: array<string, string>}
     */
    public function rerank(array $sources, array $proposalFields, string $sourceLabel = 'Academic'): array
    {
        if ($sources === [] || ! config('services.assessment.research_reranker_enabled', true)) {
            return ['sources' => $sources, 'warning' => null, 'backend_selection' => $this->backendSelection('none', 'none')];
        }
        if ($rejection = $this->backendRejection()) {
            return [
                'sources' => $sources,
                'warning' => $sourceLabel.' candidates retained lexical ranking because '.$rejection,
                'backend_selection' => $this->backendSelection('lexical', 'lexical'),
            ];
        }

        try {
            $input = json_encode([
                'proposal_text' => implode(' ', $proposalFields),
                'proposal_fields' => $proposalFields,
                'compression_enabled' => (bool) config('services.assessment.compression_enabled', true),
                'compression_max_bytes' => (int) config('services.assessment.compression_max_bytes', 600),
                'rerank_limit' => (int) config('services.assessment.research_rerank_limit', 50),
                'sources' => array_map(fn (array $source): array => [
                    'source_id' => $source['source_id'],
                    'title' => $source['title'],
                    'abstract_excerpt' => $source['abstract_excerpt'],
                    'abstract_text' => $source['abstract_text'] ?? '',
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
                if (config('services.assessment.compression_enabled', true) && array_key_exists('compression', $item)) {
                    $source['evidence_compression'] = (new AssessmentEvidenceCompressor)->validate($source, $item['compression']);
                }
                $encoderBackend = $item['encoder_backend'] ?? 'lexical';
                $rerankerBackend = $item['reranker_backend'] ?? 'lexical';
                $source['retrieval_backends'] = [
                    'requested_encoder' => config('services.retrieval.encoder_backend', 'lexical'),
                    'requested_reranker' => config('services.retrieval.reranker_backend', 'lexical'),
                    'actual_encoder' => $encoderBackend,
                    'actual_reranker' => $rerankerBackend,
                ];
                if (is_numeric($item['lexical_relevance'] ?? null)) {
                    $source['lexical_relevance'] = (float) $item['lexical_relevance'];
                }
                if (is_numeric($item['passage_relevance'] ?? null)) {
                    $source['passage_relevance'] = (float) $item['passage_relevance'];
                }
                $source['relevance_reason'] = ($item['reranked'] ?? false)
                    ? 'Selected through '.$encoderBackend.' retrieval and '.$rerankerBackend.' reranking.'
                    : 'Selected through '.$encoderBackend.' retrieval from the available metadata.';
                $ordered[] = $source;
            }

            if ($byId->isNotEmpty()) {
                throw new RuntimeException('The academic reranker omitted one or more sources.');
            }

            return ['sources' => $ordered, 'warning' => null, 'backend_selection' => $this->backendSelection($encoderBackend, $rerankerBackend)];
        } catch (Throwable) {
            return [
                'sources' => $sources,
                'warning' => $sourceLabel.' candidates retained lexical ranking because model-free reranking was unavailable.',
                'backend_selection' => $this->backendSelection('lexical', 'none'),
            ];
        }
    }

    /** @return array<string, string> */
    private function backendSelection(string $actualEncoder, string $actualReranker): array
    {
        return [
            'requested_encoder' => (string) config('services.retrieval.requested_encoder_backend', 'lexical'),
            'requested_reranker' => (string) config('services.retrieval.requested_reranker_backend', 'lexical'),
            'actual_encoder' => $actualEncoder,
            'actual_reranker' => $actualReranker,
        ];
    }

    private function backendRejection(): ?string
    {
        $encoder = (string) config('services.retrieval.requested_encoder_backend', 'lexical');
        $reranker = (string) config('services.retrieval.requested_reranker_backend', 'lexical');
        if (! in_array($encoder, ['lexical', 'cnn'], true) || ! in_array($reranker, ['lexical', 'cnn', 'none'], true)) {
            return 'the requested pretrained or unknown backend is rejected by the no-pretrained policy.';
        }
        if (($encoder === 'cnn' || $reranker === 'cnn') && ! config('services.retrieval.cnn_experimental_enabled', false)) {
            return 'the CNN backend is experimental and not enabled.';
        }

        return null;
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
        $environment['RETRIEVAL_ENCODER_BACKEND'] = (string) config('services.retrieval.encoder_backend', 'lexical');
        $environment['RETRIEVAL_RERANKER_BACKEND'] = (string) config('services.retrieval.reranker_backend', 'lexical');
        $environment['CNN_ENCODER_CHECKPOINT'] = (string) config('services.retrieval.cnn_encoder_checkpoint', '');
        $environment['CNN_RERANKER_CHECKPOINT'] = (string) config('services.retrieval.cnn_reranker_checkpoint', '');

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
