import pandas as pd
import json
import sys
import math
import re
import os

def parse_ownership_mapping_excel(file_path):
    import openpyxl
    if not file_path or not os.path.exists(file_path):
        return {}
    
    mapping = {}

    def extract_from_wb(wb):
        # 1. Legacy mapping sheet 'Financial Data and Ratio'
        if 'Financial Data and Ratio' in wb.sheetnames:
            sheet = wb['Financial Data and Ratio']
            for row in sheet.iter_rows(values_only=True):
                if not row or len(row) < 7:
                    continue
                code = str(row[5]).strip().upper() if row[5] else ""
                if not code or code == 'CODE' or len(code) > 6:
                    continue
                ubo = str(row[8]).strip() if len(row) > 8 and row[8] else ""
                pdf_link = str(row[9]).strip() if len(row) > 9 and row[9] else ""
                pengendali = str(row[10]).strip() if len(row) > 10 and row[10] else ""
                alamat = str(row[11]).strip() if len(row) > 11 and row[11] else ""
                indikasi_proxy = str(row[12]).strip() if len(row) > 12 and row[12] else ""
                status = str(row[13]).strip() if len(row) > 13 and row[13] else ""
                
                mapping[code] = {
                    "ubo": ubo,
                    "pdf_link": pdf_link,
                    "pengendali": pengendali,
                    "alamat": alamat,
                    "indikasi_proxy": indikasi_proxy,
                    "status": status
                }

        # 2. Integrated Research '10 Audit UBO 122'
        if '10 Audit UBO 122' in wb.sheetnames:
            sheet = wb['10 Audit UBO 122']
            for row in sheet.iter_rows(min_row=2, values_only=True):
                if not row or len(row) < 8:
                    continue
                grp_name = str(row[1]).strip() if row[1] else ''
                ubo_name = str(row[2]).strip() if row[2] else ''
                audit_lvl = str(row[3]).strip() if row[3] else ''
                tickers_str = str(row[5]).strip() if row[5] else ''
                pdf_link = str(row[7]).strip() if row[7] else ''
                
                tickers = [t.strip().upper() for t in tickers_str.split(',') if t.strip()]
                for tkr in tickers:
                    if len(tkr) <= 6:
                        prev = mapping.get(tkr, {})
                        mapping[tkr] = {
                            "ubo": prev.get("ubo") or ubo_name,
                            "pdf_link": prev.get("pdf_link") or pdf_link,
                            "pengendali": prev.get("pengendali") or grp_name,
                            "alamat": prev.get("alamat") or '',
                            "indikasi_proxy": prev.get("indikasi_proxy") or audit_lvl,
                            "status": prev.get("status") or ('Berhasil' if pdf_link else 'Audit Riset')
                        }

        # 3. Clean relations '02 Relasi Bersih'
        if '02 Relasi Bersih' in wb.sheetnames:
            sheet = wb['02 Relasi Bersih']
            for row in sheet.iter_rows(min_row=5, values_only=True):
                if not row or len(row) < 3:
                    continue
                grp_name = str(row[1]).strip() if row[1] else ''
                tkr = str(row[2]).strip().upper() if row[2] else ''
                if not tkr or len(tkr) > 6:
                    continue
                rel_url = str(row[8]).strip() if len(row) > 8 and row[8] else ''
                ubo_name = str(row[10]).strip() if len(row) > 10 and row[10] else ''
                audit_lvl = str(row[11]).strip() if len(row) > 11 and row[11] else ''
                
                if tkr not in mapping:
                    mapping[tkr] = {
                        "ubo": ubo_name,
                        "pdf_link": rel_url if rel_url.endswith('.pdf') else '',
                        "pengendali": grp_name,
                        "alamat": '',
                        "indikasi_proxy": audit_lvl,
                        "status": 'Relasi Terintegrasi'
                    }
                else:
                    if not mapping[tkr].get("ubo") and ubo_name:
                        mapping[tkr]["ubo"] = ubo_name
                    if not mapping[tkr].get("pengendali") and grp_name:
                        mapping[tkr]["pengendali"] = grp_name
                    if not mapping[tkr].get("pdf_link") and rel_url.endswith('.pdf'):
                        mapping[tkr]["pdf_link"] = rel_url

    try:
        wb = openpyxl.load_workbook(file_path, read_only=True, data_only=True)
        extract_from_wb(wb)
        wb.close()

        # Merge secondary master file if present
        alt_paths = [
            "docs/PRD/ownership/Avenir_Master_Konglomerasi_TERINTEGRASI_RisetMendalam_15Nov2026.xlsx",
            "docs/PRD/ownership/Ownership_Mapping-4.xlsx",
            "storage/app/private/ownership_excel/Avenir_Master_Konglomerasi_TERINTEGRASI_RisetMendalam_15Nov2026.xlsx"
        ]
        for ap in alt_paths:
            if os.path.exists(ap) and os.path.abspath(ap) != os.path.abspath(file_path):
                try:
                    alt_wb = openpyxl.load_workbook(ap, read_only=True, data_only=True)
                    extract_from_wb(alt_wb)
                    alt_wb.close()
                except Exception:
                    pass

        return mapping
    except Exception as e:
        sys.stderr.write(f"Warning: Failed to parse mapping excel: {e}\n")
        return mapping


def title_case(s):
    if not isinstance(s, str) or pd.isna(s): return ""
    return str(s).title()

def clean_corp_name(s):
    if not s or pd.isna(s): return ""
    import re
    s = str(s).upper()
    s = re.sub(r'\((PERSERO|PERSEROAN TERBATAS|PERSEROAN)\)', ' ', s, flags=re.IGNORECASE)
    s = re.sub(r',?\s*\b(PT|TBK|PERSERO|LTD|PTE|INC|CORP|HOLDINGS|HOLDING)\b\.?', ' ', s, flags=re.IGNORECASE)
    s = re.sub(r'[^A-Z0-9\s]', ' ', s)
    return re.sub(r'\s+', ' ', s).strip()

KNOWN_STOCK_ALIASES = {
    'BANK CENTRAL ASIA': 'BBCA',
    'BCA': 'BBCA',
    'BANK RAKYAT INDONESIA': 'BBRI',
    'BRI': 'BBRI',
    'BANK MANDIRI': 'BMRI',
    'MANDIRI': 'BMRI',
    'BANK NEGARA INDONESIA': 'BBNI',
    'BNI': 'BBNI',
    'BANK BTPN': 'BTPN',
    'BANK TABUNGAN PENSIUNAN NASIONAL': 'BTPN',
    'BANK BTPN SYARIAH': 'BTPS',
    'BTPN SYARIAH': 'BTPS',
    'BANK CIMB NIAGA': 'BNGA',
    'CIMB NIAGA': 'BNGA',
    'BANK PERMATA': 'BNLI',
    'BANK DANAMON': 'BDMN',
    'TELKOM INDONESIA': 'TLKM',
    'TELEKOMUNIKASI INDONESIA': 'TLKM',
    'ASTRA INTERNATIONAL': 'ASII',
    'INDOFOOD SUKSES MAKMUR': 'INDF',
    'INDOFOOD CBP': 'ICBP',
    'UNILEVER INDONESIA': 'UNVR',
    'BARITO PACIFIC': 'BRPT',
    'BARITO RENEWABLES': 'BREN',
    'CHANDRA ASRI': 'TPIA',
    'CHANDRA ASRI PACIFIC': 'TPIA',
    'ADARO ENERGY': 'ADRO',
    'ADARO ENERGY INDONESIA': 'ADRO',
    'SEMEN INDONESIA': 'SMGR',
    'JASA MARGA': 'JSMR',
    'MNC ASIA HOLDING': 'BHIT',
    'MNC ASIA': 'BHIT',
    'MNC INVESTAMA': 'BHIT',
    'GLOBAL MEDIACOM': 'BMTR',
    'MNC VISION NETWORKS': 'IPTV',
    'MNC DIGITAL ENTERTAINMENT': 'MSIN',
    'MEDIA NUSANTARA CITRA': 'MNCN',
    'MNC LAND': 'KPIG',
    'MNC KAPITAL INDONESIA': 'BCAP',
    'MNC BANK': 'BABP'
}

