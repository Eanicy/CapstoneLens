@extends('layouts.app', ['title' => 'Repository Dashboard', 'console' => 'Administrator Console'])

@section('content')
    <section class="page-wide">
        <header class="page-header"><div><h1 class="page-title">Repository dashboard</h1><p class="page-subtitle">Monitor the manuscript collection used for similarity analysis.</p></div><div class="actions"><a class="button button-outline" href="{{ route('repository.index') }}">Open repository</a><a class="button button-primary" href="{{ route('repository.intake.index') }}">Final manuscript queue</a></div></header>
        <div class="metric-grid"><article class="card card-pad"><span class="meta-label">Published manuscripts</span><strong class="metric-value">{{ $manuscriptCount }}</strong></article><article class="card card-pad"><span class="meta-label">Awaiting finalization</span><strong class="metric-value">{{ $awaitingFinalizationCount }}</strong></article></div>
        <section class="card card-pad dashboard-section"><div class="section-heading"><h2 class="section-title">Recent imports</h2></div><div class="list-stack">
            @forelse ($recentManuscripts as $manuscript)
                <article class="submission-row"><div><h4>{{ $manuscript->title }}</h4><p>{{ $manuscript->source_filename }} · {{ $manuscript->imported_at?->diffForHumans() ?? 'Imported date unavailable' }}</p></div><a class="button button-outline" href="{{ route('repository.show', $manuscript) }}">Open</a></article>
            @empty <div class="empty-state"><h3>No manuscripts imported</h3><p>Use the secure manuscript import process to populate the repository.</p></div>
            @endforelse
        </div></section>
    </section>
@endsection
