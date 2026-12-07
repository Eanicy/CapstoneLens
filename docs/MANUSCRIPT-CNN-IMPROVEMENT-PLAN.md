# Manuscript CNN improvement plan

Prepared: 2026-10-11. Status: implementation plan; no retraining or application deployment is authorized by this document alone.

## Objective

Repair the from-scratch manuscript CNN experiment and determine whether it improves on its current weak-label baseline. Every learned CNN weight, including word embeddings, must start from random initialization. The user has chosen to omit human grading. Consequently, all training and evaluation labels in this plan are **weak or silver labels**, and any measured gain is a gain on the stated proxy task—not proof of cross-paper semantic relevance, novelty detection, or plagiarism detection.

The production similarity service remains on its current backend during this experiment. Keep the existing corpus freeze, split files, checkpoints, reports, and historical results immutable. Write all new outputs under a new versioned directory such as `storage/app/retrieval-training/manuscript-3000-v2/`.

## Measured starting point

The selected seed-123 CNN was trained from scratch on only 600 automatically constructed triplets. Its checkpoint was selected by lowest **training** loss (0.00630), without validation-based selection. The negative in each triplet came from an unjudged BM25 candidate and may itself be relevant.

On the existing 298-paper test split, the title-to-own-first-passage proxy produced:

| Model | Recall@10 | Recall@50 | MRR |
| --- | ---: | ---: | ---: |
| Weak CNN, seed 123 | 0.164 | 0.379 | 0.073 |
| Pretrained all-MiniLM-L6-v2 reference | 0.997 | 1.000 | 0.978 |

These are **same-source retrieval** results, not judgments of related papers. The test split has already been used for this comparison and should not be described as an untouched blind test in subsequent reports.

There is a confirmed preprocessing defect: `scripts/training/passage_preparation.py` fits vocabulary with `\b\w+\b`, while `scripts/retrieval_models/cnn.py` encodes with a tokenizer that preserves hyphenated compounds and emits punctuation. On the 600 training triplets, about 19.4% of title tokens and 25.1% of passage tokens become `<unk>` under the actual CNN tokenizer. The vocabulary coverage report currently measures the *other* tokenizer and therefore understates the input problem.

## Implementation tasks

| Current task | Deliverable and completion check | Next task |
| --- | --- | --- |
| 1. Unify tokenization and repair passage records | One versioned tokenizer used for passage boundaries, vocabulary fitting, unknown-rate reports, training, indexing, and queries; source offsets and page citations verified | 2. Rebuild weak examples and negatives |
| 2. Rebuild weak examples and negatives | All eligible training papers considered; grounded same-source positives; negatives marked as assumptions and sampled with false-negative safeguards | 3. Train and select CNN checkpoints |
| 3. Train and select CNN checkpoints | Random-init CNN runs with finite gradients, bounded CPU resources, validation-based checkpoint selection, and three seeds | 4. Compare retrieval systems |
| 4. Compare retrieval systems | Same candidate collection and coverage for CNN, BM25, and cached MiniLM; proxy metrics, paired uncertainty, query slices, and failures reported | 5. Profile full-manuscript inference |
| 5. Profile full-manuscript inference | Compact versioned index, page evidence, measured RAM and latency, and explicit cache invalidation | 6. Decide prototype status |
| 6. Decide prototype status | Model card and honest go/no-go decision against the criteria below | None |

### Task 1 — One tokenizer, end to end

1. Define a single tokenizer module with an explicit version identifier. Reuse its token boundaries in `passage_preparation.py`, `cnn.py`, `triplet_training.py`, `prototype_inference.py`, and `benchmark_weak_models.py`. A simple Unicode word tokenizer is acceptable as the first repair; punctuation and hyphen behavior must be deliberate and identical everywhere. Do not silently switch to a pretrained tokenizer.
2. Rebuild the vocabulary from **training papers only**, capped at 30,000 IDs including `<pad>` and `<unk>`. Rebuild all 256-token, 64-overlap page-bounded passages with this tokenizer. Preserve clean-text and raw-source spans and identify the source PDF/page for each passage.
3. Report actual CNN-input unknown rates by split and primary topic, separately for title queries and passages. The measured rate must use the exact `ids()` path the model receives, including truncation.
4. Record tokenizer version/hash in passage artifacts, vocabulary, checkpoint, and index. Loading an incompatible checkpoint or index must fail with an explicit error. Do not reuse the old seed-123 checkpoint with the rebuilt vocabulary.
5. Add focused checks for punctuation, hyphenated technical terms, Unicode symbols, empty inputs, padding invariance, passage length, offsets, and late-page retention. Require exact token-ID agreement between vocabulary statistics and training/inference.

### Task 2 — Improve weak supervision without implying reviewed relevance

