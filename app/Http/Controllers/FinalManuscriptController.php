<?php

namespace App\Http\Controllers;

use App\Models\Manuscript;
use App\Services\AuditLogger;
use App\Services\PrivateFileStorage;
use App\Services\SimilarityAnalyzer;
use App\Support\PdfPageRenderer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class FinalManuscriptController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('finalize', Manuscript::class);

        return view('repository.intake.index', [
            'manuscripts' => Manuscript::query()
                ->with(['submittedBy', 'latestSimilarityCheck'])
                ->where('workflow_status', '!=', Manuscript::STATUS_PUBLISHED)
                ->latest('submitted_at')
                ->paginate(15),
        ]);
    }

    public function create(): View
    {
        $this->authorize('finalize', Manuscript::class);

        return view('repository.intake.create');
    }

    public function store(Request $request, PrivateFileStorage $storage, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('finalize', Manuscript::class);

        $validated = $request->validate([
            'manuscript' => ['required', 'file', 'mimes:pdf', 'max:'.config('services.similarity.max_upload_kb', 51200)],
        ]);

        $file = $validated['manuscript'];
        $checksum = hash_file('sha256', $file->getRealPath());
        if (! is_string($checksum)) {
            return back()->withInput()->withErrors(['manuscript' => 'The uploaded PDF could not be verified.']);
        }

        if (Manuscript::query()->where('checksum', $checksum)->exists()) {
            return back()->withInput()->withErrors(['manuscript' => 'This PDF is already registered in the repository.']);
        }

        $stored = $storage->store($file, 'manuscript-intakes/'.Str::uuid());
        $sourceFilename = $file->getClientOriginalName();
        $placeholderTitle = Str::of(pathinfo($sourceFilename, PATHINFO_FILENAME))
            ->replace(['_', '-'], ' ')
            ->squish()
            ->limit(255, '')
            ->toString();

        $manuscript = Manuscript::query()->create([
            'title' => $placeholderTitle !== '' ? $placeholderTitle : 'Final manuscript',
            'slug' => $this->uniqueSlug($placeholderTitle ?: 'final-manuscript'),
            'source_filename' => $sourceFilename,
            'file_path' => $stored['path'],
            'disk' => $stored['disk'],
            'checksum' => $checksum,
            'file_size' => $file->getSize(),
            'workflow_status' => Manuscript::STATUS_METADATA_REVIEW,
            'submitted_by_id' => $request->user()->id,
            'submitted_at' => now(),
        ]);

        $audit->record($request, 'manuscript.intake_created', $manuscript, [
            'source_filename' => $sourceFilename,
            'file_size' => $manuscript->file_size,
        ]);

        return redirect()->route('repository.intake.show', $manuscript)
            ->with('status', 'Final manuscript stored privately. Verify its metadata before running similarity review.');
    }

    public function show(Request $request, Manuscript $manuscript): View
    {
        $this->authorize('finalize', Manuscript::class);
        abort_if($manuscript->isPublished(), 404);

        $manuscript->load(['submittedBy', 'metadataVerifiedBy', 'decidedBy', 'similarityChecks.performedBy']);

        return view('repository.intake.show', [
            'manuscript' => $manuscript,
            'canOpenProtectedViewer' => $manuscript->disk === 'local',
        ]);
    }

    public function verifyMetadata(Request $request, Manuscript $manuscript, AuditLogger $audit, PdfPageRenderer $renderer): RedirectResponse
    {
        $this->authorize('finalize', Manuscript::class);
        abort_unless($manuscript->workflow_status === Manuscript::STATUS_METADATA_REVIEW, 422);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'authors' => ['required', 'string', 'max:1000'],
            'published_year' => ['nullable', 'integer', 'between:1900,'.(now()->year + 1)],
            'abstract' => ['required', 'string', 'max:10000'],
            'keywords' => ['nullable', 'string', 'max:1000'],
            'metadata_confirmed' => ['accepted'],
        ]);

        try {
            $renderer->render($manuscript, 1);
        } catch (\RuntimeException) {
            return back()->withInput()->withErrors([
                'manuscript' => 'The first PDF page could not be rendered. Replace this file before verifying its metadata.',
            ]);
        }

        $keywords = collect(explode(',', $validated['keywords'] ?? ''))
            ->map(fn (string $keyword): string => trim($keyword))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $manuscript->update([
            'title' => $validated['title'],
            'slug' => $this->uniqueSlug($validated['title'], $manuscript->id),
            'authors' => $validated['authors'],
            'published_year' => $validated['published_year'],
            'abstract' => $validated['abstract'],
            'keywords' => $keywords,
            'workflow_status' => Manuscript::STATUS_SIMILARITY_REVIEW,
            'metadata_verified_by_id' => $request->user()->id,
            'metadata_verified_at' => now(),
        ]);

        $audit->record($request, 'manuscript.metadata_verified', $manuscript, [
            'metadata_snapshot' => [
                'title' => $manuscript->title,
                'authors' => $manuscript->authors,
                'published_year' => $manuscript->published_year,
                'abstract' => $manuscript->abstract,
                'keywords' => $manuscript->keywords,
            ],
        ]);

        return redirect()->route('repository.intake.show', $manuscript)
            ->with('status', 'Metadata verified. Run the repository similarity review next.');
    }

    public function runSimilarity(Request $request, Manuscript $manuscript, PrivateFileStorage $storage, SimilarityAnalyzer $analyzer, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('finalize', Manuscript::class);
        abort_unless($manuscript->workflow_status === Manuscript::STATUS_SIMILARITY_REVIEW, 422);
        $validated = $request->validate(['model' => ['nullable', 'in:cnn,minilm']]);

        set_time_limit((int) config('services.similarity.request_timeout', 600));

        try {
            $analysis = $storage->withLocalPath($manuscript->disk, $manuscript->file_path, function (string $path) use ($analyzer, $manuscript, $validated): array {
                return $analyzer->analyze($path, [
                    'title' => $manuscript->title,
                    'authors' => $manuscript->authors,
                    'abstract' => $manuscript->abstract,
                    'keywords' => implode(', ', $manuscript->keywords ?? []),
                ], $validated['model'] ?? null);
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['similarity' => 'The similarity review could not be completed. Check the PDF and local analysis service, then try again.']);
        }

        $papersAnalyzed = (int) ($analysis['papers_analyzed'] ?? 0);
        if ($papersAnalyzed < 1) {
            return back()->withErrors([
                'similarity' => 'No published manuscripts were available for comparison. Add an approved repository manuscript before continuing.',
            ]);
        }

        $check = $manuscript->similarityChecks()->create([
            'performed_by_id' => $request->user()->id,
            'score' => $analysis['score'] ?? 0,
            'papers_analyzed' => $papersAnalyzed,
            'manuscripts_skipped' => $analysis['manuscripts_skipped'] ?? 0,
            'algorithm_version' => $analysis['algorithm_version'] ?? null,
            'matches' => $analysis['matches'] ?? [],
            'other_matches' => $analysis['other_matches'] ?? [],
            'feature_matrix' => $analysis['feature_matrix'] ?? [],
            'score_components' => $analysis['score_components'] ?? null,
            'checked_at' => now(),
        ]);
        $manuscript->update(['workflow_status' => Manuscript::STATUS_AWAITING_DECISION]);

        $audit->record($request, 'manuscript.similarity_completed', $manuscript, [
            'similarity_check_id' => $check->id,
            'score' => $check->score,
            'papers_analyzed' => $check->papers_analyzed,
        ]);

        return redirect()->route('repository.intake.show', $manuscript)
            ->with('status', 'Similarity review is complete. Accept or reject the manuscript after reviewing the matches.');
    }

    public function decide(Request $request, Manuscript $manuscript, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('finalize', Manuscript::class);
        abort_unless($manuscript->workflow_status === Manuscript::STATUS_AWAITING_DECISION, 422);

        $validated = $request->validate([
            'decision' => ['required', 'in:accept,reject'],
            'rejection_reason' => ['nullable', 'string', 'max:2000', 'required_if:decision,reject'],
        ]);

        $accepted = $validated['decision'] === 'accept';
        $check = $manuscript->latestSimilarityCheck;
        if ($accepted && (! $check || $check->papers_analyzed < 1)) {
            return back()->withErrors([
                'decision' => 'Acceptance requires a completed similarity review against at least one published manuscript.',
            ]);
        }

        $manuscript->update([
            'workflow_status' => $accepted ? Manuscript::STATUS_PUBLISHED : Manuscript::STATUS_REJECTED,
            'decision_by_id' => $request->user()->id,
            'decided_at' => now(),
            'rejection_reason' => $accepted ? null : $validated['rejection_reason'],
            'imported_at' => $accepted ? now() : null,
        ]);

        $audit->record($request, $accepted ? 'manuscript.published' : 'manuscript.rejected', $manuscript, [
            'similarity_check_id' => $check?->id,
        ]);

        return redirect()->route($accepted ? 'repository.show' : 'repository.intake.show', $manuscript)
            ->with('status', $accepted ? 'Manuscript accepted and published to the searchable repository.' : 'Manuscript rejected and retained privately for audit purposes.');
    }

    private function uniqueSlug(string $title, ?int $exceptId = null): string
    {
        $base = Str::slug($title) ?: 'final-manuscript';
        $slug = $base;
        $suffix = 2;

        while (Manuscript::query()->where('slug', $slug)->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
