"""Resume an arXiv CS-only PDF corpus expansion, with an auditable exact target."""

import argparse
import collections
import datetime as dt
import hashlib
import io
import json
import os
import re
import subprocess
import sys
import time
import unicodedata
import urllib.error
import urllib.parse
import xml.etree.ElementTree as ET
from pathlib import Path

from pypdf import PdfReader
from pypdf.errors import PdfReadError
from fetch_arxiv_cs import API, ATOM, ARXIV, canonical_id, parse_entry, save_manifest, request_bytes


def title_key(value):
    return re.sub(r"[\W_]+", "", unicodedata.normalize("NFKC", value).casefold())


def is_cs(paper):
    # Existing papers are CS-related when officially classified in a CS category.
    return any(category.startswith("cs.") for category in paper.get("categories", []))


def strictly_cs(paper):
    return paper.get("primary_category", "").startswith("cs.") and bool(paper.get("categories")) and all(
        category.startswith("cs.") for category in paper["categories"]
    )


class Client:
    def __init__(self):
        self.last = 0.0

    def get(self, url):
        for attempt in range(5):
            time.sleep(max(0, 3.2 - (time.monotonic() - self.last)))
            try:
                return request_bytes(url)
            except (urllib.error.URLError, TimeoutError, OSError) as exc:
                if isinstance(exc, urllib.error.HTTPError) and exc.code not in (429, 500, 502, 503, 504):
                    raise
                if attempt == 4:
                    raise
                delay = min(300, 15 * 2 ** attempt)
                if isinstance(exc, urllib.error.HTTPError):
                    retry_after = exc.headers.get("Retry-After", "")
                    if retry_after.isdigit():
                        delay = max(delay, int(retry_after))
                print(f"Retry {attempt + 1}/4 after {delay}s: {exc}", flush=True)
                time.sleep(delay)
            finally:
                self.last = time.monotonic()

    def papers(self, **params):
        root = ET.fromstring(self.get(API + "?" + urllib.parse.urlencode(params)))
        result = []
        for entry in root.findall(f"{{{ATOM}}}entry"):
            paper = parse_entry(entry)
            paper["doi"] = entry.findtext(f"{{{ARXIV}}}doi", "").strip().lower()
            result.append(paper)
        return result


def checksum(path):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def audit(folder, manifest):
    groups = {key: collections.defaultdict(list) for key in ("id", "sha256", "title", "doi")}
    issues, rows = [], []
    for path in sorted(folder.glob("*.pdf")):
        ident = canonical_id(path.stem)
        meta = manifest.get(ident, {})
        digest = checksum(path)
        groups["id"][ident].append(path.name)
        groups["sha256"][digest].append(path.name)
        for key, value in (("title", title_key(meta.get("title", ""))), ("doi", meta.get("doi", ""))):
            if value:
                groups[key][value].append(path.name)
        with path.open("rb") as stream:
            valid_header = stream.read(5) == b"%PDF-"
        if not valid_header or not is_cs(meta) or not meta.get("title"):
            issues.append({"file": path.name, "reason": "invalid PDF header or missing CS classification/title"})
        if meta.get("sha256") != digest:
            issues.append({"file": path.name, "reason": "metadata checksum mismatch"})
        rows.append({"file": path.name, "canonical_id": ident, "sha256": digest,
                     "primary_category": meta.get("primary_category"), "title": meta.get("title")})
    duplicates = {key: {value: paths for value, paths in group.items() if len(paths) > 1}
                  for key, group in groups.items()}
    return {"pdf_count": len(rows), "unique_ids": len(groups["id"]),
            "unique_checksums": len(groups["sha256"]), "duplicates": duplicates,
            "issues": issues, "papers": rows,
            "categories": dict(collections.Counter(row["primary_category"] for row in rows)),
            "cs_related_count": sum(is_cs(manifest.get(row["canonical_id"], {})) for row in rows),
            "exclusively_cs_count": sum(strictly_cs(manifest.get(row["canonical_id"], {})) for row in rows),
            "passed": not issues and not any(duplicates.values())}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--target", required=True, type=Path)
    parser.add_argument("--total", default=3000, type=int)
    parser.add_argument("--audit-only", action="store_true")
    parser.add_argument("--background", action="store_true", help="Launch a hidden worker with durable logs")
    args = parser.parse_args()
    folder = args.target.resolve()
    if not folder.is_dir() or args.total < 1:
        parser.error("Existing target directory and positive total required")
    if args.background:
        command = [sys.executable, "-u", str(Path(__file__).resolve()), "--target", str(folder), "--total", str(args.total)]
        log_path = folder / "expansion_download.log"
        with log_path.open("ab") as log:
            child = subprocess.Popen(command, stdin=subprocess.DEVNULL, stdout=log, stderr=subprocess.STDOUT,
                                     close_fds=True, creationflags=subprocess.CREATE_NO_WINDOW if os.name == "nt" else 0)
        (folder / "expansion_worker.pid").write_text(str(child.pid), encoding="ascii")
        print(f"Background worker PID {child.pid}; log: {log_path}", flush=True)
        return
    # Hold a process-lifetime lock so resumptions cannot race or overshoot the target.
    lock = (folder / "expansion.lock").open("a+b")
    lock.seek(0)
    if os.name == "nt":
        import msvcrt
        try:
            msvcrt.locking(lock.fileno(), msvcrt.LK_NBLCK, 1)
        except OSError:
            lock.close()
            raise RuntimeError("Another corpus expansion or audit is already running")
    try:
        return expand(args, folder)
    except Exception as exc:
        state_path = folder / "expansion_status.json"
        state = json.loads(state_path.read_text(encoding="utf-8")) if state_path.exists() else {}
        state.update(phase="failed", error=str(exc), updated_utc=dt.datetime.now(dt.timezone.utc).isoformat())
        save_manifest(state_path, state)
        raise
    finally:
        lock.close()


