# CapstoneLens project pipeline

This guide describes the current proposal-submission and qualitative RAG assessment path. It follows the application from a student's submission through retrieval, local model generation, and saved results. The legacy similarity-report workflow is separate.

## End-to-end overview

```mermaid
flowchart TD
    A[Student submits proposal and pitch] --> B[Validate and save proposal]
    B --> C[Verify pitch duration and transcribe pitch]
    C --> D[Build focused OpenAlex queries]
    D --> E[Search OpenAlex: up to 4 x 25 works]
    C --> F[Load up to 100 published local manuscripts]
    E --> G[Normalize and deduplicate candidates]
    F --> G
    G --> H[Rank and rerank with lexical evidence]
    H --> I[Select proposal-aware sentences from full abstracts]
    I --> J[Build assessment context: up to 10 online + 10 local sources]
    J --> K[Local Qwen model via llama.cpp]
    K --> L{Valid assessment JSON and source IDs?}
    L -->|Yes| M[Save assessment, research sources, metadata]
    L -->|Repair once| K
    L -->|Unavailable or invalid| N[Deterministic qualitative fallback]
    N --> M
    M --> O[Authorized assessment result page]
```

## 1. Submission and pitch processing

The authenticated student submits the proposal through `POST /submit-idea/submit`. The controller validates the proposal fields, team members and skills, and a video pitch. Final submission requires a readable MP4, WebM, or MOV pitch of at most three minutes. Proposal and pitch files use private storage.

Before assessment, the pitch processor verifies duration and transcribes the pitch when a pitch is attached. The assessment context uses the English transcript when available, otherwise the transcript, and labels it as pitch-derived evidence. Missing transcription is represented explicitly; the model is instructed not to infer pitch-only claims. The system does not assess a student's appearance, accent, confidence, voice, or production quality.

Relevant code: `ProposalController`, `PitchProcessor`, `PrivateFileStorage`, and `AssessmentAnalyzer`.

## 2. Retrieval and candidate limits

`AssessmentResearchRetriever` builds up to four short OpenAlex queries from technical and research terms in the proposal. Each query requests up to 25 works, for a maximum of 100 raw online candidates before deduplication. OpenAlex abstracts are reconstructed from their inverted index.

In parallel, `LocalManuscriptRetriever` ranks every published CapstoneLens manuscript lexically before retaining up to 100 candidates. Draft and unpublished records are excluded. Older published manuscripts remain eligible.

`ResearchResultRanker` normalizes, deduplicates, and lexically ranks both collections. `AcademicResearchReranker` applies lexical reranking to up to 50 candidates per collection. Up to 10 results from each collection are kept as primary evidence; as many as 90 lower-ranked results from each collection are saved separately for the expandable results lists. Zero-overlap candidates are not presented as research matches.

The counts are upper bounds. Search limits, duplicates, missing abstracts, unavailable providers, and the size of the local repository can reduce them.

## 3. Proposal-aware evidence compression

For primary sources, the system retains the full abstract alongside the existing short display excerpt. The Python reranking process lexically compares sentences from each full abstract with proposal fields such as the problem, proposed solution, method, research gap, target users, technologies, objectives, and title. A deterministic selector uses these relevance scores to choose original sentences within the configured per-source byte budget. It favors coverage across proposal fields, penalizes repeated wording, and keeps selected sentences in source order. Recognizable references to an earlier sentence and adjacent qualifications are grouped together when possible.

Selected text is not rewritten. The returned spans include Unicode character offsets into the original abstract and the field each sentence matched. PHP verifies each selected span against the original abstract and enforces the byte cap before passing it to the model. Invalid, missing, or oversized selections fall back to the previous short excerpt. Compression failure does not remove a source from the ranking.

This is a RECOMP-inspired extractive selector; it is not a trained RECOMP model. Similarity is not a confidence score or proof that a paper supports a claim. Abstract sentence boundaries and qualification detection are heuristic, and the evidence covers abstracts rather than complete papers.

Relevant code: `ResearchResultRanker`, `AcademicResearchReranker`, `scripts/rerank_academic_research.py`, `scripts/evidence_compression.py`, and `AssessmentEvidenceCompressor`.

## 4. Assessment context and model input

`AssessmentContextBuilder` assembles:

