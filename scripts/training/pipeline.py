"""Reproducible preparation, weak labels, CNN training, and retrieval evaluation.

Examples:
  python scripts/training/pipeline.py prepare --corpus PATH --output storage/app/retrieval-training/v1
  python scripts/training/pipeline.py prepare-passages --parent FROZEN_CORPUS --output DERIVED_OUTPUT
  python scripts/training/pipeline.py diagnose-triplet --output REPORT.json
  python scripts/training/pipeline.py pairs --data storage/app/retrieval-training/v1
  python scripts/training/pipeline.py train-encoder --data ... --output PATH
  python scripts/training/pipeline.py train-reranker --data ... --encoder PATH --output PATH
  python scripts/training/pipeline.py evaluate --data ... --encoder PATH --reranker PATH
"""

import argparse
import collections
import hashlib
import json
import math
import random
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))
from retrieval_models.cnn import Encoder, Reranker, encode_texts, ids, load_checkpoint, save_checkpoint, score_pairs, tokenize


def write_json(path, value):
    Path(path).write_text(json.dumps(value, ensure_ascii=False, indent=2), encoding="utf-8")


def write_jsonl(path, rows):
    with Path(path).open("w", encoding="utf-8") as stream:
        for row in rows:
            stream.write(json.dumps(row, ensure_ascii=False) + "\n")


def read_jsonl(path):
    with Path(path).open(encoding="utf-8") as stream:
        return [json.loads(line) for line in stream if line.strip()]


def sha256(path):
    digest = hashlib.sha256()
    with Path(path).open("rb") as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b""):
            digest.update(block)
    return digest.hexdigest()


def clean(text):
    return re.sub(r"\s+", " ", text or "").strip()


def extract_fallback(path):
    from pypdf import PdfReader
    reader = PdfReader(str(path), strict=False)
    raw = "\n".join(page.extract_text() or "" for page in reader.pages[:2])
    lines = [clean(line) for line in raw.splitlines() if clean(line)]
    # The title/abstract boundary varies across papers. Retain raw extraction and
    # flag the inferred fields for review instead of presenting them as verified.
    title = next((line for line in lines[:16] if len(line) > 15 and not re.search(r"arxiv|doi|http|@|^\d+$|journal of|published as|conference paper|preprint|copyright|proceedings|^vol\.", line, re.I)), "")
    match = re.search(r"\bAbstract\b[\s.:-]*(.*?)(?:\n\s*(?:1\s+Introduction|Introduction|Keywords)\b|\Z)", raw, re.I | re.S)
    abstract = clean(re.sub(r"(?<=\w)-\s*\n\s*(?=\w)", "", match.group(1)))[:4000] if match else ""
    return raw, title, abstract


