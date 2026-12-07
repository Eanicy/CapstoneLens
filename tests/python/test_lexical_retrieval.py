import json
import os
import subprocess
import sys
import unittest
import importlib.util
import re
from pathlib import Path


class LexicalRetrievalTest(unittest.TestCase):
    def test_active_retrieval_paths_do_not_import_or_load_pretrained_models(self):
        root = Path(__file__).resolve().parents[2]
        active_paths = [
            root / "scripts" / "similarity.py",
            root / "scripts" / "rerank_academic_research.py",
            root / "scripts" / "training" / "benchmark.py",
            root / "scripts" / "training" / "compare_cnn_v2.py",
        ]
        forbidden_import = re.compile(r"^\s*(?:from|import)\s+transformers\b", re.MULTILINE)
        forbidden_loader = re.compile(r"\.from_pretrained\s*\(")

        for path in active_paths:
            source = path.read_text(encoding="utf-8")
            self.assertIsNone(forbidden_import.search(source), path.name)
            self.assertIsNone(forbidden_loader.search(source), path.name)

    def test_tokenization_preserves_technical_identifiers_and_negation(self):
        script = Path(__file__).resolve().parents[2] / "scripts" / "rerank_academic_research.py"
        sys.path.insert(0, str(script.parent))
        specification = importlib.util.spec_from_file_location("lexical_reranker", script)
        reranker = importlib.util.module_from_spec(specification)
        specification.loader.exec_module(reranker)

        self.assertEqual(["c++", "c#", "node.js", "privacy-preserving", "not", "offline"],
                         reranker.terms("C++ C# Node.js privacy-preserving not offline"))

    def test_default_runner_uses_lexical_ranking_and_extracts_evidence(self):
        script = Path(__file__).resolve().parents[2] / "scripts" / "rerank_academic_research.py"
        request = {
            "proposal_text": "private campus navigation",
            "proposal_fields": {"title": "private campus navigation"},
            "compression_enabled": True,
            "sources": [
                {"source_id": "related", "title": "Campus navigation", "abstract_text": "A private campus navigation tool helps students."},
                {"source_id": "other", "title": "Agriculture sensors", "abstract_text": "Soil sensors monitor farms."},
            ],
        }
        environment = dict(os.environ)
        environment.pop("RETRIEVAL_ENCODER_BACKEND", None)
        environment.pop("RETRIEVAL_RERANKER_BACKEND", None)
        result = subprocess.run([sys.executable, str(script)], input=json.dumps(request), text=True,
                                capture_output=True, check=True, env=environment)
        rows = json.loads(result.stdout)
        self.assertEqual("related", rows[0]["source_id"])
        self.assertTrue(all(row["encoder_backend"] == "lexical" for row in rows))
        self.assertTrue(all(row["reranker_backend"] == "lexical" for row in rows))
        self.assertEqual("selected", rows[0]["compression"]["status"])

    def test_runner_uses_source_id_for_equal_lexical_scores(self):
        script = Path(__file__).resolve().parents[2] / "scripts" / "rerank_academic_research.py"
        request = {
            "proposal_text": "quasar lattice",
            "sources": [
                {"source_id": "source:z", "title": "Agriculture sensors", "abstract_text": "Soil monitoring."},
                {"source_id": "source:a", "title": "Library archives", "abstract_text": "Cataloguing records."},
            ],
        }
        result = subprocess.run([sys.executable, str(script)], input=json.dumps(request), text=True,
                                capture_output=True, check=True)

        self.assertEqual(["source:a", "source:z"], [row["source_id"] for row in json.loads(result.stdout)])


if __name__ == "__main__":
    unittest.main()
