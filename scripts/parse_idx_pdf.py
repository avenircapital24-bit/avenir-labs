#!/usr/bin/env python3
import sys
import os
import re
import json
import subprocess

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

def parse_single_pdf(pdf_path, web_url=None):
    text = extract_text_from_pdf(pdf_path)
    if not text:
        return {'status': 'error', 'message': f'Cannot extract text from {pdf_path}'}

    # 1. Ticker & Issuer Name
    m_ticker = re.search(r'(?:Nama Perusahaan Tbk|Issuer)\s*:\s*([A-Z0-9]{4,5})\s*[-–—]', text, re.IGNORECASE)
    ticker = m_ticker.group(1).upper() if m_ticker else ''
    
    m_comp = re.search(r'(?:Nama Perusahaan Tbk|Issuer)\s*:\s*([^\n\r]+)', text, re.IGNORECASE)
    company_name = m_comp.group(1).strip() if m_comp else ''

    # 2. Reporter Name
    m_name = re.search(r'(?:Nama|Name)\s*\([^)]*SID[^)]*\)\s*:\s*([^\n\r]+)', text, re.IGNORECASE)
    reporter_name = m_name.group(1).strip() if m_name else ''

    # 3. Position / Jabatan
    m_pos = re.search(r'(?:Jabatan|Position)\s*:\s*([^\n\r]+)', text, re.IGNORECASE)
    position = m_pos.group(1).strip() if m_pos else ''

    # 4. Controlling status
    is_controller = bool(
        re.search(r'Controlling Shareholder\s*:\s*Yes', text, re.IGNORECASE) or 
        re.search(r'Pengendali\s*:\s*Ya', text, re.IGNORECASE)
    )

    # 5. Shares & Percentages
    m_bef = re.search(r'(?:Jumlah Saham Sebelum Transaksi|Number of shares owned before the transaction)\*?\s*:\s*([\d\.,]+)', text, re.IGNORECASE)
    shares_before = float(m_bef.group(1).replace('.', '').replace(',', '.')) if m_bef else None

    m_pct_bef = re.search(r'(?:Hak Suara Sebelum Transaksi|Voting rights before the transaction)\s*:\s*([\d\.,]+)%', text, re.IGNORECASE)
    pct_before = float(m_pct_bef.group(1).replace(',', '.')) if m_pct_bef else None

    m_aft = re.search(r'(?:Jumlah Saham Setelah Transaksi|Number of shares owned after the transaction)\*?\s*:\s*([\d\.,]+)', text, re.IGNORECASE)
    shares_after = float(m_aft.group(1).replace('.', '').replace(',', '.')) if m_aft else None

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

    m_tx_date = re.search(r'(\d{1,2}-[A-Za-z]{3}-\d{4})', text)
    m_rep_date = re.search(r'(\d{1,2}\s+[A-Za-z]+\s+\d{4})', text)
    date_str = m_tx_date.group(1) if m_tx_date else (m_rep_date.group(1) if m_rep_date else '')

    # 7. Extract transaction prices and values from table lines
    lines = [l.strip() for l in text.split('\n') if l.strip().startswith('Pembelian') or l.strip().startswith('Penjualan')]
    total_val = 0
    total_tx_shares = 0
    for l in lines:
        nums = re.findall(r'([\d\.]+,\d{2})', l)
        if len(nums) >= 2:
            try:
                q = float(nums[0].replace('.', '').replace(',', '.'))
                p = float(nums[1].replace('.', '').replace(',', '.'))
                total_val += (q * p)
                total_tx_shares += q
            except Exception:
                pass

    final_delta_shares = abs(delta_shares) if delta_shares is not None else total_tx_shares
    avg_price = (total_val / total_tx_shares) if total_tx_shares > 0 else 0
    final_total_val = total_val if total_val > 0 else (final_delta_shares * avg_price if avg_price > 0 else 0)

    return {
        'status': 'success',
        'file_name': os.path.basename(pdf_path),
        'pdf_url': web_url or f"/storage/idx_pdfs/{os.path.basename(pdf_path)}",
        'ticker': ticker,
        'company_name': company_name,
        'reporter_name': reporter_name,
        'position': position,
        'is_controller': is_controller,
        'action': action,
        'date': date_str,
        'letter_num': letter_num,
        'delta_shares': final_delta_shares,
        'shares_before': shares_before,
        'pct_before': pct_before,
        'shares_after': shares_after,
        'pct_after': pct_after,
        'delta_pct': delta_pct,
        'avg_price': round(avg_price, 2),
        'total_value': round(final_total_val, 2),
        'tx_count': len(lines)
    }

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