def get_entity_key(kind, ticker_or_name, master_stocks=None):
    if kind == 'issuer':
        return f"E:{ticker_or_name}"
    raw = str(ticker_or_name).strip().upper()
    if raw.startswith('UBO:'):
        return raw

    clean = clean_corp_name(raw)

    if master_stocks:
        if clean in KNOWN_STOCK_ALIASES and KNOWN_STOCK_ALIASES[clean] in master_stocks:
            return f"E:{KNOWN_STOCK_ALIASES[clean]}"
        if clean in master_stocks:
            return f"E:{clean}"

        for code, ms in master_stocks.items():
            ms_name = str(ms.get('name', ''))
            ms_clean = clean_corp_name(ms_name)
            if (clean and clean == ms_clean) or raw == ms_name.upper() or code == clean:
                return f"E:{code}"

    return f"I:{clean if clean else raw}"

def num(v):
    if v == '' or v is None: return None
    if isinstance(v, (int, float)):
        return float(v) if not math.isnan(v) else None
    try:
        s = str(v).strip()
        if not s or s == '-':
            return None
        # Handle Indonesian thousands-separator strings like "800.000", "-590.000", "1.737.847.400"
        if re.match(r'^-?\d{1,3}(\.\d{3})+$', s):
            s = s.replace('.', '')
        elif '.' in s and ',' in s:
            if s.rfind(',') > s.rfind('.'):
                s = s.replace('.', '').replace(',', '.')
            else:
                s = s.replace(',', '')
        else:
            s = s.replace(',', '')
        n = float(s)
        return n if not math.isnan(n) else None
    except ValueError:
        return None

def parse_ksei_txt_file(file_path):
    if not file_path or not os.path.exists(file_path):
        return None
    try:
        issuers = {}
        date_now = ""
        with open(file_path, 'r', encoding='utf-8', errors='ignore') as f:
            for line in f:
                line_str = line.strip()
                if not line_str:
                    continue
                parts = [p.strip() for p in line_str.split('|')]
                if len(parts) < 15:
                    parts = [p.strip() for p in line_str.split(',')]
                if len(parts) < 15:
                    continue
                
                if 'Code' in parts[1] or 'Date' in parts[0] or 'EQUITY' not in parts[2].upper():
                    continue
                
                raw_date = parts[0]
                ticker = parts[1].upper()
                if not ticker or len(ticker) > 6:
                    continue
                
                if not date_now and raw_date:
                    try:
                        d_parsed = pd.to_datetime(raw_date)
                        date_now = d_parsed.strftime('%Y-%m-%d')
                    except:
                        date_now = raw_date

                sec_num = num(parts[3]) if len(parts) > 3 else 0
                price = num(parts[4]) if len(parts) > 4 else 0
                local_total = num(parts[14]) if len(parts) > 14 else 0
                foreign_total = num(parts[24]) if len(parts) > 24 else 0

                rows = []
                if local_total and local_total > 0:
                    pct_loc = round((local_total / sec_num * 100), 2) if sec_num else 50.0
                    rows.append({
                        'investor': 'INVESTOR LOKAL (KSEI)',
                        'broker': '-',
                        'change': 0,
                        'pctNow': pct_loc,
                        'pctPrev': pct_loc,
                        'sharesNow': local_total,
                        'sharesPrev': local_total,
                        'type': 'Lokal',
                        'domicile': 'LOCAL',
                        'brokerCount': 1,
                        'pct': pct_loc,
                        'shares': local_total,
                        'prev': pct_loc,
                        'lf': 'L',
                        'cls': 'Lokal'
                    })
                if foreign_total and foreign_total > 0:
                    pct_for = round((foreign_total / sec_num * 100), 2) if sec_num else 50.0
                    rows.append({
                        'investor': 'INVESTOR ASING (KSEI)',
                        'broker': '-',
                        'change': 0,
                        'pctNow': pct_for,
                        'pctPrev': pct_for,
                        'sharesNow': foreign_total,
                        'sharesPrev': foreign_total,
                        'type': 'Asing',
                        'domicile': 'FOREIGN',
                        'brokerCount': 1,
                        'pct': pct_for,
                        'shares': foreign_total,
                        'prev': pct_for,
                        'lf': 'F',
                        'cls': 'Asing'
                    })

                if rows:
                    issuers[ticker] = rows

        return {
            'kind': 'tipe',
            'date': date_now or '2026-08-31',
            'dateNow': date_now or '2026-08-31',
            'datePrev': '',
            'issuers': issuers,
            'source': 'KSEI Balancepos Text'
        }
    except Exception as e:
        sys.stderr.write(f"Warning: Failed to parse txt file: {e}\n")
        return None

def resolve_ksei_lf(raw_flag, domicile=''):
    f = str(raw_flag or '').strip().upper()
    if f in ('L', 'LOCAL', 'LOKAL', 'DOMESTIC', 'DN', 'DALAM NEGERI'):
        return 'L'
    if f in ('F', 'A', 'FOREIGN', 'ASING', 'LN', 'LUAR NEGERI'):
        return 'F'
    d = str(domicile or '').strip().upper()
    if any(k in d for k in ('LOCAL', 'LOKAL', 'INDONESIA', 'DALAM NEGERI')) or d == 'ID':
        return 'L'
    return 'F' if d else ''

def parse_ksei_workbook(file_path):
    if not file_path or file_path == 'none' or not os.path.exists(file_path):
        return {'dateNow': '', 'datePrev': '', 'issuers': {}}
    
    if file_path.lower().endswith('.txt') or file_path.lower().endswith('.csv'):
        txt_res = parse_ksei_txt_file(file_path)
        if txt_res:
            return txt_res

    try:
        import openpyxl
        wb = openpyxl.load_workbook(file_path, read_only=True, data_only=True)
    except Exception as e:
        txt_res = parse_ksei_txt_file(file_path)
        if txt_res:
            return txt_res
        raise e
    ws = wb.active
    row_iter = ws.iter_rows(values_only=True)
    
    hIdx = -1
    hdr = []
    
    for i in range(50):
        try:
            r = next(row_iter)
            r = ["" if x is None else str(x).strip() for x in r]
            if any(c == 'Kode Efek' for c in r):
                hIdx = i
                hdr = r
                break
        except StopIteration:
            break
            
    if hIdx < 0:
        wb.close()
        raise ValueError('Format tidak dikenali: baris header "Kode Efek" tak ditemukan.')
    
    datePrev = ''
    dateNow = ''
    dateCols = []
    for idx, c in enumerate(hdr):
        if 'Kepemilikan Per' in c:
            dateCols.append({'idx': idx, 'label': c.replace('Kepemilikan Per', '').strip()})
    
    if len(dateCols) >= 2:
        datePrev = dateCols[0]['label']
        dateNow = dateCols[1]['label']
    elif len(dateCols) == 1:
        dateNow = dateCols[0]['label']
        
    issuers = {}
    cur = None
    
    def flush():
        nonlocal cur
        if not cur: return
        totchg = 0
        moved = []
        for x in cur['rows']:
            if x['chg']:
                totchg += x['chg']
                if abs(x['chg']) > 0:
                    moved.append(x)
        
        broker = cur['broker']
        if moved:
            moved.sort(key=lambda a: abs(a['chg']), reverse=True)
            broker = moved[0]['broker'] or broker
            
        sharesPrev = cur['sharesPrev']
        if sharesPrev is None and cur['sharesNow'] is not None:
            sharesPrev = cur['sharesNow'] - totchg

        # Prefer net investor change (sharesNow - sharesPrev) when both exist to avoid per-broker transfer / scaling artifacts
        net_chg = (cur['sharesNow'] - sharesPrev) if (cur['sharesNow'] is not None and sharesPrev is not None) else totchg
            
        if cur['ticker'] not in issuers:
            issuers[cur['ticker']] = []
            
        issuers[cur['ticker']].append({
            'investor': cur['investor'],
            'broker': broker,
            'change': net_chg,
            'pctNow': cur['pctNow'],
            'pctPrev': cur['pctPrev'],
            'sharesNow': cur['sharesNow'],
            'sharesPrev': sharesPrev,
            'type': cur['type'],
            'domicile': cur['domicile'],
            'brokerCount': len(cur['rows']),
            # Alias for FE compatibility (vanillaPrdLogic.js expects r.pct, r.shares, r.lf, r.cls)
            'pct': cur['pctNow'],
            'shares': cur['sharesNow'],
            'prev': cur['pctPrev'],
            'lf': resolve_ksei_lf(cur['type'], cur['domicile']),
            'cls': cur['type'],
        })

    try:
        next(row_iter)
    except StopIteration:
        pass

    for r_raw in row_iter:
        r = ["" if x is None else x for x in r_raw]
        no = r[0] if len(r) > 0 else None
        ticker = r[1] if len(r) > 1 else None
        if no == '' or ticker == '': continue
        
        t = str(ticker).strip()
        investor = str(r[4]).strip() if len(r) > 4 else ''
        broker = str(r[3]).strip() if len(r) > 3 else ''
        chg = num(r[17]) if len(r) > 17 else None
        
        if investor:
            flush()
            cur = {
                'ticker': t,
                'investor': investor,
                'broker': broker,
                'pctNow': num(r[16]) if len(r) > 16 else None,
                'pctPrev': num(r[13]) if len(r) > 13 else None,
                'sharesNow': num(r[15]) if len(r) > 15 else None,
                'sharesPrev': num(r[12]) if len(r) > 12 else None,
                'type': str(r[10]).strip() if len(r) > 10 else '',
                'domicile': str(r[9]).strip() if len(r) > 9 else '',
                'rows': [{'broker': broker, 'chg': chg}]
            }
        elif cur and cur['ticker'] == t:
            cur['rows'].append({'broker': broker, 'chg': chg})
            
    flush()
    wb.close()
    return {'dateNow': dateNow, 'datePrev': datePrev, 'issuers': issuers, 'source': 'KSEI >=5%'}

