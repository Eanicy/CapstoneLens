import importlib.util
import json
import os
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from docx import Document


ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / "scripts" / "similarity.py"
LEGACY_LEXICAL_ENV = {**os.environ, "SIMILARITY_BACKEND": "lexical"}


def load_similarity_module():
    specification = importlib.util.spec_from_file_location("lexical_similarity", SCRIPT)
    module = importlib.util.module_from_spec(specification)
    specification.loader.exec_module(module)
    return module


class LexicalSimilarityTest(unittest.TestCase):
    def test_pdf_extraction_includes_late_pages_by_default(self):
        similarity = load_similarity_module()

        class Page:
            def __init__(self, text):
                self.text = text

            def extract_text(self):
                return self.text

        class Reader:
            pages = [Page("Early page."), Page("Second page."), Page("Third page."),
                     Page("Fourth page."), Page("Fifth page."), Page("Sixth page."),
                     Page("Late-page distinctive retrieval evidence.")]

        with patch.object(similarity, "PdfReader", return_value=Reader()):
            chunks = similarity.extract_page_chunks("reference.pdf")

        self.assertEqual("Page 7", chunks[-1]["page"])
        self.assertIn("Late-page distinctive retrieval evidence", chunks[-1]["text"])

    def test_similarity_uses_text_after_the_old_character_window(self):
        with tempfile.TemporaryDirectory() as temporary:
            folder = Path(temporary)
            target, reference = folder / "target.docx", folder / "reference.docx"
            target_filler = "targetonlyalpha targetonlybeta targetonlygamma. " * 250
            reference_filler = "referenceonlydelta referenceonlyepsilon referenceonlyzeta. " * 250
            distinctive = "Late evidence establishes a quasar lattice for campus wayfinding privacy."
            for path, filler in ((target, target_filler), (reference, reference_filler)):
                document = Document()
                document.add_paragraph(filler)
                document.add_paragraph(distinctive)
                document.save(path)

            request = {
                "document_path": str(target),
                "proposal": {},
                "manuscripts": [{
                    "slug": "late-evidence",
                    "title": "Unrelated title",
                    "file_path": str(reference),
                }],
            }
            result = subprocess.run([sys.executable, str(SCRIPT)], input=json.dumps(request), text=True,
                                    capture_output=True, cwd=ROOT, env=LEGACY_LEXICAL_ENV)

        self.assertEqual(0, result.returncode, result.stderr)
        report = json.loads(result.stdout)
        self.assertEqual(1, report["papers_analyzed"])
        self.assertEqual("late-evidence", report["matches"][0]["slug"])
        self.assertGreater(report["matches"][0]["lexical_relevance"], 0)
        self.assertIn("quasar lattice", report["matches"][0]["reference_excerpt"].lower())
        self.assertEqual({"retrieval": "lexical", "passage_reranker": "lexical"}, report["score_components"]["backend"])

    def test_missing_reference_is_counted_as_skipped_without_hiding_readable_matches(self):
        with tempfile.TemporaryDirectory() as temporary:
            folder = Path(temporary)
            target, reference = folder / "target.docx", folder / "reference.docx"
            for path in (target, reference):
                document = Document()
                document.add_paragraph("Campus navigation protects student privacy.")
                document.save(path)

            request = {
                "document_path": str(target),
                "proposal": {},
                "manuscripts": [
                    {"slug": "readable", "title": "Campus navigation", "file_path": str(reference)},
                    {"slug": "missing", "title": "Missing record", "file_path": str(folder / "missing.docx")},
                ],
            }
            result = subprocess.run([sys.executable, str(SCRIPT)], input=json.dumps(request), text=True,
                                    capture_output=True, cwd=ROOT, env=LEGACY_LEXICAL_ENV)

        self.assertEqual(0, result.returncode, result.stderr)
        report = json.loads(result.stdout)
        self.assertEqual(1, report["papers_analyzed"])
        self.assertEqual(1, report["manuscripts_skipped"])
        self.assertEqual("readable", report["matches"][0]["slug"])

    def test_zero_overlap_references_are_not_reported_as_matches(self):
        with tempfile.TemporaryDirectory() as temporary:
            folder = Path(temporary)
            target, reference = folder / "target.docx", folder / "reference.docx"
            for path, text in ((target, "Quasar lattice navigation for observatory privacy."),
                               (reference, "Agriculture soil sensors measure crop moisture.")):
                document = Document()
                document.add_paragraph(text)
                document.save(path)

            request = {
                "document_path": str(target),
                "proposal": {},
                "manuscripts": [{"slug": "unrelated", "title": "Agriculture study", "file_path": str(reference)}],
            }
            result = subprocess.run([sys.executable, str(SCRIPT)], input=json.dumps(request), text=True,
                                    capture_output=True, cwd=ROOT, env=LEGACY_LEXICAL_ENV)

        self.assertEqual(0, result.returncode, result.stderr)
        report = json.loads(result.stdout)
        self.assertEqual(1, report["papers_analyzed"])
        self.assertEqual([], report["matches"])
        self.assertEqual([], report["other_matches"])


if __name__ == "__main__":
    unittest.main()
