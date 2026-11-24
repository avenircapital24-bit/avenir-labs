#!/usr/bin/env python3
"""
Membangun storage/app/public/ownership_data/avenir_eod.json
Format PRD §11: { "days": ["YYYY-MM-DD", ...], "c": { "TICKER": [close_per_day, ...] } }
Membaca file Ringkasan Saham (XLSX / CSV) di storage/app/private/ringkasan_saham.
"""
import argparse
import glob
import json
import os
import re
from datetime import datetime
import pandas as pd


def extract_date_from_df_or_name(df, filename):
    for col in df.columns:
        if "tanggal" in str(col).lower() or "date" in str(col).lower():
            vals = df[col].dropna().astype(str).tolist()
            for v in vals[:5]:
                m = re.search(r"(\d{4}-\d{2}-\d{2})", v)
                if m:
                    return m.group(1)
    m = re.search(r"(\d{4}-\d{2}-\d{2})", filename)
    if m:
        return m.group(1)
    m2 = re.search(r"(\d{8})", filename)
    if m2:
        try:
            return datetime.strptime(m2.group(1), "%Y%m%d").strftime("%Y-%m-%d")
        except ValueError:
            pass
    return None


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--input-dir", default="storage/app/private/ringkasan_saham")
    ap.add_argument("--output", default="storage/app/public/ownership_data/avenir_eod.json")
    args = ap.parse_args()

    files = sorted(glob.glob(os.path.join(args.input_dir, "*.xlsx")) + glob.glob(os.path.join(args.input_dir, "*.csv")))
    by_day = {}

    for fp in files:
        try:
            df = pd.read_excel(fp) if fp.lower().endswith(".xlsx") else pd.read_csv(fp)
            day = extract_date_from_df_or_name(df, os.path.basename(fp))
            if not day:
                continue
            code_col = next((c for c in df.columns if "kode" in str(c).lower() or "code" in str(c).lower() or "ticker" in str(c).lower()), None)
            close_col = next((c for c in df.columns if "penutupan" in str(c).lower() or "close" in str(c).lower()), None)
            if not code_col or not close_col:
                continue
            day_map = by_day.setdefault(day, {})
            for _, row in df[[code_col, close_col]].dropna().iterrows():
                tkr = str(row[code_col]).strip().upper()
                if not re.match(r"^[A-Z]{4}$", tkr):
                    continue
                try:
                    px = float(str(row[close_col]).replace(",", ""))
                    if px > 0:
                        day_map[tkr] = int(px) if px.is_integer() else px
                except ValueError:
                    continue
        except Exception:
            continue

    days = sorted(by_day.keys())
    all_tickers = sorted({t for d in days for t in by_day[d].keys()})
    c_map = {}
    for t in all_tickers:
        c_map[t] = [by_day[d].get(t, 0) for d in days]

    os.makedirs(os.path.dirname(args.output), exist_ok=True)
    with open(args.output, "w", encoding="utf-8") as f:
        json.dump({"days": days, "c": c_map}, f, ensure_ascii=False, separators=(",", ":"))
    print(f"Generated {args.output}: {len(days)} days, {len(all_tickers)} tickers")


if __name__ == "__main__":
    main()
