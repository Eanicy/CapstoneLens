import json
import os
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace

import torch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "scripts"))
from retrieval_models.cnn import Encoder, Reranker, ids, load_checkpoint, save_checkpoint, tokenize
from training.pipeline import build_pairs, read_jsonl, write_jsonl


class CnnRetrievalTest(unittest.TestCase):
    def setUp(self):
        torch.manual_seed(2)
        self.vocab = {"<pad>": 0, "<unk>": 1, "research": 2, "proposal": 3}
        self.config = {"embedding_dim": 8, "channels": 4, "output_dim": 12, "dropout": 0.0, "query_length": 8, "document_length": 8}

    def test_padding_does_not_change_vector(self):
        encoder = Encoder(len(self.vocab), 8, 4, 12, 0.0).eval()
        with torch.no_grad():
            shorter = encoder(torch.tensor([[2, 3, 0, 0, 0]]))
            longer = encoder(torch.tensor([[2, 3, 0, 0, 0, 0, 0, 0]]))
        self.assertTrue(torch.allclose(shorter, longer, atol=1e-6))

    def test_checkpoints_are_typed_and_separate(self):
        with tempfile.TemporaryDirectory() as tmp:
            encoder = Encoder(len(self.vocab), 8, 4, 12, 0.0).eval()
            encoder_path = Path(tmp) / "encoder"
            reranker_path = Path(tmp) / "reranker"
            save_checkpoint(encoder_path, encoder, self.vocab, self.config, {})
            save_checkpoint(reranker_path, Reranker(encoder, 12, 0.0), self.vocab, self.config, {})
            loaded, vocab, manifest = load_checkpoint(encoder_path, "encoder")
            self.assertEqual(manifest["kind"], "encoder")
            self.assertEqual(vocab, self.vocab)
            self.assertTrue(torch.allclose(encoder(torch.tensor([[2, 3, 0, 0, 0]])), loaded(torch.tensor([[2, 3, 0, 0, 0]]))))
            with self.assertRaises(ValueError):
                load_checkpoint(reranker_path, "encoder")
            with self.assertRaises(FileExistsError):
                save_checkpoint(encoder_path, encoder, self.vocab, self.config, {})

    def test_unknown_tokens_use_unknown_id(self):
        self.assertEqual(ids("Unknown proposal", self.vocab, 4), [1, 3, 0, 0])

    def test_technical_terms_and_unicode_are_tokenized_deliberately(self):
        self.assertEqual(tokenize("Graph-Grounded VLM/LLM α≤β!"), ["graph-grounded", "vlm/llm", "α", "≤", "β", "!"])
        self.assertEqual(ids("", self.vocab, 3), [0, 0, 0])

    def test_weak_pairs_stay_within_paper_split_and_hard_negatives_need_review(self):
        with tempfile.TemporaryDirectory() as tmp:
            data = Path(tmp)
            records = [{"paper_id": f"p{n}", "title": f"Topic {n}", "abstract": f"This study considers research topic {n} with distinct methods.", "categories": [f"cs.{n}"]} for n in range(6)]
            splits = [{"paper_id": f"p{n}", "split": "train" if n < 2 else "validation" if n < 4 else "test"} for n in range(6)]
            write_jsonl(data / "records.jsonl", records)
            write_jsonl(data / "splits.jsonl", splits)
            build_pairs(SimpleNamespace(data=str(data), seed=42))
            lookup = {row["paper_id"]: row["split"] for row in splits}
            for row in read_jsonl(data / "pairs.jsonl"):
                self.assertEqual(row["split"], lookup[row["candidate_paper_id"]])
                self.assertEqual(row["split"], lookup[row["query_source_paper_id"]])
                self.assertEqual(row["query_text"], next(p["title"] for p in records if p["paper_id"] == row["query_source_paper_id"]))
                if row["label_origin"] == "similar_topic_candidate_negative":
                    self.assertEqual(row["review_status"], "needs_review")

    def test_cnn_runtime_preserves_source_ids_and_reports_backends(self):
        with tempfile.TemporaryDirectory() as tmp:
            encoder = Encoder(len(self.vocab), 8, 4, 12, 0.0).eval()
            encoder_path = Path(tmp) / "encoder"
            reranker_path = Path(tmp) / "reranker"
            save_checkpoint(encoder_path, encoder, self.vocab, self.config, {})
            save_checkpoint(reranker_path, Reranker(encoder, 12, 0.0), self.vocab, self.config, {})
            env = dict(os.environ, RETRIEVAL_ENCODER_BACKEND="cnn", RETRIEVAL_RERANKER_BACKEND="cnn", CNN_ENCODER_CHECKPOINT=str(encoder_path), CNN_RERANKER_CHECKPOINT=str(reranker_path))
            request = {"proposal_text": "research proposal", "sources": [{"source_id": "local:1", "title": "Research"}, {"source_id": "openalex:W2", "title": "Proposal"}], "rerank_limit": 1}
            script = Path(__file__).resolve().parents[2] / "scripts" / "rerank_academic_research.py"
            process = subprocess.run([sys.executable, str(script)], input=json.dumps(request), text=True, capture_output=True, env=env)
            self.assertEqual(process.returncode, 0, process.stderr)
            result = json.loads(process.stdout)
            self.assertEqual({row["source_id"] for row in result}, {"local:1", "openalex:W2"})
            self.assertEqual(sum(row["reranked"] for row in result), 1)
            self.assertTrue(all(row["encoder_backend"] == "cnn" and row["reranker_backend"] == "cnn" for row in result))
            env["RETRIEVAL_RERANKER_BACKEND"] = "none"
            process = subprocess.run([sys.executable, str(script)], input=json.dumps(request), text=True, capture_output=True, env=env)
            self.assertEqual(process.returncode, 0, process.stderr)
            result = json.loads(process.stdout)
            self.assertEqual({row["source_id"] for row in result}, {"local:1", "openalex:W2"})
            self.assertTrue(all(not row["reranked"] for row in result))


if __name__ == "__main__":
    unittest.main()
