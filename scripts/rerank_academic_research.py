import json
import os
import sys

import torch
from transformers import AutoModel, AutoModelForSequenceClassification, AutoTokenizer


EMBEDDING_MODEL = os.environ.get("SIMILARITY_MODEL", "sentence-transformers/all-MiniLM-L6-v2")
RERANKER_MODEL = os.environ.get("SIMILARITY_RERANKER", "cross-encoder/ms-marco-MiniLM-L-6-v2")


def mean_pooling(model_output, attention_mask):
    tokens = model_output.last_hidden_state
    mask = attention_mask.unsqueeze(-1).expand(tokens.size()).float()
    return torch.sum(tokens * mask, dim=1) / torch.clamp(mask.sum(dim=1), min=1e-9)


def encode(texts, tokenizer, model):
    vectors = []
    with torch.no_grad():
        for start in range(0, len(texts), 16):
            encoded = tokenizer(
                texts[start:start + 16], padding=True, truncation=True, max_length=512, return_tensors="pt"
            )
            vectors.append(torch.nn.functional.normalize(mean_pooling(model(**encoded), encoded["attention_mask"]), p=2, dim=1))
    return torch.cat(vectors)


def source_text(source):
    return " ".join([str(source.get("title") or ""), str(source.get("abstract_excerpt") or "")]).strip()


def main():
    request = json.load(sys.stdin)
    sources = request.get("sources") or []
    if not sources:
        print("[]")
        return

    proposal_text = str(request.get("proposal_text") or "").strip()
    if not proposal_text:
        raise ValueError("A proposal text is required for semantic reranking.")

    tokenizer = AutoTokenizer.from_pretrained(EMBEDDING_MODEL)
    model = AutoModel.from_pretrained(EMBEDDING_MODEL)
    model.eval()
    torch.set_num_threads(min(4, os.cpu_count() or 1))

    proposal_vector = encode([proposal_text], tokenizer, model)[0]
    source_vectors = encode([source_text(source) or "No abstract available." for source in sources], tokenizer, model)
    semantic_scores = (source_vectors @ proposal_vector).tolist()
    semantic_order = sorted(range(len(sources)), key=lambda index: semantic_scores[index], reverse=True)

    rerank_limit = max(1, min(int(request.get("rerank_limit") or 50), len(sources)))
    reranked_indexes = semantic_order[:rerank_limit]
    reranker_tokenizer = AutoTokenizer.from_pretrained(RERANKER_MODEL)
    reranker = AutoModelForSequenceClassification.from_pretrained(RERANKER_MODEL)
    reranker.eval()
    pairs = [(proposal_text, source_text(sources[index]) or "No abstract available.") for index in reranked_indexes]
    with torch.no_grad():
        encoded = reranker_tokenizer(
            [pair[0] for pair in pairs], [pair[1] for pair in pairs], padding=True, truncation=True, max_length=512, return_tensors="pt"
        )
        cross_scores = torch.sigmoid(reranker(**encoded).logits.squeeze(-1)).tolist()

    cross_by_index = dict(zip(reranked_indexes, cross_scores))
    reranked_order = sorted(reranked_indexes, key=lambda index: cross_by_index[index], reverse=True)
    final_order = reranked_order + semantic_order[rerank_limit:]
    print(json.dumps([
        {"source_id": sources[index].get("source_id"), "reranked": index in cross_by_index}
        for index in final_order
    ]))


if __name__ == "__main__":
    main()
