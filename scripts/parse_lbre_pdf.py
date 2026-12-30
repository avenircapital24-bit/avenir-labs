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
import fcntl
import json
import math
import os
import re
import subprocess
import sys
import tempfile
from contextlib import contextmanager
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


# Awal bagian bahasa Inggris. "Reference Number" dipakai format e-Reporting baru (laporan sejak Oktober 2026).
BAGIAN_INGGRIS = re.compile(r"Go To Indonesian Page|Letter Number|Reference Number")
VERSI_PENGURAI = 2


def page_tables(page):
    """Tabel satu halaman, dan apakah baris pertama/terakhirnya terpotong pergantian halaman.

    Baris yang terpotong tidak punya garis penutup, sehingga pdfplumber membuangnya. Garis itu ditambahkan di ujung garis tegaknya.
    """
    tegak = [e for e in page.edges if e["orientation"] == "v"]
    # Garis tegak digambar sebagai kotak tipis, jadi punya sisi datar selebar garis itu sendiri. Itu bukan garis tabel.
    datar = [e["top"] for e in page.edges if e["orientation"] == "h" and e["x1"] - e["x0"] > 5]
    tambahan, atas, bawah = [], False, False
    if tegak and datar:
        ujung_atas, ujung_bawah = min(e["top"] for e in tegak), max(e["bottom"] for e in tegak)
        atas, bawah = min(datar) - ujung_atas > 3, ujung_bawah - max(datar) > 3
        tambahan = ([ujung_atas] if atas else []) + ([ujung_bawah] if bawah else [])
    tables = page.extract_tables({"explicit_horizontal_lines": tambahan} if tambahan else {}) or []
    return [t for t in tables if t and t[0]], atas, bawah


def join_cut_cell(a, b):
    """Gabungkan sel yang terpotong. Baris teks tepat di batas halaman bisa tercetak di kedua halaman."""
    a, b = [x for x in str(a or "").split("\n") if x.strip()], [x for x in str(b or "").split("\n") if x.strip()]
    if a and b and a[-1].strip() == b[0].strip():
        b = b[1:]
    return "\n".join(a + b) or None


def collect_tables(pages):
    """Semua tabel bagian Indonesia, dengan baris yang terpotong antarhalaman disambung lagi."""
    hasil, terbuka = [], False
    for tables, atas, bawah in pages:
        if tables and hasil and len(hasil[-1][0]) >= 8 and len(tables[0][0]) != len(hasil[-1][0]):
            # Sel gabungan (Alamat selebar dua kolom) jadi satu kolom kalau halaman ini tidak memuat baris direksi. Samakan lagi letaknya.
            letak = [i for i, c in enumerate(hasil[-1][-1]) if c is not None]
            if len(letak) == len(tables[0][0]):
                lebar = len(hasil[-1][0])
                tables = [[[r[letak.index(i)] if i in letak else None for i in range(lebar)] for r in tables[0]]] + tables[1:]
        if tables and terbuka and atas and hasil and len(hasil[-1][0]) == len(tables[0][0]):
            hasil[-1][-1] = [join_cut_cell(a, b) for a, b in zip(hasil[-1][-1], tables[0][0])]
            hasil[-1].extend(tables[0][1:])
            tables = tables[1:]
        hasil.extend(tables)
        terbuka = bawah
    return hasil


KOLOM_PEMEGANG = {
    "nama": "nama", "alamat": "alamat", "jabatan": "jabatan",
    "jumlahsahamsebelumnya": "prev", "persensahamsebelumnya": "prevPct",
    "jumlahsahambulanini": "now", "persensahambulanini": "nowPct",
    "pengendali": "pengendali", "afiliasipengendali": "afiliasi",
}


def holder_columns(row):
    """Letak kolom dari baris judul tabel direksi atau pemegang >=5%, None kalau barisnya bukan judul."""
    kolom = {}
    for i, sel in enumerate(row):
        nama = KOLOM_PEMEGANG.get(re.sub(r"\s+", "", str(sel or "")).lower())
        if nama:
            kolom.setdefault(nama, i)
    if "nama" not in kolom or not ("alamat" in kolom or "jabatan" in kolom):
        return None
    # Judul angka yang ejaannya lain: urutannya selalu saham lalu, % lalu, saham kini, % kini, pengendali, afiliasi.
    awal = max(kolom.get("alamat", 0), kolom.get("jabatan", 0), kolom["nama"]) + 1
    for i, nama in enumerate(("prev", "prevPct", "now", "nowPct", "pengendali", "afiliasi")):
        kolom.setdefault(nama, awal + i)
    return kolom