- Proposal fields and team roles/skills.
- The labelled pitch transcript, if available.
- Up to 10 OpenAlex sources.
- Up to 10 local manuscript sources.
- Retrieval warnings and metadata.

Each primary source includes identifiers, bibliographic information, a short evidence excerpt, and the compression audit status. Full abstracts and source-offset spans are not included in the model prompt. The assessment prompt instructs the model to compare online literature and local manuscripts separately, use only supplied source IDs, explain both similarities and differences, and treat missing details as insufficient evidence rather than proof of novelty.

## 5. Local LLM generation and fallback

`LocalAssessmentModel` sends the context to a localhost OpenAI-compatible `llama.cpp` server running the configured Qwen GGUF model. The defaults are Qwen3-1.7B, an 8,192-token application context setting, and a maximum 800-token response. Generation is serialized with a cache lock.

The expected response is qualitative JSON covering recommendation, novelty, development beyond CRUD, duration/scope, team capacity, strengths, risks, recommendations, source comparisons, and warnings. The application validates the JSON shape and restricts citations to retrieved source IDs. If the first response is invalid, it asks for one corrected response. If the service is unavailable or both responses are invalid, it returns a deterministic qualitative fallback and records a warning.

**The application does not currently count the complete serialized prompt against the 8,192-token context setting.** The compression limit applies per source, so ten online and ten local excerpts can still contribute substantial input alongside proposal text, pitch, metadata, and instructions. Treat the configured context as a model/server limit, not a verified application-level prompt budget.

## 6. Persistence and result display

The controller creates a `ProposalAssessment` record containing the recommendation, criteria, strengths, risks, recommendations, online and local sources, retrieval metadata, warnings, and compression audit information for primary evidence. It then redirects the student to the authorized assessment result page. Source IDs and URLs connect findings to the listed research evidence.

## Configuration

Assessment and retrieval settings live in `config/services.php` and are set through `.env`:

| Setting | Default | Purpose |
|---|---:|---|
| `ASSESSMENT_LLM_ENABLED` | `true` | Enable local assessment generation. |
| `ASSESSMENT_LLM_BASE_URL` | `http://127.0.0.1:8081/v1` | Local OpenAI-compatible server. |
| `ASSESSMENT_LLM_MODEL` | `Qwen/Qwen3-1.7B` | Model identifier sent to the server. |
| `ASSESSMENT_LLM_CONTEXT_TOKENS` | `8192` | Configured model context setting; not a whole-prompt count. |
| `ASSESSMENT_LLM_MAX_OUTPUT_TOKENS` | `800` | Maximum generated answer tokens. |
| `ACADEMIC_SEARCH_ENABLED` | `true` | Enable OpenAlex search. |
| `OPENALEX_MAX_RESULTS` | `25` | Requested works per OpenAlex query. |
| `ASSESSMENT_RESEARCH_RERANK_LIMIT` | `50` | Lexical reranking limit per source collection. |
| `ASSESSMENT_RESEARCH_RERANKER_ENABLED` | `true` | Enable local lexical reranking. |
| `ASSESSMENT_COMPRESSION_ENABLED` | `true` | Enable extractive selection for primary evidence. |
| `ASSESSMENT_COMPRESSION_MAX_BYTES` | `600` | Per-source evidence byte cap, clamped by code to 64–600. |

If lexical reranking is disabled, the Python compression step is skipped and the existing excerpt is used. Setting `ASSESSMENT_COMPRESSION_ENABLED=false` also restores excerpt-based evidence without changing which sources are retrieved. Pretrained or unknown retrieval backend requests are rejected; the production backend is `lexical`. The from-scratch CNN route requires its explicit experimental switch and checkpoint paths.

## Testing the pipeline

Run the Python selector tests:

```powershell
D:\CapstoneLens\tools\python\python.exe -m unittest discover -s tests/python -v
```

Run the PHP compression integration tests:

```powershell
php vendor/bin/phpunit tests/Feature/AssessmentEvidenceCompressionTest.php
```

The tests cover selection of later abstract sentences, proposal-field coverage, qualifications and antecedents, byte limits, Unicode offsets, invalid-selection fallback, and preservation of source IDs.

## Separate workflows

Final-manuscript intake uses the local similarity engine to compare a submitted manuscript with published repository records. It has its own protected intake, review, and publication workflow. Historical similarity-report routes also remain available. Neither is the qualitative proposal RAG assessment described above.