def expand(args, folder):
    manifest_path = folder / "arxiv_metadata.json"
    manifest = json.loads(manifest_path.read_text(encoding="utf-8"))
    state_path = folder / "expansion_status.json"
    audit_path = folder / "uniqueness_audit.json"
    client = Client()
    files = {canonical_id(path.stem): path for path in folder.glob("*.pdf")}
    if not args.audit_only:
        missing = [ident for ident in files if not manifest.get(ident, {}).get("primary_category")]
        for offset in range(0, len(missing), 50):
            batch = missing[offset:offset + 50]
            papers = client.papers(id_list=",".join(batch), max_results=50)
            for paper in papers:
                ident = paper["canonical_id"]
                if ident in files:
                    paper["sha256"] = checksum(files[ident])
                    manifest[ident] = paper
            save_manifest(manifest_path, manifest)
            print(f"Verified existing metadata {min(offset + 50, len(missing))}/{len(missing)}", flush=True)

    report = audit(folder, manifest)
    save_manifest(audit_path, report)
    print(f"Initial audit: {report['pdf_count']} PDFs; passed={report['passed']}", flush=True)
    if not report["passed"]:
        raise RuntimeError(f"Resolve existing corpus issues before expansion: {audit_path}")
    if args.audit_only:
        return
    ids = set(files)
    hashes = {row["sha256"] for row in report["papers"]}
    titles = {title_key(manifest[ident]["title"]) for ident in ids}
    dois = {manifest[ident].get("doi") for ident in ids} - {None, ""}
    state = json.loads(state_path.read_text(encoding="utf-8")) if state_path.exists() else {}
    end_date = state.get("end_date", dt.datetime.now(dt.timezone.utc).strftime("%Y%m%d2359"))
    start = state.get("next_start", 0)
    counters = collections.Counter(state.get("counters", {}))
    failures = state.get("failures", [])
    consecutive_failures = 0
    cache = folder / "arxiv_feed_cache"
    cache.mkdir(exist_ok=True)

    def status(phase):
        save_manifest(state_path, {"phase": phase, "target": args.total, "pdf_count": len(ids),
                                  "end_date": end_date, "next_start": start,
                                  "counters": dict(counters), "failures": failures[-100:],
                                  "updated_utc": dt.datetime.now(dt.timezone.utc).isoformat()})

    status("downloading")
    while len(ids) < args.total:
        batch_file = cache / f"{end_date}-{start}.json"
        if batch_file.exists():
            papers = json.loads(batch_file.read_text(encoding="utf-8"))
        else:
            papers = client.papers(search_query=f"cat:cs.* AND submittedDate:[202001010000 TO {end_date}]",
                                   start=start, max_results=200, sortBy="submittedDate", sortOrder="descending")
            save_manifest(batch_file, papers)
        if not papers:
            raise RuntimeError("Candidate feed exhausted before target was reached")
        for paper in papers:
            if len(ids) >= args.total:
                break
            ident = paper["canonical_id"]
            key = title_key(paper["title"])
            if ident in ids or key in titles or (paper.get("doi") and paper["doi"] in dois):
                counters["identity_or_title_or_doi_skips"] += 1
                continue
            if not strictly_cs(paper):
                counters["non_exclusive_cs_skips"] += 1
                continue
            path = folder / (paper["arxiv_id"] + ".pdf")
            if path.exists():
                raise RuntimeError(f"Refusing to overwrite {path}")
            try:
                data = client.get("https://arxiv.org/pdf/" + paper["arxiv_id"])
                if not data.startswith(b"%PDF-"):
                    raise ValueError("Response is not a PDF")
                digest = hashlib.sha256(data).hexdigest()
                if digest in hashes:
                    counters["checksum_duplicate_skips"] += 1
                    continue
                reader = PdfReader(io.BytesIO(data), strict=False)
                if reader.is_encrypted or not len(reader.pages):
                    raise ValueError("PDF is encrypted or empty")
                paper["page_count"] = len(reader.pages)
                paper["sha256"] = digest
                # Save metadata before the PDF so an interrupted save is recoverable.
                manifest[ident] = paper
                save_manifest(manifest_path, manifest)
                partial = path.with_suffix(".pdf.part")
                partial.write_bytes(data)
                partial.replace(path)
                ids.add(ident)
                hashes.add(digest)
                titles.add(key)
                if paper.get("doi"):
                    dois.add(paper["doi"])
                counters["downloaded"] += 1
                consecutive_failures = 0
                print(f"[{len(ids)}/{args.total}] {paper['arxiv_id']} {paper['primary_category']} {paper['title']}", flush=True)
                status("downloading")
            except (OSError, urllib.error.URLError, TimeoutError, ValueError, PdfReadError) as exc:
                counters["download_failures"] += 1
                consecutive_failures += 1
                failures.append({"id": ident, "error": str(exc)})
                print(f"FAILED {ident}: {exc}", flush=True)
                status("downloading")
                if consecutive_failures >= 5:
                    status("failed")
                    raise RuntimeError("Repeated download failures; stopping for inspection")
        start += len(papers)
        status("downloading")
    status("auditing")
    report = audit(folder, manifest)
    report["target"] = args.total
    report["completed_utc"] = dt.datetime.now(dt.timezone.utc).isoformat()
    save_manifest(audit_path, report)
    if not report["passed"] or report["pdf_count"] != args.total:
        status("audit_failed")
        raise RuntimeError("Final corpus audit failed")
    status("complete")
    print(f"COMPLETE: {len(ids)} unique CS PDFs. Audit: {audit_path}", flush=True)


if __name__ == "__main__":
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    main()
