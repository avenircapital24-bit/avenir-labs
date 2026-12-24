#!/usr/bin/env python3
"""
Avenir Research - Export Excel dengan Grafik P/BV (Emiten vs Sektor & IHSG)
Output default: storage/app/pbv_output/excel_charts/PBV_<TICKER>_with_chart.xlsx
"""

import os
import sys
import json
import argparse
import pandas as pd
import openpyxl
from openpyxl.chart import LineChart, Reference
from openpyxl.styles import Font, PatternFill, Alignment, Border, Side
from openpyxl.utils import get_column_letter


def load_benchmark_pbv_maps(output_base='storage/app/pbv_output', sector_js='storage/app/terminal/avenir-terminal-data.js', sector_master_json='resources/js/Composables/Watchlist/avenirSectorMaster.json'):
    """Memuat map PBV IHSG harian, PBV Sektor harian, dan mapping sektor emiten."""
    ihsg_map, sector_pbv_map, ticker_sector_map = {}, {}, {}

    ihsg_csv = os.path.join(output_base, 'pbv_ihsg_harian.csv')
    if os.path.exists(ihsg_csv):
        df_i = pd.read_csv(ihsg_csv)
        for _, r in df_i.iterrows():
            val = r.get('pbv_ihsg')
            if pd.notna(val):
                ihsg_map[str(r['tanggal'])] = round(float(val), 2)

    sec_csv = os.path.join(output_base, 'pbv_sektor_harian.csv')
    if os.path.exists(sec_csv):
        df_s = pd.read_csv(sec_csv)
        for _, r in df_s.iterrows():
            val = r.get('pbv_sektor')
            if pd.notna(val):
                sector_pbv_map[(str(r['tanggal']), str(r['sektor']))] = round(float(val), 2)

    if os.path.exists(sector_master_json):
        try:
            sec_json = json.load(open(sector_master_json, 'r', encoding='utf-8'))
            if isinstance(sec_json, dict):
                for tkr, s in sec_json.items():
                    ticker_sector_map[str(tkr).upper()] = str(s)
        except Exception:
            pass

    if os.path.exists(sector_js):
        try:
            import re
            text = open(sector_js, 'r', errors='ignore').read()
            m = re.search(r'window\.__TERMINAL_DB\s*=\s*(\{.+?\});', text, re.DOTALL)
            if m:
                db = json.loads(m.group(1))
                for x in db.get('iss', []):
                    if x.get('c') and x.get('s'):
                        ticker_sector_map[str(x['c']).upper()] = str(x['s'])
        except Exception:
            pass

    return ihsg_map, sector_pbv_map, ticker_sector_map


def create_pbv_excel_with_chart(df, ticker, output_path, ihsg_map=None, sector_pbv_map=None, ticker_sector=None):
    """Menulis file Excel PBV lengkap beserta Line Chart PBV Emiten vs Sektor & IHSG."""
    df = df.sort_values('tanggal').reset_index(drop=True)
    ihsg_map = ihsg_map or {}
    sector_pbv_map = sector_pbv_map or {}
    if 'pbv_sektor' not in df.columns:
        df['pbv_sektor'] = df['tanggal'].apply(
            lambda d: sector_pbv_map.get((str(d), ticker_sector), None) if ticker_sector else None
        )
    if 'pbv_ihsg' not in df.columns:
        df['pbv_ihsg'] = df['tanggal'].apply(lambda d: ihsg_map.get(str(d), None))

    wb = openpyxl.Workbook()
    ws = wb.active
    ws.title = f"PBV {ticker}"

    headers = [
        'tanggal', 'kode', 'harga', 'saham_beredar',
        'tahun_laporan', 'ekuitas_idr', 'Market cap', 'PBV',
        'PBV Sektor', 'PBV IHSG',
    ]
    ws.append(headers)

    header_fill = PatternFill(start_color="1B5E20", end_color="1B5E20", fill_type="solid")
    header_font = Font(name="Calibri", size=11, bold=True, color="FFFFFF")
    thin_border = Border(
        left=Side(style='thin', color='D9D9D9'),
        right=Side(style='thin', color='D9D9D9'),
        top=Side(style='thin', color='D9D9D9'),
        bottom=Side(style='thin', color='D9D9D9'),
    )

    for col_idx in range(1, len(headers) + 1):
        cell = ws.cell(row=1, column=col_idx)
        cell.fill = header_fill
        cell.font = header_font
        cell.alignment = Alignment(horizontal="center", vertical="center")
        cell.border = thin_border

    for _, row in df.iterrows():
        tgl = str(row['tanggal'])
        tahun_laporan = int(tgl[:4]) if len(tgl) >= 4 and tgl[:4].isdigit() else ''
        pbv_sec_val = row.get('pbv_sektor')
        pbv_ihsg_val = row.get('pbv_ihsg')
        ws.append([
            tgl,
            str(row['kode']),
            float(row['harga']),
            float(row['saham_beredar']),
            tahun_laporan,
            float(row['ekuitas_idr']),
            float(row['market_cap']),
            float(row['pbv']),
            float(pbv_sec_val) if pd.notna(pbv_sec_val) else None,
            float(pbv_ihsg_val) if pd.notna(pbv_ihsg_val) else None,
        ])

    total_rows = len(df)
    for r_idx in range(2, total_rows + 2):
        ws.cell(row=r_idx, column=1).alignment = Alignment(horizontal="center")
        ws.cell(row=r_idx, column=2).alignment = Alignment(horizontal="center")
        ws.cell(row=r_idx, column=3).number_format = "#,##0.000"
        ws.cell(row=r_idx, column=4).number_format = "#,##0.00"
        ws.cell(row=r_idx, column=5).alignment = Alignment(horizontal="center")
        ws.cell(row=r_idx, column=6).number_format = "#,##0.00"
        ws.cell(row=r_idx, column=7).number_format = "#,##0.00"
        ws.cell(row=r_idx, column=8).number_format = "0.00"
        ws.cell(row=r_idx, column=9).number_format = "0.00"
        ws.cell(row=r_idx, column=10).number_format = "0.00"
        for c_idx in range(1, 11):
            ws.cell(row=r_idx, column=c_idx).border = thin_border

    chart = LineChart()
    chart.title = f"PBV {ticker}" + (f" vs Sektor ({ticker_sector}) & IHSG" if ticker_sector else " vs IHSG")
    chart.style = 13
    chart.y_axis.title = "PBV"
    chart.x_axis.number_format = "yyyy-mm-dd"
    chart.x_axis.majorTimeUnit = "days"
    chart.legend.position = "b"
    chart.width = 20
    chart.height = 13

    data_ref = Reference(ws, min_col=8, max_col=10, min_row=1, max_row=total_rows + 1)
    cats_ref = Reference(ws, min_col=1, min_row=2, max_row=total_rows + 1)
    chart.add_data(data_ref, titles_from_data=True)
    chart.set_categories(cats_ref)

    colors = ["2962FF", "E67E22", "2E7D32"]
    widths = [25000, 18000, 18000]
    for idx_s, s_obj in enumerate(chart.series):
        s_obj.graphicalProperties.line.solidFill = colors[idx_s % len(colors)]
        s_obj.graphicalProperties.line.width = widths[idx_s % len(widths)]
        s_obj.smooth = False

    ws.add_chart(chart, "L3")

    for col in ws.columns:
        if col[0].column > 10:
            break
        max_len = max(len(str(cell.value or '')) for cell in col)
        ws.column_dimensions[get_column_letter(col[0].column)].width = max(max_len + 3, 13)

    os.makedirs(os.path.dirname(os.path.abspath(output_path)), exist_ok=True)
    wb.save(output_path)
    print(f"[✓] Berhasil membuat file Excel P/BV dengan grafik: {output_path}")


