"""Offline weak-source diagnostic: random CNN versus cached MiniLM.

This measures whether a paper title retrieves its own first held-out passage.
It is deliberately labelled a proxy task, not semantic relevance evaluation.
"""
import argparse
import json
from pathlib import Path
import sys

import torch
from transformers import AutoModel, AutoTokenizer

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))
from retrieval_models.cnn import encode_texts, load_checkpoint


def jsonl(path):
    with Path(path).open(encoding="utf-8") as stream:
        for line in stream:
            if line.strip(): yield json.loads(line)


def minilm_encode(texts, tokenizer, model, batch_size=16):
    vectors = []
    with torch.no_grad():
        for start in range(0, len(texts), batch_size):
            encoded = tokenizer(texts[start:start + batch_size], padding=True, truncation=True, max_length=512, return_tensors="pt")
            result = model(**encoded).last_hidden_state
            mask = encoded["attention_mask"].unsqueeze(-1).float()
            vectors.append(torch.nn.functional.normalize((result * mask).sum(1) / mask.sum(1).clamp(min=1), dim=1))
    return torch.cat(vectors)


def metrics(query_vectors, candidate_vectors, source_ids, candidate_ids):
    ranks = []
    for index, source in enumerate(source_ids):
        order = torch.argsort(candidate_vectors @ query_vectors[index], descending=True).tolist()
        ranks.append(next(rank for rank, candidate in enumerate(order, 1) if candidate_ids[candidate] == source))
    return {"queries": len(ranks), "weak_source_recall_at_10": sum(rank <= 10 for rank in ranks) / len(ranks),
            "weak_source_recall_at_50": sum(rank <= 50 for rank in ranks) / len(ranks),
            "weak_source_mrr": sum(1 / rank for rank in ranks) / len(ranks)}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--parent", required=True, type=Path)
    parser.add_argument("--task2", required=True, type=Path)
    parser.add_argument("--cnn-checkpoint", required=True, type=Path)
    parser.add_argument("--output", required=True, type=Path)
    args = parser.parse_args()
    if args.output.exists(): raise FileExistsError(f"Refusing to overwrite: {args.output}")
    records = {row["paper_id"]: row for row in jsonl(args.parent / "corpus_manifest.jsonl")}
    test_ids = [row["paper_id"] for row in jsonl(args.parent / "splits.jsonl") if row["split"] == "test"]
    first = {}
    wanted = set(test_ids)
    for passage in jsonl(args.task2 / "passages.jsonl"):
        if passage["paper_id"] in wanted: first.setdefault(passage["paper_id"], passage["text"])
    candidate_ids = [paper for paper in test_ids if paper in first]
    documents = [first[paper] for paper in candidate_ids]
    queries = [records[paper]["title"] for paper in candidate_ids]
    cnn, vocab, manifest = load_checkpoint(args.cnn_checkpoint, "encoder")
    cnn_result = metrics(encode_texts(cnn, vocab, queries, 256), encode_texts(cnn, vocab, documents, 256), candidate_ids, candidate_ids)
    tokenizer = AutoTokenizer.from_pretrained("sentence-transformers/all-MiniLM-L6-v2", local_files_only=True)
    model = AutoModel.from_pretrained("sentence-transformers/all-MiniLM-L6-v2", local_files_only=True).eval()
    minilm_result = metrics(minilm_encode(queries, tokenizer, model), minilm_encode(documents, tokenizer, model), candidate_ids, candidate_ids)
    report = {"track": "held-out weak title-to-own-first-passage proxy", "candidate_count": len(candidate_ids),
              "cnn_weak_prototype": cnn_result, "minilm_reference": minilm_result,
              "limitations": ["A title and its own passage are weak/self-source labels.", "This is not human relevance, plagiarism detection, or a full-corpus comparison.", "MiniLM is a pretrained reference and is not part of the from-scratch model."]}
    args.output.parent.mkdir(parents=True, exist_ok=True); args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(report))


if __name__ == "__main__": main()
