# Manuscript similarity: CPU fine-tuning plan

Prepared: 2026-10-12 (Asia/Taipei).
Status: proposed implementation; no training has been started by creating this document.

## Objective and hardware

Fine-tune `BAAI/bge-small-en-v1.5` for manuscript retrieval on this PC: AMD Ryzen 5 3500U with integrated Radeon Vega 8. Pretrained initialization is allowed and training is required. Human grading remains excluded by user request.

Use CPU execution as the supported path. Do not assume Vega 8 provides CUDA, usable accelerator memory, or a working PyTorch training backend. No cloud GPU, external training machine, or new hardware is required by this plan. Any alternative acceleration would need separate verification and is outside the initial experiment.

Measure installed RAM, available RAM, free disk, and sustained CPU throughput during Task 1. Earlier documents assumed 8 GB RAM; that is an assumption to verify, not a measured specification. Shared integrated graphics memory does not increase the available training budget.

The deliverable is a trained encoder, a reproducible comparison with its unmodified pretrained starting point, and a measured decision about using it. Model training is successful operationally when weights update correctly; a useful improvement requires better held-out retrieval as well.

## Evidence motivating the change

The CNN v2 experiment repaired tokenization and trained on 4,756 weak examples, but selected CNN seed 123 still scored MRR 0.1019 on title-to-abstract and 0.0722 on title-to-passage. Matched BM25 scores were 0.9703 and 0.7193. These are reused-test, same-source identity results, not cross-paper relevance accuracy.

Prior artifacts are documented in `MANUSCRIPT-CNN-V2-MODEL-CARD.md` and `MANUSCRIPT-CNN-IMPROVEMENT-PROGRESS.md`. Preserve their datasets and checkpoints. Treat earlier claims that MiniLM crashed as unresolved until a process exit code or diagnostic establishes the cause. A tool returning early or a quiet log does not establish process failure.

BGE-small is the next candidate, not a proven winner on this corpus. Use the publisher's tokenizer and embedding configuration. The model provides 384-dimensional embeddings and supports up to 512 tokens, but this CPU experiment starts with shorter inputs. Publisher guidance distinguishes query-to-passage instructions from symmetric similarity use; record that policy explicitly and apply it consistently. [BGE model card](https://huggingface.co/BAAI/bge-small-en-v1.5)

## Task tracking

Update this table after each task. Each handoff must state the current task, next task, results, and remaining limitations. Keep incomplete acceptance checks visible rather than marking them complete with a disclaimer.

| Current task | Initial status | Required deliverable | Next task |
| --- | --- | --- | --- |
| 1. Verify local feasibility | Completed — resource gate not passed | Isolated runtime, hardware report, finite-gradient smoke test, measured cost and resource budget. Report: `storage/app/retrieval-training/manuscript-bge-cpu-v1/task-1/feasibility-report.json`; 4 CPU threads was faster, but only 0.92 GB RAM remained versus the 2 GB guard. The initial synthetic triplet had zero loss, so its parameter updates are not sufficient evidence of a meaningful gradient signal. | Task 1 remediation: run an active-loss gradient check after freeing RAM, then reassess the guard before Task 2 |
| 2. Freeze inputs | Completed | Immutable BGE-native inputs at `storage/app/retrieval-training/manuscript-bge-cpu-v1/task-2-inputs/`: 2,378 title→abstract and 2,366 supported title→passage training triplets, fixed 2,378/297/298 split manifest, hashes, token policy, truncation and negative provenance. | 3. Establish untrained baselines, after the Task 1 memory guard is met |
| 3. Establish baselines | Completed | Fixed 297-query validation baselines: title→abstract BGE/BM25/MiniLM MRR 0.9726/0.9790/0.9678; title→grounded-passage 0.9100/0.9983/0.9205. Reports retain fixed candidate counts and zero missing-own-candidate cases. | 4. Fine-tune on CPU, only while the Task 1 RAM guard is met |
| 4. Fine-tune on CPU | Completed — ablation did not improve validation | One CPU float32 epoch with final-two-block tuning, seed 42, margin 0.3, 2,372 microbatches and atomic checkpoints completed in 2,138.9 seconds. Validation MRR was 0.971346 versus the pretrained BGE 0.972632. | 5. Compare and decide |
| 5. Compare and decide | Completed — retain pretrained baseline | The trained ablation regressed validation title→abstract MRR by 0.001286. Per the epoch-zero selection policy, retain the unmodified pretrained BGE; do not use the reused test split to tune or justify a retry. Replication, confidence intervals, and qualitative error analysis remain incomplete. | 6. Test full-manuscript integration only if the pretrained retrieval prototype warrants it |
| 6. Test integration | Not started | Whole-document retrieval, citations, resource and precision tests, model card | None after all checks are resolved |

## Task 1 — Verify local feasibility

