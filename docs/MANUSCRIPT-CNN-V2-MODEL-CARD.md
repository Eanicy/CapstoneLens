# Manuscript CNN v2 model card and decision

## Decision

**No-go for production similarity or relevance use.** Retain the existing
application backend. This prototype is an auditable weak-proxy experiment only.

## Model and data

- Shared random-initialized word CNN: widths 3/4/5, 64 channels each, 128-D
  normalized output; selected learning rate 0.001 and margin 0.2.
- Tokenizer: `capstonelens-cnn-regex-v2`
  (`79ca79bf06b56e380c5a14f8ff882db892bccf2a603ec8ff0cf0397827d7bdd4`).
- Training: 4,756 weak/silver, same-source identity triplets from 2,378 train
  papers. No human grading was used, by scope.
- Validation/reused-test are paper-disjoint, but they measure only whether a
  title finds content from its own paper.

## Results

Selected configuration validation proxy results across seeds:

| Seed | MRR | Recall@10 |
| --- | ---: | ---: |
| 42 | 0.0924 | 0.1717 |
| 123 | 0.0989 | 0.2138 |
| 2026 | 0.0774 | 0.1566 |

On matched reused-test tracks, seed 123 was decisively below BM25:

| Track | CNN MRR | BM25 MRR | Paired CNN − BM25 95% interval |
| --- | ---: | ---: | ---: |
| Title → abstract | 0.1019 | 0.9703 | [-0.90, -0.84] |
| Title → substantive passage | 0.0722 | 0.7193 | [-0.70, -0.60] |

MiniLM could not be run in the available runtime: even a one-item forward pass
terminated the process without an exception. No matched MiniLM result is claimed.

## Index and resources

- 228,832 passages; 58.6 MB float16 vectors and 548.6 MB separate citation
  metadata.
- Streaming build: 630.4 seconds; observed working set under 0.27 GB.
- Warm full-index query profile: median 0.218 s, p95 0.244 s (20 title queries).
- Cold latency, float16-vs-float32 ranking fidelity, and late-page retrieval
  recall have not been measured. Do not infer them from this card.

## Known failures and deployment boundary

High unknown-token coverage was repaired, but the model remains weak against a
lexical baseline on the only available proxy. Same-source identity does not
establish cross-paper relevance, plagiarism, novelty, or the correctness of a
user-facing percentage. Deployment would require credible cross-paper labels,
completed resource/fidelity profiling, a functioning reference environment,
and an agreed device budget.

## Reproduction artifacts

- Task 1: `storage/app/retrieval-training/manuscript-3000-v2/`
- Task 2: `storage/app/retrieval-training/manuscript-3000-v2/task2-weak-supervision/`
- Task 3: `storage/app/retrieval-training/manuscript-3000-v2/task3-cnn-training/`
- Task 4: `storage/app/retrieval-training/manuscript-3000-v2/task4-comparison/`
- Task 5: `storage/app/retrieval-training/manuscript-3000-v2/task5-compact-index/`
