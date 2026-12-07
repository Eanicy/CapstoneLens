"""Versioned manuscript similarity analysis with lexical and opt-in CNN backends."""

import collections
import json
import math
import os
import re
import sys
from pathlib import Path

from docx import Document
from pypdf import PdfReader


ALGORITHM_VERSION = os.environ.get("SIMILARITY_ALGORITHM_VERSION", "lexical-v1")
BACKEND = os.environ.get("SIMILARITY_BACKEND", "minilm")
CNN_CHECKPOINT = os.environ.get("SIMILARITY_CNN_CHECKPOINT", "")
MINILM_MODEL = os.environ.get("SIMILARITY_MINILM_MODEL", "sentence-transformers/all-MiniLM-L6-v2")
CHUNK_SIZE = 1200
TERM_RE = re.compile(r"[^\W_]+(?:[+#]+|[./\-][^\W_]+)*", re.UNICODE)
STOP_WORDS = {"about", "and", "are", "for", "from", "into", "our", "that", "the", "this", "using", "with", "will"}
FEATURE_RULES = {
    "Domain": ["education", "health", "finance", "agriculture", "campus", "retail", "security", "social", "environment", "library"],
    "Technology": ["laravel", "php", "python", "javascript", "react", "tensorflow", "pytorch", "database", "api", "mobile", "web"],
    "Methodology": ["machine learning", "natural language", "semantic", "classification", "recommendation", "optimization", "survey", "experiment", "case study", "retrieval"],
    "Data / Dataset": ["dataset", "manuscript", "document", "image", "video", "sensor", "survey", "transaction", "repository", "text"],
    "Contribution": ["prediction", "detection", "recommendation", "ranking", "analysis", "visualization", "framework", "evaluation", "prototype", "crud"],
}


def clean_text(value):
    return re.sub(r"\s+", " ", re.sub(r"(\w)-\s+(\w)", r"\1\2", str(value or ""))).strip()


def terms(text):
    return [term.casefold() for term in TERM_RE.findall(str(text or "")) if len(term) >= 2 and term.casefold() not in STOP_WORDS]


def split_chunks(text, page):
    sentences = [sentence.strip() for sentence in re.split(r"(?<=[.!?])\s+", clean_text(text)) if sentence.strip()]
    chunks, current, length = [], [], 0
    for sentence in sentences:
        if current and length + len(sentence) + 1 > CHUNK_SIZE:
            chunks.append({"page": page, "text": " ".join(current)})
            current, length = [current[-1]], len(current[-1])
        current.append(sentence)
        length += len(sentence) + 1
    if current:
        chunks.append({"page": page, "text": " ".join(current)})
    return chunks


def extract_page_chunks(path, max_characters=None, max_pdf_pages=None):
    source = Path(path)
    if source.suffix.lower() == ".docx":
        text = "\n".join(paragraph.text for paragraph in Document(path).paragraphs)
        text = text[:max_characters] if max_characters else text
        return split_chunks(text, "Document")
    chunks, characters = [], 0
    for number, page in enumerate(PdfReader(path).pages[:max_pdf_pages], 1):
        remaining = max(0, max_characters - characters) if max_characters else None
        text = (page.extract_text() or "")[:remaining]
        characters += len(text)
        chunks.extend(split_chunks(text, f"Page {number}"))
        if max_characters and characters >= max_characters:
            break
    return chunks


def bm25_scores(query, documents):
    query_terms = set(terms(query))
    tokenized = [terms(document) for document in documents]
    df = collections.Counter(term for document in tokenized for term in set(document))
    average = sum(map(len, tokenized)) / max(1, len(tokenized))
    scores = []
    for document in tokenized:
        frequencies, score = collections.Counter(document), 0.0
        for term in query_terms:
            frequency = frequencies.get(term, 0)
            if frequency:
                idf = math.log(1 + (len(tokenized) - df[term] + .5) / (df[term] + .5))
                score += idf * (frequency * 2.2) / (frequency + 1.2 * (1 - .75 + .75 * len(document) / max(1.0, average)))
        scores.append(score)
    return scores


def pair_score(left, right):
    left_terms, right_terms = set(terms(left)), set(terms(right))
    if not left_terms or not right_terms:
        return 0.0
    return len(left_terms & right_terms) / math.sqrt(len(left_terms) * len(right_terms))


def index(raw, maximum):
    return round(100 * raw / maximum) if maximum > 0 else 0


def extract_features(text):
    lowered = clean_text(text).lower()
    return {name: [term for term in values if term in lowered] for name, values in FEATURE_RULES.items()}


def compare_features(left, right):
    details, values = [], []
    for name in FEATURE_RULES:
        left_values, right_values = left.get(name, []), right.get(name, [])
        overlap = bool(set(left_values) & set(right_values))
        if left_values or right_values:
            values.append(100 if overlap else 0)
        details.append({"feature": name, "proposed": ", ".join(left_values) or "Not detected", "related": ", ".join(right_values) or "Not detected", "overlap": overlap})
    return (round(sum(values) / len(values)) if values else 0), details


