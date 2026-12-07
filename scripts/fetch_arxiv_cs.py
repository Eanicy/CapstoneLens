"""Fetch recent, exclusively Computer Science arXiv papers without duplicates."""

import argparse
import datetime as dt
import hashlib
import json
import re
import sqlite3
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
import xml.etree.ElementTree as ET
from pathlib import Path


API = "https://export.arxiv.org/api/query"
ATOM = "http://www.w3.org/2005/Atom"
ARXIV = "http://arxiv.org/schemas/atom"
USER_AGENT = "CapstoneLensComputerScienceCorpus/1.0"
MIN_INTERVAL_SECONDS = 3.1


def canonical_id(value):
    return re.sub(r"v\d+$", "", value.strip(), flags=re.IGNORECASE)


def request_bytes(url):
    request = urllib.request.Request(url, headers={"User-Agent": USER_AGENT})
    with urllib.request.urlopen(request, timeout=45) as response:
        if response.status != 200:
            raise RuntimeError(f"HTTP {response.status} for {url}")
        return response.read()


class RateLimitedClient:
    def __init__(self):
        self.last_request = 0.0

    def get(self, url):
        delay = MIN_INTERVAL_SECONDS - (time.monotonic() - self.last_request)
        if delay > 0:
            time.sleep(delay)
        data = request_bytes(url)
        self.last_request = time.monotonic()
        return data


def published_date(value):
    return dt.date.fromisoformat(value[:10])


def parse_entry(entry):
    abs_url = entry.findtext(f"{{{ATOM}}}id", "").strip()
    arxiv_id = abs_url.rsplit("/", 1)[-1]
    primary = entry.find(f"{{{ARXIV}}}primary_category")
    categories = sorted({node.attrib.get("term", "") for node in entry.findall(f"{{{ATOM}}}category")})
    authors = [node.findtext(f"{{{ATOM}}}name", "").strip() for node in entry.findall(f"{{{ATOM}}}author")]
    title = re.sub(r"\s+", " ", entry.findtext(f"{{{ATOM}}}title", "")).strip()
    abstract = re.sub(r"\s+", " ", entry.findtext(f"{{{ATOM}}}summary", "")).strip()
    published = entry.findtext(f"{{{ATOM}}}published", "")
    return {
        "arxiv_id": arxiv_id,
        "canonical_id": canonical_id(arxiv_id),
        "primary_category": primary.attrib.get("term", "") if primary is not None else "",
        "categories": categories,
        "authors": authors,
        "title": title,
        "abstract": abstract,
        "published_year": published_date(published).year,
        "published": published,
        "abs_url": abs_url,
    }


def database_ids(db_path):
    if not db_path.is_file():
        return set(), set()
    uri = db_path.resolve().as_uri() + "?mode=ro"
    with sqlite3.connect(uri, uri=True) as connection:
        tables = {row[0] for row in connection.execute("SELECT name FROM sqlite_master WHERE type='table'")}
        if "manuscripts" not in tables:
            return set(), set()
        rows = connection.execute("SELECT arxiv_id, checksum FROM manuscripts").fetchall()
    return (
        {canonical_id(row[0]) for row in rows if row[0]},
        {row[1] for row in rows if row[1]},
    )


def folder_ids(folder):
    files, checksums = {}, {}
    for path in folder.glob("*.pdf"):
        paper_id = canonical_id(path.stem)
        digest = hashlib.sha256()
        with path.open("rb") as stream:
            for chunk in iter(lambda: stream.read(1024 * 1024), b""):
                digest.update(chunk)
        checksum = digest.hexdigest()
        files[paper_id] = (path, checksum)
        checksums.setdefault(checksum, paper_id)
    return files, checksums


def computer_science_only(paper):
    return paper["primary_category"].startswith("cs.") and bool(paper["categories"]) and all(
        category.startswith("cs.") for category in paper["categories"]
    )


def download_paper(client, paper, folder):
    filename = folder / f"{paper['arxiv_id']}.pdf"
    temporary = filename.with_suffix(".pdf.part")
    pdf_url = f"https://arxiv.org/pdf/{paper['arxiv_id']}"
    try:
        data = client.get(pdf_url)
        if not data.startswith(b"%PDF-"):
            raise RuntimeError(f"ArXiv response was not a PDF for {paper['arxiv_id']}")
        digest = hashlib.sha256(data).hexdigest()
        temporary.write_bytes(data)
        temporary.replace(filename)
        return digest
    finally:
        if temporary.exists():
            temporary.unlink()


