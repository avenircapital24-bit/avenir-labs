#!/usr/bin/env python3
import sys
import os
import re
import json
import openpyxl

def parse_idx_xbrl_file(filepath):
    if not os.path.exists(filepath):
        return {"error": f"File not found: {filepath}"}
        
    filename = os.path.basename(filepath)
    match = re.search(r'FinancialStatement-(\d{4})-([I|II|III|IV|1|2|3|4]+)-([A-Z0-9]+)\.xlsx', filename, re.IGNORECASE)
    
    year = int(match.group(1)) if match else None
    q_raw = match.group(2).upper() if match else 'I'
    ticker = match.group(3).upper() if match else None
    
    q_map = {'I': 'Q1', '1': 'Q1', 'II': 'Q2', '2': 'Q2', 'III': 'Q3', '3': 'Q3', 'IV': 'Q4', '4': 'Q4', 'TAHUNAN': 'Q4', 'FY': 'Q4'}
    quarter = q_map.get(q_raw, 'Q1')
    
    try:
        wb = openpyxl.load_workbook(filepath, data_only=True, read_only=False)
    except Exception as e:
        return {"error": f"Failed to load workbook: {str(e)}"}
    
    info_map = {}
    if '1000000' in wb.sheetnames:
        ws = wb['1000000']
        for r in range(1, ws.max_row+1):
            k = str(ws.cell(r, 1).value or '').strip()
            v = ws.cell(r, 2).value
            if k and v is not None:
                info_map[k] = v
                
    ticker = ticker or info_map.get('Kode emiten')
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
                for r in range(1, ws.max_row+1):
                    lbl_id = str(ws.cell(r, 1).value or '').strip()
                    val_curr = ws.cell(r, 2).value
                    val_prior = ws.cell(r, 3).value
                    lbl_en = str(ws.cell(r, 4).value or '').strip()
                    if lbl_id and (isinstance(val_curr, (int, float)) or isinstance(val_prior, (int, float))):
                        items[lbl_id] = {'curr': val_curr, 'prior': val_prior, 'en': lbl_en}
        return items

    bs_items = extract_sheet_items(['1210000'])
    is_items = extract_sheet_items(['1311', '1312', '1321', '1322'])
    cf_items = extract_sheet_items(['1510000', '1520000'])
    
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

    revenue = get_val_exact(is_items, ['Penjualan dan pendapatan usaha', 'Pendapatan usaha', 'Pendapatan operasional'])
    gross_profit = get_val_exact(is_items, ['Jumlah laba bruto', 'Laba bruto'])
    op_profit = get_val_exact(is_items, ['Jumlah laba (rugi) sebelum pajak penghasilan', 'Laba (rugi) sebelum pajak penghasilan', 'Jumlah laba (rugi) dari operasi yang dilanjutkan'])
    net_profit = get_val_exact(is_items, ['Jumlah laba (rugi) periode berjalan', 'Jumlah laba (rugi)'])
    net_profit_parent = get_val_exact(is_items, ['Laba (rugi) yang dapat diatribusikan ke entitas induk', 'Laba (rugi) yang dapat diatribusikan kepada pemilik entitas induk']) or net_profit
    
    total_assets = get_val_exact(bs_items, ['Jumlah aset'])
    total_liab = get_val_exact(bs_items, ['Jumlah liabilitas'])
    total_eq = get_val_exact(bs_items, ['Jumlah ekuitas'])
    total_eq_parent = get_val_exact(bs_items, ['Jumlah ekuitas yang diatribusikan kepada pemilik entitas induk']) or total_eq
    
    cfo = get_val_exact(cf_items, ['Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas operasi'])
    cfi = get_val_exact(cf_items, ['Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas investasi'])
    cff = get_val_exact(cf_items, ['Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas pendanaan'])
    
    return {
        'ticker': str(ticker).upper() if ticker else None,
        'year': year,
        'quarter': quarter,
        'currency': currency,
        'unit_multiplier': unit_multiplier,
        'revenue': revenue,
        'gross_profit': gross_profit,
        'operating_profit': op_profit,
        'net_profit': net_profit,
        'net_profit_parent': net_profit_parent,
        'total_assets': total_assets,
        'total_liabilities': total_liab,
        'total_equity': total_eq,
        'total_equity_parent': total_eq_parent,
        'operating_cash_flow': cfo,
        'investing_cash_flow': cfi,
        'financing_cash_flow': cff,
    }

if __name__ == '__main__':
    if len(sys.argv) < 2:
        print(json.dumps({"error": "Usage: parse_idx_xbrl.py <path_to_excel_file>"}))
        sys.exit(1)
        
    filepath = sys.argv[1]
    res = parse_idx_xbrl_file(filepath)
    print(json.dumps(res, indent=2))
