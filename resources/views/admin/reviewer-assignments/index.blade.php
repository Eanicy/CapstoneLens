@extends('layouts.app', ['title' => 'Reviewer Assignments', 'console' => 'Administrator Console'])

@section('content')
    <section class="page-wide">
        <header class="page-header">
            <div>
                <h1 class="page-title">Reviewer assignments</h1>
                <p class="page-subtitle">Assign active faculty reviewers to submitted proposals.</p>
            </div>
        </header>

        @if (session('success'))
            <p class="notice notice-success">{{ session('success') }}</p>
        @endif

        <div class="list-stack">
            @forelse ($proposals as $proposal)
                <article class="card card-pad review-card">
                    <div class="review-card-head">
                        <div>
                            <h2>{{ $proposal->title ?: 'Untitled proposal' }}</h2>
                            <p>Submitted by {{ $proposal->owner?->name ?? 'Unassigned legacy record' }}</p>
                        </div>
                        <span class="badge">{{ str_replace('_', ' ', ucfirst($proposal->status)) }}</span>
                    </div>

                    @if ($proposal->reviewAssignments->isNotEmpty())
                        <p class="review-assignment-list">
                            Current reviewers:
                            {{ $proposal->reviewAssignments->map(fn ($assignment) => $assignment->reviewer?->name.' ('.$assignment->status.')')->implode(', ') }}
                        </p>
                    @endif

                    <form class="inline-form" method="POST" action="{{ route('admin.reviewer-assignments.store', $proposal) }}">
                        @csrf
                        <label>
                            <span class="sr-only">Faculty reviewer</span>
                            <select name="reviewer_id" required>
                                <option value="">Select faculty reviewer</option>
                                @foreach ($reviewers as $reviewer)
                                    <option value="{{ $reviewer->id }}">{{ $reviewer->name }} — {{ $reviewer->email }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button class="button button-primary" type="submit">Assign reviewer</button>
                    </form>
                    @error('reviewer_id')<p class="field-error">{{ $message }}</p>@enderror
                </article>
            @empty
                <article class="card card-pad empty-state">
                    <h2>No proposals await assignment</h2>
                    <p>Submitted and resubmitted proposals will appear here.</p>
                </article>
            @endforelse
        </div>
    </section>
@endsection
