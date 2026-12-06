#!/usr/bin/env python3
"""
Download IDX XBRL FinancialStatement-*.xlsx files selectively from a public
Google Drive archive folder (using Google Drive API v3) or scan a local folder.
"""
import argparse
import json
import os
import re
import sys
import urllib.error
import urllib.parse
import urllib.request


FILENAME_RE = re.compile(
    r'^FinancialStatement-(\d{4})-(III|IV|II|I|1|2|3|4|TAHUNAN|FY)-([A-Z0-9]+)\.xlsx$',
    re.IGNORECASE,
)
FOLDER_MIME = 'application/vnd.google-apps.folder'


def drive_list(folder_id: str, api_key: str, mime_filter: str | None = None) -> list[dict]:
    items = []
    page_token = None
    q_parts = [f"'{folder_id}' in parents", 'trashed = false']
    if mime_filter:
        q_parts.append(f"mimeType = '{mime_filter}'")
    q = ' and '.join(q_parts)

    while True:
        params = {
            'q': q,
            'fields': 'nextPageToken, files(id, name, mimeType)',
            'pageSize': 1000,
            'key': api_key,
            'supportsAllDrives': 'true',
            'includeItemsFromAllDrives': 'true',
        }
        if page_token:
            params['pageToken'] = page_token
        url = 'https://www.googleapis.com/drive/v3/files?' + urllib.parse.urlencode(params)
        req = urllib.request.Request(url, headers={'User-Agent': 'AvenirXBRLSync/1.0'})
        with urllib.request.urlopen(req, timeout=30) as resp:
            data = json.loads(resp.read().decode('utf-8'))
        items.extend(data.get('files', []))
        page_token = data.get('nextPageToken')
        if not page_token:
            break
    return items


def drive_download_file(file_id: str, api_key: str, dest_path: str) -> None:
    url = f'https://www.googleapis.com/drive/v3/files/{urllib.parse.quote(file_id)}?alt=media&key={urllib.parse.quote(api_key)}&supportsAllDrives=true'
    req = urllib.request.Request(url, headers={'User-Agent': 'AvenirXBRLSync/1.0'})
    with urllib.request.urlopen(req, timeout=60) as resp, open(dest_path, 'wb') as out:
        while True:
            chunk = resp.read(65536)
            if not chunk:
                break
            out.write(chunk)


def extract_ticker_from_folder(folder_name: str) -> str | None:
    # Subfolders look like "67 ASLC", "82 AYAM", or "ASLC"
    tokens = re.findall(r'\b([A-Z]{4})\b', folder_name.upper())
    return tokens[-1] if tokens else None


def should_include(filename: str, allowed_years: set[int], allowed_tickers: set[str] | None) -> tuple[bool, str | None, int | None]:
    m = FILENAME_RE.match(filename.strip())
    if not m:
        return False, None, None
    yr = int(m.group(1))
    tkr = m.group(3).upper()
    if allowed_years and yr not in allowed_years:
        return False, tkr, yr
    if allowed_tickers is not None and tkr not in allowed_tickers:
        return False, tkr, yr
    return True, tkr, yr


def scan_local(local_dir: str, allowed_years: set[int], allowed_tickers: set[str] | None) -> list[dict]:
    results = []
    for root, _, files in os.walk(local_dir):
        for fn in sorted(files):
            ok, tkr, yr = should_include(fn, allowed_years, allowed_tickers)
            if ok:
                results.append({'filename': fn, 'path': os.path.join(root, fn), 'ticker': tkr, 'year': yr, 'temp': False})
    return results


def sync_gdrive(folder_id: str, api_key: str, out_dir: str, allowed_years: set[int], allowed_tickers: set[str] | None) -> list[dict]:
    os.makedirs(out_dir, exist_ok=True)
    subfolders = drive_list(folder_id, api_key, mime_filter=FOLDER_MIME)
    results = []
    for sf in subfolders:
        sf_ticker = extract_ticker_from_folder(sf.get('name', ''))
        if allowed_tickers is not None and sf_ticker and sf_ticker not in allowed_tickers:
            continue
        files = drive_list(sf['id'], api_key)
        for f in files:
            fn = f.get('name', '')
            ok, tkr, yr = should_include(fn, allowed_years, allowed_tickers)
            if not ok:
                continue
            dest = os.path.join(out_dir, fn)
            if not os.path.exists(dest) or os.path.getsize(dest) < 1024:
                drive_download_file(f['id'], api_key, dest)
            results.append({'filename': fn, 'path': dest, 'ticker': tkr, 'year': yr, 'temp': True})
    return results


def main():
    parser = argparse.ArgumentParser(description='Sync IDX XBRL Excel files from Google Drive or local directory')
    parser.add_argument('--folder-id', default='1TkEk-L7fojL1fObJ6SyT9JptbfLLJqvF')
    parser.add_argument('--api-key', default=os.environ.get('GOOGLE_DRIVE_API_KEY', ''))
    parser.add_argument('--local-dir', default='')
    parser.add_argument('--out-dir', default='/tmp/xbrl_gdrive_sync')
    parser.add_argument('--years', default='2025,2026')
    parser.add_argument('--tickers', default='')
    args = parser.parse_args()

    allowed_years = {int(y.strip()) for y in args.years.split(',') if y.strip().isdigit()}
    allowed_tickers = {t.strip().upper() for t in args.tickers.split(',') if t.strip()} if args.tickers.strip() else None

    try:
        if args.local_dir:
            items = scan_local(args.local_dir, allowed_years, allowed_tickers)
        else:
            if not args.api_key:
                print(json.dumps({'error': 'Google Drive API key diperlukan (--api-key=... atau env GOOGLE_DRIVE_API_KEY), atau gunakan --local-dir=...'}))
                sys.exit(1)
            items = sync_gdrive(args.folder_id, args.api_key, args.out_dir, allowed_years, allowed_tickers)
        print(json.dumps({'status': 'ok', 'count': len(items), 'files': items}))
    except urllib.error.HTTPError as e:
        body = e.read().decode('utf-8', errors='ignore')[:500]
        print(json.dumps({'error': f'Google Drive HTTP {e.code}: {body}'}))
        sys.exit(1)
    except Exception as e:
        print(json.dumps({'error': str(e)}))
        sys.exit(1)


if __name__ == '__main__':
    main()
