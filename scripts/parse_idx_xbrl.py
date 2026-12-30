#!/usr/bin/env python3
import sys
import os
import re
import json
import shutil
import tempfile
import openpyxl

import zipfile

# Digit pertama kode lembar IDX menentukan jenis laporannya. Kode lain (1, 2, 3) memakai laporan laba rugi umum.
JENIS_KEUANGAN = {'4': 'bank', '5': 'sekuritas', '6': 'asuransi', '8': 'pembiayaan'}


# Akun arus kas investasi yang dihitung sebagai capex. Harus sama dengan PengisiCapex::AKUN.
# Tidak termasuk: akuisisi perusahaan, penempatan dana, properti investasi, tanah untuk dikembangkan, dan kebun plasma.
AKUN_CAPEX = (
    'pembayaran untuk perolehan aset tetap',
    'pembayaran uang muka pembelian aset tetap',
    'pembayaran untuk perolehan aset takberwujud',
    'pembayaran untuk perolehan persediaan hewan ternak produksi',
    'pembayaran untuk perolehan hutan tanaman industri',
    'pembayaran untuk perolehan tanaman perkebunan',
    'pembayaran untuk perolehan aset minyak dan gas bumi',
    'pembayaran untuk perolehan aset eksplorasi dan evaluasi',
    'pembayaran untuk perolehan properti pertambangan',
    'pembayaran untuk perolehan hak penguasaan jalan tol',
)


