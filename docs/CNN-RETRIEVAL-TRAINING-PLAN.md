# CNN retrieval and reranking training plan

Status: Prototype implementation completed on 2026-10-09. See [CNN-RETRIEVAL-COMPARISON.md](CNN-RETRIEVAL-COMPARISON.md) for corpus audit, weak-label training results, runtime switches, and remaining human evaluation work. MiniLM remains the default.

## Objective and scope

Train two neural models using the team's arXiv Computer Science corpus:

1. A Siamese CNN encoder for retrieving relevant manuscripts.
2. A CNN pair classifier for reranking the retrieved manuscripts.

Retain both existing MiniLM models, their configuration, and their inference paths as selectable baselines. Do not delete, overwrite, or replace their weights. Keep MiniLM as the default until the trained alternatives have been evaluated and a deployment choice is made.

Qwen continues to generate qualitative assessments from retrieved evidence. Whisper continues to process pitches. The CNN models learn relevance; they do not decide novelty, plagiarism, or proposal acceptance.

## Corpus

Source directory:

```text
D:\CapstoneLens\computer_science_pdfs-20260909T072857Z-1-001\computer_science_pdfs
```

Directory inventory on 2026-10-09: 500 PDF files and one JSON file, `arxiv_metadata.json`. The manuscripts have no human relevance labels. File count is not yet a verified count of distinct canonical papers; confirm identity and duplicates during preparation.

The metadata contains titles, abstracts, canonical arXiv IDs, categories, and checksums for inspected records. Prefer verified metadata titles and abstracts, with PDF extraction as a fallback. Audit metadata coverage before assuming it describes every PDF. Begin with title/abstract relevance because the application's academic retrieval currently ranks those fields. Full-document passage similarity is a later evaluation track.

Treat the original PDFs and metadata as read-only inputs. Store extracted text, splits, labels, checkpoints, and reports separately.

## Existing baselines and integration points

| Component | Existing model or file | Planned treatment |
| --- | --- | --- |
| Encoder | `sentence-transformers/all-MiniLM-L6-v2` | Preserve as a selectable baseline |
| Reranker | `cross-encoder/ms-marco-MiniLM-L-6-v2` | Preserve as a selectable baseline |
| Academic retrieval | `scripts/rerank_academic_research.py` | Add backend selection while preserving the current contract |
| Manuscript similarity | `scripts/similarity.py` | Preserve; integrate CNN support only after academic retrieval validation |
| PHP integration | `app/Services/AcademicResearchReranker.php`, `app/Services/SimilarityAnalyzer.php` | Pass selected backend configuration and preserve existing callers |
| Configuration | `config/services.php`, `.env.example` | Add independent encoder/reranker backend settings |
| Evidence selection | `scripts/evidence_compression.py` and its encoder caller | Evaluate separately from source ranking |

Proposed settings, to be implemented:

```env
RETRIEVAL_ENCODER_BACKEND=minilm
RETRIEVAL_RERANKER_BACKEND=minilm
CNN_ENCODER_CHECKPOINT=/absolute/path/to/cnn-encoder-checkpoint
CNN_RERANKER_CHECKPOINT=/absolute/path/to/cnn-reranker-checkpoint
```

Keep existing MiniLM model-name settings. New settings must support MiniLM/MiniLM, CNN/MiniLM, MiniLM/CNN, and CNN/CNN combinations. Record the requested and actual backends for each run. If a CNN checkpoint is missing, produce an explicit failure or recorded fallback; do not report a MiniLM fallback as CNN performance.

## Phase 1: Prepare and split the corpus

1. Build a manifest linking each PDF to its canonical arXiv ID, checksum, metadata, and extraction status.
2. Detect duplicate content, multiple versions, unreadable PDFs, missing abstracts, and extraction artifacts. Preserve technical terms, formulas represented as text where useful, and negations.
3. Export normalized records containing `paper_id`, `title`, `abstract`, `categories`, `source_path`, and provenance. Keep raw and cleaned text separately.
4. Group versions and near-duplicate manuscripts before splitting. Inspect category coverage and document imbalance.
5. Create a reproducible paper-level split, initially 80% training, 10% validation, and 10% test. With 500 usable independent papers this is approximately 400/50/50; actual counts depend on grouping and exclusions.
6. Freeze the split manifest before generating queries, fitting vocabulary, or selecting training negatives. All derived examples from a paper inherit its split.

Fit vocabulary, token statistics, and learned preprocessing on training data only. Validation chooses hyperparameters; test data is reserved for final reporting. Held-out papers may be encoded as retrieval candidates at evaluation time, but must not contribute training examples or learned vocabulary fitting.

Deliverables: corpus manifest, cleaned records, split manifest, and extraction/coverage report.

## Phase 2: Create weak training labels

Use two sources of training pairs:

- Title-to-abstract pairs from the same paper as weak positive examples.
- Short proposal-like queries generated from each training paper's abstract, paired with that paper as a presumed relevant source.

