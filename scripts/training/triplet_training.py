"""From-scratch shared-CNN triplet mechanics and diagnostic benchmark.

This module never treats unjudged review-pool rows as labels. Main training
accepts only adjudicated grade-2 positives and grade-0 negatives in a later
task; this task exposes the loss and validates its mechanics on a tiny,
synthetic diagnostic set.
"""

import argparse
import json
from pathlib import Path
import random
import sys
import time

import torch
from torch.nn import functional as F

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))
from retrieval_models.cnn import Encoder, ids, save_checkpoint, tokenize


def cosine_distance(left, right):
    return 1 - F.cosine_similarity(left, right)


def triplet_loss(anchor, positive, negative, margin=0.2):
    return F.relu(cosine_distance(anchor, positive) - cosine_distance(anchor, negative) + margin).mean()


def make_vocabulary(texts):
    values = sorted({token for text in texts for token in tokenize(text)})
    return {"<pad>": 0, "<unk>": 1, **{token: index + 2 for index, token in enumerate(values)}}


def diagnostic(seed=42, epochs=80, batch_size=4):
    """A deliberately small known-example fit check, not generalization evidence."""
    torch.set_num_threads(min(4, torch.get_num_threads()))
    torch.manual_seed(seed); random.seed(seed)
    examples = [
        ("graph neural network node classification", "node classification with graph neural networks", "soil moisture rainfall prediction"),
        ("robot grasp planning using depth images", "depth image grasp planning for robots", "privacy preserving database query"),
        ("source code vulnerability detection", "detecting vulnerabilities in source code", "medical image segmentation"),
        ("machine translation for low resource languages", "low resource neural translation", "wireless spectrum allocation"),
    ]
    vocab = make_vocabulary([text for triple in examples for text in triple])
    model = Encoder(len(vocab), embedding_dim=16, channels=8, output_dim=16, dropout=0.0)
    optimizer = torch.optim.AdamW(model.parameters(), lr=.01, weight_decay=.01)
    history = []
    started = time.perf_counter()
    anchor = torch.tensor([ids(row[0], vocab, 32) for row in examples])
    positive = torch.tensor([ids(row[1], vocab, 32) for row in examples])
    negative = torch.tensor([ids(row[2], vocab, 32) for row in examples])
    for epoch in range(epochs):
        optimizer.zero_grad()
        loss = triplet_loss(model(anchor), model(positive), model(negative))
        if not torch.isfinite(loss):
            raise ValueError("Non-finite triplet loss")
        loss.backward()
        if not all(parameter.grad is None or torch.isfinite(parameter.grad).all() for parameter in model.parameters()):
            raise ValueError("Non-finite gradient")
        optimizer.step()
        with torch.no_grad():
            a, p, n = model(anchor), model(positive), model(negative)
            history.append({"epoch": epoch + 1, "loss": float(triplet_loss(a, p, n)),
                            "positive_cosine": float(F.cosine_similarity(a, p).mean()),
                            "negative_cosine": float(F.cosine_similarity(a, n).mean())})
    elapsed = time.perf_counter() - started
    return {"seed": seed, "parameter_origin": "random initialization", "examples": len(examples),
            "batch_size": batch_size, "epochs": epochs, "elapsed_seconds": elapsed,
            "initial": history[0], "final": history[-1], "finite_loss_and_gradients": True,
            "known_example_overfit": (history[-1]["positive_cosine"] - history[-1]["negative_cosine"]) >
                                    (history[0]["positive_cosine"] - history[0]["negative_cosine"]),
            "note": "Synthetic diagnostic only; it is not a corpus training or retrieval result."}


def train_weak(triplets_path, vocabulary_path, output, seed=42, epochs=20, batch_size=16):
    """Train only explicitly weak triplets; no validation or human-quality claim."""
    torch.set_num_threads(min(4, torch.get_num_threads()))
    torch.manual_seed(seed); random.seed(seed)
    rows = [json.loads(line) for line in Path(triplets_path).open(encoding="utf-8") if line.strip()]
    if not rows or any(row.get("label_quality") != "weak_unreviewed" for row in rows):
        raise ValueError("Only explicitly weak/unreviewed triplets are accepted")
    vocab = json.loads(Path(vocabulary_path).read_text(encoding="utf-8"))
    config = {"embedding_dim": 128, "channels": 64, "output_dim": 128, "dropout": .2,
              "passage_length": 256, "objective": "triplet_cosine_distance", "margin": .2}
    model = Encoder(len(vocab), 128, 64, 128, .2)
    optimizer = torch.optim.AdamW(model.parameters(), lr=.001, weight_decay=.01)
    history, best_loss, best_state, patience = [], float("inf"), None, 0
    for epoch in range(1, epochs + 1):
        random.shuffle(rows); model.train(); losses = []
        for start in range(0, len(rows), batch_size):
            batch = rows[start:start + batch_size]
            anchor = torch.tensor([ids(row["anchor_text"], vocab, 256) for row in batch])
            positive = torch.tensor([ids(row["positive_text"], vocab, 256) for row in batch])
            negative = torch.tensor([ids(row["negative_text"], vocab, 256) for row in batch])
            optimizer.zero_grad(); loss = triplet_loss(model(anchor), model(positive), model(negative), .2)
            if not torch.isfinite(loss): raise ValueError("Non-finite weak training loss")
            loss.backward(); optimizer.step(); losses.append(float(loss.detach()))
        value = sum(losses) / len(losses); history.append({"epoch": epoch, "weak_training_loss": value})
        if value < best_loss:
            best_loss, patience = value, 0
            best_state = {key: value.detach().cpu().clone() for key, value in model.state_dict().items()}
        else:
            patience += 1
        if patience >= 3: break
    model.load_state_dict(best_state)
    metadata = {"seed": seed, "parameter_origin": "random initialization", "triplets": len(rows),
                "label_quality": "weak_unreviewed", "selection": "lowest weak training loss; no validation set",
                "warning": "Prototype only; automatic negatives may be relevant and no human judgment was used."}
    save_checkpoint(output, model, vocab, config, metadata)
    (Path(output) / "training_history.json").write_text(json.dumps(history, indent=2) + "\n", encoding="utf-8")
    return {**metadata, "epochs_completed": len(history), "best_weak_training_loss": best_loss}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", required=True, type=Path)
    parser.add_argument("--seed", type=int, default=42)
    parser.add_argument("--epochs", type=int, default=80)
    parser.add_argument("--train-weak", action="store_true")
    parser.add_argument("--triplets", type=Path)
    parser.add_argument("--vocabulary", type=Path)
    parser.add_argument("--batch-size", type=int, default=16)
    args = parser.parse_args()
    if args.output.exists():
        raise FileExistsError(f"Refusing to overwrite: {args.output}")
    if args.train_weak:
        if not args.triplets or not args.vocabulary:
            parser.error("--triplets and --vocabulary are required with --train-weak")
        report = train_weak(args.triplets, args.vocabulary, args.output, args.seed, args.epochs, args.batch_size)
    else:
        report = diagnostic(args.seed, args.epochs)
        args.output.parent.mkdir(parents=True, exist_ok=True)
        args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(report))


if __name__ == "__main__":
    main()
