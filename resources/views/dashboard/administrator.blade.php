@extends('layouts.app', ['title' => 'Administrator Dashboard', 'console' => 'Administrator Console'])

@section('content')
    <section class="page-wide">
        <header class="page-header"><div><h1 class="page-title">Administrator dashboard</h1><p class="page-subtitle">Manage access, faculty workflow, and repository operations.</p></div><div class="actions"><a class="button button-outline" href="{{ route('admin.users.index') }}">Manage users</a><a class="button button-outline" href="{{ route('admin.roles.index') }}">Roles</a><a class="button button-outline" href="{{ route('admin.audit-logs.index') }}">Audit log</a><a class="button button-primary" href="{{ route('admin.reviewer-assignments.index') }}">Assign reviewers</a></div></header>
        <div class="metric-grid">
            <article class="card card-pad"><span class="meta-label">User accounts</span><strong class="metric-value">{{ $userCount }}</strong></article>
            <article class="card card-pad"><span class="meta-label">Proposals</span><strong class="metric-value">{{ $proposalCount }}</strong></article>
            <article class="card card-pad"><span class="meta-label">Awaiting assignment</span><strong class="metric-value">{{ $awaitingAssignmentCount }}</strong></article>
            <article class="card card-pad"><span class="meta-label">Under review</span><strong class="metric-value">{{ $reviewCount }}</strong></article>
            <article class="card card-pad"><span class="meta-label">Manuscripts</span><strong class="metric-value">{{ $manuscriptCount }}</strong></article>
        </div>
    </section>
@endsection
