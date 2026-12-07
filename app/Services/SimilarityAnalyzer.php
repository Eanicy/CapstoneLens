<?php

namespace App\Services;

use App\Models\Manuscript;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class SimilarityAnalyzer
{
    /**
     * @param  array<string, mixed>  $proposal
     * @return array{score: int, matches: array<int, array<string, mixed>>, other_matches: array<int, array<string, mixed>>, papers_analyzed: int, manuscripts_skipped: int, algorithm_version: string, score_components: array<string, mixed>}
     */
    public function analyze(string $documentPath, array $proposal = [], ?string $backend = null): array
    {
        $input = json_encode([
            'document_path' => $documentPath,
            'proposal' => $proposal,
            'manuscripts' => Manuscript::query()
                ->where('workflow_status', Manuscript::STATUS_PUBLISHED)
                ->get(['id', 'slug', 'title', 'authors', 'abstract', 'file_path', 'checksum'])
                ->map(fn (Manuscript $manuscript): array => [
                    'id' => $manuscript->id,
                    'slug' => $manuscript->slug,
                    'title' => $manuscript->title,
                    'authors' => $manuscript->authors,
                    'abstract' => $manuscript->abstract,
                    'file_path' => storage_path('app/private/'.$manuscript->file_path),
                    'checksum' => $manuscript->checksum,
                ])->all(),
        ], JSON_THROW_ON_ERROR);

        $configuredPython = config('services.similarity.python', 'python');
        $bundledWindowsPython = 'C:/Python314/python.exe';
        $python = $configuredPython === 'python' && is_file($bundledWindowsPython)
            ? $bundledWindowsPython
            : $configuredPython;
        $pythonPath = config('services.similarity.python_path');
        $environment = getenv();
        $environment = is_array($environment) ? $environment : [];
        if (is_string($pythonPath) && $pythonPath !== '') {
            $environment['PYTHONPATH'] = $pythonPath;
        }
        $selectedBackend = $backend ?? (string) config('services.similarity.default_backend', 'minilm');
        if (! in_array($selectedBackend, ['cnn', 'minilm'], true)) {
            throw new RuntimeException('Select either the from-scratch CNN or MiniLM similarity model.');
        }
        if ($selectedBackend === 'cnn' && ! config('services.similarity.cnn_experimental_enabled', true)) {
            throw new RuntimeException('The from-scratch CNN similarity backend is experimental and not enabled.');
        }
        $environment['SIMILARITY_ALGORITHM_VERSION'] = $selectedBackend === 'cnn'
            ? config('services.similarity.cnn_algorithm_version', 'scratch-cnn-v1')
            : config('services.similarity.minilm_algorithm_version', 'minilm-v1');
        $environment['SIMILARITY_BACKEND'] = $selectedBackend;
        $environment['SIMILARITY_CNN_CHECKPOINT'] = (string) config('services.similarity.cnn_checkpoint', '');
        $environment['SIMILARITY_MINILM_MODEL'] = (string) config('services.similarity.minilm_model', 'sentence-transformers/all-MiniLM-L6-v2');

        $result = Process::path(base_path())
            ->timeout((int) config('services.similarity.timeout', 600))
            ->input($input)
            ->env($environment)
            ->run([$python, base_path('scripts/similarity.py')]);

        if ($result->failed()) {
            throw new RuntimeException(trim($result->errorOutput() ?: $result->output()));
        }

        $analysis = json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($analysis) || ! isset($analysis['matches'])) {
            throw new RuntimeException('The similarity runner returned an invalid response.');
        }

        return $analysis;
    }
}