def evidence(target_chunks, reference_chunks):
    candidates = [(pair_score(target["text"], reference["text"]), target, reference)
                  for target in target_chunks for reference in reference_chunks]
    score, target, reference = max(candidates, default=(0.0, {"page": "Document", "text": ""}, {"page": "Document", "text": ""}), key=lambda row: row[0])
    shared = sorted(set(terms(target["text"])) & set(terms(reference["text"])), key=lambda term: (-len(term), term))[:4]
    category = "Strong topical overlap" if score >= .35 and len(shared) >= 2 else "Methodological overlap" if shared else "No meaningful overlap"
    reason = "Both passages discuss "+", ".join(shared[:3])+"." if shared else "The passages do not share sufficient specific lexical evidence for a meaningful overlap."
    return {"reason": reason, "category": category, "shared_concepts": shared,
            "source_excerpt": target["text"][:360], "source_page": target["page"],
            "reference_excerpt": reference["text"][:360], "reference_page": reference["page"],
            "passage_relevance": index(score, 1.0)}


def cnn_encoder():
    """Load only an explicitly identified, repository-trained CNN checkpoint."""
    if not CNN_CHECKPOINT:
        raise ValueError("SIMILARITY_CNN_CHECKPOINT is required when SIMILARITY_BACKEND=cnn")
    checkpoint = Path(CNN_CHECKPOINT)
    if not checkpoint.is_dir():
        raise ValueError(f"CNN checkpoint directory does not exist: {checkpoint}")
    scripts = str(Path(__file__).resolve().parent)
    if scripts not in sys.path:
        sys.path.insert(0, scripts)
    from retrieval_models.cnn import encode_texts, load_checkpoint

    model, vocabulary, manifest = load_checkpoint(checkpoint, "encoder")
    if manifest.get("metadata", {}).get("parameter_origin") != "random initialization":
        raise ValueError("The manuscript CNN checkpoint is not recorded as random-initialized.")
    return model, vocabulary, encode_texts, manifest


def cnn_scores(target_chunks, records):
    """Return document and best-passage cosine scores for the shared CNN encoder."""
    model, vocabulary, encode_texts, manifest = cnn_encoder()
    target_texts = [chunk["text"] for chunk in target_chunks if chunk["text"].strip()]
    if not target_texts:
        raise ValueError("The uploaded document does not contain readable text.")
    target_vectors = encode_texts(model, vocabulary, target_texts, 256)
    result = []
    for manuscript, text, chunks in records:
        reference_texts = [chunk["text"] for chunk in chunks if chunk["text"].strip()]
        if not reference_texts:
            continue
        reference_vectors = encode_texts(model, vocabulary, reference_texts, 256)
        similarities = target_vectors @ reference_vectors.T
        best_value, best_flat_index = similarities.reshape(-1).max(dim=0)
        target_index = int(best_flat_index) // len(reference_texts)
        reference_index = int(best_flat_index) % len(reference_texts)
        # Aggregate the strongest three target/reference passage pairs for document ranking.
        document_score = float(similarities.reshape(-1).topk(min(3, similarities.numel())).values.mean())
        result.append((manuscript, text, chunks, document_score, float(best_value),
                       target_chunks[target_index], chunks[reference_index]))
    return result, manifest


def minilm_encoder():
    """Load the locally cached MiniLM baseline without downloading model weights."""
    import torch
    from torch.nn import functional as functional
    from transformers import AutoModel, AutoTokenizer

    tokenizer = AutoTokenizer.from_pretrained(MINILM_MODEL, local_files_only=True)
    model = AutoModel.from_pretrained(MINILM_MODEL, local_files_only=True).eval()
    torch.set_num_threads(min(4, os.cpu_count() or 1))

    def encode(texts, _vocabulary, _length, batch_size=8):
        vectors = []
        with torch.no_grad():
            for start in range(0, len(texts), batch_size):
                encoded = tokenizer(texts[start:start + batch_size], padding=True, truncation=True, max_length=512, return_tensors="pt")
                output = model(**encoded).last_hidden_state
                mask = encoded["attention_mask"].unsqueeze(-1).expand_as(output).float()
                pooled = (output * mask).sum(dim=1) / mask.sum(dim=1).clamp(min=1e-9)
                vectors.append(functional.normalize(pooled, p=2, dim=1))
        return torch.cat(vectors) if vectors else torch.empty((0, model.config.hidden_size))

    return None, None, encode, {"metadata": {"parameter_origin": "pretrained", "model": MINILM_MODEL}}


