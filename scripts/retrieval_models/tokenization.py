"""The versioned tokenization contract for the from-scratch CNN experiment.

This deliberately is not a pretrained tokenizer.  All CNN-facing text must
pass through this module so passage boundaries, vocabulary IDs, diagnostics,
training, and retrieval agree exactly.
"""

import hashlib
import re


TOKENIZER_VERSION = "capstonelens-cnn-regex-v2"
TOKEN_PATTERN = r"[\w]+(?:[-./][\w]+)*|[^\w\s]"
TOKEN_RE = re.compile(TOKEN_PATTERN, re.UNICODE)


def token_matches(text):
    """Return source-offset-preserving matches using the CNN token boundaries."""
    return list(TOKEN_RE.finditer(str(text or "")))


def tokenize(text):
    """Return canonical CNN tokens; casefolding is part of the contract."""
    return [match.group().casefold() for match in token_matches(text)]


def tokenizer_identity():
    return hashlib.sha256(f"{TOKENIZER_VERSION}\0{TOKEN_PATTERN}".encode("utf-8")).hexdigest()


def tokenizer_manifest():
    return {"version": TOKENIZER_VERSION, "pattern": TOKEN_PATTERN, "sha256": tokenizer_identity()}
