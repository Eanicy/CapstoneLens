"""Freeze audited PDFs and paper-disjoint splits; never train or overwrite a freeze.

Run with --help for reproduction options. Uses local Poppler, without OCR or models.
"""

import argparse
import collections
import hashlib
import heapq
import json
import math
import os
from pathlib import Path
import random
import re
import subprocess
import sys
import time

VERSION = "manuscript-corpus-v1"
SPLITS = ("train", "validation", "test")


def digest(path):
    with Path(path).open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def write_json(path, value):
    Path(path).write_text(json.dumps(value, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


def write_jsonl(path, rows):
    with Path(path).open("w", encoding="utf-8") as stream:
        for row in rows:
            stream.write(json.dumps(row, ensure_ascii=False) + "\n")


def read_jsonl(path):
    with Path(path).open(encoding="utf-8") as stream:
        return [json.loads(line) for line in stream if line.strip()]


def canonical_id(value):
    return re.sub(r"v\d+$", "", value, flags=re.I)


def normalize(text):
    # Keep symbols, case, punctuation and negation in the semantic text.
    return re.sub(r"\s+", " ", text).strip()


def run_tool(command, timeout):
    result = subprocess.run(command, capture_output=True, timeout=timeout,
                            creationflags=subprocess.CREATE_NO_WINDOW if os.name == "nt" else 0)
    if result.returncode:
        raise RuntimeError(result.stderr.decode("utf-8", errors="replace")[:2000])
    return result.stdout.decode("utf-8", errors="replace"), result.stderr.decode("utf-8", errors="replace")


def extract(pdf, binary, timeout):
    info, info_warning = run_tool([str(binary / "pdfinfo.exe" if os.name == "nt" else binary / "pdfinfo"), str(pdf)], timeout)
    match = re.search(r"^Pages:\s+(\d+)", info, re.M)
    if not match:
        raise ValueError("pdfinfo did not return a page count")
    expected = int(match.group(1))
    text, warning = run_tool([str(binary / "pdftotext.exe" if os.name == "nt" else binary / "pdftotext"),
                              "-enc", "UTF-8", str(pdf), "-"], timeout)
    pages = text.split("\f")
    if pages and not pages[-1].strip():
        pages.pop()
    if len(pages) != expected:
        raise ValueError(f"Page boundary mismatch: expected {expected}, extracted {len(pages)}")
    return pages, (info_warning + warning).strip()


def prepare_pages(paper_id, raw_pages):
    """Retain raw page offsets and an auditable list of excluded source lines."""
    boundaries = collections.Counter()
    page_lines = []
    for raw in raw_pages:
        lines = [(m.start(), m.end(), m.group()) for m in re.finditer(r"[^\r\n]+", raw) if m.group().strip()]
        page_lines.append(lines)
        boundaries.update(set(normalize(line[2]) for line in lines[:2] + lines[-2:]
                              if len(normalize(line[2])) <= 160))
    recurring = {line for line, count in boundaries.items() if count >= max(3, math.ceil(len(raw_pages) * .6))}
    pages, document_offset = [], 0
    in_references = False
    for page_number, (raw, lines) in enumerate(zip(raw_pages, page_lines), 1):
        spans, removed, clean_offset = [], [], 0
        for index, (start, end, source) in enumerate(lines):
            line = normalize(source)
            section = re.sub(r"^\d+(?:\.\d+)*[.\s]+", "", line).strip().casefold()
            if section in ("references", "bibliography"):
                in_references = True
            elif re.match(r"^(appendix|appendices|supplementary material)\b", section):
                in_references = False
            elif in_references and re.fullmatch(r"[A-Z](?:\.\d+)*\.?(?:\s+[A-Z].{1,100})?", line):
                # Common arXiv layout: a standalone 'A', then the appendix title.
                following = normalize(lines[index + 1][2]) if index + 1 < len(lines) else ""
                if " " in line or (following[:1].isupper() and len(following) <= 120 and not following.endswith(".")):
                    in_references = False
            reason = None
            if in_references:
                reason = "references_heading_heuristic"
            elif (index < 2 or index >= len(lines) - 2) and line in recurring:
                reason = "recurring_boundary_line"
            elif (index < 2 or index >= len(lines) - 2) and re.fullmatch(r"\d{1,4}", line):
                reason = "boundary_page_number"
            if reason:
                removed.append({"raw_start": start, "raw_end": end, "reason": reason})
            else:
                if spans:
                    clean_offset += 1
                spans.append({"raw_start": start, "raw_end": end, "clean_start": clean_offset,
                              "clean_end": clean_offset + len(line), "text": line})
                clean_offset += len(line)
        cleaned = " ".join(span["text"] for span in spans)
        pages.append({"paper_id": paper_id, "page_number": page_number, "raw_text": raw,
                      "document_char_start": document_offset, "document_char_end": document_offset + len(raw),
                      "clean_text": cleaned, "source_spans": spans, "excluded_spans": removed,
                      "section_label": None, "status": "readable" if normalize(raw) else "empty_or_image_only"})
        document_offset += len(raw) + 1
    return pages


def shingles(text):
    words = normalize(text).casefold().split()
    return {int.from_bytes(hashlib.blake2b(" ".join(words[i:i + 5]).encode("utf-8"), digest_size=8).digest(), "big")
            for i in range(max(0, len(words) - 4))}


def duplicate_report(records, output):
    exact = collections.defaultdict(list)
    sketches, inverted = {}, collections.defaultdict(list)
    for row in records:
        if row["normalized_text_sha256"]:
            exact[row["normalized_text_sha256"]].append(row["paper_id"])
        sketch = set(row.pop("duplicate_sketch"))
        sketches[row["paper_id"]] = sketch
        for token in sketch:
            inverted[token].append(row["paper_id"])
    shared = collections.Counter()
    for members in inverted.values():
        # A frequent shingle may be boilerplate; ignore it only for candidate discovery.
        if len(members) > 50:
            continue
        for i, left in enumerate(members):
            for right in members[i + 1:]:
                shared[tuple(sorted((left, right)))] += 1
    candidates = []
    exact_pairs = {tuple(sorted((a, b))) for group in exact.values() for i, a in enumerate(group) for b in group[i + 1:]}
    for (left, right), count in sorted(shared.items()):
        if (left, right) in exact_pairs or count < 32 or count / max(1, min(len(sketches[left]), len(sketches[right]))) < .35:
            continue
        sets = [shingles(" ".join(p["clean_text"] for p in read_jsonl(output / "pages" / f"{paper}.jsonl")))
                for paper in (left, right)]
        overlap = len(sets[0] & sets[1]) / max(1, min(map(len, sets)))
        if overlap >= .70:
            candidates.append({"paper_ids": [left, right], "five_word_shingle_containment": overlap,
                               "review_status": "unreviewed", "handling": "both excluded pending review"})
    return {"normalized_text_exact_groups": [sorted(v) for v in exact.values() if len(v) > 1],
            "near_duplicate_candidates": candidates,
            "method": "256 bottom-hash five-word shingles; >=32 shared and >=.35 sketch containment; exact containment >=.70",
            "limitations": ["Heuristic candidate discovery is not an exhaustive absence-of-duplicates guarantee.",
                            "Shingles occurring in more than 50 sketches are omitted from candidate discovery.",
                            "Shared topics alone do not establish duplication; candidates are excluded until human review."]}


def assign_splits(records, seed):
    """Stratify by primary topic with global 80/10/10 targets; group before allocation."""
    groups = collections.defaultdict(list)
    for row in records:
        if row["eligible"]:
            groups[row["group_id"]].append(row)
    topic_groups = collections.defaultdict(list)
    for group in groups.values():
        group.sort(key=lambda row: row["paper_id"])
        topic_groups[group[0]["primary_category"]].append(group)
    total = sum(len(group) for group in groups.values())
    targets = dict(zip(SPLITS, (int(total * .8), int(total * .1), total - int(total * .8) - int(total * .1))))
    counts = collections.Counter()
    assigned = {}
    rng = random.Random(seed)
    for topic in sorted(topic_groups, key=lambda t: (-sum(map(len, topic_groups[t])), t)):
        topic_count = sum(map(len, topic_groups[topic]))
        local = collections.Counter()
        ordered = sorted(topic_groups[topic], key=lambda g: g[0]["group_id"])
        rng.shuffle(ordered)
        ordered.sort(key=len, reverse=True)
        for group in ordered:
            allowed = [s for s in SPLITS if counts[s] + len(group) <= targets[s]] or list(SPLITS)
            split = max(allowed, key=lambda s: ((topic_count * {"train": .8, "validation": .1, "test": .1}[s] - local[s]) / max(1, topic_count), targets[s] - counts[s]))
            for row in group:
                assigned[row["paper_id"]] = split
            counts[split] += len(group)
            local[split] += len(group)
    result = [{"paper_id": row["paper_id"], "group_id": row["group_id"],
               "split": assigned.get(row["paper_id"], "excluded"), "exclusion_reasons": row["exclusion_reasons"]} for row in records]
    group_splits = collections.defaultdict(set)
    for row in result:
        if row["split"] != "excluded":
            group_splits[row["group_id"]].add(row["split"])
    if any(len(values) > 1 for values in group_splits.values()):
        raise AssertionError("Group leakage")
    return result, targets


def verify_inputs(corpus, audit_path, expected):
    metadata = json.loads((corpus / "arxiv_metadata.json").read_text(encoding="utf-8"))
    audit = json.loads(audit_path.read_text(encoding="utf-8"))
    if not audit.get("passed") or audit.get("issues") or any(audit.get("duplicates", {}).values()):
        raise ValueError("Saved audit did not pass identity checks")
    pdfs = sorted(corpus.glob("*.pdf"))
    saved = {row["file"]: row for row in audit["papers"]}
    if len(pdfs) != expected or len(saved) != len(audit["papers"]) or set(saved) != {pdf.name for pdf in pdfs}:
        raise ValueError("PDF count or file membership differs from expected count/saved audit")
    rows, seen_ids = [], set()
    for pdf in pdfs:
        paper_id = canonical_id(pdf.stem)
        meta = metadata.get(paper_id, {})
        checksum = digest(pdf)
        if checksum != saved[pdf.name]["sha256"] or checksum != meta.get("sha256"):
            raise ValueError(f"Checksum mismatch against saved audit/metadata: {pdf.name}")
        if paper_id in seen_ids or saved[pdf.name]["canonical_id"] != paper_id:
            raise ValueError(f"Canonical identity mismatch or repeated version: {pdf.name}")
        seen_ids.add(paper_id)
        if not meta.get("title") or not meta.get("abstract") or not any(c.startswith("cs.") for c in meta.get("categories", [])):
            raise ValueError(f"Missing required title/abstract/CS classification: {paper_id}")
        rows.append({"paper_id": paper_id, "source_path": str(pdf.resolve()), "sha256": checksum,
                     "title": meta["title"], "abstract": meta["abstract"], "categories": meta["categories"],
                     "primary_category": meta.get("primary_category") or meta["categories"][0],
                     "doi": meta.get("doi", ""), "audit_checksum_match": True})
    return rows


def prepare(args):
    started = time.monotonic()
    corpus, output, binary = Path(args.corpus).resolve(), Path(args.output).resolve(), Path(args.poppler_bin).resolve()
    audit = Path(args.audit).resolve() if args.audit else corpus / "uniqueness_audit.json"
    if output.exists():
        raise FileExistsError(f"Refusing to overwrite existing output: {output}")
    if not 1 <= args.timeout <= 3600 or args.expected_count < 1:
        raise ValueError("Positive expected count and timeout in 1..3600 required")
    print("Verifying every PDF against the saved audit and metadata...", flush=True)
    records = verify_inputs(corpus, audit, args.expected_count)
    executable = binary / ("pdftotext.exe" if os.name == "nt" else "pdftotext")
    poppler_version, version_error = run_tool([str(executable), "-v"], args.timeout)
    cache = Path(args.extraction_cache).resolve() if getattr(args, "extraction_cache", None) else None
    cached_records = {}
    if cache:
        try:
            from .verify_manuscript_corpus import verify
        except ImportError:
            from verify_manuscript_corpus import verify
        verify(cache)
        cached_records = {r["paper_id"]: r for r in read_jsonl(cache / "corpus_manifest.jsonl")}
        cached_provenance = json.loads((cache / "provenance.json").read_text(encoding="utf-8"))
        if cached_provenance["extractor_sha256"] != digest(executable):
            raise ValueError("Cached extractor differs from selected Poppler")
        if set(cached_records) != {r["paper_id"] for r in records} or any(cached_records[r["paper_id"]]["sha256"] != r["sha256"] for r in records):
            raise ValueError("Cached PDF identities or checksums differ from corpus")
    output.mkdir(parents=True)
    (output / "pages").mkdir()
    provenance = {"schema_version": VERSION, "seed": args.seed, "expected_count": args.expected_count,
                  "corpus": str(corpus), "audit_path": str(audit), "audit_sha256": digest(audit),
                  "metadata_sha256": digest(corpus / "arxiv_metadata.json"), "code_sha256": digest(__file__),
                  "extractor_version": (poppler_version + version_error).strip(), "extractor_sha256": digest(executable),
                  "python_version": sys.version, "argv": sys.argv, "timeout_seconds_per_tool": args.timeout,
                  "extraction_cache": str(cache) if cache else None,
                  "extraction_cache_hash_index_sha256": digest(cache / "data_hashes.json") if cache else None,
                  "ocr_used": False, "learned_models_used": False, "status": "preparing"}
    write_json(output / "provenance.json", provenance)
    total_pages, readable_pages = 0, 0
    for index, row in enumerate(records, 1):
        row.update(exclusion_reasons=[], group_id=row["paper_id"])
        try:
            cached = cached_records.get(row["paper_id"])
            if cached and cached["extraction_status"] != "failed":
                raw = [p["raw_text"] for p in read_jsonl(cache / "pages" / f"{row['paper_id']}.jsonl")]
                warning = cached.get("extraction_warning", "")
            else:
                raw, warning = extract(Path(row["source_path"]), binary, args.timeout)
            pages = prepare_pages(row["paper_id"], raw)
            readable = sum(p["status"] == "readable" for p in pages)
            status = "complete" if readable == len(pages) and readable else "partial" if readable else "empty_or_image_only"
            row.update(extraction_status=status, page_count=len(pages), readable_pages=readable, extraction_warning=warning)
            total_pages += len(pages)
            readable_pages += readable
        except (RuntimeError, ValueError, OSError, subprocess.TimeoutExpired) as exc:
            pages = []
            row.update(extraction_status="failed", page_count=None, readable_pages=0, extraction_error=f"{type(exc).__name__}: {exc}")
        text = normalize(" ".join(p["clean_text"] for p in pages))
        row["normalized_text_sha256"] = hashlib.sha256(text.casefold().encode("utf-8")).hexdigest() if text else None
        row["clean_character_count"] = len(text)
        row["duplicate_sketch"] = heapq.nsmallest(256, shingles(text))
        if not text or row["extraction_status"] in ("failed", "empty_or_image_only"):
            row["exclusion_reasons"].append("no_usable_extracted_text")
        # Poppler commonly emits font-substitution diagnostics even when every
        # page has usable text. Preserve warnings in the manifest, but only
        # objective extraction failure or empty text excludes a document.
        write_jsonl(output / "pages" / f"{row['paper_id']}.jsonl", pages)
        if index % 50 == 0 or index == len(records):
            print(f"Extracted {index}/{len(records)} PDFs; {readable_pages}/{total_pages} nonempty pages; {time.monotonic() - started:.1f}s", flush=True)
    duplicates = duplicate_report(records, output)
    by_id = {r["paper_id"]: r for r in records}
    # Exact normalized duplicates have an explicit deterministic representative.
    for group in duplicates["normalized_text_exact_groups"]:
        for paper in group:
            by_id[paper]["group_id"] = group[0]
        for paper in group[1:]:
            by_id[paper]["exclusion_reasons"].append("normalized_exact_duplicate_of:" + group[0])
    for candidate in duplicates["near_duplicate_candidates"]:
        for paper in candidate["paper_ids"]:
            by_id[paper]["exclusion_reasons"].append("near_duplicate_review_pending")
    for row in records:
        row["eligible"] = not row["exclusion_reasons"]
    splits, targets = assign_splits(records, args.seed)
    split_by_id = {r["paper_id"]: r["split"] for r in splits}
    distribution = {}
    for split in (*SPLITS, "excluded"):
        selected = [r for r in records if split_by_id[r["paper_id"]] == split]
        distribution[split] = {"papers": len(selected),
                               "primary_categories": dict(sorted(collections.Counter(r["primary_category"] for r in selected).items())),
                               "multilabel_categories": dict(sorted(collections.Counter(c for r in selected for c in r["categories"]).items()))}
    coverage = {"pdf_count": len(records), "checksum_matches": len(records), "known_page_count": total_pages,
                "nonempty_page_count": readable_pages, "empty_page_count": total_pages - readable_pages,
                "extraction_status_counts": dict(collections.Counter(r["extraction_status"] for r in records)),
                "exclusively_cs_count": sum(all(c.startswith("cs.") for c in r["categories"]) for r in records),
                "cross_listed_cs_count": sum(any(not c.startswith("cs.") for c in r["categories"]) for r in records),
                "target_split_counts": targets, "distribution": distribution,
                "excluded_papers": [{"paper_id": r["paper_id"], "reasons": r["exclusion_reasons"]} for r in records if not r["eligible"]],
                "split_leakage_check": "passed", "exact_duplicate_handling": "one representative per normalized-text family",
                "limitations": ["Nonempty extraction does not establish accurate text, reading order, formulas, or OCR coverage.",
                                "Empty pages may be blank or image-only; no OCR is attempted.",
                                "Partial documents retain all extracted pages; coverage must accompany downstream results.",
                                "Extractor warnings are retained in the manifest; they do not by themselves establish unreadable text.",
                                "Reference/header removal is heuristic and source spans are preserved for audit.",
                                "No vocabulary, passages, labels, training, or model selection performed in task 1."],
                "elapsed_seconds": round(time.monotonic() - started, 2)}
    write_jsonl(output / "corpus_manifest.jsonl", records)
    write_jsonl(output / "records.jsonl", records)
    write_jsonl(output / "splits.jsonl", splits)
    write_json(output / "duplicate_report.json", duplicates)
    write_json(output / "coverage_report.json", coverage)
    provenance["status"] = "frozen"
    write_json(output / "provenance.json", provenance)
    hashes = {p.relative_to(output).as_posix(): digest(p) for p in sorted(output.rglob("*")) if p.is_file()}
    write_json(output / "data_hashes.json", hashes)
    # The final marker is written only after every artifact and hash exists.
    write_json(output / "COMPLETE.json", {"schema_version": VERSION, "data_hashes_sha256": digest(output / "data_hashes.json"),
                                          "next_task": 2, "permission_required": True})
    print(json.dumps({"output": str(output), "split_counts": {s: d["papers"] for s, d in distribution.items()},
                      "near_duplicate_candidates": len(duplicates["near_duplicate_candidates"]), "elapsed_seconds": coverage["elapsed_seconds"]}), flush=True)


def add_arguments(parser):
    parser.add_argument("--corpus", required=True)
    parser.add_argument("--output", required=True)
    parser.add_argument("--poppler-bin", required=True)
    parser.add_argument("--audit")
    parser.add_argument("--expected-count", type=int, default=3000)
    parser.add_argument("--seed", type=int, default=42)
    parser.add_argument("--timeout", type=int, default=120)
    parser.add_argument("--extraction-cache", help="Reuse raw pages from a hash-verified completed freeze of the same PDFs and extractor")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    add_arguments(parser)
    prepare(parser.parse_args())


if __name__ == "__main__":
    main()