def minilm_scores(target_chunks, records):
    """Return document and best-passage cosine scores for the MiniLM baseline."""
    _model, vocabulary, encode_texts, manifest = minilm_encoder()
    target_texts = [chunk["text"] for chunk in target_chunks if chunk["text"].strip()]
    if not target_texts:
        raise ValueError("The uploaded document does not contain readable text.")
    target_vectors = encode_texts(target_texts, vocabulary, 512)
    result = []
    for manuscript, text, chunks in records:
        reference_texts = [chunk["text"] for chunk in chunks if chunk["text"].strip()]
        if not reference_texts:
            continue
        reference_vectors = encode_texts(reference_texts, vocabulary, 512)
        similarities = target_vectors @ reference_vectors.T
        best_value, best_flat_index = similarities.reshape(-1).max(dim=0)
        target_index = int(best_flat_index) // len(reference_texts)
        reference_index = int(best_flat_index) % len(reference_texts)
        document_score = float(similarities.reshape(-1).topk(min(3, similarities.numel())).values.mean())
        result.append((manuscript, text, chunks, document_score, float(best_value),
                       target_chunks[target_index], chunks[reference_index]))
    return result, manifest


def cnn_evidence(target, reference, cosine):
    shared = sorted(set(terms(target["text"])) & set(terms(reference["text"])), key=lambda term: (-len(term), term))[:4]
    normalized = max(0.0, min(1.0, (cosine + 1.0) / 2.0))
    category = "CNN-ranked passage match" if normalized >= .75 else "CNN-ranked candidate passage"
    reason = "The from-scratch CNN selected this passage pair; lexical context includes " + ", ".join(shared[:3]) + "." if shared else "The from-scratch CNN selected this passage pair; it has no asserted lexical overlap."
    return {"reason": reason, "category": category, "shared_concepts": shared,
            "source_excerpt": target["text"][:360], "source_page": target["page"],
            "reference_excerpt": reference["text"][:360], "reference_page": reference["page"],
            "passage_relevance": index(normalized, 1.0), "model_passage_cosine": round(cosine, 6)}


def semantic_evidence(backend, target, reference, cosine):
    evidence = cnn_evidence(target, reference, cosine)
    evidence["category"] = f"{backend.upper()}-ranked passage match" if evidence["passage_relevance"] >= 75 else f"{backend.upper()}-ranked candidate passage"
    evidence["reason"] = f"{backend.upper()} selected this passage pair; " + ("visible shared terms include " + ", ".join(evidence["shared_concepts"][:3]) + "." if evidence["shared_concepts"] else "it does not assert lexical overlap.")
    return evidence


