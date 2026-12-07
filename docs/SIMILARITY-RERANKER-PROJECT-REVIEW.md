# Similarity and reranker project review

Reviewed 2026-10-13 (Asia/Taipei).

> Historical review. Its MiniLM and cross-encoder statements describe the
> repository state when reviewed. The active route is documented in the
> [lexical-first no-pretrained retrieval plan](LEXICAL-FIRST-NO-PRETRAINED-RETRIEVAL-PLAN.md).

## Scope and evidence

This is a project orientation and focused training-readiness review. It maps the application structure and examines the similarity, retrieval, reranking, corpus preparation, training, evaluation, integration, and relevant test code. It is not a claim that every dependency, UI line, or manuscript has been read, nor a fresh audit of every PDF checksum. Existing source modifications and historical experiments are preserved. No model was trained or deployed during this review.

The application is Laravel 13/PHP with Blade, Tailwind and Vite, SQLite persistence, and Python model processes. Authenticated workflows cover student proposals, faculty review, administration, private repository viewing, and final-manuscript publication.

## Two separate inference paths

1. Proposal assessment: `ProposalController` -> `AssessmentAnalyzer` -> `AssessmentResearchRetriever` -> OpenAlex/local candidates -> `ResearchResultRanker` -> `AcademicResearchReranker` -> extractive evidence selection -> `AssessmentContextBuilder` -> `LocalAssessmentModel`. Qwen generates qualitative findings; it is not the embedding model or reranker.
2. Manuscript similarity: `SimilarityController` or `FinalManuscriptController` -> `SimilarityAnalyzer` -> `scripts/similarity.py`. This produces versioned numerical similarity reports and page evidence against published manuscripts.

The default encoder is `sentence-transformers/all-MiniLM-L6-v2`; the default cross-encoder is `cross-encoder/ms-marco-MiniLM-L-6-v2`. The assessment reranker supports optional CNN encoder/reranker checkpoints. The dedicated similarity script does not consume those CNN backend switches. BGE training remains a separate experiment and has no dedicated production backend in these files.

## Corpus and repository are different collections

Direct filesystem enumeration found 3,000 PDFs in the source corpus. A read-only query of `database/database.sqlite` found 500 manuscripts, all published, with 500 distinct stored checksums and ArXiv IDs. The inspected `.env` selects SQLite and does not override the default database path.

The corrected frozen corpus report records:

| Item | Recorded count |
| --- | ---: |
| PDFs passing the historical checksum audit | 3,000 |
| Known pages / nonempty pages | 64,500 / 64,498 |
| Complete / partial / failed extractions | 2,972 / 1 / 27 |
| Training / validation / reused-test papers | 2,378 / 297 / 298 |
| Exclusively CS / cross-listed CS papers | 2,970 / 30 |

The duplicate report found no normalized exact-text groups or near-duplicate candidates under its documented heuristic. This does not establish an exhaustive semantic uniqueness guarantee. Thirty papers have non-CS cross-listings; the current importer requires all categories to start with `cs.` when metadata is present. Therefore importing the whole folder would not automatically produce 3,000 published records. Preserve the frozen experiments and explicitly reconcile category eligibility and extraction failures in a new corpus version if required.

## Findings that affect improvement

### 1. Candidate coverage limits precede the models

`LocalManuscriptRetriever::search()` takes the latest 100 published rows before any query-dependent ranking. With the current database, 400 published papers cannot enter a proposal assessment. With 3,000 published papers, 2,900 would be excluded. A stronger reranker cannot recover candidates that were never retrieved.

The dedicated similarity path passes all published rows to Python, but `extract_page_chunks()` defaults to six pages and 12,000 characters. Its document vector subsequently truncates to 512 model tokens. The top 100 document candidates and top 10 detailed comparisons are selected after this limited representation. Merely raising a candidate limit will not fix late-page coverage.

### 2. BGE pooling differs from the model contract

