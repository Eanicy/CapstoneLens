from pathlib import Path
import sys
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "scripts"))
from training.weak_triplets import build_rows


class WeakTripletsTest(unittest.TestCase):
    def test_uses_only_same_split_and_marks_weak_labels(self):
        weak = [{"candidate_paper_id": "a", "query_text": "anchor", "split": "train"}]
        reviews = [{"anchor_paper_id": "a", "candidate_paper_id": "b", "split": "train"}]
        passages = {"a": {"passage_id": "a:p1", "text": "positive"}, "b": {"passage_id": "b:p1", "text": "negative"}}
        rows = build_rows(weak, reviews, passages)
        self.assertEqual(rows[0]["label_quality"], "weak_unreviewed")
        self.assertEqual(rows[0]["negative_paper_id"], "b")


if __name__ == "__main__":
    unittest.main()
