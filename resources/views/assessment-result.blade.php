@extends('layouts.app', ['title' => 'Qualitative Assessment', 'console' => 'Academic Console'])

@section('content')
    @php
        $hasAssessment = $assessment !== null;
        $recommendations = ['feasible' => 'Feasible', 'conditionally_feasible' => 'Conditionally feasible', 'needs_refinement' => 'Needs refinement'];
        $statuses = ['strong' => 'Strong', 'adequate' => 'Adequate', 'needs_clarification' => 'Needs clarification', 'insufficient_evidence' => 'Insufficient evidence'];
        $criteriaLabels = ['novelty' => 'Novelty and research gap', 'beyond_crud' => 'Development beyond CRUD', 'duration' => 'Expected duration and scope', 'team_capacity' => 'Team capacity'];
        $relationships = ['closely_related' => 'Closely related', 'related' => 'Related', 'loosely_related' => 'Loosely related', 'no_material_overlap_identified' => 'No material overlap identified', 'insufficient_evidence' => 'Insufficient evidence'];
        $metadata = $assessment?->retrieval_metadata ?? [];
        $reviews = $metadata['similarity_review'] ?? ['online_literature' => ['summary' => 'No online comparison was recorded.', 'highest_relationship' => 'insufficient_evidence', 'source_comparisons' => []], 'local_manuscripts' => ['summary' => 'No local comparison was recorded.', 'highest_relationship' => 'insufficient_evidence', 'source_comparisons' => []]];
        $sources = $assessment?->research_sources ?? ['online_academic' => [], 'online_academic_other' => [], 'local_manuscripts' => []];
        $otherOnlineSources = $sources['online_academic_other'] ?? [];
        $warnings = collect([$metadata['warnings'] ?? [], $metadata['assessment_warnings'] ?? [], data_get($metadata, 'local.warnings', [])])->flatten()->filter()->unique()->values();
    @endphp
    <section class="page-wide">
        <header class="page-header">
            <div>
                <div class="eyebrow">Evidence-grounded qualitative assessment</div>
                <h1 class="page-title">Assessment Analysis</h1>
                <p class="page-subtitle">{{ $hasAssessment ? 'Findings are based on submitted proposal fields, pitch evidence, and available research sources.' : 'Submit a proposal to generate an assessment.' }}</p>
            </div>
            <div class="actions"><a class="button button-outline" href="{{ route('submit-idea') }}">Revise Idea</a><button class="button button-primary" type="button" title="Faculty submission workflow coming soon">Submit to Faculty</button></div>
        </header>

        @if (! $hasAssessment)
            <article class="warning-panel card-pad" style="margin-top: 28px;"><h2>No assessment available</h2><p>Return to Submit Idea, complete the proposal, and submit it for evaluation.</p></article>
        @else
            @if ($warnings->isNotEmpty())
                <article class="warning-panel card-pad" style="margin-top: 24px;"><h2>Partial assessment notice</h2><ul>@foreach ($warnings as $warning)<li>{{ $warning }}</li>@endforeach</ul></article>
            @endif

            <div class="result-grid" style="margin-top: 28px;">
                <div class="list-stack">
                    <article class="card card-pad center-card" style="background: #f1f6fd;"><div><div class="status-icon" style="margin: 0 auto 24px;"><span class="material-symbols-outlined">{{ $assessment->overall_recommendation === 'feasible' ? 'check_circle' : 'fact_check' }}</span></div><h2>{{ $recommendations[$assessment->overall_recommendation] ?? 'Needs review' }}</h2><p>Overall qualitative recommendation</p></div></article>
                    <article class="card card-pad"><h2 class="section-title">Pitch-derived evidence</h2><p>The assessment uses the verified pitch transcript to clarify proposal claims. It does not evaluate appearance, accent, confidence, voice quality, or production quality.</p>@if (filled($assessment->proposal?->pitch?->english_transcript ?? $assessment->proposal?->pitch?->transcript))<div class="insight-box" style="margin-top: 16px;"><strong>Transcript evidence</strong><p>{{ \Illuminate\Support\Str::limit($assessment->proposal->pitch->english_transcript ?: $assessment->proposal->pitch->transcript, 900) }}</p></div>@else<p class="warning-panel" style="margin-top: 16px;">Pitch transcription was unavailable; findings rely on written proposal information.</p>@endif</article>
                </div>
                <div class="list-stack" style="gap: 28px;">
                    <article class="card card-pad"><h2 class="section-title">Assessment criteria</h2><div class="list-stack" style="margin-top: 22px;">@foreach ($criteriaLabels as $key => $label) @php($criterion = $assessment->criteria[$key] ?? [])<div class="metric"><div class="metric-head"><span>{{ $label }}</span><span class="badge">{{ $statuses[$criterion['status'] ?? 'insufficient_evidence'] ?? 'Insufficient evidence' }}</span></div><p>{{ $criterion['finding'] ?? 'No finding was recorded.' }}</p><strong>Evidence</strong><ul>@forelse ($criterion['evidence'] ?? [] as $evidence)<li>{{ $evidence }}</li>@empty<li>No supporting evidence was recorded.</li>@endforelse</ul>@if (! empty($criterion['source_ids']))<p class="form-hint">Sources: {{ implode(', ', $criterion['source_ids']) }}</p>@endif</div>@endforeach</div></article>
                    <article class="card card-pad"><h2 class="section-title">Strengths, risks, and recommendations</h2><div class="list-stack" style="margin-top: 18px;"><div class="insight-box"><h3>Strengths</h3><ul>@forelse ($assessment->strengths ?? [] as $item)<li>{{ $item }}</li>@empty<li>No strengths were recorded.</li>@endforelse</ul></div><div class="warning-panel"><h3>Risks</h3><ul>@forelse ($assessment->risks ?? [] as $item)<li>{{ $item }}</li>@empty<li>No risks were recorded.</li>@endforelse</ul></div><div class="insight-box"><h3>Recommendations</h3><ul>@forelse ($assessment->recommendations ?? [] as $item)<li>{{ $item }}</li>@empty<li>No recommendations were recorded.</li>@endforelse</ul></div></div></article>
                </div>
            </div>

            <article class="card card-pad" style="margin-top: 28px;"><h2 class="section-title">Similarity to Existing Research</h2><p class="page-subtitle">These are qualitative research comparisons, not plagiarism findings or numerical scores.</p>@foreach (['online_literature' => 'Online academic literature', 'local_manuscripts' => 'CapstoneLens manuscripts'] as $key => $label) @php($review = $reviews[$key] ?? [])<section class="paper-card" style="margin-top: 18px;"><h3>{{ $label }}</h3><p><span class="badge">{{ $relationships[$review['highest_relationship'] ?? 'insufficient_evidence'] ?? 'Insufficient evidence' }}</span> {{ $review['summary'] ?? 'No comparison was recorded.' }}</p>@forelse ($review['source_comparisons'] ?? [] as $comparison)<div class="insight-box" style="margin-top: 12px;"><strong>{{ $comparison['source_id'] }}</strong> · {{ $relationships[$comparison['similarity_level'] ?? 'insufficient_evidence'] ?? 'Insufficient evidence' }}<p><strong>Similarities:</strong> {{ implode(' ', $comparison['similarities'] ?? []) }}</p><p><strong>Differences:</strong> {{ implode(' ', $comparison['differences'] ?? []) }}</p><p><strong>Implication for novelty:</strong> {{ $comparison['novelty_implication'] ?? 'Not recorded.' }}</p></div>@empty<p>No source-level comparison was available.</p>@endforelse</section>@endforeach</article>

            <article class="card card-pad" style="margin-top: 28px;"><h2 class="section-title">Related Research</h2>@foreach (['online_academic' => 'Top 10 online academic papers', 'local_manuscripts' => 'CapstoneLens manuscripts'] as $key => $label)<section style="margin-top: 20px;"><h3>{{ $label }}</h3>@forelse ($sources[$key] ?? [] as $source)<div class="paper-card" style="margin-top: 12px;"><h4>{{ $source['title'] ?? 'Untitled source' }}</h4><p>{{ implode(', ', $source['authors'] ?? []) }}@if (! empty($source['publication_year'])) · {{ $source['publication_year'] }}@endif @if (! empty($source['venue'])) · {{ $source['venue'] }}@endif</p><p>{{ $source['relevance_reason'] ?? '' }}</p><p class="form-hint">Shared concepts: {{ implode(', ', $source['shared_concepts'] ?? []) ?: 'Not recorded' }}</p>@if (! empty($source['url']))<a class="button button-outline" href="{{ $source['url'] }}" @if ($key === 'online_academic') target="_blank" rel="noopener noreferrer" @endif>{{ $key === 'online_academic' ? 'Open research source' : 'Open protected manuscript' }}</a>@endif</div>@empty<p class="empty-state">No {{ strtolower($label) }} were available.</p>@endforelse</section>@endforeach
                @if (count($otherOnlineSources) > 0)<details style="margin-top: 24px;"><summary><strong>Other retrieved online papers ({{ count($otherOnlineSources) }})</strong> — lower-ranked results not used in the AI comparison</summary>@foreach ($otherOnlineSources as $source)<div class="paper-card" style="margin-top: 12px;"><h4>{{ $source['title'] ?? 'Untitled source' }}</h4><p>{{ implode(', ', $source['authors'] ?? []) }}@if (! empty($source['publication_year'])) · {{ $source['publication_year'] }}@endif @if (! empty($source['venue'])) · {{ $source['venue'] }}@endif</p><p>{{ $source['relevance_reason'] ?? '' }}</p><p class="form-hint">Shared concepts: {{ implode(', ', $source['shared_concepts'] ?? []) ?: 'Not recorded' }}</p>@if (! empty($source['url']))<a class="button button-outline" href="{{ $source['url'] }}" target="_blank" rel="noopener noreferrer">Open research source</a>@endif</div>@endforeach</details>@endif</article>
        @endif
    </section>
@endsection
