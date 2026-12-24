#!/usr/bin/env python3
"""
Avenir Research - Generator Deret P/S Harian Emiten, Sektor, & IHSG
Formula:
  - Emiten: PS = Market Cap Harian / Revenue TTM 4-Kuartal (IDR)
  - Sektor & IHSG: SUM(Market Cap) / SUM(Revenue TTM) (revenue_ttm_idr > 0)
Output di: storage/app/ps_output/
"""

import os
import sys
import glob
import json
import re
import argparse
import pandas as pd
import numpy as np

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from generate_pe_series import (
    extract_issuer_meta,
    sanitize_split_price_glitches,
    build_historical_shares_series,
    sanitize_quarterly_profits,
)


def calculate_emiten_ps(ticker, terminal_data_dir, meta_dict=None):
    """Menghitung deret harian P/S satu emiten dengan metode Rolling TTM 4-Kuartal."""
    fpath = os.path.join(terminal_data_dir, f"{ticker}.json")
    if not os.path.exists(fpath):
        return None

    try:
        with open(fpath, 'r', encoding='utf-8') as f:
            data = json.load(f)
    except Exception:
        return None

    if not isinstance(data, dict):
        return None

    qreal = data.get('QREAL') or {}
    riskdata = data.get('RISKDATA') or {}
    dates = riskdata.get('dates', [])
    close = riskdata.get('close', [])
    if not dates or not close:
        return None

    periods = qreal.get('periods', [])
    raw_rev = qreal.get('rev') or qreal.get('rev_q') or []
    if not periods or not raw_rev:
        return None

    rev_arr = [
        float(raw_rev[i]) if (i < len(raw_rev) and raw_rev[i] is not None and np.isfinite(raw_rev[i])) else None
        for i in range(len(periods))
    ]

    sh_series = qreal.get('shares', []) or qreal.get('sh', [])
    latest_sh = next((float(s) for s in reversed(sh_series) if s and s > 0), None)
    if not latest_sh and meta_dict and ticker in meta_dict:
        meta_sh = meta_dict[ticker].get('sh')
        if meta_sh and meta_sh > 0:
            latest_sh = float(meta_sh)
    if not latest_sh or latest_sh <= 0:
        return None

    close = sanitize_split_price_glitches(close)
    last_valid_px = next((float(x) for x in reversed(close) if x and x > 0), 0.0)
    ref_mcap_miliar = (last_valid_px * latest_sh) / 1e9 if last_valid_px > 0 else None
    rev_arr = sanitize_quarterly_profits(rev_arr, ref_mcap_miliar)
    hist_shares = build_historical_shares_series(close, latest_sh, dates=dates, ticker=ticker)

    ttm_points = []
    for i in range(len(periods)):
        start_idx = max(0, i - 3)
        window = [v for v in rev_arr[start_idx:i + 1] if v is not None and np.isfinite(v)]
        if len(window) == 4:
            rev_miliar = sum(window)
        elif len(window) > 0:
            rev_miliar = (sum(window) / len(window)) * 4
        else:
            rev_miliar = None
        if rev_miliar is not None and rev_miliar > 0:
            ttm_points.append({'period': periods[i], 'revenue_idr': rev_miliar * 1e9})

    if not ttm_points:
        return None

    ps_records = []
    cur_idx = 0
    for idx_d, (d, p) in enumerate(zip(dates, close)):
        if p is None or p <= 0:
            continue
        while cur_idx + 1 < len(ttm_points) and d >= ttm_points[cur_idx + 1]['period']:
            cur_idx += 1

        cur_rev = ttm_points[cur_idx]['revenue_idr']
        sh_day = hist_shares[idx_d] if idx_d < len(hist_shares) else latest_sh
        if cur_rev and cur_rev > 0:
            market_cap = p * sh_day
            ps = round(market_cap / cur_rev, 2)
            ps_records.append({
                'tanggal': d,
                'kode': ticker,
                'harga': p,
                'saham_beredar': sh_day,
                'revenue_ttm_idr': cur_rev,
                'market_cap': market_cap,
                'ps': ps,
            })

    return ps_records


