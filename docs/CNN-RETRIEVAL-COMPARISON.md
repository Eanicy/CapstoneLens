# CNN retrieval implementation and evaluation

## Current measured status (2026-10-09)

The corpus contains 500 PDFs with 500 distinct canonical IDs and no exact checksum duplicates or multiple versions. Metadata covers 247; PDF extraction supplied abstracts for 243 more; 10 still lack a usable abstract. The frozen 80/10/10 split has 400/50/50 papers, of which 393/47/50 have both title and abstract. The 243 fallback records need title and abstract review before a final experiment. The split SHA-256 is `a898eff645eccdba6cc89c069ad51d56ff35bbb5cc62e8d520e939b4a074ec7b`; the accepted weak pair file SHA-256 is `ea6bbb2eecdd2e6fedf3010e5e2c5cb63d36311f8fb603c353f04f723519cf0f`.

There are 490 title queries and 1,470 weak pairs (one same-source positive, one distant-topic weak negative, and one hard-negative candidate per query). The 490 hard-negative candidates are excluded from training pending review. Each CNN used 786 training pairs. The encoder began from random weights; the reranker initialized from the team's encoder and has a separate checkpoint. Both checkpoints are saved under `storage/app/retrieval-models/` and ignored by Git.

| Model | Validation title-proxy Recall@10 | Test title-proxy Recall@10 | Test title-proxy MRR |
| --- | ---: | ---: | ---: |
| TF-IDF on title + abstract | — | 1.000 | 1.000 |
| MiniLM encoder | — | 1.000 | 0.983 |
| CNN encoder | 0.426 | 0.440 | 0.262 |
| CNN reranker | 0.404 | 0.380 | 0.154 |

The reranker **did not improve** title-proxy retrieval in this run. The test queries are exact paper titles, so lexical matching has a large built-in advantage; even TF-IDF on abstracts alone yielded 1.000 Recall@10 and 0.972 MRR. The CNN's gap against both TF-IDF and the historical MiniLM reference is still a clear failure on this proxy. Recall@50 is 1.0 for all methods because the test split has only 50 usable candidates, so it is not informative. These metrics do not establish capstone proposal relevance. The human proposal benchmark, judgment coverage, warm latency, memory, and online retrieval measurements remain unmeasured. Lexical retrieval is the deployment default; the MiniLM result is historical and is not an allowed runtime route.

## Reproduce the local corpus experiment

The original PDFs and `arxiv_metadata.json` remain read only. Python dependencies are listed in `requirements.txt`. The generated data and weights are ignored by Git. Use a new checkpoint directory for each run; training refuses to overwrite an existing one.

```powershell
$python = 'D:\CapstoneLens\tools\python\python.exe'
$corpus = 'D:\CapstoneLens\computer_science_pdfs-20260909T072857Z-1-001\computer_science_pdfs'
$data = 'storage/app/retrieval-training/v1'
& $python scripts/training/pipeline.py prepare --corpus $corpus --output $data --seed 42
& $python scripts/training/pipeline.py pairs --data $data --seed 42
& $python scripts/training/pipeline.py train-encoder --data $data --output storage/app/retrieval-models/cnn-encoder-title-v1 --seed 42
& $python scripts/training/pipeline.py train-reranker --data $data --encoder storage/app/retrieval-models/cnn-encoder-title-v1 --output storage/app/retrieval-models/cnn-reranker-title-v1 --seed 42
& $python scripts/training/pipeline.py evaluate --data $data --encoder storage/app/retrieval-models/cnn-encoder-title-v1 --reranker storage/app/retrieval-models/cnn-reranker-title-v1
```

The training pair generator creates title to abstract positives. They are weak, automatically generated labels. It intentionally does not fabricate proposal queries from copied abstract sentences. Grounded proposal queries need generation and review before adding them to training. Candidate hard negatives are marked `needs_review` and are excluded from training until their status is changed to `approved_negative` by a reviewer. The initial model can train on unreviewed distant-topic weak negatives, so the result remains a prototype. The CNN reranker combines shared CNN vectors, their absolute difference, and element-wise product; it has no token-level cross-attention.

## Human proposal evaluation

Create 30–50 independent capstone proposal queries in a JSONL file with `query_id` and `query_text`. Create a second JSONL file of judgments with `query_id`, `paper_id`, `grade` (0 unrelated, 1 background, 2 directly relevant), `reviewer`, and `review_status: adjudicated`. Pool candidate papers from lexical and from-scratch CNN systems, plus random papers. Two reviewers should overlap on a subset and record resolution notes. Include no-relevant-paper queries. Do not turn unjudged papers into grade zero.

```powershell
& $python scripts/training/benchmark.py --data $data --queries path/to/human_queries.jsonl --judgments path/to/adjudicated_judgments.jsonl --output storage/app/retrieval-training/benchmark-v1 --encoder-checkpoint storage/app/retrieval-models/cnn-encoder-title-v1 --reranker-checkpoint storage/app/retrieval-models/cnn-reranker-title-v1
```

The benchmark compares full-corpus lexical retrieval, lexical reranking, and optional from-scratch CNN encoder/reranker runs on the same lexical top-100 candidate pool. It ranks complete titles and abstracts, reranks up to 50, and scores the top 10. Its CSV includes per-query pooled nDCG@10, known-relevant Recall@10 and Recall@50, judgment coverage, and cold subprocess latency including model loading. The fixed pool isolates ranking on common candidates; a future end-to-end candidate selection experiment and a separately frozen online corpus are still needed. Human evaluation results must not be inferred from synthetic-query retrieval results.

## Runtime selection

Set `RETRIEVAL_ENCODER_BACKEND` and `RETRIEVAL_RERANKER_BACKEND` to `lexical` for production. `cnn` is available only when `RETRIEVAL_CNN_EXPERIMENTAL=true` and absolute `CNN_ENCODER_CHECKPOINT` and `CNN_RERANKER_CHECKPOINT` paths are supplied. Pretrained and unknown backend requests are rejected before Python runs and produce an explicit lexical fallback warning. Each successfully ranked source records the requested and actual backends. Evidence compression and full-manuscript similarity use the model-free lexical route.

CNN and lexical scores have different scales. Use within-system ordering and ranking metrics, not direct score comparisons. Qwen qualitative assessment and Whisper pitch processing are unchanged.
