"""Model-free lexical retrieval/reranking with an optional local CNN route."""

import collections
import json
import math
import os
import re
import sys
import time

from evidence_compression import FIELDS, select, sentences
from retrieval_models.cnn import encode_texts as cnn_encode_texts, load_checkpoint, score_pairs


ENCODER_BACKEND = os.environ.get("RETRIEVAL_ENCODER_BACKEND", "lexical").lower()
RERANKER_BACKEND = os.environ.get("RETRIEVAL_RERANKER_BACKEND", "lexical").lower()
TERM_RE = re.compile(r"[^\W_]+(?:[+#]+|[./\-][^\W_]+)*", re.UNICODE)
STOP_WORDS = {"about", "and", "are", "for", "from", "into", "our", "that", "the", "this", "using", "with", "will"}


def terms(text):
    return [term.casefold() for term in TERM_RE.findall(str(text or "")) if len(term) >= 2 and term.casefold() not in STOP_WORDS]


def source_text(source):
    return " ".join([str(source.get("title") or ""), str(source.get("abstract_text") or source.get("abstract_excerpt") or "")]).strip()


def bm25_scores(query, documents):
    query_terms = set(terms(query))
    tokenized = [terms(document) for document in documents]
    document_frequency = collections.Counter(term for document in tokenized for term in set(document))
    average_length = sum(map(len, tokenized)) / max(1, len(tokenized))
    scores = []
    for document in tokenized:
        frequencies, score = collections.Counter(document), 0.0
        for term in query_terms:
            frequency = frequencies.get(term, 0)
            if not frequency:
                continue
            idf = math.log(1 + (len(tokenized) - document_frequency[term] + 0.5) / (document_frequency[term] + 0.5))
            score += idf * (frequency * 2.2) / (frequency + 1.2 * (1 - 0.75 + 0.75 * len(document) / max(1.0, average_length)))
        scores.append(score)
    return scores


def lexical_pair_score(query, document):
    return bm25_scores(query, [document, ""])[0]


def lexical_compression(sources, proposal_fields, output, max_bytes):
    started = time.perf_counter()
    field_names = [field for field in FIELDS if str(proposal_fields.get(field) or "").strip()]
    by_id = {source.get("source_id"): source for source in sources}
    for item in output[:10]:
        text = str(by_id[item["source_id"]].get("abstract_text") or "")
        if not text:
            item["compression"] = {"status": "fallback", "reason": "missing_full_abstract"}
            continue
        spans = sentences(text)
        if not spans or not field_names:
            item["compression"] = {"status": "fallback", "reason": "no_complete_evidence_fits"}
            continue
        scores = [[lexical_pair_score(str(proposal_fields[field]), span["text"]) for field in field_names] for span in spans]
        item["compression"] = select(text, spans, field_names, scores, max_bytes)
    for item in output[:10]:
        item["compression"]["batch_elapsed_ms"] = round((time.perf_counter() - started) * 1000)


def main():
    request = json.load(sys.stdin)
    sources = request.get("sources") or []
    if not sources:
        print("[]")
        return
    proposal_text = str(request.get("proposal_text") or "").strip()
    if not proposal_text:
        raise ValueError("A proposal text is required for lexical retrieval.")
    if ENCODER_BACKEND not in ("lexical", "cnn") or RERANKER_BACKEND not in ("lexical", "cnn", "none"):
        raise ValueError("Retrieval backends must be 'lexical' or 'cnn'; the reranker may also be 'none'.")

    source_texts = [source_text(source) or "No abstract available." for source in sources]
    if ENCODER_BACKEND == "cnn":
        checkpoint = os.environ.get("CNN_ENCODER_CHECKPOINT", "")
        encoder, vocab, manifest = load_checkpoint(checkpoint, "encoder")
        config = manifest["config"]
        proposal_vector = cnn_encode_texts(encoder, vocab, [proposal_text], config["query_length"])[0]
        source_vectors = cnn_encode_texts(encoder, vocab, source_texts, config["document_length"])
        retrieval_scores = (source_vectors @ proposal_vector).tolist()
    else:
        retrieval_scores = bm25_scores(proposal_text, source_texts)
    retrieval_order = sorted(range(len(sources)), key=lambda index: (-retrieval_scores[index], str(sources[index].get("source_id") or "")))
    rerank_limit = max(1, min(int(request.get("rerank_limit") or 50), len(sources)))
    reranked_indexes = retrieval_order[:rerank_limit]
    if RERANKER_BACKEND == "none":
        reranked_indexes, cross_scores = [], []
    elif RERANKER_BACKEND == "cnn":
        checkpoint = os.environ.get("CNN_RERANKER_CHECKPOINT", "")
        reranker, vocab, manifest = load_checkpoint(checkpoint, "reranker")
        config = manifest["config"]
        cross_scores = score_pairs(reranker, vocab, proposal_text, [source_texts[index] for index in reranked_indexes], config["query_length"], config["document_length"])
    else:
        cross_scores = [lexical_pair_score(proposal_text, source_texts[index]) for index in reranked_indexes]
    cross_by_index = dict(zip(reranked_indexes, cross_scores))
    reranked_order = sorted(reranked_indexes, key=lambda index: (-cross_by_index[index], str(sources[index].get("source_id") or "")))
    final_order = retrieval_order if RERANKER_BACKEND == "none" else reranked_order + retrieval_order[rerank_limit:]
    output = [{"source_id": sources[index].get("source_id"), "reranked": index in cross_by_index,
               "encoder_backend": ENCODER_BACKEND, "reranker_backend": RERANKER_BACKEND,
               "lexical_relevance": round(float(retrieval_scores[index]), 6) if ENCODER_BACKEND == "lexical" else None,
               "passage_relevance": round(float(cross_by_index[index]), 6) if index in cross_by_index else None}
              for index in final_order]
    if request.get("compression_enabled", False):
        lexical_compression(sources, request.get("proposal_fields") or {"title": proposal_text}, output,
                            max(64, min(600, int(request.get("compression_max_bytes", 600)))))
    print(json.dumps(output))


if __name__ == "__main__":
    main()