def main():
    parser = argparse.ArgumentParser(description="Avenir P/S Generator - Emiten, Sektor, & IHSG")
    parser.add_argument('--ticker', type=str, default=None, help="Kode emiten spesifik (misal: MDKA), atau kosongkan untuk semua emiten")
    parser.add_argument('--output-dir', type=str, default='storage/app/ps_output', help="Direktori output file CSV")
    parser.add_argument('--data-dir', type=str, default='storage/app/terminal/terminal-data', help="Direktori file terminal data emiten")
    parser.add_argument('--calc-aggregates', action='store_true', default=True, help="Hitung juga P/S Sektor dan IHSG")
    args = parser.parse_args()

    os.makedirs(args.output_dir, exist_ok=True)
    meta = extract_issuer_meta()
    print(f"[*] Metadata emiten termuat: {len(meta)} emiten.")

    if args.ticker:
        target_tickers = [args.ticker.upper()]
    else:
        files = glob.glob(os.path.join(args.data_dir, "*.json"))
        target_tickers = sorted([os.path.basename(f).replace('.json', '').upper() for f in files if not f.endswith('db.json')])

    print(f"[*] Memproses {len(target_tickers)} emiten untuk P/S...")

    all_rows = []
    for idx, tkr in enumerate(target_tickers, 1):
        rows = calculate_emiten_ps(tkr, args.data_dir, meta)
        if rows:
            all_rows.extend(rows)
            if args.ticker:
                df_single = pd.DataFrame(rows)
                out_path = os.path.join(args.output_dir, f"PS_{tkr}.csv")
                df_single.to_csv(out_path, index=False)
                print(f"[✓] Berhasil membuat {out_path} ({len(df_single)} baris).")
                print(df_single.tail(10))
                return
        if idx % 100 == 0 or idx == len(target_tickers):
            print(f"    -> {idx}/{len(target_tickers)} emiten selesai diproses.")

    if not all_rows:
        print("[!] Tidak ada data P/S yang berhasil diproses.")
        return

    df_all = pd.DataFrame(all_rows)
    if not args.ticker:
        day_counts = df_all.groupby('tanggal')['kode'].nunique()
        valid_days = set(day_counts[day_counts >= 500].index)
        dropped_days = sorted(set(day_counts.index) - valid_days)
        if dropped_days:
            print(f"[*] Filter non-bursa (emiten < 500): {dropped_days}")
            df_all = df_all[df_all['tanggal'].isin(valid_days)].copy()

    all_out = os.path.join(args.output_dir, "ps_all_emiten.csv")
    df_all.to_csv(all_out, index=False)
    print(f"[✓] Data P/S seluruh emiten tersimpan di: {all_out} ({len(df_all):,} baris).")

    for existing_single in glob.glob(os.path.join(args.output_dir, "PS_*.csv")):
        m_tkr = re.match(r'^PS_([A-Z0-9]+)\.csv$', os.path.basename(existing_single))
        if m_tkr:
            sub_t = df_all[df_all['kode'] == m_tkr.group(1)]
            if not sub_t.empty:
                sub_t.to_csv(existing_single, index=False)

    if args.calc_aggregates:
        print("[*] Menghitung P/S Sektor dan IHSG (Revenue TTM > 0)...")
        df_all['sektor'] = df_all['kode'].apply(lambda t: meta.get(t, {}).get('s', 'Unclassified'))
        df_pos = df_all[df_all['revenue_ttm_idr'] > 0].copy()

        ihsg_pos = df_pos.groupby('tanggal').agg(
            total_market_cap=('market_cap', 'sum'),
            total_revenue=('revenue_ttm_idr', 'sum'),
            emiten_count=('kode', 'nunique'),
        ).reset_index()
        ihsg_pos['ps_ihsg'] = (ihsg_pos['total_market_cap'] / ihsg_pos['total_revenue']).round(2)
        ihsg_out = os.path.join(args.output_dir, "ps_ihsg_harian.csv")
        ihsg_pos.to_csv(ihsg_out, index=False)
        print(f"[✓] Data P/S IHSG tersimpan di: {ihsg_out} ({len(ihsg_pos)} tanggal bursa).")

        sec_pos = df_pos.groupby(['tanggal', 'sektor']).agg(
            total_market_cap=('market_cap', 'sum'),
            total_revenue=('revenue_ttm_idr', 'sum'),
            emiten_count=('kode', 'nunique'),
        ).reset_index()
        sec_pos['ps_sektor'] = (sec_pos['total_market_cap'] / sec_pos['total_revenue']).round(2)
        sector_out = os.path.join(args.output_dir, "ps_sektor_harian.csv")
        sec_pos.to_csv(sector_out, index=False)
        print(f"[✓] Data P/S Sektor tersimpan di: {sector_out} ({len(sec_pos)} baris).")

    print("\n[✓] Selesai! Semua file CSV P/S tersimpan di folder:", os.path.abspath(args.output_dir))


if __name__ == '__main__':
    main()

