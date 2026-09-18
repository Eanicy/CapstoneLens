<?php

use App\Services\SimilarityAnalyzer;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$path = storage_path('app/private/manuscripts/2608.22081v1.pdf');
$analysis = app(SimilarityAnalyzer::class)->analyze($path, [
    'title' => 'Source Aware RAG for Local Policy Document Generation',
    'problem' => 'Organizations need grounded drafts from policies, regulations, and technical documents without letting one source type dominate the result.',
    'objectives' => 'Compare global ranking with source-aware retrieval and evaluate evidence coverage in generated drafts.',
    'target_users' => 'Compliance officers, policy analysts, and technical writers',
    'technologies' => 'Laravel, Python, transformers, vector search, SQLite',
    'solution' => 'Build a bounded source-aware retrieval demonstrator with per-source ranking and evidence coverage reporting.',
]);

$top = $analysis['matches'][0] ?? [];
echo json_encode([
    'score' => $analysis['score'] ?? 0,
    'papers_analyzed' => $analysis['papers_analyzed'] ?? 0,
    'top_match' => $top['title'] ?? null,
    'top_match_score' => $top['score'] ?? 0,
    'feature_similarity' => $top['feature_similarity'] ?? 0,
], JSON_PRETTY_PRINT).PHP_EOL;

if ((float) ($top['score'] ?? 0) <= 0) {
    exit(1);
}
