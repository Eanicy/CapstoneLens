"""Measure a bounded CPU BGE training step and write Task 1 evidence.

Run from the repository root:
  .\\.venv-bge-cpu\\Scripts\\python scripts/training/bge_cpu_feasibility.py --download

The model is downloaded once into the experiment cache.  Later invocations are
offline-only and therefore cannot accidentally move the pretrained baseline.
"""
from __future__ import annotations

import argparse
import ctypes
import hashlib
import json
import os
import platform
import shutil
import statistics
import sys
import time
from dataclasses import asdict, dataclass
from pathlib import Path

import torch
from torch.nn import functional as F
from huggingface_hub import snapshot_download
from transformers import AutoModel, AutoTokenizer, __version__ as transformers_version


MODEL_ID = "BAAI/bge-small-en-v1.5"
QUERY_PREFIX = "Represent this sentence for searching relevant passages: "
DEFAULT_CACHE = Path("storage/app/retrieval-training/manuscript-bge-cpu-v1/task-1/model-cache")
DEFAULT_OUTPUT = Path("storage/app/retrieval-training/manuscript-bge-cpu-v1/task-1")


class MEMORYSTATUSEX(ctypes.Structure):
    _fields_ = [
        ("dwLength", ctypes.c_ulong), ("dwMemoryLoad", ctypes.c_ulong),
        ("ullTotalPhys", ctypes.c_ulonglong), ("ullAvailPhys", ctypes.c_ulonglong),
        ("ullTotalPageFile", ctypes.c_ulonglong), ("ullAvailPageFile", ctypes.c_ulonglong),
        ("ullTotalVirtual", ctypes.c_ulonglong), ("ullAvailVirtual", ctypes.c_ulonglong),
        ("ullAvailExtendedVirtual", ctypes.c_ulonglong),
    ]


class PROCESS_MEMORY_COUNTERS_EX(ctypes.Structure):
    _fields_ = [
        ("cb", ctypes.c_ulong), ("PageFaultCount", ctypes.c_ulong),
        ("PeakWorkingSetSize", ctypes.c_size_t), ("WorkingSetSize", ctypes.c_size_t),
        ("QuotaPeakPagedPoolUsage", ctypes.c_size_t), ("QuotaPagedPoolUsage", ctypes.c_size_t),
        ("QuotaPeakNonPagedPoolUsage", ctypes.c_size_t), ("QuotaNonPagedPoolUsage", ctypes.c_size_t),
        ("PagefileUsage", ctypes.c_size_t), ("PeakPagefileUsage", ctypes.c_size_t),
        ("PrivateUsage", ctypes.c_size_t),
    ]


def memory_status() -> dict[str, int]:
    status = MEMORYSTATUSEX()
    status.dwLength = ctypes.sizeof(status)
    kernel32 = ctypes.WinDLL("kernel32", use_last_error=True)
    global_memory_status = kernel32.GlobalMemoryStatusEx
    global_memory_status.argtypes = [ctypes.POINTER(MEMORYSTATUSEX)]
    global_memory_status.restype = ctypes.c_bool
    if not global_memory_status(ctypes.byref(status)):
        raise ctypes.WinError(ctypes.get_last_error())
    return {"total_bytes": status.ullTotalPhys, "available_bytes": status.ullAvailPhys}


def process_memory() -> dict[str, int]:
    counters = PROCESS_MEMORY_COUNTERS_EX()
    counters.cb = ctypes.sizeof(counters)
    kernel32 = ctypes.WinDLL("kernel32", use_last_error=True)
    get_current_process = kernel32.GetCurrentProcess
    get_current_process.restype = ctypes.c_void_p
    get_process_memory_info = ctypes.WinDLL("psapi", use_last_error=True).GetProcessMemoryInfo
    get_process_memory_info.argtypes = [ctypes.c_void_p, ctypes.POINTER(PROCESS_MEMORY_COUNTERS_EX), ctypes.c_ulong]
    get_process_memory_info.restype = ctypes.c_bool
    if not get_process_memory_info(get_current_process(), ctypes.byref(counters), counters.cb):
        raise ctypes.WinError(ctypes.get_last_error())
    return {"working_set_bytes": counters.WorkingSetSize, "peak_working_set_bytes": counters.PeakWorkingSetSize,
            "private_bytes": counters.PrivateUsage, "peak_private_bytes": counters.PeakPagefileUsage}


