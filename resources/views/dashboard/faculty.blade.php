@extends('layouts.app', ['title' => 'Faculty Dashboard', 'console' => 'Faculty Review Console'])

@section('content')
    <section class="page-wide">
        <header class="page-header"><div><h1 class="page-title">Faculty review dashboard</h1><p class="page-subtitle">Review assignments and assessment context in one place.</p></div><a class="button button-primary" href="{{ route('faculty.reviews.index') }}">Open review queue</a></header>
        <div class="metric-grid"><article class="card card-pad"><span class="meta-label">Pending reviews</span><strong class="metric-value">{{ $pendingCount }}</strong></article><article class="card card-pad"><span class="meta-label">Total assignments</span><strong class="metric-value">{{ $assignments->count() }}</strong></article></div>
        <section class="card card-pad dashboard-section"><div class="section-heading"><h2 class="section-title">Recent assignments</h2></div><div class="list-stack">
            @forelse ($assignments->take(5) as $assignment)
                <article class="submission-row"><div><h4>{{ $assignment->proposal->title ?: 'Untitled proposal' }}</h4><p>{{ $assignment->proposal->owner?->name ?? 'Unknown student' }} · Round {{ $assignment->review_round }}</p></div><div class="row-actions"><span class="badge">{{ ucfirst($assignment->status) }}</span><a class="button button-outline" href="{{ route('faculty.reviews.show', $assignment->proposal) }}">Open</a></div></article>
            @empty <div class="empty-state"><h3>No assignments</h3><p>Administrator assignments will appear here.</p></div>
            @endforelse
        </div></section>
    </section>
@endsection
