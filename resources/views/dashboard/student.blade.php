@extends('layouts.app', ['title' => 'Student Dashboard', 'console' => 'Student Portal'])

@section('content')
    <section class="page-wide">
        <header class="page-header">
            <div>
                <h1 class="page-title">Welcome back, {{ auth()->user()->name }}.</h1>
                <p class="page-subtitle">Track your proposal from draft through faculty review.</p>
            </div>
            <a class="button button-primary" href="{{ route('submit-idea') }}">Submit new idea <span class="material-symbols-outlined">add</span></a>
        </header>

        <div class="metric-grid">
            <article class="card card-pad"><span class="meta-label">My proposals</span><strong class="metric-value">{{ $proposals->count() }}</strong></article>
            <article class="card card-pad"><span class="meta-label">Drafts</span><strong class="metric-value">{{ $draftCount }}</strong></article>
            <article class="card card-pad"><span class="meta-label">In progress</span><strong class="metric-value">{{ $reviewCount }}</strong></article>
        </div>

        <section class="card card-pad dashboard-section">
            <div class="section-heading"><h2 class="section-title">My proposals</h2><a href="{{ route('submit-idea') }}">Open proposal form</a></div>
            <div class="list-stack">
                @forelse ($proposals as $proposal)
                    <article class="submission-row">
                        <div>
                            <h4>{{ $proposal->title ?: 'Untitled draft' }}</h4>
                            <p>Updated {{ $proposal->updated_at->diffForHumans() }}</p>
                            @if ($proposal->latestAssessment)<p>Latest assessment: {{ $proposal->latestAssessment->overall_score }}/100</p>@endif
                        </div>
                        <div class="row-actions">
                            <span class="badge">{{ str_replace('_', ' ', ucfirst($proposal->status)) }}</span>
                            @if ($proposal->latestAssessment)<a class="button button-outline" href="{{ route('assessment-result', ['assessment' => $proposal->latestAssessment->id]) }}">Assessment</a>@endif
                            @if ($proposal->latestSimilarityReport)<a class="button button-outline" href="{{ route('similarity-result', ['report' => $proposal->latestSimilarityReport->id]) }}">Similarity</a>@endif
                        </div>
                    </article>
                @empty
                    <div class="empty-state"><h3>No proposal yet</h3><p>Start a draft to capture your capstone idea.</p></div>
                @endforelse
            </div>
        </section>
    </section>
@endsection
