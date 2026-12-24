#!/usr/bin/env python3
"""
Avenir Research - Generator Deret P/BV Harian Emiten, Sektor, & IHSG
Formula:
  - Emiten: PBV = Market Cap Harian / Ekuitas Kuartal Terakhir (IDR)
  - Sektor & IHSG: SUM(Market Cap) / SUM(Ekuitas) (ekuitas > 0)
Output di: storage/app/pbv_output/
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


def calculate_emiten_pbv(ticker, terminal_data_dir, meta_dict=None):
    """Menghitung deret harian P/BV satu emiten: Market Cap / Ekuitas Kuartal Terakhir (IDR)."""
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
    raw_eq = qreal.get('eq') or qreal.get('total_equity') or []
    if not periods or not raw_eq:
        return None

    eq_arr = [
        float(raw_eq[i]) if (i < len(raw_eq) and raw_eq[i] is not None and np.isfinite(raw_eq[i])) else None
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
    eq_arr = sanitize_quarterly_profits(eq_arr, ref_mcap_miliar)
    hist_shares = build_historical_shares_series(close, latest_sh, dates=dates, ticker=ticker)

    eq_points = [
        {'period': periods[i], 'ekuitas_idr': eq_arr[i] * 1e9}
        for i in range(len(periods))
        if eq_arr[i] is not None and np.isfinite(eq_arr[i])
    ]
    if not eq_points:
        return None

    pbv_records = []
    cur_idx = 0
    for idx_d, (d, p) in enumerate(zip(dates, close)):
        if p is None or p <= 0:
            continue
        while cur_idx + 1 < len(eq_points) and d >= eq_points[cur_idx + 1]['period']:
            cur_idx += 1

        cur_eq = eq_points[cur_idx]['ekuitas_idr']
        sh_day = hist_shares[idx_d] if idx_d < len(hist_shares) else latest_sh
        if cur_eq and cur_eq != 0:
            market_cap = p * sh_day
            pbv = round(market_cap / cur_eq, 2)
            pbv_records.append({
                'tanggal': d,
                'kode': ticker,
                'harga': p,
                'saham_beredar': sh_day,
                'ekuitas_idr': cur_eq,
                'market_cap': market_cap,
                'pbv': pbv,
            })

    return pbv_records


def main():
    parser = argparse.ArgumentParser(description="Avenir P/BV Generator - Emiten, Sektor, & IHSG")
    parser.add_argument('--ticker', type=str, default=None, help="Kode emiten spesifik (misal: MDKA), atau kosongkan untuk semua emiten")
    parser.add_argument('--output-dir', type=str, default='storage/app/pbv_output', help="Direktori output file CSV")
    parser.add_argument('--data-dir', type=str, default='storage/app/terminal/terminal-data', help="Direktori file terminal data emiten")
    parser.add_argument('--calc-aggregates', action='store_true', default=True, help="Hitung juga P/BV Sektor dan IHSG")
    args = parser.parse_args()

    os.makedirs(args.output_dir, exist_ok=True)
    meta = extract_issuer_meta()
    print(f"[*] Metadata emiten termuat: {len(meta)} emiten.")

    if args.ticker:
        target_tickers = [args.ticker.upper()]
    else:
        files = glob.glob(os.path.join(args.data_dir, "*.json"))
        target_tickers = sorted([os.path.basename(f).replace('.json', '').upper() for f in files if not f.endswith('db.json')])

    print(f"[*] Memproses {len(target_tickers)} emiten untuk P/BV...")

    all_rows = []
    for idx, tkr in enumerate(target_tickers, 1):
        rows = calculate_emiten_pbv(tkr, args.data_dir, meta)
        if rows:
            all_rows.extend(rows)
            if args.ticker:
                df_single = pd.DataFrame(rows)
                out_path = os.path.join(args.output_dir, f"PBV_{tkr}.csv")
                df_single.to_csv(out_path, index=False)
                print(f"[✓] Berhasil membuat {out_path} ({len(df_single)} baris).")
                print(df_single.tail(10))
                return
        if idx % 100 == 0 or idx == len(target_tickers):
            print(f"    -> {idx}/{len(target_tickers)} emiten selesai diproses.")

    if not all_rows:
        print("[!] Tidak ada data P/BV yang berhasil diproses.")
        return

    df_all = pd.DataFrame(all_rows)
    if not args.ticker:
        day_counts = df_all.groupby('tanggal')['kode'].nunique()
        valid_days = set(day_counts[day_counts >= 500].index)
        dropped_days = sorted(set(day_counts.index) - valid_days)
        if dropped_days:
            print(f"[*] Filter non-bursa (emiten < 500): {dropped_days}")
            df_all = df_all[df_all['tanggal'].isin(valid_days)].copy()

    all_out = os.path.join(args.output_dir, "pbv_all_emiten.csv")
    df_all.to_csv(all_out, index=False)
    print(f"[✓] Data P/BV seluruh emiten tersimpan di: {all_out} ({len(df_all):,} baris).")

    for existing_single in glob.glob(os.path.join(args.output_dir, "PBV_*.csv")):
        m_tkr = re.match(r'^PBV_([A-Z0-9]+)\.csv$', os.path.basename(existing_single))
        if m_tkr:
            sub_t = df_all[df_all['kode'] == m_tkr.group(1)]
            if not sub_t.empty:
                sub_t.to_csv(existing_single, index=False)

    if args.calc_aggregates:
        print("[*] Menghitung P/BV Sektor dan IHSG (Ekuitas > 0)...")
        df_all['sektor'] = df_all['kode'].apply(lambda t: meta.get(t, {}).get('s', 'Unclassified'))
        df_pos = df_all[df_all['ekuitas_idr'] > 0].copy()

        ihsg_pos = df_pos.groupby('tanggal').agg(
            total_market_cap=('market_cap', 'sum'),
            total_ekuitas=('ekuitas_idr', 'sum'),
            emiten_count=('kode', 'nunique'),
        ).reset_index()
        ihsg_all = df_all.groupby('tanggal').agg(
            total_market_cap_all=('market_cap', 'sum'),
            total_ekuitas_all=('ekuitas_idr', 'sum'),
            emiten_count_all=('kode', 'nunique'),
        ).reset_index()
        ihsg_group = pd.merge(ihsg_pos, ihsg_all, on='tanggal', how='right')
        ihsg_group['pbv_ihsg'] = (ihsg_group['total_market_cap'] / ihsg_group['total_ekuitas']).round(2)
        ihsg_group['pbv_all'] = (ihsg_group['total_market_cap_all'] / ihsg_group['total_ekuitas_all']).round(2)
        ihsg_out = os.path.join(args.output_dir, "pbv_ihsg_harian.csv")
        ihsg_group.to_csv(ihsg_out, index=False)
        print(f"[✓] Data P/BV IHSG tersimpan di: {ihsg_out} ({len(ihsg_group)} tanggal bursa).")

        sec_pos = df_pos.groupby(['tanggal', 'sektor']).agg(
            total_market_cap=('market_cap', 'sum'),
            total_ekuitas=('ekuitas_idr', 'sum'),
            emiten_count=('kode', 'nunique'),
        ).reset_index()
        sec_all = df_all.groupby(['tanggal', 'sektor']).agg(
            total_market_cap_all=('market_cap', 'sum'),
            total_ekuitas_all=('ekuitas_idr', 'sum'),
            emiten_count_all=('kode', 'nunique'),
        ).reset_index()
        sector_group = pd.merge(sec_pos, sec_all, on=['tanggal', 'sektor'], how='right')
        sector_group['pbv_sektor'] = (sector_group['total_market_cap'] / sector_group['total_ekuitas']).round(2)
        sector_group['pbv_all'] = (sector_group['total_market_cap_all'] / sector_group['total_ekuitas_all']).round(2)
        sector_out = os.path.join(args.output_dir, "pbv_sektor_harian.csv")
        sector_group.to_csv(sector_out, index=False)
        print(f"[✓] Data P/BV Sektor tersimpan di: {sector_out} ({len(sector_group)} baris).")

    print("\n[✓] Selesai! Semua file CSV P/BV tersimpan di folder:", os.path.abspath(args.output_dir))


if __name__ == '__main__':
    main()

