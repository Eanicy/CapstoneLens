"""Freeze a weak-label prototype choice without overstating its evidence."""
import argparse
import json
from pathlib import Path


def load_checkpoint(path):
    path = Path(path)
    manifest = json.loads((path / "manifest.json").read_text(encoding="utf-8"))
    history = json.loads((path / "training_history.json").read_text(encoding="utf-8"))
    return {"checkpoint": str(path), "seed": manifest["metadata"]["seed"],
            "best_weak_training_loss": min(row["weak_training_loss"] for row in history),
            "epochs": len(history), "metadata": manifest["metadata"]}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--checkpoint", action="append", required=True)
    parser.add_argument("--output", required=True, type=Path)
    args = parser.parse_args()
    if args.output.exists():
        raise FileExistsError(f"Refusing to overwrite: {args.output}")
    runs = sorted((load_checkpoint(path) for path in args.checkpoint), key=lambda row: row["best_weak_training_loss"])
    report = {"selected_checkpoint": runs[0]["checkpoint"], "selection_rule": "lowest weak training loss only",
              "runs": runs, "prototype_only": True,
              "limitations": ["Automatic BM25 negatives can be relevant.", "No human relevance labels or held-out semantic evaluation were used.", "Do not claim retrieval quality, nDCG, or improvement over lexical retrieval."]}
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(report))


if __name__ == "__main__":
    main()