def is_checked(val):
    """Format lama memberi tanda X, format baru menulis Ya atau Tidak."""
    v = str(val or "").strip().upper()
    return v == "YA" or "X" in v


def parse_holder_rows(tbl, rec, lanjutan):
    """Isi rec["mgmt"] dan rec["big"]. Di format baru keduanya satu tabel, dengan judul bagian di atas judul kolomnya."""
    bagian, kolom, lebar = lanjutan or (None, None, 0)
    if kolom and len(tbl[0]) == lebar - 1 and kolom["nama"] == 1:
        # Sambungan di halaman berikutnya tanpa sel gabungan di kiri.
        kolom, lebar = {k: i - 1 for k, i in kolom.items()}, lebar - 1
    for r in tbl:
        judul = holder_columns(r)
        if judul:
            kolom, lebar, bagian = judul, len(r), "mgmt" if "jabatan" in judul else "big"
            continue
        if not kolom:
            continue
        sel = lambda k: r[kolom[k]] if k in kolom and kolom[k] < len(r) else None
        nm = re.sub(r"\s+", " ", str(sel("nama") or "")).strip()
        if not re.search(r"\w", nm) or nm.lower().startswith("total"):
            continue
        # Baris berisi satu sel saja adalah judul bagian.
        if not any(str(c or "").strip() for i, c in enumerate(r) if i != kolom["nama"]):
            continue
        orang = {"nama": nm}
        if bagian == "mgmt":
            orang["jabatan"] = re.sub(r"\s+", " ", str(sel("jabatan") or "Direksi / Dewan Komisaris")).strip()
        orang.update({k: clean_num(sel(k)) for k in ("prev", "prevPct", "now", "nowPct")})
        orang.update({k: is_checked(sel(k)) for k in ("pengendali", "afiliasi")})
        rec[bagian].append(orang)
    return (bagian, kolom, lebar) if kolom else None


def parse_lbre(pdf_path):
    import pdfplumber

    # Ekstrak layout text untuk pembacaan field header yang akurat
    lay_txt = layout_text(pdf_path) or ""
    id_part = BAGIAN_INGGRIS.split(lay_txt)[0]

    pages_text = []
    halaman = []
    with pdfplumber.open(pdf_path) as pdf:
        for page in pdf.pages:
            txt = page.extract_text() or ""
            inggris = BAGIAN_INGGRIS.search(txt)
            if inggris:
                # Akhir bagian Indonesia bisa sehalaman dengan awal bagian Inggris. Ambil yang di atas judul Inggrisnya saja.
                batas = min((m["top"] for m in page.search(BAGIAN_INGGRIS)), default=page.bbox[1])
                if batas - page.bbox[1] < 5:
                    break
                page = page.crop((page.bbox[0], page.bbox[1], page.bbox[2], batas))
                txt = page.extract_text() or ""
            pages_text.append(txt)
            halaman.append(page_tables(page))
            if inggris:
                break
    all_tables = collect_tables(halaman)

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
        "v": VERSI_PENGURAI,
    }

    in_ksei = False
    sebelum = None  # tabel SID atau UBO yang judulnya tertinggal di halaman sebelumnya
    lanjutan = None  # tabel direksi atau pemegang >=5% yang mungkin berlanjut tanpa judul di halaman berikutnya
    for tbl in all_tables:
        if not tbl or not tbl[0]:
            continue
        hdr = " ".join(str(c or "") for c in tbl[0]).replace("\n", " ")
        ncols = len(tbl[0])

        # Direksi & Komisaris, dan Pemegang >= 5%
        if any(holder_columns(r) for r in tbl) or (lanjutan and ncols >= 8):
            in_ksei = False
            lanjutan = parse_holder_rows(tbl, rec, lanjutan)
            continue
        lanjutan = None

        # Jumlah Pemegang SID
        judul_sid = "Bulan Sebelumnya" in hdr and "Bulan Sekarang" in hdr and "Perubahan" in hdr
        if judul_sid or (sebelum == "sid" and ncols == 3 and rec["sid"]["now"] is None and "Keterangan" not in hdr):
            in_ksei, sebelum = False, "sid"
            for r in tbl[1 if judul_sid else 0:]:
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
        ada_judul = "Nama Pemilik Manfaat" in hdr or ("Nomor" in hdr and "Pemilik Manfaat" in hdr)
        if ada_judul or (sebelum == "ubo" and ncols == 6 and re.fullmatch(r"\d{1,3}\.?", str(tbl[0][0] or "").strip())):
            in_ksei, sebelum = False, "ubo"
            for r in tbl[1 if ada_judul else 0:]:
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

        sebelum = None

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
                # Radar mencari baris ini dengan nama lamanya.
                ket = re.sub(r"^Persentase Saham Free Float", "% Saham Free Float", ket)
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
                if tp and "tipe" not in tp.lower() and "kategori investor" not in tp.lower():
                    rec["nonwarkatType"].append({"tipe": tp, "saham": clean_num(r[1])})
            continue

        # Klasifikasi KSEI (2 cols setelah non-warkat)
        if ncols == 2 and in_ksei:
            for r in tbl:
                tp = re.sub(r"\s+", " ", str(r[0] or "")).strip()
                if tp and "klasifikasi" not in tp.lower() and not tp.lower().startswith("total"):
                    rec["ksei"].append({"tipe": tp, "saham": clean_num(r[1])})

    if not rec["mgmt"] and not rec["big"]:
        # Setiap emiten punya salah satunya. Jangan dicap selesai, supaya bisa dibaca ulang kalau pengurainya diperbaiki lagi.
        rec["v"] = 1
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


