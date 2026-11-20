#!/usr/bin/env python3
"""
================================================================================
Avenir Research - Generator Deret P/E Harian Emiten, Sektor, & IHSG
================================================================================
Sesuai Formula Acuan Spreadsheet PTBA (Rolling TTM Kuartalan):
  1. Emiten:
     - Market Cap = Harga_Penutupan * Saham_Beredar
     - Laba Tahunan / TTM = Akumulasi 4 Kuartal Terakhir (Laba Bersih Entitas Induk)
     - P/E = Market Cap / Laba Tahunan (TTM)
  2. Sektor & IHSG (Agregasi Sesuai Arahan Owner):
     - Market Cap Sektor = SUM(Market Cap seluruh konstituen)
     - Laba Sektor       = SUM(Laba TTM seluruh konstituen)
     - P/E Sektor / IHSG = Market Cap Sektor / Laba Sektor

Output:
  - File CSV per emiten / gabungan
  - File CSV P/E harian Sektor
  - File CSV P/E harian IHSG (Market)
================================================================================
"""

import os
import sys
import glob
import json
import re
import argparse
from datetime import datetime
import pandas as pd
import numpy as np

def extract_issuer_meta(terminal_data_js='public/js/avenir-terminal-data.js'):
    """Mengekstrak metadata emiten (Sektor, Sub-sektor, Saham Beredar) dari terminal data."""
    if not os.path.exists(terminal_data_js):
        return {}
    try:
        text = open(terminal_data_js, 'r', errors='ignore').read()
        m = re.search(r'iss\s*:\s*(\[.*?\])\s*,\s*sec\s*:', text, re.DOTALL)
        if not m:
            m = re.search(r'window\.__TERMINAL_DB\s*=\s*(\{.+?\});', text, re.DOTALL)
            if m:
                db = json.loads(m.group(1))
                return {x['c']: x for x in db.get('iss', [])}
        else:
            iss_list = json.loads(m.group(1))
            return {x['c']: x for x in iss_list}
    except Exception as e:
        print(f"[!] Warning: Gagal mem-parse metadata emiten: {e}")
    return {}

def calculate_emiten_pe(ticker, terminal_data_dir, meta_dict=None):
    """
    Menghitung deret harian P/E satu emiten dengan metode Rolling TTM 4-Kuartal.
    """
    fpath = os.path.join(terminal_data_dir, f"{ticker}.json")
    if not os.path.exists(fpath):
        return None

    try:
        with open(fpath, 'r', encoding='utf-8') as f:
            data = json.load(f)
    except Exception as e:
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
    raw_po = qreal.get('po', [])
    raw_ni = qreal.get('ni', [])
    if not periods:
        return None

    # Ambil laba bersih entitas induk (po), fallback ke total laba bersih (ni)
    ni_arr = []
    for i in range(len(periods)):
        p = raw_po[i] if i < len(raw_po) else None
        n = raw_ni[i] if i < len(raw_ni) else None
        val = p if (p is not None and np.isfinite(p)) else (n if (n is not None and np.isfinite(n)) else None)
        ni_arr.append(val)

    # Ambil jumlah saham beredar
    sh_series = qreal.get('shares', []) or qreal.get('sh', [])
    latest_sh = None
    for s in reversed(sh_series):
        if s and s > 0:
            latest_sh = float(s)
            break

    if not latest_sh and meta_dict and ticker in meta_dict:
        meta_sh = meta_dict[ticker].get('sh')
        if meta_sh and meta_sh > 0:
            latest_sh = float(meta_sh)

    if not latest_sh or latest_sh <= 0:
        return None

    # Bangun tabel Rolling TTM (Trailing Twelve Months) dari kuartal
    ttm_points = []
    for i in range(len(periods)):
        start_idx = max(0, i - 3)
        window = ni_arr[start_idx:i+1]
        valid_vals = [v for v in window if v is not None and np.isfinite(v)]
        
        if len(valid_vals) == 4:
            # 4 kuartal penuh
            laba_miliar = sum(valid_vals)
        elif len(valid_vals) > 0:
            # Kuartal belum genap 4: disetahunkan (annualized)
            laba_miliar = (sum(valid_vals) / len(valid_vals)) * 4
        else:
            laba_miliar = None

        if laba_miliar is not None:
            ttm_points.append({
                'period': periods[i],
                'laba_idr': laba_miliar * 1e9
            })

    if not ttm_points:
        return None

    # Hitung PE harian
    pe_records = []
    cur_ttm_idx = 0

    for d, p in zip(dates, close):
        if p is None or p <= 0:
            continue

        # Geser jendela TTM bila tanggal bursa telah mencapai / melewati tanggal kuartal baru
        while (cur_ttm_idx + 1 < len(ttm_points) and d >= ttm_points[cur_ttm_idx + 1]['period']):
            cur_ttm_idx += 1

        cur_laba = ttm_points[cur_ttm_idx]['laba_idr']
        if cur_laba and cur_laba != 0:
            market_cap = p * latest_sh
            pe = round(market_cap / cur_laba, 2)
            pe_records.append({
                'tanggal': d,
                'kode': ticker,
                'harga': p,
                'saham_beredar': latest_sh,
                'annual_laba_idr': cur_laba,
                'market_cap': market_cap,
                'pe': pe
            })

    return pe_records

