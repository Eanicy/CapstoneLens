# Lexical-first similarity and reranking plan (no pretrained models)

Date: 2026-10-14 (Asia/Taipei)  
Status: proposed implementation plan; no runtime changes or training performed.

## Objective and scope

Replace the retrieval and similarity model dependencies with a dependable lexical pipeline first, then attempt a semantic route trained entirely from scratch. Match the application's existing responsibilities: retrieve related research, rank candidates, select cited evidence, and produce versioned manuscript similarity reports. Matching existing output behavior is an integration objective; matching or improving relevance must be established by evaluation.

The no-pretrained constraint applies to the new retrieval, reranking, evidence-selection, and similarity paths, including their training and evaluation. Do not load MiniLM, BGE, pretrained embeddings/tokenizers, teacher models, embedding APIs, or LLM-generated relevance labels. Existing pretrained experiments can be read as historical documentation but must not run as part of this plan.

Qwen qualitative assessment and Whisper transcription are separate existing subsystems. This plan does not replace them or use them to train retrieval. Consequently, completing this plan would make these retrieval paths model-independent or trained from scratch, not make the entire application free of pretrained models. A whole-application prohibition would require separate assessment and transcription work.

## What the current implementation does

| Path / source | Current behavior | Consequence for this plan |
| --- | --- | --- |
| `app/Services/SimilarityAnalyzer.php` | Sends the uploaded document and all published manuscript records to `scripts/similarity.py`; persists a shared corpus cache. | Preserve published-only access and the report contract; add backend selection here too. |
| `scripts/similarity.py` | Extracts at most six PDF pages / 12,000 characters by default; DOCX extraction reads paragraphs. Splits into roughly 1,200-character sentence chunks with sentence overlap. Uses pretrained MiniLM mean-pooled normalized embeddings, truncated to 512 tokens. | Index substantive content across the document; preserve page/paragraph provenance and disclose unreadable regions. |
| Manuscript candidate ranking | Computes clamped embedding cosine × 100, retains 100 documents, and examines the top 10 in detail. For each, takes the four highest-cosine passage pairs and selects the best pretrained cross-encoder score. | Replace both document retrieval and passage ranking, rather than only the encoder. |
| Manuscript report | Combines document semantic score, sigmoid passage score, and rule-based feature overlap, with default weights 50/30/20. Reorders the detailed 10 by that composite; up to 90 other candidates lack passage reranking. | Introduce a new score version and truthful component names; old weights and category thresholds are not automatically valid for new scores. |
| `AssessmentResearchRetriever.php` | Builds up to four OpenAlex keyword queries; prepares and deduplicates sources; runs online and local reranking independently; returns top 10 plus up to 90 others per collection. | Preserve separate collections and stable source IDs. Bound candidates after relevance retrieval. |
| `LocalManuscriptRetriever.php` | Retrieves the latest 100 published rows before considering the proposal. | Replace recency selection with query-dependent search across all eligible published records. |
| `ResearchResultRanker.php` | Normalizes/deduplicates sources and sorts by count of shared distinct terms in title, abstract excerpt, and authors. Assigns relationship labels from overlap counts. | Keep normalization/deduplication; replace overlap-count ordering with lexical ranking and avoid treating author overlap as topical relevance. |
| `rerank_academic_research.py` | Encodes title + short abstract excerpt; semantically sorts all supplied candidates; reranks the strongest 50; appends the remaining candidates in encoder order. Defaults to pretrained MiniLM encoder and cross-encoder. | Introduce a lexical-only path and independent from-scratch encoder/reranker choices; rank with complete available text in token-safe passages. |
| `AcademicResearchReranker.php` | Validates returned source IDs, records backend information, and falls back to the incoming keyword ordering if the Python runner fails. | Keep strict ID validation and replace the weak fallback ordering with the completed lexical baseline. |
| Evidence compression | Even with CNN/CNN selected, the script loads pretrained MiniLM to select abstract sentences when compression is enabled (enabled by default). | Implement lexical evidence selection and route semantic selection through the approved from-scratch encoder only. |
| `scripts/retrieval_models/cnn.py` | Contains a word CNN and a pair classifier over `[q, d, abs(q-d), q*d]`, with local checkpoint/vocabulary validation. This is separately encoded pair scoring, not a transformer cross-encoder. | Reuse audited mechanics where appropriate; train encoder and pair classifier as separate experiments. |