1. Inspect the project's existing Python runtime before creating another. Use a project-local virtual environment and pinned compatible dependencies; avoid changing the desktop application's bundled Python installation.
2. Download and pin a specific BGE revision once, recording its identity. Subsequent experiments use cached local files. Record Python, PyTorch, Transformers, and Sentence Transformers versions.
3. Run one process at a time, initially with two CPU compute threads and zero data-loader workers. Compare two versus four threads on the same short smoke workload, then retain the better sustained configuration. Avoid training while corpus indexing, reranking, or another model job runs.
4. Use float32 CPU training initially. Do not enable CUDA, GPU mixed precision, FP16 training, or quantized training in the initial path.
5. Test batches of 1, 2, then 4 triplets at 128 tokens per text, including special tokens and any instruction. Measure complete forward/backward/optimizer steps after warm-up, and repeat under sustained load for several minutes to expose thermal slowdown.
6. Measure peak process working set/private memory and available system memory. Initial proposed guard: retain at least 2 GB available system RAM, or more if other applications need it. Reduce batch size and checkpoint/pause on sustained paging, resource exhaustion, or non-finite values. Confirm this budget against actual installed RAM before running a long job.
7. Record median and p95 microbatch time, checkpoint time, and full validation time. Estimate epoch duration from the actual number of microbatches plus validation; include a conservative allowance for thermal throttling. Do not promise a training duration from the prior CNN timings.

Acceptance: a bounded forward/backward test passes, intended trainable parameters change, frozen parameters do not change, and the measured run fits the resource budget. If not, apply the fallback below before scheduling the full dataset.

## Task 2 — Build better supervision

- Reuse the frozen 2,378 train / 297 validation / 298 reused-test paper split. Keep duplicate families and excluded papers out of conflicting splits.
- Begin with one title-to-own-abstract positive per eligible training paper. The existing 4,756-example CNN file is a provenance source, not a file to accept unchanged: its passage selector checks readability rather than actual support for the title.
- Add at most one passage positive per training paper only after a deterministic training-only support filter links it to abstract content. Exclude author lists, references, boilerplate, unreadable formulas, and low-content windows. Save the selection evidence and rejected counts. Do not use unrestricted same-paper section pairs as positives.
- Sample an explicit negative from the training split, excluding the same paper, duplicate families, near-identical content, and highly overlapping candidates. Start with easy negatives. Add moderately difficult lexical negatives only as a separately reported ablation with false-negative safeguards. Candidate negativity remains an assumption.
- Preserve paper/page IDs, source hashes, selection methods, token counts, truncation rates, and negative provenance. Cap examples per paper so overlapping windows do not dominate.
- Use BGE tokenization everywhere. Do not reuse CNN token IDs, vocabulary, embeddings, or the CNN index. Freeze 128-token training/evaluation inputs first; report how much abstract content is omitted. Later 256-token experiments must use matched baseline inputs too.
- For title-to-passage retrieval, apply the chosen publisher query instruction consistently to both baseline and fine-tuned BGE queries. For symmetric passage comparisons, use a separate recorded policy. Never silently change pooling, normalization, or instruction settings between systems.

No human grading pipeline is introduced. Automated labels and any generated queries remain weak/silver supervision, with their limitations stated.

## Task 3 — Establish matched baselines

Evaluate frozen pretrained BGE-small and BM25 on the validation set before fine-tuning. Include locally cached MiniLM when its runtime is verified. Missing MiniLM does not prevent training, but leaves that comparison incomplete.

Use identical source queries, candidate papers, and visible text spans per track. Report model-specific token limits and any additional truncation. Separate title-to-abstract and title-to-grounded-passage tracks. Record candidate count, missing-own-candidate rate, MRR, Recall@10, and Recall@50; retain query IDs with ranks. Report zero-coverage queries explicitly rather than silently removing them.

The main comparator is unmodified BGE using the same input policy and candidate collection. BM25 remains necessary because the title-based proxy favors lexical matching. Do not tune on the reused test set.

## Task 4 — Conservative CPU fine-tuning

The initial configuration below is a proposed resource-conscious experiment, not a measured optimum.

| Setting | Starting value |
| --- | --- |
| Device and precision | CPU, float32 |
| Trainable weights | Final two transformer blocks; freeze embeddings and earlier blocks |
| Pooling and normalization | Preserve the pinned pretrained model configuration |
| Input length | 128 tokens including special tokens/instruction |
| Microbatch | 2 triplets; reduce to 1 if needed |
| Gradient accumulation | 8 microbatches; normalize partial final accumulation correctly |
| Objective | Explicit cosine-distance triplet loss, initial margin 0.1 |
| Optimizer | AdamW on trainable parameters only |
| Learning rate | 1e-5 initially; 2e-5 only as a bounded second experiment |
| Epoch limit | 3 initially |
| Validation | Before training and after each epoch |
| Selection | Highest validation title-to-abstract MRR; report passage results separately |
| Early stopping | 2 non-improving validation evaluations |
| Reproducibility | Seed 42 first; repeat the chosen setup with 123 and 2026 if feasibility permits |

Freezing most layers still constitutes fine-tuning: pretrained encoder weights in the final blocks update. Report total and trainable parameter counts. Frozen layers still incur forward computation, so this is not a guarantee of fast CPU execution. Keep the frozen portion deterministic if caching its outputs is later introduced; do not add that cache to the first implementation.

