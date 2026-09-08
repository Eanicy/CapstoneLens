@extends('layouts.app', ['title' => 'AI Similarity Analysis', 'console' => 'Academic Console'])

@section('content')
@php
$hasAnalysis = isset($analysis['score']);
$matches = $analysis['matches'] ?? [];
@endphp

<section class="page-wide">

    ```
    {{-- Page Header --}}
    <header class="page-header">
        <div>
            <h1 class="page-title">AI Similarity Analysis</h1>
            <p class="page-subtitle">
                {{ $hasAnalysis
                ? 'Local CPU analysis against '.$analysis['papers_analyzed'].' papers in the repository.'
                : 'Submit a document to begin local CPU analysis.'
            }}
            </p>
        </div>

        <div class="actions">
            <a class="button button-outline" href="{{ route('submit-idea') }}">
                Revise Idea
            </a>

            <button class="button button-primary" type="button">
                Submit to Faculty
            </button>
        </div>
    </header>


    {{-- Similarity Review --}}
    <article class="warning-panel card-pad" style="margin-top: 28px;">
        <h2>
            <span class="material-symbols-outlined">manage_search</span>
            Similarity Review
        </h2>

        <p style="font-size: 20px;">
            {{ $hasAnalysis
            ? 'The local transformer compared your uploaded document with every paper currently stored in the repository.'
            : 'No completed analysis is available for this page yet.'
        }}
        </p>

        <div class="insight-box" style="background: white;">
            <strong>Recommendation:</strong>

            <p style="margin-bottom: 0;">
                {{ $hasAnalysis
                ? 'Review the closest matches below. Similarity is an academic screening signal, not a plagiarism determination, and should be interpreted alongside the actual passages and citations.'
                : 'Return to Submit Idea, upload a document, and press Submit for AI Evaluation to generate results.'
            }}
            </p>
        </div>
    </article>


    {{-- Comparative Matrix --}}
    @if ($hasAnalysis && !empty($matches))
    <article class="card card-pad" style="margin-top: 28px;">

        <div class="page-header" style="margin-bottom: 18px;">
            <div>
                <h2 class="section-title">Comparative Matrix</h2>

                <p style="margin: 4px 0 0; color: var(--muted);">
                    A summary of the strongest detected similarities between your project
                    and previous repository projects.
                </p>
            </div>

            <span class="meta-label">
                {{ count($matches) }} projects reviewed
            </span>
        </div>

        <div style="overflow-x: auto; width: 100%;">
            <table style="
            width: 100%;
            border-collapse: collapse;
            min-width: 1050px;
            font-size: 14px;
        ">
                <thead>
                    <tr style="border-bottom: 2px solid var(--border);">
                        <th style="
                        text-align: left;
                        padding: 14px 12px;
                        min-width: 220px;
                    ">
                            Past Project
                        </th>

                        <th style="
                        text-align: center;
                        padding: 14px 12px;
                        min-width: 120px;
                    ">
                            Similarity
                        </th>

                        <th style="
                        text-align: left;
                        padding: 14px 12px;
                        min-width: 180px;
                    ">
                            Overlap Type
                        </th>

                        <th style="
                        text-align: left;
                        padding: 14px 12px;
                        min-width: 180px;
                    ">
                            Shared Concepts
                        </th>

                        <th style="
                        text-align: left;
                        padding: 14px 12px;
                        min-width: 180px;
                    ">
                            Matched Pages
                        </th>

                        <th style="
                        text-align: left;
                        padding: 14px 12px;
                        min-width: 300px;
                    ">
                            Key Distinction
                        </th>
                    </tr>
                </thead>

                <tbody>
                    @foreach ($matches as $match)
                    <tr style="border-bottom: 1px solid var(--border);">

                        {{-- Past Project --}}
                        <td style="
                        padding: 16px 12px;
                        vertical-align: top;
                    ">
                            <div>
                                <strong style="
                                display: block;
                                color: var(--primary);
                                line-height: 1.4;
                            ">
                                    {{ $match['title'] ?? 'Untitled Project' }}
                                </strong>

                                <span style="
                                display: block;
                                margin-top: 6px;
                                font-size: 12px;
                                color: var(--muted);
                            ">
                                    {{ $match['authors'] ?? 'Unknown authors' }}
                                </span>

                                @if (!empty($match['slug']))
                                <a
                                    href="{{ route('repository.show', $match['slug']) }}"
                                    style="
                                    display: inline-block;
                                    margin-top: 8px;
                                    font-size: 12px;
                                ">
                                    View manuscript
                                </a>
                                @endif
                            </div>
                        </td>


                        {{-- Similarity Percentage --}}
                        <td style="
                        padding: 16px 12px;
                        text-align: center;
                        vertical-align: top;
                    ">
                            <span class="badge badge-warning">
                                {{ $match['score'] ?? 0 }}%
                            </span>
                        </td>


                        {{-- Overlap Type --}}
                        <td style="
                        padding: 16px 12px;
                        vertical-align: top;
                    ">
                            @php
                            $category = $match['category'] ?? 'No meaningful overlap';

                            $categoryClass = $category === 'Strong topical overlap'
                            ? ''
                            : 'badge-warning';
                            @endphp

                            <span class="badge {{ $categoryClass }}">
                                {{ $category }}
                            </span>
                        </td>


                        {{-- Shared Concepts --}}
                        <td style="
                        padding: 16px 12px;
                        vertical-align: top;
                    ">
                            @if (!empty($match['shared_concepts']))
                            <div class="tag-row">
                                @foreach ($match['shared_concepts'] as $concept)
                                <span class="tag">
                                    {{ $concept }}
                                </span>
                                @endforeach
                            </div>
                            @else
                            <span style="color: var(--muted);">
                                No specific concepts identified
                            </span>
                            @endif
                        </td>


                        {{-- Matched Pages --}}
                        <td style="
                        padding: 16px 12px;
                        vertical-align: top;
                    ">
                            <div style="line-height: 1.7;">
                                <div>
                                    <strong>Your document:</strong><br>
                                    {{ $match['source_page'] ?? 'Matched passage' }}
                                </div>

                                <div style="margin-top: 8px;">
                                    <strong>Past project:</strong><br>
                                    {{ $match['reference_page'] ?? 'Matched passage' }}
                                </div>
                            </div>
                        </td>


                        {{-- Key Distinction --}}
                        <td style="
                        padding: 16px 12px;
                        vertical-align: top;
                        line-height: 1.6;
                    ">
                            {{ $match['key_distinction'] ?? 'No distinction information was generated.' }}
                        </td>

                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="insight-box" style="margin-top: 18px;">
            <strong>How to interpret this matrix</strong>

            <p style="margin-bottom: 0;">
                The matrix summarizes detected semantic and methodological relationships
                between the submitted project and previous repository projects.
                A higher similarity percentage indicates stronger semantic similarity,
                but does not by itself establish plagiarism or duplication.
                Review the matched passages and key distinctions before drawing conclusions.
            </p>
        </div>

    </article>
    @endif


    {{-- Top Similar Projects --}}
    <article class="card card-pad" style="margin-top: 28px;">

        <div class="page-header" style="margin-bottom: 18px;">
            <h2 class="section-title">Top Similar Projects</h2>

            <span class="meta-label">
                Found {{ count($matches) }} close matches
            </span>
        </div>

        <div class="list-stack">

            @foreach ($matches as $match)

            <div class="paper-card">

                {{-- Project Header --}}
                <div class="paper-top">

                    <div>
                        <span class="badge badge-warning">
                            {{ $match['score'] ?? 0 }}% Match
                        </span>

                        @if (isset($match['category']))
                        <span class="badge {{ $match['category'] === 'Strong topical overlap' ? '' : 'badge-warning' }}">
                            {{ $match['category'] }}
                        </span>
                        @endif

                        <h2 style="
                        margin-top: 12px;
                        color: var(--primary);
                    ">
                            {{ $match['title'] ?? 'Untitled Project' }}
                        </h2>

                        <p style="margin: 0;">
                            Authors: {{ $match['authors'] ?? 'Unknown authors' }}
                        </p>
                    </div>

                    <a
                        class="button"
                        href="{{ route('repository.show', $match['slug']) }}">
                        View Manuscript

                        <span class="material-symbols-outlined">
                            arrow_forward
                        </span>
                    </a>

                </div>


                {{-- Why It Is Similar --}}
                <div class="insight-box">

                    <strong>Why It Is Similar</strong>

                    <p class="match-reason">
                        {{ $match['reason'] ?? 'The local model found a related passage in this manuscript.' }}
                    </p>

                    @if (
                    ($match['category'] ?? null) === 'Strong topical overlap'
                    && !empty($match['shared_concepts'] ?? [])
                    )
                    <div class="tag-row" aria-label="Shared terms">

                        @foreach ($match['shared_concepts'] as $concept)
                        <span class="tag">
                            {{ $concept }}
                        </span>
                        @endforeach

                    </div>
                    @endif

                </div>


                {{-- Key Distinction --}}
                @if (!empty($match['key_distinction']))
                <div class="insight-box" style="margin-top: 12px;">

                    <strong>Key Distinction</strong>

                    <p style="margin-bottom: 0;">
                        {{ $match['key_distinction'] }}
                    </p>

                </div>
                @endif


                {{-- Matched Evidence --}}
                <div class="match-evidence">

                    <p>
                        <strong>
                            Your document,
                            {{ $match['source_page'] ?? 'matched passage' }}:
                        </strong>

                        &ldquo;{{ $match['source_excerpt'] ?? 'No readable source passage was found.' }}&rdquo;
                    </p>

                    <p>
                        <strong>
                            Repository manuscript,
                            {{ $match['reference_page'] ?? 'matched passage' }}:
                        </strong>

                        &ldquo;{{ $match['reference_excerpt'] ?? $match['excerpt'] ?? 'No readable reference passage was found.' }}&rdquo;
                    </p>

                </div>

            </div>

            @endforeach


            {{-- Empty State --}}
            @if (empty($matches))

            <p class="empty-state">
                {{ $hasAnalysis
                    ? 'No meaningful topical or methodological overlaps were found in the repository.'
                    : 'No analysis has been run yet.'
                }}
            </p>

            @endif

        </div>

    </article>
    ```

</section>
@endsection