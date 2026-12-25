#!/usr/bin/env python3
"""
================================================================================
Avenir Research - Export Excel dengan Grafik P/E Otomatis di Sisi Kanan
================================================================================
Menghasilkan file Excel (.xlsx) dengan:
  - Tabel data harian lengkap di sisi kiri (Tanggal, Kode, Harga, Saham Beredar,
    Tahun Laporan, Laba TTM, Market Cap, PE).
  - Grafik garis (Line Chart) interaktif native Excel/Google Sheets di sisi kanan
    (persis seperti tampilan pada Google Spreadsheet acuan).

Penggunaan:
  1. Satu emiten spesifik:
     python3 scripts/python/export_pe_excel.py --ticker PTBA
  2. Emiten lain (misal: BBCA, ADRO, AADI):
     python3 scripts/python/export_pe_excel.py --ticker BBCA
  3. Menggunakan file CSV yang sudah ada:
     python3 scripts/python/export_pe_excel.py --csv storage/app/pe_output/PE_PTBA.csv
================================================================================
"""

import os
import sys
import json
import glob
import argparse
import pandas as pd
import openpyxl
from openpyxl.chart import LineChart, Reference
from openpyxl.styles import Font, PatternFill, Alignment, Border, Side
from openpyxl.utils import get_column_letter

# Import generator function
sys.path.append(os.path.dirname(__file__))
try:
    from generate_pe_series import calculate_emiten_pe, extract_issuer_meta
except ImportError:
    pass

def load_benchmark_pe_maps(output_base='storage/app/pe_output'):
    """Memuat map PE IHSG harian, PE Sektor harian, dan mapping sektor emiten."""
    ihsg_map = {}
    sector_pe_map = {}
    ticker_sector_map = {}

    ihsg_csv = os.path.join(output_base, 'pe_ihsg_harian.csv')
    if os.path.exists(ihsg_csv):
        df_i = pd.read_csv(ihsg_csv)
        for _, r in df_i.iterrows():
            val = r.get('pe_ihsg')
            if pd.notna(val):
                ihsg_map[str(r['tanggal'])] = round(float(val), 2)

    sec_csv = os.path.join(output_base, 'pe_sektor_harian.csv')
    if os.path.exists(sec_csv):
        df_s = pd.read_csv(sec_csv)
        for _, r in df_s.iterrows():
            val = r.get('pe_sektor')
            if pd.notna(val):
                sector_pe_map[(str(r['tanggal']), str(r['sektor']))] = round(float(val), 2)

    try:
        meta = extract_issuer_meta()
        for tkr, info in meta.items():
            if info.get('s'):
                ticker_sector_map[str(tkr).upper()] = str(info['s'])
    except Exception:
        pass

    return ihsg_map, sector_pe_map, ticker_sector_map