def find_header_row(rows, token):
    for i in range(min(len(rows), 12)):
        if any(str(c).strip().upper() == token for c in rows[i]):
            return i
    return -1

def date_from_rows(rows, startIdx, col):
    for i in range(startIdx, min(len(rows), startIdx + 6)):
        v = rows[i][col] if col < len(rows[i]) else ''
        if v:
            m = re.search(r'(\d{4})-(\d{2})-(\d{2})', str(v))
            if m: return m.group(0)
            # Try parsing date format if available
            try:
                d = pd.to_datetime(v)
                return d.strftime('%Y-%m-%d')
            except:
                pass
    return None

def parse_monthly_workbook(file_path):
    if not file_path or file_path == 'none' or not os.path.exists(file_path):
        return {'kind': 'unknown', 'date': '', 'issuers': {}}
    
    if file_path.lower().endswith('.txt') or file_path.lower().endswith('.csv'):
        txt_res = parse_ksei_txt_file(file_path)
        if txt_res:
            return txt_res

    try:
        import openpyxl
        wb = openpyxl.load_workbook(file_path, read_only=True, data_only=True)
    except Exception as e:
        txt_res = parse_ksei_txt_file(file_path)
        if txt_res:
            return txt_res
        raise e
    ws = wb.active
    row_iter = ws.iter_rows(values_only=True)
    
    buffer = []
    for i in range(50):
        try:
            r = next(row_iter)
            buffer.append(["" if x is None else x for x in r])
        except StopIteration:
            break
            
    flat = "||".join(["|".join([str(c) for c in r]) for r in buffer[:8]]).upper()
    
    def get_date_from_buffer(startIdx, col):
        for i in range(startIdx, min(len(buffer), startIdx + 6)):
            v = buffer[i][col] if col < len(buffer[i]) else ''
            if v:
                m = re.search(r'(\d{4})-(\d{2})-(\d{2})', str(v))
                if m: return m.group(0)
                try:
                    d = pd.to_datetime(v)
                    return d.strftime('%Y-%m-%d')
                except:
                    pass
        return None

    def find_header_in_buffer(token):
        for i in range(len(buffer)):
            if any(str(c).strip().upper() == token for c in buffer[i]):
                return i
        return -1

    if 'INVESTOR_NAME' in flat or 'INVESTOR NAME' in flat:
        h = find_header_in_buffer('SHARE_CODE')
        if h < 0: h = find_header_in_buffer('SHARE CODE')
        if h < 0: h = find_header_in_buffer('KODE EFEK')
        hi = h if h >= 0 else 4
        date = get_date_from_buffer(hi+1, 0)
        
        # Dynamic header mapping across KSEI format revisions
        hdr = buffer[hi] if hi < len(buffer) else []
        col_map = {}
        for c_idx, cell in enumerate(hdr):
            if cell is not None and str(cell).strip():
                clean_name = re.sub(r'[^A-Z0-9%]', '', str(cell).strip().upper())
                col_map[clean_name] = c_idx

        c_ticker = col_map.get('SHARECODE', col_map.get('KODEEFEK', col_map.get('STOCKCODE', 1)))
        c_inv = col_map.get('INVESTORNAME', col_map.get('NAMAPEMEGANGSAHAM', 3))
        c_cls = col_map.get('INVESTORCLASSIFICATION', col_map.get('INVESTORTYPE', col_map.get('KLASIFIKASI', 4)))
        c_ctrl = col_map.get('CONTROLLERORAFFILIATE', col_map.get('STATUSPENGENDALI', -1))
        c_lf = col_map.get('LOCALFOREIGN', col_map.get('STATUSLOKALASING', (5 if c_ctrl < 0 else 6)))
        c_dom = col_map.get('DOMICILE', col_map.get('DOMISILI', (7 if c_ctrl < 0 else 8)))
        c_shares = col_map.get('TOTALHOLDINGSHARES', col_map.get('TOTALSHARES', col_map.get('JUMLAHSAHAM', (10 if c_ctrl < 0 else 11))))
        c_pct = col_map.get('PERCENTAGE', col_map.get('PERSENTASE', col_map.get('%', (11 if c_ctrl < 0 else 12))))

        def parse_satu_row(r):
            if len(r) <= max(c_ticker, c_inv) or not r[c_ticker]:
                return None, None
            t = str(r[c_ticker]).strip()
            if not t or t.upper() in ['SHARE_CODE', 'SHARE CODE', 'KODE EFEK']:
                return None, None

            inv = str(r[c_inv]).strip() if len(r) > c_inv and r[c_inv] is not None else ''
            cls_val = str(r[c_cls]).strip() if len(r) > c_cls and r[c_cls] is not None else ''
            ctrl_val = str(r[c_ctrl]).strip() if c_ctrl >= 0 and len(r) > c_ctrl and r[c_ctrl] is not None else ''
            raw_lf = str(r[c_lf]).strip().upper() if len(r) > c_lf and r[c_lf] is not None else ''
            dom = str(r[c_dom]).strip() if len(r) > c_dom and r[c_dom] is not None else ''

            if raw_lf in ['L', 'LOCAL', 'LOKAL']:
                lf_val = 'L'
            elif raw_lf in ['F', 'A', 'FOREIGN', 'ASING']:
                lf_val = 'F'
            else:
                lf_val = 'L' if ('LOCAL' in dom.upper() or 'INDONESIA' in dom.upper()) else ('F' if dom else 'L')

            shares_val = num(r[c_shares]) if len(r) > c_shares else None
            pct_val = num(r[c_pct]) if len(r) > c_pct else None

            # Critical guardrail: Percentage must be <= 100%
            if pct_val is not None and pct_val > 100:
                for col_cand in range(len(r) - 1, -1, -1):
                    cand_v = num(r[col_cand])
                    if cand_v is not None and 0 < cand_v <= 100:
                        if shares_val is None or shares_val == 0 or shares_val < cand_v:
                            shares_val = pct_val
                        pct_val = cand_v
                        break

            return t, {
                'investor': inv,
                'cls': cls_val,
                'ctrl': ctrl_val,
                'lf': lf_val,
                'domicile': dom,
                'shares': shares_val,
                'pct': pct_val
            }

        issuers = {}
        for i in range(hi+1, len(buffer)):
            t, item = parse_satu_row(buffer[i])
            if t and item:
                if t not in issuers: issuers[t] = []
                issuers[t].append(item)
        
        for r_raw in row_iter:
            r = ["" if x is None else x for x in r_raw]
            t, item = parse_satu_row(r)
            if t and item:
                if t not in issuers: issuers[t] = []
                issuers[t].append(item)
        wb.close()
        return {'kind': 'satu', 'date': date, 'issuers': issuers}
        
    if 'TOTAL SCRIPLESS' in flat and 'GOVERNMENT' in flat and 'INDIVIDUAL' in flat:
        hi = find_header_in_buffer('SHARE CODE')
        if hi < 0: hi = find_header_in_buffer('SHARE_CODE')
        hr = buffer[hi] if hi >= 0 else []
        cats = []
        totalCol = -1
        for c in range(3, len(hr)):
            nm = str(hr[c]).strip()
            if nm == 'TOTAL SCRIPLESS':
                totalCol = c
            elif nm:
                cats.append((c, nm))
                
        date = get_date_from_buffer(hi+1, 0)
        issuers = {}
        
        def process_klas_row(r):
            if len(r) < 2 or r[1] == '': return
            comp = {}
            for c, nm in cats:
                v = num(r[c]) if c < len(r) else None
                if v and v > 0: comp[nm] = v
            t = str(r[1]).strip()
            issuers[t] = {
                'total': num(r[totalCol]) if totalCol >= 0 and totalCol < len(r) else None,
                'comp': comp
            }
            
        for i in range(hi+1, len(buffer)):
            process_klas_row(buffer[i])
            
        for r_raw in row_iter:
            r = ["" if x is None else x for x in r_raw]
            process_klas_row(r)
            
        wb.close()
        return {'kind': 'klas', 'date': date, 'issuers': issuers}
        
    if 'STOCK_CODE' in flat or 'JUMLAH_SAHAM_BEREDAR' in flat or 'TOTAL_SAHAM_SCRIPLESS' in flat:
        hi = find_header_in_buffer('STOCK_CODE')
        if hi < 0: hi = find_header_in_buffer('SHARE_CODE')
        if hi < 0: hi = find_header_in_buffer('SHARE CODE')
        if hi < 0: hi = 1

        hr = buffer[hi] if hi >= 0 else []
        cats = []
        cur_cat = None
        start_c = -1
        totalCol = -1

        for c in range(3, len(hr)):
            cell_str = str(hr[c]).strip() if hr[c] else ''
            if 'TOTAL' in cell_str.upper() and ('SCRIPLESS' in cell_str.upper() or cell_str.upper() == 'TOTAL'):
                if cur_cat and start_c >= 0:
                    cats.append((start_c, c - 1, cur_cat))
                    cur_cat = None
                totalCol = c
                break
            elif cell_str:
                if cur_cat and start_c >= 0:
                    cats.append((start_c, c - 1, cur_cat))
                cur_cat = cell_str
                start_c = c
        if cur_cat and start_c >= 0 and (totalCol < 0 or start_c < totalCol):
            cats.append((start_c, (totalCol - 1) if totalCol > 0 else len(hr) - 1, cur_cat))

        while len(buffer) < hi + 3 + 6:
            try:
                r = next(row_iter)
                buffer.append(["" if x is None else x for x in r])
            except StopIteration:
                break

        date = get_date_from_buffer(hi + 2, 0)
        if not date:
            date = get_date_from_buffer(hi + 1, 0)

        is_tipe_file = any(c[2].upper() in ['LOCAL', 'FOREIGN', 'DOMESTIC', 'L', 'F'] for c in cats)
        issuers = {}

        if is_tipe_file:
            def process_tipe_row(r):
                if len(r) < 2 or not r[1] or str(r[1]).strip() in ['', 'STOCK_CODE', 'SHARE_CODE', 'SHARE CODE']:
                    return
                t = str(r[1]).strip()
                nonlocal date
                if not date and r[0]:
                    try:
                        d = pd.to_datetime(r[0])
                        date = d.strftime('%Y-%m-%d')
                    except Exception: pass

                tot = num(r[totalCol]) if totalCol >= 0 and totalCol < len(r) else 0
                dom = 0
                foreign = 0
                for sc, ec, cname in cats:
                    cn_up = cname.upper()
                    for col_i in range(sc, min(ec + 1, len(r))):
                        v = num(r[col_i])
                        if v:
                            if 'LOCAL' in cn_up or 'DOMESTIC' in cn_up or cn_up == 'L':
                                dom += v
                            elif 'FOREIGN' in cn_up or cn_up == 'F':
                                foreign += v

                if tot == 0: tot = dom + foreign
                issuers[t] = {'domestic': dom, 'foreign': foreign, 'total': tot}

            for i in range(hi + 2, len(buffer)):
                process_tipe_row(buffer[i])
            for r_raw in row_iter:
                r = ["" if x is None else x for x in r_raw]
                process_tipe_row(r)

            wb.close()
            return {'kind': 'tipe', 'date': date or '', 'issuers': issuers}
        else:
            EXCLUDE_CATS = {'LOCAL', 'FOREIGN', 'TOTAL LOCAL', 'TOTAL FOREIGN', 'TOTAL SCRIPLESS', 'TOTAL'}
            def process_new_klas_row(r):
                if len(r) < 2 or not r[1] or str(r[1]).strip() in ['', 'STOCK_CODE', 'SHARE_CODE', 'SHARE CODE']:
                    return
                t = str(r[1]).strip()
                nonlocal date
                if not date and r[0]:
                    try:
                        d = pd.to_datetime(r[0])
                        date = d.strftime('%Y-%m-%d')
                    except Exception: pass

                tot = num(r[totalCol]) if totalCol >= 0 and totalCol < len(r) else 0
                comp = {}
                for sc, ec, cname in cats:
                    clean_cname = cname.split(':')[1].strip() if ':' in cname else cname
                    if clean_cname.upper() in EXCLUDE_CATS:
                        continue
                    cat_sum = 0
                    for col_i in range(sc, min(ec + 1, len(r))):
                        v = num(r[col_i])
                        if v: cat_sum += v
                    if cat_sum > 0:
                        comp[clean_cname] = cat_sum

                issuers[t] = {
                    'total': tot if tot > 0 else sum(comp.values()),
                    'comp': comp
                }

            for i in range(hi + 2, len(buffer)):
                process_new_klas_row(buffer[i])
            for r_raw in row_iter:
                r = ["" if x is None else x for x in r_raw]
                process_new_klas_row(r)

            wb.close()
            return {'kind': 'klas', 'date': date or '', 'issuers': issuers}

    wb.close()
    return {'kind': 'unknown', 'date': '', 'issuers': {}}
