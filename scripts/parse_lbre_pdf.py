#!/usr/bin/env python3
"""
Parser PDF LBRE (Laporan Bulanan Registrasi Pemegang Efek) & Lampiran BAE (Datindo).
Mengikuti spesifikasi PRD Ownership Intelligence · Radar Kepemilikan (§2, §3, §9):
- Deteksi halaman 1 via pdftotext -l 1 (fallback pdfplumber):
  * LBRE: memuat "Laporan Bulanan Registrasi Pemegang Efek"
  * Lampiran BAE: memuat "DAFTAR KOMPOSISI PEMILIKAN SAHAM" atau *lamp* + "PER :"
- Hanya membaca bagian Indonesia (berhenti saat "Letter Number" / "Go To Indonesian Page")
- Aturan SID kosong: sid.prev / sid.now == 0 -> None (null); sid.chg = now - prev jika keduanya != None
- Aturan merge: per (period, ticker), koreksi: True selalu menang; baeLamp ditempel ke record (period, ticker)
"""
import argparse
import json
import os
import re
import subprocess
import sys
import tempfile
from datetime import date

BULAN_MAP = {
    "januari": "01", "februari": "02", "maret": "03", "april": "04",
    "mei": "05", "juni": "06", "juli": "07", "agustus": "08",
    "september": "09", "oktober": "10", "november": "11", "desember": "12",
    "january": "01", "february": "02", "march": "03", "may": "05",
    "june": "06", "july": "07", "august": "08", "october": "10", "december": "12",
}


def clean_num(val):
    if val is None:
        return 0.0
    s = re.sub(r"[\s\r\n%]+", "", str(val))
    if not s or s == "-":
        return 0.0
    # Indonesian format: dots are thousand separators, comma is decimal
    if "," in s and "." in s:
        s = s.replace(".", "").replace(",", ".")
    elif "," in s:
        s = s.replace(",", ".")
    elif s.count(".") > 1:
        s = s.replace(".", "")
    elif "." in s:
        # e.g. 48.325 -> thousand separator if 3 digits after dot and integer-like
        parts = s.split(".")
        if len(parts) == 2 and len(parts[1]) == 3 and parts[0].lstrip("-").isdigit():
            s = s.replace(".", "")
    try:
        v = float(s)
        return int(v) if v.is_integer() else v
    except ValueError:
        return 0.0


def first_page_text(pdf_path):
    try:
        res = subprocess.run(
            ["pdftotext", "-l", "1", pdf_path, "-"],
            capture_output=True, text=True, timeout=15
        )
        if res.returncode == 0 and res.stdout.strip():
            return res.stdout
    except Exception:
        pass
    try:
        import pdfplumber
        with pdfplumber.open(pdf_path) as pdf:
            if pdf.pages:
                return pdf.pages[0].extract_text() or ""
    except Exception:
        pass
    return ""


def layout_text(pdf_path):
    try:
        res = subprocess.run(
            ["pdftotext", "-layout", pdf_path, "-"],
            capture_output=True, text=True, timeout=30
        )
        if res.returncode == 0 and res.stdout.strip():
            return res.stdout
    except Exception:
        pass
    try:
        import pdfplumber
        with pdfplumber.open(pdf_path) as pdf:
            return "\n".join((p.extract_text(layout=True) or "") for p in pdf.pages)
    except Exception:
        pass
    return ""


PER_DATE_PATTERN = r"\bper\b\s*:?\s*(?:tanggal\s+)?(\d{1,2})[\s\-/]+([A-Za-z]+|\d{1,2})[\s\-/]+(\d{4})\b"


def parse_period_str(text):
    # Prefer explicit reporting periods over dates in table headings.
    for match in re.finditer(r"\bakhir\s+bulan\s+([A-Za-z]+)\s*[-–]?\s*(\d{4})\b", text, re.I):
        month = BULAN_MAP.get(match[1].lower())
        if month and int(match[2]) > 0:
            return f"{match[2]}-{month}"
    for match in re.finditer(PER_DATE_PATTERN, text, re.I):
        day, raw_month, year = match.groups()
        month = int(raw_month) if raw_month.isdigit() else int(BULAN_MAP.get(raw_month.lower(), 0))
        try:
            return date(int(year), month, int(day)).isoformat()[:7]
        except ValueError:
            continue
    return None