def read_dataset(path):
    if not os.path.exists(path):
        return {}
    with open(path, "r", encoding="utf-8") as f:
        existing = json.load(f)
    if not isinstance(existing, dict) or any(not isinstance(v, dict) for v in existing.values()):
        raise ValueError("expected an object keyed by period and ticker")
    return existing


def clean_nan(o):
    if isinstance(o, float):
        return None if (math.isnan(o) or math.isinf(o)) else o
    if isinstance(o, dict):
        return {k: clean_nan(v) for k, v in o.items()}
    if isinstance(o, list):
        return [clean_nan(v) for v in o]
    return o


@contextmanager
def dataset_lock(path):
    """Satu penulis bergantian, supaya unggahan dan baca ulang yang bersamaan tidak saling menimpa. Yang dikunci foldernya."""
    output_dir = os.path.dirname(path) or "."
    os.makedirs(output_dir, exist_ok=True)
    fd = os.open(output_dir, os.O_RDONLY)
    try:
        fcntl.flock(fd, fcntl.LOCK_EX)
        yield
    finally:
        os.close(fd)


def write_dataset(merged, path):
    output_dir = os.path.dirname(path) or "."
    tmp_path = None
    try:
        with tempfile.NamedTemporaryFile(mode="w", encoding="utf-8", dir=output_dir, delete=False) as f:
            tmp_path = f.name
            json.dump(merged, f, ensure_ascii=False, separators=(",", ":"), allow_nan=False)
        mode = os.stat(path).st_mode & 0o777 if os.path.exists(path) else 0o664
        os.chmod(tmp_path, mode)
        os.replace(tmp_path, path)
    finally:
        if tmp_path and os.path.exists(tmp_path):
            os.unlink(tmp_path)


def needs_refill(rec):
    """Laporan yang dibaca pengurai lama dan tabel direksi atau pemegang besarnya kosong, atau tercampur baris bahasa Inggris."""
    if not isinstance(rec, dict) or rec.get("v", 1) >= VERSI_PENGURAI:
        return False
    return not rec.get("mgmt") or not rec.get("big") or any(
        re.match(r"Number of|Description", str(x.get("ket") or "")) for x in rec.get("freefloat") or [])


def identify(text):
    """Kode dan periode dari halaman pertama, tanpa membuka seluruh PDF."""
    m = re.search(r"Kode\s+Emiten\s*:?\s*([A-Z0-9]{4})\b", text)
    return (m.group(1), parse_period_str(text)) if m else (None, None)


