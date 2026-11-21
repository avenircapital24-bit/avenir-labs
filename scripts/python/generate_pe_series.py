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

def extract_issuer_meta(terminal_data_js='public/js/avenir-terminal-data.js', sector_master_json='resources/js/Composables/Watchlist/avenirSectorMaster.json'):
    """Mengekstrak metadata emiten (Sektor, Sub-sektor, Saham Beredar) dari terminal data + fallback avenirSectorMaster.json."""
    out = {}
    if os.path.exists(sector_master_json):
        try:
            sec_map = json.load(open(sector_master_json, 'r', encoding='utf-8'))
            if isinstance(sec_map, dict):
                for k, v in sec_map.items():
                    out[str(k).upper()] = {'c': str(k).upper(), 's': str(v)}
        except Exception:
            pass
    if os.path.exists(terminal_data_js):
        try:
            text = open(terminal_data_js, 'r', errors='ignore').read()
            m = re.search(r'iss\s*:\s*(\[.*?\])\s*,\s*sec\s*:', text, re.DOTALL)
            if not m:
                m = re.search(r'window\.__TERMINAL_DB\s*=\s*(\{.+?\});', text, re.DOTALL)
                if m:
                    db = json.loads(m.group(1))
                    for x in db.get('iss', []):
                        out[x['c']] = x
            else:
                iss_list = json.loads(m.group(1))
                for x in iss_list:
                    out[x['c']] = x
        except Exception as e:
            print(f"[!] Warning: Gagal mem-parse metadata emiten: {e}")
    return out

STANDARD_SPLITS = [2, 3, 4, 5, 8, 10, 12, 15, 20, 25, 50, 100]

def sanitize_split_price_glitches(close_arr):
    """
    Membersihkan glitch harga 1-3 hari akibat pencampuran harga pra-split dan pasca-split
    dari sumber data (misal 1 hari harga pra-split muncul setelah ex-date split, lalu kembali lagi).
    Saham TIDAK dikeluarkan; hanya diselaraskan ke skala sebelum/sesudahnya agar market_cap tetap kontinu.
    """
    arr = [float(x) if (x is not None and np.isfinite(x) and x > 0) else x for x in close_arr]
    n = len(arr)
    i = 1
    while i < n - 1:
        prev_px = arr[i - 1]
        cur_px = arr[i]
        if not (prev_px and prev_px > 0 and cur_px and cur_px > 0):
            i += 1
            continue
        jump_ratio = max(cur_px / prev_px, prev_px / cur_px)
        if jump_ratio >= 2.5:
            fixed = False
            for j in range(i + 1, min(n, i + 4)):
                next_px = arr[j]
                if not (next_px and next_px > 0):
                    continue
                if max(next_px / prev_px, prev_px / next_px) <= 1.65 and max(cur_px / next_px, next_px / cur_px) >= 2.5:
                    ref = (prev_px + next_px) / 2.0
                    for k in range(i, j):
                        px_k = arr[k]
                        if not (px_k and px_k > 0):
                            continue
                        raw_s = max(px_k / ref, ref / px_k)
                        best_s = min(STANDARD_SPLITS, key=lambda s: abs(raw_s - s) / s)
                        if abs(raw_s - best_s) / best_s <= 0.35:
                            arr[k] = round(px_k / best_s, 2) if px_k > ref else round(px_k * best_s, 2)
                    i = j
                    fixed = True
                    break
            if fixed:
                continue
        i += 1
    return arr

KNOWN_STOCK_SPLITS = {
    'BBCA': [('2021-10-13', 5.0)],
    'BYAN': [('2022-12-02', 10.0)],
    'BMRI': [('2023-04-04', 2.0)],
    'PTRO': [('2025-01-03', 10.0)],
    'CUAN': [('2025-07-15', 10.0)],
}

