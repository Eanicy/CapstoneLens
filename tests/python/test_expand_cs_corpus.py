import io
import json
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from pypdf import PdfWriter

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "scripts"))
import expand_cs_corpus as corpus


def pdf_bytes(width):
    writer = PdfWriter()
    writer.add_blank_page(width=width, height=100)
    stream = io.BytesIO()
    writer.write(stream)
    return stream.getvalue()


def paper(ident, title, categories=None):
    return {"canonical_id": ident, "arxiv_id": ident + "v1", "title": title,
            "primary_category": "cs.AI", "categories": categories or ["cs.AI"]}


class ExpansionTests(unittest.TestCase):
    def test_normalization_and_subject_filter(self):
        self.assertEqual(corpus.title_key("A Paper: ＡＩ!"), corpus.title_key("a paper ai"))
        mixed = {"primary_category": "stat.ML", "categories": ["stat.ML", "cs.LG"]}
        self.assertTrue(corpus.is_cs(mixed))
        self.assertFalse(corpus.strictly_cs(mixed))
        self.assertFalse(corpus.is_cs({"categories": ["physics.optics"]}))

    def test_download_skips_duplicates_and_stops_exactly_at_target(self):
        with tempfile.TemporaryDirectory() as temporary:
            folder = Path(temporary)
            existing = folder / "2601.00001v1.pdf"
            existing.write_bytes(pdf_bytes(100))
            seed = paper("2601.00001", "Existing paper")
            seed["sha256"] = corpus.checksum(existing)
            (folder / "arxiv_metadata.json").write_text(json.dumps({seed["canonical_id"]: seed}))
            candidates = [seed, paper("2601.00002", "EXISTING: PAPER!"),
                          paper("2601.00003", "Mixed", ["cs.AI", "stat.ML"]),
                          paper("2601.00004", "Same bytes"),
                          paper("2601.00005", "New research"),
                          paper("2601.00006", "Must not download")]
            downloaded_urls = []

            def get_pdf(url):
                downloaded_urls.append(url)
                return pdf_bytes(100 if "00004" in url else 101)

            with patch.object(sys, "argv", ["expand", "--target", str(folder), "--total", "2"]), \
                 patch.object(corpus.Client, "papers", return_value=candidates), \
                 patch.object(corpus.Client, "get", side_effect=get_pdf):
                corpus.main()
            self.assertEqual(len(downloaded_urls), 2)
            self.assertEqual(len(list(folder.glob("*.pdf"))), 2)
            report = json.loads((folder / "uniqueness_audit.json").read_text())
            self.assertTrue(report["passed"])
            self.assertEqual(report["unique_checksums"], 2)
            state = json.loads((folder / "expansion_status.json").read_text())
            self.assertEqual(state["phase"], "complete")
            self.assertEqual(state["counters"]["checksum_duplicate_skips"], 1)
            # A different version of the same paper must fail the independent audit.
            (folder / "2601.00001v2.pdf").write_bytes(existing.read_bytes())
            manifest = json.loads((folder / "arxiv_metadata.json").read_text())
            duplicate_report = corpus.audit(folder, manifest)
            self.assertFalse(duplicate_report["passed"])
            self.assertIn("2601.00001", duplicate_report["duplicates"]["id"])


if __name__ == "__main__":
    unittest.main()
