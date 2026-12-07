<?php

namespace Tests\Feature;

use App\Models\Proposal;
use App\Models\Skill;
use App\Models\User;
use App\Services\AssessmentContextBuilder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AssessmentContextBuilderTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_it_labels_english_pitch_text_without_including_team_names(): void
    {
        $proposal = Proposal::create([
            'owner_id' => User::factory()->create()->id,
            'title' => 'Evidence-grounded capstone assessment',
            'problem' => 'Proposal review needs research evidence.',
            'proposed_solution' => 'Retrieve published research.',
            'expected_duration_weeks' => 16,
        ]);
        $member = $proposal->teamMembers()->create(['name' => 'Jordan Doe', 'role' => 'Research developer']);
        $member->skills()->attach(Skill::create(['name' => 'Laravel'])->id);
        $proposal->pitch()->create([
            'disk' => 'local',
            'path' => 'proposals/1/pitch/pitch.mp4',
            'original_filename' => 'pitch.mp4',
            'mime_type' => 'video/mp4',
            'file_size' => 100,
            'detected_language' => 'fil',
            'transcript' => 'Pagsusuri ng panukala.',
            'english_transcript' => 'Proposal assessment with research evidence.',
        ]);

        $context = app(AssessmentContextBuilder::class)->build($proposal, [
            'online_sources' => array_fill(0, 11, ['source_id' => 'openalex:W1', 'title' => 'Related work']),
            'local_sources' => [],
            'metadata' => ['warnings' => []],
        ]);

        $this->assertSame('Pitch-derived evidence', $context['pitch_evidence']['label']);
        $this->assertSame('Proposal assessment with research evidence.', $context['pitch_evidence']['transcript']);
        $this->assertCount(10, $context['online_academic_sources']);
        $this->assertSame(['role' => 'Research developer', 'skills' => ['Laravel']], $context['team_capabilities'][0]);
        $this->assertStringNotContainsString('Jordan Doe', json_encode($context, JSON_THROW_ON_ERROR));
    }
}
