@extends('layouts.app', ['title' => 'PDF Viewer', 'console' => 'Academic Console'])

@section('content')
    <section class="page-wide">
        <header class="page-header">
            <div>
                <a class="button" href="{{ $backUrl }}" style="margin-bottom: 18px;">
                    <span class="material-symbols-outlined">arrow_back</span>
                    {{ $backLabel }}
                </a>
                <h1 class="page-title">PDF Viewer</h1>
                <p class="page-subtitle">{{ $manuscript->title }}</p>
            </div>
            <div class="viewer-controls">
                <span class="viewer-page-label">
                    {{ $pageCount ? $pageCount.' pages' : 'Document preview' }}
                </span>
            </div>
        </header>

        <p class="viewer-protection-notice">
            <span class="material-symbols-outlined" aria-hidden="true">shield_lock</span>
            Watermarked, session-bound image preview. Extraction is discouraged and access is audited; screenshots and developer tools can still capture displayed pixels.
        </p>

        <article class="viewer-shell" data-protected-viewer tabindex="0" aria-label="Protected manuscript preview">
            <div class="viewer-pages">
                @for ($viewerPage = 1; $viewerPage <= max(1, $pageCount ?? 1); $viewerPage++)
                    <figure class="viewer-page">
                        <div class="viewer-page-protected">
                            <img
                                class="viewer-page-image"
                                src="{{ $pageUrl($viewerPage) }}"
                                alt="Rendered page {{ $viewerPage }} of {{ $manuscript->title }}"
                                draggable="false"
                                loading="lazy"
                            >
                            <span class="viewer-page-guard" aria-hidden="true"></span>
                        </div>
                        <figcaption>Page {{ $viewerPage }}</figcaption>
                    </figure>
                @endfor
            </div>
        </article>
    </section>

    <script>
        const protectedViewer = document.querySelector('[data-protected-viewer]');
        const preventViewerAction = (event) => event.preventDefault();

        ['contextmenu', 'dragstart', 'selectstart', 'copy'].forEach((eventName) => {
            protectedViewer?.addEventListener(eventName, preventViewerAction);
        });

        document.addEventListener('keydown', (event) => {
            if (!protectedViewer || (!protectedViewer.matches(':hover') && !protectedViewer.contains(document.activeElement))) {
                return;
            }

            const blockedShortcut = (event.ctrlKey || event.metaKey)
                && ['c', 'p', 's', 'u'].includes(event.key.toLowerCase());

            if (blockedShortcut) {
                event.preventDefault();
            }
        });
    </script>
@endsection