def main():
    parser = argparse.ArgumentParser(description="Export Excel + Grafik P/BV (Emiten vs Sektor & IHSG)")
    parser.add_argument('--ticker', type=str, default=None, help="Kode emiten spesifik (misal: MDKA)")
    parser.add_argument('--all', action='store_true', help="Generate file Excel + Grafik untuk SEMUA emiten")
    parser.add_argument('--output-dir', type=str, default='storage/app/pbv_output/excel_charts', help="Folder output Excel")
    args = parser.parse_args()

    ihsg_map, sector_pbv_map, ticker_sector_map = load_benchmark_pbv_maps()
    all_csv = 'storage/app/pbv_output/pbv_all_emiten.csv'

    if args.all:
        if not os.path.exists(all_csv):
            print(f"[!] File {all_csv} belum ada. Jalankan generate_pbv_series.py terlebih dahulu.")
            return
        df_all = pd.read_csv(all_csv)
        tickers = sorted(df_all['kode'].unique())
        print(f"[*] Memulai batch export Excel + Grafik P/BV untuk {len(tickers)} emiten...")
        for idx, t in enumerate(tickers, 1):
            sub_df = df_all[df_all['kode'] == t].copy()
            if not sub_df.empty:
                out_xlsx = os.path.join(args.output_dir, f"PBV_{t}_with_chart.xlsx")
                create_pbv_excel_with_chart(sub_df, t, out_xlsx, ihsg_map, sector_pbv_map, ticker_sector_map.get(str(t).upper()))
            if idx % 50 == 0 or idx == len(tickers):
                print(f"    -> Progress: {idx}/{len(tickers)} file Excel P/BV selesai dibuat.")
        print(f"\n[✓] Selesai! {len(tickers)} file Excel + Grafik P/BV berhasil dibuat di: {os.path.abspath(args.output_dir)}")
        return

    ticker = (args.ticker or 'MDKA').upper()
    csv_path = f"storage/app/pbv_output/PBV_{ticker}.csv"
    if os.path.exists(csv_path):
        df = pd.read_csv(csv_path)
    elif os.path.exists(all_csv):
        df_all = pd.read_csv(all_csv)
        df = df_all[df_all['kode'] == ticker].copy()
    else:
        print(f"[!] Data P/BV untuk {ticker} belum ada. Jalankan generate_pbv_series.py dulu.")
        return

    out_xlsx = os.path.join(args.output_dir, f"PBV_{ticker}_with_chart.xlsx")
    create_pbv_excel_with_chart(df, ticker, out_xlsx, ihsg_map, sector_pbv_map, ticker_sector_map.get(ticker))


if __name__ == '__main__':
    main()

