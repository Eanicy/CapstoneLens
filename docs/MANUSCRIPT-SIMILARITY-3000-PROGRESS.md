# Manuscript similarity implementation progress

Plan: [MANUSCRIPT-SIMILARITY-3000-TRAINING-PLAN.md](MANUSCRIPT-SIMILARITY-3000-TRAINING-PLAN.md).

Task boundaries follow the plan's seven-item **Execution order and deliverables**.
The user requires a permission checkpoint after task 1. Each task keeps an explicit current/next entry below; update status and evidence as work proceeds. Do not start task 2 until the user approves it.

| Current task | Status | Next task |
| --- | --- | --- |
| 1. Freeze corpus and splits; produce coverage/duplicate reports | Complete — corrected freeze passed integrity and leakage verification | 2. Passage preparation and label-review files; validation/test judgments |
| 2. Passage preparation and label-review files; validation/test judgments | Complete — artifacts and unjudged human-review templates frozen | 3. Triplet training implementation, diagnostic run, device cost |
| 3. Triplet training implementation, diagnostic run, device cost | Complete — synthetic mechanics diagnostic passed; no corpus-quality claim | 4. Reviewed training pilot, baselines/main CNN, validation errors |
| 4. Weak-label training pilot, baseline CNN, and error analysis | Complete — seed 42 prototype checkpoint is reproducible | 5. Selected weak-label configurations across seeds |
| 5. Selected weak-label configurations across seeds | Complete — seeds 42, 123, and 2026 recorded | 6. System freeze, weak-label evaluation, comparisons and examples |
| 6. System freeze, weak-label evaluation, comparisons and examples | Complete — seed 123 selected by weak loss only | 7. Full-manuscript inference and application verification, subject to release gates |
| 7. Full-manuscript inference and application verification | Complete as a guarded prototype — release gate failed; not deployed | None |

## Task 1 implementation

New entry point: `scripts/training/manuscript_corpus.py`; also available as `scripts/training/pipeline.py prepare-manuscripts`.
It verifies saved audit membership and checksums before extraction, reads all PDF pages using local Poppler, saves raw text and clean-to-source line spans, reports extraction gaps/warnings, detects normalized exact duplicates and high-overlap candidates, and freezes seeded primary-topic-aware splits.

Raw PDFs and historical `retrieval-training/v1` artifacts are preserved. An existing output directory is never overwritten. `COMPLETE.json` is the completion marker; a directory without it is an unfinished run. `data_hashes.json` covers each artifact and page file. No vocabulary, token passages, labels, model training, or application changes are included in this task.

Reproduction from the project root, using a **new, nonexistent** output directory:

```powershell
& D:/CapstoneLens/tools/python/python.exe scripts/training/manuscript_corpus.py --corpus D:/CapstoneLens/computer_science_pdfs-20260909T072857Z-1-001/computer_science_pdfs --output storage/app/retrieval-training/manuscript-3000-v1-corrected --poppler-bin D:/CapstoneLens/tools/poppler/poppler-26.02.0/Library/bin --extraction-cache storage/app/retrieval-training/manuscript-3000-v1
```

Focused validation:

```powershell
& D:/CapstoneLens/tools/python/python.exe -m unittest discover -s tests/python -p test_manuscript_corpus.py -v
```

Seven tests passed before the full run: checksum/membership rejection, deterministic grouped splitting, exclusion handling, source-offset fidelity and late-page retention, page-boundary failure, overwrite protection, and exact/high-overlap duplicate detection.

Extraction and duplicate detection are heuristic. Nonempty text does not prove correct reading order or formula extraction. Empty pages are reported as blank-or-image-only; OCR is not used. Suspected near-duplicates are excluded until reviewed; Poppler warnings are retained but do not automatically exclude otherwise readable papers. Partial documents remain eligible with explicit coverage. Full-corpus results and final validation are pending.

### Task 1 result

The immutable corrected freeze is `storage/app/retrieval-training/manuscript-3000-v1-corrected/`. It contains 3,000 hash-checked PDFs, 64,500 pages (64,498 readable), 2,972 complete extractions, one partial extraction, and 27 failed extractions excluded from splitting. The frozen split has 2,378 training, 297 validation, and 298 test papers. No normalized exact-duplicate groups or high-overlap candidates were found. `verify_manuscript_corpus.py` passed against all 3,006 hashed artifacts, checked 5,078,671 source spans, and confirmed no family or exact-text split leakage.