def pendapatan_emiten_keuangan(wb):
    """
    Pendapatan bank, sekuritas, asuransi, dan pembiayaan dari lembar laba rugi, dalam satuan file. None untuk emiten umum.

    Laporan mereka tidak punya baris "Penjualan dan pendapatan usaha". Mencari "Jumlah pendapatan" lewat potongan nama akan kena
    "Jumlah pendapatan komprehensif lainnya", jadi di sini posnya dijumlahkan: semua pos pendapatan yang berisi, sebelum pos lain yang pertama.
    Definisinya sama dengan menu Finansial (PembacaLaporan::grafik). Untuk bank hasilnya pendapatan bunga ditambah pendapatan syariah.
    """
    for nama in wb.sheetnames:
        if nama[:1] not in JENIS_KEUANGAN or nama[1:3] not in ('31', '32') or nama.upper().endswith('PY'):
            continue
        jumlah, pos, selesai = 0.0, 0, False
        ada_laba = False
        for row in wb[nama].iter_rows(values_only=True):
            label = str(row[0] or '').strip().lower() if row else ''
            angka = [v for v in (row or ())[1:3] if isinstance(v, (int, float))]
            if not label or not any(angka):
                continue
            if label.startswith('jumlah laba (rugi)'):
                ada_laba = True
                break
            if not selesai and re.match(r'(pendapatan|penerimaan)', label):
                pos += 1
                jumlah += float(row[1]) if isinstance(row[1], (int, float)) else 0.0
            else:
                selesai = True
        if ada_laba:
            return {'jenis': JENIS_KEUANGAN[nama[0]], 'pendapatan': jumlah if pos else None}
    return None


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

    # Handle openpyxl extension issue: openpyxl requires file path ending in .xlsx
    tmp_file = None
    target_path = filepath
    if not filepath.lower().endswith('.xlsx'):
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

    # Extract ticker, year, quarter from info_map or filename fallback
    ticker = ticker_from_fn or info_map.get('Kode entitas') or info_map.get('Kode emiten')
    
    # Year: prioritas utama dari nama file jika ada (FinancialStatement-YYYY-...), karena tanggal periode berjalan emiten non-Desember (misal Mar/Jun) seringkali melompat ke tahun kalender berikutnya
    year = year_from_fn
    if not year:
        dt_end = str(info_map.get('Tanggal akhir periode berjalan') or '')
        year_match = re.search(r'(\d{4})', dt_end)
        year = int(year_match.group(1)) if year_match else None
    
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

    raw_currency = str(info_map.get('Mata uang pelaporan') or '').strip()
    if not raw_currency:
        for ik, iv in info_map.items():
            if 'mata uang' in str(ik).lower() or 'currency' in str(ik).lower():
                raw_currency = str(iv or '').strip()
                break
    curr_lower = raw_currency.lower()
    if 'usd' in curr_lower or 'dollar' in curr_lower or 'dolar' in curr_lower:
        currency = 'USD'
    else:
        currency = 'IDR'

    unit_str = info_map.get('Pembulatan yang digunakan dalam menyajikan jumlah dalam laporan keuangan') or ''
    if not unit_str:
        for ik, iv in info_map.items():
            if 'pembulatan' in str(ik).lower() or 'rounding' in str(ik).lower():
                unit_str = str(iv or '').strip()
                break
    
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
    
    def get_val_raw(items_dict, exact_list, is_curr=True, kecuali=()):
        for k in exact_list:
            if k in items_dict:
                v = items_dict[k]['curr'] if is_curr else items_dict[k]['prior']
                if isinstance(v, (int, float)):
                    return float(v)
        # Fallback substring search
        for k in exact_list:
            for item_k, item_v in items_dict.items():
                if k.lower() in item_k.lower() and not any(x in item_k.lower() for x in kecuali):
                    v = item_v['curr'] if is_curr else item_v['prior']
                    if isinstance(v, (int, float)):
                        return float(v)
        return None

    def get_val_exact(items_dict, exact_list, is_curr=True, kecuali=()):
        raw = get_val_raw(items_dict, exact_list, is_curr, kecuali)
        return (raw * unit_multiplier) if raw is not None else None

    # Banking / Financial specific extraction (Interest Income, Sharia Income, and Net Interest & Sharia Income)
    interest_income = get_val_exact(is_items, [
        'Jumlah pendapatan bunga dan syariah', 'Jumlah pendapatan bunga',
        'Pendapatan bunga dan syariah', 'Pendapatan bunga',
        'Interest and sharia income', 'Interest income'
    ])
    sharia_income = get_val_exact(is_items, [
        'Pendapatan pengelolaan dana oleh bank sebagai mudharib',
        'Pendapatan pengelolaan dana sebagai mudharib',
        'Pendapatan bagi hasil', 'Pendapatan usaha syariah',
        'Pendapatan pembiayaan syariah', 'Pendapatan syariah',
        'Income from fund management as mudharib', 'Sharia income'
    ])
    interest_expense = get_val_exact(is_items, [
        'Jumlah beban bunga dan syariah', 'Jumlah beban bunga',
        'Beban bunga dan syariah', 'Beban bunga',
        'Interest and sharia expense', 'Interest expense', 'Beban bunga dan keuangan'
    ])
    sharia_expense = get_val_exact(is_items, [
        'Hak pihak ketiga atas bagi hasil dana syirkah temporer',
        'Hak pihak ketiga atas bagi hasil',
        'Beban bagi hasil dana syirkah temporer',
        'Beban bagi hasil syariah', 'Beban syariah',
        'Third party share of temporary syirkah funds return'
    ])

    total_bank_income = (interest_income or 0) + (sharia_income or 0)
    total_bank_expense = abs(interest_expense or 0) + abs(sharia_expense or 0)

    std_revenue = get_val_exact(is_items, [
        'Jumlah pendapatan operasional', 'Jumlah pendapatan', 'Jumlah pendapatan usaha',
        'Penjualan dan pendapatan usaha', 'Pendapatan usaha', 'Pendapatan operasional',
        'Pendapatan premi neto', 'Pendapatan premi bruto', 'Pendapatan premi',
        'Pendapatan underwriting', 'Jumlah pendapatan underwriting', 'Hasil underwriting',
        'Net premium income', 'Net premiums', 'Underwriting income',
        'Total operating income', 'Total revenue', 'Operating income', 'Penjualan', 'Sales and revenue'
    ], kecuali=('komprehensif',))
    std_gross_profit = get_val_exact(is_items, ['Jumlah laba bruto', 'Laba bruto', 'Hasil underwriting neto', 'Total gross profit', 'Gross profit'])
    # Jenis laporan dilihat dari kode lembarnya. Perusahaan pembiayaan juga punya "Pendapatan bunga dan keuangan", tapi bukan bank.
    keuangan = pendapatan_emiten_keuangan(wb)
    bukan_bank = keuangan is not None and keuangan['jenis'] != 'bank'
    is_bank = not bukan_bank and (any(str(sn).startswith(('431', '432')) for sn in wb.sheetnames) or (
        total_bank_income > 0 and std_gross_profit is None
    ))

    if bukan_bank:
        # Asuransi, pembiayaan, dan sekuritas tidak punya laba bruto
        revenue = keuangan['pendapatan'] * unit_multiplier if keuangan['pendapatan'] is not None else None
        gross_profit = std_gross_profit
    elif is_bank and total_bank_income > 0:
        revenue = total_bank_income
        gross_profit = total_bank_income - total_bank_expense
        if interest_expense is None and total_bank_expense > 0:
            interest_expense = total_bank_expense
    elif std_revenue is not None and std_revenue > 0:
        revenue = std_revenue
        gross_profit = std_gross_profit
    elif total_bank_income > 0:
        revenue = total_bank_income
        gross_profit = total_bank_income - total_bank_expense
        if interest_expense is None and total_bank_expense > 0:
            interest_expense = total_bank_expense
    else:
        revenue = std_revenue
        gross_profit = std_gross_profit

    op_profit = get_val_exact(is_items, [
        'Jumlah laba operasional', 'Jumlah laba (rugi) operasional', 'Jumlah laba (rugi) usaha',
        'Laba (rugi) usaha', 'Laba (rugi) operasional', 'Laba operasional', 'Operating profit', 'Operating income'
    ])
    profit_before_tax = get_val_exact(is_items, ['Jumlah laba (rugi) sebelum pajak penghasilan', 'Laba (rugi) sebelum pajak penghasilan', 'Jumlah laba (rugi) sebelum pajak', 'Laba (rugi) sebelum pajak', 'Profit (loss) before tax'])
    if profit_before_tax is None and op_profit is not None:
        profit_before_tax = op_profit
        
    net_profit = get_val_exact(is_items, ['Jumlah laba (rugi) periode berjalan', 'Jumlah laba (rugi)', 'Laba (rugi) periode berjalan', 'Jumlah laba (rugi) dari operasi yang dilanjutkan'])
    net_profit_parent = get_val_exact(is_items, ['Laba (rugi) yang dapat diatribusikan ke entitas induk', 'Laba (rugi) yang dapat diatribusikan kepada pemilik entitas induk', 'Jumlah laba yang diatribusikan kepada entitas induk']) or net_profit
    
    # Financial / Banking sector adjustment fallback
    if keuangan is None and op_profit is not None and op_profit > 0 and (revenue is None or revenue <= 0):
        revenue = op_profit

    # EPS: Read raw per-share amount without unit_multiplier (supports positive & negative values)
    eps = get_val_raw(is_items, [
        'Laba (rugi) per saham dasar dari operasi yang dilanjutkan',
        'Laba (rugi) per saham dasar',
        'Laba per saham dasar diatribusikan kepada pemilik entitas induk',
        'Laba (rugi) per saham', 'Earnings per share', 'Basic earnings per share'
    ])
    
    selling_expenses = get_val_exact(is_items, ['Beban penjualan', 'Beban pemasaran', 'Selling expenses', 'Marketing expenses'])
    general_admin_expenses = get_val_exact(is_items, ['Beban umum dan administrasi', 'General and administrative expenses', 'Administrative expenses'])
    other_operating_income = get_val_exact(is_items, ['Pendapatan lainnya', 'Pendapatan operasi lainnya', 'Other operating income', 'Other income'])
    other_operating_expenses = get_val_exact(is_items, ['Beban lainnya', 'Beban operasi lainnya', 'Other operating expenses', 'Other expenses'])

    if is_bank:
        # Untuk perbankan, pendapatan/beban bunga sudah dipetakan ke revenue & interest_expense;
        # jangan isi ke finance_income/finance_cost agar tidak terjadi double counting.
        finance_income = None
        finance_cost = None
    else:
        finance_income = get_val_exact(is_items, ['Pendapatan keuangan', 'Finance income', 'Pendapatan bunga', 'Interest income', 'Pendapatan investasi'])
        finance_cost = get_val_exact(is_items, ['Beban bunga dan keuangan', 'Interest and finance costs', 'Finance costs', 'Beban keuangan', 'Beban bunga', 'Beban pendanaan'])
        if interest_expense is None:
            interest_expense = finance_cost

    share_profit_associate = get_val_exact(is_items, [
        'Bagian atas laba (rugi) entitas asosiasi yang dicatat dengan menggunakan metode ekuitas',
        'Bagian atas laba (rugi) entitas asosiasi',
        'Share of profit (loss) of associates accounted for using equity method',
        'Share of profit (loss) of associates'
    ])
    share_profit_jv = get_val_exact(is_items, [
        'Bagian atas laba (rugi) entitas ventura bersama yang dicatat menggunakan metode ekuitas',
        'Bagian atas laba (rugi) entitas ventura bersama',
        'Share of profit (loss) of joint ventures accounted for using equity method',
        'Share of profit (loss) of joint ventures'
    ])
    final_tax_expense = get_val_exact(is_items, ['Beban pajak final', 'Final tax expenses'])
    other_non_operating_income = get_val_exact(is_items, ['Pendapatan non-operasional lainnya', 'Other non-operating income'])
    other_non_operating_expense = get_val_exact(is_items, ['Beban non-operasional lainnya', 'Other non-operating expenses'])

    # Operating Profit / EBIT hierarchy:
    if op_profit is None and gross_profit is not None:
        sell_val = abs(selling_expenses or 0)
        ga_val = abs(general_admin_expenses or 0)
        op_inc_val = abs(other_operating_income or 0)
        op_exp_val = abs(other_operating_expenses or 0)
        if (selling_expenses is not None or general_admin_expenses is not None):
            op_profit = gross_profit - sell_val - ga_val + (op_inc_val if other_operating_income is not None else 0) - (op_exp_val if other_operating_expenses is not None else 0)

    if op_profit is None and profit_before_tax is not None:
        op_profit = profit_before_tax + abs(interest_expense or 0)
    
    # D&A Extraction (PPE + ROU + Amortization + Cash Flow)
    dep_ppe = 0.0
    dep_rou = 0.0
    dep_amort = 0.0
    found_notes_da = False

    def get_sheet_addition(ws, exact_labels):
        in_accum = False
        for row in ws.iter_rows(values_only=True):
            if not row: continue
            r0 = str(row[0] if len(row)>0 and row[0] is not None else '').strip().lower()
            r1 = str(row[1] if len(row)>1 and row[1] is not None else '').strip().lower()
            if 'akumulasi depresiasi' in r0 or 'akumulasi penyusutan' in r0:
                in_accum = True
                continue
            if in_accum and ('nilai perolehan' in r0 or 'carrying amount' in r0 or 'nilai tercatat' in r0):
                in_accum = False
            if in_accum:
                for el in exact_labels:
                    if r0 == el or r1 == el:
                        nums = [v for v in row if isinstance(v, (int, float))]
                        if len(nums) >= 2:
                            return float(nums[1])
        return 0.0

    for sname in wb.sheetnames:
        sname_upper = sname.upper()
        if 'PY' in sname_upper or 'PRIOR' in sname_upper:
            continue
        if any(p in sname for p in ['1611000', '3611000']):
            v = get_sheet_addition(wb[sname], ['dimiliki langsung', 'aset tetap', 'jumlah', 'total'])
            if v > 0:
                dep_ppe = v
                found_notes_da = True
        elif any(p in sname for p in ['1612000', '3612000']):
            v = get_sheet_addition(wb[sname], ['aset hak guna', 'jumlah', 'total'])
            if v > 0:
                dep_rou = v
                found_notes_da = True
        elif any(p in sname for p in ['1613000', '3613000']):
            v = get_sheet_addition(wb[sname], ['aset takberwujud', 'aset tidak berwujud', 'jumlah', 'total'])
            if v > 0:
                dep_amort = v
                found_notes_da = True

    # Check Cash Flow for D&A
    cf_dep_sum = 0.0
    found_cf_dep = False
    if cf_items:
        for item_k, item_v in cf_items.items():
            ik_lower = item_k.lower()
            if any(kw in ik_lower for kw in ['penyusutan', 'depresiasi', 'depreciation', 'amortisasi', 'amortisation']):
                v = item_v['curr'] if isinstance(item_v, dict) and 'curr' in item_v else None
                if isinstance(v, (int, float)) and v != 0:
                    cf_dep_sum += abs(float(v))
                    found_cf_dep = True

    if found_notes_da:
        depreciation_ppe = dep_ppe * unit_multiplier if dep_ppe > 0 else None
        depreciation_rou = dep_rou * unit_multiplier if dep_rou > 0 else None
        amortization_intangible = dep_amort * unit_multiplier if dep_amort > 0 else None
        da_total = (dep_ppe + dep_rou + dep_amort) * unit_multiplier
        depreciation = da_total
    elif found_cf_dep and cf_dep_sum > 0:
        da_total = cf_dep_sum * unit_multiplier
        depreciation = da_total
        depreciation_ppe = da_total
        depreciation_rou = None
        amortization_intangible = None
    else:
        raw_cf_dep = get_val_exact(cf_items, ['Penyusutan dan amortisasi', 'Beban penyusutan', 'Penyusutan aset tetap', 'Depresiasi', 'Depreciation and amortization', 'Depreciation of property, plant and equipment'])
        depreciation = raw_cf_dep
        da_total = raw_cf_dep
        depreciation_ppe = raw_cf_dep
        depreciation_rou = None
        amortization_intangible = None

    # EBITDA Reported vs Calculated
    parsed_ebitda = get_val_exact(is_items, ['EBITDA', 'Laba sebelum bunga pajak depresiasi'])
    ebitda_reported = parsed_ebitda
    base_op_for_ebitda = op_profit if op_profit is not None else (profit_before_tax if profit_before_tax is not None else net_profit)
    ebitda_calc = (base_op_for_ebitda + abs(da_total)) if (base_op_for_ebitda is not None and da_total is not None) else None
    ebitda = ebitda_calc if ebitda_calc is not None else ebitda_reported

    total_assets = get_val_exact(bs_items, ['Jumlah aset', 'Total aset'])
    total_liab = get_val_exact(bs_items, ['Jumlah liabilitas', 'Total liabilitas'])
    total_eq = get_val_exact(bs_items, ['Jumlah ekuitas', 'Total ekuitas'])
    total_eq_parent = get_val_exact(bs_items, ['Jumlah ekuitas yang diatribusikan kepada pemilik entitas induk', 'Ekuitas yang diatribusikan kepada pemilik entitas induk']) or total_eq
    
    cfo = get_val_exact(cf_items, ['Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas operasi', 'Jumlah arus kas bersih dari (untuk) aktivitas operasi', 'Kas diperoleh dari (digunakan untuk) operasi'])
    cfi = get_val_exact(cf_items, ['Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas investasi', 'Jumlah arus kas bersih dari (untuk) aktivitas investasi'])
    cff = get_val_exact(cf_items, ['Jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas pendanaan', 'Jumlah arus kas bersih dari (untuk) aktivitas pendanaan'])
    capex_raw = get_val_exact(cf_items, [
        'Pembayaran untuk perolehan aset tetap',
        'Perolehan aset tetap',
        'Pembelian aset tetap',
        'Payments for acquisition of property, plant and equipment',
        'Acquisitions of property, plant and equipment',
        'Purchase of property, plant and equipment',
    ], kecuali=('uang muka',))
    # Capex adalah semua pembelian aset produktif jangka panjang. Baris aset tetap saja tidak cukup: sebagian emiten memindahkannya dari dan ke uang muka
    # tiap kuartal, dan peternakan, perkebunan, tambang, migas, serta jalan tol mencatat belanja utamanya di akun sendiri.
    kas = {str(k).strip().lower(): v['curr'] for k, v in cf_items.items()}
    capex_bagian = [abs(float(kas[a])) for a in AKUN_CAPEX if isinstance(kas.get(a), (int, float))]
    if capex_bagian:
        capex = sum(capex_bagian) * unit_multiplier
    else:
        capex = abs(capex_raw) if capex_raw is not None else None
    free_cash_flow = (cfo - capex) if (cfo is not None and capex is not None) else None
    
    rev_segments, rev_segments_meta = extract_revenue_by_type(wb, revenue, unit_multiplier, f"{year} {quarter}")

    try:
        wb.close()
    except Exception:
        pass

    if tmp_file and os.path.exists(tmp_file):
        try:
            os.remove(tmp_file)
        except Exception:
            pass

    result = {
        'ticker': str(ticker).upper() if ticker else None,
        'ticker_sampul': str(info_map.get('Kode entitas') or info_map.get('Kode emiten') or '').strip().upper() or None,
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
        'depreciation_ppe': depreciation_ppe,
        'depreciation_rou': depreciation_rou,
        'amortization_intangible': amortization_intangible,
        'da_total': da_total,
        'other_operating_income': other_operating_income,
        'other_operating_expenses': other_operating_expenses,
        'finance_income': finance_income,
        'finance_cost': finance_cost,
        'share_profit_associate': share_profit_associate,
        'share_profit_jv': share_profit_jv,
        'final_tax_expense': final_tax_expense,
        'other_non_operating_income': other_non_operating_income,
        'other_non_operating_expense': other_non_operating_expense,
        'ebitda': ebitda,
        'ebitda_reported': ebitda_reported,
        'net_profit': net_profit,
        'net_profit_parent': net_profit_parent,
        'eps': eps,
        'selling_expenses': selling_expenses,
        'general_admin_expenses': general_admin_expenses,
        'total_assets': total_assets,
        'total_liabilities': total_liab,
        'total_equity': total_eq,
        'total_equity_parent': total_eq_parent,
        'operating_cash_flow': cfo,
        'investing_cash_flow': cfi,
        'financing_cash_flow': cff,
        'capex': capex,
        'free_cash_flow': free_cash_flow,
        'rev_segments': rev_segments,
        'rev_segments_meta': rev_segments_meta,
    }

    # Guard overflow: bila angka Excel sudah dalam satuan penuh (misal 23.99T IDR atau >5T USD) tapi header pembulatan terbaca ribuan/jutaan
    if unit_multiplier > 1.0:
        non_monetary = {'ticker', 'year', 'quarter', 'currency', 'unit_multiplier', 'eps', 'rev_segments', 'rev_segments_meta'}
        max_abs = max((abs(v) for k, v in result.items() if k not in non_monetary and isinstance(v, (int, float))), default=0.0)
        overflow_limit = 5e12 if currency == 'USD' else 5e15
        if max_abs > overflow_limit:
            for k, v in result.items():
                if k not in non_monetary and isinstance(v, (int, float)):
                    result[k] = v / unit_multiplier
            result['unit_multiplier'] = 1.0

    return result