Qwen may generate 3–5 varied queries per training paper covering its problem, approach, and application. Require grounded wording and reject copied abstracts, unsupported claims, trivial title copies, and duplicates. Record the generator version, prompt, seed where supported, source paper, and review status.

At five accepted queries per training paper, 400 training papers yield up to 2,000 synthetic queries. Pairing each query with one source abstract yields 2,000 assumed positive pairs before adding other candidates. These are derived examples, not 2,000 independent manuscripts or human judgments.

Negative construction:

1. Sample clearly different-topic papers as candidate easy negatives.
2. Use TF-IDF/BM25 retrieval to find similar-topic candidate hard negatives.
3. Review ambiguous pairs because another manuscript can also be relevant. Exclude uncertain candidates or mark them for review instead of forcing a negative label.
4. Prevent a query from being paired with another version of its source as a negative.

Use binary relevance for the first training implementation. Reserve graded human relevance labels for evaluation and a later supervised refinement. Titles paired with their own abstracts are a useful proxy task, but success on that task alone does not establish capstone proposal relevance.

Example pair schema:

```json
{
  "query_id": "query-001",
  "query_text": "A proposal-style description of the problem and approach",
  "query_source_paper_id": "canonical-arxiv-id",
  "candidate_paper_id": "candidate-arxiv-id",
  "candidate_title": "Paper title",
  "candidate_abstract": "Paper abstract",
  "label": 1,
  "label_origin": "same-source-weak-positive",
  "review_status": "unreviewed",
  "split": "train"
}
```

Deliverables: versioned pair dataset, query-generation log, and reviewed sample demonstrating weak-label quality.

## Phase 3: Build a human-labeled evaluation set

Create an initial target of 30–50 real or independently written capstone-style proposal queries. This is a pilot target, not a statistical guarantee. Queries should reflect the application's proposal fields and should not merely paraphrase one target paper. Group similar proposals and keep evaluation queries out of training.

For each query, pool candidates from lexical retrieval and all available comparison systems, supplemented by some random candidates. Judge the union using:

| Grade | Meaning |
| --- | --- |
| 0 | Does not provide useful evidence for the proposal |
| 1 | Related background or partially relevant evidence |
| 2 | Directly relevant to the problem, method, or application |

Use two reviewers for an overlapping subset, document disagreements, and resolve them using the rubric. Record judgment provenance. Include queries with no relevant paper in the corpus and describe corpus coverage limitations.

Qwen can assist with training labels, but final evaluation labels must be human-reviewed. Unjudged candidates are not automatically irrelevant. Report pooling depth and judgment coverage; report Recall@10 relative to known relevant items in the judged pool unless exhaustive corpus judgments are available.

Maintain two reported tracks:

- Paper-disjoint synthetic-query evaluation to test generalization beyond training papers.
- Human proposal-query evaluation to test the actual application task.

Deliverables: query set, relevance judgments, reviewer rubric, and adjudication notes.

## Phase 4: Train the Siamese CNN encoder

Initial architecture:

- Training-corpus word vocabulary with padding and unknown tokens.
- Trainable word embeddings, initially 100–200 dimensions.
- Parallel one-dimensional convolutions with window sizes 3, 4, and 5.
- Masked pooling so padding cannot dominate representations.
- Dropout and a projection to a 128–256-dimensional vector.
- L2 normalization for cosine retrieval.
- Shared encoder weights for query and paper branches.

These are starting hyperparameters, to be selected on validation results. Use random initialization for the initial experiment so all CNN parameters are trained by the team. External pretrained embeddings or pretrained-model fine-tuning may be separate experiments if permitted; record their origin clearly.

Train with a contrastive or triplet objective that increases relevance separation. Start with reviewed easy negatives, then introduce reviewed hard negatives. Avoid treating multiple relevant documents as negatives within a batch.

Record seed, split hash, dataset version, vocabulary, maximum sequence lengths, loss, optimizer, learning rate, and checkpoint selection. Choose the checkpoint using validation retrieval metrics, with early stopping. Compare multiple seeds if resources allow.

Deliverables: encoder checkpoint, tokenizer/vocabulary, training curves, and validation report.

## Phase 5: Train the CNN reranker

Encode query and candidate text with CNN branches. Combine query vector, candidate vector, absolute difference, and element-wise product, then use a small dense network to predict relevance. Train with binary cross-entropy on reviewed and weakly labeled pairs, with label origin retained for analysis.

This is a CNN pair classifier. Document that architecture accurately; its vector-combination layer does not reproduce a transformer's token-level cross-attention.

The reranker may initialize from the team's trained encoder. Save it as a separate artifact so later reranker training cannot overwrite the standalone encoder checkpoint. Validate against negatives drawn from the retriever's candidate set, because reranking random unrelated papers alone is too easy.

Select checkpoints with validation ranking metrics and early stopping. Check whether reranking improves the encoder's ordering; a second model is not automatically an improvement.

