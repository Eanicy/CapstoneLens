import json
from pathlib import Path
import sys
import tempfile
from types import SimpleNamespace
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "scripts"))
from training import manuscript_corpus as corpus
from training.verify_manuscript_corpus import verify


class ManuscriptCorpusTest(unittest.TestCase):
    def record(self, index, group=None):
        return {"paper_id": str(index), "group_id": group or str(index), "eligible": True,
                "primary_category": "cs.AI" if index % 2 else "cs.CL", "exclusion_reasons": []}

    def fixture(self, folder):
        pdf = folder / "1234.56789v1.pdf"
        pdf.write_bytes(b"%PDF- test")
        row = {"title": "Paper", "abstract": "Abstract", "categories": ["cs.AI"], "sha256": corpus.digest(pdf)}
        corpus.write_json(folder / "arxiv_metadata.json", {"1234.56789": row})
        audit = folder / "uniqueness_audit.json"
        corpus.write_json(audit, {"passed": True, "papers": [{"file": pdf.name, "canonical_id": "1234.56789", "sha256": row["sha256"]}]})
        return pdf, audit

    def test_changed_pdf_and_membership_fail_closed(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp)
            pdf, audit = self.fixture(folder)
            self.assertEqual(len(corpus.verify_inputs(folder, audit, 1)), 1)
            pdf.write_bytes(b"modified")
            with self.assertRaisesRegex(ValueError, "Checksum mismatch"):
                corpus.verify_inputs(folder, audit, 1)
            with self.assertRaisesRegex(ValueError, "membership"):
                corpus.verify_inputs(folder, audit, 2)

    def test_deterministic_topic_splits_and_group_leakage(self):
        records = [self.record(i) for i in range(100)]
        for row in records[:2]:
            row["group_id"] = "family"
        first, targets = corpus.assign_splits(records, 42)
        second, _ = corpus.assign_splits(list(reversed(records)), 42)
        self.assertEqual({r["paper_id"]: r["split"] for r in first}, {r["paper_id"]: r["split"] for r in second})
        self.assertEqual(len({r["split"] for r in first[:2]}), 1)
        self.assertEqual(dict(corpus.collections.Counter(r["split"] for r in first)), targets)

    def test_excluded_paper_never_enters_training(self):
        row = self.record(1)
        row.update(eligible=False, exclusion_reasons=["near_duplicate_review_pending"])
        splits, _ = corpus.assign_splits([row], 42)
        self.assertEqual(splits[0]["split"], "excluded")

    def test_page_offsets_negation_symbols_and_reference_audit(self):
        raw = ["Header\nWe do not erase α ≤ β.\n1", "Header\nReferences\nA citation\n2", "Header\nAppendix A\nLate evidence ≠ zero\n3", ""]
        pages = corpus.prepare_pages("paper", raw)
        self.assertIn("not erase α ≤ β", pages[0]["clean_text"])
        self.assertNotIn("Header", pages[0]["clean_text"])
        self.assertEqual(pages[1]["clean_text"], "")
        self.assertIn("Late evidence ≠ zero", pages[2]["clean_text"])
        self.assertEqual(pages[3]["status"], "empty_or_image_only")
        for page in pages:
            for span in page["source_spans"]:
                self.assertEqual(corpus.normalize(page["raw_text"][span["raw_start"]:span["raw_end"]]),
                                 page["clean_text"][span["clean_start"]:span["clean_end"]])

    def test_incomplete_boundaries_fail_instead_of_fabricating_pages(self):
        with patch.object(corpus, "run_tool", side_effect=[("Pages: 2\n", ""), ("only one page\f", "")]):
            with self.assertRaisesRegex(ValueError, "Page boundary mismatch"):
                corpus.extract(Path("fake.pdf"), Path("bin"), 1)

    def test_lettered_appendix_survives_reference_cleanup(self):
        for heading in ("A\nRubric Types", "A.1\nDetailed Methods", "B Additional Results"):
            pages = corpus.prepare_pages("paper", ["Body\nReferences\nSome reference", heading + "\nLate evidence must survive"])
            self.assertIn("Late evidence must survive", pages[1]["clean_text"])

    def test_no_overwriting_existing_output(self):
        with tempfile.TemporaryDirectory() as tmp:
            args = SimpleNamespace(corpus=tmp, output=tmp, poppler_bin=tmp, audit=None)
            with self.assertRaises(FileExistsError):
                corpus.prepare(args)

    def test_normalized_exact_and_high_overlap_candidates(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp)
            (folder / "pages").mkdir()
            shared = " ".join(f"token{i}" for i in range(700))
            texts = {"a": shared, "b": shared, "c": shared + " extra material here at the end"}
            rows = []
            for paper, text in texts.items():
                corpus.write_jsonl(folder / "pages" / f"{paper}.jsonl", [{"clean_text": text}])
                rows.append({"paper_id": paper, "normalized_text_sha256": corpus.hashlib.sha256(text.encode()).hexdigest(),
                             "duplicate_sketch": corpus.heapq.nsmallest(256, corpus.shingles(text))})
            report = corpus.duplicate_report(rows, folder)
            self.assertEqual(report["normalized_text_exact_groups"], [["a", "b"]])
            self.assertEqual(len(report["near_duplicate_candidates"]), 2)

    def test_freeze_hashes_and_extraction_warning_retention_end_to_end(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp)
            self.fixture(folder)
            binary = folder / ("pdftotext.exe" if corpus.os.name == "nt" else "pdftotext")
            binary.write_bytes(b"mock extractor")
            output = folder / "freeze"
            args = SimpleNamespace(corpus=folder, output=output, poppler_bin=folder, audit=None,
                                   expected_count=1, timeout=2, seed=42)
            with patch.object(corpus, "run_tool", return_value=("", "test version")), patch.object(corpus, "extract", return_value=(["Valid body text", ""], "font warning")):
                corpus.prepare(args)
            self.assertTrue((output / "COMPLETE.json").is_file())
            hashes = json.loads((output / "data_hashes.json").read_text())
            self.assertTrue(all(corpus.digest(output / name) == value for name, value in hashes.items()))
            rows = corpus.read_jsonl(output / "corpus_manifest.jsonl")
            self.assertEqual(rows[0]["extraction_status"], "partial")
            self.assertIn(corpus.read_jsonl(output / "splits.jsonl")[0]["split"], {"train", "validation", "test"})
            self.assertEqual(rows[0]["extraction_warning"], "font warning")
            report = json.loads((output / "coverage_report.json").read_text())
            self.assertEqual(report["nonempty_page_count"], 1)
            self.assertEqual(report["empty_page_count"], 1)
            self.assertEqual(verify(output)["status"], "passed")
            args.output = folder / "rebuilt"
            args.extraction_cache = output
            with patch.object(corpus, "run_tool", return_value=("", "test version")), patch.object(corpus, "extract", side_effect=AssertionError("Should reuse verified pages")):
                corpus.prepare(args)
            self.assertEqual(verify(args.output)["status"], "passed")
            (output / "splits.jsonl").write_text("tampered", encoding="utf-8")
            with self.assertRaisesRegex(ValueError, "Artifact changed"):
                verify(output)


if __name__ == "__main__":
    unittest.main()