def parse_date_sort_key(d_str):
    if not d_str:
        return 0
    d_str = str(d_str).strip()
    m_iso = re.match(r'^(\d{4})-(\d{2})-(\d{2})$', d_str)
    if m_iso:
        yr, mon, day = int(m_iso.group(1)), int(m_iso.group(2)), int(m_iso.group(3))
        return yr * 10000 + mon * 100 + day
    
    m_ksei = re.search(r'(\d{1,2})[-\s]?([A-Z]{3})[A-Z]*[-\s]?(\d{4})', d_str.upper())
    if m_ksei:
        months = {'JAN':1, 'FEB':2, 'MAR':3, 'APR':4, 'MAY':5, 'MEI':5, 'JUN':6, 'JUL':7, 'AUG':8, 'AGU':8, 'SEP':9, 'OCT':10, 'OKT':10, 'NOV':11, 'DEC':12, 'DES':12}
        day = int(m_ksei.group(1))
        mon = months.get(m_ksei.group(2), 1)
        yr = int(m_ksei.group(3))
        return yr * 10000 + mon * 100 + day
    
    try:
        dt = pd.to_datetime(d_str)
        return dt.year * 10000 + dt.month * 100 + dt.day
    except Exception:
        return 0

def collect_all_daily(primary_path):
    results = {}
    base_dir = os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
    
    if primary_path and primary_path != 'none':
        paths = primary_path.split('|')
        for p in paths:
            p = p.strip()
            if os.path.exists(p):
                try:
                    res = parse_ksei_workbook(p)
                    if res and res.get('dateNow') and len(res.get('issuers', {})) > 0:
                        results[res['dateNow']] = res
                except Exception as e:
                    sys.stderr.write(f"Warning: Failed to parse primary daily file {p}: {e}\n")

    search_dirs = [
        os.path.join(base_dir, "storage/app/private/ownership_excel"),
        os.path.join(base_dir, "storage/app/ownership_excel"),
        "storage/app/private/ownership_excel",
        "storage/app/ownership_excel"
    ]
    seen_dirs = set()
    candidate_files = []
    for d in search_dirs:
        abs_d = os.path.abspath(d)
        if abs_d not in seen_dirs and os.path.exists(abs_d):
            seen_dirs.add(abs_d)
            for fname in os.listdir(abs_d):
                if fname.endswith('.xlsx'):
                    candidate_files.append(os.path.join(abs_d, fname))

    candidate_files.sort(key=lambda f: os.path.getmtime(f), reverse=True)

    for filepath in candidate_files:
        fn_lower = os.path.basename(filepath).lower()
        if any(x in fn_lower for x in ['monthly_type', 'monthly_class', 'monthly_1pct', 'tipe', 'klasifikasi', 'satu-persen']):
            continue
        try:
            res = parse_ksei_workbook(filepath)
            if res and res.get('dateNow') and len(res.get('issuers', {})) > 0:
                if res['dateNow'] not in results:
                    results[res['dateNow']] = res
        except Exception:
            continue

    sorted_dates = sorted(results.keys(), key=parse_date_sort_key)
    return [results[d] for d in sorted_dates]

