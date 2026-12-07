# Lexical-first no-pretrained retrieval — phase 1 baseline

Completed 2026-10-14 (Asia/Taipei).

This records the first implementation task from
[the lexical-first plan](LEXICAL-FIRST-NO-PRETRAINED-RETRIEVAL-PLAN.md):
freeze and verify the corpus, passage, split, and evaluation boundary before
changing live retrieval. No live ranking code, model checkpoint, or corpus
artifact was overwritten.

## Verified inputs

The existing immutable corpus freeze is
`storage/app/retrieval-training/manuscript-3000-v1-corrected/`. Its verifier
passed on 2026-10-14 with these results:

| Check | Result |
| --- | ---: |
| Hash-covered artifacts | 3,006 |
| PDF records | 3,000 |
| Extracted pages | 64,500 |
| Nonempty pages | 64,498 |
| Source spans checked | 5,078,671 |
| Training papers | 2,378 |
| Validation papers | 297 |
| Held-out test papers | 298 |
| Excluded papers | 27 |
| Family/exact-text leakage | None detected |

The verifier checks checksum-covered artifacts, paper and split membership,
eligible/excluded consistency, grouped split isolation, exact-text isolation,
page order, raw-to-clean span fidelity, coverage counts, and unresolved
near-duplicate exclusion. It does not establish semantic uniqueness, correct
PDF reading order, formula extraction, or OCR coverage.

The derivative passage artifact is
`storage/app/retrieval-training/manuscript-3000-v2/`. Its completion marker
and five hash-covered artifacts also passed validation. It is a task-1-only
artifact: passages, a train-only vocabulary, tokenizer identity, and unknown
token diagnostics are frozen; it contains no relevance labels or trained model
selection.

Both artifacts use the local `capstonelens-cnn-regex-v2` tokenization contract.
The corpus and passage preparation scripts use Poppler and standard/PyTorch
utilities only; they do not call a pretrained tokenizer, encoder, reranker,
embedding API, or teacher model.

## Evaluation boundary

The frozen train/validation/test partitions are appropriate for reproducible
lexical and from-scratch experiments, but they only contain historical
same-source and automatically generated diagnostic material. They are not a
human relevance benchmark for proposal-to-research or manuscript-to-manuscript
matching.

The next implementation task must therefore keep the following boundary:

- Use the train partition for lexical-statistic fitting and any later
  from-scratch training.
- Use validation only for choosing retrieval/reranking settings.
- Keep the held-out test partition untouched until a selected system is ready
  for one final measurement.
- Keep human relevance claims out of reports unless adjudicated relevance
  judgments are later supplied. Unjudged candidates remain unknown.
- Treat the repository database and this 3,000-paper training corpus as
  separate collections. Published-only eligibility must be rechecked at live
  retrieval time.
- Preserve page offsets and raw source spans so later lexical evidence can
  cite the actual passage rather than a truncated prefix.

## Validation performed

```powershell
& D:/CapstoneLens/tools/python/python.exe scripts/training/verify_manuscript_corpus.py `
  storage/app/retrieval-training/manuscript-3000-v1-corrected

& D:/CapstoneLens/tools/python/python.exe -m unittest discover -s tests/python `
  -p test_manuscript_corpus.py -v
```

The verifier passed, and all nine focused corpus tests passed. The passage
artifact hash manifest was also checked against its completion marker.

## Phase-1 exit decision

The dataset/provenance boundary is ready for a lexical implementation. The
semantic route remains experimental until it can show a repeatable benefit over
the lexical baseline using a suitable evaluation protocol. The next task is
Phase 2 of the plan: introduce the corpus-wide lexical retrieval, lexical
passage reranking, and model-free evidence selection path while preserving the
current report contracts.

## Phase-2 implementation result

Phase 2 is now implemented. `LexicalRanker` scores title, abstract and keyword
fields with a deterministic BM25 variant, then `LocalManuscriptRetriever`
applies that score across all published rows before the top-100 bound. This
replaces the former latest-100 selection. `ResearchResultRanker` applies the
same lexical ordering to the OpenAlex candidate pool without treating author
names as research concepts.

`rerank_academic_research.py` now defaults to lexical retrieval, lexical
reranking and lexical extractive evidence selection. It imports no pretrained
model library. `similarity.py` now retrieves document candidates and matching
passages lexically, reports `lexical_relevance` separately from a relative
`lexical_relevance_index`, and reads all pages unless an explicit extraction
limit is supplied. Existing historical report fields remain renderable; new
reports identify their lexical components and use `lexical-v1`.

The configuration rejects legacy pretrained backend names by resolving them to
the lexical default. An explicit local CNN checkpoint remains supported for a
later from-scratch experiment, but it is not the default and has not been
promoted by this phase.

## Phase-3 semantic decision

