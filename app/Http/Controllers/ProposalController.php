<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Models\ProposalAssessment;
use App\Models\Skill;
use App\Services\AssessmentAnalyzer;
use App\Services\PitchProcessor;
use App\Services\PrivateFileStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ProposalController extends Controller
{
    public function create(Request $request): View
    {
        $this->authorize('create', Proposal::class);

        $proposal = $request->session()->get('active_proposal_id')
            ? Proposal::with('teamMembers.skills')
                ->where('owner_id', $request->user()->id)
                ->find($request->session()->get('active_proposal_id'))
            : null;

        if (! $proposal) {
            $request->session()->forget('active_proposal_id');
        }

        return view('submit-idea', compact('proposal'));
    }

    public function store(Request $request): RedirectResponse
    {
        $proposal = $this->saveProposal($request, 'draft');

        return redirect()->route('submit-idea')->with('success', 'Draft saved successfully.');
    }

    public function submit(Request $request, AssessmentAnalyzer $analyzer, PitchProcessor $pitchProcessor, PrivateFileStorage $privateFiles): RedirectResponse|JsonResponse
    {
        set_time_limit(120 +
            (int) config('services.assessment.timeout', 600)
            + (int) config('services.pitch.timeout', 600));
        $proposal = $this->saveProposal($request, 'submitted', $pitchProcessor);
        $request->session()->forget(['assessment_id', 'proposal']);
        if ($proposal->pitch) {
            $pitchAnalysis = $privateFiles->withLocalPath(
                $proposal->pitch->disk,
                $proposal->pitch->path,
                fn (string $pitchPath): ?array => $pitchProcessor->transcribe($pitchPath),
            );
            if (is_array($pitchAnalysis)) {
                $proposal->pitch->update($pitchAnalysis);
            }
        }
        $assessment = $proposal->assessments()->create($analyzer->assess($proposal));

        $resultUrl = route('assessment-result', ['assessment' => $assessment->id]);
        $request->session()->put('assessment_id', $assessment->id);

        if ($request->expectsJson()) {
            return response()->json(['redirect' => $resultUrl]);
        }

        return redirect()->route('assessment-result');
    }

    public function assessment(Request $request): Response
    {
        $assessmentId = $request->query('assessment') ?: $request->session()->get('assessment_id');
        $assessment = $assessmentId
            ? ProposalAssessment::with('proposal')->find($assessmentId)
            : null;

        if ($assessmentId && ! $assessment) {
            abort(404);
        }

        // A stale session can reference an assessment whose proposal was
        // removed outside the normal workflow. Treat it as no assessment so
        // opening this page without a submission remains safe.
        if ($assessment && ! $assessment->proposal) {
            $request->session()->forget('assessment_id');
            $assessment = null;
        }

        if ($assessment) {
            $this->authorize('view', $assessment);
        }

        return $this->uncachedView('assessment-result', compact('assessment'));
    }

    private function uncachedView(string $view, array $data): Response
    {
        return response()
            ->view($view, $data)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    private function saveProposal(Request $request, string $status, ?PitchProcessor $pitchProcessor = null): Proposal
    {
        $privateFiles = app(PrivateFileStorage::class);
        $isSubmission = $status === 'submitted';
        $required = $isSubmission ? 'required' : 'nullable';
        $existingProposal = $request->session()->get('active_proposal_id')
            ? Proposal::with('pitch')
                ->where('owner_id', $request->user()->id)
                ->find($request->session()->get('active_proposal_id'))
            : null;

        if ($request->session()->get('active_proposal_id') && ! $existingProposal) {
            $request->session()->forget('active_proposal_id');
        }

        $targetStatus = $status;

        if ($existingProposal?->status === Proposal::STATUS_REVISION_REQUESTED && $status === Proposal::STATUS_SUBMITTED) {
            $targetStatus = Proposal::STATUS_RESUBMITTED;
        }

        if ($existingProposal && ! $existingProposal->canTransitionTo($targetStatus)) {
            throw ValidationException::withMessages([
                'proposal' => 'This proposal is no longer editable in its current status.',
            ]);
        }

        $this->authorize(
            $existingProposal ? ($isSubmission ? 'submit' : 'update') : 'create',
            $existingProposal ?: Proposal::class,
        );
        $validator = Validator::make($request->all(), [
            'title' => [$required, 'string', 'max:255'],
            'problem' => [$required, 'string', 'max:10000'],
            'existing_solutions' => [$required, 'string', 'max:10000'],
            'research_gaps' => [$required, 'string', 'max:10000'],
            'proposed_solution' => [$required, 'string', 'max:10000'],
            'objectives' => [$required, 'string', 'max:10000'],
            'target_users' => [$required, 'string', 'max:255'],
            'technologies' => [$required, 'string', 'max:1000'],
            'methodology' => [$required, 'string', 'max:10000'],
            'expected_duration_weeks' => [$required, 'integer', 'min:1', 'max:260'],
            'members' => [$required, 'array', $isSubmission ? 'min:1' : 'max:20'],
            'members.*.name' => [$required, 'string', 'max:255'],
            'members.*.role' => ['nullable', 'string', 'max:255'],
            'members.*.skills_text' => [$required, 'string', 'max:1000'],
            'pitch' => ['nullable', 'file', 'mimes:mp4,webm,mov', 'max:102400'],
        ]);
        if ($isSubmission) {
            $validator->after(function ($validator) use ($existingProposal, $request): void {
                if (! $request->hasFile('pitch') && ! $existingProposal?->pitch) {
                    $validator->errors()->add('pitch', 'A video pitch of up to 3 minutes is required.');
                }
            });
        }
        $validated = $validator->validate();
        $pitchDuration = $isSubmission
            ? $this->verifiedPitchDuration($request, $existingProposal, $privateFiles, $pitchProcessor ?? app(PitchProcessor::class))
            : null;

        $proposal = $existingProposal ?: new Proposal(['owner_id' => $request->user()->id]);
        $proposal->fill(collect($validated)->except('members')->put('status', $targetStatus)->all());
        $proposal->save();

        DB::transaction(function () use ($proposal, $validated): void {
            $proposal->teamMembers()->delete();
            foreach ($validated['members'] ?? [] as $memberData) {
                if (blank($memberData['name'] ?? null)) {
                    continue;
                }

                $member = $proposal->teamMembers()->create([
                    'name' => $memberData['name'],
                    'role' => $memberData['role'] ?? null,
                ]);

                $skillIds = collect(explode(',', $memberData['skills_text'] ?? ''))
                    ->map(fn (string $skill): string => trim($skill))
                    ->filter(fn (string $skill): bool => filled($skill))
                    ->map(fn (string $skill): Skill => Skill::firstOrCreate(['name' => trim($skill)]))
                    ->pluck('id');
                $member->skills()->sync($skillIds);
            }
        });

        if ($request->hasFile('pitch')) {
            if ($proposal->pitch) {
                Storage::disk($proposal->pitch->disk)->delete($proposal->pitch->path);
                $proposal->pitch->delete();
            }

            $pitch = $request->file('pitch');
            $storedPitch = $privateFiles->store($pitch, 'proposals/'.$proposal->id.'/pitch');
            $proposal->pitch()->create([
                'disk' => $storedPitch['disk'],
                'path' => $storedPitch['path'],
                'original_filename' => $pitch->getClientOriginalName(),
                'mime_type' => $pitch->getMimeType() ?: 'application/octet-stream',
                'file_size' => $pitch->getSize(),
                'duration_seconds' => $pitchDuration,
            ]);
            $proposal->unsetRelation('pitch');
        } elseif ($pitchDuration !== null && $proposal->pitch) {
            $proposal->pitch->update(['duration_seconds' => $pitchDuration]);
        }

        $request->session()->put('active_proposal_id', $proposal->id);

        return $proposal;
    }

    private function verifiedPitchDuration(Request $request, ?Proposal $existingProposal, PrivateFileStorage $privateFiles, PitchProcessor $pitchProcessor): ?int
    {
        if ($request->hasFile('pitch')) {
            $path = $request->file('pitch')->getRealPath();
            $duration = is_string($path) ? $pitchProcessor->duration($path) : null;
        } elseif ($existingProposal?->pitch) {
            if (! $this->isSupportedVideo($existingProposal->pitch->original_filename)) {
                throw ValidationException::withMessages([
                    'pitch' => 'Replace the existing pitch with an MP4, WebM, or MOV video before submitting.',
                ]);
            }

            $duration = $privateFiles->withLocalPath(
                $existingProposal->pitch->disk,
                $existingProposal->pitch->path,
                fn (string $path): ?int => $pitchProcessor->duration($path),
            );
        } else {
            return null;
        }

        if ($duration === null) {
            throw ValidationException::withMessages([
                'pitch' => 'The video duration could not be verified. Install or configure FFmpeg and upload a readable video file.',
            ]);
        }

        if ($duration > (int) config('services.pitch.max_duration_seconds', 180)) {
            throw ValidationException::withMessages(['pitch' => 'The video pitch must be 3 minutes or shorter.']);
        }

        return $duration;
    }

    private function isSupportedVideo(string $filename): bool
    {
        return in_array(strtolower(pathinfo($filename, PATHINFO_EXTENSION)), ['mp4', 'webm', 'mov'], true);
    }
}
