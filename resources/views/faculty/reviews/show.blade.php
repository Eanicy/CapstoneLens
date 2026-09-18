@extends('layouts.app', ['title' => 'Review Proposal', 'console' => 'Faculty Review Console'])

@section('content')
    <section class="page-wide">
        <header class="page-header">
            <div>
                <a class="back-link" href="{{ route('faculty.reviews.index') }}">← Review queue</a>
                <h1 class="page-title">{{ $proposal->title ?: 'Untitled proposal' }}</h1>
                <p class="page-subtitle">{{ $proposal->owner?->name ?? 'Unknown student' }} · Review round {{ $assignment->review_round }}</p>
            </div>
            <span class="badge">{{ str_replace('_', ' ', ucfirst($proposal->status)) }}</span>
        </header>

        <div class="review-detail-grid">
            <article class="card card-pad">
                <h2 class="section-title">Proposal summary</h2>
                <dl class="review-summary">
                    <div><dt>Problem</dt><dd>{{ $proposal->problem }}</dd></div>
                    <div><dt>Existing solutions</dt><dd>{{ $proposal->existing_solutions }}</dd></div>
                    <div><dt>Research gap</dt><dd>{{ $proposal->research_gaps }}</dd></div>
                    <div><dt>Proposed solution</dt><dd>{{ $proposal->proposed_solution }}</dd></div>
                    <div><dt>Expected duration</dt><dd>{{ $proposal->expected_duration_weeks }} weeks</dd></div>
                </dl>

                @if ($proposal->latestAssessment)
                    <hr class="rule">
                    <h2 class="section-title">AI assessment snapshot</h2>
                    <p><strong>{{ $proposal->latestAssessment->overall_score }}/100</strong> · {{ $proposal->latestAssessment->decision }}</p>
                @endif

                @if ($proposal->documents->isNotEmpty() || $proposal->pitch)
                    <hr class="rule">
                    <h2 class="section-title">Submitted files</h2>
                    <div class="file-link-list">
                        @foreach ($proposal->documents as $document)
                            <a href="{{ route('proposal.documents.show', [$proposal, $document]) }}" target="_blank" rel="noopener">
                                {{ $document->original_filename }}
                            </a>
                        @endforeach
                        @if ($proposal->pitch)
                            <a href="{{ route('proposal.pitch.show', [$proposal, $proposal->pitch]) }}" target="_blank" rel="noopener">
                                {{ $proposal->pitch->original_filename }}
                            </a>
                        @endif
                    </div>
                @endif
            </article>

            <article class="card card-pad">
                <h2 class="section-title">Faculty decision</h2>
                @if ($review)
                    <p class="notice notice-success">You submitted this review on {{ $review->submitted_at->format('M j, Y g:i A') }}.</p>
                    <p><strong>Decision:</strong> {{ str_replace('_', ' ', ucfirst($review->decision)) }}</p>
                    <p>{{ $review->comments }}</p>
                @elseif ($assignment->status === 'assigned')
                    <form class="review-form" method="POST" action="{{ route('faculty.reviews.store', $proposal) }}">
                        @csrf
                        <label>
                            <span>Decision</span>
                            <select name="decision" required>
                                <option value="">Select a decision</option>
                                <option value="revision_requested">Request revisions</option>
                                <option value="approved">Approve proposal</option>
                                <option value="rejected">Reject proposal</option>
                            </select>
                            @error('decision')<small class="field-error">{{ $message }}</small>@enderror
                        </label>
                        <label>
                            <span>Faculty comments</span>
                            <textarea name="comments" rows="10" minlength="20" required>{{ old('comments') }}</textarea>
                            @error('comments')<small class="field-error">{{ $message }}</small>@enderror
                        </label>
                        @error('review')<small class="field-error">{{ $message }}</small>@enderror
                        <button class="button button-primary" type="submit">Submit faculty review</button>
                    </form>
                @else
                    <p>This assignment is not currently awaiting review.</p>
                @endif
            </article>
        </div>
    </section>
@endsection