The repository already contains the required from-scratch CNN experiment and
its separate encoder/reranker checkpoint mechanics. The recorded model card
shows that its strongest selected run remains decisively below BM25 on the
available matched weak-proxy tracks. That proxy is not a semantic relevance
benchmark, so it cannot justify deployment; it also supplies no evidence that
the CNN improves the lexical system.

Accordingly, this implementation records a no-go rather than retraining or
activating the checkpoint. `RETRIEVAL_CNN_EXPERIMENTAL=false` keeps any CNN
backend selection on the lexical route. A future experiment must set that flag
explicitly and meet the plan's split-isolated, relevance and resource gates
before it can be considered for release.

## Phase-4 evaluation harness

`scripts/training/benchmark.py` now evaluates only model-free lexical and
optional from-scratch CNN experiments. The lexical reference ranks the entire
supplied corpus; CNN experiments receive the identical lexical top-100 pool,
which separates candidate coverage from reranking quality. The harness records
each complete ranked ID list, per-query metrics, cold process latency, candidate
policy, and a summary. It rejects missing, conflicting, unreviewed, or
non-adjudicated judgments and never treats an unjudged candidate as a labeled
negative.

No production CNN evaluation was run because the repository contains no
adjudicated proposal-to-paper relevance set. The harness has fixture coverage
for a lexical run and the judgment gate. A future run needs a JSONL query set
and adjudicated `0/1/2` relevance judgments; until then the existing CNN no-go
and lexical production default remain in force.

The retained weak-proxy comparator, `scripts/training/compare_cnn_v2.py`, is
also now model-free at execution time. It compares BM25 with the locally
trained CNN only. Earlier pretrained measurements may be read as historical
context in its report, but the comparator no longer imports or loads a
pretrained tokenizer or model.

## Strict backend policy

The active workspace configuration now names lexical retrieval explicitly.
`AcademicResearchReranker` records the raw requested backend separately from
the allowed active backend. A pretrained or unknown backend request is rejected
before Python runs and produces an explicit lexical-fallback warning; it cannot
be reported as a semantic result. CNN requests are rejected unless the
experimental switch is explicitly enabled. Focused feature tests cover this
policy boundary.

## Full-document similarity guard

`similarity.py` has no default PDF page or character cap. Its lexical document
and passage scoring therefore sees every readable page. The focused
`test_lexical_similarity.py` coverage verifies both a matching seventh PDF
page and a DOCX match located beyond the previous 12,000-character window.
The test also verifies that the cited lexical passage comes from the late
matching text, rather than merely producing a positive document score.

## Zero-overlap policy

When a proposal has usable lexical terms, local and OpenAlex candidate
preparation now removes records with a zero lexical relevance score before
reranking. The local provider reports a specific warning when published
manuscripts exist but none shares a lexical concept with the proposal. This
prevents a fixed top-ten display from treating alphabetically tied zero-score
records as meaningful matches. Empty or unusable proposal text retains the
existing neutral candidate behavior for callers that do not yet supply a
query.

## Lexical normalization guard

The shared PHP ranker and both Python lexical paths preserve `C++`, `C#`,
`Node.js`, hyphenated technical terms, and negation tokens such as `not`.
Focused tests protect this contract so language and technology identifiers do
not silently degrade into different tokens across retrieval and similarity.

## Extraction failure guard

Similarity analysis counts reference files that are absent or cannot be read as
skipped, without discarding readable candidates from the same run. Focused
coverage checks the resulting `papers_analyzed` and `manuscripts_skipped`
metadata as well as the retained match.

## Stable ranking guard

Equal lexical scores sort by stable source ID in both the PHP ranker and the
Python reranker. Regression coverage protects deterministic output for tied
candidates, including the zero-score diagnostic path.

The full-manuscript similarity route applies the same rule: records with no
lexical evidence are counted as analyzed but are not shown as matches. A
zero-overlap report therefore has an empty match set instead of arbitrary
zero-score papers.

## Similarity backend provenance

New lexical similarity reports persist backend metadata inside
`score_components`: both document retrieval and passage reranking are labeled
`lexical`. This travels with the existing stored report payload and makes the
active no-pretrained route auditable without changing the report schema.

The PHP similarity-service handoff and example environment now omit the old
embedding cache, semantic reranker, and semantic-score-weight settings. The
remaining runtime configuration describes only the lexical algorithm version,
Python runtime, timeout, and upload limits.

Focused Python coverage scans the active similarity, retrieval/reranking, and
benchmark scripts for `transformers` imports and `.from_pretrained(...)`
calls. The guard protects the no-pretrained restriction while still allowing
the separately audited, randomly initialized CNN experiment.

If the model-free Python reranker cannot run, `AcademicResearchReranker`
retains the already lexical-ranked candidates and records `lexical` retrieval
with no reranker. Its warning and backend metadata no longer mischaracterize
this path as a semantic or keyword fallback.

The active README and pipeline guide now describe lexical ranking, reranking,
and compression. Older embedding-era plans and reviews are explicitly marked
historical and link to the lexical-first plan so they are not mistaken for the
current production configuration.
