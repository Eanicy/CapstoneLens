<?php

use App\Services\SimilarityAnalyzer;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$path = storage_path('app/private/manuscripts/2608.22036v1.pdf');
$analysis = app(SimilarityAnalyzer::class)->analyze($path, [
    'title' => 'Research assistant for the imported manuscript topic',
    'problem' => 'Researchers need a searchable and explainable way to inspect the problem described in the reference manuscript.',
    'objectives' => 'Extract the main concepts, compare related work, and evaluate retrieval quality.',
    'target_users' => 'Student researchers and faculty reviewers',
    'technologies' => 'Laravel, Python, semantic search, SQLite',
    'solution' => 'Build an evidence-linked repository review tool.',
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
