"""Train random-init CNNs on Task-2 weak proxies with validation selection."""

import argparse
import hashlib
import json
from pathlib import Path
import random
import sys
import time

import torch

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))
from retrieval_models.cnn import Encoder, ids, save_checkpoint
from retrieval_models.tokenization import tokenizer_manifest
from training.triplet_training import diagnostic, triplet_loss


VERSION = "manuscript-cnn-training-v2"
CONFIG = {"embedding_dim": 128, "channels": 64, "output_dim": 128, "dropout": .2,
          "query_length": 256, "document_length": 256, "objective": "triplet_cosine_distance"}


def digest(path):
    value = hashlib.sha256()
    with Path(path).open("rb") as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b""):
            value.update(block)
    return value.hexdigest()


def jsonl(path):
    with Path(path).open(encoding="utf-8") as stream:
        return [json.loads(line) for line in stream if line.strip()]


def to_tensor(rows, key, vocab, length=256):
    return torch.tensor([ids(row[key], vocab, length) for row in rows], dtype=torch.long)


def cached_triplets(rows, vocab):
    return {"anchor": to_tensor(rows, "anchor_text", vocab), "positive": to_tensor(rows, "positive_text", vocab),
            "negative": to_tensor(rows, "negative_text", vocab)}


def retrieval_metrics(model, rows, vocab):
    """Same-source identity retrieval, separately by positive content type."""
    model.eval(); groups = {}
    with torch.no_grad():
        for origin in sorted({row["positive_origin"] for row in rows}):
            group = [row for row in rows if row["positive_origin"] == origin]
            queries = to_tensor(group, "anchor_text", vocab)
            documents = to_tensor(group, "positive_text", vocab)
            q_vectors, d_vectors = [], []
            for start in range(0, len(group), 64):
                q_vectors.append(model(queries[start:start + 64]))
                d_vectors.append(model(documents[start:start + 64]))
            scores = torch.cat(q_vectors) @ torch.cat(d_vectors).T
            ranks = []
            for index, row in enumerate(group):
                order = torch.argsort(scores[index], descending=True).tolist()
                rank = next(position + 1 for position, candidate in enumerate(order)
                            if group[candidate]["positive_paper_id"] == row["anchor_paper_id"])
                ranks.append(rank)
            groups[origin] = {"queries": len(group), "mrr": sum(1 / rank for rank in ranks) / len(ranks),
                              "recall_at_10": sum(rank <= 10 for rank in ranks) / len(ranks), "ranks": ranks}
    all_ranks = [rank for group in groups.values() for rank in group["ranks"]]
    return {"mrr": sum(1 / rank for rank in all_ranks) / len(all_ranks), "recall_at_10": sum(rank <= 10 for rank in all_ranks) / len(all_ranks),
            "queries": len(all_ranks), "by_positive_origin": groups}


def finite_gradients(model):
    return all(parameter.grad is None or torch.isfinite(parameter.grad).all() for parameter in model.parameters())


def train_one(train_rows, validation_rows, vocab, seed, learning_rate, margin, epochs=20, batch_size=16):
    torch.set_num_threads(min(4, torch.get_num_threads()))
    torch.manual_seed(seed); random.seed(seed)
    model = Encoder(len(vocab), CONFIG["embedding_dim"], CONFIG["channels"], CONFIG["output_dim"], CONFIG["dropout"])
    optimizer = torch.optim.AdamW(model.parameters(), lr=learning_rate, weight_decay=.01)
    cached = cached_triplets(train_rows, vocab)
    order = list(range(len(train_rows))); history = []; best_state = None; best_validation = float("-inf"); patience = 0
    started = time.perf_counter()
    for epoch in range(1, epochs + 1):
        random.shuffle(order); model.train(); losses = []
        epoch_started = time.perf_counter()
        for start in range(0, len(order), batch_size):
            batch = order[start:start + batch_size]
            optimizer.zero_grad()
            loss = triplet_loss(model(cached["anchor"][batch]), model(cached["positive"][batch]), model(cached["negative"][batch]), margin)
            if not torch.isfinite(loss):
                raise ValueError("Non-finite weak-proxy training loss")
            loss.backward()
            if not finite_gradients(model):
                raise ValueError("Non-finite CNN gradient")
            optimizer.step(); losses.append(float(loss.detach()))
        validation = retrieval_metrics(model, validation_rows, vocab)
        history.append({"epoch": epoch, "weak_proxy_training_loss": sum(losses) / len(losses), "validation": validation,
                        "epoch_seconds": time.perf_counter() - epoch_started})
        if validation["mrr"] > best_validation:
            best_validation, patience = validation["mrr"], 0
            best_state = {key: value.detach().cpu().clone() for key, value in model.state_dict().items()}
        else:
            patience += 1
        if patience >= 3:
            break
    model.load_state_dict(best_state)
    return model, history, {"best_validation_mrr": best_validation, "epochs_completed": len(history),
                             "elapsed_seconds": time.perf_counter() - started, "one_epoch_seconds": history[0]["epoch_seconds"]}