def main():
    if BACKEND not in {"lexical", "cnn", "minilm"}:
        raise ValueError("SIMILARITY_BACKEND must be 'cnn' or 'minilm' (or legacy 'lexical').")
    request = json.load(sys.stdin)
    proposal = request.get("proposal") or {}
    proposal_text = clean_text(" ".join(str(proposal.get(key) or "") for key in ("title", "problem", "existing_solutions", "research_gaps", "objectives", "proposed_solution", "solution", "target_users", "technologies", "methodology")))
    target_chunks = extract_page_chunks(request["document_path"])
    target_text = clean_text(" ".join(chunk["text"] for chunk in target_chunks) + " " + proposal_text)
    if not target_text:
        raise ValueError("The uploaded document does not contain readable text.")
    if proposal_text:
        target_chunks.insert(0, {"page": "Proposal details", "text": proposal_text})
    target_features = extract_features(target_text)
    records, skipped = [], 0
    for manuscript in request.get("manuscripts", []):
        path = Path(manuscript.get("file_path") or "")
        if not path.is_file():
            skipped += 1
            continue
        try:
            chunks = extract_page_chunks(path)
        except Exception:
            skipped += 1
            continue
        text = clean_text(" ".join(chunk["text"] for chunk in chunks) + " " + str(manuscript.get("title") or "") + " " + str(manuscript.get("abstract") or ""))
        if not text:
            skipped += 1
            continue
        records.append((manuscript, text, chunks or [{"page": "Document", "text": text}]))
    if BACKEND == "cnn":
        ranked_records, manifest = cnn_scores(target_chunks, records)
        raw_scores = [row[3] for row in ranked_records]
        maximum = max(raw_scores, default=0)
    elif BACKEND == "minilm":
        ranked_records, manifest = minilm_scores(target_chunks, records)
        raw_scores = [row[3] for row in ranked_records]
        maximum = max(raw_scores, default=0)
    else:
        ranked_records = [(manuscript, text, chunks, raw, None, None, None)
                          for (manuscript, text, chunks), raw in zip(records, bm25_scores(target_text, [row[1] for row in records]))]
        manifest = None
        raw_scores = [row[3] for row in ranked_records]
        maximum = max(raw_scores, default=0)
    matches = []
    for manuscript, text, chunks, raw, best_cosine, best_target, best_reference in ranked_records:
        if BACKEND == "lexical" and raw <= 0:
            continue
        match = {"slug": manuscript["slug"], "title": manuscript["title"], "authors": manuscript.get("authors") or "Unknown authors", "excerpt": text[:320], "_chunks": chunks}
        if BACKEND in {"cnn", "minilm"}:
            document_score = index(max(0.0, min(1.0, (raw + 1.0) / 2.0)), 1.0)
            match.update({"cnn_relevance": round(raw, 6), "cnn_relevance_index": index(raw, maximum),
                          "model_similarity_score": document_score, "_cnn_best_cosine": best_cosine,
                          "_cnn_target": best_target, "_cnn_reference": best_reference})
            if BACKEND == "minilm":
                match["minilm_relevance"] = match.pop("cnn_relevance")
                match["minilm_relevance_index"] = match.pop("cnn_relevance_index")
        else:
            feature_score, comparison = compare_features(target_features, extract_features(text))
            match.update({"lexical_relevance": round(raw, 6), "lexical_relevance_index": index(raw, maximum)})
            match["feature_similarity"] = feature_score
            match["feature_comparison"] = comparison
        matches.append(match)
    relevance_key = f"{BACKEND}_relevance" if BACKEND in {"cnn", "minilm"} else "lexical_relevance"
    relevance_index_key = f"{BACKEND}_relevance_index" if BACKEND in {"cnn", "minilm"} else "lexical_relevance_index"
    matches.sort(key=lambda match: (-match[relevance_key], match["slug"]))
    ranked, reviewed = matches[:100], []
    for match in ranked[:10]:
        if BACKEND in {"cnn", "minilm"}:
            match.update(semantic_evidence(BACKEND, match.pop("_cnn_target"), match.pop("_cnn_reference"), match.pop("_cnn_best_cosine")))
            match["passage_similarity_score"] = match["passage_relevance"]
            match["score_components"] = {"model": match["model_similarity_score"], "passage": match["passage_similarity_score"]}
            match["score"] = round(match["model_similarity_score"] * .7 + match["passage_similarity_score"] * .3)
        else:
            match.update(evidence(target_chunks, match.pop("_chunks")))
            match["score_components"] = {"retrieval": match[relevance_index_key], "passage": match["passage_relevance"], "feature": match["feature_similarity"]}
            match["score"] = round(match[relevance_index_key] * .5 + match["passage_relevance"] * .3 + match["feature_similarity"] * .2)
        match.pop("_chunks", None)
        reviewed.append(match)
    reviewed.sort(key=lambda match: (-match["score"], match["slug"]))
    internal_keys = {"_chunks", "_cnn_best_cosine", "_cnn_target", "_cnn_reference"}
    other = [{key: value for key, value in match.items() if key not in internal_keys} | {"category": "Lower-ranked candidate", "reason": "This candidate is outside the top 10 and was not individually passage-reranked."} for match in ranked[10:]]
    matrix = [{"slug": match["slug"], "title": match["title"], "score": match["score"], relevance_key: match[relevance_key], "model_similarity_score": match.get("model_similarity_score"), "passage_relevance": match["passage_relevance"], "passage_similarity_score": match.get("passage_similarity_score"), "feature_similarity": match.get("feature_similarity"), "features": match.get("feature_comparison", [])} for match in reviewed]
    print(json.dumps({"score": reviewed[0]["score"] if reviewed else 0, "matches": reviewed, "other_matches": other, "feature_matrix": matrix,
                      "papers_analyzed": len(records), "manuscripts_skipped": skipped, "algorithm_version": ALGORITHM_VERSION,
                      "score_components": {"backend": {"retrieval": BACKEND, "passage_reranker": BACKEND},
                                           "model": MINILM_MODEL if BACKEND == "minilm" else str(CNN_CHECKPOINT) if BACKEND == "cnn" else None,
                                           "checkpoint_parameter_origin": manifest.get("metadata", {}).get("parameter_origin") if manifest else None,
                                           "weights": {"model": 70, "passage": 30} if BACKEND in {"cnn", "minilm"} else {"lexical": 50, "passage": 30, "feature": 20},
                                           "benchmark_note": "Similarity scores are model relevance scores, not accuracy. No human-labeled accuracy benchmark is available for this manuscript task." if BACKEND in {"cnn", "minilm"} else None,
                                           "benchmark": ({"label": "Weak same-source validation proxy (not accuracy)", "recall_at_10": 21.38, "mrr": 9.89} if BACKEND == "cnn" else {"label": "Historical weak title-to-own-passage proxy (not accuracy)", "recall_at_10": 99.66, "mrr": 97.79} if BACKEND == "minilm" else None),
                                           "top_match": reviewed[0]["score_components"] if reviewed else None}}))


if __name__ == "__main__":
    main()