Deliverables: reranker checkpoint, training curves, and incremental ranking evaluation.

## Phase 6: Compare performance fairly

| Experiment | Encoder/retrieval | Reranker | Purpose |
| --- | --- | --- | --- |
| A | TF-IDF cosine | None | Simple corpus-fitted baseline |
| B | MiniLM | None | Existing encoder baseline |
| C | CNN | None | Isolate encoder quality |
| D | MiniLM | MiniLM | Existing full pipeline |
| E | CNN | MiniLM | Isolate changing the encoder in the pipeline |
| F | MiniLM | CNN | Isolate changing the reranker in the pipeline |
| G | CNN | CNN | Entire team-trained retrieval pipeline |

Use identical query text, candidate records, text fields, candidate counts, and reranking limits. Freeze online search responses for reproducible runs. Report local manuscripts and online works separately.

For academic retrieval, preserve the current envelope of up to 100 candidates, rerank the strongest 50, and supply the top 10. Evaluate both a common fixed candidate set for reranker comparisons and each system's own retrieved candidates for end-to-end comparisons. This separates ranking ability from candidate-selection effects.

Primary metrics:

- nDCG@10 for graded ordering quality.
- Recall@10 and Recall@50 against available human judgments, stating coverage limitations.
- Reranking gain over the corresponding encoder-only ranking.
- Per-query median and p95 latency, with model loading measured separately from warm inference.
- Peak memory, checkpoint size, hardware, and number of threads.

Use per-query results and paired uncertainty estimates when the sample permits. Report absolute results and tradeoffs rather than promising to outperform MiniLM. Do not compare raw CNN probabilities with MiniLM cosine or reranker scores as if their scales were equivalent.

Deliverables: reproducible benchmark command, metrics CSV/JSON, plots, and comparison report.

## Phase 7: Integrate selectable backends

1. Add CNN model modules and checkpoint loading without removing MiniLM code.
2. Add independent backend switches and checkpoint validation.
3. Preserve academic reranking output structure, source IDs, ranking limits, and error handling.
4. Keep each backend's cached vectors separate and key caches by corpus/text version, preprocessing, and checkpoint identity.
5. Add meaningful checks for padding, ranking order, checkpoint incompatibility, source-ID preservation, and MiniLM behavior under default configuration.
6. Run existing relevant Python and Laravel integration checks.
7. Add the manuscript-similarity path only after validating its document/passages behavior. Academic ranking results alone do not validate full-document similarity.

Evidence compression currently uses the MiniLM encoder to rank sentences against proposal fields. For the initial retrieval benchmark, disable compression consistently or hold it fixed for all systems. In a separate experiment, evaluate CNN-driven sentence selection for source fidelity, field coverage, and preservation of qualifications. Keep the MiniLM selector available for comparison.

For assessment comparisons, keep Qwen model/version, prompt, context budget, output budget, temperature, and evidence format fixed. Assess citation grounding and useful source comparisons separately from retrieval metrics.

Deliverables: selectable runtime backends, compatibility checks, and updated configuration documentation.

## Proposed artifact layout

```text
scripts/training/                 # preparation, pair building, training, evaluation
scripts/retrieval_models/         # CNN architecture and inference adapters
storage/app/retrieval-training/   # manifests, cleaned data, labels, splits, reports
<configured-model-directory>/    # separate versioned CNN checkpoints
docs/CNN-RETRIEVAL-COMPARISON.md   # final methodology and measured results
```

These paths are proposed, not created by this draft. Keep large generated datasets and model weights out of Git, consistent with the repository's existing weight policy. Save the small reproducibility manifests and methodology needed to recreate experiments. Never overwrite the existing model directory contents.

## Completion criteria

- The 500-file input inventory has been audited and the usable independent paper count recorded.
- Frozen paper groups and query groups prevent leakage into validation/test examples.
- Both CNN checkpoints were trained by the team, with reproducible training logs and documented parameter origins.
- Synthetic/weak labels are distinguished from human judgments.
- Both MiniLM models remain usable, selectable, and the default configuration retains current behavior.
- The comparison matrix is measured on a human-reviewed evaluation set with stated judgment coverage.
- The CNN reranker's benefit or lack of benefit is reported explicitly.
- Integration preserves source contracts and records any fallback.
- Final reporting states that 500 papers may support a prototype but do not guarantee strong generalization to all Computer Science proposals.

## Method references

- [Synthetic query generation for retrieval training](https://sbert.net/examples/sentence_transformer/unsupervised_learning/query_generation/)
- [Retrieve and rerank workflow](https://sbert.net/examples/sentence_transformer/applications/retrieve_rerank/README.html)
- [TF-IDF and text feature extraction](https://scikit-learn.org/stable/modules/feature_extraction.html)

These references support data preparation and evaluation concepts. The proposed CNN architectures are implementation choices for this project, not claims that the referenced transformer implementations are CNNs.