The current similarity script ignores assessment CNN backend switches. Changing `RETRIEVAL_ENCODER_BACKEND` alone therefore does not satisfy the constraint. Its document cache also lacks exact encoder/tokenizer identity, so it cannot safely be reused with a different model.

The existing [CNN v2 model card](MANUSCRIPT-CNN-V2-MODEL-CARD.md) records a production no-go: title-to-own-abstract proxy MRR 0.1019 versus BM25 0.9703 for seed 123. Those are historical weak-identity measurements, not a fresh benchmark or proposal relevance evaluation. Do not activate that checkpoint based on its existence.

## Target sequence

1. Published corpus / provider candidates → extraction and provenance → lexical index.
2. Query → lexical retrieval → lexical passage reranking → cited evidence → existing workflow outputs.
3. After lexical validation: query → lexical candidates → optional from-scratch semantic reranking → cited evidence.
4. Only after separate coverage validation: union lexical candidates with independently retrieved semantic candidates → rank fusion → bounded reranking.

Initially, “lexical first” means a lexical baseline shipped before semantic experiments and lexical candidate generation at runtime. Reranking a fixed lexical pool can improve order but cannot recover a document outside that pool. The later candidate-union experiment is needed to test semantic recall recovery.

## Phase 1 — Freeze data, contracts, and evaluation

- Snapshot eligible published manuscripts with IDs, checksums, metadata and extraction status. Distinguish the database repository from any larger PDF training folder; do not assume all source PDFs are published or import them as part of this task.
- Extract all readable pages, meaningful DOCX paragraphs and tables. Keep document ID, page/paragraph location, exact text spans, character offsets, and partial/failed extraction reasons. Exclude reference lists and repeated headers from primary ranking where identifiable, while retaining original source text for citation.
- Chunk by the versioned local tokenizer and sentence boundaries. Start with 160–240 tokens and modest overlap, then choose sizes on validation data. Oversized sentences must split with correct offsets. No supporting passage may be silently truncated before scoring.
- Use a documented lexical normalization that handles technical terms such as C++, C#, hyphenated words and acronyms. Preserve negation, original text, and a separate token stream suitable for the existing CNN tokenizer contract.
- Split by paper family/version before vocabulary fitting or training-pair creation. Keep duplicate families together. Freeze train, validation and a fresh held-out test set; existing reused-test artifacts are development references only.
- Establish two evaluation tracks: proposal-to-research relevance and manuscript-to-document/passage overlap. Include late-page matches, low-word-overlap related work, generic-method distractors, missing abstracts and empty queries.
- Pool candidates from allowed lexical and from-scratch systems for human review, with grades 0/1/2 and supporting passages. Unjudged means unknown. Source-identity weak labels may support diagnostics, but cannot establish cross-paper semantic quality.

Deliverables: corpus manifest, extraction coverage report, passage data, split manifest, versioned judgments and baseline contract fixtures. If relevance judgments are unavailable, finish the lexical implementation and report semantic experiments as provisional; do not claim validated semantic improvement.

## Phase 2 — Implement the lexical baseline

### Candidate retrieval

- Build an inverted passage index and field-aware document ranking over all eligible published manuscripts. Start with BM25 (initial `k1=1.2`, `b=0.75`) and validation-tuned field boosts for title, abstract, keywords and body. These are starting settings, not proven optima.
- Retain an exact/character n-gram comparison channel for near-copy passages and technical spelling differences. Compare it as an ablation before combining it with BM25.
- Aggregate the strongest distinct passage hits into document ranks without rewarding long papers solely for their passage count. Start with the best passage score and compare a capped top-three aggregation on validation data.
- Retain up to 100 distinct manuscripts after corpus-wide ranking, with deterministic ties by stable ID. New import/unpublish/delete operations must update eligibility and invalidate affected index entries.
- For OpenAlex, preserve provider keyword search and deduplication; lexically rank complete available titles/abstracts in the returned pool. Online recall is limited by provider queries and returned metadata, not a locally indexed full online corpus. Cache provider snapshots for repeatable experiments.

### Reranking and evidence

