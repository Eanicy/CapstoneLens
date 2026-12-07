"""Prepare auditable passage and human-review artifacts from a frozen corpus.

This task deliberately creates review *templates*, not relevance labels.  The
parent corpus freeze is read-only and is verified before use.
"""

import argparse
import collections
import hashlib
import json
import math
from pathlib import Path
import random
import sys

try:
    from .manuscript_corpus import digest, read_jsonl, write_json, write_jsonl
    from .verify_manuscript_corpus import verify as verify_parent
except ImportError:
    from manuscript_corpus import digest, read_jsonl, write_json, write_jsonl
    from verify_manuscript_corpus import verify as verify_parent

try:
    from retrieval_models.tokenization import token_matches, tokenize, tokenizer_manifest
except ImportError:
    sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
    from retrieval_models.tokenization import token_matches, tokenize, tokenizer_manifest


VERSION = "manuscript-passage-preparation-v2"
SPLITS = ("train", "validation", "test")


def tokens(text):
    """Compatibility wrapper returning the exact CNN boundary matches."""
    return token_matches(text)


def make_passages(record, pages, length=256, overlap=64):
    """Chunk independently per page, preserving reproducible clean/source offsets."""
    if length < 1 or not 0 <= overlap < length:
        raise ValueError("Require a positive length and overlap smaller than length")
    rows, ordinal, step = [], 0, length - overlap
    for page in pages:
        matches = tokens(page["clean_text"])
        for start in range(0, len(matches), step):
            window = matches[start:start + length]
            if not window:
                continue
            clean_start, clean_end = window[0].start(), window[-1].end()
            source_spans = [
                {"raw_start": span["raw_start"], "raw_end": span["raw_end"],
                 "clean_start": span["clean_start"], "clean_end": span["clean_end"]}
                for span in page["source_spans"]
                if span["clean_end"] > clean_start and span["clean_start"] < clean_end
            ]
            rows.append({
                "passage_id": f"{record['paper_id']}:p{page['page_number']}:c{ordinal}",
                "paper_id": record["paper_id"], "split": record["split"],
                "primary_category": record["primary_category"], "ordinal": ordinal,
                "token_count": len(window), "text": page["clean_text"][clean_start:clean_end],
                "page_references": [{"page_number": page["page_number"],
                                     "clean_start": clean_start, "clean_end": clean_end,
                                     "document_char_start": page["document_char_start"] + clean_start,
                                     "document_char_end": page["document_char_start"] + clean_end,
                                     "source_spans": source_spans}],
            })
            ordinal += 1
            if start + length >= len(matches):
                break
    return rows


def vocabulary(passages, max_tokens):
    counts = collections.Counter(token for row in passages if row["split"] == "train" for token in tokenize(row["text"]))
    words = [word for word, _ in counts.most_common(max_tokens - 2)]
    return {"<pad>": 0, "<unk>": 1, **{word: index + 2 for index, word in enumerate(words)}}


def vocabulary_report(passages, vocab, records, input_length=256):
    """Measure the exact truncated token stream supplied to CNN ``ids()``."""
    def summarize(rows, text_key):
        groups = collections.defaultdict(collections.Counter)
        for row in rows:
            values = tokenize(row[text_key])[:input_length]
            stat = groups[(row["split"], row["primary_category"])]
            stat["tokens"] += len(values)
            stat["unknown_tokens"] += sum(value not in vocab for value in values)
        return {f"{split}:{topic}": {"tokens": stat["tokens"], "unknown_tokens": stat["unknown_tokens"],
                                       "unknown_rate": stat["unknown_tokens"] / stat["tokens"] if stat["tokens"] else 0}
                for (split, topic), stat in sorted(groups.items())}

    passage_rows = [row for row in passages]
    legacy_by_topic = collections.defaultdict(collections.Counter)
    for row in passage_rows:
        key = row["primary_category"]
        values = tokenize(row["text"])[:input_length]
        legacy_by_topic[key]["tokens"] += len(values)
        legacy_by_topic[key]["unknown_tokens"] += sum(value not in vocab for value in values)
    return {"vocabulary_size": len(vocab), "vocabulary_fit_split": "train", "cnn_input_length": input_length,
            "tokenizer": tokenizer_manifest(),
            "title_query_unknown_token_rates_by_split_and_primary_category": summarize(records, "title"),
            "passage_unknown_token_rates_by_split_and_primary_category": summarize(passage_rows, "text"),
            "unknown_token_rates_by_primary_category": {
                topic: {"tokens": stat["tokens"], "unknown_tokens": stat["unknown_tokens"],
                        "unknown_rate": stat["unknown_tokens"] / stat["tokens"] if stat["tokens"] else 0}
                for topic, stat in sorted(legacy_by_topic.items())},
            "held_out_papers_not_used_for_vocabulary": sum(record["split"] != "train" for record in records)}


