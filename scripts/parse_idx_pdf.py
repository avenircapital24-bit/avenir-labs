#!/usr/bin/env python3
import sys
import os
import re
import json
import subprocess
from datetime import date
from decimal import Decimal


MONTHS = ('jan januari january', 'feb februari february', 'mar maret march',
          'apr april', 'mei may', 'jun juni june', 'jul juli july',
          'agu aug agustus august', 'sep september', 'okt oct oktober october',
          'nov november', 'des dec desember december')
DATE_PATTERN = r'(\d{1,2})[-/\s]+([A-Za-z]+|\d{1,2})[-/\s]+(\d{4})'


def iso_date(value):
    match = re.fullmatch(DATE_PATTERN, value.strip())
    if not match:
        return None
    day, month, year = match.groups()
    month = int(month) if month.isdigit() else next(
        (i for i, names in enumerate(MONTHS, 1) if month.lower() in names.split()), 0)
    try:
        return date(int(year), month, int(day)).isoformat()
    except ValueError:
        return None


def id_decimal(value):
    value = value.strip()
    if not re.fullmatch(r'(?:\d{1,3}(?:\.\d{3})+|\d+)(?:,\d+)?', value):
        return None
    return Decimal(value.replace('.', '').replace(',', '.'))


def transaction_rows(text):
    lines = text.splitlines()
    for i, header in enumerate(lines):
        columns = re.search(r'\bJumlah\s+Klasifikasi\s+Harga\s+Tanggal\s+Tujuan\b', header)
        if not columns:
            continue
        qty_col, class_col, price_col, date_col, purpose_col = (
            header.index(word, columns.start()) for word in ('Jumlah', 'Klasifikasi', 'Harga', 'Tanggal', 'Tujuan'))
        for block in re.split(r'\n\s*\n', '\n'.join(lines[i + 1:])):
            block_lines = block.splitlines()
            # Stop at the next section, rather than matching narrative or English duplicates.
            if any(re.match(r'\s*(?:Keterangan|Dokumen ini|Go To|Nomor\s*:|Jenis\s+Repurchase)\b', line, re.I) for line in block_lines):
                break
            actions = [(j, re.match(r'\s*(Pembelian|Penjualan)\b', line)) for j, line in enumerate(block_lines)]
            actions = [(j, m) for j, m in actions if m]
            for index, (j, action) in enumerate(actions):
                line = block_lines[j]
                start = (actions[index - 1][0] + j) // 2 + 1 if index else 0
                end = (j + actions[index + 1][0]) // 2 + 1 if index + 1 < len(actions) else len(block_lines)
                tx_date = iso_date(''.join(l[date_col:purpose_col].strip() for l in block_lines[start:end]))
                quantity = id_decimal(line[qty_col - 2:class_col])
                price = id_decimal(line[price_col - 1:date_col])
                yield ('Buy' if action.group(1) == 'Pembelian' else 'Sell', tx_date, quantity, price)
        break


def validate_disclosure(item, errors=()):
    reasons = list(errors)
    if item['reporter_name'].strip().lower() in ('', '-', '—', 'null', 'none', 'tidak ditampilkan', 'not displayed'):
        reasons.append('missing_holder')
    if not item.get('transaction_date'):
        reasons.append('missing_transaction_date')
    if not item.get('delta_shares') or item['delta_shares'] <= 0:
        reasons.append('invalid_share_quantity')
    if reasons:
        item.update(status='quarantined', reasons=reasons)
    return item

def extract_text_from_pdf(pdf_path):
    try:
        cmd = ['pdftotext', '-layout', pdf_path, '-']
        res = subprocess.run(cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)
        if res.returncode == 0 and res.stdout.strip():
            return res.stdout
    except Exception:
        pass

    try:
        import pypdf
        reader = pypdf.PdfReader(pdf_path)
        pages_text = []
        for p in reader.pages:
            t = p.extract_text()
            if t:
                pages_text.append(t)
        return "\n".join(pages_text)
    except Exception:
        pass

    return ""

def parse_id_number(val_str):
    if not val_str:
        return None
    s = val_str.strip()
    # Format Indonesia: 208.149.999 atau 4,34
    if ',' in s and '.' in s:
        s = s.replace('.', '').replace(',', '.')
    elif ',' in s:
        s = s.replace(',', '.')
    else:
        # Hanya titik (pemisah ribuan seperti 208.149.999)
        parts = s.split('.')
        if len(parts) > 1 and all(len(p) == 3 for p in parts[1:]):
            s = s.replace('.', '')
    try:
        return float(s)
    except Exception:
        return None


