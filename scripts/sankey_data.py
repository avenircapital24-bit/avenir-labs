#!/usr/bin/env python3
"""
Generator sankey_data.json dinamis dari file FinancialStatement-*.xlsx (XBRL IDX)
sesuai PRD Sankey Arus Laba Rugi (21 Nov 2026):
  python3 scripts/sankey_data.py public/js/sankey_data.json <file1.xlsx> <file2.xlsx> ...
"""
import argparse
import json
import os
import re
import sys
import openpyxl

ROUNDING_DIVISOR = {
    "satuan penuh": 1e6,
    "full amount": 1e6,
    "ribuan": 1e3,
    "in thousands": 1e3,
    "jutaan": 1.0,
    "in millions": 1.0,
    "miliaran": 1e-3,
    "in billions": 1e-3,
}


def find_sheet(wb, code):
    for name in wb.sheetnames:
        if code in name:
            return wb[name]
    return None


def parse_info_1000000(wb):
    ws = find_sheet(wb, "1000000")
    info = {"ticker": "", "period_raw": "", "rounding": 1.0}
    if not ws:
        return info
    for row in ws.iter_rows(values_only=True):
        a = str(row[0] or "").strip().lower()
        b = str(row[1] or "").strip() if len(row) > 1 and row[1] is not None else ""
        c = str(row[2] or "").strip() if len(row) > 2 and row[2] is not None else ""
        val = b or c
        if "kode entitas" in a or "entity code" in a:
            info["ticker"] = val.upper()
        elif "periode" in a and ("kuartal" in val.lower() or "tahunan" in val.lower()):
            info["period_raw"] = val
        elif "pembulatan" in a or "level of rounding" in a:
            low = val.lower()
            for k, div in ROUNDING_DIVISOR.items():
                if k in low:
                    info["rounding"] = div
                    break
    return info


def build_period_label(period_raw, filename):
    year_m = re.search(r"(20\d{2})", filename)
    yr = year_m.group(1) if year_m else ""
    low = (period_raw or filename).lower()
    if "kuartal iii" in low or "-iii-" in low:
        return f"9M {yr} · Jan–Sep · Rp miliar".strip()
    if "kuartal ii" in low or "-ii-" in low:
        return f"H1 {yr} · Jan–Jun · Rp miliar".strip()
    if "kuartal i" in low or "-i-" in low:
        return f"Q1 {yr} · Jan–Mar · Rp miliar".strip()
    return f"FY {yr} · Rp miliar".strip()


def read_duration_rows(ws, div):
    """Read CurrentYearDuration rows: [(label_id, value_in_millions)]."""
    if not ws:
        return []
    rows = list(ws.iter_rows(values_only=True))
    col_idx = 1
    for r in range(min(8, len(rows))):
        for c, cell in enumerate(rows[r]):
            if cell and "currentyearduration" in str(cell).lower().replace(" ", ""):
                col_idx = c
                break
    out = []
    for row in rows:
        lbl = str(row[0] or "").strip()
        if not lbl:
            continue
        val = row[col_idx] if len(row) > col_idx else None
        if isinstance(val, (int, float)) and val != 0:
            out.append((lbl, float(val) / div))
    return out


def parse_rev_segments(ws, total_rev, div):
    if not ws or total_rev <= 0:
        return []
    raw_segs = []
    for row in ws.iter_rows(values_only=True):
        a = str(row[0] or "").strip()
        b = str(row[1] or "").strip() if len(row) > 1 and row[1] is not None else ""
        c = row[2] if len(row) > 2 else None
        if ("pendapatan dari produk" in a.lower() or "pendapatan dari jasa" in a.lower()) and b and isinstance(c, (int, float)) and c > 0:
            raw_segs.append((b, float(c) / div))
    if len(raw_segs) < 2:
        return []
    major = []
    other = 0.0
    for name, val in raw_segs:
        if val / total_rev < 0.02:
            other += val
        else:
            major.append([name, round(val, 2)])
    alloc = sum(x[1] for x in major) + other
    if total_rev - alloc > max(0.5, total_rev * 0.002):
        other += total_rev - alloc
    if other > 0:
        major.append(["Lainnya", round(other, 2)])
    return major if len(major) >= 2 else []