def write_json(path, value):
    Path(path).write_text(json.dumps(value, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


def prepare(args):
    data, passages, output = Path(args.data).resolve(), Path(args.passages).resolve(), Path(args.output).resolve()
    if output.exists():
        raise FileExistsError(f"Refusing to overwrite existing output: {output}")
    if not (data / "COMPLETE.json").is_file() or not (passages / "COMPLETE.json").is_file():
        raise FileNotFoundError("Task-1 and Task-2 freezes must be complete")
    gate = diagnostic(seed=42, epochs=80)
    if not gate["finite_loss_and_gradients"] or not gate["known_example_overfit"]:
        raise ValueError("CNN diagnostic gate failed; refusing full weak-proxy training")
    vocab = json.loads((passages / "vocabulary.json").read_text(encoding="utf-8"))
    train_rows, validation_rows = jsonl(data / "weak_train.jsonl"), jsonl(data / "weak_validation.jsonl")
    if any(row["split"] != "train" for row in train_rows) or any(row["split"] != "validation" for row in validation_rows):
        raise ValueError("Task-2 split isolation invariant violated")
    output.mkdir(parents=True)
    grid = [(0.001, .1), (0.001, .2), (.0003, .1), (.0003, .2)]
    grid_results = []
    for learning_rate, margin in grid:
        model, history, summary = train_one(train_rows, validation_rows, vocab, 42, learning_rate, margin, args.epochs, args.batch_size)
        grid_results.append({"seed": 42, "learning_rate": learning_rate, "margin": margin, **summary, "history": history})
    selected = max(grid_results, key=lambda row: (row["best_validation_mrr"], row["learning_rate"], row["margin"]))
    write_json(output / "grid_search.json", {"selection_metric": "validation same-source identity MRR", "runs": grid_results,
                                               "selected": {key: selected[key] for key in ("learning_rate", "margin", "best_validation_mrr")}})
    runs = []
    for seed in (42, 123, 2026):
        model, history, summary = train_one(train_rows, validation_rows, vocab, seed, selected["learning_rate"], selected["margin"], args.epochs, args.batch_size)
        checkpoint = output / f"seed-{seed}"
        config = {**CONFIG, "margin": selected["margin"], "learning_rate": selected["learning_rate"]}
        metadata = {"schema_version": VERSION, "seed": seed, "parameter_origin": "random initialization", "selection": "best validation same-source identity MRR with patience 3", "training_examples": len(train_rows), "validation_examples": len(validation_rows), "weak_labels_only": True, "data_complete_sha256": digest(data / "COMPLETE.json"), "vocabulary_sha256": digest(passages / "vocabulary.json"), "tokenizer": tokenizer_manifest()}
        save_checkpoint(checkpoint, model, vocab, config, metadata)
        write_json(checkpoint / "training_history.json", history)
        runs.append({"seed": seed, **summary, "final_validation": retrieval_metrics(model, validation_rows, vocab), "checkpoint": checkpoint.name})
    report = {"schema_version": VERSION, "diagnostic_gate": gate, "grid_selection": {key: selected[key] for key in ("learning_rate", "margin", "best_validation_mrr")},
              "runs": runs, "training_data_complete_sha256": digest(data / "COMPLETE.json"), "passages_complete_sha256": digest(passages / "COMPLETE.json"),
              "vocabulary_sha256": digest(passages / "vocabulary.json"), "tokenizer": tokenizer_manifest(), "cpu_threads": min(4, torch.get_num_threads()),
              "warning": "Validation selection uses same-source identity proxies only; it is not cross-paper semantic relevance."}
    write_json(output / "training_report.json", report)
    hashes = {path.relative_to(output).as_posix(): digest(path) for path in sorted(output.rglob("*")) if path.is_file()}
    write_json(output / "data_hashes.json", hashes)
    write_json(output / "COMPLETE.json", {"schema_version": VERSION, "data_hashes_sha256": digest(output / "data_hashes.json"), "next_task": 4})
    print(json.dumps({"selected": report["grid_selection"], "runs": [{"seed": row["seed"], "mrr": row["final_validation"]["mrr"]} for row in runs]}))


def single_run(args):
    """Run one durable grid/seed job; used where job hosts enforce short limits."""
    data, passages, output = Path(args.data).resolve(), Path(args.passages).resolve(), Path(args.output).resolve()
    if output.exists():
        raise FileExistsError(f"Refusing to overwrite existing output: {output}")
    gate = diagnostic(seed=42, epochs=80)
    if not gate["finite_loss_and_gradients"] or not gate["known_example_overfit"]:
        raise ValueError("CNN diagnostic gate failed; refusing weak-proxy training")
    vocab = json.loads((passages / "vocabulary.json").read_text(encoding="utf-8"))
    train_rows, validation_rows = jsonl(data / "weak_train.jsonl"), jsonl(data / "weak_validation.jsonl")
    output.mkdir(parents=True)
    model, history, summary = train_one(train_rows, validation_rows, vocab, args.seed, args.learning_rate, args.margin, args.epochs, args.batch_size)
    config = {**CONFIG, "margin": args.margin, "learning_rate": args.learning_rate}
    metadata = {"schema_version": VERSION, "seed": args.seed, "parameter_origin": "random initialization", "selection": "pending grid selection" if args.run_role == "grid" else "selected validation configuration rerun",
                "training_examples": len(train_rows), "validation_examples": len(validation_rows), "weak_labels_only": True,
                "data_complete_sha256": digest(data / "COMPLETE.json"), "vocabulary_sha256": digest(passages / "vocabulary.json"), "tokenizer": tokenizer_manifest()}
    save_checkpoint(output / "checkpoint", model, vocab, config, metadata)
    result = {"schema_version": VERSION, "run_role": args.run_role, "seed": args.seed, "learning_rate": args.learning_rate, "margin": args.margin,
              "diagnostic_gate": gate, **summary, "final_validation": retrieval_metrics(model, validation_rows, vocab),
              "training_data_complete_sha256": digest(data / "COMPLETE.json"), "passages_complete_sha256": digest(passages / "COMPLETE.json"), "vocabulary_sha256": digest(passages / "vocabulary.json"), "tokenizer": tokenizer_manifest()}
    write_json(output / "training_history.json", history)
    write_json(output / "result.json", result)
    hashes = {path.relative_to(output).as_posix(): digest(path) for path in sorted(output.rglob("*")) if path.is_file()}
    write_json(output / "data_hashes.json", hashes)
    write_json(output / "COMPLETE.json", {"schema_version": VERSION, "data_hashes_sha256": digest(output / "data_hashes.json"), "run_role": args.run_role})
    print(json.dumps({"run": output.name, "mrr": result["final_validation"]["mrr"], "epochs": result["epochs_completed"]}))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--data", required=True)
    parser.add_argument("--passages", required=True)
    parser.add_argument("--output", required=True)
    parser.add_argument("--epochs", type=int, default=20)
    parser.add_argument("--batch-size", type=int, default=16)
    parser.add_argument("--seed", type=int, default=42)
    parser.add_argument("--single-run", action="store_true")
    parser.add_argument("--run-role", choices=("grid", "seed"))
    parser.add_argument("--learning-rate", type=float)
    parser.add_argument("--margin", type=float)
    args = parser.parse_args()
    if args.single_run:
        if args.run_role is None or args.learning_rate is None or args.margin is None:
            parser.error("--single-run requires --run-role, --learning-rate, and --margin")
        single_run(args)
    else:
        prepare(args)


if __name__ == "__main__":
    main()
