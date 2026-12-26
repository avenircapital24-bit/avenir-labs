#!/usr/bin/env python3
"""
Sync public Google Drive financial statement folders (and 1-level subfolders)
using Google Drive v3 public API pagination (supports >50 / >200 folders cleanly),
with HTML fallback.
"""

import argparse
import json
import re
import time
import urllib.parse
import urllib.request
from pathlib import Path
from typing import List, Optional, Set, Tuple


DEFAULT_UA = "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36"
FALLBACK_API_KEYS = [
    "AIzaSyC1qbk75NzWBvSaDh6KnsjjA9pIrP4lYIE",
]


def extract_folder_id(val: str) -> str:
    m = re.search(r"/folders/([a-zA-Z0-9_-]+)", val)
    return m.group(1) if m else val.strip()


def fetch_text(url: str, headers: Optional[dict] = None, timeout: int = 30) -> str:
    hdrs = {"User-Agent": DEFAULT_UA}
    if headers:
        hdrs.update(headers)
    req = urllib.request.Request(url, headers=hdrs)
    with urllib.request.urlopen(req, timeout=timeout) as resp:
        return resp.read().decode("utf-8", "ignore")


def discover_public_api_keys(folder_id: str) -> List[str]:
    keys: List[str] = []
    try:
        html = fetch_text(f"https://drive.google.com/drive/folders/{folder_id}")
        found = re.findall(r"AIza[0-9A-Za-z_-]{35}", html)
        for k in found:
            if k not in keys:
                keys.append(k)
    except Exception:
        pass
    for fk in FALLBACK_API_KEYS:
        if fk not in keys:
            keys.append(fk)
    return keys


def list_drive_via_api(folder_id: str, api_keys: List[str]) -> Optional[Tuple[List[Tuple[str, str]], List[Tuple[str, str]]]]:
    """Fetch ALL subfolders and XLSX files inside folder_id with nextPageToken pagination."""
    q = urllib.parse.quote(f"'{folder_id}' in parents and trashed=false", safe="")
    fields = urllib.parse.quote("nextPageToken,files(id,name,mimeType)", safe="")

    for key in api_keys:
        subfolders: List[Tuple[str, str]] = []
        xlsx_files: List[Tuple[str, str]] = []
        page_token: Optional[str] = None
        success = True

        while True:
            api_url = (
                f"https://www.googleapis.com/drive/v3/files"
                f"?q={q}&fields={fields}&pageSize=1000&key={key}"
            )
            if page_token:
                api_url += f"&pageToken={urllib.parse.quote(page_token, safe='')}"

            try:
                raw = fetch_text(api_url, headers={"Referer": "https://drive.google.com/"}, timeout=25)
                data = json.loads(raw)
            except Exception:
                success = False
                break

            for item in data.get("files", []):
                fid = item.get("id", "")
                fname = (item.get("name") or "").strip()
                mime = item.get("mimeType", "")
                if not fid or not fname:
                    continue
                if mime == "application/vnd.google-apps.folder":
                    subfolders.append((fid, fname))
                elif fname.lower().endswith(".xlsx") and fname.startswith("FinancialStatement-"):
                    xlsx_files.append((fid, fname))

            page_token = data.get("nextPageToken")
            if not page_token:
                break

        if success:
            subfolders.sort(key=lambda x: x[1])
            xlsx_files.sort(key=lambda x: x[1])
            return subfolders, xlsx_files

    return None


def parse_drive_folder_html(folder_id: str) -> Tuple[List[Tuple[str, str]], List[Tuple[str, str]]]:
    """Fallback HTML parser (capped at ~50 items by Google Drive UI)."""
    html = fetch_text(f"https://drive.google.com/drive/folders/{folder_id}")

    subfolders: List[Tuple[str, str]] = []
    seen_folders: Set[str] = set()
    for fid, name in re.findall(r'data-id="([a-zA-Z0-9_-]{20,})".*?data-tooltip="([^"]+)"', html, re.S):
        if fid not in seen_folders and not name.lower().endswith((".xlsx", ".zip", ".pdf")):
            seen_folders.add(fid)
            subfolders.append((fid, name))

    xlsx_files: List[Tuple[str, str]] = []
    seen_files: Set[str] = set()
    for fid, fname in re.findall(r'data-id="([a-zA-Z0-9_-]{20,})".*?>(FinancialStatement-[^<]+\.xlsx)', html, re.S):
        if fid not in seen_files:
            seen_files.add(fid)
            xlsx_files.append((fid, fname.strip()))

    if not xlsx_files:
        for fid, fname in re.findall(r'"([a-zA-Z0-9_-]{28,35})",\["[^"]*"\],"(FinancialStatement-[^"]+\.xlsx)"', html):
            if fid not in seen_files:
                seen_files.add(fid)
                xlsx_files.append((fid, fname.strip()))

    return subfolders, xlsx_files


