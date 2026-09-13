#!/usr/bin/env python3
import sys
import os
import re
import json
import shutil
import tempfile
import openpyxl

import zipfile

def parse_idx_xbrl_file(filepath, original_filename=None):
    if not os.path.exists(filepath):
        return {"error": f"File not found: {filepath}"}
        
    file_size = os.path.getsize(filepath)
    if file_size < 1024:
        return {"error": f"File Excel corrupt / terpotong (ukuran file hanya {file_size} bytes). Silakan download ulang file resmi dari website IDX."}
        
    filename_to_match = original_filename or os.path.basename(filepath)
    match = re.search(r'FinancialStatement-(\d{4})-(III|IV|II|I|1|2|3|4|TAHUNAN|FY)-([A-Z0-9]+)\.xlsx', filename_to_match, re.IGNORECASE)
    
    year_from_fn = int(match.group(1)) if match else None
    q_raw_fn = match.group(2).upper() if match else None
    ticker_from_fn = match.group(3).upper() if match else None
    
    q_map = {'I': 'Q1', '1': 'Q1', 'II': 'Q2', '2': 'Q2', 'III': 'Q3', '3': 'Q3', 'IV': 'Q4', '4': 'Q4', 'TAHUNAN': 'Q4', 'FY': 'Q4'}
    quarter_from_fn = q_map.get(q_raw_fn) if q_raw_fn else None

    # Handle openpyxl extension & zip file issue
    tmp_file = None
    target_path = filepath
    if zipfile.is_zipfile(filepath):
        try:
            tmp_dir = tempfile.gettempdir()
            with zipfile.ZipFile(filepath, 'r') as z:
                xlsx_files = [f for f in z.namelist() if f.lower().endswith('.xlsx') and not os.path.basename(f).startswith('._')]
                if xlsx_files:
                    extracted = z.extract(xlsx_files[0], tmp_dir)
                    tmp_file = extracted
                    target_path = extracted
        except Exception as e:
            return {"error": f"Failed to extract zip file: {str(e)}"}
    elif not filepath.lower().endswith('.xlsx'):
        tmp_dir = tempfile.gettempdir()
        tmp_file = os.path.join(tmp_dir, f"idx_parse_{os.path.basename(filepath)}.xlsx")
        shutil.copyfile(filepath, tmp_file)
        target_path = tmp_file

    try:
        # Optimized read_only=True & keep_links=False for maximum speed and minimum memory
        wb = openpyxl.load_workbook(target_path, data_only=True, read_only=True, keep_links=False)
    except Exception as e:
        if tmp_file and os.path.exists(tmp_file):
            os.remove(tmp_file)
        return {"error": f"Failed to load workbook: {str(e)}"}
    
    info_map = {}
    if '1000000' in wb.sheetnames:
        ws = wb['1000000']
        for row in ws.iter_rows(values_only=True):
            if not row or not row[0]: continue
            k = str(row[0]).strip()
            v = row[1] if len(row) > 1 else None
            if k and v is not None:
                info_map[k] = v

    if tmp_file and os.path.exists(tmp_file):
        os.remove(tmp_file)

    # Extract ticker, year, quarter from info_map or filename fallback
    ticker = ticker_from_fn or info_map.get('Kode entitas') or info_map.get('Kode emiten')
    
    # Year from Tanggal akhir periode berjalan e.g. "2026-03-31" or year_from_fn
    dt_end = str(info_map.get('Tanggal akhir periode berjalan') or '')
    year_match = re.search(r'(\d{4})', dt_end)
    year = int(year_match.group(1)) if year_match else year_from_fn
    
    # Quarter from Periode penyampaian laporan keuangan or quarter_from_fn
    period_str = str(info_map.get('Periode penyampaian laporan keuangan') or '').lower()
    quarter = quarter_from_fn or 'Q1'
    if 'kuartal iii' in period_str or 'third quarter' in period_str:
        quarter = 'Q3'
    elif 'tahunan' in period_str or 'kuartal iv' in period_str or 'fourth quarter' in period_str:
        quarter = 'Q4'
    elif 'kuartal ii' in period_str or 'second quarter' in period_str:
        quarter = 'Q2'
    elif 'kuartal i' in period_str or 'first quarter' in period_str:
        quarter = 'Q1'

    currency = info_map.get('Mata uang pelaporan') or 'IDR'
    unit_str = info_map.get('Pembulatan yang digunakan dalam menyajikan jumlah dalam laporan keuangan') or ''
    
    unit_multiplier = 1.0
    unit_lower = str(unit_str).lower()
    if 'ribu' in unit_lower or 'thousand' in unit_lower:
        unit_multiplier = 1000.0
    elif 'juta' in unit_lower or 'million' in unit_lower:
        unit_multiplier = 1000000.0
    elif 'miliar' in unit_lower or 'billion' in unit_lower:
        unit_multiplier = 1000000000.0
        
    def extract_sheet_items(sheet_prefix_list):
        items = {}
        for sname in wb.sheetnames:
            if any(sname.startswith(p) for p in sheet_prefix_list):
                ws = wb[sname]
                for row in ws.iter_rows(values_only=True):
                    if not row: continue
                    lbl_id = str(row[0] or '').strip()
                    val_curr = row[1] if len(row) > 1 else None
                    val_prior = row[2] if len(row) > 2 else None
                    lbl_en = str(row[3] or '').strip() if len(row) > 3 else ''
                    if lbl_id and (isinstance(val_curr, (int, float)) or isinstance(val_prior, (int, float))):
                        items[lbl_id] = {'curr': val_curr, 'prior': val_prior, 'en': lbl_en}
        return items

    bs_prefixes = [f'{i}21' for i in range(1, 10)] + [f'{i}22' for i in range(1, 10)]
    is_prefixes = [f'{i}31' for i in range(1, 10)] + [f'{i}32' for i in range(1, 10)]
    cf_prefixes = [f'{i}51' for i in range(1, 10)] + [f'{i}52' for i in range(1, 10)]

    bs_items = extract_sheet_items(bs_prefixes)
    is_items = extract_sheet_items(is_prefixes)
    cf_items = extract_sheet_items(cf_prefixes)
    
    def get_val_exact(items_dict, exact_list, is_curr=True):
        for k in exact_list:
            if k in items_dict:
                v = items_dict[k]['curr'] if is_curr else items_dict[k]['prior']
                if isinstance(v, (int, float)):
                    return float(v) * unit_multiplier
        # Fallback substring search
        for k in exact_list:
            for item_k, item_v in items_dict.items():
                if k.lower() in item_k.lower():
                    v = item_v['curr'] if is_curr else item_v['prior']
                    if isinstance(v, (int, float)):
                        return float(v) * unit_multiplier
        return None

    revenue = get_val_exact(is_items, ['Penjualan dan pendapatan usaha', 'Pendapatan usaha', 'Pendapatan operasional', 'Penjualan'])
    gross_profit = get_val_exact(is_items, ['Jumlah laba bruto', 'Laba bruto'])
    op_profit = get_val_exact(is_items, ['Jumlah laba (rugi) usaha', 'Laba (rugi) usaha', 'Jumlah laba (rugi) operasional', 'Laba (rugi) operasional', 'Operating profit', 'Operating income'])
    profit_before_tax = get_val_exact(is_items, ['Jumlah laba (rugi) sebelum pajak penghasilan', 'Laba (rugi) sebelum pajak penghasilan', 'Jumlah laba (rugi) sebelum pajak', 'Laba (rugi) sebelum pajak', 'Profit (loss) before tax'])
    if profit_before_tax is None and op_profit is not None:
        profit_before_tax = op_profit
        
    net_profit = get_val_exact(is_items, ['Jumlah laba (rugi) periode berjalan', 'Jumlah laba (rugi)', 'Laba (rugi) periode berjalan'])
    net_profit_parent = get_val_exact(is_items, ['Laba (rugi) yang dapat diatribusikan ke entitas induk', 'Laba (rugi) yang dapat diatribusikan kepada pemilik entitas induk', 'Jumlah laba yang diatribusikan kepada entitas induk']) or net_profit
    
    selling_expenses = get_val_exact(is_items, ['Beban penjualan', 'Beban pemasaran', 'Selling expenses', 'Marketing expenses'])
    general_admin_expenses = get_val_exact(is_items, ['Beban umum dan administrasi', 'General and administrative expenses', 'Administrative expenses'])
    interest_expense = get_val_exact(is_items, ['Beban bunga dan keuangan', 'Beban bunga', 'Beban keuangan', 'Interest and finance costs', 'Finance costs', 'Beban pendanaan'])

    if op_profit is None and gross_profit is not None:
        sell_val = abs(selling_expenses or 0)
        ga_val = abs(general_admin_expenses or 0)
        if sell_val > 0 or ga_val > 0:
            op_profit = gross_profit - (sell_val + ga_val)

    if op_profit is None and profit_before_tax is not None:
        op_profit = profit_before_tax + abs(interest_expense or 0)
    
    # Depreciation & Amortization
    depreciation = get_val_exact(cf_items, ['Penyusutan dan amortisasi', 'Beban penyusutan', 'Penyusutan aset tetap', 'Depresiasi', 'Depreciation and amortization', 'Depreciation of property, plant and equipment'])
    if depreciation is None and cf_items:
        # Fallback: sum any operating cash flow item containing depreciation/amortization keywords
        dep_sum = 0
        found_dep = False
        for item_k, item_v in cf_items.items():
            ik_lower = item_k.lower()
            if any(kw in ik_lower for kw in ['penyusutan', 'depresiasi', 'depreciation', 'amortisasi', 'amortisation']):
                v = item_v['curr'] if isinstance(item_v, dict) and 'curr' in item_v else None
                if isinstance(v, (int, float)) and v != 0:
                    dep_sum += abs(float(v))
                    found_dep = True
        if found_dep:
            depreciation = dep_sum * unit_multiplier

    if depreciation is None:
        # Search in Property, Plant, Equipment notes sheet (3611000_BD / Property, Plant / Aset Tetap)
        for sname in wb.sheetnames:
            if '3611' in sname or ('property' in sname.lower() and 'equipment' in sname.lower()) or 'aset tetap' in sname.lower():
                ws = wb[sname]
                rows = list(ws.iter_rows(values_only=True))
                additions_col_idx = None
                for header_row in range(min(15, len(rows))):
                    row = rows[header_row]
                    for c in range(1, min(10, len(row))):
                        header_val = str(row[c] or '').lower()
                        if 'penambahan' in header_val or 'penyusutan' in header_val or 'addition' in header_val:
                            additions_col_idx = c
                            break
                    if additions_col_idx:
                        break
                
                for row in reversed(rows):
                    row_lbl = str((row[0] if len(row) > 0 else '') or (row[1] if len(row) > 1 else '') or '').lower()
                    if 'akumulasi' in row_lbl or 'penyusutan' in row_lbl or 'depresiasi' in row_lbl or 'dimiliki langsung' in row_lbl:
                        if additions_col_idx and additions_col_idx < len(row):
                            val = row[additions_col_idx]
                            if isinstance(val, (int, float)) and val > 0:
                                depreciation = float(val) * unit_multiplier
                                break
                        else:
                            for c in range(1, min(7, len(row))):
                                val = row[c]
                                if isinstance(val, (int, float)) and val > 0:
                                    depreciation = float(val) * unit_multiplier
                                    break
                    if depreciation is not None:
                        break
            if depreciation is not None:
                break

    # EBITDA Formula: Operating Profit (Laba Usaha) + Depreciation & Amortization
    base_op_for_ebitda = op_profit if op_profit is not None else (profit_before_tax if profit_before_tax is not None else net_profit)
    ebitda_calc = (base_op_for_ebitda or 0) + abs(depreciation or 0)
    parsed_ebitda = get_val_exact(is_items, ['EBITDA', 'Laba sebelum bunga pajak depresiasi'])
    ebitda = parsed_ebitda if (parsed_ebitda is not None and parsed_ebitda > 0) else ebitda_calc

    total_assets = get_val_exact(bs_items, ['Jumlah aset', 'Total aset'])
    total_liab = get_val_exact(bs_items, ['Jumlah liabilitas', 'Total liabilitas'])
    total_eq = get_val_exact(bs_items, ['Jumlah ekuitas', 'Total ekuitas'])
    total_eq_parent = get_val_exact(bs_items, ['Jumlah ekuitas yang diatribusikan kepada pemilik entitas induk', 'Ekuitas yang diatribusikan kepada pemilik entitas induk']) or total_eq
    
    cfo = get_val_exact(cf_items, ['Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas operasi', 'Jumlah arus kas bersih dari (untuk) aktivitas operasi', 'Kas diperoleh dari (digunakan untuk) operasi'])
    cfi = get_val_exact(cf_items, ['Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas investasi', 'Jumlah arus kas bersih dari (untuk) aktivitas investasi'])
    cff = get_val_exact(cf_items, ['Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas pendanaan', 'Jumlah arus kas bersih dari (untuk) aktivitas pendanaan'])
    
    # Revenue Breakdown for Sankey Diagram (Target: Revenue By Type / Product / Segment reporting)
    rev_segments = []
    ignore_labels = [
        'service or product name', 'nama produk atau jasa', 'party name', 'nama pihak',
        'type of revenue', 'catatan untuk tipe pendapatan', 'related parties', 'pihak berelasi',
        'third parties', 'pihak ketiga', 'tipe pihak', 'type of parties', 'sales and revenue',
        'penjualan dan pendapatan usaha', 'total', 'jumlah', 'subtotal', 'eliminasi',
        'tipe pendapatan', 'catatan untuk tipe pendapatan', 'pendapatan dari jasa',
        'pendapatan dari produk', 'pendapatan jasa', 'pendapatan produk', 'jumlah pendapatan',
        'total revenue', 'jumlah tipe pendapatan', 'total tipe pendapatan'
    ]

    company_name_patterns = [
        'pt.', 'pt ', 'inc', 'corp', 'ltd', 'pte', 'sdn. bhd.', 'co.', 'tbk'
    ]

    target_sheets = []
    # 1. First pass: look specifically for "Revenue By Type" or "Jenis/Tipe Pendapatan" sheets (e.g. 1617000, 3617000, 1618000, 3618000)
    for sname in wb.sheetnames:
        if 'party' in sname.lower() or 'pihak' in sname.lower() or '10%' in sname.lower():
            continue
        if any(p in sname for p in ['1617', '3617', '1618', '3618', '5617', '6617', '7617', '8617']):
            target_sheets.append(sname)

    # 2. Second pass fallback: general revenue breakdown sheets excluding party sheets
    if not target_sheets:
        for sname in wb.sheetnames:
            if 'party' in sname.lower() or 'pihak' in sname.lower() or '10%' in sname.lower():
                continue
            if '1616' in sname or '3616' in sname or '1619' in sname or '3619' in sname:
                continue
            if any(p in sname for p in ['1615', '3615', '5615', '6615']):
                target_sheets.append(sname)

    for sname in target_sheets:
        ws = wb[sname]
        rows = list(ws.iter_rows(values_only=True))
        # Detect if table has explicit Column B for itemized product/service names
        has_col_b_header = False
        for r_hdr in range(min(10, len(rows))):
            row = rows[r_hdr]
            c2_str = str(row[1] if len(row) > 1 else '').lower()
            if 'nama produk' in c2_str or 'service or product' in c2_str or 'produk' in c2_str or 'jasa' in c2_str:
                has_col_b_header = True
                break

        for row in rows:
            cell_a = row[0] if len(row) > 0 else None
            cell_b = row[1] if len(row) > 1 else None
            cell_c = row[2] if len(row) > 2 else None
            
            # Summary rows in XBRL have Column B empty when Column A is category tag
            if has_col_b_header and not cell_b:
                continue

            name_val = cell_b if has_col_b_header else (cell_b or cell_a)
            amt_val = cell_c if has_col_b_header else (cell_c or cell_b)
            
            if name_val and isinstance(amt_val, (int, float)) and amt_val > 0:
                name_str = str(name_val).strip()
                name_lower = name_str.lower()
                
                # Exclude header labels, party labels, company names, and total/summary rows
                if name_lower in ignore_labels or name_lower.startswith('pihak ') or name_lower.startswith('party ') or name_lower.startswith('catatan '):
                    continue
                if name_lower in ['tipe pendapatan', 'pendapatan dari jasa', 'pendapatan dari produk', 'pendapatan jasa', 'pendapatan produk']:
                    continue
                if any(cp in name_lower for cp in company_name_patterns) and not ('penjualan' in name_lower or 'pendapatan' in name_lower or 'jasa' in name_lower):
                    continue
                    
                rev_segments.append({'name': name_str, 'value': float(amt_val) * unit_multiplier})
        if rev_segments:
            break

    try:
        wb.close()
    except Exception:
        pass

    return {
        'ticker': str(ticker).upper() if ticker else None,
        'year': year,
        'quarter': quarter,
        'currency': currency,
        'unit_multiplier': unit_multiplier,
        'revenue': revenue,
        'gross_profit': gross_profit,
        'operating_profit': op_profit,
        'profit_before_tax': profit_before_tax,
        'interest_expense': interest_expense,
        'depreciation': depreciation,
        'ebitda': ebitda,
        'net_profit': net_profit,
        'net_profit_parent': net_profit_parent,
        'selling_expenses': selling_expenses,
        'general_admin_expenses': general_admin_expenses,
        'total_assets': total_assets,
        'total_liabilities': total_liab,
        'total_equity': total_eq,
        'total_equity_parent': total_eq_parent,
        'operating_cash_flow': cfo,
        'investing_cash_flow': cfi,
        'financing_cash_flow': cff,
        'rev_segments': rev_segments,
    }

if __name__ == '__main__':
    if len(sys.argv) < 2:
        print(json.dumps({"error": "Usage: parse_idx_xbrl.py <path_to_excel_file> [original_filename]"}))
        sys.exit(1)
        
    filepath = sys.argv[1]
    orig_name = sys.argv[2] if len(sys.argv) > 2 else None
    res = parse_idx_xbrl_file(filepath, orig_name)
    print(json.dumps(res, indent=2))
