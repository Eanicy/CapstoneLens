<?php

namespace App\Services;

use App\Models\Proposal;

class AssessmentContextBuilder
{
    private const MAX_FIELD_CHARS = 1400;

    private const MAX_PITCH_CHARS = 4000;

    /**
     * @param  array{online_sources?: array<int, array<string, mixed>>, online_other_sources?: array<int, array<string, mixed>>, local_sources?: array<int, array<string, mixed>>, local_other_sources?: array<int, array<string, mixed>>, metadata?: array<string, mixed>}  $research
     * @return array<string, mixed>
     */
    public function build(Proposal $proposal, array $research): array
    {
        $proposal->loadMissing(['teamMembers.skills', 'pitch']);
        $pitchText = $proposal->pitch?->english_transcript ?: $proposal->pitch?->transcript;

        return [
            'proposal_fields' => $this->proposalFields($proposal),
            'team_capabilities' => $proposal->teamMembers->map(fn ($member): array => [
                'role' => $this->text($member->role, 255),
                'skills' => $member->skills->pluck('name')->map(fn (string $skill): string => $this->text($skill, 100))->values()->all(),
            ])->values()->all(),
            'pitch_evidence' => [
                'label' => 'Pitch-derived evidence',
                'available' => filled($pitchText),
                'detected_language' => $proposal->pitch?->detected_language,
                'transcript' => filled($pitchText) ? $this->text($pitchText, self::MAX_PITCH_CHARS) : null,
                'warning' => filled($pitchText) ? null : 'Pitch transcription was unavailable; do not infer pitch-only claims.',
            ],
            'online_academic_sources' => $this->sources($research['online_sources'] ?? [], 10),
            'local_manuscript_sources' => $this->sources($research['local_sources'] ?? [], 10),
            'retrieval_metadata' => $research['metadata'] ?? [],
        ];
    }

    /** @return array<string, mixed> */
    private function proposalFields(Proposal $proposal): array
    {
        return [
            'title' => $this->text($proposal->title, 255),
            'problem' => $this->text($proposal->problem),
            'existing_solutions' => $this->text($proposal->existing_solutions),
            'research_gaps' => $this->text($proposal->research_gaps),
            'proposed_solution' => $this->text($proposal->proposed_solution),
            'objectives' => $this->text($proposal->objectives),
            'target_users' => $this->text($proposal->target_users, 255),
            'technologies' => $this->text($proposal->technologies, 1000),
            'methodology' => $this->text($proposal->methodology),
            'expected_duration_weeks' => $proposal->expected_duration_weeks,
        ];
    }

    /** @param array<int, array<string, mixed>> $sources @return array<int, array<string, mixed>> */
    private function sources(array $sources, int $limit): array
    {
        return collect($sources)->take($limit)->map(fn (array $source): array => [
            'source_id' => $source['source_id'] ?? null,
            'title' => $this->text($source['title'] ?? null, 500),
            'authors' => array_values($source['authors'] ?? []),
            'publication_year' => $source['publication_year'] ?? null,
            'venue' => $this->text($source['venue'] ?? null, 255),
            'doi' => $source['doi'] ?? null,
            'url' => $source['url'] ?? null,
            'reader_url' => $source['reader_url'] ?? null,
            'evidence_excerpt' => $this->evidence($source),
            'evidence_compression' => $this->selection($source),
            'matched_proposal_fields' => array_values($source['matched_proposal_fields'] ?? []),
            'shared_concepts' => array_values($source['shared_concepts'] ?? []),
        ])->values()->all();
    }

    private function text(?string $value, int $limit = self::MAX_FIELD_CHARS): string
    {
        $normalized = preg_replace('/\s+/', ' ', trim((string) $value)) ?: '';

        return mb_strimwidth($normalized, 0, $limit, '…');
    }

    private function evidence(array $source): string
    {
        $selection = $this->selection($source);
        if ($selection['status'] === 'selected') {
            return $selection['excerpt'];
        }

        return $this->text($source['abstract_excerpt'] ?? null, 600);
    }

    private function selection(array $source): array
    {
        if (! config('services.assessment.compression_enabled', true)) {
            return ['status' => 'disabled'];
        }

        return (new AssessmentEvidenceCompressor)->validate($source, $source['evidence_compression'] ?? null);
    }
}
