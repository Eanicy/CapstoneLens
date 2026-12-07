"""Deterministic extractive selection; scoring is supplied by the existing encoder.

Offsets are Unicode code-point offsets into the unmodified abstract. No sentence
is rewritten. Byte budgets conservatively bound evidence tokens, not whole prompts.
"""
import re


FIELDS = ("problem", "proposed_solution", "methodology", "research_gaps",
          "target_users", "technologies", "objectives", "title")


def sentences(text):
    # Keep abbreviations and decimal numbers together. Segmentation is deliberately
    # conservative; an oversized sentence falls back rather than being rewritten.
    boundaries = [0]
    for match in re.finditer(r'(?<=[.!?。！？])\s+', text):
        prefix = text[:match.start()]
        if re.search(r'(?:\b(?:e\.g|i\.e|et al|Fig|Dr|Mr|Ms|Prof|vs)|\b[A-Z])\.$', prefix, re.I):
            continue
        boundaries.append(match.end())
    boundaries.append(len(text))
    result = []
    for start, end in zip(boundaries, boundaries[1:]):
        while start < end and text[start].isspace():
            start += 1
        while end > start and text[end - 1].isspace():
            end -= 1
        if start < end:
            result.append({"start": start, "end": end, "text": text[start:end]})
    return result


def select(text, spans, field_names, scores, max_bytes=600):
    """Greedy field coverage with redundancy penalty and adjacent qualifications.

    Scores are cosine similarities, not probabilities or evidence-sufficiency
    estimates. Never interpret no selection as proof of novelty.
    """
    selected = set()
    covered = {field: 0.0 for field in field_names}
    terms = [set(re.findall(r'\w+', span['text'].lower())) for span in spans]

    def bundle(index):
        indexes = {index}
        # Follow chains of antecedents, preserving neighboring qualifications too.
        pending = [index]
        while pending:
            current = pending.pop()
            neighbors = []
            if current and re.match(r'^(this|these|it|they|such|however|but|although|nevertheless)\b', spans[current]['text'], re.I):
                neighbors.append(current - 1)
            if current + 1 < len(spans) and re.match(r'^(however|but|although|nevertheless|despite|in contrast|this limitation)\b', spans[current + 1]['text'], re.I):
                neighbors.append(current + 1)
            for neighbor in neighbors:
                if neighbor not in indexes:
                    indexes.add(neighbor)
                    pending.append(neighbor)
        return indexes

    def excerpt(indexes):
        return ' '.join(spans[i]['text'] for i in sorted(indexes))

    while True:
        best = None
        for i, span in enumerate(spans):
            if i in selected or max(scores[i], default=0) <= 0:
                continue
            candidate = selected | bundle(i)
            if len(excerpt(candidate).encode('utf-8')) > max_bytes:
                continue
            relevance = max(scores[i])
            coverage = sum(max(0.0, score - covered[field]) for field, score in zip(field_names, scores[i])) / max(1, len(field_names))
            redundancy = max((len(terms[i] & terms[j]) / max(1, len(terms[i] | terms[j])) for j in selected), default=0)
            value = relevance + 0.5 * coverage - 0.5 * redundancy
            if value > 0 and (best is None or value > best[0]):
                best = (value, candidate)
        if best is None:
            break
        selected = best[1]
        for field_index, field in enumerate(field_names):
            covered[field] = max(scores[i][field_index] for i in selected)

    if not selected:
        return {"status": "fallback", "reason": "no_complete_evidence_fits"}
    selected_spans = []
    for i in sorted(selected):
        best_field = max(range(len(field_names)), key=lambda j: scores[i][j])
        selected_spans.append({**spans[i], "matched_field": field_names[best_field]})
    return {"status": "selected", "method": "proposal-extractive-v1",
            "excerpt": excerpt(selected), "spans": selected_spans,
            "input_bytes": len(text.encode('utf-8')),
            "output_bytes": len(excerpt(selected).encode('utf-8'))}
