#!/usr/bin/env python3
"""
Build avenir_konglo.json and synchronize conglomerate groups in ownership_data_*.json
from Master Konglomerasi.xlsx (sheets: 'Ownership' & 'Per Konglo') + active KSEI edges.

Implements PRD Grafik Nilai Grup Konglomerasi (27 Nov 2026):
- Iterative look-through effective stake (p) via listed parent members & AVENIR_ANAK
- Non-double-counted direct stake (ld) with 'tercermin di <induk>' / 'sebagian lewat <induk>' tags
- Automatic KSEI top-1 controller check for Terkendali / Signifikan / Minoritas classification
"""

import argparse
import datetime
import glob
import json
import os
import re
import sys
from collections import OrderedDict, defaultdict

import openpyxl

AVENIR_ANAK = {
    "ENERGIA PRIMA NUSANTARA": "UNTR",
    "EPN": "UNTR",
    "KARYA SUPRA PERKASA": "UNTR",
    "PROFESIONAL TELEKOMUNIKASI INDONESIA": "TOWR",
    "PROTELINDO": "TOWR",
    "IFORTE": "TOWR",
    "IFORTE SOLUSI INFOTEK": "TOWR",
}


def norm_name(s: str) -> str:
    s = str(s or "").upper()
    s = re.sub(r"\((PERSERO|PERSEROAN TERBATAS|PERSEROAN|TBK)\)", " ", s)
    s = re.sub(r"[.,()\"'`*]", " ", s)
    s = re.sub(r"\b(PT|TBK|PERSERO|PERSEROAN|PERUSAHAAN|LIMITED|LTD|PTE|CORP|INC|CV)\b", " ", s)
    s = re.sub(r"\s+", " ", s).strip()
    return s


def parse_pct_num(val) -> float | None:
    if val is None:
        return None
    if isinstance(val, (int, float)):
        v = float(val)
        return v if v >= 0 else None
    s = str(val).strip().replace("%", "").replace(" ", "")
    if not s:
        return None
    if "," in s and "." in s:
        s = s.replace(".", "").replace(",", ".")
    elif "," in s:
        s = s.replace(",", ".")
    try:
        return float(s)
    except ValueError:
        return None


def to_pct_100(raw_val) -> float | None:
    """Convert Excel decimal fraction (0.5335 -> 53.35) or already-100 pct if > 1.0."""
    v = parse_pct_num(raw_val)
    if v is None:
        return None
    if 0 < v <= 1.0:
        return round(v * 100.0, 6)
    return round(v, 6)


def split_top_level_segments(text: str) -> list[str]:
    """Split holder path by ',' or '+' outside parentheses."""
    out = []
    buf = []
    depth = 0
    for ch in text:
        if ch == "(":
            depth += 1
            buf.append(ch)
        elif ch == ")":
            depth = max(0, depth - 1)
            buf.append(ch)
        elif depth == 0 and ch in (",", "+"):
            seg = "".join(buf).strip()
            if seg:
                out.append(seg)
            buf = []
        else:
            buf.append(ch)
    tail = "".join(buf).strip()
    if tail:
        out.append(tail)
    return out


def extract_paren_numbers(seg: str) -> list[float]:
    """Extract numeric percentages inside parentheses in a segment."""
    m = re.search(r"\(([^()]*)\)", seg)
    if not m:
        return []
    inner = m.group(1)
    nums = []
    for tok in re.findall(r"\d+(?:[.,]\d+)?\s*%?", inner):
        v = parse_pct_num(tok)
        if v is not None:
            nums.append(v)
    return nums


def find_latest_core_files(data_dir: str) -> list[str]:
    files = glob.glob(os.path.join(data_dir, "ownership_data_*.json"))
    files = [f for f in files if not f.endswith(".bak")]

    def sort_key(p):
        m = re.search(r"ownership_data_(\d+)\.json$", p)
        return int(m.group(1)) if m else 0

    files.sort(key=sort_key, reverse=True)
    return files