def save_manifest(path, manifest):
    temporary = path.with_suffix(".json.part")
    temporary.write_text(json.dumps(manifest, ensure_ascii=False, indent=2), encoding="utf-8")
    temporary.replace(path)


def main():
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--target", type=Path, required=True)
    parser.add_argument("--database", type=Path, required=True)
    parser.add_argument("--limit", type=int, default=50)
    parser.add_argument("--after", type=dt.date.fromisoformat, default=dt.date(2026, 9, 1))
    parser.add_argument("--scan", type=int, default=300)
    args = parser.parse_args()
    if args.limit < 1 or args.limit > 500:
        parser.error("--limit must be between 1 and 500")
    if not args.target.is_dir():
        parser.error(f"target folder does not exist: {args.target}")

    database_arxiv_ids, database_checksums = database_ids(args.database)
    local_files, local_checksums = folder_ids(args.target)
    known_ids = database_arxiv_ids | set(local_files)
    print(f"Existing folder/database arXiv IDs: {len(known_ids)}", flush=True)

    params = urllib.parse.urlencode({
        "search_query": "cat:cs.*",
        "start": 0,
        "max_results": args.scan,
        "sortBy": "submittedDate",
        "sortOrder": "descending",
    })
    client = RateLimitedClient()
    feed = ET.fromstring(client.get(f"{API}?{params}"))
    entries = [parse_entry(entry) for entry in feed.findall(f"{{{ATOM}}}entry")]
    candidates = [paper for paper in entries
                  if published_date(paper["published"]) >= args.after
                  and computer_science_only(paper)
                  and paper["canonical_id"] not in database_arxiv_ids]
    unique_candidates, candidate_ids = [], set()
    for paper in candidates:
        if paper["canonical_id"] not in candidate_ids:
            unique_candidates.append(paper)
            candidate_ids.add(paper["canonical_id"])
    candidates = unique_candidates[:args.limit]
    print(f"Computer Science only, new candidates since {args.after}: {len(candidates)}", flush=True)
    if not candidates:
        print("No eligible new papers found; nothing to import.")
        return 0

    manifest_path = args.target / "arxiv_metadata.json"
    manifest = json.loads(manifest_path.read_text(encoding="utf-8")) if manifest_path.exists() else {}
    manifest = manifest if isinstance(manifest, dict) else {}
    downloaded, duplicates, failures = 0, 0, 0
    for index, paper in enumerate(candidates, 1):
        existing = local_files.get(paper["canonical_id"])
        if existing:
            pdf_path, digest = existing
            with pdf_path.open("rb") as pdf:
                if not pdf.read(5).startswith(b"%PDF-"):
                    failures += 1
                    print(f"[{index}/{len(candidates)}] FAILED {paper['arxiv_id']}: existing file is not a PDF", flush=True)
                    continue
        else:
            try:
                digest = download_paper(client, paper, args.target)
                pdf_path = args.target / f"{paper['arxiv_id']}.pdf"
            except (OSError, urllib.error.URLError, TimeoutError, RuntimeError) as error:
                failures += 1
                print(f"[{index}/{len(candidates)}] FAILED {paper['arxiv_id']}: {error}", flush=True)
                continue
        duplicate_id = digest in database_checksums or (digest in local_checksums and local_checksums[digest] != paper["canonical_id"])
        if duplicate_id:
            if not existing:
                pdf_path.unlink(missing_ok=True)
            duplicates += 1
            continue
        paper["sha256"] = digest
        manifest[paper["canonical_id"]] = paper
        local_files[paper["canonical_id"]] = (pdf_path, digest)
        local_checksums[digest] = paper["canonical_id"]
        downloaded += 1
        save_manifest(manifest_path, manifest)
        print(f"[{index}/{len(candidates)}] {paper['arxiv_id']} ({paper['primary_category']}) {paper['title']}", flush=True)
    print(f"Downloaded {downloaded}; checksum duplicates {duplicates}; failures {failures}.", flush=True)
    return 0 if downloaded else (1 if failures else 0)


if __name__ == "__main__":
    sys.exit(main())
