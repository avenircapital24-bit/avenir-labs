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

def create_excel_with_chart(df, ticker, output_path):
    wb = openpyxl.Workbook()
    ws = wb.active
    ws.title = f"PE {ticker}"
    ws.views.sheetView[0].showGridLines = True

    # Standarisasi kolom seperti spreadsheet owner
    # Pastikan ada tahun_laporan
    if 'tahun_laporan' not in df.columns and 'tanggal' in df.columns:
        df['tahun_laporan'] = df['tanggal'].apply(lambda d: int(str(d)[:4]) if str(d)[:4].isdigit() else 2026)

    cols_order = ['tanggal', 'kode', 'harga', 'saham_beredar', 'tahun_laporan', 'annual_laba_idr', 'market_cap', 'pe']
    existing_cols = [c for c in cols_order if c in df.columns]
    df = df[existing_cols]

    # 1. Tulis Header
    headers = [
        'tanggal', 'kode', 'harga', 'saham_beredar',
        'tahun_laporan', 'annual_laba_idr', 'Market cap', 'PE'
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

    for r_idx, row in df.iterrows():
        row_vals = [
            str(row.get('tanggal', '')),
            str(row.get('kode', ticker)),
            int(row.get('harga', 0)),
            float(row.get('saham_beredar', 0)),
            int(row.get('tahun_laporan', 0)),
            float(row.get('annual_laba_idr', 0)),
            float(row.get('market_cap', 0)),
            float(row.get('pe', 0))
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

        for c_i in range(1, 9):
            ws.cell(row=cur_row, column=c_i).border = thin_border
            ws.cell(row=cur_row, column=c_i).font = Font(name="Calibri", size=10)

    total_rows = len(df)

    # 3. Buat Line Chart di Sisi Kanan (Kolom J baris 3)
    chart = LineChart()
    chart.title = "PE"
    chart.style = 13
    chart.y_axis.title = "PE"
    chart.x_axis.number_format = "yyyy-mm-dd"
    chart.x_axis.majorTimeUnit = "days"
    chart.width = 18
    chart.height = 12

    # Data PE di kolom 8 (baris 1 s/d total_rows + 1)
    data_ref = Reference(ws, min_col=8, min_row=1, max_row=total_rows + 1)
    # Kategori Tanggal di kolom 1 (baris 2 s/d total_rows + 1)
    cats_ref = Reference(ws, min_col=1, min_row=2, max_row=total_rows + 1)

    chart.add_data(data_ref, titles_from_data=True)
    chart.set_categories(cats_ref)

    # Styling garis biru
    if chart.series:
        s1 = chart.series[0]
        s1.graphicalProperties.line.solidFill = "2962FF"
        s1.graphicalProperties.line.width = 25000  # 2.5pt
        s1.smooth = False

    # Tempel chart di samping tabel (sel J3)
    ws.add_chart(chart, "J3")

    # 4. Auto-lebar kolom
    for col in ws.columns:
        if col[0].column > 8:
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
                create_excel_with_chart(sub_df, ticker, out_xlsx)
                if count % 50 == 0 or count == total:
                    print(f"    -> Progress: {count}/{total} file Excel selesai dibuat.")
            print(f"\n[✓] Selesai! {count} file Excel + Grafik berhasil dibuat di: {os.path.abspath(args.output_dir)}")
            return
        else:
            # Jika belum ada file CSV gabungan, baca langsung dari terminal-data
            meta = extract_issuer_meta()
            files = glob.glob('public/js/terminal-data/*.json')
            all_tickers = sorted([os.path.basename(f).replace('.json', '').upper() for f in files if not f.endswith('db.json')])
            total = len(all_tickers)
            print(f"[*] Memproses {total} emiten dari terminal-data...")
            count = 0
            for idx, ticker in enumerate(all_tickers, 1):
                rows = calculate_emiten_pe(ticker, 'public/js/terminal-data', meta)
                if rows:
                    count += 1
                    sub_df = pd.DataFrame(rows)
                    out_xlsx = os.path.join(args.output_dir, f"PE_{ticker}_with_chart.xlsx")
                    create_excel_with_chart(sub_df, ticker, out_xlsx)
                if idx % 50 == 0 or idx == total:
                    print(f"    -> Progress: {idx}/{total} emiten diproses ({count} file dibuat).")
            print(f"\n[✓] Selesai! {count} file Excel + Grafik berhasil dibuat di: {os.path.abspath(args.output_dir)}")
            return

    # 2. Mode Satu Emiten Spesifik
    ticker = args.ticker.upper()
    out_xlsx = os.path.join(args.output_dir, f"PE_{ticker}_with_chart.xlsx")

    # Jika user menyediakan CSV atau file CSV emiten sudah ada di storage
    csv_candidate = args.csv or os.path.join('storage/app/pe_output', f"PE_{ticker}.csv")
    if csv_candidate and os.path.exists(csv_candidate):
        print(f"[*] Membaca data dari CSV: {csv_candidate}")
        df = pd.read_csv(csv_candidate)
        if 'kode' in df.columns:
            sub = df[df['kode'] == ticker]
            if len(sub) > 0:
                df = sub
    else:
        # Coba cek dari pe_all_emiten.csv
        all_csv = 'storage/app/pe_output/pe_all_emiten.csv'
        if os.path.exists(all_csv):
            df_all = pd.read_csv(all_csv)
            sub = df_all[df_all['kode'] == ticker]
            if len(sub) > 0:
                df = sub
            else:
                meta = extract_issuer_meta()
                rows = calculate_emiten_pe(ticker, 'public/js/terminal-data', meta)
                if not rows:
                    print(f"[!] Gagal: Data untuk {ticker} tidak ditemukan.")
                    return
                df = pd.DataFrame(rows)
        else:
            meta = extract_issuer_meta()
            rows = calculate_emiten_pe(ticker, 'public/js/terminal-data', meta)
            if not rows:
                print(f"[!] Gagal: Data untuk {ticker} tidak ditemukan.")
                return
            df = pd.DataFrame(rows)

    create_excel_with_chart(df, ticker, out_xlsx)

if __name__ == '__main__':
    main()

