<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Models\SimilarityReport;
use App\Services\SimilarityAnalyzer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class SimilarityController extends Controller
{
    public function upload(Request $request): JsonResponse
    {
        $this->authorize('create', Proposal::class);

        $validated = $request->validate([
            'document' => ['required', 'file', 'mimes:pdf,docx', 'max:'.config('services.similarity.max_upload_kb', 51200)],
        ]);

        $previousPath = $request->session()->pull('similarity_pending_upload');
        $request->session()->forget('similarity_pending_upload_meta');
        if (is_string($previousPath)) {
            Storage::disk('local')->delete($previousPath);
        }

        $document = $validated['document'];
        $path = $document->store('similarity-uploads', 'local');
        $request->session()->put('similarity_pending_upload', $path);
        $request->session()->put('similarity_pending_upload_meta', [
            'original_filename' => $document->getClientOriginalName(),
            'mime_type' => $document->getMimeType() ?: 'application/octet-stream',
            'file_size' => $document->getSize(),
        ]);

        return response()->json([
            'uploaded' => true,
            'filename' => $document->getClientOriginalName(),
        ]);
    }

    public function analyze(Request $request, SimilarityAnalyzer $analyzer): JsonResponse|RedirectResponse
    {
        $this->authorize('create', Proposal::class);

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'problem' => ['nullable', 'string', 'max:10000'],
            'objectives' => ['nullable', 'string', 'max:10000'],
            'solution' => ['nullable', 'string', 'max:10000'],
            'target_users' => ['nullable', 'string', 'max:255'],
            'technologies' => ['nullable', 'string', 'max:255'],
            'document' => ['nullable', 'file', 'mimes:pdf,docx', 'max:'.config('services.similarity.max_upload_kb', 51200)],
            'model' => ['nullable', 'in:cnn,minilm'],
        ]);

        $path = $request->session()->pull('similarity_pending_upload');
        if (! is_string($path) || ! Storage::disk('local')->exists($path)) {
            $document = $request->file('document');
            $path = $document?->store('similarity-uploads', 'local');
        }

        if (! is_string($path)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Upload a document before starting the AI evaluation.',
                ], 422);
            }

            return back()->withInput()->withErrors(['document' => 'Upload a document before starting the AI evaluation.']);
        }

        set_time_limit((int) config('services.similarity.request_timeout', 600));

        try {
            $analysis = $analyzer->analyze(
                Storage::disk('local')->path($path),
                collect($validated)->except(['document', 'model'])->all(),
                $validated['model'] ?? null,
            );

            $proposal = collect($validated)->except('document')->all();
            $activeProposal = $request->session()->get('active_proposal_id')
                ? Proposal::query()
                    ->where('owner_id', $request->user()->id)
                    ->find($request->session()->get('active_proposal_id'))
                : null;
            if ($activeProposal) {
                $activeProposal->similarityReports()->create([
                    'score' => $analysis['score'] ?? 0,
                    'papers_analyzed' => $analysis['papers_analyzed'] ?? 0,
                    'manuscripts_skipped' => $analysis['manuscripts_skipped'] ?? 0,
                    'algorithm_version' => $analysis['algorithm_version'] ?? null,
                    'matches' => $analysis['matches'] ?? [],
                    'feature_matrix' => $analysis['feature_matrix'] ?? [],
                    'score_components' => $analysis['score_components'] ?? null,
                ]);
            }

            if ($request->expectsJson()) {
                $request->session()->put('analysis', $analysis);
                $request->session()->put('proposal', $proposal);

                return response()->json([
                    'redirect' => route('similarity-result'),
                ]);
            }

            return redirect()
                ->route('similarity-result')
                ->with('analysis', $analysis)
                ->with('proposal', $proposal);
        } catch (Throwable $exception) {
            report($exception);

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'The document could not be analyzed locally. Please check the file and try again.',
                ], 422);
            }

            return back()
                ->withInput()
                ->withErrors(['document' => 'The document could not be analyzed locally. Please check the file and try again.']);
        } finally {
            Storage::disk('local')->delete($path);
            $request->session()->forget('similarity_pending_upload_meta');
        }
    }

    public function result(Request $request): Response
    {
        $report = $request->query('report')
            ? SimilarityReport::find($request->query('report'))
            : null;
        if ($request->query('report') && ! $report) {
            abort(404);
        }
        if ($report) {
            $this->authorize('view', $report);
        }
        $activeProposal = $request->session()->get('active_proposal_id')
            ? Proposal::query()
                ->where('owner_id', $request->user()->id)
                ->find($request->session()->get('active_proposal_id'))
            : null;
        $analysis = $report ? null : $request->session()->get('analysis');
        if (! is_array($analysis)) {
            $report ??= $activeProposal?->latestSimilarityReport;
            $analysis = $report ? [
                'score' => $report->score,
                'papers_analyzed' => $report->papers_analyzed,
                'manuscripts_skipped' => $report->manuscripts_skipped,
                'algorithm_version' => $report->algorithm_version,
                'matches' => $report->matches,
                'feature_matrix' => $report->feature_matrix,
                'score_components' => $report->score_components,
            ] : [];
        }

        return $this->uncachedView('similarity-result', [
            'analysis' => $analysis,
            'proposal' => $request->session()->get('proposal', []),
            'selectedReport' => $report ?? $activeProposal?->latestSimilarityReport,
        ]);
    }

    public function history(Request $request): Response
    {
        $proposalId = $request->query('proposal') ?: $request->session()->get('active_proposal_id');
        $proposal = $proposalId ? Proposal::find($proposalId) : null;

        if ($proposalId && ! $proposal) {
            abort(404);
        }
        if ($proposal) {
            $this->authorize('view', $proposal);
        }

        return $this->uncachedView('similarity-history', [
            'proposal' => $proposal,
            'reports' => $proposal?->similarityReports()->latest()->get() ?? collect(),
        ]);
    }

    private function uncachedView(string $view, array $data): Response
    {
        return response()
            ->view($view, $data)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    public function export(Request $request, SimilarityReport $report)
    {
        $this->authorize('export', $report);

        $format = $request->query('format', 'csv');
        abort_unless($format === 'csv', 404);

        return response()->streamDownload(function () use ($report): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Report ID', 'Created At', 'Algorithm Version', 'Similarity Score', 'Papers Analyzed', 'Manuscripts Skipped', 'Manuscript', 'Model Similarity Score', 'Passage Similarity Score', 'Category']);
            foreach ($report->matches ?? [] as $match) {
                fputcsv($handle, [
                    $report->id,
                    $report->created_at?->toIso8601String(),
                    $report->algorithm_version ?? 'legacy-v1',
                    $report->score,
                    $report->papers_analyzed,
                    $report->manuscripts_skipped,
                    $match['title'] ?? $match['slug'] ?? 'Unknown',
                    $match['model_similarity_score'] ?? $match['semantic_similarity'] ?? $match['score'] ?? '',
                    $match['passage_similarity_score'] ?? $match['passage_relevance'] ?? $match['passage_similarity'] ?? '',
                    $match['category'] ?? '',
                ]);
            }
            fclose($handle);
        }, 'capstonelens-similarity-report-'.$report->id.'.csv', ['Content-Type' => 'text/csv']);
    }
}
