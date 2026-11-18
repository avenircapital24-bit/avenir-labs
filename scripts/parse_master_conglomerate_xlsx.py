#!/usr/bin/env python3
import sys
import json
import re
import openpyxl


def clean_str(val):
    if val is None:
        return ''
    s = str(val).strip()
    return '' if s.lower() == 'none' else s


def parse_float(val):
    s = clean_str(val)
    if not s:
        return None
    s = s.replace('%', '').replace(',', '.').strip()
    try:
        return round(float(s), 4)
    except Exception:
        return None


def split_tickers(val):
    s = clean_str(val)
    if not s:
        return []
    out = []
    for part in re.split(r'[,;|]+', s):
        t = part.strip().upper()
        if t and len(t) <= 10 and t not in out:
            out.append(t)
    return out


def parse_excel(xlsx_path):
    wb = openpyxl.load_workbook(xlsx_path, read_only=True, data_only=True)

    # 1. Audit UBO 122 (lookup by Group ID and Group Name)
    audit_by_code = {}
    audit_by_name = {}
    if '10 Audit UBO 122' in wb.sheetnames:
        ws = wb['10 Audit UBO 122']
        for i, r in enumerate(ws.iter_rows(values_only=True)):
            if i < 1 or not r or len(r) < 2:
                continue
            code = clean_str(r[0])
            name = clean_str(r[1])
            if not code or not name:
                continue
            tier_raw = clean_str(r[3]) if len(r) > 3 else ''
            tier = tier_raw.split('—')[0].strip()[:1].upper() if tier_raw else ''
            item = {
                'group_code': code,
                'name': name,
                'ubo_identity': clean_str(r[2]) if len(r) > 2 else '',
                'audit_tier': tier,
                'audit_tier_label': tier_raw,
                'audit_type': clean_str(r[4]) if len(r) > 4 else '',
                'anchor_ticker': clean_str(r[5]).split(',')[0].strip().upper() if len(r) > 5 and r[5] else '',
                'chain_note': clean_str(r[6]) if len(r) > 6 else '',
                'source_url': clean_str(r[7]) if len(r) > 7 else '',
                'review_date': clean_str(r[8])[:10] if len(r) > 8 and r[8] else None,
                'priority': clean_str(r[9]) if len(r) > 9 else '',
            }
            audit_by_code[code] = item
            audit_by_name[name] = item

    # 2. 01 Grup Konsolidasi (122 master groups)
    groups = []
    group_code_by_name = {}
    if '01 Grup Konsolidasi' in wb.sheetnames:
        ws = wb['01 Grup Konsolidasi']
        for i, r in enumerate(ws.iter_rows(values_only=True)):
            if i < 4 or not r or len(r) < 2:
                continue
            code = clean_str(r[0])
            name = clean_str(r[1])
            if not code or not name or not code.startswith('GRP-'):
                continue

            aud = audit_by_code.get(code) or audit_by_name.get(name) or {}
            tier_raw = aud.get('audit_tier_label') or (clean_str(r[4]) if len(r) > 4 else '')
            tier = aud.get('audit_tier') or (tier_raw.split('—')[0].strip()[:1].upper() if tier_raw else 'D')

            aliases = [a.strip() for a in clean_str(r[5]).split('|') if a.strip()] if len(r) > 5 else []
            core_tickers = split_tickers(r[10]) if len(r) > 10 else []
            other_tickers = split_tickers(r[11]) if len(r) > 11 else []
            anchor_raw = clean_str(r[15]) if len(r) > 15 else ''
            anchor_ticker = aud.get('anchor_ticker') or (split_tickers(anchor_raw)[0] if anchor_raw else (core_tickers[0] if core_tickers else ''))

            groups.append({
                'group_code': code,
                'name': name,
                'category': clean_str(r[2]) if len(r) > 2 else '',
                'ubo_identity': aud.get('ubo_identity') or (clean_str(r[3]) if len(r) > 3 else ''),
                'audit_tier': tier,
                'audit_tier_label': tier_raw,
                'audit_type': aud.get('audit_type') or (clean_str(r[13]) if len(r) > 13 else ''),
                'anchor_ticker': anchor_ticker,
                'chain_note': aud.get('chain_note') or (clean_str(r[16]) if len(r) > 16 else ''),
                'source_url': aud.get('source_url') or (clean_str(r[17]) if len(r) > 17 else ''),
                'review_date': aud.get('review_date'),
                'priority': aud.get('priority') or '',
                'alias_names': aliases,
                'core_tickers': core_tickers,
                'other_tickers': other_tickers,
            })
            group_code_by_name[name.lower()] = code
            for al in aliases:
                group_code_by_name.setdefault(al.lower(), code)

    # 3. Claims from 04 Chain & Cross and 14 Holdings Terkumpul
    claims = []
    if '04 Chain & Cross' in wb.sheetnames:
        ws = wb['04 Chain & Cross']
        for i, r in enumerate(ws.iter_rows(values_only=True)):
            if i < 4 or not r or len(r) < 3:
                continue
            g_name = clean_str(r[0])
            ticker = clean_str(r[2]).upper()
            if not g_name or not ticker:
                continue
            claims.append({
                'group_code': group_code_by_name.get(g_name.lower()),
                'group_name': g_name,
                'ticker': ticker,
                'legal_holder': clean_str(r[1]),
                'direct_pct': parse_float(r[3]) if len(r) > 3 else None,
                'snapshot_date': clean_str(r[4])[:20] if len(r) > 4 else '',
                'relation_type': clean_str(r[5]) if len(r) > 5 else '',
                'audit_status': clean_str(r[6]) if len(r) > 6 else '',
                'chain_note': clean_str(r[7]) if len(r) > 7 else '',
                'source_sheet': '04 Chain & Cross',
                'source_url': clean_str(r[8]) if len(r) > 8 else '',
            })

    if '14 Holdings Terkumpul' in wb.sheetnames:
        ws = wb['14 Holdings Terkumpul']
        for i, r in enumerate(ws.iter_rows(values_only=True)):
            if i < 1 or not r or len(r) < 5:
                continue
            ticker = clean_str(r[1]).upper()
            g_name = clean_str(r[4])
            if not ticker or not g_name:
                continue
            claims.append({
                'group_code': group_code_by_name.get(g_name.lower()),
                'group_name': g_name,
                'ticker': ticker,
                'legal_holder': clean_str(r[2]),
                'direct_pct': parse_float(r[3]) if len(r) > 3 else None,
                'snapshot_date': clean_str(r[0])[:20],
                'relation_type': clean_str(r[5]) if len(r) > 5 else '',
                'audit_status': clean_str(r[6]) if len(r) > 6 else '',
                'chain_note': clean_str(r[8]) if len(r) > 8 else '',
                'source_sheet': clean_str(r[8]) if len(r) > 8 and clean_str(r[8]) else '14 Holdings Terkumpul',
                'source_url': clean_str(r[7]) if len(r) > 7 else '',
            })

    # 4. Delisting Nov26
    delisted = {}
    if '15 Delisting Nov26' in wb.sheetnames:
        ws = wb['15 Delisting Nov26']
        for i, r in enumerate(ws.iter_rows(values_only=True)):
            if i < 1 or not r or not r[0]:
                continue
            t = clean_str(r[0]).upper()
            if t:
                delisted[t] = clean_str(r[2])[:20] if len(r) > 2 else ''

    # 5. Universe Ticker
    universe = []
    if '13 Universe Ticker' in wb.sheetnames:
        ws = wb['13 Universe Ticker']
        for i, r in enumerate(ws.iter_rows(values_only=True)):
            if i < 1 or not r or not r[0]:
                continue
            t = clean_str(r[0]).upper()
            if not t or len(t) > 10:
                continue
            try:
                c_cnt = int(float(clean_str(r[7]))) if len(r) > 7 and clean_str(r[7]) else 0
            except Exception:
                c_cnt = 0
            try:
                o_cnt = int(float(clean_str(r[8]))) if len(r) > 8 and clean_str(r[8]) else 0
            except Exception:
                o_cnt = 0

            universe.append({
                'ticker': t,
                'issuer_name': clean_str(r[1]) if len(r) > 1 else '',
                'universe_status': clean_str(r[2]) if len(r) > 2 else '',
                'ultimate_group': clean_str(r[3]) if len(r) > 3 else '',
                'ubo_controller': clean_str(r[4]) if len(r) > 4 else '',
                'control_status': clean_str(r[5]) if len(r) > 5 else '',
                'minority_groups': clean_str(r[6]) if len(r) > 6 else '',
                'core_count': c_cnt,
                'other_count': o_cnt,
                'chain_note': clean_str(r[9]) if len(r) > 9 else '',
                'direct_holder': clean_str(r[10]) if len(r) > 10 else '',
                'direct_pct': parse_float(r[11]) if len(r) > 11 else None,
                'is_delisted': t in delisted,
                'delisted_effective_date': delisted.get(t),
            })

    wb.close()
    return {
        'status': 'success',
        'groups': groups,
        'claims': claims,
        'universe': universe,
    }


if __name__ == '__main__':
    if len(sys.argv) < 2:
        print(json.dumps({'status': 'error', 'message': 'Missing xlsx path'}))
        sys.exit(1)
    print(json.dumps(parse_excel(sys.argv[1])))

