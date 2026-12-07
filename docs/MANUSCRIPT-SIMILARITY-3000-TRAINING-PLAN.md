# From-scratch manuscript similarity training plan

Prepared: 2026-10-10. Status: planning only; no new training or deployment performed.

## Objective and constraints

Train a Siamese CNN to retrieve substantively related computer science manuscripts and identify supporting passage pairs with page citations. Every learned weight, including word embeddings, starts from random initialization. Learn the vocabulary from the training partition only. Do not use pretrained embeddings, pretrained encoders, teacher-model embeddings, or model-generated similarity labels in the core experiment. A second-stage reranker may initialize from our own newly trained CNN, with that provenance recorded.

The primary task is manuscript-to-manuscript retrieval and passage matching. Proposal-to-paper retrieval is a separate secondary evaluation. Related research, copied wording, novelty, and plagiarism are different concepts: the model learns relevance/semantic similarity, not plagiarism probability or acceptance decisions. Keep a lexical overlap signal separately labelled if required.

## Verified starting point

Corpus: `D:\CapstoneLens\computer_science_pdfs-20260909T072857Z-1-001\computer_science_pdfs`.

- Current directory count: 3,000 PDFs; metadata supplies titles and abstracts for all 3,000.
- Saved final audit: 3,000 canonical arXiv IDs, 3,000 SHA-256 hashes, and no duplicate normalized titles or available DOIs.
- All 3,000 have a CS classification; 2,970 have exclusively CS categories. The other 30 are pre-existing cross-listed papers. Retain these under the user's CS-related requirement and disclose this distinction.
- The audit establishes these identity checks, not absence of every possible near-duplicate or successful extraction of every page.
- Primary categories are uneven: cs.LG 571, cs.CV 510, cs.AI 432, cs.CL 322, cs.RO 307, with much smaller categories. Count multilabel categories separately when assessing coverage.
- The previous 500-paper CNN encoder achieved test title-proxy Recall@10 of 0.440; its reranker achieved 0.380. These are historical proxy results, not a manuscript-similarity benchmark.

Existing implementation: `scripts/retrieval_models/cnn.py`, `scripts/training/pipeline.py`, and `scripts/training/benchmark.py`. The current encoder uses binary cross-entropy on scaled cosine scores. It does not yet implement the triplet objective, full-document chunking, or evaluation below. The current benchmark uses a lexical pool of 100 documents and short abstract excerpts, so it cannot establish full-corpus manuscript retrieval quality.

## Phase 1 — Freeze and prepare the corpus

1. Recheck hashes against the saved audit; freeze a versioned manifest with PDF path, ID, checksum, title, abstract, categories, and extraction status. Preserve the original PDFs and existing v1 training artifacts.
2. Extract all readable pages, retaining page numbers, section labels where reliable, and character offsets. Detect failed pages, image-only documents, and empty extraction. Report coverage; do not silently claim full-document analysis for partial text.
3. Normalize whitespace and recurring headers/footers without erasing technical symbols or negation. Keep references and boilerplate identifiable; exclude them from the primary semantic ranking and retain an audit trail.
4. Detect normalized-text duplicates and flag highly overlapping papers for review. Group versions and confirmed near-duplicates before splitting. Similar topic alone is not duplication.
5. Freeze approximately 2,400 training, 300 validation, and 300 test papers, grouped by identity and near-duplicate family. Balance major topics where feasible. Grouping and extraction exclusions may change exact usable counts; report them rather than forcing 3,000 usable examples.
6. All derived queries, passages, and augmentations inherit their source paper's split. Both documents in a supervised pair must belong to that split. Training negatives come only from training papers. Keep evaluation query families out of training.
7. Fit a word vocabulary on training text only. Start at a 30,000-token cap, including padding and unknown tokens; measure unknown-token rates by topic. If vocabulary coverage is poor, compare a tokenizer trained from scratch on training text as a separate experiment.
8. Split cleaned text into 256-token passages with 64-token overlap using the model's tokenizer. Respect page boundaries initially and retain multiple page references if a passage crosses pages. Use all readable pages for retrieval, with explicit resource limits and coverage reports.