CANONICAL_SEGMENT_MAP = {
    'ethanol': 'Etanol',
    'etanol': 'Etanol',
    'carbon dioxide': 'Karbon dioksida',
    'karbon dioksida': 'Karbon dioksida',
    'fertilizer': 'Pupuk',
    'fertilizers': 'Pupuk',
    'pupuk': 'Pupuk',
    'others': 'Lainnya',
    'other': 'Lainnya',
    'lain-lain': 'Lainnya',
    'lainnya': 'Lainnya',
    'coal': 'Batubara',
    'coal sales': 'Penjualan batubara',
    'penjualan batubara': 'Penjualan batubara',
    'logistics': 'Logistik',
    'logistik': 'Logistik',
    'gold': 'Emas',
    'emas': 'Emas',
    'nickel ore': 'Bijih nikel',
    'bijih nikel': 'Bijih nikel',
    'ferronickel': 'Feronikel',
    'feronikel': 'Feronikel',
}


def clean_segment_label(name):
    raw = str(name or '')
    raw = re.sub(r'\(\s*\)|\[\s*\]', ' ', raw)
    raw = ' '.join(raw.split()).strip(' \t\n\r.,;:-')
    return raw


def canonical_segment_key(name):
    clean = clean_segment_label(name).lower()
    clean = re.sub(r'\bservices\b', 'service', clean)
    clean = re.sub(r'\bproducts\b', 'product', clean)
    clean = re.sub(r'[^\w\s]+', ' ', clean, flags=re.UNICODE)
    clean = ' '.join(clean.split())
    if clean in CANONICAL_SEGMENT_MAP:
        return CANONICAL_SEGMENT_MAP[clean].lower()
    return clean