def norm_lt5_label(label):
    low = (label or "").lower()
    if "non warkat" in low or "non-warkat" in low:
        return "Publik - Non Warkat"
    if "warkat" in low:
        return "Publik - Warkat"
    if "treasuri" in low or "tresuri" in low:
        return "Saham Treasuri"
    if low.startswith("total"):
        return "Total"
    return (label or "").strip()


def parse_lbre(pdf_path):
    import pdfplumber

    # Ekstrak layout text untuk pembacaan field header yang akurat
    lay_txt = layout_text(pdf_path) or ""
    id_part = lay_txt.split("Go To Indonesian Page")[0].split("Letter Number")[0] if lay_txt else ""

    pages_text = []
    all_tables = []
    with pdfplumber.open(pdf_path) as pdf:
        for page in pdf.pages:
            txt = page.extract_text() or ""
            if "Letter Number" in txt or "Go To Indonesian Page" in txt:
                break
            pages_text.append(txt)
            tables = page.extract_tables() or []
            all_tables.extend(tables)

    full_txt = "\n".join(pages_text)
    period = parse_period_str(id_part) or parse_period_str(full_txt)
    if not period:
        return None

    def find_field(pat):
        # Cari di id_part layout text dulu, fallback ke full_txt
        if id_part:
            m = re.search(pat, id_part, re.I)
            if m:
                return m.group(1).strip()
        m = re.search(pat, full_txt, re.I)
        return m.group(1).strip() if m else ""

    ticker = find_field(r"Kode\s+Emiten\s+([A-Z0-9]{4})")
    if not ticker:
        ticker = find_field(r"Kode\s+Emiten\s*:?\s*([A-Z0-9]{4})")
    if not ticker:
        return None

    koreksi = bool(re.search(r"KOREKSI\s+.*Bersama\s+ini|KOREKSI", (id_part or full_txt).split("Bersama ini")[0], re.I | re.S))
    nama = find_field(r"Nama\s+Perusahaan\s+([^\n\r]+)") or find_field(r"Nama\s+Emiten\s*:?\s*([^\n\r]+)")
    nomor = find_field(r"Nomor\s+Surat\s+([^\n\r]+)") or find_field(r"Nomor\s+Surat\s*:?\s*([^\n\r]+)")
    papan = find_field(r"Papan\s+Pencatatan\s+([^\n\r]+)") or find_field(r"Papan\s+Pencatatan\s*:?\s*([^\n\r]+)")
    bae = find_field(r"Biro\s+Administrasi\s+Efek:?\s*([^\n\r]+)")
    sent = find_field(r"Tanggal\s+dan\s+Waktu\s+([^\n\r]+)") or find_field(r"Tanggal\s+dan\s+Waktu\s*:?\s*([^\n\r]+)")

    rec = {
        "ticker": ticker.upper(),
        "nama": nama,
        "period": period,
        "nomor": nomor,
        "papan": papan,
        "bae": bae,
        "koreksi": koreksi,
        "sent": sent,
        "mgmt": [],
        "big": [],
        "lt5": [],
        "nonwarkatType": [],
        "ksei": [],
        "freefloat": [],
        "unlisted": {"prev": 0, "prevPct": 0, "now": 0, "nowPct": 0},
        "sid": {"prev": None, "now": None, "chg": None},
        "ubo": [],
    }

    in_ksei = False
    for tbl in all_tables:
        if not tbl or not tbl[0]:
            continue
        hdr = " ".join(str(c or "") for c in tbl[0]).replace("\n", " ")
        ncols = len(tbl[0])

        # Direksi & Komisaris (10 cols, Nama + Jabatan)
        if "Nama" in hdr and "Jabatan" in hdr and ncols >= 9:
            in_ksei = False
            for r in tbl[1:]:
                if not r or not any(r):
                    continue
                # Deteksi jika kolom 0 adalah None (karena merge column Pemegang Saham Direksi)
                offset = 1 if r[0] is None and len(r) > 1 and r[1] else 0
                val_nm = r[offset]
                if not val_nm:
                    continue
                nm = re.sub(r"\s+", " ", str(val_nm)).strip()
                if nm.lower().startswith("total") or nm.lower() == "nama":
                    continue
                # Cari kolom jabatan: biasanya offset+2 (Nama, Alamat, Jabatan) atau offset+1 (Nama, Jabatan)
                val_jab = r[offset + 2] if len(r) > offset + 2 and str(r[offset + 2] or "").strip() in ["Direksi", "Komisaris"] else (r[offset + 1] if len(r) > offset + 1 else "")
                jab = re.sub(r"\s+", " ", str(val_jab or "Direksi / Dewan Komisaris")).strip()
                # Kolom angka saham sebelumnya, %, sekarang, %
                # Biasanya r[offset+3], r[offset+4], r[offset+5], r[offset+6]
                p_sh = r[offset + 3] if len(r) > offset + 3 else 0
                p_pct = r[offset + 4] if len(r) > offset + 4 else 0
                n_sh = r[offset + 5] if len(r) > offset + 5 else 0
                n_pct = r[offset + 6] if len(r) > offset + 6 else 0
                rec["mgmt"].append({
                    "nama": nm,
                    "jabatan": jab,
                    "prev": clean_num(p_sh),
                    "prevPct": clean_num(p_pct),
                    "now": clean_num(n_sh),
                    "nowPct": clean_num(n_pct),
                    "pengendali": "X" in str(r[offset + 7] or "").upper() if len(r) > offset + 7 else False,
                    "afiliasi": "X" in str(r[offset + 8] or "").upper() if len(r) > offset + 8 else False,
                })
            continue

        # Pemegang >= 5% (9 cols, Nama + Alamat, without Jabatan)
        if "Nama" in hdr and "Alamat" in hdr and "Jabatan" not in hdr and ncols >= 8:
            in_ksei = False
            for r in tbl[1:]:
                if not r or not any(r):
                    continue
                offset = 1 if r[0] is None and len(r) > 1 and r[1] else 0
                val_nm = r[offset]
                if not val_nm:
                    continue
                nm = re.sub(r"\s+", " ", str(val_nm)).strip()
                if nm.lower().startswith("total") or nm.lower() == "nama":
                    continue
                p_sh = r[offset + 2] if len(r) > offset + 2 else 0
                p_pct = r[offset + 3] if len(r) > offset + 3 else 0
                n_sh = r[offset + 4] if len(r) > offset + 4 else 0
                n_pct = r[offset + 5] if len(r) > offset + 5 else 0
                rec["big"].append({
                    "nama": nm,
                    "prev": clean_num(p_sh),
                    "prevPct": clean_num(p_pct),
                    "now": clean_num(n_sh),
                    "nowPct": clean_num(n_pct),
                    "pengendali": "X" in str(r[offset + 6] or "").upper() if len(r) > offset + 6 else False,
                    "afiliasi": "X" in str(r[offset + 7] or "").upper() if len(r) > offset + 7 else False,
                })
            continue

        # Jumlah Pemegang SID
        if "Bulan Sebelumnya" in hdr and "Bulan Sekarang" in hdr and "Perubahan" in hdr:
            in_ksei = False
            for r in tbl[1:]:
                nums = [clean_num(c) for c in r if str(c or "").strip()]
                if len(nums) >= 2:
                    p_val = nums[0] if nums[0] != 0 else None
                    n_val = nums[1] if nums[1] != 0 else None
                    rec["sid"] = {
                        "prev": p_val,
                        "now": n_val,
                        "chg": (n_val - p_val) if (p_val is not None and n_val is not None) else None,
                    }
                    break
            continue

        # Pemilik Manfaat (UBO)
        if "Nama Pemilik Manfaat" in hdr or ("Nomor" in hdr and "Pemilik Manfaat" in hdr):
            in_ksei = False
            for r in tbl[1:]:
                if not r or len(r) < 3 or not r[1]:
                    continue
                rec["ubo"].append({
                    "no": str(r[0] or "").strip(),
                    "nama": re.sub(r"\s+", " ", str(r[1])).strip(),
                    "alamat": re.sub(r"\s+", " ", str(r[2] or "")).strip(),
                    "langsung": str(r[3] or "").strip() if len(r) > 3 else "",
                    "pemegangLangsung": re.sub(r"\s+", " ", str(r[4] or "")).strip() if len(r) > 4 else "",
                    "kepemilikan": re.sub(r"\s+", " ", str(r[5] or "")).strip() if len(r) > 5 else "",
                })
            continue

        # Pemegang < 5% (5 cols with Warkat / Treasuri / Total)
        if ncols == 5 and any(
            any(k in str(c or "").lower() for k in ("warkat", "treasuri", "tresuri", "total"))
            for row in tbl for c in row[:1]
        ):
            in_ksei = False
            for r in tbl:
                lbl = re.sub(r"\s+", " ", str(r[0] or "")).strip()
                if not lbl or "keterangan" in lbl.lower() or "pemegang saham" == lbl.lower():
                    continue
                rec["lt5"].append({
                    "ket": norm_lt5_label(lbl),
                    "prev": clean_num(r[1]),
                    "prevPct": clean_num(r[2]),
                    "now": clean_num(r[3]),
                    "nowPct": clean_num(r[4]),
                })
            continue

        # Free float (Keterangan + 2 numeric cols)
        if ncols == 3 and ("Keterangan" in hdr or any("free float" in str(r[0] or "").lower() for r in tbl)):
            in_ksei = False
            for r in tbl:
                ket = re.sub(r"\s+", " ", str(r[0] or "")).strip()
                if not ket or ket.lower() == "keterangan":
                    continue
                rec["freefloat"].append({
                    "ket": ket,
                    "prev": clean_num(r[1]),
                    "now": clean_num(r[2]),
                })
            continue

        # Saham tidak tercatat (Keterangan + 4 cols)
        if ncols == 5 and "Keterangan" in hdr:
            in_ksei = False
            for r in tbl[1:]:
                if r and r[0]:
                    rec["unlisted"] = {
                        "prev": clean_num(r[1]),
                        "prevPct": clean_num(r[2]),
                        "now": clean_num(r[3]),
                        "nowPct": clean_num(r[4]),
                    }
                    break
            continue

        # Non-warkat per tipe (2 cols, memuat "Afiliasi dari pengendali")
        if ncols == 2 and any("afiliasi dari pengendali" in str(r[0] or "").lower() for r in tbl):
            in_ksei = True
            for r in tbl:
                tp = re.sub(r"\s+", " ", str(r[0] or "")).strip()
                if tp and "tipe" not in tp.lower():
                    rec["nonwarkatType"].append({"tipe": tp, "saham": clean_num(r[1])})
            continue

        # Klasifikasi KSEI (2 cols setelah non-warkat)
        if ncols == 2 and in_ksei:
            for r in tbl:
                tp = re.sub(r"\s+", " ", str(r[0] or "")).strip()
                if tp and "klasifikasi" not in tp.lower() and not tp.lower().startswith("total"):
                    rec["ksei"].append({"tipe": tp, "saham": clean_num(r[1])})

    return rec


