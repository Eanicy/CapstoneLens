"""Build explicitly weak, same-split triplets without human relevance labels."""

import argparse
import json
from pathlib import Path


def jsonl(path):
    with Path(path).open(encoding="utf-8") as stream:
        for line in stream:
            if line.strip():
                yield json.loads(line)


def digest(path):
    import hashlib
    value = hashlib.sha256()
    with Path(path).open("rb") as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b""):
            value.update(block)
    return value.hexdigest()


def build_rows(weak_examples, review_rows, first_passages):
    negatives = {}
    for row in review_rows:
        # These candidates are a deterministic BM25 pool, not a relevance judgment.
        negatives.setdefault(row["anchor_paper_id"], row)
    rows = []
    for example in weak_examples:
        source = example["candidate_paper_id"]
        candidate = negatives.get(source)
        positive = first_passages.get(source)
        negative = first_passages.get(candidate["candidate_paper_id"]) if candidate else None
        if not positive or not negative:
            continue
        if source == candidate["candidate_paper_id"] or example["split"] != candidate["split"]:
            raise ValueError("Weak triplet split/source invariant violated")
        rows.append({"triplet_id": f"weak:{source}", "split": example["split"],
                     "anchor_text": example["query_text"], "positive_passage_id": positive["passage_id"],
                     "positive_text": positive["text"], "negative_paper_id": candidate["candidate_paper_id"],
                     "negative_passage_id": negative["passage_id"], "negative_text": negative["text"],
                     "positive_origin": "same_source_title_to_first_passage_weak_candidate",
                     "negative_origin": "bm25_pool_candidate_automatic_weak_negative",
                     "label_quality": "weak_unreviewed"})
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--data", required=True, type=Path)
    parser.add_argument("--output", required=True, type=Path)
    args = parser.parse_args()
    if args.output.exists():
        raise FileExistsError(f"Refusing to overwrite: {args.output}")
    weak = list(jsonl(args.data / "weak_example_candidates.jsonl"))
    reviews = list(jsonl(args.data / "reviewed_training_template.jsonl"))
    needed = {row["candidate_paper_id"] for row in weak} | {row["candidate_paper_id"] for row in reviews} | {row["anchor_paper_id"] for row in reviews}
    first = {}
    for row in jsonl(args.data / "passages.jsonl"):
        if row["paper_id"] in needed:
            first.setdefault(row["paper_id"], row)
    rows = build_rows(weak, reviews, first)
    args.output.parent.mkdir(parents=True, exist_ok=True)
    with args.output.open("w", encoding="utf-8") as stream:
        for row in rows:
            stream.write(json.dumps(row, ensure_ascii=False) + "\n")
    manifest = {"triplets": len(rows), "data": str(args.data), "passages_sha256": digest(args.data / "passages.jsonl"),
                "weak_labels_only": True, "warning": "Automatic negatives can be relevant; not a human-validated training set."}
    args.output.with_suffix(".manifest.json").write_text(json.dumps(manifest, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(manifest))


if __name__ == "__main__":
    main()