Output: new `storage/app/retrieval-training/manuscript-3000-v1/` containing corpus manifest, split manifest, records, page passages, extraction report, vocabulary, and data hashes. Proposed outputs in this plan are not generated yet.

Gate: no unresolved exact duplicates, no split leakage, documented topic distribution, and explicit handling of unreadable documents.

## Phase 2 — Build relevance supervision

Use a written rubric: 0 = unrelated to the specific information need; 1 = related background; 2 = directly relevant problem, method, or contribution. Shared words or category labels alone do not establish grade 2. Reviewers should see source passages, not model scores or system identity.

Start with two clearly separated datasets:

| Dataset | Initial planning target | Purpose |
| --- | --- | --- |
| Weak examples | Up to 3 grounded query/passage examples per training paper: approximately 7,200 positive candidates | Learn initial domain associations; not gold labels |
| Reviewed training set | 600 distinct training anchors, each judged against about 5 candidate papers: approximately 3,000 pair judgments | Directly supervise useful cross-paper relationships |
| Human validation | 50 independent anchors, about 20 pooled candidate papers each | Select training settings and aggregation |
| Locked human test | 100 independent anchors, about 20 pooled candidate papers each | Final manuscript retrieval evaluation |

These are workload targets, not sufficient-data or accuracy guarantees. A 20-paper pool is a starting depth; enlarge it to cover evaluated systems' top results. Only the labeled subset constitutes a supervised dataset.

For weak examples, title-to-abstract and abstract-to-supporting-section pairs are possible candidates. Verify that the passage actually supports the anchor. Do not label every pair of sections in one paper as semantically equivalent. Keep copied-title queries as a diagnostic track, not the principal evidence of semantic generalization. In the core experiment, paraphrases are human-written; optional future generated data must be explicitly documented and reviewed.

For reviewed training anchors, use problem descriptions, methods, and contribution passages from training papers. Include independently worded descriptions and cross-paper positives. A typical triplet is an anchor, a directly relevant passage from another manuscript, and a reviewed negative addressing a different problem despite similar terminology. Exclude ambiguous grade-1 papers from the negative class initially. Grade-0 examples are eligible negatives; grade-2 examples are positives.

Mine candidate negatives with TF-IDF/BM25, and later with the team's CNN. Review difficult candidates before assigning negative labels; unjudged does not mean irrelevant. Sample by paper and topic so long papers and dominant categories do not overwhelm training. Avoid counting overlapping windows as independent examples.

Have two reviewers independently judge at least 20% of validation/test pairs and adjudicate disagreements. Each evaluation set should contain paraphrases, same-topic/different-method cases, same-method/different-application cases, generic boilerplate, and technical vocabulary challenges. Include queries without a known relevant result; describe the judgment pool's limits instead of asserting corpus-wide absence.

Record query ID, source paper, positive/negative paper and passage IDs, source offsets, grade, label origin, reviewer, review status, and split. Human labeling is the main external dependency. If reviewed examples are unavailable, only the weak-label prototype is justified.

## Phase 3 — Train the shared CNN encoder

Both input branches share the same trainable encoder. For manuscript retrieval, apply it to passages in both manuscripts, not one truncated PDF string.

```text
Anchor passage   -> random trainable embeddings -> shared CNN -> normalized vector
Positive passage -> random trainable embeddings -> shared CNN -> normalized vector
Negative passage -> random trainable embeddings -> shared CNN -> normalized vector
```

| Setting | Initial experiment |
| --- | --- |
| Embedding dimension | 128 |
| Convolution widths | 3, 4, 5 tokens |
| Channels | 64 per width |
| Pooling | Masked global max pooling |
| Projection | 128 dimensions, L2 normalized |
| Dropout | 0.2 |
| Passage length | 256 tokens |
| Batch size | 16 initially; try 32 if memory allows |
| Optimizer | AdamW, initial learning rate 0.001, weight decay 0.01 |
| Loss | Triplet margin with cosine distance, initial margin 0.2 |
| Maximum epochs | 20, early stopping patience 3 |
| Seeds | 42, 123, 2026 for the selected configuration |

