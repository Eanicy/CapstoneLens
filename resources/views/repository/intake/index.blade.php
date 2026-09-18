@extends('layouts.app', ['title' => 'Final Manuscript Queue', 'console' => 'Administrator Console'])

@section('content')
    <section class="page-wide">
        <header class="page-header">
            <div>
                <h1 class="page-title">Final manuscript queue</h1>
                <p class="page-subtitle">Private intake, metadata verification, similarity review, and publication decisions.</p>
            </div>
            <a class="button button-primary" href="{{ route('repository.intake.create') }}"><span class="material-symbols-outlined">upload_file</span>Upload final manuscript</a>
        </header>

        <section class="card card-pad">
            <div class="list-stack">
                @forelse ($manuscripts as $manuscript)
                    @php
                        $labels = [
                            \App\Models\Manuscript::STATUS_METADATA_REVIEW => 'Metadata review',
                            \App\Models\Manuscript::STATUS_SIMILARITY_REVIEW => 'Similarity review',
                            \App\Models\Manuscript::STATUS_AWAITING_DECISION => 'Awaiting decision',
                            \App\Models\Manuscript::STATUS_REJECTED => 'Rejected',
                        ];
                    @endphp
                    <article class="submission-row">
                        <div>
                            <div class="tag-row"><h3 style="margin: 0;">{{ $manuscript->title }}</h3><span class="badge {{ $manuscript->workflow_status === \App\Models\Manuscript::STATUS_REJECTED ? 'badge-warning' : 'badge-primary' }}">{{ $labels[$manuscript->workflow_status] }}</span></div>
                            <p>{{ $manuscript->source_filename }} · submitted {{ $manuscript->submitted_at?->diffForHumans() ?? 'date unavailable' }}@if($manuscript->latestSimilarityCheck) · similarity {{ $manuscript->latestSimilarityCheck->score }}%@endif</p>
                        </div>
                        <a class="button button-outline" href="{{ route('repository.intake.show', $manuscript) }}">Review</a>
                    </article>
                @empty
                    <div class="empty-state"><h2>No final manuscripts awaiting review.</h2><p>Accepted manuscripts appear in the searchable repository; rejected files remain private with their audit record.</p></div>
                @endforelse
            </div>

            @if ($manuscripts->hasPages())
                <div class="pagination-wrap">{{ $manuscripts->links() }}</div>
            @endif
        </section>
    </section>
@endsection
