@extends('layouts.app', ['title' => 'Submit Capstone Idea', 'console' => 'Student Console'])

@section('content')
    @php($hasExistingPitch = $proposal?->pitch()->exists() ?? false)
    <section class="page-wide">
        <header class="page-header">
            <div>
                <h1 class="page-title">Submit Capstone Idea</h1>
                <p class="page-subtitle">Detail your research proposal for AI preliminary evaluation.</p>
            </div>
        </header>

        @if (session('success'))
            <div class="insight-box" role="status">{{ session('success') }}</div>
        @endif
        <div id="form-errors" class="warning-panel" role="alert" @if (! $errors->any()) hidden @endif>
            <strong>Complete the following before submitting for AI assessment:</strong>
            <ul id="form-error-list">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        <form id="proposal-form" class="card card-pad form-card" action="{{ route('proposal.submit') }}" method="POST" enctype="multipart/form-data" novalidate>
            @csrf
            <p class="page-subtitle">All proposal, team, and pitch fields are required for final submission. Save Draft may remain incomplete.</p>
            <p class="form-hint">Your entered proposal details and pitch transcript are used for assessment. Only minimal technical search terms are sent to an academic metadata provider.</p>
            <div class="form-grid">
                <div class="field full">
                    <label for="title">Project Title</label>
                    <input id="title" name="title" type="text" value="{{ old('title', $proposal?->title) }}" placeholder="Enter a descriptive title for your research">
                </div>
                <div class="field full">
                    <label for="problem">Problem Statement</label>
                    <textarea id="problem" name="problem" placeholder="Describe the specific problem your capstone aims to solve...">{{ old('problem', $proposal?->problem) }}</textarea>
                </div>
                <div class="field full">
                    <label for="existing_solutions">Existing Solutions</label>
                    <textarea id="existing_solutions" name="existing_solutions" placeholder="Describe current solutions, tools, or research approaches...">{{ old('existing_solutions', $proposal?->existing_solutions) }}</textarea>
                </div>
                <div class="field full">
                    <label for="research_gaps">Research or Practice Gaps</label>
                    <textarea id="research_gaps" name="research_gaps" placeholder="Explain what current solutions do not address...">{{ old('research_gaps', $proposal?->research_gaps) }}</textarea>
                </div>
                <div class="field">
                    <label for="objectives">Key Objectives</label>
                    <textarea id="objectives" name="objectives" placeholder="1.&#10;2.&#10;3.">{{ old('objectives', $proposal?->objectives) }}</textarea>
                </div>
                <div class="field">
                    <label for="proposed_solution">Proposed Solution</label>
                    <textarea id="proposed_solution" name="proposed_solution" placeholder="Outline how you intend to solve the stated problem...">{{ old('proposed_solution', $proposal?->proposed_solution) }}</textarea>
                </div>
                <div class="field">
                    <label for="target_users">Target Users / Demographics</label>
                    <input id="target_users" name="target_users" type="text" value="{{ old('target_users', $proposal?->target_users) }}" placeholder="e.g., University Students, Local Businesses">
                </div>
                <div class="field">
                    <label for="technologies">Proposed Technologies</label>
                    <input id="technologies" name="technologies" type="text" value="{{ old('technologies', $proposal?->technologies) }}" placeholder="e.g., React, Python, TensorFlow">
                </div>
                <div class="field">
                    <label for="methodology">Methodology</label>
                    <textarea id="methodology" name="methodology" placeholder="Describe the research or development methodology...">{{ old('methodology', $proposal?->methodology) }}</textarea>
                </div>
                <div class="field">
                    <label for="expected_duration_weeks">Expected Duration (weeks)</label>
                    <input id="expected_duration_weeks" name="expected_duration_weeks" type="number" min="1" max="260" value="{{ old('expected_duration_weeks', $proposal?->expected_duration_weeks) }}" placeholder="e.g., 16">
                </div>
            </div>

            <hr class="rule">

            <section>
                <div class="page-header" style="margin: 0 0 18px;">
                    <div>
                        <h2 class="section-title">Team Members and Skills</h2>
                        <p class="page-subtitle">Add each member and as many skills as needed.</p>
                    </div>
                    <button class="button" type="button" id="add-member"><span class="material-symbols-outlined">person_add</span>Add Member</button>
                </div>
                <div id="team-members" class="list-stack">
                    @forelse ($proposal?->teamMembers ?? [] as $memberIndex => $member)
                        <div class="paper-card team-member-row">
                            <div class="form-grid">
                                <div class="field"><label>Member name</label><input name="members[{{ $memberIndex }}][name]" value="{{ $member->name }}" required></div>
                                <div class="field"><label>Role</label><input name="members[{{ $memberIndex }}][role]" value="{{ $member->role }}" placeholder="e.g., Backend developer"></div>
                                <div class="field full"><label>Skills (comma separated)</label><input name="members[{{ $memberIndex }}][skills_text]" value="{{ $member->skills->pluck('name')->join(', ') }}" placeholder="e.g., Laravel, Python, UI/UX" required></div>
                            </div>
                            <button class="button button-outline remove-member" type="button">Remove member</button>
                        </div>
                    @empty
                        <div class="paper-card team-member-row">
                            <div class="form-grid">
                                <div class="field"><label>Member name</label><input name="members[0][name]" placeholder="Full name" required></div>
                                <div class="field"><label>Role</label><input name="members[0][role]" placeholder="e.g., Backend developer"></div>
                                <div class="field full"><label>Skills (comma separated)</label><input name="members[0][skills_text]" placeholder="e.g., Laravel, Python, UI/UX" required></div>
                            </div>
                            <button class="button button-outline remove-member" type="button">Remove member</button>
                        </div>
                    @endforelse
                </div>
            </section>

            <hr class="rule">

            <section>
                <h2 class="section-title">Supporting Materials</h2>
                <div class="upload-grid" style="margin-top: 24px;">
                    <div class="upload-panel">
                        <div>
                            <span class="material-symbols-outlined" style="color: var(--primary); font-size: 54px;">videocam</span>
                            <h3>Three-minute Video Pitch</h3>
                            <p>Upload an MP4, WebM, or MOV video of no more than 3 minutes. Duration is verified before submission.</p>
                            <label class="button" for="pitch"><span class="material-symbols-outlined">upload</span>Choose Pitch</label>
                            <input id="pitch" name="pitch" type="file" accept="video/mp4,video/webm,video/quicktime,.mp4,.webm,.mov" hidden>
                            <p id="pitch-name" class="form-hint">{{ $hasExistingPitch ? 'Current pitch will be reused unless you choose a replacement.' : 'No pitch selected' }}</p>
                            @error('pitch')
                                <p class="field-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>
            </section>

            <hr class="rule">

            <div class="page-header" style="margin: 0;">
                <button class="button" type="reset">Clear Form</button>
                <div class="actions">
                    <button class="button button-outline" type="submit" formaction="{{ route('proposal.draft') }}">Save Draft</button>
                    <button id="submit-ai" class="button button-primary" type="submit">
                        <span class="material-symbols-outlined">psychology</span>
                        Submit for AI Evaluation
                    </button>
                </div>
            </div>
        </form>
    </section>

    <section id="analysis-loading" class="analysis-loading" hidden aria-live="assertive" aria-busy="true" role="status">
        <div class="analysis-loading-panel">
            <div class="analysis-loading-meta">
                <span class="analysis-loading-badge"><span class="material-symbols-outlined">sync</span>In progress</span>
                <span id="analysis-elapsed">Elapsed 00:00</span>
            </div>
            <div class="analysis-loader" aria-hidden="true">
                <span class="material-symbols-outlined">psychology</span>
            </div>
            <p class="eyebrow">Local AI Review</p>
            <h2>Assessing your proposal</h2>
            <p class="analysis-loading-intro">CapstoneLens is preparing an evidence-grounded qualitative assessment using your proposal, pitch, and research evidence.</p>
            <p id="analysis-loading-message" class="analysis-loading-message">Saving your proposal and team details...</p>
            <div class="analysis-progress-track" aria-hidden="true"><span id="analysis-progress-bar"></span></div>
            <div class="analysis-stage-list" aria-label="Evaluation progress">
                <div class="analysis-stage is-active" data-stage="0">
                    <span class="material-symbols-outlined">save</span>
                    <span>Saving proposal and team details</span>
                </div>
                <div class="analysis-stage" data-stage="1">
                    <span class="material-symbols-outlined">videocam</span>
                    <span>Processing the video pitch</span>
                </div>
                <div class="analysis-stage" data-stage="2">
                    <span class="material-symbols-outlined">library_books</span>
                    <span>Searching academic research</span>
                </div>
                <div class="analysis-stage" data-stage="3">
                    <span class="material-symbols-outlined">task_alt</span>
                    <span>Searching the local manuscript repository</span>
                </div>
                <div class="analysis-stage" data-stage="4">
                    <span class="material-symbols-outlined">task_alt</span>
                    <span>Preparing the qualitative assessment</span>
                </div>
            </div>
            <p class="analysis-loading-note">Please keep this tab open while the pitch and evidence are processed.</p>
        </div>
    </section>

    <script>
        (() => {
            const form = document.getElementById('proposal-form');
            const formErrors = document.getElementById('form-errors');
            const formErrorList = document.getElementById('form-error-list');
            const submit = document.getElementById('submit-ai');
            const pitchInput = document.getElementById('pitch');
            const pitchName = document.getElementById('pitch-name');
            const addMember = document.getElementById('add-member');
            const teamMembers = document.getElementById('team-members');
            let memberIndex = teamMembers.querySelectorAll('.team-member-row').length;

            addMember.addEventListener('click', () => {
                const row = document.createElement('div');
                row.className = 'paper-card team-member-row';
                row.innerHTML = `<div class="form-grid"><div class="field"><label>Member name</label><input name="members[${memberIndex}][name]" placeholder="Full name"></div><div class="field"><label>Role</label><input name="members[${memberIndex}][role]" placeholder="e.g., Backend developer"></div><div class="field full"><label>Skills (comma separated)</label><input name="members[${memberIndex}][skills_text]" placeholder="e.g., Laravel, Python, UI/UX"></div></div><button class="button button-outline remove-member" type="button">Remove member</button>`;
                teamMembers.appendChild(row);
                memberIndex++;
            });

            teamMembers.addEventListener('click', (event) => {
                const remove = event.target.closest('.remove-member');
                if (remove) remove.closest('.team-member-row').remove();
            });
            const loading = document.getElementById('analysis-loading');
            const loadingMessage = document.getElementById('analysis-loading-message');
            const loadingProgress = document.getElementById('analysis-progress-bar');
            const elapsed = document.getElementById('analysis-elapsed');
            const loadingStages = [...loading.querySelectorAll('.analysis-stage')];
            let loadingTimer;
            let elapsedTimer;

            pitchInput.addEventListener('change', () => {
                const file = pitchInput.files[0];
                pitchName.textContent = file ? `${file.name} selected` : 'No pitch selected';
            });

            const showValidationErrors = (errors = {}) => {
                const messages = Object.values(errors).flat();
                formErrorList.replaceChildren(...messages.map((error) => {
                    const item = document.createElement('li');
                    item.textContent = error;
                    return item;
                }));
                formErrors.hidden = messages.length === 0;
                if (messages.length > 0) formErrors.scrollIntoView({ behavior: 'smooth', block: 'center' });
            };

            const showAnalysisLoading = () => {
                const messages = [
                    'Saving your proposal and team details...',
                    'Processing the video pitch...',
                    'Searching academic research...',
                    'Searching the local manuscript repository...',
                    'Preparing your qualitative assessment...',
                ];
                const progressValues = [15, 35, 55, 75, 90];
                let activeStage = 0;
                const startedAt = Date.now();

                const renderStage = () => {
                    loadingMessage.textContent = messages[activeStage];
                    loadingProgress.style.width = progressValues[activeStage] + '%';
                    loadingStages.forEach((stage, index) => {
                        stage.classList.toggle('is-active', index === activeStage);
                        stage.classList.toggle('is-complete', index < activeStage);
                    });
                };

                renderStage();
                loading.hidden = false;
                document.body.classList.add('is-analysis-loading');
                elapsedTimer = window.setInterval(() => {
                    const seconds = Math.floor((Date.now() - startedAt) / 1000);
                    const minutes = Math.floor(seconds / 60).toString().padStart(2, '0');
                    const remainder = (seconds % 60).toString().padStart(2, '0');
                    elapsed.textContent = 'Elapsed ' + minutes + ':' + remainder;
                }, 1000);
                loadingTimer = window.setInterval(() => {
                    activeStage = Math.min(activeStage + 1, messages.length - 1);
                    renderStage();
                }, 4500);
            };

            const hideAnalysisLoading = () => {
                window.clearInterval(loadingTimer);
                window.clearInterval(elapsedTimer);
                loading.hidden = true;
                document.body.classList.remove('is-analysis-loading');
            };

            form.addEventListener('submit', (event) => {
                if (event.submitter?.formAction?.includes('/draft')) return;
                event.preventDefault();

                showValidationErrors();
                submit.disabled = true;
                showAnalysisLoading();
                loadingMessage.textContent = 'Saving your proposal and starting the assessment...';

                const request = new XMLHttpRequest();
                request.open('POST', form.action);
                request.setRequestHeader('Accept', 'application/json');
                request.addEventListener('load', () => {
                    let response = {};
                    try {
                        response = JSON.parse(request.responseText);
                    } catch (_) {
                        // The API should always return JSON, but retain a safe fallback for an interrupted response.
                    }

                    if (request.status >= 200 && request.status < 300 && response.redirect) {
                        window.location.assign(response.redirect);
                        return;
                    }

                    submit.disabled = false;
                    hideAnalysisLoading();
                    showValidationErrors(response.errors);
                });
                request.addEventListener('error', () => {
                    submit.disabled = false;
                    hideAnalysisLoading();
                });
                const evaluationData = new FormData(form);
                request.send(evaluationData);
            });
        })();
    </script>
@endsection
