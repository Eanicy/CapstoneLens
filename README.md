# CapstoneLens

CapstoneLens is a Laravel application for collecting capstone proposals, producing evidence-grounded qualitative assessments, and managing a protected published-manuscript repository.

## Proposal assessment

Students submit structured proposal fields, team roles/skills, and a required MP4, WebM, or MOV pitch of no more than three minutes. PDF and DOCX proposal documents are not part of the new assessment path. Drafts can be saved without a pitch; final submissions require a new or reusable pitch whose duration is verified before storage.

The application transcribes the pitch and uses its English translation where available. Pitch-derived evidence is labelled separately. The assessment never evaluates appearance, accent, confidence, voice quality, or production quality.

The new assessment is qualitative only. It reports an overall recommendation and findings for novelty, substantive development beyond CRUD, duration/scope, and team capacity. It does not generate or display scores, percentages, weights, or plagiarism probabilities.

## Research evidence

Each assessment retrieves a small, bounded evidence set from two independent collections:

- OpenAlex online academic works, using only concise technical/research query terms derived from proposal fields.
- Published CapstoneLens manuscripts (`workflow_status = published`) only.

Online and local comparisons are shown separately. Every source comparison identifies shared elements, meaningful differences, and the implication for novelty. A missing or unavailable provider produces a clearly labelled partial assessment; absence of search results is never treated as proof of novelty.

The new proposal path does not call `SimilarityAnalyzer`, `scripts/similarity.py`, staged similarity uploads, `SimilarityReport` records, scores, or feature matrices. The legacy similarity-report routes remain available for historical compatibility and final-manuscript workflow where authorized.

## Local AI runtime

The assessment default is `Qwen/Qwen3-1.7B` served as a 4-bit GGUF model by a persistent, localhost OpenAI-compatible `llama.cpp` server. The web request never loads full-precision Transformers weights. CPU operation is supported; GPU offloading is optional.

Recommended demonstration-laptop limits (Ryzen 5 3500U / 8 GB RAM):

- 8,192-token application context
- 800-token maximum output
- At most three online and three local sources
- One local assessment generation at a time
- Sequential pitch processing, retrieval, and generation

Do not download or commit model weights to this repository. Configure and benchmark the chosen GGUF separately, then start a persistent localhost server before submitting a proposal. The application validates generated JSON, retries malformed output once with a repair prompt, and falls back to deterministic qualitative wording if the server is unavailable.

## Requirements

- PHP 8.3+ and Composer
- Node.js and npm
- SQLite (`pdo_sqlite` and `sqlite3`)
- FFmpeg for mandatory video-duration verification and pitch transcription
- Poppler (`pdftoppm` and `pdfinfo`) for protected manuscript viewing
- A local `llama.cpp`-compatible server for real qualitative generation

## Installation

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
New-Item -ItemType File -Path database/database.sqlite -Force
php artisan migrate
php artisan db:seed --class=RolesAndPermissionsSeeder
npm install
npm run build
```

CapstoneLens uses `database/database.sqlite` locally. Keep database host credentials unset unless intentionally using another configured database.

## Configuration

Set executable paths only when they are not on `PATH`:

```env
FFMPEG_BINARY=C:/Path/To/ffmpeg.exe
PDFTOPPM_BINARY=C:/Path/To/pdftoppm.exe
PDFINFO_BINARY=C:/Path/To/pdfinfo.exe
```

Configure the local assessment runtime and OpenAlex through `.env`:

```env
ASSESSMENT_LLM_ENABLED=true
ASSESSMENT_LLM_RUNTIME=llama.cpp
ASSESSMENT_LLM_BASE_URL=http://127.0.0.1:8081/v1
ASSESSMENT_LLM_MODEL=Qwen/Qwen3-1.7B
ASSESSMENT_LLM_GGUF_MODEL=Qwen3-1.7B-Q4_K_M.gguf
ASSESSMENT_LLM_CONTEXT_TOKENS=8192
ASSESSMENT_LLM_MAX_OUTPUT_TOKENS=800
ASSESSMENT_LLM_TEMPERATURE=0

ACADEMIC_SEARCH_ENABLED=true
OPENALEX_API_KEY=
OPENALEX_BASE_URL=https://api.openalex.org
OPENALEX_TIMEOUT=8
OPENALEX_MAX_RESULTS=10
ACADEMIC_SEARCH_CACHE_HOURS=24
```

OpenAlex supports keyless development use. Supply `OPENALEX_API_KEY` only when deployment usage needs its applicable allowance; never commit the key. When OpenAlex is unavailable or rate-limited, assessment continues with local evidence where possible. If both evidence sources are unavailable, novelty is marked as insufficient evidence while other criteria may still use submitted proposal/pitch information.

## Roles and repository workflow

- Students create drafts, submit their own proposals, and view only their own assessments.
- Faculty view assigned proposals and record review decisions.
- Administrators manage users, roles, assignments, audit logs, and final manuscript intake.

Only accepted/published manuscripts are searchable as new assessment evidence. The protected repository viewer remains authorization-checked. Historical proposal documents and historical numerical/similarity records remain accessible through their authorized legacy routes.

## Run locally

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\serve-local.ps1
```

The supplied launcher starts the app at [http://127.0.0.1:8080](http://127.0.0.1:8080). Before real assessments, start the configured local inference server and manually verify an end-to-end pitch, retrieval, and assessment run on the target laptop.

## Verification

```powershell
php artisan migrate:status
php artisan test --compact
vendor\bin\pint --test --format agent
npm run build
```

The automated suite mocks external/model boundaries. Real-device verification still requires FFmpeg, an available localhost GGUF server, OpenAlex connectivity (or an intentional partial-result scenario), and a published local manuscript corpus.

## Security notes

OpenAlex receives only minimal technical/research terms, never team-member names, email addresses, video files, or full transcripts. Retrieved metadata and manuscript excerpts are untrusted evidence and are escaped in the UI. Private files remain outside `public/` and are served only through authorization-checked routes.

Never commit `.env`, API keys, private files, SQLite databases, model weights, or generated caches.
