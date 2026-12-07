"""Matched weak-proxy comparison for a random-initialized CNN and BM25.

Historical pretrained results can be retained as archived context, but this
executable never loads a pretrained model or tokenizer.
"""

import argparse
import collections
import hashlib
import json
import math
from pathlib import Path
import random
import sys

import torch

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))
from retrieval_models.cnn import encode_texts, ids, load_checkpoint
from retrieval_models.tokenization import tokenize, tokenizer_manifest


VERSION = "manuscript-cnn-comparison-v3"


def digest(path):
    value = hashlib.sha256()
    with Path(path).open("rb") as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b""):
            value.update(block)
    return value.hexdigest()


def jsonl(path):
    with Path(path).open(encoding="utf-8") as stream:
        return [json.loads(line) for line in stream if line.strip()]


def rank_metrics(scores, source_ids, candidate_ids):
    ranks = []
    for index, source in enumerate(source_ids):
        order = torch.argsort(scores[index], descending=True).tolist()
        ranks.append(next(position for position, candidate in enumerate(order, 1) if candidate_ids[candidate] == source))
    return ranks


def bm25_scores(queries, documents):
    doc_tokens = [tokenize(text) for text in documents]
    df = collections.Counter(token for document in doc_tokens for token in set(document))
    average = sum(map(len, doc_tokens)) / max(1, len(doc_tokens)); count = len(doc_tokens)
    values = []
    for query in queries:
        q = set(tokenize(query)); row = []
        for document in doc_tokens:
            frequencies = collections.Counter(document)
            row.append(sum(math.log((count - df[token] + .5) / (df[token] + .5) + 1) *
                           (frequencies[token] * 2.0 / (frequencies[token] + 1.2 * (1 - .75 + .75 * len(document) / max(1, average))))
                           for token in q if token in frequencies))
        values.append(row)
    return torch.tensor(values)


def summarize(ranks):
    return {"queries": len(ranks), "recall_at_10": sum(rank <= 10 for rank in ranks) / len(ranks),
            "recall_at_50": sum(rank <= 50 for rank in ranks) / len(ranks), "mrr": sum(1 / rank for rank in ranks) / len(ranks), "ranks": ranks}


def bootstrap_difference(left, right, seed=42, samples=1000):
    if len(left) != len(right):
        raise ValueError("Paired bootstrap requires aligned query ranks")
    rng = random.Random(seed); differences = []
    values = [(1 / a) - (1 / b) for a, b in zip(left, right)]
    for _ in range(samples):
        differences.append(sum(values[rng.randrange(len(values))] for _ in values) / len(values))
    differences.sort()
    return {"metric": "MRR difference", "cnn_minus_reference": sum(values) / len(values), "samples": samples,
            "95_percentile_interval": [differences[int(.025 * samples)], differences[int(.975 * samples) - 1]]}


