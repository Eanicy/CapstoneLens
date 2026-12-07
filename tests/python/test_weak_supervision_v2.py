from pathlib import Path
import sys
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "scripts"))
from training.weak_supervision_v2 import build_split, passage_quality


class WeakSupervisionV2Test(unittest.TestCase):
    def test_passage_quality_rejects_short_and_front_matter(self):
        base = {"ordinal": 2, "text": "method " * 90}
        self.assertIsNotNone(passage_quality(base))
        self.assertIsNone(passage_quality({"ordinal": 2, "text": "brief text"}))
        self.assertIsNone(passage_quality({"ordinal": 0, "text": ("author university method " * 90)}))

    def test_split_rows_keep_identity_positive_and_safe_different_topic_negative(self):
        records = [
            {"paper_id": "a", "split": "train", "primary_category": "cs.AI", "title": "graph learning", "abstract": "graph model " * 60},
            {"paper_id": "b", "split": "train", "primary_category": "cs.CL", "title": "translation", "abstract": "language token " * 60},
        ]
        passages = {row["paper_id"]: {"passage_id": row["paper_id"] + ":p1:c0", "text": "substantive evidence " * 90,
                                        "page_references": [{"page_number": 1}]} for row in records}
        rows, skipped = build_split(records, passages, "train", 42)
        self.assertFalse(skipped)
        self.assertEqual(len(rows), 4)
        for row in rows:
            self.assertEqual(row["split"], "train")
            self.assertEqual(row["anchor_paper_id"], row["positive_paper_id"])
            self.assertNotEqual(row["anchor_paper_id"], row["negative_paper_id"])
            self.assertLessEqual(row["negative_lexical_jaccard"], .25)


if __name__ == "__main__":
    unittest.main()