def parse_workbook(path):
    wb = openpyxl.load_workbook(path, data_only=True, read_only=True)
    info = parse_info_1000000(wb)
    ticker = info["ticker"]
    if not ticker:
        m = re.search(r"-([A-Z]{4})\.xlsx$", path, re.I)
        ticker = m.group(1).upper() if m else os.path.splitext(os.path.basename(path))[0].upper()
    div = info["rounding"] or 1.0
    period = build_period_label(info["period_raw"], os.path.basename(path))

    ws_gen = find_sheet(wb, "1311000")
    ws_telko = find_sheet(wb, "3312000")
    gen_rows = read_duration_rows(ws_gen, div)
    if not gen_rows:
        gen_rows = read_duration_rows(find_sheet(wb, "1321000"), div)
    telko_rows = read_duration_rows(ws_telko, div)

    use_telko = len(telko_rows) > len(gen_rows) and len(telko_rows) >= 5
    rows = telko_rows if use_telko else gen_rows
    if not rows:
        wb.close()
        return None

    def find_val(patterns):
        for lbl, val in rows:
            low = lbl.lower()
            if any(p in low for p in patterns):
                return val
        return None

    rev = find_val(["penjualan dan pendapatan usaha", "pendapatan usaha"])
    ebt = find_val(["jumlah laba (rugi) sebelum pajak penghasilan", "sebelum pajak penghasilan"])
    ni = find_val(["jumlah laba (rugi)", "laba (rugi) tahun berjalan", "laba (rugi) periode berjalan"])
    parent = find_val(["entitas induk"])
    nci = find_val(["kepentingan non-pengendali"])
    if not rev or rev <= 0 or not ni or ni <= 0 or not ebt or ebt <= 0:
        wb.close()
        return None

    seg_sheet = find_sheet(wb, "3617000" if use_telko else "1617000")
    rev_segs = parse_rev_segments(seg_sheet, rev, div) or [["Pendapatan", round(rev, 2)]]

    stages = []
    if use_telko:
        da = abs(find_val(["penyusutan dan amortisasi"]) or 0.0)
        ebitda_cost = []
        op_inc = 0.0
        started = False
        for lbl, val in rows:
            low = lbl.lower()
            if "penjualan dan pendapatan usaha" in low:
                started = True
                continue
            if not started:
                continue
            if "sebelum pajak penghasilan" in low:
                break
            if "penyusutan dan amortisasi" in low or "bunga" in low or "keuangan" in low or "asosiasi" in low or "keuntungan (kerugian)" in low:
                continue
            if val < 0 or "beban" in low:
                ebitda_cost.append([lbl.replace("Beban operasional ", "").replace("Beban ", "").capitalize(), round(abs(val), 2)])
        if not ebitda_cost:
            wb.close()
            return None
        stages.append({"l": "EBITDA", "cost": ebitda_cost})
        if da > 0:
            stages.append({"l": "Laba usaha", "cost": [["Penyusutan & amortisasi", round(da, 2)]]})
        cur_v = rev - sum(c[1] for c in ebitda_cost) - da
    else:
        gp = find_val(["jumlah laba bruto"])
        sell = abs(find_val(["beban penjualan"]) or 0.0)
        gna = abs(find_val(["beban umum dan administrasi"]) or 0.0)
        if gp and 0 < gp < rev:
            stages.append({"l": "Laba bruto", "cost": [["Beban pokok penjualan", round(rev - gp, 2)]]})
            cur_v = gp
            if sell or gna:
                op_cost = []
                if sell:
                    op_cost.append(["Beban penjualan", round(sell, 2)])
                if gna:
                    op_cost.append(["Beban umum & administrasi", round(gna, 2)])
                stages.append({"l": "Laba usaha", "cost": op_cost})
                cur_v = gp - sell - gna
        else:
            cur_v = rev

    # Tahap EBT
    ebt_cost, ebt_inc = [], []
    fin_exp = abs(find_val(["beban bunga dan keuangan", "beban keuangan"]) or 0.0)
    fin_inc = abs(find_val(["pendapatan keuangan"]) or 0.0)
    if fin_exp > 0:
        ebt_cost.append(["Beban bunga & keuangan", round(fin_exp, 2)])
    if fin_inc > 0:
        ebt_inc.append(["Pendapatan keuangan", round(fin_inc, 2)])
    rem_ebt = (ebt - cur_v) + fin_exp - fin_inc
    if rem_ebt < -0.5:
        ebt_cost.append(["Beban / rugi lainnya", round(abs(rem_ebt), 2)])
    elif rem_ebt > 0.5:
        ebt_inc.append(["Pendapatan lainnya", round(rem_ebt, 2)])
    stages.append({"l": "Laba sebelum pajak", "cost": ebt_cost, "inc": ebt_inc})

    # Tahap Laba bersih
    tax_diff = ebt - ni
    stages.append({
        "l": "Laba bersih",
        "cost": [["Pajak penghasilan", round(tax_diff, 2)]] if tax_diff > 0 else [],
        "inc": [["Manfaat pajak", round(abs(tax_diff), 2)]] if tax_diff < 0 else [],
    })

    wb.close()
    return ticker, {
        "rev": rev_segs,
        "stages": stages,
        "parent": round(parent if parent is not None else ni, 2),
        "nci": round(nci or 0.0, 2),
        "ni": round(ni, 2),
        "ebt": round(ebt, 2),
        "period": period,
        "src": os.path.basename(path),
    }


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("output", help="Path ke sankey_data.json")
    ap.add_argument("files", nargs="+", help="File FinancialStatement-*.xlsx dari IDX")
    args = ap.parse_args()

    out = {}
    if os.path.exists(args.output):
        try:
            with open(args.output, "r", encoding="utf-8") as f:
                out = json.load(f)
        except Exception:
            out = {}

    ok_cnt = 0
    for fp in args.files:
        try:
            res = parse_workbook(fp)
        except Exception as e:
            print(f"Skip {fp}: {e}")
            continue
        if res:
            tkr, payload = res
            out[tkr] = payload
            ok_cnt += 1

    os.makedirs(os.path.dirname(os.path.abspath(args.output)), exist_ok=True)
    with open(args.output, "w", encoding="utf-8") as f:
        json.dump(out, f, ensure_ascii=False, separators=(",", ":"))
    print(f"Generated {ok_cnt} emiten into {args.output} (total {len(out)})")


if __name__ == "__main__":
    main()