def slice_metrics(ranks, rows, vocab):
    groups = collections.defaultdict(list)
    title_lengths = [len(tokenize(row["anchor_text"])) for row in rows]
    sorted_lengths = sorted(title_lengths)
    short, long = sorted_lengths[len(sorted_lengths) // 3], sorted_lengths[(2 * len(sorted_lengths)) // 3]
    for rank, row, length in zip(ranks, rows, title_lengths):
        tokens = tokenize(row["anchor_text"])[:256]
        oov = sum(token not in vocab for token in tokens) / max(1, len(tokens))
        groups[f"topic:{row['primary_category']}"] .append(rank)
        groups["title_length:short" if length <= short else "title_length:medium" if length <= long else "title_length:long"].append(rank)
        groups["title_oov:zero" if oov == 0 else "title_oov:nonzero"].append(rank)
    return {name: {"queries": len(values), "mrr": sum(1 / rank for rank in values) / len(values), "recall_at_10": sum(rank <= 10 for rank in values) / len(values)}
            for name, values in sorted(groups.items())}


def track_rows(rows, origin):
    return [row for row in rows if row["positive_origin"] == origin]


def compute_track(rows, vocab, cnn_models):
    queries = [row["anchor_text"] for row in rows]
    documents = [row["positive_text"] for row in rows]
    source_ids = [row["anchor_paper_id"] for row in rows]
    candidates = [row["positive_paper_id"] for row in rows]
    ranks = {"bm25": rank_metrics(bm25_scores(queries, documents), source_ids, candidates)}
    for name, (model, model_vocab) in cnn_models.items():
        ranks[name] = rank_metrics(encode_texts(model, model_vocab, queries, 256) @ encode_texts(model, model_vocab, documents, 256).T, source_ids, candidates)
    return ranks


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--data", required=True, type=Path)
    parser.add_argument("--parent", required=True, type=Path)
    parser.add_argument("--passages", required=True, type=Path)
    parser.add_argument("--training", required=True, type=Path)
    parser.add_argument("--output", required=True, type=Path)
    args = parser.parse_args()
    if args.output.exists():
        raise FileExistsError(f"Refusing to overwrite existing output: {args.output}")
    test_rows = jsonl(args.data / "weak_test.jsonl")
    topics = {row["paper_id"]: row["primary_category"] for row in jsonl(args.parent / "corpus_manifest.jsonl")}
    for row in test_rows:
        row["primary_category"] = topics[row["anchor_paper_id"]]
    vocab = json.loads((args.passages / "vocabulary.json").read_text(encoding="utf-8"))
    # Seed variability is reported from Task 3. Keep only the preselected
    # seed-123 model resident for this strictly from-scratch comparison.
    model, model_vocab, _ = load_checkpoint(args.training / "seed-123", "encoder")
    cnn_models = {"cnn_seed_123": (model, model_vocab)}
    tracks, all_cnn_ranks, all_bm25_ranks = {}, [], []
    for origin, name in (("same_source_title_to_metadata_abstract_identity_proxy", "title_to_abstract"),
                         ("same_source_title_to_substantive_passage_identity_proxy", "title_to_substantive_passage")):
        rows = track_rows(test_rows, origin)
        print(f"Computing {name} for {len(rows)} matched candidates", flush=True)
        ranks = compute_track(rows, vocab, cnn_models)
        selected = ranks["cnn_seed_123"]
        tracks[name] = {"candidate_count": len(rows), "coverage": {"query_papers": len(rows), "own_usable_candidate": len(rows)},
                        "systems": {system: summarize(system_ranks) for system, system_ranks in ranks.items()},
                        "selected_cnn_vs_bm25": bootstrap_difference(selected, ranks["bm25"]),
                        "selected_cnn_slices": slice_metrics(selected, rows, vocab)}
        all_cnn_ranks.extend(selected); all_bm25_ranks.extend(ranks["bm25"])
    historical = json.loads((args.passages.parent / "manuscript-3000-v1-minilm-comparison.json").read_text(encoding="utf-8")) if (args.passages.parent / "manuscript-3000-v1-minilm-comparison.json").is_file() else None
    report = {"schema_version": VERSION, "evaluation_scope": "reused test split; same-source identity weak proxies only", "candidate_policy": "Each track uses exactly its Task-2 own-positive candidate pool for every system.",
              "tracks": tracks, "combined_selected_cnn_vs_bm25": bootstrap_difference(all_cnn_ranks, all_bm25_ranks), "pretrained_models_used": False,
              "tokenizer": tokenizer_manifest(), "training_complete_sha256": digest(args.training / "COMPLETE.json"), "data_complete_sha256": digest(args.data / "COMPLETE.json"), "vocabulary_sha256": digest(args.passages / "vocabulary.json"),
              "historical_pretrained_reference": historical, "historical_reference_note": "Historical pretrained results are read only for context and are not recomputed or compared as a current experiment.",
              "limitations": ["No human relevance labels; all tracks are same-source identity proxies.", "The test split was previously used and is reused here.", "Scores do not support claims about cross-paper relevance, novelty, or plagiarism."]}
    args.output.mkdir(parents=True)
    (args.output / "comparison_report.json").write_text(json.dumps(report, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    hashes = {path.relative_to(args.output).as_posix(): digest(path) for path in args.output.rglob("*") if path.is_file()}
    (args.output / "data_hashes.json").write_text(json.dumps(hashes, indent=2) + "\n", encoding="utf-8")
    (args.output / "COMPLETE.json").write_text(json.dumps({"schema_version": VERSION, "data_hashes_sha256": digest(args.output / "data_hashes.json"), "next_task": 5}, indent=2) + "\n", encoding="utf-8")
    print(json.dumps({name: {system: round(value["mrr"], 4) for system, value in track["systems"].items()} for name, track in tracks.items()}))


if __name__ == "__main__":
    main()
