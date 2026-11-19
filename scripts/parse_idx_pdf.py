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

    # Tanggal transaksi -> fallback ke Tanggal Kejadian -> Tanggal dan Waktu
    m_tx_date = re.search(r'tertanggal\s+(\d{1,2}\s+[A-Za-z]+\s+\d{4})', desc, re.IGNORECASE)
    m_ev_date = re.search(r'Tanggal Kejadian\s+(\d{1,2}\s+[A-Za-z]+\s+\d{4})', id_section, re.IGNORECASE)
    m_rep_dt = re.search(r'Tanggal dan Waktu\s+(\d{2}-\d{2}-\d{4})', id_section)
    date_str = (
        m_tx_date.group(1) if m_tx_date
        else (m_ev_date.group(1) if m_ev_date else (m_rep_dt.group(1) if m_rep_dt else ''))
    )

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

    return {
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
        'date': date_str,
        'letter_num': letter_num,
        'delta_shares': delta_shares or 0,
        'shares_before': shares_before,
        'pct_before': pct_before,
        'shares_after': shares_after,
        'pct_after': pct_after,
        'delta_pct': delta_pct,
        'avg_price': 0,
        'total_value': 0,
        'purpose': '',
        'tx_count': 1 if delta_shares else 0
    }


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
    
    m_comp = re.search(r'(?:Nama Perusahaan Tbk|Issuer)\s*:\s*([^\n\r]+)', text, re.IGNORECASE)
    company_name = m_comp.group(1).strip() if m_comp else ''

    # 2. Reporter Name
    m_name = re.search(r'(?:Nama|Name)\s*\([^)]*SID[^)]*\)[ \t]*:[ \t]*([^\n\r]*)', text, re.IGNORECASE)
    reporter_name = m_name.group(1).strip() if m_name else ''

    # 3. Position / Jabatan
    m_pos = re.search(r'(?:Jabatan|Position)[ \t]*:[ \t]*([^\n\r]*)', text, re.IGNORECASE)
    position = m_pos.group(1).strip() if m_pos else ''
    if not position or position.lower().startswith('alamat'):
        position = 'Pemegang Saham / Pelapor'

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

    # 7. Extract transaction prices, values, and Tujuan Transaksi from table lines
    raw_lines = text.split('\n')
    purpose_col = None
    for rl in raw_lines:
        if ('Tujuan' in rl and ('Transaksi' in rl or 'Tanggal' in rl or 'Harga' in rl)) or ('Purpose' in rl and 'Transaction' in rl):
            idx_t = rl.find('Tujuan')
            if idx_t < 0:
                idx_t = rl.find('Purpose')
            if idx_t >= 0:
                purpose_col = max(0, idx_t)
                break

    tx_prefixes = ('Pembelian', 'Penjualan', 'Purchase', 'Sale', 'Pengalihan', 'Transfer')
    lines = [l.strip() for l in raw_lines if l.strip().startswith(tx_prefixes)]
    total_val = 0
    total_tx_shares = 0
    purposes = []
    seen_purposes = set()

    for idx_line, rl in enumerate(raw_lines):
        st = rl.strip()
        if st.startswith(tx_prefixes):
            nums = re.findall(r'([\d\.]+,\d{2})', st)
            if len(nums) >= 2:
                try:
                    q = float(nums[0].replace('.', '').replace(',', '.'))
                    # Kolom Harga (Rp) berada setelah kata 'Biasa'/'Common' atau angka kedua jika <= 500.000
                    p_cand = float(nums[-1].replace('.', '').replace(',', '.')) if len(nums) > 2 else float(nums[1].replace('.', '').replace(',', '.'))
                    if p_cand > 500000:
                        # Cari kandidat angka wajar harga saham (0 < x <= 500.000) dari nums[1:]
                        valid_ps = []
                        for n_str in nums[1:]:
                            v = float(n_str.replace('.', '').replace(',', '.'))
                            if 0 < v <= 500000:
                                valid_ps.append(v)
                        p = valid_ps[0] if valid_ps else 0
                    else:
                        p = p_cand
                    if p > 0:
                        total_val += (q * p)
                        total_tx_shares += q
                except Exception:
                    pass

            if purpose_col is not None:
                p_parts = []
                tx_prefixes_stop = ('Pembelian', 'Penjualan', 'Purchase', 'Sale', 'Pengalihan', 'Transfer', 'Jumlah ')
                for offset in range(0, 4):
                    if idx_line + offset >= len(raw_lines):
                        break
                    cand = raw_lines[idx_line + offset]
                    cand_st = cand.strip()
                    if offset > 0 and (
                        not cand_st
                        or cand_st.startswith(tx_prefixes_stop)
                        or 'Tujuan' in cand_st
                        or cand_st.startswith('\x0c')
                    ):
                        break
                    seg = cand[purpose_col:].strip() if len(cand) > purpose_col else ''
                    # Buang fragmen tanggal/bulan/tahun jika ikut masuk di margin kiri
                    seg = re.sub(r'^(?:\d{1,2}-)?(?:Jan|Feb|Mar|Apr|Mei|May|Jun|Jul|Agu|Aug|Sep|Okt|Oct|Nov|Des|Dec)-?(?:\d{2,4})?\s*', '', seg, flags=re.IGNORECASE).strip()
                    seg = re.sub(r'^[A-Za-z0-9]{1,5}-\s+', '', seg).strip()
                    seg = re.sub(r'^\d{4}\s*', '', seg).strip()
                    if seg and not re.fullmatch(r'[\d\-]+', seg):
                        p_parts.append(seg)
                if p_parts:
                    joined = re.sub(r'\s+', ' ', ' '.join(p_parts)).strip()
                    if joined and joined.lower() not in seen_purposes:
                        seen_purposes.add(joined.lower())
                        purposes.append(joined)

    if not purposes:
        m_purp = re.search(r'(?:Tujuan Transaksi|Purpose of Transaction)\s*:\s*([^\n\r]+)', text, re.IGNORECASE)
        if m_purp:
            purposes.append(m_purp.group(1).strip())

    purpose_str = ', '.join(purposes)

    final_delta_shares = abs(delta_shares) if delta_shares is not None else total_tx_shares
    avg_price = (total_val / total_tx_shares) if total_tx_shares > 0 else 0
    if final_delta_shares > 0 and avg_price > 0 and total_tx_shares > (final_delta_shares * 1.5):
        # Hindari double-count tabel halaman Bahasa Indonesia + Bahasa Inggris
        final_total_val = final_delta_shares * avg_price
    else:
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
        'purpose': purpose_str,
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
