#!/usr/bin/env python3
"""
Dynamic Financial Statement XLSX Parser (PRD v2.0).
Resolves workbook.xml + workbook.xml.rels relationally, extracts metadata from [1000000],
ranks active statement sheets (balance, income, cashflow), and outputs source-faithful JSON
with provenance (sheet!cell), unit_family, raw vs normalized values, and null/zero distinction.
"""

import hashlib
import json
import re
import sys
import zipfile
import xml.etree.ElementTree as ET
from pathlib import Path
from typing import Any, Dict, List, Optional, Tuple

MAIN_NS = "http://schemas.openxmlformats.org/spreadsheetml/2006/main"
REL_NS = "http://schemas.openxmlformats.org/officeDocument/2006/relationships"
NS = {"m": MAIN_NS, "r": REL_NS}
# Excel juga bisa menyimpan sebagai "Strict Open XML": isinya sama, hanya alamat namespace-nya berbeda.
STRICT_NS = {
    b"http://purl.oclc.org/ooxml/spreadsheetml/main": MAIN_NS.encode(),
    b"http://purl.oclc.org/ooxml/officeDocument/relationships": REL_NS.encode(),
}

# IDX XBRL sheet code regexes by statement type across all 8 taxonomies (1..8)
STATEMENT_PATTERNS = {
    "balance": re.compile(r"^[1-8]2\d{5}$"),
    "income": re.compile(r"^[1-8]3\d{5}$"),
    "cashflow": re.compile(r"^[1-8]5\d{5}$"),
}

# Catatan laporan keuangan yang ikut disimpan, dikenali dari judul lembarnya karena nomornya berbeda antar taksonomi (1617000, 3617000, 4631100, dst.)
NOTE_SHEET = re.compile(r"^[1-8]6\d{5}[a-z]?$")
NOTE_TITLES = {
    "pendapatan_jenis": re.compile(r"revenue by type", re.I),
    "pendapatan_sumber": re.compile(r"revenue by source", re.I),
    "pendapatan_pihak": re.compile(r"revenue by part(y|ies)", re.I),
    "beban_pokok": re.compile(r"cost of goods? sold", re.I),
    "pendapatan_bunga": re.compile(r"interest and sharia income", re.I),
    "beban_bunga": re.compile(r"interest and sharia expense", re.I),
}

ERROR_TOKENS = {"#NAME?", "#VALUE!", "#REF!", "#DIV/0!", "#N/A", "#NUM!", "#NULL!"}


