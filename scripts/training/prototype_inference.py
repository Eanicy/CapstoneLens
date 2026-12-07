"""Build/query a versioned passage index for the weak-label prototype.

This is deliberately separate from the deployed similarity service.  A weak
checkpoint needs an explicit opt-in and never represents plagiarism likelihood
or validated relevance.
"""
import argparse
import hashlib
import json
from pathlib import Path
import sys

import torch

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))
from retrieval_models.cnn import checkpoint_identity, encode_texts, load_checkpoint


def sha256(path):
    value = hashlib.sha256()
    with Path(path).open("rb") as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b""):
            value.update(block)
    return value.hexdigest()


def require_weak_opt_in(manifest, allow):
    if manifest["metadata"].get("label_quality") == "weak_unreviewed" and not allow:
        raise ValueError("Weak-label checkpoint requires --allow-weak-prototype; it is not deployment-approved")


def build_index(checkpoint, passages, output, allow):
    if output.exists(): raise FileExistsError(f"Refusing to overwrite: {output}")
    model, vocab, manifest = load_checkpoint(checkpoint, "encoder")
    require_weak_opt_in(manifest, allow)
    rows = [json.loads(line) for line in Path(passages).open(encoding="utf-8") if line.strip()]
    vectors = encode_texts(model, vocab, [row["text"] for row in rows], manifest["config"]["passage_length"], batch_size=32)
    output.parent.mkdir(parents=True, exist_ok=True)
    torch.save({"schema": "capstonelens-weak-passage-index-v1", "checkpoint_identity": checkpoint_identity(checkpoint),
                "passages_sha256": sha256(passages), "checkpoint_metadata": manifest["metadata"],
                "passage_ids": [row["passage_id"] for row in rows], "paper_ids": [row["paper_id"] for row in rows],
                "page_references": [row["page_references"] for row in rows], "vectors": vectors.cpu()}, output)


def search(index, checkpoint, query, limit, allow):
    payload = torch.load(index, map_location="cpu", weights_only=True)
    model, vocab, manifest = load_checkpoint(checkpoint, "encoder")
    require_weak_opt_in(manifest, allow)
    if payload["checkpoint_identity"] != checkpoint_identity(checkpoint):
        raise ValueError("Index checkpoint identity mismatch; rebuild required")
    vector = encode_texts(model, vocab, [query], manifest["config"]["passage_length"])[0]
    scores, positions = torch.topk(payload["vectors"] @ vector, min(limit, len(payload["passage_ids"])))
    return [{"passage_id": payload["passage_ids"][pos], "paper_id": payload["paper_ids"][pos],
             "page_references": payload["page_references"][pos], "cosine_similarity": float(score)}
            for score, pos in zip(scores.tolist(), positions.tolist())]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--allow-weak-prototype", action="store_true")
    parser.add_argument("--checkpoint", required=True)
    commands = parser.add_subparsers(dest="command", required=True)
    build = commands.add_parser("build-index"); build.add_argument("--passages", required=True); build.add_argument("--output", required=True)
    query = commands.add_parser("search"); query.add_argument("--index", required=True); query.add_argument("--query", required=True); query.add_argument("--limit", type=int, default=10)
    args = parser.parse_args()
    if args.command == "build-index": build_index(args.checkpoint, args.passages, Path(args.output), args.allow_weak_prototype)
    else: print(json.dumps(search(args.index, args.checkpoint, args.query, args.limit, args.allow_weak_prototype)))


if __name__ == "__main__": main()
