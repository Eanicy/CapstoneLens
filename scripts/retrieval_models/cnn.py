"""Word CNN encoder and vector-combination relevance classifier."""

import hashlib
import json
from pathlib import Path

import torch
from torch import nn
from torch.nn import functional as F

from .tokenization import TOKEN_RE, TOKENIZER_VERSION, tokenize, tokenizer_identity


def ids(text, vocab, length):
    values = [vocab.get(token, 1) for token in tokenize(text)[:length]]
    return values + [0] * (length - len(values))


class Encoder(nn.Module):
    def __init__(self, vocab_size, embedding_dim=128, channels=128, output_dim=192, dropout=0.2):
        super().__init__()
        self.embedding = nn.Embedding(vocab_size, embedding_dim, padding_idx=0)
        self.convs = nn.ModuleList(nn.Conv1d(embedding_dim, channels, width) for width in (3, 4, 5))
        self.dropout = nn.Dropout(dropout)
        self.projection = nn.Linear(channels * 3, output_dim)

    def forward(self, token_ids):
        embedded = self.embedding(token_ids).transpose(1, 2)
        valid = token_ids.ne(0).sum(dim=1)
        pooled = []
        for width, conv in zip((3, 4, 5), self.convs):
            # The negative infinity mask prevents padded windows from winning max pooling.
            activation = F.relu(conv(F.pad(embedded, (0, max(0, width - embedded.size(-1))))))
            positions = torch.arange(activation.size(-1), device=activation.device)[None, :]
            window_valid = positions < (valid - width + 1).clamp(min=1)[:, None]
            pooled.append(activation.masked_fill(~window_valid[:, None, :], float("-inf")).max(dim=-1).values)
        return F.normalize(self.projection(self.dropout(torch.cat(pooled, dim=1))), dim=1)


class Reranker(nn.Module):
    def __init__(self, encoder, output_dim=192, dropout=0.2):
        super().__init__()
        self.encoder = encoder
        self.classifier = nn.Sequential(nn.Linear(output_dim * 4, output_dim), nn.ReLU(), nn.Dropout(dropout), nn.Linear(output_dim, 1))

    def forward(self, query_ids, document_ids):
        query = self.encoder(query_ids)
        document = self.encoder(document_ids)
        return self.classifier(torch.cat((query, document, torch.abs(query - document), query * document), dim=1)).squeeze(-1)


def save_checkpoint(directory, model, vocab, config, metadata):
    directory = Path(directory)
    if directory.exists() and any(directory.iterdir()):
        raise FileExistsError(f"Checkpoint directory already contains files: {directory}")
    directory.mkdir(parents=True, exist_ok=True)
    torch.save(model.state_dict(), directory / "weights.pt")
    (directory / "vocab.json").write_text(json.dumps(vocab, ensure_ascii=False), encoding="utf-8")
    manifest = {"format": "capstonelens-cnn-v1", "kind": "reranker" if isinstance(model, Reranker) else "encoder", "config": config,
                "tokenizer": {"version": TOKENIZER_VERSION, "sha256": tokenizer_identity()}, "metadata": metadata}
    (directory / "manifest.json").write_text(json.dumps(manifest, indent=2), encoding="utf-8")


def load_checkpoint(directory, expected_kind):
    directory = Path(directory)
    manifest_path = directory / "manifest.json"
    if not manifest_path.is_file() or not (directory / "weights.pt").is_file() or not (directory / "vocab.json").is_file():
        raise FileNotFoundError(f"Incomplete CNN checkpoint: {directory}")
    manifest = json.loads(manifest_path.read_text(encoding="utf-8"))
    if manifest.get("format") != "capstonelens-cnn-v1" or manifest.get("kind") != expected_kind:
        raise ValueError(f"Incompatible CNN {expected_kind} checkpoint: {directory}")
    tokenizer = manifest.get("tokenizer")
    if tokenizer != {"version": TOKENIZER_VERSION, "sha256": tokenizer_identity()}:
        raise ValueError("CNN checkpoint tokenizer does not match the active tokenizer")
    vocab = json.loads((directory / "vocab.json").read_text(encoding="utf-8"))
    if vocab.get("<pad>") != 0 or vocab.get("<unk>") != 1:
        raise ValueError("CNN vocabulary lacks required padding and unknown IDs")
    config = manifest["config"]
    encoder = Encoder(len(vocab), config["embedding_dim"], config["channels"], config["output_dim"], config["dropout"])
    model = encoder if expected_kind == "encoder" else Reranker(encoder, config["output_dim"], config["dropout"])
    model.load_state_dict(torch.load(directory / "weights.pt", map_location="cpu", weights_only=True), strict=True)
    model.eval()
    return model, vocab, manifest


def checkpoint_identity(directory):
    digest = hashlib.sha256()
    for name in ("manifest.json", "vocab.json", "weights.pt"):
        with (Path(directory) / name).open("rb") as stream:
            for block in iter(lambda: stream.read(1024 * 1024), b""):
                digest.update(block)
    return digest.hexdigest()


def encode_texts(model, vocab, texts, length, batch_size=64):
    vectors = []
    with torch.no_grad():
        for start in range(0, len(texts), batch_size):
            batch = torch.tensor([ids(text, vocab, length) for text in texts[start:start + batch_size]])
            vectors.append(model(batch))
    return torch.cat(vectors) if vectors else torch.empty((0, model.projection.out_features))


def score_pairs(model, vocab, query, documents, query_length, document_length, batch_size=64):
    scores = []
    with torch.no_grad():
        for start in range(0, len(documents), batch_size):
            batch = documents[start:start + batch_size]
            q = torch.tensor([ids(query, vocab, query_length)] * len(batch))
            d = torch.tensor([ids(text, vocab, document_length) for text in batch])
            scores.extend(torch.sigmoid(model(q, d)).tolist())
    return scores