All values are starting settings, not validated optima. With a 30,000-token vocabulary this configuration has approximately 3.96 million parameters, mostly word embeddings. Measure actual memory including gradients, optimizer state, and batches.

Use distance `d(a,b) = 1 - cosine(a,b)` and loss `max(0, d(a,p) - d(a,n) + margin)`. PyTorch supports a custom distance through [TripletMarginWithDistanceLoss](https://docs.pytorch.org/docs/main/generated/torch.nn.TripletMarginWithDistanceLoss.html); verify compatibility with the installed version during implementation.

Training sequence:

1. Run a small diagnostic: finite loss/gradients, padding behavior, known-example overfitting, and improving positive/negative separation. This checks mechanics, not generalization.
2. Train an explicitly labelled weak-data baseline from random initialization.
3. Train the main model with reviewed examples; optionally initialize from the team's weak-data checkpoint. Keep a reviewed-only ablation so any benefit from weak data is measurable.
4. Introduce reviewed hard negatives once easy discrimination is learned. Avoid selecting the single hardest noisy candidate by default.
5. Select checkpoints on human validation retrieval quality, not training loss or exact-title retrieval alone. Save loss curves, validation curves, unknown-token rates, and paper/topic sampling counts.
6. Compare a small validation grid, for example learning rates 0.001/0.0003 and margins 0.1/0.2. Do not tune on the test set. Rerun the selected configuration across three seeds and report variability.

Run one CPU training job at a time on the documented Ryzen 5 3500U / 8 GB laptop, with bounded worker/thread counts and cached token IDs. Benchmark one epoch before estimating completion time. An available GPU may accelerate the same experiment but is not assumed.

## Phase 4 — Build full-manuscript retrieval

1. Cache all corpus passage vectors using the checkpoint hash, tokenizer version, extraction version, and PDF checksum as cache identity. Store vectors compactly; do not reload every PDF per query.
2. Encode the uploaded manuscript's readable passages once. Compare against all eligible published manuscripts in bounded batches. The 100-candidate limit is applied after whole-corpus retrieval, not before it.
3. Start with a documented aggregation: select the strongest passage matches subject to distinct non-overlapping query/candidate passages; average the strongest 3 pairs when available. Compare k=1, 3, and 5 on validation. Record pair count and matched-section coverage; a one-passage match should not imply whole-document similarity.
4. Assess directionality. Query-to-reference coverage can be useful but is asymmetric; for a symmetric document similarity result, combine both directions using a validation-selected rule and disclose it.
5. Return ranked manuscripts with representative matched passages and page references. Diagnose generic passages, repeated boilerplate, and long-document bias.
6. Evaluate CNN-only retrieval and a separate hybrid variant combining BM25 and CNN ranks with reciprocal rank fusion. Hybrid is an experiment; it must not conceal whether the CNN improves over lexical retrieval.

Optional reranker: train the existing vector-combination classifier using the team's trained encoder and reviewed pairs from retrieved candidates. Save it separately. This is not a token-cross-attention model. Add it to deployment only if it improves held-out ranking sufficiently to justify its latency. No pretrained MiniLM reranker in the from-scratch similarity path.

## Phase 5 — Evaluate on the actual task

Run two distinct tracks:

- **Paper-disjoint generalization:** validation/test paper anchors and cross-paper judgments restricted to their respective held-out partition. Exclude the source paper itself. Training never uses text or labels from those held-out papers for weight or vocabulary learning.
- **Repository-scale retrieval:** independent held-out query descriptions search the entire eligible 3,000-paper index, again excluding the source identity when applicable. Training papers may appear as indexed candidates; explicitly report that this track tests new queries against a partly seen corpus, not wholly unseen documents.

For the main manuscript track, compare BM25/TF-IDF, existing CNN retrained on comparable data, new triplet CNN, hybrid retrieval, and optional CNN reranking. All methods receive equivalent document coverage and candidate collections. Pretrained models may be separately labelled reference comparisons only if permitted, and are never part of the submitted from-scratch model.

Report known-relevant Recall@10 and Recall@50, graded nDCG@10, judgment coverage at returned ranks, and performance by topic and query type. Pool and judge each tested system's top results before computing ordinary nDCG; if judgments remain incomplete, label any condensed/judged-only metric explicitly. Include paired query-level uncertainty estimates and seed variability. Human proposal results are separate from manuscript results.

Also report passage relevance, page-citation correctness, late-page match retrieval, false strong matches on unrelated pairs, cold indexing time, warm-query median/p95 latency, peak RAM, and cache size. No universal cosine threshold: any relevance threshold must be selected on validation, evaluated on test, and labelled as a task-specific similarity threshold rather than plagiarism probability.

Useful diagnostic experiments: fixed validation queries with training subsets of 500, 1,000, and approximately 2,400 papers; lexical-overlap slices; title-free inputs; reviewed versus weak labels; easy versus reviewed hard negatives. Keep validation/test fixed across learning-curve runs.

## Phase 6 — Integration and release criteria

Required code work, to be implemented after this plan:

| Area | Required change |
| --- | --- |
| `scripts/training/pipeline.py` | Versioned corpus preparation, grouped/topic-aware splits, passage records, reviewed label ingestion, triplet training, human-validation checkpoint selection |
| `scripts/training/benchmark.py` | Full-corpus and paper-disjoint modes; manuscript passage queries; fair lexical baseline; complete ranking/judgment reporting; performance measurements |
| `scripts/retrieval_models/cnn.py` | Reuse random CNN; add passage batching and preprocessing/checkpoint compatibility checks as needed |
| `scripts/similarity.py` and `app/Services/SimilarityAnalyzer.php` | From-scratch CNN backend, full-page extraction, passage cache, aggregation, page evidence, explicit failures |
| Configuration and reports | Version model/algorithm identity; selectable checkpoint; preserve historical report values and payload compatibility |
| Focused tests | Leakage prevention, padding and empty inputs, checkpoint reproducibility, late-page retrieval, cache invalidation, subject/authorization filtering, explicit failed-backend behavior |

The separate proposal evidence compressor currently uses MiniLM. A CNN source-ranking switch alone does not make the entire application from scratch. Scope the claim precisely: this plan replaces the manuscript similarity path. Any future requirement to replace all pretrained components, including proposal compression, Qwen, or Whisper, requires a separate scope decision.

Release only after:

1. All learned parameter origins are documented and comply with random initialization/team-trained checkpoints.
2. Data checks and split-leakage tests pass; labels and extraction coverage are auditable.
3. The semantic model shows measurable value on held-out, independently worded queries. To claim improvement over lexical retrieval, demonstrate it with the predefined metrics and uncertainty; otherwise report the result honestly and retain the prototype designation.
4. The deployed combination meets a latency/RAM target agreed after initial device profiling, and cites valid source pages.
5. Every eligible published manuscript participates in candidate retrieval; partial extraction and missing models produce explicit warnings, not misleading success.
6. Historical reports remain readable, algorithm changes are versioned, and the trained checkpoint can be rolled back.

## Execution order and deliverables

1. Freeze corpus and splits; produce coverage/duplicate reports.
2. Implement passage preparation and label-review files; create validation/test judgments before model selection.
3. Implement triplet training and a small diagnostic run; benchmark device cost.
4. Complete the reviewed training pilot, train baselines/main CNN, and inspect validation errors.
5. Expand labels where the error analysis justifies it; run selected configurations across seeds.
6. Freeze the chosen system, evaluate once on the locked test set, and produce comparison tables plus representative successes/failures.
7. Integrate full-manuscript inference and verify the application workflow if release gates pass.

Deliver: reproducible split/label files, vocabulary, encoder checkpoint, optional reranker checkpoint, training curves, evaluation report, corpus index, model card, and exact reproduction commands. Do not present new triplet-training commands as already supported by the existing CLI. Human review is the schedule bottleneck; record measured annotation and epoch times before promising a completion date.
