"""Compare proposal-to-research similarity with the local MiniLM and scratch CNN models.

The script deliberately performs no retrieval.  OpenAlex/local-manuscript retrieval is
handled by Laravel; this receives that shared candidate set so both models are scored
against exactly the same text.
"""

import json
import os
import sys
from pathlib import Path


def clean(value):
    return " ".join(str(value or "").split())


def source_text(source):
    return clean(" ".join([
        source.get("title", ""),
        source.get("abstract_text", ""),
        source.get("abstract_excerpt", ""),
    ]))


def cosine_score(value):
    """Keep the raw normalized-vector cosine; it is not a probability or percentage."""
    return round(max(-1.0, min(1.0, float(value))), 6)


def cnn_vectors(texts, checkpoint):
    scripts = str(Path(__file__).resolve().parent)
    if scripts not in sys.path:
        sys.path.insert(0, scripts)
    from retrieval_models.cnn import encode_texts, load_checkpoint

    directory = Path(checkpoint)
    if not directory.is_dir():
        raise ValueError("The configured CNN checkpoint directory does not exist.")
    model, vocabulary, manifest = load_checkpoint(directory, "encoder")
    if manifest.get("metadata", {}).get("parameter_origin") != "random initialization":
        raise ValueError("The configured CNN checkpoint is not recorded as random-initialized.")
    return encode_texts(model, vocabulary, texts, 256), manifest


def minilm_vectors(texts, model_name):
    import torch
    from torch.nn import functional as functional
    from transformers import AutoModel, AutoTokenizer

    tokenizer = AutoTokenizer.from_pretrained(model_name, local_files_only=True)
    model = AutoModel.from_pretrained(model_name, local_files_only=True).eval()
    torch.set_num_threads(min(4, os.cpu_count() or 1))
    vectors = []
    with torch.no_grad():
        for start in range(0, len(texts), 8):
            encoded = tokenizer(texts[start:start + 8], padding=True, truncation=True, max_length=512, return_tensors="pt")
            output = model(**encoded).last_hidden_state
            mask = encoded["attention_mask"].unsqueeze(-1).expand_as(output).float()
            pooled = (output * mask).sum(dim=1) / mask.sum(dim=1).clamp(min=1e-9)
            vectors.append(functional.normalize(pooled, p=2, dim=1))
    return torch.cat(vectors), {"metadata": {"parameter_origin": "pretrained", "model": model_name}}


def ranks(values):
    ordered = sorted(range(len(values)), key=lambda index: (-values[index], index))
    result = [0] * len(values)
    for rank, index in enumerate(ordered, 1):
        result[index] = rank
    return result


def main():
    request = json.load(sys.stdin)
    proposal_text = clean(request.get("proposal_text"))
    sources = request.get("sources") or []
    if not proposal_text:
        raise ValueError("Proposal text is required for model comparison.")
    if not sources:
        print(json.dumps({"items": [], "models": {}}))
        return

    texts = [proposal_text] + [source_text(source) for source in sources]
    if any(not text for text in texts[1:]):
        raise ValueError("Every research source needs a title or abstract for model comparison.")

    cnn, cnn_manifest = cnn_vectors(texts, request["cnn_checkpoint"])
    minilm, minilm_manifest = minilm_vectors(texts, request["minilm_model"])
    cnn_cosines = [cosine_score(value) for value in (cnn[0] @ cnn[1:].T).tolist()]
    minilm_cosines = [cosine_score(value) for value in (minilm[0] @ minilm[1:].T).tolist()]
    cnn_ranks, minilm_ranks = ranks(cnn_cosines), ranks(minilm_cosines)

    print(json.dumps({
        "items": [{
            "source_id": source.get("source_id"),
            "cnn_cosine_similarity": cnn_cosines[index],
            "cnn_rank": cnn_ranks[index],
            "minilm_cosine_similarity": minilm_cosines[index],
            "minilm_rank": minilm_ranks[index],
        } for index, source in enumerate(sources)],
        "models": {
            "cnn": {"parameter_origin": cnn_manifest["metadata"]["parameter_origin"]},
            "minilm": minilm_manifest["metadata"],
        },
    }))


if __name__ == "__main__":
    main()