1. Replace the current 600-title/first-passage subset with an explicit training-only builder over the 2,378 eligible training papers. Title-to-own-abstract is the primary weak pair. For passage pairs, select one or more substantive sections or abstract-supporting passages from the *same* paper, rejecting front matter, references, boilerplate, and passages with too little readable text. Record how selection was made and how many papers have no suitable positive passage.
2. Keep paper-disjoint validation and test splits. All source text, passages, candidate negatives, and augmentations for a training example must come from the training split. Never fit vocabulary or choose mining parameters using test text or results.
3. Stop treating the highest BM25 result as an automatically correct negative. Begin with different-topic/easy negatives and explicit exclusion of identical or near-duplicate papers. If semi-hard negatives are used, sample from a bounded rank range and flag them `weak_unjudged`; exclude ambiguous high-overlap pairs from the core negative set. Preserve negative source, lexical rank, sampling seed, and paper IDs.
4. Avoid duplicate overlapping windows dominating an epoch: cap examples per paper, sample at paper level, and report counts by topic and source. Do not treat two sections of the same paper as semantically equivalent by default.
5. Freeze separate files for weak train, weak validation, and weak test diagnostics. Validation/test labels are only “same source” identity proxies. An optional citation-derived cross-paper *silver* track may be added only if references can be resolved reliably and the extraction/identity precision is audited; otherwise omit it.

### Task 3 — Train for generalization, not training fit

1. Retain the shared CNN and cosine-distance triplet objective, with random trainable embeddings, widths 3/4/5, 64 channels each, 128-dimensional normalized output, and margin 0.2 as the starting configuration. Verify masked pooling for all-padding and short inputs.
2. Train with cached token IDs, bounded threads/workers, one CPU job at a time, and a measured one-epoch cost before scheduling the full run. Record peak memory, elapsed time, seed, exact data hashes, and code/configuration identity.
3. Select checkpoints by **validation** same-source retrieval (for example MRR, with Recall@10 alongside it), never by training loss alone. Use patience 3 and a 20-epoch cap initially. Predeclare a small grid (for example learning rate 0.001 or 0.0003 and margin 0.1 or 0.2); choose on validation, then rerun the selected setting with seeds 42, 123, and 2026.
4. Save loss and validation curves plus per-query ranks. If the model cannot overfit a tiny known-example set or its positive-negative separation does not improve, stop before a full run. If training loss improves while validation retrieval does not, report overfitting rather than selecting the lowest loss.

### Task 4 — Fair offline comparison

1. Compare the repaired CNN with the old weak CNN, a BM25/TF-IDF lexical baseline, and cached pretrained MiniLM. Feed each system the same query and candidate papers/passages, with identical exclusions and document coverage. Label MiniLM as a reference, never as part of the from-scratch model.
2. Report validation and reused-test same-source Recall@10/50, MRR, candidate count, unknown-token rates, and the percentage of queries whose own paper has no usable positive passage. Include paired query-level bootstrap confidence intervals for differences and results by topic, title length, and technical-term/OOV slice.
3. Report title-to-abstract and title-to-passage diagnostics separately. Include a title-free passage-to-passage weak track if examples can be grounded without copying the answer into the query. Document exact wording overlap so a high score cannot be mistaken for semantic understanding.
4. Inspect representative successes and failures with source pages: missing extraction, front matter, unknown terms, true topic overlap, and possible false negatives. Do not calculate graded nDCG or claim cross-paper relevance without corresponding judgments.

### Task 5 — Full-manuscript inference and resource profile

1. Build vectors for every eligible readable passage, with cache identity covering PDF checksum, extraction version, tokenizer/vocabulary hash, checkpoint hash, and passage settings. Failed or partial extraction must be visible in coverage reports.
2. Store vectors compactly (for example float16 or memory-mapped arrays) and metadata separately by passage ID. Avoid loading all passage text and page-reference dictionaries into each query process. Verify any precision change against float32 top-k rankings.
3. Encode all readable pages of the query document, retrieve across the entire eligible corpus, then aggregate distinct nonoverlapping passage matches by paper. Keep page citations for both sides. Measure cold index time, warm median/p95 query latency, peak RAM, index size, and late-page retrieval on the target 8 GB laptop.
4. Keep this path behind explicit prototype opt-in. Do not substitute its cosine value for the application's existing similarity percentage or reuse historical algorithm identity.

### Task 6 — Decision and documentation

The repair is successful **on the weak proxy** only if tokenizer compatibility checks pass, the validation metric improves over the old weak CNN with paired uncertainty reported, and the result is reproduced across the three selected seeds. Compare with BM25 and MiniLM even if the CNN remains worse. Do not set an arbitrary cosine threshold from the test set.

Deployment requires a separate, credible cross-paper relevance assessment and an agreed device budget. Under the current no-human-grading scope, this plan can produce an honest, faster or better *proxy* prototype, but it cannot establish the manuscript similarity quality required for production. Preserve the existing application backend if that evidence is absent or if RAM/latency targets are missed.

## Reproduction artifacts

Deliver a new frozen manifest of preprocessing and weak examples; tokenizer and vocabulary; three checkpoint directories; per-seed curves; a fair comparison report with query-level ranks and uncertainty; a compact passage index and performance profile; and a model card listing parameter origin, weak-label assumptions, unknown rates, coverage, known failures, and exact reproduction commands. Every artifact should carry source/data/code hashes and refuse incompatible inputs.