def sha256_file(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as source:
        for block in iter(lambda: source.read(1024 * 1024), b""):
            digest.update(block)
    return digest.hexdigest()


def resolve_snapshot(cache: Path, download: bool) -> Path:
    cache.mkdir(parents=True, exist_ok=True)
    snapshots = cache / "models--BAAI--bge-small-en-v1.5" / "snapshots"
    existing = sorted(path for path in snapshots.glob("*") if path.is_dir()) if snapshots.exists() else []
    if existing:
        if len(existing) != 1:
            raise RuntimeError(f"Expected one pinned BGE snapshot, found {len(existing)} in {snapshots}")
        return existing[0]
    if not download:
        raise FileNotFoundError("No cached BGE snapshot. Run once with --download.")
    downloaded = snapshot_download(repo_id=MODEL_ID, cache_dir=str(cache), revision="main")
    return Path(downloaded)


def mean_pool(states: torch.Tensor, mask: torch.Tensor) -> torch.Tensor:
    return F.normalize((states * mask.unsqueeze(-1)).sum(1) / mask.sum(1, keepdim=True).clamp(min=1), p=2, dim=1)


def final_layers(model: torch.nn.Module) -> list[torch.nn.Module]:
    base = getattr(model, "encoder", None)
    layers = getattr(base, "layer", None)
    if layers is None or len(layers) < 2:
        raise RuntimeError("Expected a transformer encoder with at least two layers")
    return list(layers[-2:])


def freeze_except_final_two(model: torch.nn.Module) -> tuple[list[str], list[str]]:
    for parameter in model.parameters():
        parameter.requires_grad_(False)
    for layer in final_layers(model):
        for parameter in layer.parameters():
            parameter.requires_grad_(True)
    trainable = [name for name, parameter in model.named_parameters() if parameter.requires_grad]
    frozen = [name for name, parameter in model.named_parameters() if not parameter.requires_grad]
    if not trainable or not frozen:
        raise RuntimeError("Partial-freezing invariant failed")
    return trainable, frozen


def encode(model: torch.nn.Module, batch: dict[str, torch.Tensor]) -> torch.Tensor:
    output = model(**batch).last_hidden_state
    return mean_pool(output, batch["attention_mask"])


def batch_for(tokenizer, count: int) -> tuple[dict[str, torch.Tensor], dict[str, torch.Tensor], dict[str, torch.Tensor]]:
    queries = [QUERY_PREFIX + "neural approaches for identifying related academic manuscripts"] * count
    positives = ["This paper presents neural retrieval methods for finding related scholarly documents."] * count
    # This is a mechanics-only smoke batch.  Reusing the query as the negative
    # makes the 0.1 margin active and proves that the selected layers receive a
    # non-zero gradient; it is never used as weak supervision.
    negatives = queries
    kwargs = {"padding": True, "truncation": True, "max_length": 128, "return_tensors": "pt"}
    return tokenizer(queries, **kwargs), tokenizer(positives, **kwargs), tokenizer(negatives, **kwargs)


def one_step(model, optimizer, batches) -> tuple[float, int]:
    model.train()
    optimizer.zero_grad(set_to_none=True)
    anchor, positive, negative = (encode(model, item) for item in batches)
    loss = F.triplet_margin_with_distance_loss(anchor, positive, negative, distance_function=lambda x, y: 1 - F.cosine_similarity(x, y), margin=0.1)
    if not torch.isfinite(loss):
        raise RuntimeError("Non-finite triplet loss")
    loss.backward()
    if not all(parameter.grad is None or torch.isfinite(parameter.grad).all() for parameter in model.parameters()):
        raise RuntimeError("Non-finite gradient")
    nonzero_gradients = sum(
        1 for parameter in model.parameters()
        if parameter.requires_grad and parameter.grad is not None and torch.count_nonzero(parameter.grad).item()
    )
    if not nonzero_gradients:
        raise RuntimeError("Smoke batch did not produce a non-zero trainable gradient")
    optimizer.step()
    return float(loss.detach()), nonzero_gradients


def timed_steps(model, optimizer, batches, steps: int) -> tuple[list[float], list[float], list[int]]:
    durations, losses, nonzero_gradients = [], [], []
    for _ in range(steps):
        started = time.perf_counter()
        loss, nonzero = one_step(model, optimizer, batches)
        losses.append(loss); nonzero_gradients.append(nonzero)
        durations.append(time.perf_counter() - started)
    return durations, losses, nonzero_gradients


def percentile(values: list[float], fraction: float) -> float:
    ordered = sorted(values)
    return ordered[min(len(ordered) - 1, round((len(ordered) - 1) * fraction))]


def version(name: str) -> str:
    try:
        from importlib.metadata import version as installed_version
        return installed_version(name)
    except Exception:
        return "not-installed"


def run(args: argparse.Namespace) -> dict:
    cache = Path(args.cache)
    output = Path(args.output)
    output.mkdir(parents=True, exist_ok=True)
    snapshot = resolve_snapshot(cache, args.download)
    config_path = snapshot / "config.json"
    tokenizer = AutoTokenizer.from_pretrained(snapshot, local_files_only=True)
    model = AutoModel.from_pretrained(snapshot, local_files_only=True)
    trainable, frozen = freeze_except_final_two(model)
    start_memory, start_process = memory_status(), process_memory()
    report = {"task": "1-verify-local-feasibility", "model": {"id": MODEL_ID, "revision": snapshot.name,
              "snapshot": str(snapshot.resolve()), "config_sha256": sha256_file(config_path),
              "embedding_dimension": int(model.config.hidden_size), "query_instruction": QUERY_PREFIX},
              "runtime": {"python": sys.version, "python_executable": sys.executable, "platform": platform.platform(),
              "torch": torch.__version__, "transformers": transformers_version, "sentence_transformers": version("sentence-transformers"),
              "device": "cpu", "precision": "float32", "data_loader_workers": 0},
              "hardware_before": {"memory": start_memory, "process": start_process,
              "disk_free_bytes": shutil.disk_usage(output.resolve().anchor).free, "logical_cpu_count": os.cpu_count()},
              "parameters": {"total": sum(p.numel() for p in model.parameters()),
              "trainable": sum(p.numel() for p in model.parameters() if p.requires_grad), "trainable_names": trainable,
              "frozen_count": len(frozen)}}
    benchmarks = {}
    initial_state = {name: parameter.detach().clone() for name, parameter in model.named_parameters()}
    for threads in (2, 4):
        torch.set_num_threads(threads)
        optimizer = torch.optim.AdamW((p for p in model.parameters() if p.requires_grad), lr=1e-5)
        thread_results = {}
        for size in (1, 2, 4):
            batches = batch_for(tokenizer, size)
            timed_steps(model, optimizer, batches, 2)  # warm-up
            durations, losses, nonzero_gradients = timed_steps(model, optimizer, batches, args.measured_steps)
            thread_results[str(size)] = {"median_seconds": statistics.median(durations), "p95_seconds": percentile(durations, .95),
                                          "losses": losses, "nonzero_trainable_gradient_tensors": nonzero_gradients, "steps": len(durations)}
        benchmarks[str(threads)] = thread_results
    # A short sustained run is intentionally separate from calibration timing.
    torch.set_num_threads(2)
    optimizer = torch.optim.AdamW((p for p in model.parameters() if p.requires_grad), lr=1e-5)
    sustained_batches = batch_for(tokenizer, 1)
    sustained_durations, sustained_losses, started = [], [], time.monotonic()
    while time.monotonic() - started < args.sustained_seconds:
        durations, losses, _ = timed_steps(model, optimizer, sustained_batches, 1)
        sustained_durations.extend(durations); sustained_losses.extend(losses)
    changed_trainable = [name for name, parameter in model.named_parameters() if parameter.requires_grad and not torch.equal(parameter, initial_state[name])]
    changed_frozen = [name for name, parameter in model.named_parameters() if not parameter.requires_grad and not torch.equal(parameter, initial_state[name])]
    checkpoint = output / "smoke-checkpoint.pt"
    temporary = checkpoint.with_suffix(".tmp")
    checkpoint_started = time.perf_counter()
    torch.save({"model": model.state_dict(), "model_revision": snapshot.name, "query_instruction": QUERY_PREFIX}, temporary)
    os.replace(temporary, checkpoint)
    checkpoint_seconds = time.perf_counter() - checkpoint_started
    end_memory, end_process = memory_status(), process_memory()
    report.update({"benchmarks": benchmarks, "sustained": {"seconds": time.monotonic() - started, "steps": len(sustained_durations),
                   "median_seconds": statistics.median(sustained_durations), "p95_seconds": percentile(sustained_durations, .95), "final_loss": sustained_losses[-1]},
                   "checkpoint": {"path": str(checkpoint), "sha256": sha256_file(checkpoint), "seconds": checkpoint_seconds},
                   "hardware_after": {"memory": end_memory, "process": end_process,
                   "disk_free_bytes": shutil.disk_usage(output.resolve().anchor).free},
                   "acceptance": {"finite": True, "nonzero_trainable_gradient": True, "trainable_parameters_changed": changed_trainable,
                   "frozen_parameters_changed": changed_frozen, "retained_available_memory_bytes": end_memory["available_bytes"],
                   "minimum_available_memory_bytes": 2 * 1024 ** 3,
                   "passed": bool(changed_trainable) and not changed_frozen and end_memory["available_bytes"] >= 2 * 1024 ** 3}})
    (output / "feasibility-report.json").write_text(json.dumps(report, indent=2), encoding="utf-8")
    return report


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--download", action="store_true", help="download BGE only if no immutable local snapshot exists")
    parser.add_argument("--cache", default=str(DEFAULT_CACHE))
    parser.add_argument("--output", default=str(DEFAULT_OUTPUT))
    parser.add_argument("--measured-steps", type=int, default=4)
    parser.add_argument("--sustained-seconds", type=int, default=180)
    args = parser.parse_args()
    if args.measured_steps < 1 or args.sustained_seconds < 1:
        parser.error("timing counts must be positive")
    report = run(args)
    print(json.dumps({"report": str((Path(args.output) / "feasibility-report.json").resolve()), "passed": report["acceptance"]["passed"]}, indent=2))


if __name__ == "__main__":
    main()