def create_excel_with_chart(df, ticker, output_path, ihsg_map=None, sector_pe_map=None, ticker_sector=None):
    wb = openpyxl.Workbook()
    ws = wb.active
    ws.title = f"PE {ticker}"
    ws.views.sheetView[0].showGridLines = True

    df = df.copy()
    # Standarisasi kolom seperti spreadsheet owner
    if 'tahun_laporan' not in df.columns and 'tanggal' in df.columns:
        df['tahun_laporan'] = df['tanggal'].apply(lambda d: int(str(d)[:4]) if str(d)[:4].isdigit() else 2026)

    ihsg_map = ihsg_map or {}
    sector_pe_map = sector_pe_map or {}

    if 'pe_sektor' not in df.columns:
        df['pe_sektor'] = df['tanggal'].apply(
            lambda d: sector_pe_map.get((str(d), ticker_sector), None) if ticker_sector else None
        )
    if 'pe_ihsg' not in df.columns:
        df['pe_ihsg'] = df['tanggal'].apply(lambda d: ihsg_map.get(str(d), None))

    # 1. Tulis Header
    headers = [
        'tanggal', 'kode', 'harga', 'saham_beredar',
        'tahun_laporan', 'annual_laba_idr', 'Market cap', 'PE',
        'PE Sektor', 'PE IHSG'
    ]
    ws.append(headers)

    header_fill = PatternFill(start_color="1B5E20", end_color="1B5E20", fill_type="solid")
    header_font = Font(name="Calibri", size=11, bold=True, color="FFFFFF")

    for col_num in range(1, len(headers) + 1):
        cell = ws.cell(row=1, column=col_num)
        cell.fill = header_fill
        cell.font = header_font
        cell.alignment = Alignment(horizontal="center", vertical="center")

    # 2. Tulis Data Rows
    thin_border = Border(
        left=Side(style='thin', color='E0E0E0'),
        right=Side(style='thin', color='E0E0E0'),
        top=Side(style='thin', color='E0E0E0'),
        bottom=Side(style='thin', color='E0E0E0')
    )

    for _, row in df.iterrows():
        pe_sec_val = row.get('pe_sektor')
        pe_ihsg_val = row.get('pe_ihsg')
        row_vals = [
            str(row.get('tanggal', '')),
            str(row.get('kode', ticker)),
            int(row.get('harga', 0)),
            float(row.get('saham_beredar', 0)),
            int(row.get('tahun_laporan', 0)),
            float(row.get('annual_laba_idr', 0)),
            float(row.get('market_cap', 0)),
            float(row.get('pe', 0)),
            float(pe_sec_val) if pd.notna(pe_sec_val) else None,
            float(pe_ihsg_val) if pd.notna(pe_ihsg_val) else None,
        ]
        ws.append(row_vals)
        cur_row = ws.max_row
        
        # Format angka
        ws.cell(row=cur_row, column=1).alignment = Alignment(horizontal="center")
        ws.cell(row=cur_row, column=2).alignment = Alignment(horizontal="center")
        ws.cell(row=cur_row, column=3).number_format = '#,##0'
        ws.cell(row=cur_row, column=4).number_format = '#,##0.00'
        ws.cell(row=cur_row, column=5).alignment = Alignment(horizontal="center")
        ws.cell(row=cur_row, column=6).number_format = '#,##0.00'
        ws.cell(row=cur_row, column=7).number_format = '#,##0.00'
        ws.cell(row=cur_row, column=8).number_format = '0.00'
        ws.cell(row=cur_row, column=9).number_format = '0.00'
        ws.cell(row=cur_row, column=10).number_format = '0.00'

        for c_i in range(1, 11):
            ws.cell(row=cur_row, column=c_i).border = thin_border
            ws.cell(row=cur_row, column=c_i).font = Font(name="Calibri", size=10)

    total_rows = len(df)

    # 3. Buat Line Chart di Sisi Kanan (Kolom L baris 3) membandingkan PE Emiten vs PE Sektor vs PE IHSG
    chart = LineChart()
    chart.title = f"PE {ticker}" + (f" vs Sektor ({ticker_sector}) & IHSG" if ticker_sector else " vs IHSG")
    chart.style = 13
    chart.y_axis.title = "PE"
    chart.x_axis.number_format = "yyyy-mm-dd"
    chart.x_axis.majorTimeUnit = "days"
    chart.width = 20
    chart.height = 13

    # Data PE, PE Sektor, PE IHSG di kolom 8..10 (baris 1 s/d total_rows + 1)
    data_ref = Reference(ws, min_col=8, max_col=10, min_row=1, max_row=total_rows + 1)
    # Kategori Tanggal di kolom 1 (baris 2 s/d total_rows + 1)
    cats_ref = Reference(ws, min_col=1, min_row=2, max_row=total_rows + 1)

    chart.add_data(data_ref, titles_from_data=True)
    chart.set_categories(cats_ref)

    # Styling 3 garis: Biru (Emiten), Oranye (Sektor), Hijau (IHSG)
    colors = ["2962FF", "E67E22", "2E7D32"]
    widths = [25000, 18000, 18000]
    for idx_s, s_obj in enumerate(chart.series):
        s_obj.graphicalProperties.line.solidFill = colors[idx_s % len(colors)]
        s_obj.graphicalProperties.line.width = widths[idx_s % len(widths)]
        s_obj.smooth = False

    # Tempel chart di samping tabel (sel L3)
    ws.add_chart(chart, "L3")

    # 4. Auto-lebar kolom
    for col in ws.columns:
        if col[0].column > 10:
            break
        max_len = max(len(str(cell.value or '')) for cell in col)
        col_letter = get_column_letter(col[0].column)
        ws.column_dimensions[col_letter].width = max(max_len + 3, 13)

    os.makedirs(os.path.dirname(os.path.abspath(output_path)), exist_ok=True)
    wb.save(output_path)
    print(f"[✓] Berhasil membuat file Excel dengan grafik: {output_path}")

