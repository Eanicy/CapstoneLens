<?php

namespace App\Services;

class AssessmentEvidenceCompressor
{
    /** Validate Python selections against the original source before using them.
     * Offsets use Unicode code points (matching Python), not bytes.
     *
     * @return array<string, mixed>
     */
    public function validate(array $source, mixed $selection): array
    {
        $fallback = ['status' => 'fallback', 'reason' => 'invalid_selection'];
        if (! is_array($selection)) {
            return ['status' => 'fallback', 'reason' => 'selection_unavailable'];
        }
        if (($selection['status'] ?? null) === 'fallback') {
            $reason = $selection['reason'] ?? '';

            return ['status' => 'fallback', 'reason' => in_array($reason, ['no_complete_evidence_fits', 'missing_full_abstract', 'compression_unavailable', 'selection_unavailable'], true) ? $reason : 'selection_unavailable'];
        }
        $text = $source['abstract_text'] ?? '';
        $spans = $selection['spans'] ?? [];
        if (($selection['status'] ?? null) !== 'selected' || ! is_array($spans) || $spans === []) {
            return $fallback;
        }
        $end = 0;
        $verified = [];
        foreach ($spans as $span) {
            if (! is_array($span) || ! is_int($span['start'] ?? null) || ! is_int($span['end'] ?? null)
                || $span['start'] < $end || $span['end'] <= $span['start'] || $span['end'] > mb_strlen($text)
                || ! is_string($span['text'] ?? null)
                || mb_substr($text, $span['start'], $span['end'] - $span['start']) !== $span['text']) {
                return $fallback;
            }
            $end = $span['end'];
            $verified[] = ['start' => $span['start'], 'end' => $end, 'text' => $span['text']];
            if (in_array($span['matched_field'] ?? null, ['problem', 'proposed_solution', 'methodology', 'research_gaps', 'target_users', 'technologies', 'objectives', 'title'], true)) {
                $verified[array_key_last($verified)]['matched_field'] = $span['matched_field'];
            }
        }
        $excerpt = implode(' ', array_column($verified, 'text'));
        $budget = max(64, min(600, (int) config('services.assessment.compression_max_bytes', 600)));
        if (strlen($excerpt) > $budget || $excerpt !== ($selection['excerpt'] ?? null)) {
            return $fallback;
        }

        return [
            'status' => 'selected', 'method' => 'proposal-extractive-v1',
            'excerpt' => $excerpt, 'spans' => $verified,
            'input_bytes' => strlen($text), 'output_bytes' => strlen($excerpt),
            'batch_elapsed_ms' => max(0, (int) ($selection['batch_elapsed_ms'] ?? 0)),
        ];
    }
}