The original `manuscript-3000-v1/` is preserved as an invalid prior run because its Poppler font diagnostics were mistakenly treated as exclusion conditions. The corrected freeze retains diagnostics for audit without treating readable pages as unusable.

## Task 2 result

The immutable derivative at `storage/app/retrieval-training/manuscript-3000-v1-task2-corrected/` contains 193,445 page-bounded passages (256 tokens with 64-token overlap), a 30,000-token vocabulary fitted only on the 2,378 training papers, 2,378 weak same-source candidates, and unjudged BM25 review pools: 3,000 training, 1,000 validation, and 2,000 locked-test rows. These templates are not labels and cannot justify main-model training until reviewers supply grades and adjudication.

## Task 3 result

`scripts/training/triplet_training.py` implements cosine-distance triplet loss for the shared random-initialized CNN and rejects non-finite loss or gradients. The saved diagnostic at `storage/app/retrieval-training/manuscript-3000-v1-task3-triplet-diagnostic.json` ran four synthetic triplets for 80 epochs on CPU in 2.65 seconds, with finite gradients and improved positive-versus-negative cosine separation. It is a mechanics check only, not a manuscript-retrieval result. The main reviewed training path remains blocked until the Task 2 rows receive real grade-2 positives, grade-0 negatives, reviewer identity, and adjudication.

## Scope decision: human grading omitted

On 2026-10-11 the user removed the human grading system from this workflow. The training path will therefore use only explicitly marked weak labels: same-source title/passage positives and deterministic lexical/topic-based negative candidates from the same frozen split. The review templates remain preserved but are not consumed. The resulting system is a **weak-label prototype**: it must not claim human-validated relevance, graded nDCG, independently judged improvement over lexical retrieval, or a locked human test result. Task 4 no longer waits for reviewers; its error analysis is diagnostic rather than a relevance-quality conclusion.

## Task 4 result

The seed-42 weak-label CNN checkpoint is at `storage/app/retrieval-training/manuscript-3000-v1-task4-weak-checkpoint/`. It uses the required 128-dimensional random embeddings, 64 channels for convolution widths 3/4/5, 128-dimensional L2-normalized output, AdamW, 0.2 margin, and 0.2 dropout. It trained 20 epochs on 600 explicitly weak triplets; best weak training loss was 0.00729. This is only a fit to automatic labels, not a semantic-retrieval result.

## Tasks 5–6 result

The weak-label seed losses were 0.00729 (42), 0.00630 (123), and 0.00921 (2026). [Task 6's prototype report](../storage/app/retrieval-training/manuscript-3000-v1-task6-weak-prototype-report.json) selects the seed-123 checkpoint strictly by lowest weak training loss. It is not an evaluation result: no human labels, held-out semantic query set, lexical baseline comparison, or full-corpus passage retrieval has been performed. Therefore Task 7 must not deploy this prototype or present similarity scores as validated.

## Task 7 status

`scripts/training/prototype_inference.py` builds a checkpoint-identified passage index and refuses weak-label checkpoints unless `--allow-weak-prototype` is explicit. The full 193,445-passage index completed at `storage/app/retrieval-training/manuscript-3000-v1-task7-weak-passage-index.pt` (about 398 MB), with the selected seed-123 checkpoint identity embedded in the artifact. A guarded query smoke test completed without error and retained page evidence. Loading this index used roughly 2.7 GB resident memory, which fails the stated 8 GB laptop release gate once application, operating system, and request overhead are considered. The production similarity service therefore remains unchanged; no weak-label model is deployed.

## MiniLM reference comparison

The offline, cached-MiniLM comparison is saved at `storage/app/retrieval-training/manuscript-3000-v1-minilm-comparison.json`. On the held-out weak title-to-own-first-passage proxy (298 candidate papers), the weak CNN reached Recall@10 0.164, Recall@50 0.379, and MRR 0.073; pretrained MiniLM reached 0.997, 1.000, and 0.978 respectively. This proxy is not a human relevance benchmark, but it shows the weak-label CNN is currently not competitive with MiniLM. MiniLM remains a reference only and is not part of the from-scratch path.
