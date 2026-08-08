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

def parse_financial_data(excel_path):
    df = pd.read_excel(excel_path, header=None, skiprows=5)

    # Column Mapping (Row 5 header reference):
    # 0=empty, 1=No., 2=Sector, 3=SubIndustryCode, 4=SubIndustry, 5=Code, 6=StockName, 7=Sharia, 8=FSDate, 9=FiscalYearEnd
    # 12=Assets, 13=Liabilities, 14=Equity, 15=Sales, 16=EBT, 17=ProfitForPeriod, 18=NetProfitParent
    # 19=EPS, 20=BookValue, 21=PER, 22=PBV, 23=DER, 24=ROA, 25=ROE, 26=NPM

    records = []
    for _, row in df.iterrows():
        ticker = safe_str(row.iloc[5])
        if not ticker or not re.match(r'^[A-Z0-9]{3,6}$', ticker):
            continue

        record = {
            'code':               ticker,
            'name':               safe_str(row.iloc[6]),
            'sector':             safe_str(row.iloc[2]),
            'sub_industry_code':  safe_str(row.iloc[3]),
            'sub_industry':       safe_str(row.iloc[4]),
            'is_sharia':          1 if safe_str(row.iloc[7]) == 'S' else 0,
            'fs_date':            safe_str(row.iloc[8]),
            'fiscal_year_end':    safe_str(row.iloc[9]),
            'total_assets':       safe_float(row.iloc[12]),
            'total_liabilities':  safe_float(row.iloc[13]),
            'total_equity':       safe_float(row.iloc[14]),
            'revenue':            safe_float(row.iloc[15]),
            'ebt':                safe_float(row.iloc[16]),
            'net_profit':         safe_float(row.iloc[17]) if len(row) > 17 else None,
            'net_profit_parent':  safe_float(row.iloc[18]) if len(row) > 18 else None,
            'eps':                safe_float(row.iloc[19]) if len(row) > 19 else None,
            'bvps':               safe_float(row.iloc[20]) if len(row) > 20 else None,
            'per':                safe_float(row.iloc[21]) if len(row) > 21 else None,
            'pbv':                safe_float(row.iloc[22]) if len(row) > 22 else None,
            'der':                safe_float(row.iloc[23]) if len(row) > 23 else None,
            'roa':                safe_float(row.iloc[24]) if len(row) > 24 else None,
            'roe':                safe_float(row.iloc[25]) if len(row) > 25 else None,
            'npm':                safe_float(row.iloc[26]) if len(row) > 26 else None,
        }
        records.append(record)

    return records

def parse_industry_summary(excel_path):
    df = pd.read_excel(excel_path, header=None, skiprows=4)

    # Columns:
    # 0=empty, 1=Sector/Sub Sector, 2=EPS, 3=Book Value, 4=P/E Ratio, 5=Price to BV, 6=D/E Ratio

    records = []
    for _, row in df.iterrows():
        sector_name = safe_str(row.iloc[1])
        if not sector_name:
            continue

        record = {
            'sector':       sector_name,
            'avg_eps':      safe_float(row.iloc[2]),
            'avg_bvps':     safe_float(row.iloc[3]),
            'avg_per':      safe_float(row.iloc[4]),
            'avg_pbv':      safe_float(row.iloc[5]),
            'avg_der':      safe_float(row.iloc[6]),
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
