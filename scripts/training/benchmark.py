"""Evaluate lexical and optional from-scratch CNN retrieval on reviewed queries.

The benchmark refuses weak or unreviewed labels. It intentionally contains no
pretrained encoder/reranker experiment: lexical retrieval is the reference and
CNN checkpoints are an explicit, separately reported experimental route.
"""

import argparse
import collections
import csv
import json
import math
import os
import statistics
import subprocess
import sys
import time
from pathlib import Path

from pipeline import read_jsonl, write_json, write_jsonl


EXPERIMENTS = {
    "A_lexical": ("lexical", "none", "full_corpus"),
    "B_lexical_reranked": ("lexical", "lexical", "full_corpus"),
    "C_cnn_on_lexical_pool": ("cnn", "none", "lexical_top_100"),
    "D_cnn_reranked_on_lexical_pool": ("cnn", "cnn", "lexical_top_100"),
}


def validate_judgments(rows, paper_ids):
    qrels = collections.defaultdict(dict)
    for row in rows:
        if row.get("review_status") != "adjudicated" or not str(row.get("reviewer") or "").strip():
            raise ValueError("Benchmark judgments must be human-reviewed and adjudicated")
        query_id, paper_id, grade = row.get("query_id"), row.get("paper_id"), row.get("grade")
        if not isinstance(query_id, str) or not isinstance(paper_id, str) or paper_id not in paper_ids:
            raise ValueError("Every judgment must identify a known query and paper")
        if isinstance(grade, bool) or not isinstance(grade, int) or grade not in (0, 1, 2):
            raise ValueError("Judgment grade must be an integer 0, 1, or 2")
        if paper_id in qrels[query_id] and qrels[query_id][paper_id] != grade:
            raise ValueError("Conflicting adjudicated grades for the same query/paper")
        qrels[query_id][paper_id] = grade
    if not qrels:
        raise ValueError("At least one adjudicated judgment is required")
    return qrels


def run_runner(python, query, candidates, encoder, reranker, encoder_checkpoint, reranker_checkpoint):
    env = dict(os.environ)
    env.update({"RETRIEVAL_ENCODER_BACKEND": encoder, "RETRIEVAL_RERANKER_BACKEND": reranker,
                "CNN_ENCODER_CHECKPOINT": encoder_checkpoint or "", "CNN_RERANKER_CHECKPOINT": reranker_checkpoint or ""})
    sources = [{"source_id": row["paper_id"], "title": row["title"], "abstract_text": row["abstract"]} for row in candidates]
    request = {"proposal_text": query, "sources": sources, "compression_enabled": False, "rerank_limit": 50}
    started = time.perf_counter()
    process = subprocess.run([python, str(Path(__file__).resolve().parents[1] / "rerank_academic_research.py")],
                             input=json.dumps(request), text=True, capture_output=True, env=env, check=False)
    elapsed = (time.perf_counter() - started) * 1000
    if process.returncode:
        raise RuntimeError(process.stderr[-1500:] or process.stdout[-1500:])
    order = [row["source_id"] for row in json.loads(process.stdout)]
    expected = {row["paper_id"] for row in candidates}
    if len(order) != len(expected) or set(order) != expected:
        raise RuntimeError("Runner omitted, duplicated, or introduced a source ID")
    return order, elapsed


def metrics(order, judgments, k=10):
    top = order[:k]
    ideal = sorted(judgments.values(), reverse=True)[:k]
    ideal_gain = sum((2 ** grade - 1) / math.log2(position + 2) for position, grade in enumerate(ideal))
    dcg = sum((2 ** judgments[paper] - 1) / math.log2(position + 2)
              for position, paper in enumerate(top) if paper in judgments)
    known_relevant = {paper for paper, grade in judgments.items() if grade > 0}
    return {"ndcg_at_10_pooled": dcg / ideal_gain if ideal_gain else None,
            "recall_at_10_known_relevant": len(set(top) & known_relevant) / len(known_relevant) if known_relevant else None,
            "recall_at_50_known_relevant": len(set(order[:50]) & known_relevant) / len(known_relevant) if known_relevant else None,
            "judged_at_10": sum(paper in judgments for paper in top),
            "known_relevant_count": len(known_relevant)}


