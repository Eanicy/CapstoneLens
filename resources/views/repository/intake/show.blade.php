@extends('layouts.app', ['title' => 'Review Final Manuscript', 'console' => 'Administrator Console'])

@section('content')
    <section class="page-wide">
        <header class="page-header">
            <div><a class="button" href="{{ route('repository.intake.index') }}" style="margin-bottom: 18px;"><span class="material-symbols-outlined">arrow_back</span>Back to queue</a><h1 class="page-title">{{ $manuscript->title }}</h1><p class="page-subtitle">{{ $manuscript->source_filename }} · private final-manuscript intake</p></div>
            <a class="button button-outline" href="{{ route('repository.viewer', $manuscript) }}"><span class="material-symbols-outlined">visibility</span>Preview manuscript</a>
            <span class="badge badge-primary">{{ str($manuscript->workflow_status)->replace('_', ' ')->title() }}</span>
        </header>

        @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
        @if ($errors->has('similarity'))<div class="alert alert-error">{{ $errors->first('similarity') }}</div>@endif
        @if ($errors->has('manuscript'))<div class="alert alert-error">{{ $errors->first('manuscript') }}</div>@endif
        @if ($errors->has('decision'))<div class="alert alert-error">{{ $errors->first('decision') }}</div>@endif

        <div class="detail-grid">
            <div class="list-stack" style="gap: 30px;">
                @if ($manuscript->workflow_status === \App\Models\Manuscript::STATUS_METADATA_REVIEW)
                    <form class="card card-pad form-stack" method="POST" action="{{ route('repository.intake.metadata', $manuscript) }}">
                        @csrf @method('PUT')
                        <h2 class="section-title">1. Verify metadata</h2>
                        <label><span class="meta-label">Title</span><input name="title" value="{{ old('title', $manuscript->title) }}" required></label>
                        <label><span class="meta-label">Authors</span><input name="authors" value="{{ old('authors', $manuscript->authors) }}" required></label>
                        <div class="dashboard-grid"><label><span class="meta-label">Published year</span><input type="number" name="published_year" value="{{ old('published_year', $manuscript->published_year) }}" min="1900" max="{{ now()->year + 1 }}"></label><label><span class="meta-label">Keywords</span><input name="keywords" value="{{ old('keywords', implode(', ', $manuscript->keywords ?? [])) }}" placeholder="Comma-separated"></label></div>
                        <label><span class="meta-label">Abstract</span><textarea name="abstract" rows="8" required>{{ old('abstract', $manuscript->abstract) }}</textarea></label>
                        <label><input type="checkbox" name="metadata_confirmed" value="1" @checked(old('metadata_confirmed')) required> <span>I reviewed the protected manuscript preview and confirm these metadata fields match the submitted PDF.</span></label>
                        @foreach (['title', 'authors', 'published_year', 'abstract', 'keywords', 'metadata_confirmed'] as $field) @error($field)<p class="field-error">{{ $message }}</p>@enderror @endforeach
                        <button class="button button-primary" type="submit">Verify metadata</button>
                    </form>
                @elseif ($manuscript->workflow_status === \App\Models\Manuscript::STATUS_SIMILARITY_REVIEW)
                    <article class="card card-pad"><h2 class="section-title">2. Run similarity review</h2><p>Choose either the trained from-scratch CNN or MiniLM. Each returns a similarity score, not an accuracy or plagiarism determination.</p><form method="POST" action="{{ route('repository.intake.similarity', $manuscript) }}">@csrf<div class="actions"><button class="button button-primary" name="model" value="cnn" type="submit">Run from-scratch CNN</button><button class="button button-outline" name="model" value="minilm" type="submit">Run MiniLM</button></div></form></article>
                @elseif ($manuscript->workflow_status === \App\Models\Manuscript::STATUS_AWAITING_DECISION)
                    @php($check = $manuscript->latestSimilarityCheck)
                    @php($topMatches = $check?->matches ?? [])
                    @php($otherMatches = $check?->other_matches ?? [])
                    <article class="card card-pad"><h2 class="section-title">3. Review similarity evidence</h2><div class="metric-grid"><article class="metric"><span>Similarity index</span><strong>{{ $check?->score ?? 0 }}%</strong></article><article class="metric"><span>Published manuscripts analyzed</span><strong>{{ $check?->papers_analyzed ?? 0 }}</strong></article></div>
                        @if ($check?->score_components['weights'] ?? false)<p class="meta-label" style="margin-top: 16px;">{{ $check->algorithm_version }}: {{ $check->score_components['weights']['model'] ?? 0 }}% document-model score · {{ $check->score_components['weights']['passage'] ?? 0 }}% best-passage score</p>@endif
                        <h3 style="margin-top: 20px;">Top 10 local similarity matches</h3><div class="list-stack" style="margin-top: 12px;">@forelse($topMatches as $match)<div class="insight-box"><strong>{{ $match['title'] ?? 'Matched manuscript' }}</strong><br>{{ $match['score'] ?? 0 }}% similarity · {{ $match['excerpt'] ?? 'No excerpt returned.' }}</div>@empty <p>No matches were returned.</p>@endforelse</div>
                        @if (count($otherMatches) > 0)<details style="margin-top: 20px;"><summary><strong>Other local manuscripts ({{ count($otherMatches) }})</strong> — lower-ranked candidates outside the top 10</summary><div class="list-stack" style="margin-top: 12px;">@foreach($otherMatches as $match)<div class="insight-box"><strong>{{ $match['title'] ?? 'Matched manuscript' }}</strong><br>{{ $match['model_similarity_score'] ?? $match['score'] ?? 0 }}% similarity score · {{ $match['excerpt'] ?? 'No excerpt returned.' }}<p class="form-hint">Not individually passage-reranked.</p></div>@endforeach</div></details>@endif
                    </article>
                    <form class="card card-pad form-stack" method="POST" action="{{ route('repository.intake.decision', $manuscript) }}">@csrf<h2 class="section-title">4. Make publication decision</h2><div class="actions"><button class="button button-primary" name="decision" value="accept" type="submit">Accept and publish</button><button class="button button-outline" name="decision" value="reject" type="submit">Reject manuscript</button></div><label><span class="meta-label">Reason if rejecting</span><textarea name="rejection_reason" rows="4" placeholder="Required when rejecting; preserved privately in the workflow record.">{{ old('rejection_reason') }}</textarea></label>@error('rejection_reason')<p class="field-error">{{ $message }}</p>@enderror</form>
                @else
                    <article class="card card-pad"><h2 class="section-title">Decision recorded</h2><p>Rejected on {{ $manuscript->decided_at?->format('M j, Y g:i A') }}. This PDF remains private and is not included in repository search or similarity comparisons.</p>@if($manuscript->rejection_reason)<div class="insight-box">{{ $manuscript->rejection_reason }}</div>@endif</article>
                @endif
            </div>
            <aside class="list-stack" style="gap: 30px;"><article class="card card-pad"><h2 class="meta-label">Workflow record</h2><hr class="rule" style="margin: 18px 0;"><div class="list-stack"><p><strong>Uploaded by</strong><br>{{ $manuscript->submittedBy?->name ?? 'System import' }}</p><p><strong>Uploaded</strong><br>{{ $manuscript->submitted_at?->format('M j, Y g:i A') ?? 'Not recorded' }}</p><p><strong>File size</strong><br>{{ number_format($manuscript->file_size / 1024 / 1024, 2) }} MB</p><p><strong>Metadata verified</strong><br>{{ $manuscript->metadata_verified_at?->format('M j, Y g:i A') ?? 'Pending' }}</p><p><strong>Checksum</strong><br><span style="word-break: break-all;">{{ $manuscript->checksum }}</span></p></div></article></aside>
        </div>
    </section>
@endsection
