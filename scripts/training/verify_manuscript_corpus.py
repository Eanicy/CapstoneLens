"""Read-only verification of a completed manuscript corpus freeze."""

import argparse
import collections
import json
from pathlib import Path

try:
    from .manuscript_corpus import digest, normalize, read_jsonl
except ImportError:
    from manuscript_corpus import digest, normalize, read_jsonl


def require(condition, message):
    if not condition:
        raise ValueError(message)


def verify(folder):
    folder = Path(folder)
    marker = json.loads((folder / "COMPLETE.json").read_text(encoding="utf-8"))
    require(digest(folder / "data_hashes.json") == marker["data_hashes_sha256"], "Hash index changed")
    hashes = json.loads((folder / "data_hashes.json").read_text(encoding="utf-8"))
    for name, expected in hashes.items():
        path = (folder / name).resolve()
        require(path.is_relative_to(folder.resolve()), f"Artifact outside freeze: {name}")
        require(digest(path) == expected, f"Artifact changed: {name}")
    records = read_jsonl(folder / "corpus_manifest.jsonl")
    splits = read_jsonl(folder / "splits.jsonl")
    require(len({r["paper_id"] for r in records}) == len(records), "Duplicate paper identity")
    require(len({r["paper_id"] for r in splits}) == len(splits), "Duplicate split row")
    require({r["paper_id"] for r in records} == {r["paper_id"] for r in splits}, "Split membership mismatch")
    by_id = {r["paper_id"]: r for r in splits}
    family_splits, content_splits = collections.defaultdict(set), collections.defaultdict(set)
    count_pages, count_readable, spans_checked = 0, 0, 0
    for row in records:
        split = by_id[row["paper_id"]]["split"]
        require(split in ("train", "validation", "test", "excluded"), "Unknown split")
        require(row["eligible"] == (split != "excluded"), "Eligibility mismatch")
        if row["eligible"]:
            family_splits[row["group_id"]].add(split)
            content_splits[row["normalized_text_sha256"]].add(split)
        pages = read_jsonl(folder / "pages" / f"{row['paper_id']}.jsonl")
        require(len(pages) == (row["page_count"] or 0), "Page count mismatch")
        require([p["page_number"] for p in pages] == list(range(1, len(pages) + 1)), "Nonsequential page numbers")
        offset = 0
        for page in pages:
            require(page["paper_id"] == row["paper_id"], "Page identity mismatch")
            require(page["document_char_start"] == offset, "Document offset mismatch")
            require(page["document_char_end"] == offset + len(page["raw_text"]), "Document end offset mismatch")
            offset += len(page["raw_text"]) + 1
            count_pages += 1
            count_readable += page["status"] == "readable"
            for span in page["source_spans"]:
                source = normalize(page["raw_text"][span["raw_start"]:span["raw_end"]])
                cleaned = page["clean_text"][span["clean_start"]:span["clean_end"]]
                require(source == cleaned == span["text"], "Raw/clean source span mismatch")
                spans_checked += 1
        require(sum(p["status"] == "readable" for p in pages) == row["readable_pages"], "Readable page count mismatch")
    require(all(len(s) == 1 for s in family_splits.values()), "Family leaks across splits")
    require(all(len(s) == 1 for s in content_splits.values()), "Exact text leaks across splits")
    report = json.loads((folder / "coverage_report.json").read_text(encoding="utf-8"))
    require(report["known_page_count"] == count_pages and report["nonempty_page_count"] == count_readable, "Coverage report mismatch")
    counts = dict(collections.Counter(r["split"] for r in splits))
    require(all(d["papers"] == counts.get(s, 0) for s, d in report["distribution"].items()), "Split report mismatch")
    duplicates = json.loads((folder / "duplicate_report.json").read_text(encoding="utf-8"))
    for candidate in duplicates["near_duplicate_candidates"]:
        require(all(by_id[paper]["split"] == "excluded" for paper in candidate["paper_ids"]), "Unreviewed duplicate entered a split")
    return {"status": "passed", "hashed_artifacts": len(hashes), "papers": len(records),
            "pages": count_pages, "nonempty_pages": count_readable, "source_spans_checked": spans_checked,
            "split_counts": counts, "family_and_exact_text_leakage": False}


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("data", type=Path)
    print(json.dumps(verify(parser.parse_args().data), indent=2))