def prepare(args):
    corpus, output = Path(args.corpus), Path(args.output)
    if not corpus.is_dir():
        raise FileNotFoundError(corpus)
    output.mkdir(parents=True, exist_ok=True)
    metadata = json.loads((corpus / "arxiv_metadata.json").read_text(encoding="utf-8"))
    manifest, records = [], []
    pdfs = sorted(corpus.glob("*.pdf"))
    for pdf in pdfs:
        paper_id = re.sub(r"v\d+$", "", pdf.stem, flags=re.I)
        meta = metadata.get(paper_id, {})
        checksum = sha256(pdf)
        status, raw, title, abstract = "metadata", "", clean(meta.get("title")), clean(meta.get("abstract"))
        if not title or not abstract:
            try:
                raw, extracted_title, extracted_abstract = extract_fallback(pdf)
                title = title or extracted_title
                abstract = abstract or extracted_abstract
                status = "pdf_fallback" if abstract else "missing_abstract"
            except Exception as exc:
                status = "unreadable_pdf"
                raw = f"Extraction error: {type(exc).__name__}: {exc}"
        if meta.get("sha256") and checksum != meta["sha256"]:
            status = "checksum_mismatch"
        version = re.search(r"v\d+$", pdf.stem, re.I)
        entry = {"paper_id": paper_id, "version": version.group() if version else "", "source_path": str(pdf.resolve()), "sha256": checksum, "metadata_present": bool(meta), "metadata_checksum_match": not meta.get("sha256") or checksum == meta["sha256"], "extraction_status": status, "raw_extracted_text": raw}
        manifest.append(entry)
        records.append({"paper_id": paper_id, "title": title, "abstract": abstract, "categories": meta.get("categories", []), "source_path": entry["source_path"], "provenance": "verified_metadata" if status == "metadata" else status, "raw_title": meta.get("title", ""), "raw_abstract": meta.get("abstract", "")})
    checksum_groups = collections.defaultdict(list)
    id_groups = collections.defaultdict(list)
    for row in manifest:
        checksum_groups[row["sha256"]].append(row["paper_id"])
        id_groups[row["paper_id"]].append(row["source_path"])
    # Exact content and canonical versions share a split. Near duplicates need
    # manual review; title similarity is reported, never silently merged.
    parent = {row["paper_id"]: row["paper_id"] for row in manifest}
    def root(item):
        while parent[item] != item:
            item = parent[item]
        return item
    for group in checksum_groups.values():
        for paper in group[1:]:
            parent[root(paper)] = root(group[0])
    title_groups = collections.defaultdict(list)
    for row in records:
        if row["title"]:
            title_groups[clean(row["title"]).lower()].append(row["paper_id"])
    for group in title_groups.values():
        for paper in group[1:]:
            parent[root(paper)] = root(group[0])
    groups = collections.defaultdict(list)
    for paper in parent:
        groups[root(paper)].append(paper)
    rng = random.Random(args.seed)
    keys = sorted(groups)
    rng.shuffle(keys)
    n = len(keys)
    assigned = {}
    for index, key in enumerate(keys):
        split = "train" if index < int(n * .8) else "validation" if index < int(n * .9) else "test"
        assigned.update({paper: split for paper in groups[key]})
    split_manifest = [{"paper_id": row["paper_id"], "group_id": root(row["paper_id"]), "split": assigned[row["paper_id"]]} for row in manifest]
    report = {"input_pdf_count": len(pdfs), "metadata_record_count": len(metadata), "metadata_matched_pdf_count": sum(row["metadata_present"] for row in manifest), "metadata_without_pdf_count": len(set(metadata) - set(id_groups)), "status_counts": dict(collections.Counter(row["extraction_status"] for row in manifest)), "unique_canonical_ids": len(id_groups), "independent_exact_or_title_groups": len(groups), "exact_checksum_duplicate_groups": [v for v in checksum_groups.values() if len(v) > 1], "multiple_version_groups": [v for v in id_groups.values() if len(v) > 1], "same_title_groups_for_review": [v for v in title_groups.values() if len(v) > 1], "usable_abstract_count": sum(bool(row["abstract"]) for row in records), "split_counts": dict(collections.Counter(row["split"] for row in split_manifest)), "category_counts": dict(collections.Counter(category for row in records for category in row["categories"])), "seed": args.seed, "limitations": ["PDF fallback titles and abstracts are heuristic and need review", "Near duplicate detection beyond exact checksums and titles requires manual review"]}
    write_jsonl(output / "corpus_manifest.jsonl", manifest)
    write_jsonl(output / "records.jsonl", records)
    write_jsonl(output / "splits.jsonl", split_manifest)
    report["split_sha256"] = sha256(output / "splits.jsonl")
    write_json(output / "coverage_report.json", report)
    print(json.dumps(report, indent=2))


def dataset(data):
    records = {row["paper_id"]: row for row in read_jsonl(data / "records.jsonl") if row["title"] and row["abstract"]}
    splits = {row["paper_id"]: row["split"] for row in read_jsonl(data / "splits.jsonl")}
    return records, splits