- Lexically rerank the strongest 50 proposal candidates using field-aware passage relevance, exact phrase overlap and coverage of problem/solution/methodology. Preserve the unreviewed tail and mark it explicitly.
- For manuscript reports, retrieve candidate source/reference passage pairs through the lexical index, verify exact spans, and rerank a bounded pool. Initially preserve 10 detailed documents plus up to 90 others; measure pair-pool recall before retaining the old limit of four pairs.
- Use exact source sentences for evidence compression, scoring against individual proposal fields lexically. Reuse deterministic selection, source order, redundancy handling, byte limits, and PHP validation in `evidence_compression.py` / `AssessmentEvidenceCompressor.php` where compatible.
- Return an honest no-overlap/insufficient-evidence state for zero-hit queries; do not fill the top 10 with arbitrary documents merely to reach a count.

### Scores and UI compatibility

BM25 is unbounded; cosine and sigmoid outputs are not calibrated plagiarism probabilities. Keep raw relevance values for ranking. Add `lexical_relevance`, `passage_relevance`, backend identity and calibration/version metadata. Do not store BM25 in `semantic_similarity`.

Preserve report IDs, citations, top/other candidate separation and historical report rendering. Add version-aware UI/export handling. If numerical manuscript components are required, validate a monotonic mapping on labeled development pairs and version its parameters; report the result as a relevance index. With insufficient labels, show ranked evidence without inventing percentages. Keep proposal assessment qualitative. Revalidate overlap categories rather than carrying over the cross-encoder's 0.35/0.60 thresholds.

Exit gate: lexical behavior works in both application paths with no pretrained imports or downloads, searches beyond the latest 100 records, finds late-page evidence, and satisfies frozen contract/quality checks.

## Phase 3 — Attempt a semantic encoder from scratch

- Build vocabulary from training papers only using the local regex tokenizer. Initialize embeddings and CNN parameters randomly; do not use pretrained word vectors, downloaded tokenizer vocabularies, teacher distillation or pretrained synthetic-query generation.
- Audit/reuse `Encoder`, masking, tokenizer identity, checkpoint hashing and triplet diagnostics. Match training and inference query/passage lengths; record unknown-token and truncation rates.
- Start with bounded contrastive/triplet training on grounded query–passage pairs. Same-paper title/abstract or section pairs are weak warm-up signals; add human-reviewed cross-paper proposal relevance for the actual task.
- Mine hard negatives from lexical retrieval within the training split. Review ambiguous related candidates or exclude them; different papers/categories are not automatically irrelevant. Avoid false negatives from duplicate families and multiple known positives.
- Run a small overfit/finite-gradient diagnostic, then a bounded three-seed experiment with validation-based stopping and checkpoint selection. Record hardware, time and memory. Save optimizer/RNG state and validate data/config/checkpoint identities on resume.
- First rerank frozen lexical pools using passage cosine. Separately evaluate a full published-corpus dense passage index and reciprocal-rank fusion with lexical retrieval; do not mix raw BM25 and cosine scores directly.

Exit gate: reliable validation improvement over lexical retrieval on the intended task, reproduced across seeds, within measured resource limits. A lower training loss or successful source-identity proxy is insufficient. If the gate fails, retain lexical production behavior and document the semantic attempt.

## Phase 4 — Train a separate reranker

- Freeze candidate lists and supporting passages to isolate ordering quality from retrieval coverage.
- Start with the existing CNN pair classifier, initialized from this project's newly trained encoder (still from-scratch provenance), and train its classification/ranking head on reviewed pairs. Compare it with the same encoder without a head and the lexical reranker.
- Include high-overlap irrelevant pairs, lower-overlap relevant pairs and differences in research problem/domain. Track ambiguous pairs separately. Train/validate on query/document families disjoint from the held-out evaluation.
- Evaluate proposal–passage and manuscript passage–passage tasks separately. Shared architecture is allowed; shared weights require evidence of benefit on both tasks.
- If vector-combination scoring fails, consider a small token-interaction network initialized randomly as a later experiment. Do not describe the existing CNN classifier as a cross-encoder or assume it matches MiniLM quality.

Exit gate: improves top-10 ordering and evidence correctness on fixed pools over the lexical baseline and encoder-only route. Never activate a reranker merely because the encoder passed its own gate.

## Phase 5 — Integrate and enforce the constraint