def summarize(rows):
    latency = sorted(row["latency_ms_including_model_load"] for row in rows)
    values = {}
    for key in ("ndcg_at_10_pooled", "recall_at_10_known_relevant", "recall_at_50_known_relevant", "judged_at_10"):
        present = [row[key] for row in rows if row[key] is not None]
        values[key] = sum(present) / len(present) if present else None
    return {"queries": len(rows), **values,
            "latency_median_ms_including_model_load": statistics.median(latency),
            "latency_p95_ms_including_model_load": latency[math.ceil(.95 * len(latency)) - 1]}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--data", required=True, help="Folder containing records.jsonl")
    parser.add_argument("--queries", required=True)
    parser.add_argument("--judgments", required=True)
    parser.add_argument("--output", required=True)
    parser.add_argument("--python", default=sys.executable)
    parser.add_argument("--encoder-checkpoint")
    parser.add_argument("--reranker-checkpoint")
    args = parser.parse_args()

    output = Path(args.output)
    if output.exists():
        raise FileExistsError(f"Refusing to overwrite existing output: {output}")
    papers = [row for row in read_jsonl(Path(args.data) / "records.jsonl") if row.get("paper_id") and row.get("title") and row.get("abstract")]
    if not papers:
        raise ValueError("No indexed papers with title and abstract were supplied")
    queries = read_jsonl(args.queries)
    query_ids = {row.get("query_id") for row in queries if isinstance(row.get("query_id"), str) and str(row.get("query_text") or "").strip()}
    qrels = validate_judgments(read_jsonl(args.judgments), {row["paper_id"] for row in papers})
    unknown_queries = set(qrels) - query_ids
    if unknown_queries:
        raise ValueError("Judgments reference unknown queries: "+", ".join(sorted(unknown_queries)))

    output.mkdir(parents=True)
    per_query, rankings, errors = [], [], {}
    for query in queries:
        query_id, text = query.get("query_id"), str(query.get("query_text") or "").strip()
        if query_id not in qrels or not text:
            continue
        try:
            lexical_order, lexical_latency = run_runner(args.python, text, papers, "lexical", "none", None, None)
        except Exception as exc:
            raise RuntimeError(f"Lexical baseline failed for {query_id}: {exc}") from exc
        by_id = {row["paper_id"]: row for row in papers}
        pools = {"full_corpus": papers, "lexical_top_100": [by_id[paper_id] for paper_id in lexical_order[:100]]}
        for name, (encoder, reranker, pool_name) in EXPERIMENTS.items():
            if encoder == "cnn" and not args.encoder_checkpoint or reranker == "cnn" and not args.reranker_checkpoint:
                errors[name] = "CNN checkpoint not supplied"
                continue
            try:
                if name == "A_lexical":
                    order, latency = lexical_order, lexical_latency
                else:
                    order, latency = run_runner(args.python, text, pools[pool_name], encoder, reranker,
                                                args.encoder_checkpoint, args.reranker_checkpoint)
                row = {"query_id": query_id, "experiment": name, "candidate_policy": pool_name,
                       "candidate_count": len(pools[pool_name]), "latency_ms_including_model_load": round(latency, 2),
                       **metrics(order, qrels[query_id])}
                per_query.append(row)
                rankings.append({"query_id": query_id, "experiment": name, "candidate_policy": pool_name, "order": order})
            except Exception as exc:
                errors[name] = str(exc)
    if not per_query:
        raise RuntimeError("No benchmark experiment completed")
    with (output / "per_query.csv").open("w", newline="", encoding="utf-8") as stream:
        writer = csv.DictWriter(stream, fieldnames=list(per_query[0]))
        writer.writeheader()
        writer.writerows(per_query)
    write_jsonl(output / "rankings.jsonl", rankings)
    summary = {"method": "full-corpus lexical reference; optional CNN tracks rerank a fixed lexical top-100 pool; compression disabled",
               "judgment_scope": "human-adjudicated pooled judgments; unjudged candidates are unknown and contribute zero only to the explicitly pooled nDCG calculation",
               "experiments": {name: summarize([row for row in per_query if row["experiment"] == name])
                               for name in EXPERIMENTS if any(row["experiment"] == name for row in per_query)},
               "errors": errors, "pretrained_models_used": False}
    write_json(output / "summary.json", summary)
    print(json.dumps(summary, indent=2))


if __name__ == "__main__":
    main()
