# Full-document manuscript similarity: implementation handoff

> Historical plan, superseded by
> [the lexical-first no-pretrained retrieval plan](LEXICAL-FIRST-NO-PRETRAINED-RETRIEVAL-PLAN.md).
> It describes the former embedding and cross-encoder design; it is retained
> only as implementation history and is not the active runtime contract.

## Goal and scope

Make the **dedicated manuscript similarity checker** consider text throughout each PDF while keeping individual embedding and cross-encoder inputs at or below 512 tokens. Prepare reusable corpus data once per published manuscript, including after import or publication. Keep the search bounded enough for the demonstration laptop (Ryzen 5 3500U, Vega 8; assume CPU execution until measured otherwise).

This plan concerns the similarity report and final-manuscript intake check. The separate proposal-assessment RAG path (`AssessmentResearchRetriever`, `AcademicResearchReranker`, and `LocalAssessmentModel`) is out of scope. Do not change its retrieval limits as part of this work.

## Current implementation to preserve and improve

- `app/Services/SimilarityAnalyzer.php` passes all **published** manuscripts and their PDF paths to `scripts/similarity.py`. Both the similarity upload and final-manuscript intake call this service.
- `extract_page_chunks()` reads at most six PDF pages and 12,000 characters. `encode()` truncates each model input to 512 tokens. The initial document embedding is made from one up-to-12,000-character string, so it represents mainly the beginning of that string.
- The current private `storage/app/private/similarity/corpus-cache.json` is keyed by PDF checksum. It holds the document vector, excerpt, feature text, and lazily built passage evidence for manuscripts that reach detailed review. It is written as one JSON file.
- Every readable published manuscript receives an initial semantic and feature comparison. The top 100 by document semantic score are retained; the top 10 receive detailed passage matching and cross-encoder scores. The displayed score combines semantic, passage, and feature values at 50/30/20 by default.
- `app/Console/Commands/ImportManuscripts.php` creates corpus records. `FinalManuscriptController::decide()` changes an accepted manuscript to `published`. These are the two corpus growth paths.
- Historical reports store `algorithm_version`, matches, and score components. Their old values must remain unchanged.

## Proposed pipeline

1. **Extract with coverage accounting.** Traverse PDF pages in order, extract text, normalize it, and retain source page numbers. Track total pages, pages with readable text, pages that failed extraction, and any resource limit reached. Keep PDF processing streaming/batched so one large paper does not require holding every token and vector in memory. An image-only PDF should be reported as unreadable unless OCR is deliberately added as a separate feature.
2. **Make token-safe passages.** Split page text into overlapping passages using the *embedding tokenizer*, with a configurable passage token budget below 512 to allow special tokens. Handle long sentences by token splitting; avoid splitting solely at 1,200 characters. Store each passage's page number and stable order. Pass a representative **pair** of passages to the cross-encoder within its combined 512-token budget. A passage limit is not a page limit: all readable pages should have an opportunity to enter retrieval.
3. **Build one versioned cache entry per manuscript.** Cache cleaned passage text, page locations, passage embeddings, excerpt, and features. Key validity by PDF checksum **and** model identifier/revision, extraction version, tokenizer/chunk settings, and relevant metadata fingerprint (title/abstract affect the current features). Keep the cache private. Prefer compact numeric vector storage over a single large JSON array; use an atomic temporary-file-to-final-file replacement and a lock or equivalent single-writer rule. A corrupt or incomplete entry is a cache miss, never a successful result.
4. **Prepare the existing corpus and new records.** Provide an idempotent CLI command to backfill all published manuscripts (currently 500), with progress, counts, and a way to retry failures. Prepare only newly imported manuscripts after an import batch, and newly accepted manuscripts after publication. Do not start a separate Python model process for every paper in a batch. Because the configured queue may run synchronously, avoid assuming that dispatching a job makes web requests nonblocking. If post-import preparation fails, preserve the imported record, report the failure, and let a later backfill or similarity request retry the cache miss.
5. **Rank the whole published corpus.** Embed the uploaded PDF passages once per request. Compare them against every valid cached corpus manuscript. Define a manuscript retrieval score from its strongest passage matches, with a bounded aggregation (for example, top-k relevant passage pairs) so boilerplate or one generic paragraph does not dominate. Include proposal details as separately labelled evidence rather than silently repeating them in the uploaded-document embedding. Keep the candidate cap (100) and detailed-review cap (10) initially; select the top few passage pairs for cross-encoding within those 10. Preserve page citations for both documents.
6. **Handle incomplete coverage explicitly.** Do not silently fall back to first-page-only ranking. When a resource guard stops extraction, expose the processed/total pages and a warning in the result. Missing or unreadable corpus files continue to contribute to `manuscripts_skipped`. Decide during implementation whether a partially readable PDF counts as analyzed and document that rule. On a missing cache entry, either build it during the request or fail that manuscript visibly; never treat an old first-512-token vector as equivalent to the new ranking method.
7. **Version reports and review scoring.** Change the algorithm version from `composite-v2`. Keep existing report payloads readable, but do not rewrite their stored scores. Maintain the response keys consumed by `SimilarityController`, `FinalManuscriptController`, report views, and CSV export. Review the 50/30/20 weights and topical-overlap thresholds against examples before calling the new values comparable to old percentages. The score is a similarity index, not a calibrated plagiarism probability.