def main():
    parser = argparse.ArgumentParser(description="Export P/E ke Excel dengan Grafik Otomatis")
    parser.add_argument('--ticker', type=str, default=None, help="Kode emiten (misal: PTBA), atau kosongkan / '--all' untuk semua emiten")
    parser.add_argument('--all', action='store_true', default=False, help="Generate file Excel untuk seluruh emiten bursa")
    parser.add_argument('--csv', type=str, default=None, help="Path ke file pe_all_emiten.csv jika sudah ada (membuat proses jauh lebih cepat)")
    parser.add_argument('--output-dir', type=str, default='storage/app/pe_output/excel_charts', help="Direktori output Excel")
    args = parser.parse_args()

    os.makedirs(args.output_dir, exist_ok=True)
    ihsg_map, sector_pe_map, ticker_sector_map = load_benchmark_pe_maps()

    # 1. Mode Semua Emiten (jika --all atau --ticker tidak diisi)
    is_all_mode = args.all or (args.ticker is None or args.ticker.upper() == 'ALL')

    if is_all_mode:
        print("[*] MODE GENERATE SEMUA EMITEN TERPILIH...")
        # Cek apakah pe_all_emiten.csv sudah ada agar tidak perlu kalkulasi ulang 985 emiten dari nol
        default_csv = args.csv or 'storage/app/pe_output/pe_all_emiten.csv'
        if os.path.exists(default_csv):
            print(f"[*] Membaca dataset gabungan dari: {default_csv} ...")
            df_all = pd.read_csv(default_csv)
            grouped = df_all.groupby('kode')
            total = len(grouped)
            print(f"[*] Menemukan {total} emiten. Mulai membuat file Excel + Chart per emiten...")
            count = 0
            for ticker, sub_df in grouped:
                count += 1
                out_xlsx = os.path.join(args.output_dir, f"PE_{ticker}_with_chart.xlsx")
                create_excel_with_chart(sub_df, ticker, out_xlsx, ihsg_map, sector_pe_map, ticker_sector_map.get(str(ticker).upper()))
                if count % 50 == 0 or count == total:
                    print(f"    -> Progress: {count}/{total} file Excel selesai dibuat.")
            print(f"\n[✓] Selesai! {count} file Excel + Grafik berhasil dibuat di: {os.path.abspath(args.output_dir)}")
            return
        else:
            # Jika belum ada file CSV gabungan, baca langsung dari terminal-data
            meta = extract_issuer_meta()
            files = glob.glob('storage/app/terminal/terminal-data/*.json')
            all_tickers = sorted([os.path.basename(f).replace('.json', '').upper() for f in files if not f.endswith('db.json')])
            total = len(all_tickers)
            print(f"[*] Memproses {total} emiten dari terminal-data...")
            count = 0
            for idx, ticker in enumerate(all_tickers, 1):
                rows = calculate_emiten_pe(ticker, 'storage/app/terminal/terminal-data', meta)
                if rows:
                    count += 1
                    sub_df = pd.DataFrame(rows)
                    out_xlsx = os.path.join(args.output_dir, f"PE_{ticker}_with_chart.xlsx")
                    create_excel_with_chart(sub_df, ticker, out_xlsx, ihsg_map, sector_pe_map, ticker_sector_map.get(str(ticker).upper()))
                if idx % 50 == 0 or idx == total:
                    print(f"    -> Progress: {idx}/{total} emiten diproses ({count} file dibuat).")
            print(f"\n[✓] Selesai! {count} file Excel + Grafik berhasil dibuat di: {os.path.abspath(args.output_dir)}")
            return

    # 2. Mode Satu Emiten Spesifik (Audit #5: Prioritaskan pe_all_emiten.csv agar selalu konsisten dengan tabel agregat)
    ticker = args.ticker.upper()
    out_xlsx = os.path.join(args.output_dir, f"PE_{ticker}_with_chart.xlsx")

    all_csv = 'storage/app/pe_output/pe_all_emiten.csv'
    if args.csv and os.path.exists(args.csv):
        print(f"[*] Membaca data dari CSV: {args.csv}")
        df = pd.read_csv(args.csv)
        if 'kode' in df.columns:
            sub = df[df['kode'] == ticker]
            if len(sub) > 0:
                df = sub
    elif os.path.exists(all_csv):
        print(f"[*] Membaca data {ticker} dari master CSV: {all_csv}")
        df_all = pd.read_csv(all_csv)
        sub = df_all[df_all['kode'] == ticker]
        if len(sub) > 0:
            df = sub
        else:
            meta = extract_issuer_meta()
            rows = calculate_emiten_pe(ticker, 'storage/app/terminal/terminal-data', meta)
            if not rows:
                print(f"[!] Gagal: Data untuk {ticker} tidak ditemukan.")
                return
            df = pd.DataFrame(rows)
    else:
        meta = extract_issuer_meta()
        rows = calculate_emiten_pe(ticker, 'storage/app/terminal/terminal-data', meta)
        if not rows:
            print(f"[!] Gagal: Data untuk {ticker} tidak ditemukan.")
            return
        df = pd.DataFrame(rows)

    create_excel_with_chart(df, ticker, out_xlsx, ihsg_map, sector_pe_map, ticker_sector_map.get(ticker))

if __name__ == '__main__':
    main()