Triplet loss is chosen initially because each example carries its own negative at a small microbatch size. Gradient accumulation increases the optimizer's effective batch, but does not supply additional in-batch negatives for a contrastive loss. Larger-batch contrastive or cached-negative losses are a later measured experiment, not an assumption about accumulation. [Sentence Transformers loss guidance](https://www.sbert.net/docs/sentence_transformer/loss_overview.html)

Run a tiny training-only fit/separation check before the first full epoch. Include epoch zero as a selection candidate: retain the pretrained model if every trained checkpoint is worse. Use a small learning rate and validation stopping to limit degradation of pretrained representations.

Log progress every fixed number of steps, including elapsed time and resource measurements. Save model, optimizer, scheduler, random-number states, input-order position, and configuration atomically at bounded intervals. Write a completion marker only after verification. Resume a compatible interrupted run rather than launching a duplicate. Record actual process IDs and exit codes; retain errors and logs.

### If BGE is too slow on this PC

First reduce microbatch size, keep sequence length at 128, and freeze all but the final transformer block. If the measured runtime is still impractical, use pretrained `all-MiniLM-L6-v2` with the same partial-fine-tuning protocol and establish its own unmodified baseline. This still satisfies the fine-tuning requirement. Rebuild the model-specific tokenizer/cache artifacts and document the change. Do not silently substitute a frozen encoder with only a trained scoring threshold.

## Task 5 — Show whether training helped

Compare the selected trained checkpoint with its unmodified pretrained baseline, BM25, and the available MiniLM reference. Evaluate validation and the explicitly reused test split on fixed candidates. Do not add further training rounds in response to test results.

Report MRR, Recall@10/50, topic/length slices, query-level ranks, and paired bootstrap confidence intervals. Resample paper IDs together across tracks because the same paper can appear in multiple diagnostics. Report each replication seed; label a single-seed result preliminary if CPU constraints prevent replication.

Promotion within the prototype requires a positive validation gain over the unmodified model with uncertainty reported, acceptable resource use, and no material regression on the other declared diagnostic track. An interval crossing zero is inconclusive. A completed training run alone does not justify deployment or an accuracy claim.

Inspect representative successes and failures with source passages. Add automated controlled checks for exact matches, edited passages, boilerplate, unrelated content, and late-page matches. These tests establish behavior under controlled conditions; the no-human-grading scope still limits conclusions about real cross-paper relevance.

## Task 6 — Whole-document integration and profiling

Follow `FULL-DOCUMENT-SIMILARITY-IMPLEMENTATION-PLAN.md` for the dedicated similarity service. Index every readable page, with explicit extraction coverage. A model's input limit controls individual passages, not how many pages are considered.

Cache each manuscript's passage vectors and page citations. Invalidate by PDF checksum, extraction version, pinned base revision, trained checkpoint, tokenizer, pooling, instruction policy, and passage settings. Use model-specific embeddings; the old CNN vectors cannot be reused.

Build a small end-to-end sample first, then time full indexing if the selected model warrants it. A 384-D float32 store for 228,832 vectors is about 351.5 MB in decimal units; float16 would be about 175.7 MB. These estimates exclude metadata, model memory, and query buffers, and assume the same passage count, which BGE tokenization may change.

Store citation metadata in an indexed on-disk format or use line offsets; avoid loading hundreds of megabytes of nested JSON for every query. Aggregate distinct nonoverlapping matches by paper, preserve citations on both sides, and suppress repeated boilerplate evidence. Compare BM25 alone, dense retrieval alone, and any combined ranking on the same evaluation tracks before adopting a hybrid.

Measure fresh-process startup, first-query time, warmed median/p95 latency, peak memory, index size, and end-to-end PDF processing separately. Use distinct representative manuscripts; the earlier 20 title-query vector-scan measurement is not a full similarity-request benchmark. Verify a match appearing only after page six is retrieved with its correct citation.

If introducing float16 storage or quantized CPU inference, compare against regenerated float32 reference vectors on a fixed sample, measuring top-k agreement and retrieval metrics. Missing historical float32 files does not prevent regeneration. Treat compression as a separately verified change.

Keep existing report history intact. Label outputs as similarity/retrieval evidence; cosine similarity multiplied by 100 is not a calibrated plagiarism probability. Deployment remains a separate decision based on the evidence and device measurements.

## Artifacts and completion

Write new outputs under `storage/app/retrieval-training/manuscript-bge-cpu-v1/`, using separate task subdirectories and immutable completed runs. Save hardware/runtime reports, pinned model/dependency identities, code/data hashes, split manifests, baseline ranks, checkpoints, resumable training state, curves, per-seed comparisons, coverage, performance measurements, and a final model card with exact reproduction commands.

Do not schedule a large hyperparameter grid or encode the entire corpus before the feasibility and validation gates pass. This plan's immediate next step is Task 1: demonstrate and measure a real CPU training step on this PC.