## Implementation sequence

1. Extract the PDF/chunk and cache logic from `scripts/similarity.py` into small Python modules with explicit schemas. Add configuration for passage budget, batch size, extraction guards, and cache version. Keep `scripts/similarity.py` as the request entry point.
2. Implement per-manuscript cache reads/writes and an idempotent corpus-preparation CLI. Add instrumentation for cache hits/misses, extraction coverage, preparation time, and warm-request time. Keep the old cache untouched until the new path is verified; ignore it when ranking under the new version.
3. Replace the single document-vector ranking with passage-based corpus ranking. Keep top-100/top-10 caps and output shape. Ensure passage selection and cross-encoder input respect model limits.
4. Connect batch preparation to `manuscripts:import` and single-manuscript preparation to successful publication. Choose a bounded execution strategy for the laptop and make failures retryable.
5. Update similarity documentation and any UI wording that implies every page was checked when coverage was partial. Roll out with a new algorithm version; historical reports continue to render.

## Verification and acceptance criteria

- A synthetic PDF whose only distinctive matching passage is **after page six** is retrieved, enters detailed review, and cites that later page. A comparable unrelated PDF ranks lower.
- Every readable published manuscript is considered during the first ranking stage. The top-100/top-10 limits apply only after full-corpus retrieval.
- Every passage fed to the embedding model fits its token budget; every pair fed to the cross-encoder fits its shared 512-token budget. No silent truncation of a long sentence or late page removes the only relevant passage.
- A second similarity request reuses corpus embeddings. A changed PDF, changed model/chunker/extractor version, or relevant metadata change invalidates only the affected cache entries. Interrupted or corrupt writes recover safely.
- The import and publication paths prepare only new entries, without re-encoding all 500 papers. Failures are visible and retryable. An empty or unreadable corpus still produces honest counts and warnings.
- The existing similarity API/report fields and both controller workflows work. Old `composite-v2` reports remain unchanged. Run the focused feature tests plus `RealProcessorIntegrationTest` with a real Python runtime and a late-page fixture.
- Benchmark cold backfill and warm similarity on the target Ryzen machine, recording wall time, peak RAM, corpus size, PDF page counts, and cache size. Compare top-10 retrieval with the old version on a small reviewed set of matching and nonmatching papers before deciding whether to change weights, thresholds, or candidate caps. Do not claim a speed or accuracy improvement without these measurements.

## Important project constraints

- `config/services.php` sets the current model names, weights, timeouts, and algorithm version. `scripts/similarity.py` defaults to `sentence-transformers/all-MiniLM-L6-v2` and `cross-encoder/ms-marco-MiniLM-L-6-v2`. Keep model inputs bounded rather than attempting to raise `max_length=512` to cover a whole manuscript.
- `SimilarityAnalyzer` currently passes local paths to published PDFs. Respect the configured private storage disk and temporary local-path handling if broadening this service; do not assume every future disk is local.
- The working tree contains other in-progress changes. Inspect `git status` before editing and preserve unrelated modifications.
