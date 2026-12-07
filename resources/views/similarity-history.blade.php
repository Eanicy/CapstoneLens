@extends('layouts.app', ['title' => 'Similarity Report History', 'console' => 'Academic Console'])

@section('content')
    <section class="page-wide">
        <header class="page-header">
            <div><h1 class="page-title">Similarity Report History</h1><p class="page-subtitle">Saved reports for {{ $proposal?->title ?: 'the active proposal' }}.</p></div>
            <a class="button button-primary" href="{{ route('similarity-result') }}">Current Results</a>
        </header>
        <article class="card card-pad" style="margin-top: 28px;">
            @forelse ($reports as $report)
                <div class="paper-card" style="margin-bottom: 16px;">
                    <div class="paper-top"><div><h2 style="margin: 0; color: var(--primary);">Report #{{ $report->id }}</h2><p style="margin: 6px 0 0;">{{ $report->created_at?->format('Y-m-d H:i') }} · {{ $report->papers_analyzed }} manuscripts analyzed@if($report->manuscripts_skipped) · {{ $report->manuscripts_skipped }} skipped@endif · {{ $report->score }}% similarity score · {{ $report->algorithm_version ?? 'legacy-v1' }}</p></div><div class="actions"><a class="button button-outline" href="{{ route('similarity-report.export', [$report, 'format' => 'csv']) }}">Export CSV</a><a class="button" href="{{ route('similarity-result', ['report' => $report->id]) }}">View Report</a></div></div>
                    <p style="margin: 14px 0 0;">{{ count($report->matches ?? []) }} related manuscripts and {{ count($report->feature_matrix ?? []) }} feature comparisons saved.</p>
                </div>
            @empty
                <p class="empty-state">No saved similarity reports are available yet. Run an analysis to create the first report.</p>
            @endforelse
        </article>
    </section>
@endsection
