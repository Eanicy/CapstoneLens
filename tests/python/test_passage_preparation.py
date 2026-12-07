from pathlib import Path
import sys
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "scripts"))
from training.passage_preparation import make_passages, vocabulary, vocabulary_report
from retrieval_models.tokenization import tokenize


class PassagePreparationTest(unittest.TestCase):
    def test_page_bounded_overlapping_passages_keep_offsets(self):
        record = {"paper_id": "p", "split": "train", "primary_category": "cs.AI"}
        pages = [{"page_number": 1, "clean_text": "one two three four five six seven", "document_char_start": 0,
                  "source_spans": [{"raw_start": 0, "raw_end": 33, "clean_start": 0, "clean_end": 33}]},
                 {"page_number": 2, "clean_text": "late page evidence survives", "document_char_start": 34,
                  "source_spans": [{"raw_start": 0, "raw_end": 27, "clean_start": 0, "clean_end": 27}]}]
        rows = make_passages(record, pages, length=4, overlap=2)
        self.assertEqual([row["text"] for row in rows], ["one two three four", "three four five six", "five six seven", "late page evidence survives"])
        self.assertEqual([row["page_references"][0]["page_number"] for row in rows], [1, 1, 1, 2])
        self.assertEqual(rows[-1]["page_references"][0]["document_char_start"], 34)

    def test_vocabulary_is_fit_on_train_only_and_reports_held_out_unknowns(self):
        passages = [{"split": "train", "primary_category": "cs.AI", "text": "train-only method"},
                    {"split": "test", "primary_category": "cs.CL", "text": "heldout/token !"}]
        vocab = vocabulary(passages, 10)
        self.assertIn("train-only", vocab)
        self.assertNotIn("heldout", vocab)
        records = [{"split": "train", "primary_category": "cs.AI", "title": "train-only method"},
                   {"split": "test", "primary_category": "cs.CL", "title": "heldout/token !"}]
        report = vocabulary_report(passages, vocab, records)
        self.assertEqual(report["unknown_token_rates_by_primary_category"]["cs.CL"]["unknown_rate"], 1)
        self.assertEqual(report["title_query_unknown_token_rates_by_split_and_primary_category"]["test:cs.CL"]["tokens"], len(tokenize("heldout/token !")))

    def test_passages_use_cnn_boundaries_and_preserve_unicode_offsets(self):
        record = {"paper_id": "p", "split": "train", "primary_category": "cs.AI"}
        text = "Graph-grounded VLM/LLM: α≤β!"
        page = {"page_number": 1, "clean_text": text, "document_char_start": 0,
                "source_spans": [{"raw_start": 0, "raw_end": len(text), "clean_start": 0, "clean_end": len(text)}]}
        row = make_passages(record, [page], length=20, overlap=0)[0]
        self.assertEqual(row["text"], text)
        self.assertEqual(row["token_count"], len(tokenize(text)))


if __name__ == "__main__":
    unittest.main()