def parse_material_fact_pdf(text, pdf_path, web_url=None):
    # Ambil bagian bahasa Indonesia terlebih dahulu agar tidak tercampur bagian English
    id_section = text.split('Go To Indonesian Page')[0] if 'Go To Indonesian Page' in text else text

    m_ticker = re.search(r'Kode Emiten\s+([A-Z0-9]{4,5})\b', id_section)
    ticker = m_ticker.group(1).upper() if m_ticker else ''
    if not ticker:
        return None

    m_comp = re.search(r'Nama Perusahaan\s+([^\n\r]+)', id_section)
    company_name = re.sub(r'\s+', ' ', m_comp.group(1)).strip() if m_comp else ''

    m_num = re.search(r'Nomor Surat\s+([^\n\r]+)', id_section)
    letter_num = re.sub(r'\s+', ' ', m_num.group(1)).strip() if m_num else ''

    # Ekstrak blok Uraian Informasi atau Fakta Material sampai sebelum "Dampak kejadian"
    m_desc = re.search(
        r'Uraian Informasi atau Fakta Material\s+(.*?)(?=\n\s*Dampak kejadian|\Z)',
        id_section,
        re.DOTALL | re.IGNORECASE
    )
    desc_raw = m_desc.group(1) if m_desc else id_section
    desc = re.sub(r'\s+', ' ', desc_raw).strip()

    # Pihak pelapor / pembeli / penjual
    reporter_name = ''
    m_rep = re.search(
        r'\boleh\s+([A-Za-z0-9\.\,\-\&\s]{3,100}?)\s+(?:mencakup|telah|melakukan|sebagai|atas)\b',
        desc
    )
    if m_rep:
        reporter_name = m_rep.group(1).strip(' ,.')

    # Aksi Buy / Sell
    action = 'Buy'
    if re.search(r'\b(penjualan|pengurangan|melepas|pelepasan)\b', desc, re.IGNORECASE):
        action = 'Sell'
    elif re.search(r'\b(pembelian|penambahan|mengakuisisi)\b', desc, re.IGNORECASE):
        action = 'Buy'

    # Only explicit transaction/event dates are eligible for the feed.
    m_tx_date = re.search(r'(?:tanggal transaksi|transaksi pada(?: tanggal)?)\s*:?\s+(\d{1,2}\s+[A-Za-z]+\s+\d{4})', desc, re.IGNORECASE)
    m_ev_date = re.search(r'Tanggal Kejadian\s+(\d{1,2}\s+[A-Za-z]+\s+\d{4})', id_section, re.IGNORECASE)
    m_rep_dt = re.search(r'Tanggal dan Waktu\s+(\d{2}-\d{2}-\d{4})', id_section)
    tx_date = iso_date((m_tx_date or m_ev_date).group(1)) if (m_tx_date or m_ev_date) else None
    report_date = iso_date(m_rep_dt.group(1)) if m_rep_dt else None

    # Saham & persentase sebelum transaksi
    m_bef = re.search(
        r'(?:posisi semula|sebelumnya|sebelum transaksi)(?:\s+sebanyak)?\s+([\d\.]+)\s*(?:\([^)]*\))?\s*lembar saham.*?(?:setara dengan|sebesar)\s+([\d,]+)%',
        desc,
        re.IGNORECASE
    )
    shares_before = parse_id_number(m_bef.group(1)) if m_bef else None
    pct_before = parse_id_number(m_bef.group(2)) if m_bef else None

    # Perubahan / delta saham & persentase
    m_del = re.search(
        r'(?:penambahan|pengurangan)\s+kepemilikan\s+(?:sebesar|sebanyak)\s+([\d\.]+)\s*(?:\([^)]*\))?\s*lembar saham.*?(?:porsi|sebesar|dengan)\s+([\d,]+)%',
        desc,
        re.IGNORECASE
    )
    delta_shares_parsed = parse_id_number(m_del.group(1)) if m_del else None
    delta_pct_parsed = parse_id_number(m_del.group(2)) if m_del else None

    # Saham & persentase setelah transaksi
    m_aft = re.search(
        r'(?:kepemilikan akhir\s+menjadi|total kepemilikan\s+menjadi|menjadi)\s+([\d\.]+)\s*(?:\([^)]*\))?(?:\s*lembar saham)?.*?(?:porsi|sebesar|dengan)\s+([\d,]+)%',
        desc,
        re.IGNORECASE
    )
    shares_after = parse_id_number(m_aft.group(1)) if m_aft else None
    pct_after = parse_id_number(m_aft.group(2)) if m_aft else None

    delta_shares = None
    if shares_after is not None and shares_before is not None:
        delta_shares = abs(shares_after - shares_before)
    elif delta_shares_parsed is not None:
        delta_shares = abs(delta_shares_parsed)

    delta_pct = None
    if pct_after is not None and pct_before is not None:
        delta_pct = round(pct_after - pct_before, 4)
    elif delta_pct_parsed is not None:
        delta_pct = round((-1 if action == 'Sell' else 1) * delta_pct_parsed, 4)

    is_corp = bool(re.match(r'^(PT|CV|UD|Yayasan|Koperasi)\b', reporter_name, re.IGNORECASE))
    position = 'Pemegang Saham (Korporasi)' if is_corp else 'Pemegang Saham'

    errors = []
    if shares_before is not None and shares_after is not None:
        action = 'Sell' if shares_after < shares_before else 'Buy'
        if delta_shares_parsed is not None and delta_shares != delta_shares_parsed:
            errors.append('share_quantity_conflict')
    elif not re.search(r'\b(penjualan|pengurangan|melepas|pelepasan|pembelian|penambahan|mengakuisisi)\b', desc, re.I):
        errors.append('missing_direction')

    return validate_disclosure({
        'status': 'success',
        'format': 'fakta_material',
        'file_name': os.path.basename(pdf_path),
        'pdf_url': web_url or f"/storage/idx_pdfs/{os.path.basename(pdf_path)}",
        'ticker': ticker,
        'company_name': company_name,
        'reporter_name': reporter_name,
        'position': position,
        'is_controller': False,
        'action': action,
        'date': tx_date,
        'transaction_date': tx_date,
        'report_date': report_date,
        'letter_num': letter_num,
        'delta_shares': delta_shares or 0,
        'shares_before': shares_before,
        'pct_before': pct_before,
        'shares_after': shares_after,
        'pct_after': pct_after,
        'delta_pct': delta_pct,
        'avg_price': 0,
        'total_value': None,
        'tx_count': 1 if delta_shares else 0
    }, errors)