def build_historical_shares_series(close_arr, latest_sh, dates=None, ticker=None):
    """
    Audit #1: Menyesuaikan jumlah saham_beredar historis terhadap aksi Stock Split / Reverse Split
    agar sinkron dengan harga historis unadjusted (contoh: BBCA split 1:5 pada Okt 2021, BYAN 1:10 Des 2022).
    Memakai daftar resmi KNOWN_STOCK_SPLITS terlebih dahulu jika tersedia, lalu deteksi otomatis median 5 hari.
    """
    n = len(close_arr)
    sh_hist = [float(latest_sh)] * n
    if n < 10 or not latest_sh or latest_sh <= 0:
        return sh_hist

    known_list = KNOWN_STOCK_SPLITS.get(str(ticker or '').upper(), [])
    known_idx_ratios = {}
    if dates and len(dates) == n and known_list:
        for ex_d, ratio in known_list:
            for idx in range(1, n):
                if str(dates[idx]) >= ex_d and str(dates[idx - 1]) < ex_d:
                    known_idx_ratios[idx] = float(ratio)
                    break

    cum_factor = 1.0
    cooldown = 0
    for i in range(n - 1, 0, -1):
        if i in known_idx_ratios:
            cum_factor *= known_idx_ratios[i]
            cooldown = 8
            sh_hist[i - 1] = round(latest_sh / cum_factor, 2)
            continue
        if cooldown > 0:
            cooldown -= 1
            sh_hist[i - 1] = round(latest_sh / cum_factor, 2)
            continue
        c_prev = close_arr[i - 1]
        c_curr = close_arr[i]
        if c_prev and c_curr and min(c_prev, c_curr) >= 25:
            ratio = c_prev / c_curr
            if ratio >= 1.75:
                w_before = [x for x in close_arr[max(0, i - 5):i] if x and x > 0]
                w_after = [x for x in close_arr[i:min(n, i + 5)] if x and x > 0]
                if len(w_before) >= 2 and len(w_after) >= 2:
                    med_ratio = float(np.median(w_before)) / float(np.median(w_after))
                    best_s = min(STANDARD_SPLITS, key=lambda s: abs(med_ratio - s) / s)
                    if abs(med_ratio - best_s) / best_s <= 0.18:
                        cum_factor *= best_s
                        cooldown = 5
        sh_hist[i - 1] = round(latest_sh / cum_factor, 2)
    return sh_hist


