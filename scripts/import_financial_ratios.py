#!/usr/bin/env python3
"""
Import Financial Ratios & Industry Baselines from Excel.
Supports both:
1. Individual stock Financial Data & Ratios (Financial Data and Ratio.xlsx)
2. Industry average baselines (Summary Financial Ratio by Industry.xlsx)

Usage:
  python3 scripts/import_financial_ratios.py [file_path] [upload_type]
"""

import warnings
warnings.filterwarnings("ignore")

import pandas as pd
import json
import sys
import re
import math
import os

def safe_str(v):
    if v is None or (isinstance(v, float) and math.isnan(v)):
        return None
    s = str(v).strip()
    return s if s and s != 'nan' else None

def safe_float(v):
    if v is None or v == '-' or v == 'N/A' or v == 'nan':
        return None
    try:
        val = float(v)
        return None if math.isnan(val) or math.isinf(val) else val
    except (ValueError, TypeError):
        return None

def safe_col(row, idx):
    return row.iloc[idx] if idx < len(row) else None

def parse_financial_data(excel_path):
    df = pd.read_excel(excel_path, header=None, skiprows=5)

    records = []
    for _, row in df.iterrows():
        ticker = safe_str(safe_col(row, 5))
        if not ticker or not re.match(r'^[A-Z0-9]{3,6}$', ticker):
            continue

        record = {
            'code':               ticker,
            'name':               safe_str(safe_col(row, 6)),
            'sector':             safe_str(safe_col(row, 2)),
            'sub_industry_code':  safe_str(safe_col(row, 3)),
            'sub_industry':       safe_str(safe_col(row, 4)),
            'is_sharia':          1 if safe_str(safe_col(row, 7)) == 'S' else 0,
            'fs_date':            safe_str(safe_col(row, 8)),
            'fiscal_year_end':    safe_str(safe_col(row, 9)),
            'total_assets':       safe_float(safe_col(row, 12)),
            'total_liabilities':  safe_float(safe_col(row, 13)),
            'total_equity':       safe_float(safe_col(row, 14)),
            'sales':              safe_float(safe_col(row, 15)),
            'ebt':                safe_float(safe_col(row, 16)),
            'profit_for_period':  safe_float(safe_col(row, 17)),
            'net_profit_parent':  safe_float(safe_col(row, 18)),
            'eps':                safe_float(safe_col(row, 19)),
            'bvps':               safe_float(safe_col(row, 20)),
            'per':                safe_float(safe_col(row, 21)),
            'pbv':                safe_float(safe_col(row, 22)),
            'der':                safe_float(safe_col(row, 23)),
            'roa':                safe_float(safe_col(row, 24)),
            'roe':                safe_float(safe_col(row, 25)),
            'npm':                safe_float(safe_col(row, 26)),
        }
        records.append(record)

    return records

def parse_industry_summary(excel_path):
    df = pd.read_excel(excel_path, header=None, skiprows=4)

    records = []
    for _, row in df.iterrows():
        sector_name = safe_str(safe_col(row, 1))
        if not sector_name:
            continue

        record = {
            'sector':       sector_name,
            'avg_eps':      safe_float(safe_col(row, 2)),
            'avg_bvps':     safe_float(safe_col(row, 3)),
            'avg_per':      safe_float(safe_col(row, 4)),
            'avg_pbv':      safe_float(safe_col(row, 5)),
            'avg_der':      safe_float(safe_col(row, 6)),
        }
        records.append(record)

    return records

def main():
    if len(sys.argv) < 2:
        print(json.dumps({'status': 'error', 'message': 'Usage: python3 import_financial_ratios.py <excel_path> [upload_type]'}))
        sys.exit(1)

    excel_path = sys.argv[1]
    upload_type = sys.argv[2] if len(sys.argv) > 2 else 'financial_ratios'

    if not os.path.exists(excel_path):
        print(json.dumps({'status': 'error', 'message': f'File not found: {excel_path}'}))
        sys.exit(1)

    try:
        if upload_type == 'industry_ratios':
            records = parse_industry_summary(excel_path)
        else:
            # Detect automatically by checking sheets or header
            xls = pd.ExcelFile(excel_path)
            sheet = xls.parse(xls.sheet_names[0], header=None)
            header_text = str(sheet.iloc[1].values) if len(sheet) > 1 else ''
            
            if 'Industry' in header_text or 'Summary Financial Ratio' in header_text:
                records = parse_industry_summary(excel_path)
                upload_type = 'industry_ratios'
            else:
                records = parse_financial_data(excel_path)
                upload_type = 'financial_ratios'

        print(json.dumps({
            'status': 'success',
            'upload_type': upload_type,
            'total': len(records),
            'records': records,
        }))
    except Exception as e:
        print(json.dumps({'status': 'error', 'message': f'Parsing error: {str(e)}'}))
        sys.exit(1)

if __name__ == '__main__':
    main()
