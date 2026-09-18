@extends('layouts.app', ['title' => 'AI Similarity Analysis', 'console' => 'Academic Console'])

@section('content')
    @php
        $hasAnalysis = isset($analysis['score']);
        $weights = $analysis['score_components']['weights'] ?? null;
    @endphp
    <section class="page-wide">
        <header class="page-header">
            <div>
                <h1 class="page-title">AI Similarity Analysis</h1>
                <p class="page-subtitle">{{ $hasAnalysis ? 'Local CPU analysis against '.($analysis['papers_analyzed'] ?? 0).' available repository manuscripts.'.(($analysis['manuscripts_skipped'] ?? 0) > 0 ? ' '.($analysis['manuscripts_skipped']).' unavailable manuscript(s) were skipped.' : '') : 'Submit a document to begin local CPU analysis.' }}</p>
            </div>
            <div class="actions">
                <a class="button button-outline" href="{{ route('submit-idea') }}">Revise Idea</a>
                <a class="button button-outline" href="{{ route('similarity-history') }}">Report History</a>
                <a class="button button-primary" href="{{ route('assessment-result') }}">Assessment Result <span class="material-symbols-outlined">send</span></a>
                <button class="button button-primary" type="button">Submit to Faculty</button>
            </div>
        </header>

        <article class="warning-panel card-pad" style="margin-top: 28px;">
            <h2><span class="material-symbols-outlined">manage_search</span> Similarity Review</h2>
            <p style="font-size: 20px;">
                {{ $hasAnalysis ? 'The local transformer compared your uploaded document with every paper currently stored in the repository.' : 'No completed analysis is available for this page yet.' }}
            </p>
            <div class="insight-box" style="background: white;">
                <strong>{{ $weights ? 'Composite similarity index:' : 'Recommendation:' }}</strong>
                <p style="margin-bottom: 0;">{{ $weights ? ($weights['semantic'] ?? 0).'% semantic relevance, '.($weights['passage'] ?? 0).'% passage relevance, and '.($weights['feature'] ?? 0).'% capstone-feature overlap. This is an academic screening signal, not a plagiarism probability or determination.' : ($hasAnalysis ? 'Review the closest matches below. Similarity is an academic screening signal, not a plagiarism determination, and should be interpreted alongside the actual passages and citations.' : 'Return to Submit Idea, upload a document, and press Submit for AI Evaluation to generate results.') }}</p>
            </div>
        </article>

        <article class="card card-pad" style="margin-top: 28px;">
            <div class="page-header" style="margin-bottom: 18px;">
                <h2 class="section-title">Top Similar Projects</h2>
                <span class="meta-label">Found {{ count($analysis['matches'] ?? []) }} close matches</span>
            </div>

            <div class="list-stack">
                @foreach (($analysis['matches'] ?? []) as $match)
                    <div class="paper-card">
                        <div class="paper-top">
                            <div>
                                <span class="badge badge-warning">{{ $match['score'] ?? 0 }}% Similarity Index</span>
                                @if (isset($match['category']))
                                    <span class="badge {{ $match['category'] === 'Strong topical overlap' ? '' : 'badge-warning' }}">{{ $match['category'] }}</span>
                                @endif
                                <h2 style="margin-top: 12px; color: var(--primary);">{{ $match['title'] ?? $match['slug'] ?? 'Untitled manuscript' }}</h2>
                                <p style="margin: 0;">Authors: {{ $match['authors'] ?? 'Not recorded' }}</p>
                            </div>
                            @if (! empty($match['slug']))
                                <a class="button" href="{{ route('repository.show', $match['slug']) }}">View Manuscript <span class="material-symbols-outlined">arrow_forward</span></a>
                            @endif
                        </div>
                        <div class="insight-box">
                            <strong>Why It Is Similar</strong>
                            <p class="match-reason">{{ $match['reason'] ?? 'The local model found a related passage in this manuscript.' }}</p>
                            @if (($match['category'] ?? null) === 'Strong topical overlap' && ! empty($match['shared_concepts'] ?? []))
                                <div class="tag-row" aria-label="Shared terms">
                                    @foreach ($match['shared_concepts'] as $concept)
                                        <span class="tag">{{ $concept }}</span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                        @if (isset($match['semantic_similarity']) || isset($match['passage_similarity']))
                            <p class="meta-label" style="margin: 14px 0 0;">Components: semantic {{ $match['semantic_similarity'] ?? '—' }}% · passage {{ $match['passage_similarity'] ?? '—' }}% · features {{ $match['feature_similarity'] ?? '—' }}%</p>
                        @endif
                        <div class="match-evidence">
                            <p><strong>Your document, {{ $match['source_page'] ?? 'matched passage' }}:</strong> &ldquo;{{ $match['source_excerpt'] ?? 'No readable source passage was found.' }}&rdquo;</p>
                            <p><strong>Repository manuscript, {{ $match['reference_page'] ?? 'matched passage' }}:</strong> &ldquo;{{ $match['reference_excerpt'] ?? $match['excerpt'] ?? 'No readable repository passage was found.' }}&rdquo;</p>
                        </div>
                    </div>
                @endforeach
                @if (empty($analysis['matches'] ?? []))
                    <p class="empty-state">{{ $hasAnalysis ? 'No meaningful topical or methodological overlaps were found in the repository.' : 'No analysis has been run yet.' }}</p>
                @endif
            </div>
        </article>

        @if (! empty($analysis['feature_matrix'] ?? []))
            <article class="card card-pad" style="margin-top: 28px;">
                <div class="page-header" style="margin-bottom: 18px;">
                    <div>
                        <h2 class="section-title">Comparative Feature Matrix</h2>
                        <p class="page-subtitle">Feature-level comparison with the closest related manuscripts.</p>
                    </div>
                </div>
                @foreach ($analysis['feature_matrix'] as $matrix)
                    <div class="paper-card" style="margin-top: 18px;">
                        <div class="paper-top">
                            <div><h3 style="margin: 0; color: var(--primary);">{{ $matrix['title'] ?? $matrix['slug'] ?? 'Untitled manuscript' }}</h3><p style="margin: 4px 0 0;">Similarity index: {{ $matrix['score'] ?? 0 }}% · Semantic: {{ $matrix['semantic_similarity'] ?? $matrix['score'] ?? 0 }}% · Passage: {{ $matrix['passage_similarity'] ?? '—' }}% · Features: {{ $matrix['feature_similarity'] ?? 0 }}%</p></div>
                            @if (! empty($matrix['slug']))
                                <a class="button" href="{{ route('repository.show', $matrix['slug']) }}">View Manuscript</a>
                            @endif
                        </div>
                        <div style="overflow-x: auto; margin-top: 16px;">
                            <table style="width: 100%; border-collapse: collapse; text-align: left;">
                                <thead><tr><th style="padding: 10px;">Feature</th><th style="padding: 10px;">Proposed project</th><th style="padding: 10px;">Related manuscript</th><th style="padding: 10px;">Overlap</th></tr></thead>
                                <tbody>@foreach (($matrix['features'] ?? []) as $feature)<tr><td style="padding: 10px; border-top: 1px solid #e3e3e0;">{{ $feature['feature'] ?? 'Not recorded' }}</td><td style="padding: 10px; border-top: 1px solid #e3e3e0;">{{ $feature['proposed'] ?? 'Not recorded' }}</td><td style="padding: 10px; border-top: 1px solid #e3e3e0;">{{ $feature['related'] ?? 'Not recorded' }}</td><td style="padding: 10px; border-top: 1px solid #e3e3e0;">{{ ! empty($feature['overlap']) ? 'Yes' : 'No' }}</td></tr>@endforeach</tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            </article>
        @endif
        @if ($hasAnalysis && $selectedReport)
            <div class="actions" style="margin-top: 22px; justify-content: flex-end;"><a class="button button-outline" href="{{ route('similarity-report.export', [$selectedReport, 'format' => 'csv']) }}"><span class="material-symbols-outlined">download</span>Export CSV</a></div>
        @endif
    </section>
@endsection