def laporan_isi_kosong(perlu, terbaca):
    """Pisahkan yang PDF-nya tidak ada dari yang sudah dibaca tapi tetap kosong: yang kedua berarti pengurainya meleset."""
    def daftar(kunci):
        return ", ".join(f"{t} {p}" for p, t in sorted(kunci, reverse=True)[:40]) + (" ..." if len(kunci) > 40 else "")

    gagal = {k for k, (m, b) in terbaca.items() if not m and not b}
    tanpa_pdf = perlu - set(terbaca)
    print(f"Terisi: {len(terbaca) - len(gagal)} laporan")
    print(f"Terbaca tapi direksi dan pemegang besar tetap kosong: {len(gagal)} laporan" + (f" ({daftar(gagal)})" if gagal else ""))
    print(f"Salah satunya kosong: {sum(m != b for m, b in terbaca.values())} laporan, biasanya memang diisi tanda hubung")
    print(f"PDF-nya tidak ada atau tidak terbaca: {len(tanpa_pdf)} laporan" + (f" ({daftar(tanpa_pdf)})" if tanpa_pdf else ""))


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("input_paths", nargs="+", help="Folder atau daftar file PDF LBRE / Lampiran BAE")
    ap.add_argument("--output", default="storage/app/public/ownership_data/lbre_data.json")
    ap.add_argument("--isi-kosong", action="store_true",
                    help="Baca ulang hanya laporan yang tabel direksi atau pemegang besarnya masih kosong. Aman diulang dan aman dihentikan.")
    args = ap.parse_args()

    pdfs = []
    for input_path in args.input_paths:
        if os.path.isdir(input_path):
            for fn in sorted(os.listdir(input_path)):
                if fn.lower().endswith(".pdf"):
                    pdfs.append(os.path.join(input_path, fn))
        elif os.path.isfile(input_path):
            pdfs.append(input_path)

    try:
        existing = read_dataset(args.output)
    except (OSError, ValueError) as exc:
        ap.exit(1, f"LBRE: existing dataset was not overwritten: {exc}\n")

    perlu = {(p, t) for p, v in existing.items() for t, r in v.items() if needs_refill(r)} if args.isi_kosong else None
    del existing  # puluhan MB, dan simpan() membacanya lagi sendiri
    records, lamps, total = [], [], [0, 0]
    terbaca = {}

    def simpan():
        # Dibaca ulang tepat sebelum menulis, supaya unggahan yang masuk selama proses panjang tidak hilang.
        with dataset_lock(args.output):
            data = read_dataset(args.output)
            if args.isi_kosong:
                for rec in records:
                    lama = data.get(rec["period"], {}).get(rec["ticker"]) or {}
                    for k in ("mgmt", "big", "lt5", "nonwarkatType", "ksei", "freefloat", "ubo"):
                        if not rec.get(k) and lama.get(k):
                            rec[k] = lama[k]
            data = merge_lbre(data, clean_nan(records), clean_nan(lamps))
            if args.isi_kosong:
                # Dihitung sesudah digabung: PDF laporan awal tidak mengisi laporan koreksinya.
                for rec in records:
                    hasil = data[rec["period"]][rec["ticker"]]
                    terbaca[(rec["period"], rec["ticker"])] = (bool(hasil.get("mgmt")), bool(hasil.get("big")))
            write_dataset(data, args.output)
        total[0] += len(records)
        total[1] += len(lamps)
        records.clear()
        lamps.clear()

    for p in pdfs:
        p1 = first_page_text(p)
        fn_low = os.path.basename(p).lower()
        title = " ".join(p1.lower().split())
        if "daftar komposisi pemilikan saham" in title or ("lamp" in fn_low and re.search(PER_DATE_PATTERN, p1, re.I)):
            if args.isi_kosong:
                continue
            parser, target = parse_lamp, lamps
        elif "laporan bulanan registrasi pemegang efek" in title:
            parser, target = parse_lbre, records
            if args.isi_kosong:
                kode, periode = identify(p1)
                if kode and periode and (periode, kode) not in perlu:
                    continue
        else:
            continue
        try:
            res = parser(p)
            if res and args.isi_kosong and (res["period"], res["ticker"]) not in perlu:
                continue
            if res:
                target.append(res)
            else:
                print(f"LBRE skipped {os.path.basename(p)}: period or ticker not recognized", file=sys.stderr)
        except Exception as exc:
            print(f"LBRE skipped {os.path.basename(p)}: {type(exc).__name__}", file=sys.stderr)
        if args.isi_kosong and len(records) >= 200:
            simpan()

    if records or lamps:
        simpan()
    if not any(total):
        print(f"Parsed 0 LBRE & 0 BAE Lampiran -> {args.output} (unchanged)")
        if args.isi_kosong:
            laporan_isi_kosong(perlu, terbaca)
        return
    print(f"Parsed {total[0]} LBRE & {total[1]} BAE Lampiran -> {args.output}")
    if args.isi_kosong:
        laporan_isi_kosong(perlu, terbaca)


if __name__ == "__main__":
    main()