def resolve_holder_to_ticker(holder_clean: str, issuer_name_to_tkr: dict[str, str], member_tickers: set[str]) -> str | None:
    up = holder_clean.upper().strip()
    if up in member_tickers:
        return up
    n = norm_name(holder_clean)
    if n in AVENIR_ANAK:
        mapped = AVENIR_ANAK[n]
        if mapped in member_tickers:
            return mapped
    for anak_k, anak_tkr in AVENIR_ANAK.items():
        if anak_k in n and anak_tkr in member_tickers:
            return anak_tkr
    if n in issuer_name_to_tkr:
        cand = issuer_name_to_tkr[n]
        if cand in member_tickers:
            return cand
    return None


def holder_matches_ksei_top1(holder_text: str, top1_norm: str) -> bool:
    if not top1_norm or len(top1_norm) < 4:
        return False
    clean = str(holder_text or "").split(";")[0]
    for seg in split_top_level_segments(clean):
        head = re.sub(r"\([^()]*\)", " ", seg)
        hn = norm_name(head)
        if not hn:
            continue
        if hn == top1_norm or (len(hn) >= 6 and (hn in top1_norm or top1_norm in hn)):
            return True
    return False


def build_konglo(xlsx_path: str, data_dir: str) -> dict:
    if not os.path.isfile(xlsx_path):
        raise FileNotFoundError(f"Master Konglomerasi tidak ditemukan: {xlsx_path}")

    core_files = find_latest_core_files(data_dir)
    core_data = {}
    if core_files:
        with open(core_files[0], "r", encoding="utf-8") as f:
            core_data = json.load(f)

    edges = core_data.get("edges") or []
    entities = core_data.get("entities") or {}
    audits = core_data.get("audits") or {}

    # Build KSEI direct lookup: ticker -> list of (norm_investor, investor_raw, pct, shares)
    ksei_by_ticker = defaultdict(list)
    top1_by_ticker = {}
    issuer_name_to_tkr = {}

    for ek, ent in entities.items():
        if ek.startswith("E:"):
            tkr = ek[2:].upper()
            lbl = ent.get("companyName") or ent.get("name") or ent.get("label") or ""
            nl = norm_name(lbl)
            if nl and nl != tkr and len(nl) >= 5:
                issuer_name_to_tkr[nl] = tkr

    # Explicit common issuer name aliases
    explicit_aliases = {
        "ASTRA INTERNATIONAL": "ASII",
        "UNITED TRACTORS": "UNTR",
        "SUMBER ALFARIA TRIJAYA": "AMRT",
        "ALAMTRI RESOURCES INDONESIA": "ADRO",
        "ADARO ENERGY INDONESIA": "ADRO",
        "SARATOGA INVESTAMA SEDAYA": "SRTG",
        "MERDEKA COPPER GOLD": "MDKA",
        "BARITO PACIFIC": "BRPT",
        "CHANDRA ASRI PACIFIC": "TPIA",
        "PETRINDO JAYA KREASI": "CUAN",
        "PETROSEA": "PTRO",
        "BUMI SERPONG DAMAI": "BSDE",
        "SINAR MAS MULTiartha".upper(): "SMMA",
        "DIAN SWASTATIKA SENTOSA": "DSSA",
        "ADI SARANA ARMADA": "ASSA",
        "GLOBAL DIGITAL NIAGA": "BELI",
        "SARANA MENARA NUSANTARA": "TOWR",
        "SURYA CITRA MEDIA": "SCMA",
        "ELANG MAHKOTA TEKNOLOGI": "EMTK",
        "KALBE FARMA": "KLBF",
        "PAKUWON JATI": "PWON",
        "PANINVEST": "PNIN",
        "VICTORIA INVESTAMA": "VICO",
        "SURYA SEMESTA INTERNUSA": "SSIA",
        "STAR PACIFIC": "LPLI",
    }
    issuer_name_to_tkr.update(explicit_aliases)

    for e in edges:
        tkr = str(e.get("ticker") or "").upper().strip()
        inv = str(e.get("investor") or "").strip()
        pct = float(e.get("pct") or 0)
        sh = float(e.get("shares") or 0)
        if not tkr or pct <= 0:
            continue
        inv_n = norm_name(inv)
        ksei_by_ticker[tkr].append((inv_n, inv, pct, sh))
        if tkr not in top1_by_ticker or pct > top1_by_ticker[tkr][1]:
            top1_by_ticker[tkr] = (inv_n, pct, inv)

    wb_val = openpyxl.load_workbook(xlsx_path, data_only=True)
    wb_fml = openpyxl.load_workbook(xlsx_path, data_only=False)

    # 1. Read 'Ownership' sheet as fallback for uncached formula cells or newly appended rows
    own_rows = []
    if "Ownership" in wb_val.sheetnames:
        ws_o = wb_val["Ownership"]
        for r in range(2, ws_o.max_row + 1):
            tkr = str(ws_o.cell(r, 1).value or "").strip().upper()
            grp = str(ws_o.cell(r, 2).value or "").strip()
            hld = str(ws_o.cell(r, 3).value or "").strip()
            pct = ws_o.cell(r, 4).value
            st = str(ws_o.cell(r, 6).value or "").strip()
            own_rows.append({
                "idx": r - 1,  # 1-based index inside TabelOwnership[#Data]
                "t": tkr,
                "g": grp,
                "h": hld,
                "p_raw": pct,
                "st": st,
            })

    own_by_idx = {x["idx"]: x for x in own_rows}
    covered_own_indices = set()

    raw_group_rows = defaultdict(list)

    # Explicit canonical group merges for split group names in Per Konglo
    group_alias_map = {
        "DJARUM / HARTONO": "Djarum Group – Keluarga Hartono",
        "SARATOGA": "Saratoga Group – Keluarga Soeryadjaya & Sandiaga Uno",
        "TRIPUTRA / TP RACHMAT": "Triputra Group – Keluarga T.P. Rachmat",
        "SINAR MAS": "Sinar Mas Group – Keluarga Widjaja",
        "THOHIR": "Thohir Group – Keluarga Thohir",
        "PERSADA": "Persada Group – Keluarga Benny Subianto",
        "MNC": "MNC Group – Keluarga Hary Tanoesoedibjo",
        "PANIN": "Panin Group – Keluarga Gunawan",
        "MEDCO": "Medco Group – Keluarga Panigoro",
        "MAYAPADA": "Mayapada Group – Keluarga Dato' Sri Tahir",
        "MASPION": "Maspion Group – Keluarga Alim Markus",
        "KE;UARGA SADHAMEK": "Keluarga Sadhamek",
        "KELAUARGA FANGIONO": "Keluarga Fangiono",
        "KELAURGA JIARAVANON": "Keluarga Jiaravanon",
        "JARDINE MATHESON SHOUTEAST ASIA LIMITED": "Jardine Matheson Southeast Asia Limited",
        # Konsolidasi BUMN / Pemerintah RI sesuai PRD 27 Nov 2026
        "PEMERINTAH REPUBLIK INDONESIA": "Pemerintah RI / BUMN",
        "PEMERINTAH REPUBLIK INDONESIA – BUMN": "Pemerintah RI / BUMN",
        "PEMERINTAH REPUBLIK INDONESIA - BUMN": "Pemerintah RI / BUMN",
        "PEMERINTAH REPUBLIK INDONESIA – BUMN (HOLDING NEGARA / EKOSISTEM BUMN)": "Pemerintah RI / BUMN",
        "PEMERINTAH REPUBLIK INDONESIA - BUMN (HOLDING NEGARA / EKOSISTEM BUMN)": "Pemerintah RI / BUMN",
        "BUMN": "Pemerintah RI / BUMN",
        "HOLDING NEGARA / EKOSISTEM BUMN": "Pemerintah RI / BUMN",
    }

    if "Per Konglo" in wb_val.sheetnames:
        ws_kv = wb_val["Per Konglo"]
        ws_kf = wb_fml["Per Konglo"]
        for r in range(3, ws_kv.max_row + 1):
            note = str(ws_kv.cell(r, 14).value or "").strip()
            if note.lower().startswith("duplikat"):
                own_i = ws_kv.cell(r, 9).value
                if isinstance(own_i, (int, float)):
                    covered_own_indices.add(int(own_i))
                continue

            g_val = ws_kv.cell(r, 1).value
            t_val = ws_kv.cell(r, 2).value
            h_val = ws_kv.cell(r, 3).value
            p_val = ws_kv.cell(r, 4).value
            s_val = ws_kv.cell(r, 5).value
            own_idx = ws_kv.cell(r, 9).value
            k_direct = ws_kv.cell(r, 11).value
            par_val = ws_kv.cell(r, 13).value

            # Resolve from TabelOwnership if openpyxl read None on formula cell
            if isinstance(own_idx, (int, float)) and int(own_idx) in own_by_idx:
                oi = int(own_idx)
                covered_own_indices.add(oi)
                ob = own_by_idx[oi]
                if g_val is None and not str(ws_kf.cell(r, 1).value or "").startswith("="):
                    pass
                elif g_val is None:
                    g_val = ob["g"]
                if t_val is None:
                    t_val = ob["t"]
                if h_val is None:
                    h_val = ob["h"]
                if p_val is None:
                    p_val = ob["p_raw"]

            g_str = re.sub(r"\s+", " ", str(g_val or "")).strip()
            if g_str.upper() in group_alias_map:
                g_str = group_alias_map[g_str.upper()]
            t_str = str(t_val or "").strip().upper()
            h_str = re.sub(r"\s+", " ", str(h_val or "")).strip()
            if not g_str or not t_str or g_str == "Grup belum diisi":
                continue

            p_pct = to_pct_100(p_val)
            if p_pct is None or p_pct <= 0:
                continue

            k_pct = parse_pct_num(k_direct)
            if k_pct is not None and 0 < k_pct <= 1.0:
                k_pct = round(k_pct * 100.0, 6)

            par_str = str(par_val or "").strip().upper() or None
            s_str = str(s_val or "").strip()
            if s_str.lower() == "minnoritas":
                s_str = "Minoritas"

            raw_group_rows[g_str].append({
                "r": r,
                "t": t_str,
                "h": h_str,
                "p": p_pct,
                "s": s_str,
                "par": par_str,
                "k": k_pct,
                "note": note,
                "from_own": isinstance(own_idx, (int, float)),
            })
    else:
        # Fallback if only 'Ownership' sheet is present
        for ob in own_rows:
            if not ob["g"] or not ob["t"]:
                continue
            p_pct = to_pct_100(ob["p_raw"])
            if p_pct is None or p_pct <= 0:
                continue
            raw_group_rows[ob["g"]].append({
                "r": ob["idx"],
                "t": ob["t"],
                "h": ob["h"],
                "p": p_pct,
                "s": ob["st"],
                "par": None,
                "k": None,
                "note": "",
                "from_own": True,
            })
            covered_own_indices.add(ob["idx"])

    # Also append any newly added rows in 'Ownership' beyond $G$1 not yet covered in 'Per Konglo'
    if "Per Konglo" in wb_val.sheetnames and own_rows:
        # Map Ownership short group names (col G in Per Konglo) to canonical Per Konglo group names (col A)
        ws_kv = wb_val["Per Konglo"]
        short_to_canon = {}
        for r in range(3, ws_kv.max_row + 1):
            ca = re.sub(r"\s+", " ", str(ws_kv.cell(r, 1).value or "")).strip()
            oi = ws_kv.cell(r, 9).value
            if ca and isinstance(oi, (int, float)) and int(oi) in own_by_idx:
                og = own_by_idx[int(oi)]["g"]
                if og and og not in short_to_canon:
                    short_to_canon[og] = ca
        for ob in own_rows:
            if ob["idx"] in covered_own_indices or not ob["g"] or not ob["t"]:
                continue
            p_pct = to_pct_100(ob["p_raw"])
            if p_pct is None or p_pct <= 0:
                continue
            canon_g = short_to_canon.get(ob["g"], ob["g"])
            if canon_g.upper() in group_alias_map:
                canon_g = group_alias_map[canon_g.upper()]
            raw_group_rows[canon_g].append({
                "r": 10000 + ob["idx"],
                "t": ob["t"],
                "h": ob["h"],
                "p": p_pct,
                "s": ob["st"],
                "par": None,
                "k": None,
                "note": "Baris baru dari tab Ownership",
                "from_own": True,
            })

    # Process each group: deduplicate superseded rows, run iterative look-through, compute ld
    groups_out = []

    for g_label, rows in raw_group_rows.items():
        # Step A: Deduplicate (group, ticker) where a plain holder row is superseded by a detailed breakdown row
        by_tkr = defaultdict(list)
        for row in rows:
            by_tkr[row["t"]].append(row)

        cleaned_rows = []
        for tkr, t_rows in by_tkr.items():
            if len(t_rows) == 1:
                cleaned_rows.extend(t_rows)
                continue
            kept = []
            for idx_a, ra in enumerate(t_rows):
                ha_norm = norm_name(re.sub(r"\([^()]*\)", " ", ra["h"]))
                ha_alias_tkr = issuer_name_to_tkr.get(ha_norm)
                superseded = False
                for idx_b, rb in enumerate(t_rows):
                    if idx_a == idx_b:
                        continue
                    hb_norm = norm_name(rb["h"])
                    # Case 1: exact same normalized holder expression -> keep curated (non-from_own) or later row
                    if norm_name(ra["h"]) == hb_norm:
                        if (ra["from_own"] and not rb["from_own"]) or (ra["from_own"] == rb["from_own"] and idx_a < idx_b):
                            superseded = True
                            break
                    # Case 2: rb has parenthesized breakdown and mentions ra's holder name or ticker
                    if "(" in rb["h"] and "(" not in ra["h"] and ha_norm:
                        if ha_norm in hb_norm or (ha_alias_tkr and re.search(rf"\b{re.escape(ha_alias_tkr)}\b", rb["h"].upper())):
                            superseded = True
                            break
                if not superseded:
                    kept.append(ra)
            cleaned_rows.extend(kept)

        member_tickers = {r["t"] for r in cleaned_rows}

        # Step B: Detect implicit single-holder chained rows to member issuers if par wasn't set
        for r in cleaned_rows:
            if r["par"]:
                continue
            if "angka sheet dipertahankan" in r["note"].lower():
                continue
            clean_h = r["h"].split(";")[0].strip()
            segs = split_top_level_segments(clean_h)
            if len(segs) == 1 and "(" not in clean_h and "->" not in clean_h:
                cand_par = resolve_holder_to_ticker(clean_h, issuer_name_to_tkr, member_tickers)
                if cand_par and cand_par != r["t"]:
                    # Find direct KSEI pct of clean_h in r["t"]
                    hn = norm_name(clean_h)
                    matched_k = None
                    for inv_n, _, e_pct, _ in ksei_by_ticker.get(r["t"], []):
                        if inv_n == hn or (len(hn) >= 6 and (hn in inv_n or inv_n in hn)):
                            matched_k = (matched_k or 0.0) + e_pct
                    if matched_k and matched_k > 0:
                        r["par"] = cand_par
                        r["k"] = round(matched_k, 4)

        # Step C: Iteratively update chained rows (par in member_tickers & k present) to convergence
        for _ in range(6):
            eff_by_tkr = defaultdict(float)
            for r in cleaned_rows:
                eff_by_tkr[r["t"]] = min(100.0, eff_by_tkr[r["t"]] + r["p"])
            changed = False
            for r in cleaned_rows:
                par = r["par"]
                k = r["k"]
                # Only recompute dynamically if r doesn't already hardcode a curated formula string with '×'
                # OR if k is explicitly provided in col K
                if par and par in member_tickers and k is not None and k > 0:
                    new_p = round((k * eff_by_tkr[par]) / 100.0, 4)
                    if new_p > 0 and abs(new_p - r["p"]) > 1e-4:
                        # Respect explicit manual override in rows without Baris Ownership if already accurate
                        if r["from_own"] or abs(new_p - r["p"]) < 15.0:
                            r["p"] = new_p
                            changed = True
            if not changed:
                break

        eff_by_tkr = defaultdict(float)
        for r in cleaned_rows:
            eff_by_tkr[r["t"]] = min(100.0, eff_by_tkr[r["t"]] + r["p"])

        # Step D: Compute direct non-double-counted stake (ld) & viaTag per PRD Section 3
        final_rows = []
        for r in cleaned_rows:
            tkr = r["t"]
            p = round(r["p"], 4)
            par = r["par"]
            clean_h = r["h"].split(";")[0].strip()
            segs = split_top_level_segments(clean_h)

            def detect_seg_member(seg: str) -> str | None:
                head = re.sub(r"\([^()]*\)", " ", seg).strip()
                # 1. 'melalui <TICKER>'
                m_via = re.search(r"\bmelalui\s+([A-Z]{4})\b", seg)
                if m_via and m_via.group(1) in member_tickers and m_via.group(1) != tkr:
                    return m_via.group(1)
                # 2. Head starts with ticker or member issuer name / AVENIR_ANAK
                tok0 = head.split()[0].upper() if head.split() else ""
                if tok0 in member_tickers and tok0 != tkr:
                    return tok0
                cand = resolve_holder_to_ticker(head, issuer_name_to_tkr, member_tickers)
                if cand and cand != tkr:
                    return cand
                # 3. Multiplication factor matches group effective stake in a member issuer
                if "×" in seg or "x" in seg.lower():
                    nums = extract_paren_numbers(seg)
                    if len(nums) >= 2:
                        for m_tkr in member_tickers:
                            if m_tkr == tkr:
                                continue
                            m_eff = eff_by_tkr.get(m_tkr, 0.0)
                            if m_eff >= 1.0 and any(abs(n - m_eff) <= 0.15 for n in nums):
                                return m_tkr
                return None

            ld = p
            via_tag = ""
            if par and par in member_tickers and par != tkr:
                ld = 0.0
                via_tag = f"tercermin di {par}"
            elif len(segs) <= 1:
                seg_m = detect_seg_member(segs[0]) if segs else None
                if seg_m:
                    ld = 0.0
                    par = seg_m
                    via_tag = f"tercermin di {seg_m}"
                else:
                    ld = p
            else:
                direct_sum = 0.0
                has_any_paren = False
                dropped_members = []
                for seg in segs:
                    seg_m = detect_seg_member(seg)
                    if seg_m:
                        if seg_m not in dropped_members:
                            dropped_members.append(seg_m)
                        continue
                    nums = extract_paren_numbers(seg)
                    if nums:
                        has_any_paren = True
                        # If segment itself is multi-factor non-member (e.g. 55.74% x 99.95% x 40.35%), multiply factors
                        if ("×" in seg or re.search(r"\d\s*x\s*\d", seg, re.I)) and len(nums) >= 2:
                            prod = 100.0
                            for n in nums:
                                prod *= n / 100.0
                            direct_sum += prod
                        else:
                            direct_sum += nums[0]
                if dropped_members and not has_any_paren:
                    ld = 0.0
                    par = dropped_members[0]
                    via_tag = f"tercermin di {par}"
                elif has_any_paren:
                    ld = round(min(p, direct_sum), 4)
                    if dropped_members:
                        par = par or dropped_members[0]
                        via_tag = f"sebagian lewat {', '.join(dropped_members)}"
                    elif ld < p - 0.05:
                        via_tag = "sebagian lewat induk"
                else:
                    ld = p

            final_rows.append({
                "t": tkr,
                "h": r["h"],
                "p": round(p, 4),
                "ld": round(ld, 4),
                "s": r["s"] or "",
                "par": par,
                "k": r["k"],
                "viaTag": via_tag,
            })

        # Compute issuer-level roles (Terkendali / Signifikan / Minoritas) for synchronization with ownership_data
        by_issuer = OrderedDict()
        for fr in final_rows:
            t = fr["t"]
            if t not in by_issuer:
                by_issuer[t] = {
                    "t": t,
                    "p": 0.0,
                    "ld": 0.0,
                    "holders": [],
                    "statuses": [],
                    "pars": [],
                    "viaTags": [],
                }
            by_issuer[t]["p"] = min(100.0, round(by_issuer[t]["p"] + fr["p"], 4))
            by_issuer[t]["ld"] = min(by_issuer[t]["p"], round(by_issuer[t]["ld"] + fr["ld"], 4))
            if fr["h"]:
                by_issuer[t]["holders"].append(fr["h"])
            if fr["s"]:
                by_issuer[t]["statuses"].append(fr["s"])
            if fr["par"] and fr["par"] not in by_issuer[t]["pars"]:
                by_issuer[t]["pars"].append(fr["par"])
            if fr["viaTag"] and fr["viaTag"] not in by_issuer[t]["viaTags"]:
                by_issuer[t]["viaTags"].append(fr["viaTag"])

        for t, info in by_issuer.items():
            top1_info = top1_by_ticker.get(t)
            top1_norm = top1_info[0] if top1_info else ""
            top1_as_tkr = issuer_name_to_tkr.get(top1_norm) or AVENIR_ANAK.get(top1_norm)
            is_top1 = any(holder_matches_ksei_top1(h, top1_norm) for h in info["holders"])
            if not is_top1 and top1_as_tkr and top1_as_tkr in member_tickers:
                is_top1 = True
            # Classify role using full group effective stake p & KSEI top-1 check
            p_check = info["p"]
            if "Pengendali" in info["statuses"]:
                jenis = "Terkendali"
            elif p_check >= 50.0 or (p_check >= 20.0 and is_top1):
                jenis = "Terkendali"
            elif p_check >= 20.0:
                jenis = "Signifikan"
            else:
                jenis = "Minoritas"
            info["jenis"] = jenis
            info["top1Holder"] = f"{top1_info[2]} ({top1_info[1]:.2f}%)" if top1_info else ""

        groups_out.append({
            "label": g_label,
            "rows": final_rows,
            "issuers": list(by_issuer.values()),
        })

    # Sort groups alphabetically by label for deterministic JSON
    groups_out.sort(key=lambda x: x["label"].lower())

    out_payload = {
        "updatedAt": datetime.datetime.now().strftime("%Y-%m-%d %H:%M:%S"),
        "sourceFile": os.path.basename(xlsx_path),
        "groupCount": len(groups_out),
        "rowCount": sum(len(g["rows"]) for g in groups_out),
        "anak": AVENIR_ANAK,
        "groups": groups_out,
    }

    os.makedirs(data_dir, exist_ok=True)
    konglo_json_path = os.path.join(data_dir, "avenir_konglo.json")
    tmp_path = konglo_json_path + f".tmp.{os.getpid()}"
    with open(tmp_path, "w", encoding="utf-8") as f:
        json.dump(out_payload, f, ensure_ascii=False, separators=(",", ":"))
    os.chmod(tmp_path, 0o664)
    os.replace(tmp_path, konglo_json_path)

    # Also update active ownership_data_*.json groups & entityGroup so existing components/autocomplete stay 100% synced
    if core_files and core_data:
        old_groups = core_data.get("groups") or {}
        # Match old metadata (ubo, kategori, catatanUbo, sumberUbo) if group name overlaps
        old_meta_by_norm = {}
        for ok, ov in old_groups.items():
            if isinstance(ov, dict):
                old_meta_by_norm[norm_name(ov.get("label") or ok)] = ov
                # Also index by first token (e.g. 'Triputra', 'Saratoga', 'Djarum')
                first_tok = norm_name((ov.get("label") or ok).split("–")[0].split("/")[0])
                if len(first_tok) >= 4 and first_tok not in old_meta_by_norm:
                    old_meta_by_norm[first_tok] = ov

        new_groups_dict = OrderedDict()
        best_group_for_ticker = {}

        for g in groups_out:
            lbl = g["label"]
            n_lbl = norm_name(lbl)
            short_k = norm_name(lbl.split("–")[0].split("-")[0].split("/")[0])
            meta = old_meta_by_norm.get(n_lbl) or old_meta_by_norm.get(short_k) or {}

            # Extract UBO hint if label has '– <Name>' or '/ <Name>'
            ubo_default = meta.get("ubo") or ""
            if not ubo_default and "–" in lbl:
                ubo_default = lbl.split("–", 1)[1].strip()
            elif not ubo_default and "/" in lbl:
                ubo_default = lbl.split("/", 1)[1].strip()

            issuers_arr = []
            claims_arr = []
            for iss in g["issuers"]:
                t = iss["t"]
                ent = entities.get(f"E:{t}") or {}
                iss_name = ent.get("companyName") or ent.get("name") or ent.get("label") or t
                issuers_arr.append({
                    "ticker": t,
                    "issuer": iss_name,
                    "controllerPct": iss["ld"] if iss["ld"] > 0 else iss["p"],
                    "effectivePct": iss["p"],
                    "directPct": iss["ld"],
                    "jenis": iss["jenis"],
                    "via": " + ".join(iss["holders"]),
                    "viaTag": ", ".join(iss["viaTags"]),
                    "top": iss["top1Holder"],
                })
                if t not in best_group_for_ticker or iss["p"] > best_group_for_ticker[t][1]:
                    best_group_for_ticker[t] = (lbl, iss["p"])

            for r in g["rows"]:
                claims_arr.append({
                    "ticker": r["t"],
                    "holder": r["h"],
                    "legalHolder": r["h"],
                    "pct": r["p"],
                    "directPct": r["ld"],
                    "par": r["par"],
                    "viaTag": r["viaTag"],
                    "controlling": r["p"] >= 20.0,
                })

            new_groups_dict[lbl] = {
                "id": lbl,
                "label": lbl,
                "ubo": ubo_default or lbl,
                "tier": meta.get("tier") or ("A" if ubo_default else "B"),
                "statusUbo": meta.get("statusUbo") or "Master Konglomerasi",
                "jenisUbo": meta.get("jenisUbo") or "Konglomerasi / Pengendali",
                "jangkar": issuers_arr[0]["ticker"] if issuers_arr else "",
                "kategori": meta.get("kategori") or "",
                "prioritas": meta.get("prioritas") or "Tinggi",
                "catatanUbo": meta.get("catatanUbo") or "",
                "sumberUbo": meta.get("sumberUbo") or "",
                "issuers": issuers_arr,
                "holdings": claims_arr,
                "claims": claims_arr,
            }

        core_data["groups"] = new_groups_dict
        ent_grp = core_data.get("entityGroup") or {}
        for tkr, (g_lbl, _) in best_group_for_ticker.items():
            ent_grp[f"E:{tkr}"] = g_lbl
        core_data["entityGroup"] = ent_grp

        core_target = core_files[0]
        core_tmp = core_target + f".tmp.{os.getpid()}"
        with open(core_tmp, "w", encoding="utf-8") as f:
            json.dump(core_data, f, ensure_ascii=False, separators=(",", ":"))
        os.chmod(core_tmp, 0o664)
        os.replace(core_tmp, core_target)

    return {
        "status": "success",
        "kongloPath": konglo_json_path,
        "groupCount": out_payload["groupCount"],
        "rowCount": out_payload["rowCount"],
        "updatedCoreFile": core_files[0] if core_files else None,
    }


def main():
    parser = argparse.ArgumentParser(description="Build avenir_konglo.json from Master Konglomerasi.xlsx")
    parser.add_argument("xlsx_path", nargs="?", default="storage/app/private/ownership_excel/Master_Konglomerasi.xlsx")
    parser.add_argument("--data-dir", default="storage/app/public/ownership_data")
    args = parser.parse_args()

    try:
        res = build_konglo(args.xlsx_path, args.data_dir)
        print(json.dumps(res, ensure_ascii=False))
    except Exception as exc:
        print(json.dumps({"status": "error", "message": str(exc)}, ensure_ascii=False))
        sys.exit(1)


if __name__ == "__main__":
    main()