def collect_all_monthly(primary_path, target_kind):
    results = {}
    base_dir = os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
    
    if primary_path and primary_path != 'none':
        paths = primary_path.split('|')
        for p in paths:
            p = p.strip()
            if os.path.exists(p):
                try:
                    res = parse_monthly_workbook(p)
                    if res and res.get('kind') == target_kind and res.get('date'):
                        results[res['date']] = res
                except Exception as e:
                    sys.stderr.write(f"Warning: Failed to parse primary monthly file {p}: {e}\n")

    search_dirs = [
        os.path.join(base_dir, "storage/app/private/ownership_excel"),
        os.path.join(base_dir, "storage/app/ownership_excel"),
        "storage/app/private/ownership_excel",
        "storage/app/ownership_excel"
    ]
    seen_dirs = set()
    candidate_files = []
    for d in search_dirs:
        abs_d = os.path.abspath(d)
        if abs_d not in seen_dirs and os.path.exists(abs_d):
            seen_dirs.add(abs_d)
            for fname in os.listdir(abs_d):
                if fname.endswith('.xlsx'):
                    candidate_files.append(os.path.join(abs_d, fname))

    candidate_files.sort(key=lambda f: os.path.getmtime(f), reverse=True)

    for filepath in candidate_files:
        fn_lower = os.path.basename(filepath).lower()
        if 'daily_5pct' in fn_lower or 'lima-persen' in fn_lower:
            continue
        if target_kind == 'satu' and any(x in fn_lower for x in ['monthly_type', 'monthly_class', 'tipe', 'klasifikasi']):
            continue
        if target_kind == 'klas' and any(x in fn_lower for x in ['monthly_type', 'monthly_1pct', 'tipe', 'satu-persen']):
            continue
        if target_kind == 'tipe' and any(x in fn_lower for x in ['monthly_class', 'monthly_1pct', 'klasifikasi', 'satu-persen']):
            continue
        try:
            res = parse_monthly_workbook(filepath)
            if res and res.get('kind') == target_kind and res.get('date'):
                if res['date'] not in results:
                    results[res['date']] = res
        except Exception:
            continue

    sorted_dates = sorted(results.keys(), key=parse_date_sort_key)
    return [results[d] for d in sorted_dates]

def load_master_conglomerates(file_path, audits=None, edges=None):
    import openpyxl
    if not file_path or not os.path.exists(file_path):
        return {}
    try:
        wb = openpyxl.load_workbook(file_path, data_only=True, read_only=True)
        ws_idx = wb['Indeks 132 Jaringan'] if 'Indeks 132 Jaringan' in wb.sheetnames else None
        ws_claim = wb['63 Klaim Okt26 Audit'] if '63 Klaim Okt26 Audit' in wb.sheetnames else None
        if not ws_idx:
            wb.close()
            return {}

        claims = {}
        if ws_claim:
            for i, r in enumerate(ws_claim.iter_rows(values_only=True)):
                if i >= 4 and len(r) > 4 and r[3] and r[4]:
                    t = str(r[3]).strip().upper()
                    try:
                        pct = float(r[4])
                        claims[t] = {'pct': pct, 'holder': str(r[2]).strip() if r[2] else ''}
                    except Exception:
                        pass

        groups = {}
        for i, r in enumerate(ws_idx.iter_rows(values_only=True)):
            if i < 4 or not r or len(r) < 2 or not r[1]:
                continue
            name = str(r[1]).strip()
            parent = str(r[2]).strip() if len(r) > 2 and r[2] else name
            kategori = str(r[3]).strip() if len(r) > 3 and r[3] else ''
            core_str = str(r[4]).strip() if len(r) > 4 and r[4] and str(r[4]) != 'None' else ''
            minor_str = str(r[5]).strip() if len(r) > 5 and r[5] and str(r[5]) != 'None' else ''

            core_tickers = [t.strip().upper() for t in core_str.split(',') if t.strip()]
            minor_tickers = [t.strip().upper() for t in minor_str.split(',') if t.strip()]

            issuers = []
            for t in core_tickers:
                ek = f"E:{t}"
                pct = claims.get(t, {}).get('pct')
                if pct is None and audits and ek in audits:
                    audit = audits[ek]
                    pct = audit.get('top1') or (audit.get('controller', {}).get('pct') if audit.get('controller') else None)
                if pct is None and edges:
                    edge_t = next((e for e in edges if e.get('ticker') == t and e.get('pct')), None)
                    if edge_t:
                        pct = edge_t['pct']
                if pct is None:
                    pct = 50.0

                issuers.append({
                    'key': ek,
                    'ticker': t,
                    'controllerPct': round(float(pct), 2)
                })

            holdings = []
            for t in minor_tickers:
                ek = f"E:{t}"
                pct = claims.get(t, {}).get('pct')
                if pct is None and audits and ek in audits:
                    audit = audits[ek]
                    pct = audit.get('top3', 10.0)
                if pct is None:
                    pct = 10.0
                if pct > 25:
                    pct = 15.0

                holdings.append({
                    'key': ek,
                    'ticker': t,
                    'pct': round(float(pct), 2),
                    'holder': parent,
                    'controlling': False
                })

            clean_anchor = re.sub(r'[^A-Z0-9\s]', ' ', parent.upper()).strip()
            anchors = [{'key': f'I:{clean_anchor}', 'label': parent, 'kind': 'investor'}]

            groups[name] = {
                'label': name,
                'kategori': kategori,
                'issuerCount': len(issuers),
                'issuers': issuers,
                'holdings': holdings,
                'suspected': [],
                'anchors': anchors,
                'totalPct': round(sum(i['controllerPct'] for i in issuers), 2)
            }
        wb.close()
        return groups
    except Exception as e:
        sys.stderr.write(f"Warning: Failed to load conglomerates excel: {e}\n")
        return {}