def main():
    parser = argparse.ArgumentParser(description="Avenir P/E Generator - Emiten, Sektor, & IHSG")
    parser.add_argument('--ticker', type=str, default=None, help="Kode emiten spesifik (misal: PTBA), atau kosongkan untuk semua emiten")
    parser.add_argument('--output-dir', type=str, default='storage/app/pe_output', help="Direktori output file CSV")
    parser.add_argument('--data-dir', type=str, default='public/js/terminal-data', help="Direktori file terminal data emiten")
    parser.add_argument('--calc-aggregates', action='store_true', default=True, help="Hitung juga P/E Sektor dan IHSG")
    args = parser.parse_args()

    os.makedirs(args.output_dir, exist_ok=True)
    meta = extract_issuer_meta()
    print(f"[*] Metadata emiten termuat: {len(meta)} emiten.")

    target_tickers = []
    if args.ticker:
        target_tickers = [args.ticker.upper()]
    else:
        files = glob.glob(os.path.join(args.data_dir, "*.json"))
        target_tickers = sorted([os.path.basename(f).replace('.json', '').upper() for f in files if not f.endswith('db.json')])

    print(f"[*] Memproses {len(target_tickers)} emiten...")

    all_emiten_rows = []
    for idx, tkr in enumerate(target_tickers, 1):
        rows = calculate_emiten_pe(tkr, args.data_dir, meta)
        if rows:
            all_emiten_rows.extend(rows)
            # Jika user meminta single ticker, simpan langsung file individunya
            if args.ticker:
                df_single = pd.DataFrame(rows)
                out_path = os.path.join(args.output_dir, f"PE_{tkr}.csv")
                df_single.to_csv(out_path, index=False)
                print(f"[✓] Berhasil membuat {out_path} ({len(df_single)} baris).")
                print(df_single.tail(10))
                return

        if idx % 100 == 0 or idx == len(target_tickers):
            print(f"    -> {idx}/{len(target_tickers)} emiten selesai diproses.")

    if not all_emiten_rows:
        print("[!] Tidak ada data yang berhasil diproses.")
        return

    df_all = pd.DataFrame(all_emiten_rows)
    all_out = os.path.join(args.output_dir, "pe_all_emiten.csv")
    df_all.to_csv(all_out, index=False)
    print(f"[✓] Data P/E seluruh emiten tersimpan di: {all_out} ({len(df_all):,} baris).")

    # Hitung Agregat P/E Sektor & IHSG
    if args.calc_aggregates:
        print("[*] Menghitung P/E Sektor dan IHSG...")

        # Tambahkan kolom sektor dari metadata
        def get_sec(tkr):
            m = meta.get(tkr)
            return m.get('s', 'Unclassified') if m else 'Unclassified'

        df_all['sektor'] = df_all['kode'].apply(get_sec)

        # 1. P/E IHSG (Seluruh Pasar)
        ihsg_group = df_all.groupby('tanggal').agg(
            total_market_cap=('market_cap', 'sum'),
            total_laba=('annual_laba_idr', 'sum'),
            emiten_count=('kode', 'nunique')
        ).reset_index()
        ihsg_group['pe_ihsg'] = (ihsg_group['total_market_cap'] / ihsg_group['total_laba']).round(2)
        ihsg_out = os.path.join(args.output_dir, "pe_ihsg_harian.csv")
        ihsg_group.to_csv(ihsg_out, index=False)
        print(f"[✓] Data P/E IHSG tersimpan di: {ihsg_out} ({len(ihsg_group)} tanggal bursa).")

        # 2. P/E per Sektor
        sector_group = df_all.groupby(['tanggal', 'sektor']).agg(
            total_market_cap=('market_cap', 'sum'),
            total_laba=('annual_laba_idr', 'sum'),
            emiten_count=('kode', 'nunique')
        ).reset_index()
        sector_group['pe_sektor'] = (sector_group['total_market_cap'] / sector_group['total_laba']).round(2)
        sector_out = os.path.join(args.output_dir, "pe_sektor_harian.csv")
        sector_group.to_csv(sector_out, index=False)
        print(f"[✓] Data P/E Sektor tersimpan di: {sector_out} ({len(sector_group)} baris).")

    print("\n[✓] Selesai! Semua file CSV tersimpan di folder:", os.path.abspath(args.output_dir))

if __name__ == '__main__':
    main()