def parse_lamp(pdf_path):
    txt = layout_text(pdf_path)
    if not txt:
        return None
    period = parse_period_str(txt)
    m_tkr = re.search(r"KODE\s+EMITEN\s*:?\s*([A-Z]{4})|EMITEN\s*:?\s*([A-Z]{4})", txt, re.I)
    ticker = (m_tkr.group(1) or m_tkr.group(2)).upper() if m_tkr else None
    if not ticker or not period:
        return None

    komposisi = []
    grup = "Nasional"
    num_pat = re.compile(r"^\s*\d+\.\s+(.+?)\s+([\d.,]+)\s+([\d.,]+)\s+([\d.,]+)\s+([\d.,]+)\s+([\d.,]+)\s+([\d.,]+)\s+([\d.,]+)\s+([\d.,]+)\s+([\d.,]+)\s*$")
    for line in txt.splitlines():
        up = line.upper()
        if "PEMODAL NASIONAL" in up:
            grup = "Nasional"
        elif "PEMODAL ASING" in up:
            grup = "Asing"
        m = num_pat.match(line)
        if m:
            status = re.sub(r"\s+", " ", m.group(1)).strip()
            ps_std = clean_num(m.group(2))
            ps_non = clean_num(m.group(5))
            ps_tot = clean_num(m.group(8))
            sh_tot = clean_num(m.group(9))
            pct_tot = clean_num(m.group(10))
            komposisi.append({
                "grup": grup,
                "status": status,
                "ps": ps_tot,
                "saham": sh_tot,
                "pct": pct_tot,
                "psStd": ps_std,
                "psNonStd": ps_non,
            })

    return {
        "ticker": ticker,
        "period": period,
        "baeLamp": {
            "period": period,
            "bae": "PT Datindo Entrycom" if "datindo" in txt.lower() else "",
            "file": os.path.basename(pdf_path),
            "komposisi": komposisi,
            "jabatan": [],
            "pengendaliBae": [],
        },
    }