def compute_sha256(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as f:
        for chunk in iter(lambda: f.read(65536), b""):
            h.update(chunk)
    return h.hexdigest()


def read_xml(zf: zipfile.ZipFile, name: str) -> ET.Element:
    raw = zf.read(name)
    for strict, biasa in STRICT_NS.items():
        raw = raw.replace(strict, biasa)
    return ET.fromstring(raw)


def load_shared_strings(zf: zipfile.ZipFile) -> List[str]:
    if "xl/sharedStrings.xml" not in zf.namelist():
        return []
    root = read_xml(zf, "xl/sharedStrings.xml")
    out = []
    for si in root.findall("m:si", NS):
        out.append("".join(t.text or "" for t in si.iter(f"{{{MAIN_NS}}}t")))
    return out


def resolve_sheets(zf: zipfile.ZipFile) -> List[Dict[str, str]]:
    wb = read_xml(zf, "xl/workbook.xml")
    rels = read_xml(zf, "xl/_rels/workbook.xml.rels")
    rel_map = {el.attrib["Id"]: el.attrib["Target"] for el in rels}

    sheets = []
    for s in wb.findall(".//m:sheet", NS):
        rid = s.attrib.get(f"{{{REL_NS}}}id", "")
        target = rel_map.get(rid, "")
        target = target.lstrip("/") if target.startswith("/") else target
        if target and not target.startswith("xl/"):
            target = "xl/" + target
        sheets.append({
            "sheet_id": s.attrib.get("sheetId", ""),
            "name": s.attrib.get("name", "").strip(),
            "state": s.attrib.get("state", "visible"),
            "target": target,
        })
    return sheets


def load_style_indents(zf: zipfile.ZipFile) -> Dict[int, int]:
    if "xl/styles.xml" not in zf.namelist():
        return {}
    root = read_xml(zf, "xl/styles.xml")
    indents: Dict[int, int] = {}
    for idx, xf in enumerate(root.findall(".//m:cellXfs/m:xf", NS)):
        al = xf.find("m:alignment", NS)
        if al is not None and "indent" in al.attrib:
            try:
                indents[idx] = int(al.attrib["indent"])
            except ValueError:
                pass
    return indents


def read_sheet_rows(zf: zipfile.ZipFile, target: str, shared_strings: List[str]) -> List[Tuple[int, Dict[str, Tuple[str, str]]]]:
    if target not in zf.namelist():
        return []
    root = read_xml(zf, target)
    rows: List[Tuple[int, Dict[str, Tuple[str, str]]]] = []
    for r_el in root.findall(".//m:sheetData/m:row", NS):
        row_no_str = r_el.attrib.get("r", "")
        if not row_no_str.isdigit():
            continue
        row_no = int(row_no_str)
        cells: Dict[str, Tuple[str, str]] = {}
        for c_el in r_el.findall("m:c", NS):
            ref = c_el.attrib.get("r", "")
            col = "".join(ch for ch in ref if ch.isalpha())
            t = c_el.attrib.get("t", "")
            f_el = c_el.find("m:f", NS)
            v_el = c_el.find("m:v", NS)
            is_el = c_el.find("m:is", NS)

            raw_type = "empty"
            val = ""
            if t == "s" and v_el is not None and v_el.text is not None:
                idx = int(v_el.text)
                val = shared_strings[idx] if 0 <= idx < len(shared_strings) else ""
                raw_type = "string"
            elif t == "inlineStr" and is_el is not None:
                val = "".join(x.text or "" for x in is_el.iter(f"{{{MAIN_NS}}}t"))
                raw_type = "string"
            elif t == "e" and v_el is not None:
                val = v_el.text or "#ERROR"
                raw_type = "error"
            elif v_el is not None and v_el.text is not None:
                val = v_el.text
                raw_type = "formula" if f_el is not None else "numeric"
            elif f_el is not None:
                raw_type = "formula"
                val = ""

            if val is not None and str(val).strip() != "":
                cells[col] = (str(val), raw_type)
            if col == "A" and "s" in c_el.attrib:
                cells["_A_style"] = (c_el.attrib["s"], "style")
        if cells:
            rows.append((row_no, cells))
    return rows


def parse_scale(rounding_text: str) -> int:
    low = (rounding_text or "").lower()
    if "miliar" in low or "billion" in low:
        return 1_000_000_000
    if "juta" in low or "million" in low:
        return 1_000_000
    if "ribu" in low or "thousand" in low:
        return 1_000
    return 1


def parse_quarter(period_text: str, period_end: str) -> str:
    low = (period_text or "").lower()
    if "tahunan" in low or "annual" in low or "full year" in low:
        return "FY"
    if "iii" in low or "third" in low or "ketiga" in low or "3" in low:
        return "Q3"
    if "ii" in low or "second" in low or "kedua" in low or "2" in low:
        return "Q2"
    if "i" in low or "first" in low or "pertama" in low or "1" in low:
        return "Q1"
    if period_end and len(period_end) >= 7:
        mm = period_end[5:7]
        return {"03": "Q1", "06": "Q2", "09": "Q3", "12": "FY"}.get(mm, "Q1")
    return "Q1"


def extract_metadata(rows: List[Tuple[int, Dict[str, Tuple[str, str]]]]) -> Dict[str, Any]:
    meta: Dict[str, Any] = {
        "kode": "",
        "entity_name": "",
        "fiscal_year": 0,
        "quarter": "Q1",
        "period_start": None,
        "period_end": None,
        "currency": "IDR",
        "raw_scale": 1,
        "consolidation": "CONSOLIDATED",
        "audit_status": "UNKNOWN",
        "raw_fields": {},
    }

    for _, cells in rows:
        label = (cells.get("A", ("", ""))[0]).strip()
        val = (cells.get("B", ("", ""))[0]).strip()
        if not label:
            continue
        low = label.lower()
        if val:
            meta["raw_fields"][label] = val
        if low == "kode entitas":
            meta["kode"] = val.upper()
        elif low == "nama entitas":
            meta["entity_name"] = val
        elif "tanggal awal periode berjalan" in low:
            meta["period_start"] = val[:10] if len(val) >= 10 else None
        elif "tanggal akhir periode berjalan" in low:
            meta["period_end"] = val[:10] if len(val) >= 10 else None
        elif "periode penyampaian laporan keuangan" in low:
            meta["period_submission"] = val
        elif "mata uang pelaporan" in low:
            meta["currency"] = "USD" if ("usd" in val.lower() or "dollar" in val.lower()) else "IDR"
        elif "pembulatan yang digunakan" in low:
            meta["raw_scale"] = parse_scale(val)
        elif "satu entitas atau suatu kelompok" in low:
            meta["consolidation"] = "PARENT_ONLY" if re.search(r"induk|individual|tunggal|single", val.lower()) else "CONSOLIDATED"
        elif "jenis laporan atas laporan keuangan" in low or "status audit" in low or "opini auditor" in low:
            if "tidak diaudit" in val.lower() or "unaudited" in val.lower():
                meta["audit_status"] = "UNAUDITED"
            elif "diaudit" in val.lower() or "audited" in val.lower():
                meta["audit_status"] = "AUDITED"

    meta["quarter"] = parse_quarter(meta.get("period_submission", ""), meta.get("period_end") or "")
    if meta["period_end"] and len(meta["period_end"]) >= 4 and meta["period_end"][:4].isdigit():
        meta["fiscal_year"] = int(meta["period_end"][:4])
    if meta["audit_status"] == "UNKNOWN" and meta["quarter"] in ("Q1", "Q2", "Q3"):
        meta["audit_status"] = "UNAUDITED"
    return meta


def parse_rounding_actual(values: List[float], raw_scale: int) -> int:
    """
    Sebagian file (banyak yang tahun buku 2023) mengaku "Jutaan" atau "Miliaran" padahal angkanya sudah ditulis penuh.
    Tandanya pasti: hampir semua angka habis dibagi pembulatannya, hal yang mustahil pada file yang memang ditulis dalam jutaan.
    """
    if raw_scale <= 1:
        return raw_scale
    besar = [abs(v) for v in values if abs(v) >= raw_scale]
    if len(besar) >= 8 and sum(1 for v in besar if v % raw_scale == 0) >= 0.9 * len(besar) and len(besar) >= 0.8 * len(values):
        return 1
    return raw_scale


def parse_numeric_cell(val_str: str, raw_type: str) -> Tuple[Optional[float], str]:
    s = (val_str or "").strip()
    if not s or s in ("-", "—", "N/A", "n/a"):
        return None, "NULL_EMPTY"
    if s.upper() in ERROR_TOKENS or raw_type == "error":
        return None, "ERROR"
    try:
        num = float(s.replace(",", ""))
        if num == 0.0:
            return 0.0, "EXPLICIT_ZERO"
        return num, "VALID"
    except ValueError:
        return None, "ERROR"


def classify_line(label_id: str, label_en: str, has_b: bool, has_c: bool) -> Tuple[str, str]:
    low_id = label_id.lower()
    low_en = (label_en or "").lower()
    if "per saham" in low_id or "per share" in low_en:
        return "EPS", "EPS"
    # "margin" dan "%" dalam nama akun neraca (mis. "Uang jaminan margin") tetap berisi uang, jadi hanya "per saham" yang dikecualikan.
    if low_id.startswith("jumlah ") or low_id.startswith("total ") or low_en.startswith("total "):
        return "TOTAL", "MONETARY"
    if not has_b and not has_c:
        return "HEADING", "MONETARY"
    return "DETAIL", "MONETARY"


def slugify_label(label: str) -> str:
    s = re.sub(r"[^a-z0-9]+", "_", (label or "").lower()).strip("_")
    return s[:120]


def extract_statement_lines(
    rows: List[Tuple[int, Dict[str, Tuple[str, str]]]],
    sheet_name: str,
    statement_type: str,
    meta: Dict[str, Any],
    style_indents: Optional[Dict[int, int]] = None,
) -> Tuple[List[Dict[str, Any]], int]:
    lines: List[Dict[str, Any]] = []
    numeric_count = 0
    style_indents = style_indents or {}
    heading_stack: List[Tuple[int, int]] = []  # (source_row, raw_indent)
    raw_scale = int(meta.get("raw_scale") or 1)
    period_kind = "INSTANT" if statement_type == "balance" else "DURATION"
    if statement_type == "balance":
        period_basis = "REPORTED_INSTANT"
    elif meta.get("quarter") == "FY":
        period_basis = "REPORTED_FY"
    else:
        period_basis = "REPORTED_YTD"

    order_idx = 0
    for row_no, cells in rows:
        if row_no <= 4:
            continue
        label_id = (cells.get("A", ("", ""))[0]).strip()
        if not label_id:
            continue
        if row_no == 5 and "B" not in cells and "C" not in cells:
            continue  # judul lembar, bukan akun
        label_en = (cells.get("D", ("", ""))[0]).strip() or (cells.get("C", ("", ""))[0] if cells.get("C", ("", "string"))[1] == "string" else "").strip()

        b_tuple = cells.get("B")
        has_b = b_tuple is not None
        b_num, b_status = parse_numeric_cell(b_tuple[0], b_tuple[1]) if b_tuple else (None, "NULL_EMPTY")

        c_tuple = cells.get("C")
        has_c = c_tuple is not None and c_tuple[1] != "string"
        c_num, c_status = parse_numeric_cell(c_tuple[0], c_tuple[1]) if has_c else (None, "NULL_EMPTY")

        if b_status in ("VALID", "EXPLICIT_ZERO"):
            numeric_count += 1
        if c_status in ("VALID", "EXPLICIT_ZERO"):
            numeric_count += 1

        line_role, unit_family = classify_line(label_id, label_en, b_status != "NULL_EMPTY", c_status != "NULL_EMPTY")
        scale_applied = 1 if unit_family != "MONETARY" else raw_scale

        style_idx = int(cells.get("_A_style", ("0", "style"))[0]) if "_A_style" in cells else 0
        raw_indent = style_indents.get(style_idx, 0)

        while heading_stack and heading_stack[-1][1] >= raw_indent:
            heading_stack.pop()
        parent_source_row = heading_stack[-1][0] if heading_stack else None

        order_idx += 1
        facts = []
        if b_status != "NULL_EMPTY" or has_b:
            facts.append({
                "is_comparative": False,
                "source_cell": f"{sheet_name}!B{row_no}",
                "raw_cell_type": b_tuple[1] if b_tuple else "empty",
                "raw_numeric": b_num,
                "normalized_numeric": (b_num * scale_applied) if b_num is not None else None,
                "unit_family": unit_family,
                "source_scale": scale_applied,
                "fact_status": b_status,
                "period_kind": period_kind,
                "period_basis": period_basis,
            })
        if c_num is not None:
            facts.append({
                "is_comparative": True,
                "source_cell": f"{sheet_name}!C{row_no}",
                "raw_cell_type": c_tuple[1],
                "raw_numeric": c_num,
                "normalized_numeric": c_num * scale_applied,
                "unit_family": unit_family,
                "source_scale": scale_applied,
                "fact_status": c_status,
                "period_kind": period_kind,
                "period_basis": period_basis,
            })

        lines.append({
            "source_row": row_no,
            "source_order": order_idx,
            "original_label_id": label_id,
            "original_label_en": label_en or None,
            "stable_key": slugify_label(label_id),
            "line_role": line_role,
            "raw_indent": raw_indent,
            "parent_source_row": parent_source_row,
            "facts": facts,
        })

        if line_role == "HEADING":
            heading_stack.append((row_no, raw_indent))

    return lines, numeric_count


def sheet_title(zf: zipfile.ZipFile, target: str, shared_strings: List[str]) -> str:
    """Judul di sel A1, dibaca dari awal lembar saja supaya lembar panjang yang tidak dipakai tidak ikut diurai."""
    if target not in zf.namelist():
        return ""
    with zf.open(target) as f:
        head = f.read(8192).decode("utf-8", "ignore")
    m = re.search(r'<c [^>]*r="A1"[^>]*>(.*?)</c>', head, re.S)
    if not m:
        return ""
    v = re.search(r"<v>(.*?)</v>", m.group(1), re.S)
    if 't="s"' in m.group(0).split(">")[0] and v and v.group(1).isdigit() and int(v.group(1)) < len(shared_strings):
        return shared_strings[int(v.group(1))]
    return "".join(re.findall(r"<t[^>]*>(.*?)</t>", m.group(1), re.S)) or (v.group(1) if v else "")


def extract_note(rows: List[Tuple[int, Dict[str, Tuple[str, str]]]]) -> Dict[str, List[List[Any]]]:
    """
    Baris catatan yang berisi angka: [nomor baris, label, nama yang diisi emiten atau null, angka seperti tertulis].
    Lembar rincian menaruh nama di B dan angka di C, lalu tahun lalu di F dan G. Lembar biasa menaruh angka di B dan tahun lalu di C.
    """
    teks = lambda cells, col: cells[col][0].strip() if col in cells and cells[col][1] == "string" else None
    angka = lambda cells, col: parse_numeric_cell(*cells[col])[0] if col in cells and cells[col][1] != "string" else None
    rinci = any(angka(c, "G") is not None or teks(c, "E") and teks(c, "F") for _, c in rows) or any(teks(c, "B") and angka(c, "C") is not None for _, c in rows)
    out: Dict[str, List[List[Any]]] = {"berjalan": [], "pembanding": []}
    for no, c in rows:
        if no <= 4:
            continue
        for sisi, label, nama, nilai in ([("berjalan", "A", "B", "C"), ("pembanding", "E", "F", "G")] if rinci else [("berjalan", "A", None, "B"), ("pembanding", "A", None, "C")]):
            v = angka(c, nilai)
            if v and teks(c, label):
                out[sisi].append([no, teks(c, label), teks(c, nama) if nama else None, v])
    return out


def extract_notes(zf: zipfile.ZipFile, sheets: List[Dict[str, str]], shared_strings: List[str]) -> Dict[str, Any]:
    """Lembar yang ada tapi kosong ikut dicatat, supaya bedanya dengan lembar yang tidak ada kelihatan. "lain" = judul mirip yang belum dikenal."""
    notes: Dict[str, Any] = {}
    lain: Dict[str, str] = {}
    for s in sheets:
        if not NOTE_SHEET.match(s["name"]):
            continue
        title = sheet_title(zf, s["target"], shared_strings)
        if re.search(r"disclosure of", title, re.I):
            continue
        jenis = next((k for k, p in NOTE_TITLES.items() if p.search(title)), None)
        if not jenis:
            if re.search(r"revenue|segment|premium|sales|income", title, re.I):
                lain[s["name"]] = title[:160]
            continue
        isi = extract_note(read_sheet_rows(zf, s["target"], shared_strings))
        if jenis not in notes or len(isi["berjalan"]) + len(isi["pembanding"]) > sum(len(notes.get(jenis, {}).get(k, [])) for k in ("berjalan", "pembanding")):
            notes[jenis] = {"lembar": s["name"], **isi}
    if lain:
        notes["lain"] = lain
    return notes


def parse_xlsx(file_path: Path) -> Dict[str, Any]:
    sha256 = compute_sha256(file_path)
    with zipfile.ZipFile(file_path, "r") as zf:
        shared_strings = load_shared_strings(zf)
        style_indents = load_style_indents(zf)
        sheets = resolve_sheets(zf)
        if not any(s["name"] == "1000000" for s in sheets):
            # Nama tab-nya diganti, tapi judul di dalam tiap lembar IDX tetap diawali kodenya, misalnya "[1000000] General information".
            for s in sheets:
                kode = re.match(r"\s*\[(\d{7}[a-z]?)", sheet_title(zf, s["target"], shared_strings))
                s["name"] = kode.group(1) if kode else s["name"]
        by_name = {}
        for s in sheets:
            by_name.setdefault(s["name"], s)

        meta_sheet = by_name.get("1000000")
        if not meta_sheet:
            ada = ", ".join(s["name"] for s in sheets)[:300] or "tidak ada lembar yang terbaca"
            return {"status": "error", "message": f"Lembar informasi umum [1000000] tidak ditemukan. Isi filenya: {ada}"}
        meta_rows = read_sheet_rows(zf, meta_sheet["target"], shared_strings)
        meta = extract_metadata(meta_rows)
        meta["declared_scale"] = meta["raw_scale"]
        angka: List[float] = []
        for s_name, s_info in by_name.items():
            if STATEMENT_PATTERNS["balance"].match(s_name):
                for _, cells in read_sheet_rows(zf, s_info["target"], shared_strings):
                    v = parse_numeric_cell(*cells["B"])[0] if "B" in cells else None
                    if v:
                        angka.append(v)
        meta["raw_scale"] = parse_rounding_actual(angka, int(meta["raw_scale"]))

        statements: Dict[str, Any] = {}
        for stmt_type, pattern in STATEMENT_PATTERNS.items():
            candidates = []
            for s_name, s_info in by_name.items():
                if not pattern.match(s_name):
                    continue
                s_rows = read_sheet_rows(zf, s_info["target"], shared_strings)
                lines, num_count = extract_statement_lines(s_rows, s_info["name"], stmt_type, meta, style_indents)
                candidates.append({
                    "sheet_name": s_info["name"],
                    "worksheet_path": s_info["target"],
                    "numeric_fact_count": num_count,
                    "lines": lines,
                })
            candidates.sort(key=lambda x: x["numeric_fact_count"], reverse=True)
            chosen = candidates[0] if candidates and candidates[0]["numeric_fact_count"] > 0 else None
            statements[stmt_type] = {
                "chosen": chosen,
                "candidates": [
                    {
                        "sheet_name": c["sheet_name"],
                        "worksheet_path": c["worksheet_path"],
                        "numeric_fact_count": c["numeric_fact_count"],
                    }
                    for c in candidates
                ],
            }

        return {
            "status": "ok",
            "parser": 2,
            "sha256": sha256,
            "file_size": file_path.stat().st_size,
            "metadata": meta,
            "statements": statements,
            "notes": extract_notes(zf, sheets, shared_strings),
            "sheet_names": [s["name"] for s in sheets],
        }


if __name__ == "__main__":
    if len(sys.argv) < 2:
        print(json.dumps({"status": "error", "message": "Usage: parse_dynamic_fs_xlsx.py <path-to-xlsx>"}))
        sys.exit(1)
    try:
        result = parse_xlsx(Path(sys.argv[1]))
    except (zipfile.BadZipFile, KeyError, ET.ParseError) as e:
        result = {"status": "error", "message": f"Bukan file xlsx laporan keuangan IDX ({type(e).__name__})"}
    print(json.dumps(result, ensure_ascii=False))

