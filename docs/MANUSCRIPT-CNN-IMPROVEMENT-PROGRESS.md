# Manuscript CNN improvement progress

Prepared: 2026-10-11. This log tracks the implementation plan without changing
the scope: all labels and evaluation outcomes remain weak/silver proxies, and
the human grading system is omitted by request.

| Task | Status | Current task | Next task |
| --- | --- | --- | --- |
| 1. Unify tokenization and repair passage records | Complete | Verified v2 freeze: tokenizer contract, 30,000-ID training-only vocabulary, passage offsets, and exact truncated CNN-input OOV reports | Await permission to start Task 2 |
| 2. Rebuild weak examples and negatives | Complete | Verified split-isolated weak/silver freezes, grounded same-source positives, and bounded easy negatives | Await permission to start Task 3 |
| 3. Train and select CNN checkpoints | Complete | Three random-init seeds trained; selection used validation identity-proxy MRR with patience 3 | Await permission to start Task 4 |
| 4. Compare retrieval systems | Partially complete — environment blocker | Matched CNN/BM25 results, uncertainty, and slices are frozen; live MiniLM forward pass crashes the available runtime | Repair the MiniLM runtime or explicitly accept its unavailable status, then complete Task 4 |
| 5. Profile full-manuscript inference | Complete with explicit limitations | Full compact index and warm latency are measured; cold latency/fidelity/late-page recall are recorded as unmeasured | Task 6 decision |
| 6. Decide prototype status | Complete | Model card documents no-go for production similarity/relevance use | None |

## Task 1 implementation notes

- Shared tokenizer: `scripts/retrieval_models/tokenization.py`.
- Tokenizer version: `capstonelens-cnn-regex-v2`.
- It preserves technical compounds joined by `-`, `.`, or `/`, emits other
  punctuation as tokens, applies Unicode casefolding, and provides source
  offsets for passage boundaries.
- The target artifact is `storage/app/retrieval-training/manuscript-3000-v2/`.
- It is intentionally a Task-1-only freeze: it does not recreate the previous
  human-review templates or reuse their 600-example weak supervision subset.
- Completion checks: parent freeze verification passed (3,000 papers, 64,500
  pages, no family/exact-text leakage); v2 data-hash manifest matches its
  completion marker; 30,000 IDs were fitted from training passages only.
- Aggregate exact, truncated CNN-input OOV rates: title queries are 7% train,
  10% validation, and 10% reused test; passages are 5% train, 6% validation,
  and 6% reused test. These are input-coverage diagnostics, not relevance
  metrics.

## Task 2 implementation notes

- Artifact: `storage/app/retrieval-training/manuscript-3000-v2/task2-weak-supervision/`.
- Training has 4,756 examples: a title-to-own-abstract identity proxy and a
  title-to-one-substantive-own-passage proxy for every one of the 2,378
  training papers. Validation and reused-test are frozen separately.
- Negatives are only different-primary-category candidates with title-plus-
  abstract lexical Jaccard at most 0.25; their paper IDs, sampling seed,
  overlap, and weak-label warning are retained. No semi-hard BM25 negatives
  were used.
- Two reused-test passage examples are absent because either the source or
  selected negative had no passage satisfying the predeclared rule. This is a
  coverage limitation, not an inferred negative or a substituted passage.

## Task 3 implementation notes

- Artifact: `storage/app/retrieval-training/manuscript-3000-v2/task3-cnn-training/`.
- The synthetic finite-gradient/known-example gate passed before corpus runs.
- Grid selection on validation proxy MRR chose learning rate 0.001 and margin
  0.2. It never selected a checkpoint on training loss.
- Selected-setting validation results: seed 42 MRR 0.0924 / Recall@10 0.1717;
  seed 123 MRR 0.0989 / Recall@10 0.2138; seed 2026 MRR 0.0774 /
  Recall@10 0.1566. These are same-source identity proxies, not relevance
  judgments.
- CPU runs were bounded to four threads. One epoch took roughly 79 seconds in
  the selected grid run; selected seed runs stopped after 12–15 epochs through
  validation patience (three non-improving epochs).

## Task 4 implementation notes

- Partial artifact: `storage/app/retrieval-training/manuscript-3000-v2/task4-comparison/`.
- Matched reused-test results favor BM25 decisively: title-to-abstract MRR is
  0.9703 for BM25 versus 0.1019 for selected CNN seed 123; title-to-substantive-
  passage MRR is 0.7193 versus 0.0722. Paired bootstrap 95% intervals for CNN
  minus BM25 are respectively [-0.90, -0.84] and [-0.70, -0.60].
- The local MiniLM model loads but even a one-item forward pass terminates this
  Python runtime without an exception. The report records the status as
  unavailable and preserves the prior archived MiniLM reference only as
  non-matched historical context. It does not fabricate a live matched score.

## Task 5 implementation notes

- Artifact: `storage/app/retrieval-training/manuscript-3000-v2/task5-compact-index/`.
- All 228,832 readable eligible passages are indexed. Vectors are 128-dimension
  float16 in a 58.6 MB memory-mapped file; page-evidence metadata is a separate
  548.6 MB JSONL file. Raw passage text is not in the query-time index.
- The build took 630.4 seconds with an externally observed working set below
  0.27 GB during streaming. Identity fields cover checkpoint, tokenizer,
  vocabulary, passages, and passage settings; weak-prototype opt-in is required.
- Remaining work: warm/cold query latency, float16-versus-float32 top-k
  fidelity, and late-page retrieval profiling. These are not yet claimed.