def sanitize_quarterly_profits(ni_arr, ref_mcap_miliar=None):
    """
    Audit #2: Validasi skala satuan laba kuartalan (Unit Scaling / Outlier Check).
    Mendeteksi & memperbaiki lonjakan 1.000x / 1.000.000x akibat kesalahan konversi satuan
    maupun pasangan kompensasi YTD (contoh: ANTM Q2-Q3 2023 +1.888.092,88 & -1.886.907,41).
    """
    arr = [float(x) if (x is not None and np.isfinite(x)) else None for x in ni_arr]
    valid = [abs(x) for x in arr if x is not None and x != 0]
    if len(valid) < 3:
        return arr

    sorted_v = sorted(valid)
    base_med = float(np.median(sorted_v[:max(3, (len(sorted_v) * 2) // 3)]))
    if base_med <= 0:
        return arr

    # 1. Perbaiki pasangan kompensasi YTD berlawanan tanda (+X diikuti -X)
    for i in range(len(arr) - 1):
        a, b = arr[i], arr[i + 1]
        if a is not None and b is not None and a * b < 0:
            if abs(a) > 20 * base_med and abs(b) > 20 * base_med:
                two_q_sum = a + b
                if abs(two_q_sum) <= 15 * base_med:
                    arr[i] = round(two_q_sum / 2.0, 2)
                    arr[i + 1] = round(two_q_sum / 2.0, 2)

    valid2 = sorted([abs(x) for x in arr if x is not None and x != 0])
    base_med = float(np.median(valid2[:max(3, (len(valid2) * 2) // 3)]))

    # 2a. Jika seluruh seri salah satuan (1.000x / 1.000.000x lebih besar dari Market Cap referensi)
    if ref_mcap_miliar and ref_mcap_miliar > 0 and base_med > max(2000.0, ref_mcap_miliar * 30.0):
        if 0.0001 <= (base_med / 1e6) <= ref_mcap_miliar * 25.0:
            arr = [round(v / 1e6, 2) if v is not None else None for v in arr]
            base_med = base_med / 1e6
        elif 0.001 <= (base_med / 1e3) <= ref_mcap_miliar * 25.0:
            arr = [round(v / 1e3, 2) if v is not None else None for v in arr]
            base_med = base_med / 1e3

    # 2b. Perbaiki lonjakan skala satuan 1.000x / 1.000.000x per kuartal
    for i, x in enumerate(arr):
        if x is None or x == 0:
            continue
        ratio = abs(x) / base_med
        if ratio > 15 or (ref_mcap_miliar and ref_mcap_miliar > 0 and abs(x) > max(5000.0, ref_mcap_miliar * 40.0)):
            if 0.03 <= abs(x / 1e6) / base_med <= 30 or (ref_mcap_miliar and abs(x / 1e6) <= ref_mcap_miliar * 25.0 and abs(x) > max(5000.0, ref_mcap_miliar * 400.0)):
                arr[i] = round(x / 1e6, 2)
            elif 0.03 <= abs(x / 1e3) / base_med <= 50 or (ref_mcap_miliar and abs(x / 1e3) <= ref_mcap_miliar * 25.0):
                arr[i] = round(x / 1e3, 2)
            elif ref_mcap_miliar and abs(x) > ref_mcap_miliar * 1.5:
                arr[i] = round(x / 1e3, 2)
    return arr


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

    # Audit #1 & #2: Bersihkan glitch harga split 1-3 hari, sesuaikan saham_beredar historis, & bersihkan outlier skala laba
    close = sanitize_split_price_glitches(close)
    last_valid_px = next((float(x) for x in reversed(close) if x and x > 0), 0.0)
    ref_mcap_miliar = (last_valid_px * latest_sh) / 1e9 if last_valid_px > 0 else None
    ni_arr = sanitize_quarterly_profits(ni_arr, ref_mcap_miliar)
    hist_shares = build_historical_shares_series(close, latest_sh, dates=dates, ticker=ticker)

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

    for idx_d, (d, p) in enumerate(zip(dates, close)):
        if p is None or p <= 0:
            continue

        # Geser jendela TTM bila tanggal bursa telah mencapai / melewati tanggal kuartal baru
        while (cur_ttm_idx + 1 < len(ttm_points) and d >= ttm_points[cur_ttm_idx + 1]['period']):
            cur_ttm_idx += 1

        cur_laba = ttm_points[cur_ttm_idx]['laba_idr']
        sh_day = hist_shares[idx_d] if idx_d < len(hist_shares) else latest_sh
        if cur_laba and cur_laba != 0:
            market_cap = p * sh_day
            pe = round(market_cap / cur_laba, 2)
            pe_records.append({
                'tanggal': d,
                'kode': ticker,
                'harga': p,
                'saham_beredar': sh_day,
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

    # Audit #3: Filter Kalender Hari Libur Bursa (buang tanggal dengan jumlah emiten < 500)
    if not args.ticker:
        day_counts = df_all.groupby('tanggal')['kode'].nunique()
        valid_days = set(day_counts[day_counts >= 500].index)
        dropped_days = sorted(set(day_counts.index) - valid_days)
        if dropped_days:
            print(f"[*] Audit #3: Membuang {len(dropped_days)} tanggal non-bursa (emiten < 500): {dropped_days}")
            df_all = df_all[df_all['tanggal'].isin(valid_days)].copy()

    all_out = os.path.join(args.output_dir, "pe_all_emiten.csv")
    df_all.to_csv(all_out, index=False)
    print(f"[✓] Data P/E seluruh emiten tersimpan di: {all_out} ({len(df_all):,} baris).")

    # Audit #5: Sinkronkan file PE_<TICKER>.csv yang sudah ada di output_dir agar selalu seragam dengan pe_all_emiten.csv
    for existing_single in glob.glob(os.path.join(args.output_dir, "PE_*.csv")):
        m_tkr = re.match(r'^PE_([A-Z0-9]+)\.csv$', os.path.basename(existing_single))
        if m_tkr:
            t_code = m_tkr.group(1)
            sub_t = df_all[df_all['kode'] == t_code]
            if not sub_t.empty:
                sub_t.to_csv(existing_single, index=False)

    # Hitung Agregat P/E Sektor & IHSG
    if args.calc_aggregates:
        print("[*] Menghitung P/E Sektor dan IHSG (Audit #4: Pemisahan Emiten Berlaba vs Semua Emiten)...")

        def get_sec(tkr):
            m = meta.get(tkr)
            return m.get('s', 'Unclassified') if m else 'Unclassified'

        df_all['sektor'] = df_all['kode'].apply(get_sec)
        df_prof = df_all[df_all['annual_laba_idr'] > 0].copy()

        # 1. P/E IHSG (Utama: Emiten Berlaba annual_laba_idr > 0 sesuai standar BEI/Bloomberg + kolom pe_all)
        ihsg_prof = df_prof.groupby('tanggal').agg(
            total_market_cap=('market_cap', 'sum'),
            total_laba=('annual_laba_idr', 'sum'),
            emiten_count=('kode', 'nunique')
        ).reset_index()
        ihsg_all = df_all.groupby('tanggal').agg(
            total_market_cap_all=('market_cap', 'sum'),
            total_laba_all=('annual_laba_idr', 'sum'),
            emiten_count_all=('kode', 'nunique')
        ).reset_index()
        ihsg_group = pd.merge(ihsg_prof, ihsg_all, on='tanggal', how='right')
        ihsg_group['pe_ihsg'] = (ihsg_group['total_market_cap'] / ihsg_group['total_laba']).round(2)
        ihsg_group['pe_profitable_only'] = ihsg_group['pe_ihsg']
        ihsg_group['pe_all'] = (ihsg_group['total_market_cap_all'] / ihsg_group['total_laba_all']).round(2)
        ihsg_out = os.path.join(args.output_dir, "pe_ihsg_harian.csv")
        ihsg_group.to_csv(ihsg_out, index=False)
        print(f"[✓] Data P/E IHSG tersimpan di: {ihsg_out} ({len(ihsg_group)} tanggal bursa).")

        # 2. P/E per Sektor (Utama: Emiten Berlaba annual_laba_idr > 0 + kolom pe_all)
        sec_prof = df_prof.groupby(['tanggal', 'sektor']).agg(
            total_market_cap=('market_cap', 'sum'),
            total_laba=('annual_laba_idr', 'sum'),
            emiten_count=('kode', 'nunique')
        ).reset_index()
        sec_all = df_all.groupby(['tanggal', 'sektor']).agg(
            total_market_cap_all=('market_cap', 'sum'),
            total_laba_all=('annual_laba_idr', 'sum'),
            emiten_count_all=('kode', 'nunique')
        ).reset_index()
        sector_group = pd.merge(sec_prof, sec_all, on=['tanggal', 'sektor'], how='right')
        sector_group['pe_sektor'] = (sector_group['total_market_cap'] / sector_group['total_laba']).round(2)
        sector_group['pe_profitable_only'] = sector_group['pe_sektor']
        sector_group['pe_all'] = (sector_group['total_market_cap_all'] / sector_group['total_laba_all']).round(2)
        sector_out = os.path.join(args.output_dir, "pe_sektor_harian.csv")
        sector_group.to_csv(sector_out, index=False)
        print(f"[✓] Data P/E Sektor tersimpan di: {sector_out} ({len(sector_group)} baris).")

        # Tahap 4: Step-Change Audit Guard & Automated Sanity Check (> 15% daily jump)
        df_sorted = df_all.sort_values(['kode', 'tanggal']).copy()
        df_sorted['prev_mcap'] = df_sorted.groupby('kode')['market_cap'].shift(1)
        df_sorted['mcap_ratio'] = df_sorted['market_cap'] / df_sorted['prev_mcap']
        step_anomalies = df_sorted[
            df_sorted['prev_mcap'].notna() &
            (df_sorted['prev_mcap'] > 0) &
            ((df_sorted['mcap_ratio'] < 0.4) | (df_sorted['mcap_ratio'] > 2.5))
        ][['tanggal', 'kode', 'sektor', 'prev_mcap', 'market_cap', 'mcap_ratio']]
        step_audit_out = os.path.join(args.output_dir, "audit_step_changes.csv")
        step_anomalies.to_csv(step_audit_out, index=False)
        print(f"[*] Step-Change Audit Guard: {len(step_anomalies)} kejadian market_cap di luar 0.4x-2.5x tercatat di {step_audit_out}.")

        jump_rows = []
        ihsg_s = ihsg_group.sort_values('tanggal').reset_index(drop=True)
        for i in range(1, len(ihsg_s)):
            p_prev, p_cur = ihsg_s.loc[i - 1, 'pe_ihsg'], ihsg_s.loc[i, 'pe_ihsg']
            if pd.notna(p_prev) and pd.notna(p_cur) and p_prev > 0:
                chg = abs(p_cur - p_prev) / p_prev
                if chg > 0.15:
                    jump_rows.append({'tanggal': ihsg_s.loc[i, 'tanggal'], 'kelompok': 'IHSG', 'pe_prev': p_prev, 'pe_cur': p_cur, 'pct_chg': round(chg * 100, 2)})

        for sec_name, grp in sector_group.sort_values(['sektor', 'tanggal']).groupby('sektor'):
            grp = grp.reset_index(drop=True)
            for i in range(1, len(grp)):
                p_prev, p_cur = grp.loc[i - 1, 'pe_sektor'], grp.loc[i, 'pe_sektor']
                if pd.notna(p_prev) and pd.notna(p_cur) and p_prev > 0:
                    chg = abs(p_cur - p_prev) / p_prev
                    if chg > 0.15:
                        jump_rows.append({'tanggal': grp.loc[i, 'tanggal'], 'kelompok': sec_name, 'pe_prev': p_prev, 'pe_cur': p_cur, 'pct_chg': round(chg * 100, 2)})

        jumps_out = os.path.join(args.output_dir, "audit_pe_jumps.csv")
        pd.DataFrame(jump_rows).to_csv(jumps_out, index=False)
        print(f"[*] Sanity Check (>15% daily PE jump): {len(jump_rows)} temuan tersimpan di {jumps_out}.")

    print("\n[✓] Selesai! Semua file CSV tersimpan di folder:", os.path.abspath(args.output_dir))

if __name__ == '__main__':
    main()

