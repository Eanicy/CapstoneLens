<?php

use App\Models\ProposalAssessment;
use App\Services\AssessmentAnalyzer;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make('Illuminate\\Contracts\\Console\\Kernel')->bootstrap();

$assessment = ProposalAssessment::find((int) ($argv[1] ?? 10));
if (! $assessment) {
    fwrite(STDERR, "Assessment not found\n");
    exit(1);
}

$fresh = app(AssessmentAnalyzer::class)->assess($assessment->proposal);
$assessment->update([
    'engine' => $fresh['engine'],
    'overall_score' => $fresh['overall_score'],
    'decision' => $fresh['decision'],
    'criteria' => $fresh['criteria'],
    'strengths' => $fresh['strengths'],
    'risks' => $fresh['risks'],
    'recommendations' => $fresh['recommendations'],
]);

echo "Refreshed assessment {$assessment->id}\n";
