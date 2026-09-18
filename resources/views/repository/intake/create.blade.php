@extends('layouts.app', ['title' => 'Upload Final Manuscript', 'console' => 'Administrator Console'])

@section('content')
    <section class="page-narrow">
        <header class="page-header"><div><a class="button" href="{{ route('repository.intake.index') }}" style="margin-bottom: 18px;"><span class="material-symbols-outlined">arrow_back</span>Back to queue</a><h1 class="page-title">Upload final manuscript</h1><p class="page-subtitle">The PDF is held in private storage and is not searchable or visible to repository readers until accepted.</p></div></header>
        <form class="card card-pad form-stack" method="POST" action="{{ route('repository.intake.store') }}" enctype="multipart/form-data">
            @csrf
            <label><span class="meta-label">Final manuscript PDF</span><input type="file" name="manuscript" accept="application/pdf,.pdf" required></label>
            @error('manuscript')<p class="field-error">{{ $message }}</p>@enderror
            <div class="insight-box">Next: verify the title, authors, year, abstract, and keywords; then run similarity review before making a publication decision.</div>
            <div class="actions"><a class="button" href="{{ route('repository.intake.index') }}">Cancel</a><button class="button button-primary" type="submit">Store and verify metadata</button></div>
        </form>
    </section>
@endsection
