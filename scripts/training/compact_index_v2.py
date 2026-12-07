"""Build and profile a compact, opt-in weak CNN passage index."""

import argparse
import ctypes
import hashlib
import json
import os
from pathlib import Path
import sys
import time

import numpy as np
import torch

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))
from retrieval_models.cnn import checkpoint_identity, encode_texts, load_checkpoint
from retrieval_models.tokenization import tokenizer_manifest


VERSION = "capstonelens-compact-passage-index-v2"


def digest(path):
    value = hashlib.sha256()
    with Path(path).open("rb") as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b""):
            value.update(block)
    return value.hexdigest()


def peak_working_set_bytes():
    if os.name != "nt":
        return None
    class COUNTERS(ctypes.Structure):
        _fields_ = [("cb", ctypes.c_ulong), ("PageFaultCount", ctypes.c_ulong), ("PeakWorkingSetSize", ctypes.c_size_t), ("WorkingSetSize", ctypes.c_size_t)]
    counters = COUNTERS(); counters.cb = ctypes.sizeof(counters)
    handle = ctypes.windll.kernel32.GetCurrentProcess()
    return counters.PeakWorkingSetSize if ctypes.windll.psapi.GetProcessMemoryInfo(handle, ctypes.byref(counters), counters.cb) else None


def require_weak_opt_in(manifest, allow):
    if manifest["metadata"].get("weak_labels_only") and not allow:
        raise ValueError("Weak-label checkpoint requires --allow-weak-prototype; it is not deployment-approved")


def passages(path):
    with Path(path).open(encoding="utf-8") as stream:
        for line in stream:
            if line.strip():
                yield json.loads(line)


def build(args):
    source, checkpoint, output = Path(args.passages).resolve(), Path(args.checkpoint).resolve(), Path(args.output).resolve()
    if output.exists():
        raise FileExistsError(f"Refusing to overwrite existing output: {output}")
    torch.set_num_threads(min(4, torch.get_num_threads()))
    model, vocab, manifest = load_checkpoint(checkpoint, "encoder")
    require_weak_opt_in(manifest, args.allow_weak_prototype)
    expected_vocab = manifest["metadata"].get("vocabulary_sha256")
    vocabulary = source.parent / "vocabulary.json"
    tokenizer = json.loads((source.parent / "tokenizer.json").read_text(encoding="utf-8"))
    if expected_vocab != digest(vocabulary) or tokenizer != tokenizer_manifest():
        raise ValueError("Passage vocabulary/tokenizer does not match checkpoint provenance")
    count = sum(1 for _ in passages(source))
    output.mkdir(parents=True)
    vectors = np.memmap(output / "vectors.float16", mode="w+", dtype=np.float16, shape=(count, manifest["config"]["output_dim"]))
    metadata_path = output / "metadata.jsonl"
    started, offset = time.perf_counter(), 0
    batch = []
    with metadata_path.open("w", encoding="utf-8") as metadata:
        for row in passages(source):
            batch.append(row)
            if len(batch) < args.batch_size:
                continue
            encoded = encode_texts(model, vocab, [item["text"] for item in batch], manifest["config"]["document_length"], args.batch_size).cpu().numpy()
            vectors[offset:offset + len(batch)] = encoded.astype(np.float16)
            for item in batch:
                metadata.write(json.dumps({"passage_id": item["passage_id"], "paper_id": item["paper_id"], "primary_category": item["primary_category"], "page_references": item["page_references"]}, ensure_ascii=False) + "\n")
            offset += len(batch); batch.clear()
            if offset % 10000 == 0:
                print(f"Encoded {offset}/{count} passages", flush=True)
        if batch:
            encoded = encode_texts(model, vocab, [item["text"] for item in batch], manifest["config"]["document_length"], args.batch_size).cpu().numpy()
            vectors[offset:offset + len(batch)] = encoded.astype(np.float16)
            for item in batch:
                metadata.write(json.dumps({"passage_id": item["passage_id"], "paper_id": item["paper_id"], "primary_category": item["primary_category"], "page_references": item["page_references"]}, ensure_ascii=False) + "\n")
            offset += len(batch)
    vectors.flush()
    index = {"schema_version": VERSION, "vectors": {"file": "vectors.float16", "dtype": "float16", "shape": [count, manifest["config"]["output_dim"]]}, "metadata_file": "metadata.jsonl",
             "checkpoint_identity": checkpoint_identity(checkpoint), "checkpoint_manifest_sha256": digest(checkpoint / "manifest.json"), "vocabulary_sha256": digest(vocabulary),
             "passages_sha256": digest(source), "tokenizer": tokenizer, "passage_settings": {"length": 256, "overlap": 64}, "coverage": {"passages": count, "metadata_rows": offset},
             "prototype_opt_in_required": True, "weak_label_warning": "Not a production similarity score or relevance/plagiarism decision.",
             "build_seconds": time.perf_counter() - started, "peak_working_set_bytes": peak_working_set_bytes()}
    (output / "manifest.json").write_text(json.dumps(index, indent=2) + "\n", encoding="utf-8")
    hashes = {path.relative_to(output).as_posix(): digest(path) for path in output.rglob("*") if path.is_file()}
    (output / "data_hashes.json").write_text(json.dumps(hashes, indent=2) + "\n", encoding="utf-8")
    (output / "COMPLETE.json").write_text(json.dumps({"schema_version": VERSION, "data_hashes_sha256": digest(output / "data_hashes.json"), "next_task": 6}, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(index["coverage"]))


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--allow-weak-prototype", action="store_true")
    parser.add_argument("--checkpoint", required=True)
    parser.add_argument("--passages")
    parser.add_argument("--output")
    parser.add_argument("--batch-size", type=int, default=16)
    args = parser.parse_args()
    if not args.passages or not args.output:
        parser.error("Build requires --passages and --output")
    build(args)


if __name__ == "__main__":
    main()