| Existing location | Planned change |
| --- | --- |
| `LocalManuscriptRetriever.php` | Accept proposal query fields; retrieve published documents from the lexical index before applying the 100-candidate bound. |
| `ResearchResultRanker.php` | Preserve normalization, full abstracts, keywords and deduplication; delegate relevance ranking and revise overlap-only labels. |
| `AssessmentResearchRetriever.php` | Pass query fields through local retrieval, preserve source separation, expose actual backend/fallback metadata. |
| `AcademicResearchReranker.php` and `rerank_academic_research.py` | Support explicit lexical/from-scratch choices and lexical evidence selection; validate every returned ID exactly once. |
| `SimilarityAnalyzer.php` and `scripts/similarity.py` | Add the same allowed backends, full-document passage access, versioned component semantics and lexical fallback. |
| `config/services.php`, `.env.example` | Default the new mode to lexical; require explicit local semantic checkpoint paths and reject forbidden/unknown backend names. |
| Report views, exports and stored report metadata | Display actual score type/backend and preserve legacy rendering by algorithm version. |
| New shared retrieval modules / index command | Centralize lexical scoring, corpus updates, provenance, score transformations and index manifests. |

Use lazy imports so lexical mode runs without `transformers` or model files. Remove the MiniLM compression branch from the new path. Add a strict no-pretrained policy that rejects pretrained backend configuration rather than silently selecting it. Semantic checkpoint failure falls back to lexical with an explicit reason; forbidden backend configuration fails policy validation.

Version indexes/caches by content and metadata hashes, extraction/chunk/tokenizer policy, lexical statistics, exact checkpoint/vocabulary identity and scoring version. Write new artifacts atomically; preserve historical caches/reports. Recheck published eligibility when returning index hits to prevent stale-index exposure.

## Verification and release decisions

Run focused Python and PHP tests covering both paths: published-only access, older-than-latest-100 retrieval, late-page hits, missing/partial extraction, technical tokens, negation, deduplication, zero hits, stable ties, exact citations, top/other separation, strict source IDs, stale indexes, incompatible checkpoints, process failure and historical report/export rendering.

Run lexical end-to-end tests with model caches absent, network disabled and pretrained loader calls blocked. Repeat with locally trained semantic checkpoints and compression enabled. Verify backend provenance in saved outputs, not only configuration strings.

Compare these allowed experiments on frozen inputs:

| Experiment | Purpose |
| --- | --- |
| BM25 documents/passages | Primary lexical reference |
| BM25 + lexical reranking/evidence | Production lexical candidate |
| Same lexical pool + from-scratch encoder | Isolate encoder ordering gains |
| Same lexical pool + from-scratch pair reranker | Isolate reranker gains |
| Lexical/dense union + rank fusion | Measure candidate recall recovery separately |

Report candidate Recall@100 against known relevant judgments, nDCG@10/MRR with the judgment protocol stated, judged coverage@10, evidence passage correctness, late-page recall, per-query ranks, paired uncertainty, cold/warm p50/p95 latency, peak memory and build/training duration. Existing `scripts/training/benchmark.py` needs adaptation: its experiment matrix invokes pretrained models, its nDCG is condensed to judged documents, and its lexical timing is currently recorded as zero.

Before experiments, freeze acceptance targets on validation data: require a positive paired improvement in the primary relevance metric with a 95% interval above zero, no material candidate-recall/evidence regression, and an agreed measured device budget. If labels or sample sizes cannot support that decision, keep the semantic route experimental. Use the fresh test set once after selection; report failure without retuning on it.

## Completion checklist

- [ ] Frozen eligible corpus, extraction coverage, data splits and relevance evaluation.
- [ ] Corpus-wide lexical retrieval and passage evidence in both workflows.
- [ ] Versioned truthful scores, views/exports, caches and fallback metadata.
- [ ] No-pretrained enforcement, including compression and evaluation scripts.
- [ ] Bounded from-scratch encoder experiment and documented go/no-go.
- [ ] Separate from-scratch reranker experiment and documented go/no-go.
- [ ] Semantic candidate-union evaluation if lexical-pool reranking proves useful.
- [ ] Integration tests, relevance/resource report and reproducible artifact manifests.

The intended deliverable is a working lexical system plus an evaluated semantic attempt. Semantic deployment remains conditional on evidence; a documented no-go is a valid outcome of the attempt.
