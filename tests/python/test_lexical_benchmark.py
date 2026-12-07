import json
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path


class LexicalBenchmarkTest(unittest.TestCase):
    def write_jsonl(self, path, rows):
        path.write_text("".join(json.dumps(row)+"\n" for row in rows), encoding="utf-8")

    def test_runs_lexical_reference_without_pretrained_models(self):
        root = Path(__file__).resolve().parents[2]
        script = root / "scripts" / "training" / "benchmark.py"
        with tempfile.TemporaryDirectory() as temporary:
            folder = Path(temporary)
            data = folder / "data"; data.mkdir()
            self.write_jsonl(data / "records.jsonl", [
                {"paper_id": "related", "title": "Campus privacy navigation", "abstract": "Private navigation supports students on campus."},
                {"paper_id": "other", "title": "Agriculture sensors", "abstract": "Farm sensors monitor soil."},
            ])
            queries, judgments, output = folder / "queries.jsonl", folder / "judgments.jsonl", folder / "output"
            self.write_jsonl(queries, [{"query_id": "q1", "query_text": "private campus navigation"}])
            self.write_jsonl(judgments, [{"query_id": "q1", "paper_id": "related", "grade": 2, "reviewer": "reviewer-1", "review_status": "adjudicated"}])
            result = subprocess.run([sys.executable, str(script), "--data", str(data), "--queries", str(queries),
                                     "--judgments", str(judgments), "--output", str(output)], cwd=root,
                                    text=True, capture_output=True)
            self.assertEqual(0, result.returncode, result.stderr)
            summary = json.loads((output / "summary.json").read_text(encoding="utf-8"))
            self.assertFalse(summary["pretrained_models_used"])
            self.assertIn("A_lexical", summary["experiments"])
            rows = [json.loads(line) for line in (output / "rankings.jsonl").read_text(encoding="utf-8").splitlines()]
            self.assertEqual("related", rows[0]["order"][0])

    def test_rejects_unadjudicated_judgments(self):
        root = Path(__file__).resolve().parents[2]
        script = root / "scripts" / "training" / "benchmark.py"
        with tempfile.TemporaryDirectory() as temporary:
            folder = Path(temporary)
            data = folder / "data"; data.mkdir()
            self.write_jsonl(data / "records.jsonl", [{"paper_id": "p", "title": "Title", "abstract": "Abstract"}])
            queries, judgments = folder / "queries.jsonl", folder / "judgments.jsonl"
            self.write_jsonl(queries, [{"query_id": "q", "query_text": "title"}])
            self.write_jsonl(judgments, [{"query_id": "q", "paper_id": "p", "grade": 2, "review_status": "unjudged"}])
            result = subprocess.run([sys.executable, str(script), "--data", str(data), "--queries", str(queries),
                                     "--judgments", str(judgments), "--output", str(folder / "output")], cwd=root,
                                    text=True, capture_output=True)
            self.assertNotEqual(0, result.returncode)
            self.assertIn("human-reviewed and adjudicated", result.stderr)


if __name__ == "__main__":
    unittest.main()
