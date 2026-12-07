from pathlib import Path
import sys
import unittest

import torch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "scripts"))
from training.triplet_training import cosine_distance, diagnostic, triplet_loss


class TripletTrainingTest(unittest.TestCase):
    def test_triplet_loss_prefers_closer_positive(self):
        anchor = torch.tensor([[1., 0.]])
        positive = torch.tensor([[.9, .1]])
        negative = torch.tensor([[0., 1.]])
        self.assertEqual(float(triplet_loss(anchor, positive, negative, .2)), 0.0)
        self.assertLess(float(cosine_distance(anchor, positive)), float(cosine_distance(anchor, negative)))

    def test_synthetic_diagnostic_has_finite_gradients_and_overfits(self):
        report = diagnostic(seed=7, epochs=20)
        self.assertTrue(report["finite_loss_and_gradients"])
        self.assertTrue(report["known_example_overfit"])


if __name__ == "__main__":
    unittest.main()