def build_bm25_index(records, split):
    eligible = [row for row in records if row["split"] == split]
    docs = {row["paper_id"]: tokenize(row["title"] + " " + row["abstract"]) for row in eligible}
    return eligible, docs, collections.Counter(token for words in docs.values() for token in set(words)), sum(map(len, docs.values())) / max(1, len(docs))


def bm25_candidates(index, source, count, seed):
    """Deterministic lexical pools for review; never convert pool membership into a label."""
    records, docs, df, average = index
    eligible = [row for row in records if row["paper_id"] != source["paper_id"]]
    query = tokenize(source["title"] + " " + source["abstract"])
    scored = []
    for row in eligible:
        words = docs[row["paper_id"]]
        frequencies = collections.Counter(words)
        score = sum(math.log((len(docs) - df[word] + .5) / (df[word] + .5) + 1) *
                    (frequencies[word] * 2.0 / (frequencies[word] + 1.2 * (1 - .75 + .75 * len(words) / max(1, average))))
                    for word in set(query) if word in frequencies)
        scored.append((score, row))
    scored.sort(key=lambda item: (-item[0], item[1]["paper_id"]))
    rng = random.Random(f"{seed}:{source['paper_id']}")
    # Preserve difficult lexical candidates and diversify the rest by topic.
    selected, topics = [], set()
    for score, row in scored:
        if len(selected) >= count:
            break
        if row["primary_category"] not in topics or len(selected) < min(3, count):
            selected.append((score, row)); topics.add(row["primary_category"])
    remaining = [item for item in scored if item[1]["paper_id"] not in {row["paper_id"] for _, row in selected}]
    rng.shuffle(remaining)
    for score, row in remaining:
        if len(selected) >= count:
            break
        selected.append((score, row))
    return selected


def review_rows(records, split, anchors, candidates, seed):
    source = [row for row in records if row["split"] == split]
    index = build_bm25_index(records, split)
    rng = random.Random(f"anchors:{seed}:{split}")
    rng.shuffle(source)
    rows = []
    for anchor in source[:min(anchors, len(source))]:
        for rank, (score, candidate) in enumerate(bm25_candidates(index, anchor, candidates, seed), 1):
            rows.append({"query_id": f"{split}:{anchor['paper_id']}", "split": split,
                         "anchor_paper_id": anchor["paper_id"], "anchor_title": anchor["title"],
                         "anchor_abstract": anchor["abstract"], "candidate_paper_id": candidate["paper_id"],
                         "candidate_title": candidate["title"], "candidate_abstract": candidate["abstract"],
                         "candidate_rank_bm25": rank, "candidate_bm25_score": score,
                         "grade": None, "reviewer": None, "review_status": "unjudged",
                         "label_origin": "bm25_pool_for_human_review"})
    return rows