`train_bge_cpu.py::emb()` and `evaluate_bge_baselines.py::embed()` use attention-masked mean pooling. The locally pinned BGE snapshot's `1_Pooling/config.json` explicitly enables CLS pooling and disables mean pooling. The publisher's [BGE usage instructions](https://huggingface.co/BAAI/bge-small-en-v1.5#using-huggingface-transformers) also use the first token for BGE embeddings.

The existing trained-versus-untrained comparison uses the same custom pooling, so its observed regression remains a result for that configuration. It is not a comparison using the publisher's intended BGE representation. Introduce model-specific pooling, test it against the pinned configuration, and establish a new baseline before judging BGE fine-tuning.

### 3. The BGE trainer does not implement all documented guarantees

In `train_bge_cpu.py`:

- `--resume` permits an existing output directory initially, but the unconditional `mkdir(parents=True)` later raises `FileExistsError` before restoring the checkpoint.
- Optimizer updates occur every two-example microbatch; the documented gradient accumulation of eight microbatches is absent.
- There is one pass rather than the documented epoch loop and validation early stopping.
- `best.pt` is written from the final trained model when validation is requested, without comparing against epoch zero. The documentation's decision to retain the pretrained baseline is not enforced by this filename or code path.
- Checkpoints do not validate the input freeze/model identity on resume. The checkpoint stores seed and margin but does not reject incompatible invocation values.
- Loss finiteness is checked; gradient finiteness is not checked before the optimizer step. A memory-guard exception does not save the latest state before exiting.
- Training mode is not explicitly enabled. The intended dropout/frozen-layer behavior needs an explicit policy and verification.

Repair these mechanics and verify uninterrupted-versus-resumed equivalence on a small offline fixture before launching a long run.

### 4. Evaluation measures a narrow proxy and uses unmatched visible text

Existing BGE validation asks a paper title to find its own abstract or an abstract-supported passage among 297 papers. That is useful as a weak identity diagnostic, but it does not measure proposal-to-paper relevance, full-corpus manuscript matching, or cross-encoder reranking quality.

Dense evaluation truncates to 128 model tokens. BM25 receives the full stored abstract/passage text in `bm25_rank()`. These comparisons therefore have different visible context lengths despite the plan calling for matched spans. Report this difference or freeze common visible spans for a controlled comparison.

The BGE input freeze reports 4,715 of 4,744 positive texts and 4,710 negative texts exceed the 128-token limit. Passage support is checked before this truncation, so the retained prefix is not guaranteed to contain the supporting content. Verify support on the actual training input.

The baseline saves only BGE ranks, without paper IDs in that ranks file; the trained report saves aggregate MRR. Paired uncertainty and error analysis require per-query IDs/ranks for every compared system. Do not tune against the already-reused test split.

### 5. Encoder training is not reranker training

The BGE task updates encoder weights with triplet loss. It does not train the production MiniLM cross-encoder. An older CNN pairwise reranker implementation exists in `pipeline.py` and `retrieval_models/cnn.py`; it combines separately encoded query/document vectors and is not a transformer cross-encoder.

Plan distinct encoder and reranker experiments. For reranking, freeze the first-stage candidate lists, include difficult but conservatively filtered candidate negatives, retain ambiguous pairs as unknown, and compare against the current pretrained cross-encoder on those same lists. The existing no-human-grading scope means any automatic labels remain weak/silver supervision.

### 6. Production integration requires versioned caches

The current similarity document cache is keyed by manuscript checksum without encoder/tokenizer identity; evidence entries only add an integer evidence version. Changing models while reusing this cache can compare incompatible vectors. Rebuild/version caches by source content, metadata, extraction/chunk policy, tokenizer, pooling, and exact model/checkpoint identity. Use atomic writes and explicit extraction coverage. Preserve historical reports.

The assessment reranker currently ranks title plus a short abstract excerpt; full abstracts are retained for compression after ranking. Training on complete passages alone would introduce another mismatch unless inference representations are aligned.

## Existing results, with their original limitations

| Experiment | Recorded result | Interpretation |
| --- | --- | --- |
| CNN v2, seed 123 | Reused-test title/abstract MRR 0.1019 vs BM25 0.9703 | No evidence to promote the CNN; weak identity proxy |
| BGE CPU baseline | Validation title/abstract MRR 0.972632 | Custom mean pooling, 297 candidates |
| BGE CPU trained, seed 42 | MRR 0.971346; 2,372 steps; 2,138.9 seconds | Slight regression in that setup; no production promotion |
| Compact CNN index | 228,832 passage vectors | Useful storage prototype; index existence is not retrieval quality evidence |

The BGE reports were inspected directly. CNN comparison figures are recorded in the existing progress/model-card documentation. These are historical measurements, not reruns during this review.

## Proposed work order

1. Correct and test the BGE embedding contract, trainer resume/state validation, finite-gradient checks, checkpoint selection, and evaluation records. Recompute a versioned baseline using matched inputs.
2. Reconcile the source corpus, extraction eligibility, category policy, and published repository membership without modifying the existing frozen split artifacts.
3. Build token-safe passage retrieval across eligible published manuscripts, preserving page citations and coverage. Compare lexical, dense, and combined retrieval using the same candidates and queries. Keep top-100/top-10 limits after corpus-wide retrieval.
4. Construct grounded training pairs whose supporting content survives tokenization. Expand beyond title identity with explicitly weak, source-grounded queries; mine negatives within training papers only.
5. Run a bounded encoder fine-tuning experiment against its corrected epoch-zero baseline. Measure validation gains and uncertainty rather than training loss alone.
6. Train/evaluate a separate reranker on frozen retrieved candidates. Evaluate manuscript matching and proposal retrieval as different tasks.
7. Integrate only a supported improvement, with model-specific cache invalidation, late-page retrieval tests, published-only access, measured CPU/RAM/latency, and readable historical reports.

This order addresses missing coverage and experiment validity before spending another long CPU run on the same supervision.

## Verification performed during this review

- Enumerated the source PDF folder and queried the default SQLite database in read-only mode.
- Inspected the frozen corpus reports, BGE baseline/training reports, and pinned pooling configuration.
- Ran `.venv-bge-cpu/Scripts/python.exe -m unittest discover -s tests/python -v`: all 33 tests passed in 52.619 seconds. These cover existing CNN, extraction, weak-supervision, and compression mechanics; they do not validate the BGE issues identified above or prove retrieval improvement.
- No PHP suite, full PDF hash re-audit, long model training, or production model inference was run in this review.
- Added this review document only; existing source changes and model artifacts were left intact.
