from pathlib import Path
import sys
import tempfile
import unittest

import torch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "scripts"))
from training.prototype_inference import require_weak_opt_in
from training.compact_index_v2 import require_weak_opt_in as require_v2_weak_opt_in


class PrototypeInferenceTest(unittest.TestCase):
    def test_weak_checkpoint_requires_explicit_opt_in(self):
        manifest = {"metadata": {"label_quality": "weak_unreviewed"}}
        with self.assertRaisesRegex(ValueError, "allow-weak-prototype"):
            require_weak_opt_in(manifest, False)
        require_weak_opt_in(manifest, True)

    def test_v2_weak_checkpoint_requires_explicit_opt_in(self):
        manifest = {"metadata": {"weak_labels_only": True}}
        with self.assertRaisesRegex(ValueError, "allow-weak-prototype"):
            require_v2_weak_opt_in(manifest, False)
        require_v2_weak_opt_in(manifest, True)


if __name__ == "__main__": unittest.main()