def build_pairs(args):
    data = Path(args.data)
    records, splits = dataset(data)
    by_split = {split: [row for paper, row in records.items() if splits[paper] == split] for split in ("train", "validation", "test")}
    rows, queries = [], []
    rng = random.Random(args.seed)
    for split, papers in by_split.items():
        df = collections.Counter(token for paper in papers for token in set(tokenize(paper["title"] + " " + paper["abstract"])))
        for paper in papers:
            source_id = paper["paper_id"]
            generated = [(paper["title"], "title_to_abstract")]
            # Proposal-style generation requires a grounded generator and review.
            # Naively reusing abstract sentences leaks the answer into the query.
            for number, (query_text, origin) in enumerate(generated):
                query_id = f"{split}-{source_id}-{number}"
                queries.append({"query_id": query_id, "query_text": query_text, "source_paper_id": source_id, "origin": origin, "split": split, "review_status": "unreviewed"})
                words = set(tokenize(query_text))
                scored = []
                for candidate in papers:
                    if candidate["paper_id"] == source_id:
                        continue
                    tokens = set(tokenize(candidate["title"] + " " + candidate["abstract"]))
                    overlap = sum(math.log((len(papers) + 1) / (df[word] + 1)) for word in words & tokens)
                    scored.append((overlap, candidate))
                if not scored:
                    continue
                scored.sort(key=lambda item: item[0], reverse=True)
                easy_pool = [candidate for score, candidate in scored if score == 0 and not set(candidate["categories"]) & set(paper["categories"])]
                if not easy_pool:
                    easy_pool = [candidate for _, candidate in scored[-max(1, len(scored) // 10):]]
                easy = rng.choice(easy_pool)
                candidates = [(paper, 1, "same_source_weak_positive"), (easy, 0, "distant_topic_weak_negative"), (scored[0][1], 0, "similar_topic_candidate_negative")]
                for candidate, label, label_origin in candidates:
                    rows.append({"query_id": query_id, "query_text": query_text, "query_source_paper_id": source_id, "candidate_paper_id": candidate["paper_id"], "candidate_title": candidate["title"], "candidate_abstract": candidate["abstract"], "label": label, "label_origin": label_origin, "review_status": "needs_review" if label_origin == "similar_topic_candidate_negative" else "unreviewed", "split": split})
    write_jsonl(data / "queries.jsonl", queries)
    write_jsonl(data / "pairs.jsonl", rows)
    write_json(data / "query_generation_log.json", {"method": "title-to-abstract weak proxy only; no proposal-style synthetic queries generated", "seed": args.seed, "query_count": len(queries), "pair_count": len(rows), "split_sha256": sha256(data / "splits.jsonl"), "warning": "Hard negative candidates require human review before use as negatives; weak labels are not human judgments. This evaluation does not establish proposal retrieval quality."})
    print(f"Wrote {len(queries)} queries and {len(rows)} pairs")


def vocabulary(records, splits, max_words):
    counts = collections.Counter(token for paper, row in records.items() if splits[paper] == "train" for token in tokenize(row["title"] + " " + row["abstract"]))
    return {token: index for index, token in enumerate(["<pad>", "<unk>"] + [word for word, _ in counts.most_common(max_words - 2)])}


def ranking_metrics(model, vocab, records, queries, query_length, document_length, reranker=False):
    documents = list(records.values())
    texts = [row["title"] + " " + row["abstract"] for row in documents]
    vectors = None if reranker else encode_texts(model, vocab, texts, document_length)
    ranks = []
    for query in queries:
        scores = score_pairs(model, vocab, query["query_text"], texts, query_length, document_length) if reranker else (vectors @ encode_texts(model, vocab, [query["query_text"]], query_length)[0]).tolist()
        order = sorted(range(len(scores)), key=lambda index: scores[index], reverse=True)
        found = next((rank for rank, index in enumerate(order, 1) if documents[index]["paper_id"] == query["source_paper_id"]), len(order) + 1)
        ranks.append(found)
    return {"queries": len(ranks), "weak_source_recall_at_10": sum(rank <= 10 for rank in ranks) / len(ranks) if ranks else 0, "weak_source_recall_at_50": sum(rank <= 50 for rank in ranks) / len(ranks) if ranks else 0, "weak_source_mrr": sum(1 / rank for rank in ranks) / len(ranks) if ranks else 0}


def train(args, kind):
    import torch
    from torch.nn import functional as F
    torch.set_num_threads(min(4, torch.get_num_threads()))
    torch.manual_seed(args.seed)
    random.seed(args.seed)
    data = Path(args.data)
    records, splits = dataset(data)
    pairs = read_jsonl(data / "pairs.jsonl")
    # Ambiguous hard negatives are excluded until reviewed.
    pairs = [row for row in pairs if row["label_origin"] != "similar_topic_candidate_negative" or row["review_status"] == "approved_negative"]
    training = [row for row in pairs if row["split"] == "train"]
    validation = [row for row in read_jsonl(data / "queries.jsonl") if row["split"] == "validation" and row["source_paper_id"] in records]
    validation_records = {paper: row for paper, row in records.items() if splits[paper] == "validation"}
    if not training or not validation:
        raise ValueError("Training and validation data are required")
    config = {"embedding_dim": args.embedding_dim, "channels": args.channels, "output_dim": args.output_dim, "dropout": args.dropout, "query_length": args.query_length, "document_length": args.document_length}
    if kind == "encoder":
        vocab = vocabulary(records, splits, args.max_words)
        model = Encoder(len(vocab), args.embedding_dim, args.channels, args.output_dim, args.dropout)
    else:
        base, vocab, base_manifest = load_checkpoint(args.encoder, "encoder")
        config = base_manifest["config"]
        model = Reranker(base, config["output_dim"], config["dropout"])
    optimizer = torch.optim.AdamW(model.parameters(), lr=args.learning_rate)
    best, best_state, patience = -1.0, None, 0
    history = []
    for epoch in range(1, args.epochs + 1):
        random.shuffle(training)
        model.train()
        losses = []
        for start in range(0, len(training), args.batch_size):
            batch = training[start:start + args.batch_size]
            q = torch.tensor([ids(row["query_text"], vocab, config["query_length"]) for row in batch])
            d = torch.tensor([ids(row["candidate_title"] + " " + row["candidate_abstract"], vocab, config["document_length"]) for row in batch])
            y = torch.tensor([float(row["label"]) for row in batch])
            optimizer.zero_grad()
            if kind == "encoder":
                score = (model(q) * model(d)).sum(dim=1)
                loss = F.binary_cross_entropy_with_logits(score * 5, y)
            else:
                loss = F.binary_cross_entropy_with_logits(model(q, d), y)
            loss.backward()
            optimizer.step()
            losses.append(float(loss.detach()))
        model.eval()
        metrics = ranking_metrics(model, vocab, validation_records, validation, config["query_length"], config["document_length"], kind == "reranker")
        history.append({"epoch": epoch, "training_loss": sum(losses) / len(losses), **metrics})
        score = metrics["weak_source_mrr"]
        if score > best:
            best, best_state, patience = score, {key: value.detach().cpu().clone() for key, value in model.state_dict().items()}, 0
        else:
            patience += 1
        print(json.dumps(history[-1]), flush=True)
        if patience >= args.patience:
            break
    model.load_state_dict(best_state)
    metadata = {"seed": args.seed, "split_sha256": sha256(data / "splits.jsonl"), "pairs_sha256": sha256(data / "pairs.jsonl"), "optimizer": "AdamW", "learning_rate": args.learning_rate, "max_epochs": args.epochs, "selected_weak_source_mrr": best, "training_pair_count": len(training), "parameter_origin": "random initialization" if kind == "encoder" else f"team encoder checkpoint: {args.encoder}", "label_warning": "Weak labels only; no human proposal-query evaluation"}
    save_checkpoint(args.output, model, vocab, config, metadata)
    write_json(Path(args.output) / "training_history.json", history)


def evaluate(args):
    data = Path(args.data)
    records, splits = dataset(data)
    queries = read_jsonl(data / "queries.jsonl")
    results = {}
    for name, path, kind in (("cnn_encoder", args.encoder, "encoder"), ("cnn_reranker", args.reranker, "reranker")):
        if not path:
            continue
        model, vocab, manifest = load_checkpoint(path, kind)
        config = manifest["config"]
        results[name] = {}
        for split in ("validation", "test"):
            candidates = {paper: row for paper, row in records.items() if splits[paper] == split}
            selected = [query for query in queries if query["split"] == split and query["source_paper_id"] in candidates]
            results[name][split] = ranking_metrics(model, vocab, candidates, selected, config["query_length"], config["document_length"], kind == "reranker")
    write_json(data / "synthetic_evaluation.json", results)
    print(json.dumps(results, indent=2))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    commands = parser.add_subparsers(dest="command", required=True)
    prep = commands.add_parser("prepare")
    prep.add_argument("--corpus", required=True)
    prep.add_argument("--output", required=True)
    prep.add_argument("--seed", type=int, default=42)
    from training.manuscript_corpus import add_arguments, prepare as prepare_manuscripts
    manuscript_prep = commands.add_parser("prepare-manuscripts", help="Freeze audited full-page corpus and splits without training")
    add_arguments(manuscript_prep)
    from training.passage_preparation import prepare as prepare_passages
    passage_prep = commands.add_parser("prepare-passages", help="Create auditable passages, train-only vocabulary, and unjudged review templates")
    passage_prep.add_argument("--parent", required=True)
    passage_prep.add_argument("--output", required=True)
    passage_prep.add_argument("--length", type=int, default=256)
    passage_prep.add_argument("--overlap", type=int, default=64)
    passage_prep.add_argument("--max-tokens", type=int, default=30000)
    passage_prep.add_argument("--seed", type=int, default=42)
    passage_prep.add_argument("--train-anchors", type=int, default=600)
    passage_prep.add_argument("--train-candidates", type=int, default=5)
    passage_prep.add_argument("--validation-anchors", type=int, default=50)
    passage_prep.add_argument("--test-anchors", type=int, default=100)
    passage_prep.add_argument("--evaluation-candidates", type=int, default=20)
    triplet_diagnostic = commands.add_parser("diagnose-triplet", help="Run a synthetic mechanics diagnostic for the random-initialized triplet CNN")
    triplet_diagnostic.add_argument("--output", required=True)
    triplet_diagnostic.add_argument("--seed", type=int, default=42)
    triplet_diagnostic.add_argument("--epochs", type=int, default=80)
    pairs = commands.add_parser("pairs")
    pairs.add_argument("--data", required=True)
    pairs.add_argument("--seed", type=int, default=42)
    for name in ("train-encoder", "train-reranker"):
        command = commands.add_parser(name)
        command.add_argument("--data", required=True)
        command.add_argument("--output", required=True)
        command.add_argument("--encoder", required=name == "train-reranker")
        command.add_argument("--seed", type=int, default=42)
        command.add_argument("--epochs", type=int, default=12)
        command.add_argument("--patience", type=int, default=3)
        command.add_argument("--batch-size", type=int, default=32)
        command.add_argument("--learning-rate", type=float, default=0.001)
        command.add_argument("--max-words", type=int, default=30000)
        command.add_argument("--embedding-dim", type=int, default=128)
        command.add_argument("--channels", type=int, default=128)
        command.add_argument("--output-dim", type=int, default=192)
        command.add_argument("--dropout", type=float, default=0.2)
        command.add_argument("--query-length", type=int, default=96)
        command.add_argument("--document-length", type=int, default=256)
    evaluation = commands.add_parser("evaluate")
    evaluation.add_argument("--data", required=True)
    evaluation.add_argument("--encoder")
    evaluation.add_argument("--reranker")
    args = parser.parse_args()
    if args.command == "prepare-manuscripts":
        prepare_manuscripts(args)
    elif args.command == "prepare-passages":
        prepare_passages(args)
    elif args.command == "diagnose-triplet":
        from training.triplet_training import diagnostic
        output = Path(args.output)
        if output.exists():
            raise FileExistsError(f"Refusing to overwrite: {output}")
        write_json(output, diagnostic(args.seed, args.epochs))
    elif args.command == "prepare":
        prepare(args)
    elif args.command == "pairs":
        build_pairs(args)
    elif args.command == "evaluate":
        evaluate(args)
    else:
        train(args, "encoder" if args.command == "train-encoder" else "reranker")


if __name__ == "__main__":
    main()