def _extract_sent_ym(sent_str):
    if not sent_str:
        return None
    s = str(sent_str).strip()
    m = re.match(r"^\d{2}[-/](\d{2})[-/](\d{4})", s)
    if m:
        return f"{m.group(2)}-{m.group(1)}"
    m = re.match(r"^(\d{4})[-/](\d{2})[-/]\d{2}", s)
    if m:
        return f"{m.group(1)}-{m.group(2)}"
    return None


def merge_lbre(existing, new_records, new_lamps):
    for rec in new_records:
        p, t = rec["period"], rec["ticker"]
        existing.setdefault(p, {})
        prev = existing[p].get(t)

        # Kumpulkan semua bulan upload (sent) agar file asli Mei tetap tercatat di Matriks meski sudah ada file koreksi di bulan berikutnya
        months = set()
        if prev:
            for m in (prev.get("sent_months") or []):
                months.add(m)
            pm = _extract_sent_ym(prev.get("sent"))
            if pm:
                months.add(pm)
        rm = _extract_sent_ym(rec.get("sent"))
        if rm:
            months.add(rm)

        # Rule §3: koreksi selalu menang untuk isi data, tapi sent_months tetap diperbarui
        if prev and prev.get("koreksi") and not rec.get("koreksi"):
            if months:
                prev["sent_months"] = sorted(months)
            continue
        if prev and prev.get("baeLamp"):
            rec["baeLamp"] = prev["baeLamp"]
        if months:
            rec["sent_months"] = sorted(months)
        existing[p][t] = rec

    for lamp in new_lamps:
        p, t = lamp["period"], lamp["ticker"]
        if p in existing and t in existing[p]:
            existing[p][t]["baeLamp"] = lamp["baeLamp"]
    return existing


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("input_paths", nargs="+", help="Folder atau daftar file PDF LBRE / Lampiran BAE")
    ap.add_argument("--output", default="storage/app/public/ownership_data/lbre_data.json")
    args = ap.parse_args()

    pdfs = []
    for input_path in args.input_paths:
        if os.path.isdir(input_path):
            for fn in sorted(os.listdir(input_path)):
                if fn.lower().endswith(".pdf"):
                    pdfs.append(os.path.join(input_path, fn))
        elif os.path.isfile(input_path):
            pdfs.append(input_path)

    existing = {}
    if os.path.exists(args.output):
        try:
            with open(args.output, "r", encoding="utf-8") as f:
                existing = json.load(f)
            if not isinstance(existing, dict) or any(not isinstance(v, dict) for v in existing.values()):
                raise ValueError("expected an object keyed by period and ticker")
        except (OSError, ValueError) as exc:
            ap.exit(1, f"LBRE: existing dataset was not overwritten: {exc}\n")

    records, lamps = [], []
    for p in pdfs:
        p1 = first_page_text(p)
        fn_low = os.path.basename(p).lower()
        title = " ".join(p1.lower().split())
        if "daftar komposisi pemilikan saham" in title or ("lamp" in fn_low and re.search(PER_DATE_PATTERN, p1, re.I)):
            parser, target = parse_lamp, lamps
        elif "laporan bulanan registrasi pemegang efek" in title:
            parser, target = parse_lbre, records
        else:
            continue
        try:
            res = parser(p)
            if res:
                target.append(res)
            else:
                print(f"LBRE skipped {os.path.basename(p)}: period or ticker not recognized", file=sys.stderr)
        except Exception as exc:
            print(f"LBRE skipped {os.path.basename(p)}: {type(exc).__name__}", file=sys.stderr)

    if not records and not lamps:
        print(f"Parsed 0 LBRE & 0 BAE Lampiran -> {args.output} (unchanged)")
        return

    merged = merge_lbre(existing, records, lamps)
    import math
    def _clean_nan(o):
        if isinstance(o, float):
            return None if (math.isnan(o) or math.isinf(o)) else o
        if isinstance(o, dict):
            return {k: _clean_nan(v) for k, v in o.items()}
        if isinstance(o, list):
            return [_clean_nan(v) for v in o]
        return o

    output_dir = os.path.dirname(args.output) or "."
    os.makedirs(output_dir, exist_ok=True)
    tmp_path = None
    try:
        with tempfile.NamedTemporaryFile(mode="w", encoding="utf-8", dir=output_dir, delete=False) as f:
            tmp_path = f.name
            json.dump(_clean_nan(merged), f, ensure_ascii=False, separators=(",", ":"), allow_nan=False)
        mode = os.stat(args.output).st_mode & 0o777 if os.path.exists(args.output) else 0o664
        os.chmod(tmp_path, mode)
        os.replace(tmp_path, args.output)
    finally:
        if tmp_path and os.path.exists(tmp_path):
            os.unlink(tmp_path)
    print(f"Parsed {len(records)} LBRE & {len(lamps)} BAE Lampiran -> {args.output}")


if __name__ == "__main__":
    main()