def canonical_segment_name(name):
    clean = clean_segment_label(name)
    low = ' '.join(clean.lower().split())
    if low in CANONICAL_SEGMENT_MAP:
        return CANONICAL_SEGMENT_MAP[low]
    key = canonical_segment_key(clean)
    if key in CANONICAL_SEGMENT_MAP:
        return CANONICAL_SEGMENT_MAP[key]
    return clean


def extract_revenue_by_type(wb, consolidated_revenue, unit_multiplier=1.0, period_label=""):
    """Extract Revenue By Type breakdown with hierarchy filtering and reconciliation."""
    ignore_labels = {
        'service or product name', 'nama produk atau jasa', 'party name', 'nama pihak',
        'type of revenue', 'catatan untuk tipe pendapatan', 'related parties', 'pihak berelasi',
        'third parties', 'pihak ketiga', 'tipe pihak', 'type of parties', 'sales and revenue',
        'penjualan dan pendapatan usaha', 'total', 'jumlah', 'subtotal', 'eliminasi',
        'jumlah pendapatan', 'total revenue', 'jumlah tipe pendapatan', 'total tipe pendapatan',
        'jumlah penjualan dan pendapatan usaha', 'total sales and revenue',
    }
    grand_total_labels = {
        'tipe pendapatan', 'type of revenue', 'jumlah pendapatan', 'total revenue',
        'jumlah penjualan dan pendapatan usaha', 'total sales and revenue',
    }
    subtotal_labels = {
        'pendapatan dari jasa', 'pendapatan dari produk', 'pendapatan jasa', 'pendapatan produk',
        'revenue from services', 'revenue from products', 'total jasa', 'total produk',
        'jumlah jasa', 'jumlah produk', 'total pendapatan jasa', 'total pendapatan produk',
        'jumlah pendapatan jasa', 'jumlah pendapatan produk', 'total penjualan', 'jumlah penjualan',
        'total dari jasa', 'total dari produk',
    }
    subtotal_re = re.compile(r'^(total|jumlah|sub\s*total)\s+(jasa|produk|pendapatan|penjualan|services|products|revenue|sales)\b', re.I)
    company_name_patterns = ('pt.', 'pt ', 'inc', 'corp', 'ltd', 'pte', 'sdn. bhd.', 'co.', 'tbk')

    # Prioritize *617* (Revenue by type) sheets before *618* (Operating segments) and title-matched sheets
    pri_617, pri_618, pri_title = [], [], []
    prefixes_617 = tuple(f'{i}617' for i in range(1, 10))
    prefixes_618 = tuple(f'{i}618' for i in range(1, 10))
    for sname in wb.sheetnames:
        low = sname.lower()
        if 'party' in low or 'pihak' in low or '10%' in low:
            continue
        if any(p in sname for p in prefixes_617):
            pri_617.append(sname)
            continue
        if any(p in sname for p in prefixes_618):
            pri_618.append(sname)
            continue
        ws_chk = wb[sname]
        for r_idx in range(1, 6):
            row_vals = [str(ws_chk.cell(r_idx, c).value or '').lower() for c in range(1, 4)]
            joined = ' '.join(row_vals)
            if any(kw in joined for kw in ('revenue by type', 'tipe pendapatan', 'jenis pendapatan', 'rincian pendapatan', 'disaggregation of revenue')):
                pri_title.append(sname)
                break

    target_sheets = pri_617 + pri_title + pri_618
    if not target_sheets:
        return [], {'validation_status': 'empty', 'source_sheet': None, 'period': period_label, 'items': []}

    best_failed = None
    for sname in target_sheets:
        ws = wb[sname]
        rows = list(ws.iter_rows(values_only=True))
        has_col_b_header = False
        for r_hdr in range(min(10, len(rows))):
            row = rows[r_hdr]
            c2_str = str(row[1] if len(row) > 1 else '').lower()
            if 'nama produk' in c2_str or 'service or product' in c2_str or 'produk' in c2_str or 'jasa' in c2_str:
                has_col_b_header = True
                break

        leaves = []
        subtotals = []
        sheet_grand_total = 0.0
        for r_idx, row in enumerate(rows, start=1):
            cell_a = row[0] if len(row) > 0 else None
            cell_b = row[1] if len(row) > 1 else None
            cell_c = row[2] if len(row) > 2 else None
            cell_d = row[3] if len(row) > 3 else None

            if has_col_b_header and not cell_b:
                fallback_lbl = cell_a or (cell_d if isinstance(cell_d, str) else None)
                if fallback_lbl and isinstance(cell_c, (int, float)) and cell_c > 0:
                    a_str = clean_segment_label(fallback_lbl)
                    a_low = a_str.lower()
                    if not a_str:
                        continue
                    if a_low in grand_total_labels:
                        sheet_grand_total = max(sheet_grand_total, float(cell_c) * unit_multiplier)
                        continue
                    if a_low in subtotal_labels or subtotal_re.match(a_low):
                        subtotals.append({
                            'name': canonical_segment_name(a_str),
                            'raw_name': a_str,
                            'value': float(cell_c) * unit_multiplier,
                            'cell': f'C{r_idx}',
                            'raw_value': float(cell_c),
                        })
                        continue
                    if a_low in ignore_labels or a_low.startswith('pihak ') or a_low.startswith('party ') or a_low.startswith('catatan '):
                        continue
                    if any(cp in a_low for cp in company_name_patterns) and not ('penjualan' in a_low or 'pendapatan' in a_low or 'jasa' in a_low):
                        continue
                    leaves.append({
                        'name': canonical_segment_name(a_str),
                        'raw_name': a_str,
                        'value': float(cell_c) * unit_multiplier,
                        'cell': f'C{r_idx}',
                        'raw_value': float(cell_c),
                    })
                continue

            name_val = cell_b if has_col_b_header else (cell_b or cell_a or (cell_d if isinstance(cell_d, str) else None))
            amt_val = cell_c if has_col_b_header else (cell_c if isinstance(cell_c, (int, float)) else cell_b)
            col_letter = 'C' if (has_col_b_header or isinstance(cell_c, (int, float))) else 'B'

            if name_val and isinstance(amt_val, (int, float)) and amt_val > 0:
                name_str = str(name_val).strip()
                name_lower = name_str.lower()
                if name_lower in grand_total_labels:
                    sheet_grand_total = max(sheet_grand_total, float(amt_val) * unit_multiplier)
                    continue
                if name_lower in ignore_labels:
                    continue
                if name_lower.startswith('pihak ') or name_lower.startswith('party ') or name_lower.startswith('catatan '):
                    continue
                if any(cp in name_lower for cp in company_name_patterns) and not ('penjualan' in name_lower or 'pendapatan' in name_lower or 'jasa' in name_lower):
                    continue

                canon_name = canonical_segment_name(name_str)
                entry = {
                    'name': canon_name,
                    'raw_name': name_str,
                    'value': float(amt_val) * unit_multiplier,
                    'cell': f'{col_letter}{r_idx}',
                    'raw_value': float(amt_val),
                }
                if name_lower in subtotal_labels or subtotal_re.match(name_lower):
                    subtotals.append(entry)
                else:
                    leaves.append(entry)

        if not leaves and not subtotals:
            continue

        cons_rev = float(consolidated_revenue or 0)
        leaf_sum = sum(x['value'] for x in leaves)
        sub_sum = sum(x['value'] for x in subtotals)

        def _reconciles(total):
            if total <= 0:
                return False
            if cons_rev <= 0:
                return True
            for scale in (1.0, 1e-3, 1e3, 1e-6, 1e6):
                if abs(total * scale - cons_rev) / cons_rev <= 0.03:
                    return True
            if sheet_grand_total > 0 and abs(total - sheet_grand_total) / sheet_grand_total <= 0.025:
                return True
            return False

        def _merge_canonical(items_list):
            grouped = {}
            for it in items_list:
                key = canonical_segment_key(it['name'])
                if not key:
                    continue
                if key not in grouped:
                    grouped[key] = {'name': it['name'], 'value': 0.0}
                else:
                    if re.search(r'[A-Z]', it['name']) and re.match(r'^[a-z\s]+$', grouped[key]['name']):
                        grouped[key]['name'] = it['name']
                grouped[key]['value'] += float(it['value'])
            return list(grouped.values())

        if leaves and _reconciles(leaf_sum):
            return _merge_canonical(leaves), {
                'validation_status': 'reconciled',
                'source_sheet': sname,
                'period': period_label,
                'items': leaves,
            }
        if subtotals and _reconciles(sub_sum):
            return _merge_canonical(subtotals), {
                'validation_status': 'fallback_subtotal',
                'source_sheet': sname,
                'period': period_label,
                'items': subtotals,
            }
        if best_failed is None:
            best_failed = {
                'validation_status': 'validation_failed',
                'source_sheet': sname,
                'period': period_label,
                'leaf_sum': leaf_sum,
                'consolidated_revenue': cons_rev,
                'items': leaves or subtotals,
            }

    if best_failed is not None:
        return [], best_failed
    return [], {'validation_status': 'empty', 'source_sheet': None, 'period': period_label, 'items': []}

if __name__ == '__main__':
    if len(sys.argv) < 2:
        print(json.dumps({"error": "Usage: parse_idx_xbrl.py <path_to_excel_file> [original_filename]"}))
        sys.exit(1)
        
    filepath = sys.argv[1]
    orig_name = sys.argv[2] if len(sys.argv) > 2 else None
    res = parse_idx_xbrl_file(filepath, orig_name)
    print(json.dumps(res, indent=2))
