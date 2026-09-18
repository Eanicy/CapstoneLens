import json
import os
import re
import sys
from pathlib import Path

from docx import Document
from pypdf import PdfReader
from transformers import AutoModelForCausalLM, AutoTokenizer

CRITERIA_KEYS = ("novelty", "beyond_crud", "duration", "team_capacity")


def read_document(path: str, limit: int = 3000) -> str:
    source = Path(path)
    if not source.exists():
        return ""
    if source.suffix.lower() == ".docx":
        text = "\n".join(paragraph.text for paragraph in Document(path).paragraphs)
    else:
        text = "\n".join((page.extract_text() or "") for page in PdfReader(path).pages[:6])
    return re.sub(r"\s+", " ", text).strip()[:limit]


def parse_json(value: str) -> dict:
    match = re.search(r"\{.*\}", value, re.DOTALL)
    if not match:
        raise ValueError("The local model did not return a JSON object.")
    result = json.loads(match.group(0))
    if not isinstance(result, dict):
        raise ValueError("The local model returned an invalid assessment.")

    criteria = result.get("criteria")
    if not isinstance(criteria, dict):
        raise ValueError("The local model did not return assessment criteria.")

    normalized_criteria = {}
    for key in CRITERIA_KEYS:
        criterion = criteria.get(key, {})
        evidence = criterion.get("evidence", []) if isinstance(criterion, dict) else []
        normalized_criteria[key] = {
            "evidence": [str(item).strip() for item in evidence if str(item).strip()]
            if isinstance(evidence, list)
            else []
        }

    normalized = {"criteria": normalized_criteria}
    for key in ("strengths", "risks", "recommendations"):
        values = result.get(key, [])
        normalized[key] = (
            [str(item).strip() for item in values if str(item).strip()]
            if isinstance(values, list)
            else []
        )

    return normalized


def main() -> None:
    request = json.load(sys.stdin)
    model_name = os.environ.get("ASSESSMENT_MODEL", "Qwen/Qwen2.5-0.5B-Instruct")
    tokenizer = AutoTokenizer.from_pretrained(model_name)
    model = AutoModelForCausalLM.from_pretrained(model_name)
    model.eval()

    proposal = request.get("proposal", {})
    team = request.get("team", [])
    documents = [read_document(path) for path in request.get("document_paths", [])[:3]]
    context = {
        "proposal": proposal,
        "team": team,
        "supporting_documents": [text for text in documents if text],
        "pitch_transcript": request.get("pitch_transcript", ""),
        "related_manuscripts": request.get("related_manuscripts", []),
    }
    prompt = """You are a cautious academic capstone screening assistant. Assess the proposal only using the supplied evidence. Return JSON only with this exact shape: {\"criteria\": {\"novelty\": {\"evidence\": [\"...\"]}, \"beyond_crud\": {\"evidence\": [\"...\"]}, \"duration\": {\"evidence\": [\"...\"]}, \"team_capacity\": {\"evidence\": [\"...\"]}}, \"strengths\": [\"...\"], \"risks\": [\"...\"], \"recommendations\": [\"...\"]}. Do not invent scores; the backend calculates scores. Keep each list concise and evidence-based."""
    messages = [{"role": "system", "content": prompt}, {"role": "user", "content": json.dumps(context, ensure_ascii=False)}]
    encoded = tokenizer.apply_chat_template(
        messages,
        add_generation_prompt=True,
        return_tensors="pt",
        return_dict=True,
    )
    generated = model.generate(**encoded, max_new_tokens=384, do_sample=False)
    prompt_length = encoded["input_ids"].shape[-1]
    response = tokenizer.decode(generated[0][prompt_length:], skip_special_tokens=True)
    print(json.dumps(parse_json(response), ensure_ascii=False))


if __name__ == "__main__":
    main()