def parse_single_pdf(pdf_path, web_url=None):
    text = extract_text_from_pdf(pdf_path)
    if not text:
        return {'status': 'error', 'message': f'Cannot extract text from {pdf_path}'}

    # 1. Ticker & Issuer Name (Format POJK 4/2024)
    m_ticker = re.search(r'(?:Nama Perusahaan Tbk|Issuer)\s*:\s*([A-Z0-9]{4,5})\s*[-–—]', text, re.IGNORECASE)
    ticker = m_ticker.group(1).upper() if m_ticker else ''

    if not ticker and re.search(r'Kode Emiten\s+[A-Z0-9]{4,5}', text):
        parsed_mf = parse_material_fact_pdf(text, pdf_path, web_url)
        if parsed_mf:
            return parsed_mf
    if not ticker:
        return {'status': 'ignored', 'message': 'Unsupported disclosure format'}
    
    m_comp = re.search(r'(?:Nama Perusahaan Tbk|Issuer)\s*:\s*([^\n\r]+)', text, re.IGNORECASE)
    company_name = m_comp.group(1).strip() if m_comp else ''

    # 2. Reporter Name
    m_name = re.search(r'(?:Nama|Name)[ \t]*\([^)]*SID[^)]*\)[ \t]*:[ \t]*([^\n\r]+)', text, re.IGNORECASE)
    reporter_name = m_name.group(1).strip() if m_name else ''

    # 3. Position / Jabatan (hanya spasi horizontal agar tidak melompat ke baris berikutnya bila kosong)
    m_pos = re.search(r'(?:Jabatan|Position)[ \t]*:[ \t]*([^\n\r]+)', text, re.IGNORECASE)
    raw_pos = re.sub(r'\s+', ' ', m_pos.group(1)).strip() if m_pos else ''
    if re.search(r'(Alamat Identitas|Tidak ditampilkan|Not displayed|Kewarganegaraan|Nationality|Status Kepemilikan|Domisili)', raw_pos, re.IGNORECASE) or raw_pos in ('-', ':', '—', ''):
        raw_pos = ''

    # 4. Controlling status
    is_controller = bool(
        re.search(r'Controlling Shareholder\s*:\s*Yes', text, re.IGNORECASE) or 
        re.search(r'Pengendali\s*:\s*Ya', text, re.IGNORECASE)
    )

    is_corp_rep = bool(re.match(r'^(PT|CV|UD|Yayasan|Koperasi|Limited|Ltd|Corp|Inc)\b', reporter_name, re.IGNORECASE)) or bool(
        re.search(r'\b(PT|TBK|LIMITED|LTD|PTE|CORP|INC|INTERNASIONAL|INVESTAMA|SEKURITAS)\b', reporter_name, re.IGNORECASE)
    )
    position = raw_pos or ('Pengendali' if is_controller else ('Pemegang Saham (Korporasi)' if is_corp_rep else 'Pemegang Saham ≥5%'))

    # 5. Shares & Percentages
    m_bef = re.search(r'(?:Jumlah Saham Sebelum Transaksi|Number of shares owned before the transaction)\*?\s*:\s*([\d\.,]+)', text, re.IGNORECASE)
    shares_before = id_decimal(m_bef.group(1)) if m_bef else None

    m_pct_bef = re.search(r'(?:Hak Suara Sebelum Transaksi|Voting rights before the transaction)\s*:\s*([\d\.,]+)%', text, re.IGNORECASE)
    pct_before = float(m_pct_bef.group(1).replace(',', '.')) if m_pct_bef else None

    m_aft = re.search(r'(?:Jumlah Saham Setelah Transaksi|Number of shares owned after the transaction)\*?\s*:\s*([\d\.,]+)', text, re.IGNORECASE)
    shares_after = id_decimal(m_aft.group(1)) if m_aft else None

    m_pct_aft = re.search(r'(?:Hak Suara Setelah Transaksi|Voting rights after the transaction)\s*:\s*([\d\.,]+)%', text, re.IGNORECASE)
    pct_after = float(m_pct_aft.group(1).replace(',', '.')) if m_pct_aft else None

    delta_shares = None
    action = 'Buy'
    if shares_after is not None and shares_before is not None:
        delta_shares = shares_after - shares_before
        if delta_shares < 0:
            action = 'Sell'
    elif re.search(r'\b(Penjualan|Sale|Disposal)\b', text, re.IGNORECASE):
        action = 'Sell'

    delta_pct = None
    if pct_after is not None and pct_before is not None:
        delta_pct = round(pct_after - pct_before, 4)

    # 6. Letter Number & Date
    m_num = re.search(r'Nomor\s*:\s*([^\n\r]+)', text, re.IGNORECASE)
    letter_num = m_num.group(1).strip() if m_num else ''
    letter_num = re.sub(r'\s+', ' ', letter_num)

    m_rep_date = re.search(r'(?im)^\s*Nomor[^\n]*?(' + DATE_PATTERN + r')\s*$', text)
    report_date = iso_date(m_rep_date.group(1)) if m_rep_date else None

    rows = list(transaction_rows(text))
    errors = []
    dates = {row[1] for row in rows}
    actions = {row[0] for row in rows}
    tx_date = next(iter(dates)) if len(dates) == 1 else None
    if any(q is not None and q != q.to_integral_value() for q in (shares_before, shares_after)):
        errors.append('invalid_share_position')
    if not rows or any(q is None or q <= 0 or q != q.to_integral_value() for _, _, q, _ in rows):
        errors.append('invalid_transaction_table')
    if len(dates) > 1 or len(actions) > 1:
        errors.append('mixed_transaction_dates_or_directions')
    if len(actions) == 1:
        action = next(iter(actions))
    total_tx_shares = sum((q or Decimal(0) for _, _, q, _ in rows), Decimal(0))
    if delta_shares is not None and abs(delta_shares) != total_tx_shares:
        errors.append('share_quantity_conflict')
    if delta_shares and (delta_shares < 0) != (action == 'Sell'):
        errors.append('direction_conflict')
    total_val = sum(q * p for _, _, q, p in rows) if rows and all(
        q is not None and p is not None and p >= 0 for _, _, q, p in rows) else None
    avg_price = float(total_val / total_tx_shares) if total_val is not None and total_tx_shares > 0 else None

    return validate_disclosure({
        'status': 'success',
        'file_name': os.path.basename(pdf_path),
        'pdf_url': web_url or f"/storage/idx_pdfs/{os.path.basename(pdf_path)}",
        'ticker': ticker,
        'company_name': company_name,
        'reporter_name': reporter_name,
        'position': position,
        'is_controller': is_controller,
        'action': action,
        'date': tx_date,
        'transaction_date': tx_date,
        'report_date': report_date,
        'letter_num': letter_num,
        'delta_shares': int(total_tx_shares),
        'shares_before': int(shares_before) if shares_before is not None else None,
        'pct_before': pct_before,
        'shares_after': int(shares_after) if shares_after is not None else None,
        'pct_after': pct_after,
        'delta_pct': delta_pct,
        'avg_price': round(avg_price, 2) if avg_price is not None else None,
        'total_value': float(round(total_val, 2)) if total_val is not None else None,
        'tx_count': len(rows)
    }, errors)

def main():
    if len(sys.argv) < 2:
        print(json.dumps({'status': 'error', 'message': 'No input files'}))
        sys.exit(1)

    results = []
    for arg in sys.argv[1:]:
        parts = arg.split('::')
        path = parts[0]
        web_url = parts[1] if len(parts) > 1 else None
        if os.path.exists(path):
            r = parse_single_pdf(path, web_url)
            results.append(r)

    print(json.dumps({'status': 'success', 'count': len(results), 'items': results}))

if __name__ == '__main__':
    main()
