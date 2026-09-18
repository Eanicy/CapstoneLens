@extends('layouts.app', ['title' => 'Audit Log', 'console' => 'Administrator Console'])

@section('content')
    <section class="page-wide">
        <header class="page-header">
            <div>
                <h1 class="page-title">Audit log</h1>
                <p class="page-subtitle">Security and review-workflow activity. Audit records do not include passwords, tokens, or review comments.</p>
            </div>
        </header>

        <div class="list-stack">
            @forelse ($logs as $log)
                <article class="card card-pad">
                    <div class="review-card-head">
                        <div>
                            <h2>{{ str($log->event)->replace('.', ' ')->headline() }}</h2>
                            <p>{{ $log->actor?->name ?? 'System or deleted account' }} · {{ $log->created_at?->format('M j, Y g:i A') }}</p>
                        </div>
                        <span class="status-badge">{{ $log->event }}</span>
                    </div>
                    @if ($log->metadata)
                        <dl class="detail-list">
                            @foreach ($log->metadata as $key => $value)
                                <div>
                                    <dt>{{ str($key)->replace('_', ' ')->headline() }}</dt>
                                    <dd>{{ is_array($value) ? json_encode($value, JSON_UNESCAPED_SLASHES) : (is_bool($value) ? ($value ? 'Yes' : 'No') : $value) }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                </article>
            @empty
                <article class="card card-pad empty-state"><h2>No audit records yet</h2><p>Security and review workflow actions will appear here.</p></article>
            @endforelse
        </div>

        <div class="pagination-links">{{ $logs->links() }}</div>
    </section>
@endsection