def prepare(args):
    parent, output = Path(args.parent).resolve(), Path(args.output).resolve()
    if output.exists():
        raise FileExistsError(f"Refusing to overwrite existing output: {output}")
    parent_result = verify_parent(parent)
    marker = json.loads((parent / "COMPLETE.json").read_text(encoding="utf-8"))
    manifests = {row["paper_id"]: row for row in read_jsonl(parent / "corpus_manifest.jsonl")}
    splits = {row["paper_id"]: row["split"] for row in read_jsonl(parent / "splits.jsonl")}
    records = []
    for paper_id, record in manifests.items():
        if splits[paper_id] == "excluded":
            continue
        records.append({**record, "split": splits[paper_id]})
    output.mkdir(parents=True)
    passages = []
    for index, record in enumerate(records, 1):
        pages = read_jsonl(parent / "pages" / f"{record['paper_id']}.jsonl")
        passages.extend(make_passages(record, pages, args.length, args.overlap))
        if index % 100 == 0 or index == len(records):
            print(f"Prepared passages for {index}/{len(records)} papers", flush=True)
    vocab = vocabulary(passages, args.max_tokens)
    vocab_report = vocabulary_report(passages, vocab, records, args.length)
    weak = []
    first_passage = {}
    for row in passages:
        first_passage.setdefault(row["paper_id"], row)
    for record in records:
        if record["split"] != "train" or record["paper_id"] not in first_passage:
            continue
        passage = first_passage[record["paper_id"]]
        weak.append({"example_id": f"weak:{record['paper_id']}:0", "split": "train", "query_text": record["title"],
                     "query_origin": "source_title_diagnostic", "candidate_paper_id": record["paper_id"],
                     "candidate_passage_id": passage["passage_id"], "label": 2,
                     "label_origin": "same_source_title_to_first_passage_candidate", "review_status": "needs_grounding_review"})
    write_jsonl(output / "passages.jsonl", passages)
    write_json(output / "vocabulary.json", vocab)
    write_json(output / "vocabulary_report.json", vocab_report)
    write_json(output / "tokenizer.json", tokenizer_manifest())
    if not args.task1_only:
        write_jsonl(output / "weak_example_candidates.jsonl", weak)
        reviewed_training = review_rows(records, "train", args.train_anchors, args.train_candidates, args.seed)
        validation = review_rows(records, "validation", args.validation_anchors, args.evaluation_candidates, args.seed)
        test = review_rows(records, "test", args.test_anchors, args.evaluation_candidates, args.seed)
        write_jsonl(output / "reviewed_training_template.jsonl", reviewed_training)
        write_jsonl(output / "human_validation_template.jsonl", validation)
        write_jsonl(output / "locked_human_test_template.jsonl", test)
    else:
        reviewed_training, validation, test = [], [], []
    provenance = {"schema_version": VERSION, "parent": str(parent), "parent_complete_sha256": digest(parent / "COMPLETE.json"),
                  "parent_data_hashes_sha256": marker["data_hashes_sha256"], "parent_verification": parent_result,
                  "tokenizer": tokenizer_manifest(), "passage_length_tokens": args.length,
                  "passage_overlap_tokens": args.overlap, "vocabulary_cap": args.max_tokens, "seed": args.seed,
                  "learned_models_used": False, "human_labels_created": False}
    write_json(output / "provenance.json", provenance)
    hashes = {path.relative_to(output).as_posix(): digest(path) for path in sorted(output.rglob("*")) if path.is_file()}
    write_json(output / "data_hashes.json", hashes)
    write_json(output / "COMPLETE.json", {"schema_version": VERSION, "data_hashes_sha256": digest(output / "data_hashes.json"),
                                            "next_task": 2, "task1_only": args.task1_only,
                                            "human_review_required_before_main_training": False})
    print(json.dumps({"output": str(output), "passages": len(passages), "vocabulary": len(vocab),
                      "weak_candidates": len(weak), "review_rows": {"train": len(reviewed_training), "validation": len(validation), "test": len(test)}}))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--parent", required=True)
    parser.add_argument("--output", required=True)
    parser.add_argument("--length", type=int, default=256)
    parser.add_argument("--overlap", type=int, default=64)
    parser.add_argument("--max-tokens", type=int, default=30000)
    parser.add_argument("--seed", type=int, default=42)
    parser.add_argument("--train-anchors", type=int, default=600)
    parser.add_argument("--train-candidates", type=int, default=5)
    parser.add_argument("--validation-anchors", type=int, default=50)
    parser.add_argument("--test-anchors", type=int, default=100)
    parser.add_argument("--evaluation-candidates", type=int, default=20)
    parser.add_argument("--task1-only", action="store_true", help="Write only tokenized passages, vocabulary, and diagnostics for CNN improvement task 1.")
    prepare(parser.parse_args())


if __name__ == "__main__":
    main()