def load_via_sheet(file_path):
    """Parse Sheet 17 ('17 Jalur Via' or 'Jalur Via') into AVENIR_VIA[grup][ticker]."""
    import openpyxl
    if not file_path or not os.path.exists(file_path):
        return {}
    try:
        wb = openpyxl.load_workbook(file_path, data_only=True, read_only=True)
        ws_name = next((s for s in wb.sheetnames if 'jalur via' in s.lower()), None)
        if not ws_name:
            wb.close()
            return {}
        ws = wb[ws_name]
        via_map = {}
        for i, r in enumerate(ws.iter_rows(values_only=True)):
            if i < 4 or not r or len(r) < 12 or not r[1] or not r[2]:
                continue
            grp = str(r[1]).strip()
            tkr = str(r[2]).strip().upper()
            jenis = str(r[4] or '').strip()
            holder = str(r[5] or '').strip()
            via_txt = str(r[6] or '').strip()
            pct = None
            try:
                if r[7] is not None and str(r[7]).strip() != '':
                    pct = float(r[7])
            except Exception:
                pct = None
            hit = str(r[8] or '').strip()
            tot_pct = 0.0
            try:
                if r[9] is not None and str(r[9]).strip() != '':
                    tot_pct = float(r[9])
            except Exception:
                tot_pct = 0.0
            peran = str(r[10] or '').strip()
            top = str(r[11] or '').strip()
            st = str(r[12] or '').strip() if len(r) > 12 else ''

            g_obj = via_map.setdefault(grp, {})
            entry = g_obj.setdefault(tkr, {
                'minor': not jenis.lower().startswith('inti') and not jenis.lower().startswith('bumn') and not jenis.lower().startswith('jalur kendali'),
                'top': top,
                'known': tot_pct > 0,
                'peran': peran,
                'pct': round(tot_pct, 2),
                'rows': [],
            })
            entry['rows'].append({
                'h': holder,
                'pct': pct,
                'via': via_txt,
                'st': st,
                'hit': hit,
            })
        wb.close()
        return via_map
    except Exception as e:
        sys.stderr.write(f"Warning: Failed to parse Sheet 17 Jalur Via: {e}\n")
        return {}

