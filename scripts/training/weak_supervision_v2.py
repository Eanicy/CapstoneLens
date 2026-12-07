"""Freeze split-isolated weak/silver CNN triplets without human relevance labels.

The only positive assertion is same-source identity.  Different-topic negatives
are sampling assumptions rather than relevance judgments and are retained with
their safeguards and provenance in every row.
"""

import argparse
import collections
import hashlib
import json
from pathlib import Path
import sys

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))
from retrieval_models.tokenization import tokenize, tokenizer_manifest


VERSION = "manuscript-weak-supervision-v2"
SPLITS = ("train", "validation", "test")


def digest(path):
    value = hashlib.sha256()
    with Path(path).open("rb") as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b""):
            value.update(block)
    return value.hexdigest()


def read_jsonl(path):
    with Path(path).open(encoding="utf-8") as stream:
        return [json.loads(line) for line in stream if line.strip()]


def write_json(path, value):
    Path(path).write_text(json.dumps(value, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


def write_jsonl(path, rows):
    with Path(path).open("w", encoding="utf-8") as stream:
        for row in rows:
            stream.write(json.dumps(row, ensure_ascii=False) + "\n")


def content_tokens(record):
    return set(tokenize(record["title"] + " " + record["abstract"]))


def passage_quality(row):
    """Return a deterministic quality score or ``None`` for unsuitable text."""
    values = tokenize(row["text"])
    if len(values) < 80:
        return None
    alpha = sum(any(character.isalpha() for character in value) for value in values)
    if alpha / len(values) < .55:
        return None
    beginning = " ".join(values[:24])
    # Page-one author/byline/front-matter fragments are usually short, but make
    # the exclusion explicit in addition to the length/readability thresholds.
    front_matter = (row["ordinal"] <= 1 and any(marker in beginning for marker in
                    ("arxiv", "copyright", "author", "university", "department", "email")))
    if front_matter:
        return None
    # Prefer readable full windows, then later substantive sections over the
    # front page while remaining deterministic and retaining page evidence.
    return (min(len(values), 256), alpha, row["ordinal"] > 1, -row["ordinal"])


def choose_passages(passages_path, known_ids):
    chosen, rejected = {}, collections.Counter()
    with Path(passages_path).open(encoding="utf-8") as stream:
        for line in stream:
            if not line.strip():
                continue
            row = json.loads(line)
            paper_id = row["paper_id"]
            if paper_id not in known_ids:
                continue
            score = passage_quality(row)
            if score is None:
                rejected[paper_id] += 1
                continue
            if paper_id not in chosen or score > chosen[paper_id][0]:
                chosen[paper_id] = (score, row)
    return {paper_id: row for paper_id, (_, row) in chosen.items()}, rejected


def stable_order(rows, seed, source_id):
    return sorted(rows, key=lambda row: hashlib.sha256(f"{seed}:{source_id}:{row['paper_id']}".encode()).hexdigest())


def choose_negative(source, candidates, token_sets, seed, overlap_cap=.25):
    """Choose an easy different-topic negative, excluding lexical ambiguities."""
    source_tokens = token_sets[source["paper_id"]]
    for candidate in stable_order(candidates, seed, source["paper_id"]):
        if candidate["paper_id"] == source["paper_id"] or candidate["primary_category"] == source["primary_category"]:
            continue
        other = token_sets[candidate["paper_id"]]
        overlap = len(source_tokens & other) / max(1, len(source_tokens | other))
        if overlap <= overlap_cap:
            return candidate, overlap
    return None, None


def build_split(records, selected_passages, split, seed):
    rows = [row for row in records if row["split"] == split]
    token_sets = {row["paper_id"]: content_tokens(row) for row in rows}
    output, skipped = [], collections.Counter()
    for source in rows:
        negative, overlap = choose_negative(source, rows, token_sets, seed)
        if negative is None:
            skipped["no_safe_different_topic_negative"] += 1
            continue
        common = {"split": split, "anchor_paper_id": source["paper_id"], "anchor_text": source["title"],
                  "negative_paper_id": negative["paper_id"], "negative_assumption": "different_primary_category_low_lexical_overlap",
                  "negative_origin": "easy_negative_not_a_relevance_judgment", "negative_lexical_jaccard": overlap,
                  "negative_sampling_seed": seed, "label_quality": "weak_silver", "review_status": "no_human_grading_by_scope"}
        output.append({**common, "triplet_id": f"{split}:{source['paper_id']}:title-abstract",
                       "positive_paper_id": source["paper_id"], "positive_id": f"{source['paper_id']}:abstract",
                       "positive_text": source["abstract"], "negative_id": f"{negative['paper_id']}:abstract",
                       "negative_text": negative["abstract"], "positive_origin": "same_source_title_to_metadata_abstract_identity_proxy"})
        if source["paper_id"] not in selected_passages or negative["paper_id"] not in selected_passages:
            skipped["no_suitable_same_type_passage"] += 1
            continue
        positive_passage, negative_passage = selected_passages[source["paper_id"]], selected_passages[negative["paper_id"]]
        output.append({**common, "triplet_id": f"{split}:{source['paper_id']}:title-passage",
                       "positive_paper_id": source["paper_id"], "positive_id": positive_passage["passage_id"],
                       "positive_text": positive_passage["text"], "positive_page_references": positive_passage["page_references"],
                       "negative_id": negative_passage["passage_id"], "negative_text": negative_passage["text"],
                       "negative_page_references": negative_passage["page_references"],
                       "positive_origin": "same_source_title_to_substantive_passage_identity_proxy",
                       "passage_selection": "minimum_80_tokens_alpha_fraction_at_least_0.55_front_matter_rejected"})
    return output, skipped


def prepare(args):
    parent, passages_root, output = Path(args.parent).resolve(), Path(args.passages).resolve(), Path(args.output).resolve()
    if output.exists():
        raise FileExistsError(f"Refusing to overwrite existing output: {output}")
    if not (parent / "COMPLETE.json").is_file() or not (passages_root / "COMPLETE.json").is_file():
        raise FileNotFoundError("Both parent corpus and Task-1 passage freeze must be complete")
    records_by_id = {row["paper_id"]: row for row in read_jsonl(parent / "corpus_manifest.jsonl")}
    split_by_id = {row["paper_id"]: row["split"] for row in read_jsonl(parent / "splits.jsonl")}
    records = [{**record, "split": split_by_id[paper_id]} for paper_id, record in records_by_id.items() if split_by_id[paper_id] in SPLITS]
    selected, rejected = choose_passages(passages_root / "passages.jsonl", {row["paper_id"] for row in records})
    output.mkdir(parents=True)
    split_counts, skipped_by_split = {}, {}
    for split in SPLITS:
        rows, skipped = build_split(records, selected, split, args.seed)
        write_jsonl(output / f"weak_{split}.jsonl", rows)
        split_counts[split] = {"papers": sum(record["split"] == split for record in records), "examples": len(rows),
                               "examples_by_origin": dict(collections.Counter(row["positive_origin"] for row in rows))}
        skipped_by_split[split] = dict(skipped)
    report = {"schema_version": VERSION, "seed": args.seed, "tokenizer": tokenizer_manifest(),
              "parent_complete_sha256": digest(parent / "COMPLETE.json"), "passages_complete_sha256": digest(passages_root / "COMPLETE.json"),
              "passages_sha256": digest(passages_root / "passages.jsonl"), "vocabulary_sha256": digest(passages_root / "vocabulary.json"),
              "selection": {"positive": "metadata abstract plus one selected substantive same-source passage", "max_examples_per_paper": 2,
                            "passage_rule": "minimum 80 CNN tokens, alpha fraction >=0.55, front matter rejected",
                            "negative": "different primary category and title+abstract lexical Jaccard <=0.25", "semi_hard_negatives": "not used"},
              "split_counts": split_counts, "skipped_by_split": skipped_by_split,
              "papers_without_suitable_positive_passage": sum(row["paper_id"] not in selected for row in records),
              "rejected_passage_candidates": sum(rejected.values()), "human_labels_created": False,
              "warning": "Same-source identity and easy-negative assumptions are weak/silver proxies, not cross-paper relevance labels."}
    write_json(output / "weak_supervision_report.json", report)
    hashes = {path.relative_to(output).as_posix(): digest(path) for path in sorted(output.rglob("*")) if path.is_file()}
    write_json(output / "data_hashes.json", hashes)
    write_json(output / "COMPLETE.json", {"schema_version": VERSION, "data_hashes_sha256": digest(output / "data_hashes.json"), "next_task": 3,
                                            "human_grading_system": "omitted_by_user_request"})
    print(json.dumps(report["split_counts"], indent=2))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--parent", required=True)
    parser.add_argument("--passages", required=True)
    parser.add_argument("--output", required=True)
    parser.add_argument("--seed", type=int, default=42)
    prepare(parser.parse_args())


if __name__ == "__main__":
    main()
