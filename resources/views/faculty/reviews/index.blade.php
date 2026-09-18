@extends('layouts.app', ['title' => 'Faculty Review Queue', 'console' => 'Faculty Review Console'])

@section('content')
    <section class="page-wide">
        <header class="page-header">
            <div>
                <h1 class="page-title">My review queue</h1>
                <p class="page-subtitle">Review only proposals assigned to your faculty account.</p>
            </div>
        </header>

        @if (session('success'))
            <p class="notice notice-success">{{ session('success') }}</p>
        @endif

        <div class="list-stack">
            @forelse ($assignments as $assignment)
                <article class="card card-pad review-card">
                    <div class="review-card-head">
                        <div>
                            <h2>{{ $assignment->proposal->title ?: 'Untitled proposal' }}</h2>
                            <p>{{ $assignment->proposal->owner?->name ?? 'Unknown student' }} · Round {{ $assignment->review_round }}</p>
                        </div>
                        <span class="badge">{{ ucfirst($assignment->status) }}</span>
                    </div>
                    @if ($assignment->proposal->latestAssessment)
                        <p>Latest AI assessment: <strong>{{ $assignment->proposal->latestAssessment->overall_score }}/100</strong></p>
                    @endif
                    <a class="button button-outline" href="{{ route('faculty.reviews.show', $assignment->proposal) }}">
                        {{ $assignment->status === 'assigned' ? 'Review proposal' : 'View review' }}
                    </a>
                </article>
            @empty
                <article class="card card-pad empty-state">
                    <h2>Your review queue is empty</h2>
                    <p>Assignments from an administrator will appear here.</p>
                </article>
            @endforelse
        </div>
    </section>
@endsection
