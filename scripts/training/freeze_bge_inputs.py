"""Freeze BGE CPU train-only weak triplets without using CNN tokenization.

The input corpus/splits are immutable upstream artifacts.  This command emits
only a new immutable Task 2 directory and never reads validation/test passages
while selecting train positives or negatives.
"""
from __future__ import annotations

import argparse
import collections
import hashlib
import json
import re
from pathlib import Path

from transformers import AutoTokenizer

MODEL_ID = "BAAI/bge-small-en-v1.5"
QUERY_PREFIX = "Represent this sentence for searching relevant passages: "
TOKEN_LIMIT = 128
WORD = re.compile(r"[A-Za-z][A-Za-z0-9-]{2,}")
STOP = frozenset("the and for with from that this are was were have has into about not can will their they which using based paper study method methods results model models data our its also than each other".split())


def read_jsonl(path: Path):
    with path.open(encoding="utf-8") as source:
        for line in source:
            if line.strip():
                yield json.loads(line)


def digest(path: Path) -> str:
    value = hashlib.sha256()
    with path.open("rb") as source:
        for block in iter(lambda: source.read(1024 * 1024), b""):
            value.update(block)
    return value.hexdigest()


def write_json(path: Path, value) -> None:
    path.write_text(json.dumps(value, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


def words(text: str) -> set[str]:
    return {word.casefold() for word in WORD.findall(text) if word.casefold() not in STOP}


def token_record(tokenizer, text: str, query: bool) -> dict:
    supplied = QUERY_PREFIX + text if query else text
    full = tokenizer(supplied, add_special_tokens=True, truncation=False)["input_ids"]
    return {"text": text, "input_policy": "bge_query_instruction" if query else "bge_passage_no_instruction",
            "token_count_including_special_tokens": len(full), "truncated_at_128": len(full) > TOKEN_LIMIT}


def passage_candidate(row: dict, abstract_words: set[str]) -> tuple | None:
    text = row.get("text", "")
    text_words = words(text)
    shared = abstract_words & text_words
    # A real abstract-to-passage support predicate—not merely readability.
    if len(text_words) < 70 or len(shared) < 12 or len(shared) / max(1, len(abstract_words)) < .10:
        return None
    lower = text.casefold()
    if "references" in lower[:150] or "bibliography" in lower[:150] or "@" in text[:300]:
        return None
    return (len(shared), len(text_words), -int(row.get("ordinal", 0)))


def stable_candidates(rows: list[dict], source_id: str, seed: int):
    return sorted(rows, key=lambda row: hashlib.sha256(f"{seed}:{source_id}:{row['paper_id']}".encode()).hexdigest())


def pick_negative(source: dict, candidates: list[dict], wordsets: dict[str, set[str]], seed: int) -> tuple[dict, float] | None:
    source_words = wordsets[source["paper_id"]]
    for candidate in stable_candidates(candidates, source["paper_id"], seed):
        if candidate["paper_id"] == source["paper_id"] or candidate["group_id"] == source["group_id"]:
            continue
        if candidate["primary_category"] == source["primary_category"]:
            continue
        candidate_words = wordsets[candidate["paper_id"]]
        overlap = len(source_words & candidate_words) / max(1, len(source_words | candidate_words))
        if overlap <= .25:
            return candidate, overlap
    return None


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--parent", required=True, type=Path, help="frozen corpus directory containing corpus_manifest.jsonl and splits.jsonl")
    parser.add_argument("--passages", required=True, type=Path, help="frozen passage directory containing passages.jsonl")
    parser.add_argument("--model", required=True, type=Path, help="local pinned BGE snapshot")
    parser.add_argument("--output", required=True, type=Path)
    parser.add_argument("--seed", type=int, default=42)
    args = parser.parse_args()
    if args.output.exists():
        raise FileExistsError(f"Refusing to overwrite frozen output: {args.output}")
    if not (args.parent / "COMPLETE.json").is_file() or not (args.passages / "COMPLETE.json").is_file():
        raise FileNotFoundError("parent corpus and passages must be completed artifacts")
    tokenizer = AutoTokenizer.from_pretrained(args.model, local_files_only=True)
    records = {row["paper_id"]: row for row in read_jsonl(args.parent / "corpus_manifest.jsonl")}
    splits = {row["paper_id"]: row for row in read_jsonl(args.parent / "splits.jsonl")}
    included = [{**record, "split": splits[paper_id]["split"], "group_id": splits[paper_id]["group_id"]}
                for paper_id, record in records.items() if splits[paper_id]["split"] in {"train", "validation", "test"}]
    train = [row for row in included if row["split"] == "train"]
    wordsets = {row["paper_id"]: words(row["title"] + " " + row["abstract"]) for row in train}
    abstracts = {row["paper_id"]: words(row["abstract"]) for row in train}
    selected, rejected = {}, collections.Counter()
    # Read all passages once, but consider only training-paper passages.  This
    # makes the selection independent of validation/test text.
    for row in read_jsonl(args.passages / "passages.jsonl"):
        paper_id = row.get("paper_id")
        if paper_id not in abstracts:
            continue
        score = passage_candidate(row, abstracts[paper_id])
        if score is None:
            rejected[paper_id] += 1
        elif paper_id not in selected or score > selected[paper_id][0]:
            selected[paper_id] = (score, row)
    args.output.mkdir(parents=True)
    with (args.output / "train_triplets.jsonl").open("w", encoding="utf-8") as target:
        origins = collections.Counter()
        truncations = collections.Counter()
        missing_negative = 0
        for source in train:
            chosen = pick_negative(source, train, wordsets, args.seed)
            if chosen is None:
                missing_negative += 1
                continue
            negative, overlap = chosen
            shared = {"split": "train", "anchor_paper_id": source["paper_id"], "anchor": token_record(tokenizer, source["title"], True),
                      "negative_paper_id": negative["paper_id"], "negative_group_id": negative["group_id"],
                      "negative_assumption": "different_family_category_and_low_lexical_overlap", "negative_lexical_jaccard": overlap,
                      "negative_sampling_seed": args.seed, "label_quality": "weak_silver", "review_status": "no_human_grading_by_scope"}
            examples = [("title_abstract", source["abstract"], negative["abstract"], {"positive_id": f"{source['paper_id']}:abstract", "negative_id": f"{negative['paper_id']}:abstract"})]
            if source["paper_id"] in selected and negative["paper_id"] in selected:
                positive_passage, negative_passage = selected[source["paper_id"]][1], selected[negative["paper_id"]][1]
                examples.append(("title_supported_passage", positive_passage["text"], negative_passage["text"],
                                 {"positive_id": positive_passage["passage_id"], "negative_id": negative_passage["passage_id"],
                                  "positive_page_references": positive_passage.get("page_references", [])}))
            for origin, positive_text, negative_text, ids in examples:
                row = {**shared, **ids, "triplet_id": f"train:{source['paper_id']}:{origin}", "positive_origin": origin,
                       "positive": token_record(tokenizer, positive_text, False), "negative": token_record(tokenizer, negative_text, False)}
                target.write(json.dumps(row, ensure_ascii=False) + "\n")
                origins[origin] += 1
                for field in ("anchor", "positive", "negative"):
                    truncations[field] += int(row[field]["truncated_at_128"])
    split_rows = []
    for row in included:
        split_rows.append({"paper_id": row["paper_id"], "group_id": row["group_id"], "split": row["split"], "title": token_record(tokenizer, row["title"], True),
                           "abstract": token_record(tokenizer, row["abstract"], False), "source_sha256": row["sha256"]})
    with (args.output / "split_manifest.jsonl").open("w", encoding="utf-8") as target:
        for row in split_rows:
            target.write(json.dumps(row, ensure_ascii=False) + "\n")
    report = {"schema_version": "manuscript-bge-cpu-input-freeze-v1", "model": {"id": MODEL_ID, "revision": args.model.name},
              "input_policy": {"max_tokens_including_special_tokens": TOKEN_LIMIT, "query_instruction": QUERY_PREFIX,
                               "query": "instruction + title", "documents": "no instruction + source text"},
              "sources": {"parent_complete_sha256": digest(args.parent / "COMPLETE.json"), "passages_complete_sha256": digest(args.passages / "COMPLETE.json"),
                          "passages_sha256": digest(args.passages / "passages.jsonl")},
              "split_counts": dict(collections.Counter(row["split"] for row in included)), "training": {"examples_by_origin": dict(origins),
                          "papers_with_supported_passage": len(selected), "rejected_passage_candidates": sum(rejected.values()), "missing_safe_negative": missing_negative,
                          "truncated_fields": dict(truncations), "passage_support": "at least 12 content-word overlaps and at least 10% abstract-content coverage; front matter/references rejected"},
              "limitations": ["Same-paper identity is weak/silver supervision, not cross-paper relevance.", "Negativity is an unverified assumption protected only by family/category/lexical exclusions.", "Validation/test passages are not selected in this task."]}
    write_json(args.output / "freeze_report.json", report)
    hashes = {path.name: digest(path) for path in sorted(args.output.iterdir()) if path.is_file()}
    write_json(args.output / "data_hashes.json", hashes)
    write_json(args.output / "COMPLETE.json", {"schema_version": report["schema_version"], "data_hashes_sha256": digest(args.output / "data_hashes.json"), "next_task": 3})
    print(json.dumps(report, indent=2))


if __name__ == "__main__":
    main()