def main():
    if len(sys.argv) < 7:
        print("Usage: python3 build_ownership_excel.py <daily5pct.xlsx> <type.xlsx> <klasifikasi.xlsx> <1pct.xlsx> <brokers.json> <master_stocks.json>")
        sys.exit(1)

    daily_path = sys.argv[1]
    type_path = sys.argv[2]
    klas_path = sys.argv[3]
    satu_path = sys.argv[4]
    brokers_path = sys.argv[5]
    master_stocks_path = sys.argv[6]

    default_mapping = "docs/PRD/ownership/Avenir_Master_Konglomerasi_TERINTEGRASI_RisetMendalam_15Nov2026.xlsx"
    if not os.path.exists(default_mapping):
        default_mapping = "storage/app/private/ownership_excel/Avenir_Master_Konglomerasi_TERINTEGRASI_RisetMendalam_15Nov2026.xlsx"
    if not os.path.exists(default_mapping):
        default_mapping = "docs/PRD/ownership/Ownership_Mapping-4.xlsx"
    if not os.path.exists(default_mapping):
        default_mapping = "docs/PRD/ownership/Ownership_Mapping-3.xlsx"
    mapping_path = sys.argv[7] if len(sys.argv) > 7 else default_mapping
    mapping_data = parse_ownership_mapping_excel(mapping_path)

    try:
        daily_snapshots = collect_all_daily(daily_path)
        satu_snapshots = collect_all_monthly(satu_path, 'satu')
        klas_snapshots = collect_all_monthly(klas_path, 'klas')
        tipe_snapshots = collect_all_monthly(type_path, 'tipe')

        daily_res = daily_snapshots[-1] if daily_snapshots else parse_ksei_workbook(daily_path)
        satu_res = satu_snapshots[-1] if satu_snapshots else parse_monthly_workbook(satu_path)
        type_res = tipe_snapshots[-1] if tipe_snapshots else parse_monthly_workbook(type_path)
        klas_res = klas_snapshots[-1] if klas_snapshots else parse_monthly_workbook(klas_path)
        
        with open(brokers_path, 'r') as f:
            brokers = json.load(f)
            
        with open(master_stocks_path, 'r') as f:
            master_stocks_data = json.load(f)
            master_stocks = master_stocks_data.get('byCode', {})
            
    except Exception as e:
        print(json.dumps({"status": "error", "message": f"Failed to parse files: {str(e)}"}))
        sys.exit(1)


    # Convert to the DATA format required by Avenir Ownership Graph
    # -----------------------------------------------------------
    stats = {
        "latestDate": daily_res['dateNow'] if daily_res and daily_res.get('dateNow') else (satu_res['date'] if satu_res and satu_res.get('date') else ''),
        "prevDate": daily_res['datePrev'] if daily_res else '',
        "dates": [daily_res['dateNow'], daily_res['datePrev']] if daily_res and daily_res.get('dateNow') else [],
        "issuersLatest": len(daily_res['issuers']) if daily_res and daily_res.get('issuers') else 0,
        "entities": 0,
        "edges": 0,
        "changes": 0,
        "defaultKey": f"E:{list(daily_res['issuers'].keys())[0]}" if daily_res and daily_res.get('issuers') else ""
    }

    entities = {}
    edges = []
    changes = []
    audits = {}
    groups = {}
    shadow = {"connectorCount": 0, "sharedHolders": []}
    institutions = {"top": [], "flow": {"buy": [], "sell": []}}
    govHoldings = []
    
    # Prefer 1% monthly composition (satu_res) for primary graph topology if available, else daily 5%
    graph_source = (satu_res and satu_res.get('issuers')) and satu_res['issuers'] or (daily_res and daily_res.get('issuers') or {})
    if daily_res and daily_res.get('dateNow'):
        stats['latestDate'] = daily_res['dateNow']
    elif satu_res and satu_res.get('date'):
        stats['latestDate'] = satu_res['date']

    for ticker, holds in graph_source.items():
        ek = get_entity_key('issuer', ticker)
        if ek not in entities:
            ms = master_stocks.get(ticker, {})
            entities[ek] = {
                "key": ek, "label": ticker, "ticker": ticker,
                "kind": "issuer", "norm": ticker, "listed": True,
                "logo_url": ms.get("logo_url", ""),
                "sector": ms.get("sector", ""),
                "sub_industry": ms.get("sub_industry", ""),
                "is_sharia": ms.get("is_sharia", False)
            }
        
        for h in holds:
            inv_name = h.get('investor')
            if not inv_name: continue
            ik = get_entity_key('investor', inv_name, master_stocks)
            if ik not in entities:
                if ik.startswith('E:'):
                    matched_ticker = ik[2:]
                    ms = master_stocks.get(matched_ticker, {})
                    entities[ik] = {
                        "key": ik, "label": inv_name, "ticker": matched_ticker,
                        "kind": "issuer", "norm": matched_ticker, "listed": True,
                        "logo_url": ms.get("logo_url", ""),
                        "sector": ms.get("sector", ""),
                        "sub_industry": ms.get("sub_industry", ""),
                        "is_sharia": ms.get("is_sharia", False)
                    }
                else:
                    entities[ik] = {
                        "key": ik, "label": inv_name, "kind": "investor", "norm": inv_name, "listed": False
                    }
            
            pct_val = h.get('pctNow') if 'pctNow' in h else h.get('pct')
            shares_val = h.get('sharesNow') if 'sharesNow' in h else h.get('shares')

            # Guardrail: pct_val must not exceed 100%
            if pct_val and pct_val > 100:
                if shares_val is None or shares_val == 0 or shares_val < pct_val:
                    shares_val = pct_val
                pct_val = h.get('percentage') or h.get('pctReal')
                if pct_val is not None and pct_val > 100:
                    pct_val = None

            lf_val = resolve_ksei_lf(h.get('lf') or h.get('type'), h.get('domicile')) or 'L'
            cls_val = h.get('cls') or h.get('type') or ''

            # Map Edge
            if pct_val:
                edges.append({
                    "from": ik, "to": ek, "pct": pct_val, "shares": shares_val,
                    "investor": inv_name, "issuer": ticker, "ticker": ticker,
                    "classification": cls_val, "local_foreign": lf_val,
                    "is_government": "PEMERINTAH" in inv_name.upper()
                })

    # Always generate changes from daily 5% movements and register entities
    for ticker, holds in daily_res['issuers'].items():
        ek = get_entity_key('issuer', ticker)
        if ek not in entities:
            ms = master_stocks.get(ticker, {})
            entities[ek] = {
                "key": ek, "label": ticker, "ticker": ticker,
                "kind": "issuer", "norm": ticker, "listed": True,
                "logo_url": ms.get("logo_url", ""),
                "sector": ms.get("sector", ""),
                "sub_industry": ms.get("sub_industry", ""),
                "is_sharia": ms.get("is_sharia", False)
            }
        for h in holds:
            inv_name = h.get('investor')
            if not inv_name: continue
            ik = get_entity_key('investor', inv_name, master_stocks)
            if ik not in entities:
                if ik.startswith('E:'):
                    matched_ticker = ik[2:]
                    ms = master_stocks.get(matched_ticker, {})
                    entities[ik] = {
                        "key": ik, "label": inv_name, "ticker": matched_ticker,
                        "kind": "issuer", "norm": matched_ticker, "listed": True,
                        "logo_url": ms.get("logo_url", ""),
                        "sector": ms.get("sector", ""),
                        "sub_industry": ms.get("sub_industry", ""),
                        "is_sharia": ms.get("is_sharia", False)
                    }
                else:
                    entities[ik] = {
                        "key": ik, "label": inv_name, "kind": "investor", "norm": inv_name, "listed": False
                    }
            if h.get('change'):
                pct_now = h.get('pctNow')
                pct_prev = h.get('pctPrev')
                delta_pct = round(pct_now - pct_prev, 4) if (pct_now is not None and pct_prev is not None) else None
                changes.append({
                    "from": ik, "to": ek, "investor": inv_name, "ticker": ticker, "issuer": ticker,
                    "direction": "BUY" if h['change'] > 0 else "SELL",
                    "date": daily_res.get('dateNow') or '',
                    "latestShares": h.get('sharesNow'),
                    "prevShares": h.get('sharesPrev'),
                    "latestPct": pct_now if pct_now is not None else 0,
                    "prevPct": pct_prev,
                    "deltaPct": delta_pct,
                    "deltaShares": h['change'],
                    "magnitude": abs(h['change']),
                    "broker": h.get('broker') or '',
                    "domicile": h.get('domicile') or '',
                    "localForeign": resolve_ksei_lf(h.get('lf') or h.get('type'), h.get('domicile')),
                    "classification": h.get('type',''),
                    "isGovernment": "PEMERINTAH" in inv_name.upper()
                })
                
    stats['entities'] = len(entities)
    stats['edges'] = len(edges)
    stats['changes'] = len(changes)

    # -----------------------------------------------------------
    # Hitung stats move (untuk Change Monitor hero cards)
    # -----------------------------------------------------------
    stats['moveIncrease'] = sum(1 for c in changes if c['direction'] == 'BUY')
    stats['moveNew']      = sum(1 for c in changes if c['direction'] == 'NEW')
    stats['moveDecrease'] = sum(1 for c in changes if c['direction'] == 'SELL')
    stats['moveExit']     = sum(1 for c in changes if c['direction'] == 'EXIT')

    # Hitung issuers yang dimiliki entitas pemerintah
    gov_issuers = set()
    for e in edges:
        if e.get('is_government') or 'PEMERINTAH' in str(e.get('investor','')).upper():
            gov_issuers.add(e['to'])
    stats['govIssuers'] = len(gov_issuers)

    # -----------------------------------------------------------
    # Build audits per issuer (HHI, residual, floatProxy)
    # -----------------------------------------------------------
    from collections import defaultdict
    issuer_edges = defaultdict(list)
    for e in edges:
        issuer_edges[e['to']].append(e)

    for ek, elist in issuer_edges.items():
        elist.sort(key=lambda x: x['pct'], reverse=True)
        total_pct = sum(e['pct'] for e in elist)
        hhi = int(sum((e['pct'] ** 2) for e in elist))
        residual = max(0.0, 100.0 - total_pct)
        float_proxy = residual
        has_gov = any(e.get('is_government') for e in elist)
        n_owners = len(elist)
        if total_pct >= 50:
            control_label = 'Terkonsentrasi tinggi'
        elif total_pct >= 25:
            control_label = 'Terkonsentrasi sedang'
        else:
            control_label = 'Tersebar'
        ticker = ek.replace('E:', '')
        m_info = mapping_data.get(ticker, {})

        # Confidence score: proxy kualitas data (0–100)
        conf = 50
        if total_pct >= 75: conf += 20
        elif total_pct >= 50: conf += 10
        if m_info.get('ubo'): conf += 15
        if n_owners >= 3: conf += 5
        if residual > 60: conf -= 20
        elif residual > 40: conf -= 10
        confidence = max(0, min(100, conf))

        # Risk score berdasarkan HHI & residual
        risk_score = min(100, int(hhi / 100) + int(residual / 2))
        if risk_score >= 70: risk_label = 'High'
        elif risk_score >= 40: risk_label = 'Medium'
        else: risk_label = 'Low'

        # Local/Foreign/Unknown breakdown
        local_pct = sum(e['pct'] for e in elist if e.get('local_foreign') == 'L')
        foreign_pct = sum(e['pct'] for e in elist if e.get('local_foreign') == 'F')
        unknown_pct = max(0.0, total_pct - local_pct - foreign_pct)

        # Issuer name from entities
        issuer_name = entities.get(ek, {}).get('label', ticker)

        sorted_pcts = sorted([e['pct'] for e in elist], reverse=True)
        top1 = sorted_pcts[0] if sorted_pcts else 0.0
        top3 = sum(sorted_pcts[:3])
        top5 = sum(sorted_pcts[:5])
        cum_p = 0.0
        nakamoto50 = 0
        for p in sorted_pcts:
            cum_p += p
            nakamoto50 += 1
            if cum_p >= 50.0:
                break
        if cum_p < 50.0 and residual > 0:
            nakamoto50 += 1

        gov_pct = sum(e['pct'] for e in elist if e.get('is_government'))

        audits[ek] = {
            'top1': round(top1, 2),
            'top3': round(top3, 2),
            'top5': round(top5, 2),
            'nakamoto50': nakamoto50,
            'govPct': round(gov_pct, 2),
            'hhi': hhi,
            'residual': round(residual, 2),
            'floatProxy': round(float_proxy, 2),
            'totalMapped': round(total_pct, 2),
            'nOwners': n_owners,
            'hasGov': has_gov,
            'controlLabel': control_label,
            'confidence': confidence,
            'riskScore': risk_score,
            'riskLabel': risk_label,
            'ticker': ticker,
            'issuer': issuer_name,
            'localPct': round(local_pct, 2),
            'foreignPct': round(foreign_pct, 2),
            'unknownPct': round(unknown_pct, 2),
            'ubo': m_info.get('ubo', ''),
            'controller': {
                'name': (elist[0]['investor'] if elist else (m_info.get('pengendali') or m_info.get('ubo') or '-')),
                'pct': elist[0]['pct'] if elist else 0,
                'type': 'Pemerintah' if has_gov else 'Holding/Investor'
            } if (elist or m_info.get('ubo') or m_info.get('pengendali')) else None,
            'pdfLink': m_info.get('pdf_link', ''),
            'pengendaliLangsung': m_info.get('pengendali', ''),
            'alamatPengendali': m_info.get('alamat', ''),
            'indikasiProxy': m_info.get('indikasi_proxy', ''),
            'statusEkstraksi': m_info.get('status', '')
        }


    # -----------------------------------------------------------
    # Build govHoldings (list of edges oleh entitas pemerintah)
    # -----------------------------------------------------------
    GOV_KEYWORDS = ['PEMERINTAH', 'REPUBLIK INDONESIA', 'NEGARA', 'BUMN', 'DANAREKSA', 'PERUSAHAAN PENGELOLA ASET', 'TASPEN', 'ASABRI', 'BPJS', 'KEMENTERIAN', 'SOVEREIGN', 'GOVERNMENT OF', 'SINGAPORE GVT', 'TEMASEK']
    govHoldings = [
        {'investor': e['investor'], 'ticker': e['ticker'], 'issuer': e['issuer'],
         'pct': e['pct'], 'shares': e.get('shares', 0), 'classification': e.get('classification', 'BUMN / Pemerintah')}
        for e in edges if e.get('is_government') or any(k in str(e.get('investor', '')).upper() for k in GOV_KEYWORDS)
    ]
    govHoldings.sort(key=lambda x: x['pct'], reverse=True)

    # -----------------------------------------------------------
    # Build investorSummaries & institutions
    # -----------------------------------------------------------
    inv_map = defaultdict(lambda: {'issuers': [], 'totalPct': 0.0, 'label': '', 'classification': 'Institusi', 'local_foreign': 'L'})
    for e in edges:
        ik = e['from']
        inv_map[ik]['label'] = e['investor']
        inv_map[ik]['classification'] = e.get('classification', 'Institusi')
        inv_map[ik]['local_foreign'] = e.get('local_foreign', 'L')
        inv_map[ik]['issuers'].append({'key': e['to'], 'ticker': e['ticker'], 'pct': e['pct']})
        inv_map[ik]['totalPct'] += e['pct']

    investorSummaries = {k: {'label': v['label'], 'nIssuers': len(v['issuers']),
                              'totalPct': round(v['totalPct'], 2),
                              'issuers': sorted(v['issuers'], key=lambda x: x['pct'], reverse=True)[:10]}
                         for k, v in inv_map.items()}

    top_inst = []
    for ik, v in inv_map.items():
        if ik.startswith('UBO:'): continue
        sorted_iss = sorted(v['issuers'], key=lambda x: x['pct'], reverse=True)
        top_inst.append({
            'key': ik,
            'label': v['label'],
            'holdingCount': len(v['issuers']),
            'pts': round(v['totalPct'], 2),
            'foreign': v['local_foreign'] == 'F',
            'cls': v['classification'],
            'largestTicker': sorted_iss[0]['ticker'] if sorted_iss else '—',
            'topIssuers': sorted_iss[:10]
        })
    top_inst.sort(key=lambda x: (x['holdingCount'], x['pts']), reverse=True)

    institutions = {
        "top": top_inst[:100],
        "flow": {"buy": [], "sell": []}
    }

    # -----------------------------------------------------------
    # Build groups (Master 132 Jaringan Konglomerasi BEI)
    # -----------------------------------------------------------
    base_dir = os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
    conglom_candidates = [
        os.path.join(base_dir, "docs/PRD/ownership/Avenir_Master_Konglomerasi_BEI_132_Jaringan_Nov2026.xlsx"),
        os.path.join(base_dir, "storage/app/private/ownership_excel/Avenir_Master_Konglomerasi_BEI_132_Jaringan_Nov2026.xlsx"),
        "/home/hasanarofid/Downloads/Avenir_Master_Konglomerasi_BEI_132_Jaringan_Nov2026.xlsx",
        "docs/PRD/ownership/Avenir_Master_Konglomerasi_BEI_132_Jaringan_Nov2026.xlsx"
    ]
    conglom_file = next((p for p in conglom_candidates if os.path.exists(p)), None)
    if conglom_file:
        groups = load_master_conglomerates(conglom_file, audits, edges)

    # Heuristic fallback if master excel is not present
    if not groups:
        for ik, summary in investorSummaries.items():
            if summary['nIssuers'] >= 2:
                lbl_up = summary['label'].upper()
                # Exclude custodian, nominee, and pension/social security funds from conglomerates
                if any(w in lbl_up for w in ['BANK', 'SEKURITAS', 'SECURITIES', 'NOMINEE', 'CUSTODIAN', 'KUSTODIAN', 'DJS KETENAGAKERJAAN', 'BPJS']):
                    continue
                ctrl_issuers = []
                minor_holdings = []
                for i in summary['issuers']:
                    ek = f"E:{i['ticker']}"
                    if i['pct'] >= 20:
                        ctrl_issuers.append({
                            'key': ek,
                            'ticker': i['ticker'],
                            'controllerPct': round(i['pct'], 2)
                        })
                    elif i['pct'] >= 1:
                        minor_holdings.append({
                            'key': ek,
                            'ticker': i['ticker'],
                            'pct': round(i['pct'], 2),
                            'holder': summary['label'],
                            'controlling': False
                        })
                if ctrl_issuers or minor_holdings:
                    groups[ik] = {
                        'label': summary['label'],
                        'issuerCount': len(ctrl_issuers),
                        'issuers': ctrl_issuers,
                        'holdings': minor_holdings,
                        'suspected': [],
                        'anchors': [{'key': ik, 'label': summary['label'], 'kind': 'investor'}],
                        'totalPct': summary['totalPct']
                    }

    # -----------------------------------------------------------
    # Build shadow network (sharedHolders across issuers >= 2)
    # -----------------------------------------------------------
    shadow_list = []
    for ik, summary in investorSummaries.items():
        if summary['nIssuers'] >= 2:
            inv_name = summary['label']
            issuers_list = []
            for i in summary['issuers']:
                ek = f"E:{i['ticker']}"
                issuers_list.append({
                    'key': ek,
                    'ticker': i['ticker'],
                    'pct': round(i['pct'], 2)
                })
            
            first_edge = next((e for e in edges if e['from'] == ik), None)
            cls_name = first_edge.get('classification', 'Investor') if first_edge else 'Investor'
            is_gov = any(e.get('is_government') for e in edges if e['from'] == ik)

            shadow_list.append({
                'holder': inv_name,
                'count': len(issuers_list),
                'cls': cls_name,
                'isGov': is_gov,
                'issuers': issuers_list
            })

    shadow_list.sort(key=lambda x: x['count'], reverse=True)
    shadow = {
        "connectorCount": len(shadow_list),
        "sharedHolders": shadow_list
    }

    # -----------------------------------------------------------
    # Prepare the Insider & Monthly Data for Vue Client rendering
    # -----------------------------------------------------------
    
    # Compact historical non-moving rows in daily_snapshots so ownership_history JSON stays fast & lightweight
    raw_snaps = daily_snapshots if daily_snapshots else [daily_res]
    compacted_snaps = []
    last_snap_idx = len(raw_snaps) - 1
    for s_idx, snap in enumerate(raw_snaps):
        if not snap or not isinstance(snap, dict):
            continue
        if s_idx == last_snap_idx:
            compacted_snaps.append(snap)
            continue
        comp_issuers = {}
        for tkr, rows in (snap.get('issuers') or {}).items():
            c_rows = []
            for r in rows:
                if r.get('change') or r.get('source') == 'Laporan IDX' or r.get('pdfUrl'):
                    c_rows.append(r)
                else:
                    c_rows.append({
                        'investor': r.get('investor', ''),
                        'pctNow': r.get('pctNow'),
                        'sharesNow': r.get('sharesNow'),
                    })
            if c_rows:
                compacted_issuers_tkr = c_rows
                comp_issuers[tkr] = compacted_issuers_tkr
        compacted_snaps.append({
            'dateNow': snap.get('dateNow', ''),
            'datePrev': snap.get('datePrev', ''),
            'source': snap.get('source', 'KSEI >=5%'),
            'issuers': comp_issuers,
        })

    DATA = {
        "status": "success",
        "stats": stats,
        "entities": entities,
        "edges": edges,
        "changes": changes,
        "audits": audits,
        "groups": groups,
        "shadow": shadow,
        "institutions": institutions,
        "govHoldings": govHoldings,
        "investorSummaries": {},
        # Provide raw outputs for Vue client
        "insiderData": {
            "snapshots": compacted_snaps
        },
        "monthlyData": {
            "satu": satu_snapshots if satu_snapshots else [satu_res],
            "klas": klas_snapshots if klas_snapshots else [klas_res],
            "tipe": tipe_snapshots if tipe_snapshots else [type_res]
        },
        "brokerDict": brokers
    }

    print(json.dumps(DATA, ensure_ascii=False, separators=(',', ':')))

if __name__ == '__main__':
    main()