def list_drive_folder(folder_id: str, api_keys: List[str]) -> Tuple[List[Tuple[str, str]], List[Tuple[str, str]]]:
    res = list_drive_via_api(folder_id, api_keys)
    if res is not None:
        return res
    return parse_drive_folder_html(folder_id)


def download_file(file_id: str, dest: Path) -> bool:
    url = f"https://drive.google.com/uc?export=download&id={file_id}"
    req = urllib.request.Request(url, headers={"User-Agent": DEFAULT_UA})
    with urllib.request.urlopen(req, timeout=60) as resp:
        data = resp.read()
    if len(data) < 1024 or data[:2] != b"PK":
        return False
    dest.write_bytes(data)
    return True


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("folder", help="Google Drive folder ID or URL")
    parser.add_argument("--out", default="", help="Output directory")
    parser.add_argument("--limit", type=int, default=0, help="Max subfolders to process (0 = all)")
    parser.add_argument("--ticker", default="", help="Optional ticker filter (e.g. BBKP)")
    parser.add_argument("--stream-list", action="store_true", help="Stream discovered files as NDJSON lines without downloading")
    args = parser.parse_args()

    root_id = extract_folder_id(args.folder)
    ticker_filter = args.ticker.strip().upper()
    api_keys = discover_public_api_keys(root_id)

    subfolders, root_files = list_drive_folder(root_id, api_keys)

    if args.stream_list:
        if subfolders:
            if ticker_filter:
                subfolders = [sf for sf in subfolders if ticker_filter in sf[1].upper()]
            if args.limit > 0:
                subfolders = subfolders[: args.limit]

        print(json.dumps({"type": "meta", "subfolders": len(subfolders)}), flush=True)

        for fid, fname in root_files:
            if ticker_filter and f"-{ticker_filter}." not in fname.upper():
                continue
            print(json.dumps({
                "type": "file",
                "id": fid,
                "name": fname,
                "url": f"https://drive.google.com/uc?export=download&id={fid}",
            }, ensure_ascii=False), flush=True)

        for sf_id, sf_name in subfolders:
            try:
                _, sf_files = list_drive_folder(sf_id, api_keys)
                for fid, fname in sf_files:
                    if ticker_filter and f"-{ticker_filter}." not in fname.upper():
                        continue
                    print(json.dumps({
                        "type": "file",
                        "id": fid,
                        "name": fname,
                        "folder": sf_name,
                        "url": f"https://drive.google.com/uc?export=download&id={fid}",
                    }, ensure_ascii=False), flush=True)
                time.sleep(0.08)
            except Exception as e:
                print(json.dumps({"type": "error", "folder": sf_name, "message": str(e)}), flush=True)
        return 0

    if not args.out:
        raise ValueError("--out is required when not using --stream-list")
    out_dir = Path(args.out)
    out_dir.mkdir(parents=True, exist_ok=True)

    downloaded: List[str] = []
    skipped: List[str] = []
    failed: List[str] = []

    targets: List[Tuple[str, str]] = list(root_files)
    if subfolders:
        if ticker_filter:
            subfolders = [sf for sf in subfolders if ticker_filter in sf[1].upper()]
        if args.limit > 0:
            subfolders = subfolders[: args.limit]
        for sf_id, _ in subfolders:
            try:
                _, sf_files = list_drive_folder(sf_id, api_keys)
                targets.extend(sf_files)
                time.sleep(0.1)
            except Exception as e:
                failed.append(f"folder:{sf_id}:{e}")

    for file_id, fname in targets:
        if ticker_filter and f"-{ticker_filter}." not in fname.upper():
            continue
        dest = out_dir / fname
        if dest.exists() and dest.stat().st_size > 1024:
            skipped.append(str(dest))
            continue
        try:
            if download_file(file_id, dest):
                downloaded.append(str(dest))
            else:
                failed.append(f"{fname}:invalid_or_html")
            time.sleep(0.15)
        except Exception as e:
            failed.append(f"{fname}:{e}")

    print(json.dumps({
        "status": "ok",
        "subfolders_found": len(subfolders),
        "downloaded": downloaded,
        "skipped": skipped,
        "failed": failed,
    }, ensure_ascii=False))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
