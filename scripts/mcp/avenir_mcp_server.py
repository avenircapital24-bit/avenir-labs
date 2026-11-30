#!/usr/bin/env python3
"""
Avenir Terminal MCP Server (Model Context Protocol)
===================================================
Menyediakan integrasi langsung antara Claude AI (Desktop & Remote Connector) dengan Database Avenir (MySQL).

Fitur Sesuai Spesifikasi Klien:
1. `calculate_sector_index`: Indeks Sektoral IDX-IC resmi (Capped Free-Float 9% Market Cap Weighted).
2. `get_sector_pe_distribution`: Distribusi P/E Sub-Industri (contoh: AADI di Coal Production), median industri, status emiten berlaba vs rugi.
3. `calculate_sector_pe_ratio`: P/E Sektor & Sub-Industri harian agregat (metode ff_laba, listed_laba, median).
4. `get_stock_eod`: Data harga penutupan, prev, volume, listed shares, dan free-float shares.
5. `query_financials`: Data laporan keuangan & rasio fundamental emiten.
6. `update_terminal_sector_data`: Rebuild dataset terminal Avenir.
7. `run_safe_select_query`: Query read-only database Avenir.
"""

import sys
import os
import re
import json
import math
import datetime
import collections
import statistics as st
import tempfile
import shutil
from pathlib import Path
from typing import Optional, List, Dict, Any

try:
    import openpyxl
except ImportError:
    openpyxl = None

# Load environment variables dari root .env Laravel jika ada
try:
    from dotenv import load_dotenv
    root_env = Path(__file__).resolve().parent.parent.parent / '.env'
    if root_env.exists():
        load_dotenv(dotenv_path=root_env)
    else:
        load_dotenv()
except ImportError:
    pass

try:
    import pymysql
except ImportError:
    pymysql = None

SEKTOR_MAP = {
    "A": "Energi",
    "B": "Barang Baku",
    "C": "Perindustrian",
    "D": "Konsumen Primer",
    "E": "Konsumen Nonprimer",
    "F": "Kesehatan",
    "G": "Keuangan",
    "H": "Properti & Real Estat",
    "I": "Teknologi",
    "J": "Infrastruktur",
    "K": "Transportasi & Logistik",
    "*": "Seluruh Pasar / IHSG"
}

CAP_DEFAULT = 0.09

def get_db_connection():
    """Membuka koneksi ke MySQL Database Avenir."""
    if not pymysql:
        raise RuntimeError("Library 'pymysql' belum terinstall.")
    
    host = os.getenv("DB_HOST", "127.0.0.1")
    port = int(os.getenv("DB_PORT", "3306"))
    user = os.getenv("DB_USERNAME", "root")
    password = os.getenv("DB_PASSWORD", "")
    database = os.getenv("DB_DATABASE", "db_avenir_live")
    
    return pymysql.connect(
        host=host,
        port=port,
        user=user,
        password=password,
        database=database,
        cursorclass=pymysql.cursors.DictCursor,
        charset='utf8mb4'
    )

def is_eval_month(year: int, month: int) -> bool:
    if (year, month) >= (2024, 5):
        return month in (2, 5, 8, 11)
    return month in (2, 8)

def calculate_adj_shares(constituents: List[Dict[str, Any]], price_map: Dict[str, float], cap: float = CAP_DEFAULT) -> Dict[str, int]:
    mc = {}
    for item in constituents:
        code = item["kode"]
        ff = float(item.get("ff") or item.get("weight_for_index") or item.get("listed_shares") or 1)
        p = price_map.get(code, 0.0)
        if p > 0 and ff > 0:
            mc[code] = p * ff

    if not mc or sum(mc.values()) <= 0:
        return {item["kode"]: int(item.get("ff") or 1) for item in constituents}

    tercap = set()
    for _ in range(200):
        total = sum(mc.values())
        if total <= 0:
            break
        violators = [k for k, v in mc.items() if k not in tercap and (v / total) > cap + 1e-12]
        if not violators:
            break
        tercap.update(violators)
        n = len(tercap)
        if 1 - n * cap <= 0:
            break
        for _ in range(100):
            free_mc = sum(mc[k] for k in mc if k not in tercap)
            if free_mc <= 0:
                break
            target = (cap / (1 - n * cap)) * free_mc
            shift = max(abs(mc[k] - target) for k in tercap)
            for k in tercap:
                mc[k] = target
            if shift < 1e-9:
                break

    return {k: max(1, round(mc[k] / price_map[k])) for k in mc}


# FastMCP Server Setup
try:
    # pyrefly: ignore [missing-import]
    from mcp.server.fastmcp import FastMCP
    mcp = FastMCP("Avenir Terminal MCP Server")
except Exception:
    mcp = None


def tool_list_sectors() -> str:
    """Menampilkan daftar kode sektor IDX-IC dan namanya."""
    data = [{"kode": k, "nama": v} for k, v in SEKTOR_MAP.items()]
    return json.dumps({"status": "success", "sectors": data}, indent=2)

def tool_get_sector_pe_distribution(ticker: str = "AADI", level: str = "sub", date: Optional[str] = None) -> str:
    """Menganalisis sebaran distribusi P/E emiten dalam satu sub-industri (contoh: AADI di Coal Production),
    median industri P/E emiten berlaba, perbandingan kapitalisasi pasar, dan daftar emiten merugi.
    """
    try:
        conn = get_db_connection()
        with conn.cursor() as cursor:
            if not date:
                cursor.execute("SELECT MAX(date) as latest_date FROM stock_prices")
                r = cursor.fetchone()
                date = str(r["latest_date"]) if r and r["latest_date"] else datetime.date.today().isoformat()

            # Cari emiten fokus
            cursor.execute("SELECT code, name, sector, sub_industry FROM master_stocks WHERE code = %s", [ticker.upper()])
            focus = cursor.fetchone()
            if not focus:
                conn.close()
                return json.dumps({"status": "error", "message": f"Emiten {ticker} tidak ditemukan di master stock."})

            sub_ind = focus.get("sub_industry") or focus.get("sector")
            sec_name = focus.get("sector")

            query = """
                SELECT ms.code as kode, ms.name as company_name, ms.sector, ms.sub_industry,
                       sp.close, COALESCE(sp.listed_shares, 1) as listed_shares,
                       ef.eps, ef.year, ef.period, ef.quarter
                FROM master_stocks ms
                LEFT JOIN stock_prices sp ON sp.kode = ms.code AND sp.date = %s
                LEFT JOIN emiten_financials ef ON ef.kode = ms.code AND ef.id = (
                    SELECT id FROM emiten_financials WHERE kode = ms.code ORDER BY `year` DESC, `period` DESC LIMIT 1
                )
                WHERE """ + ("ms.sector = %s" if level == "sektor" else "ms.sub_industry = %s")

            target_group = sec_name if level == "sektor" else sub_ind
            cursor.execute(query, [date, target_group])
            rows = cursor.fetchall()
        conn.close()

        semua, berlaba, rugi = [], [], []
        for r in rows:
            close = float(r["close"] or 0)
            eps = float(r["eps"] or 0)
            listed = float(r["listed_shares"] or 1)
            mc_triliun = (close * listed) / 1e12

            q_str = str(r.get("quarter") or r.get("period") or "").upper()
            ann_factor = 1.0
            if "Q1" in q_str or "TW1" in q_str or q_str == "I":
                ann_factor = 4.0
            elif "Q2" in q_str or "TW2" in q_str or q_str == "II":
                ann_factor = 2.0
            elif "Q3" in q_str or "TW3" in q_str or q_str == "III":
                ann_factor = 4.0 / 3.0
            eps_ann = eps * ann_factor

            if close > 0 and eps_ann > 0:
                pe = close / eps_ann
                item = {
                    "kode": r["kode"],
                    "nama": r["company_name"],
                    "harga": close,
                    "eps": round(eps_ann, 2),
                    "pe": round(pe, 2),
                    "market_cap_triliun": round(mc_triliun, 2),
                    "status": "Berlaba"
                }
                berlaba.append(item)
                semua.append(item)
            else:
                item = {
                    "kode": r["kode"],
                    "nama": r["company_name"],
                    "harga": close,
                    "eps": eps,
                    "pe": None,
                    "market_cap_triliun": round(mc_triliun, 2),
                    "status": "Merugi / EPS Kosong"
                }
                rugi.append(item)
                semua.append(item)

        berlaba.sort(key=lambda x: x["pe"])
        pe_list = [b["pe"] for b in berlaba]
        med = round(st.median(pe_list), 2) if pe_list else None

        pe_fokus = None
        peringkat = None
        for idx, b in enumerate(berlaba):
            if b["kode"] == ticker.upper():
                pe_fokus = b["pe"]
                peringkat = idx + 1
                break

        return json.dumps({
            "status": "success",
            "emiten_fokus": ticker.upper(),
            "grup": f"Sektor {sec_name}" if level == "sektor" else f"Sub-Industri {sub_ind}",
            "tanggal": date,
            "pe_fokus": pe_fokus,
            "median_industri": med,
            "peringkat_termurah": f"{peringkat} dari {len(berlaba)} emiten berlaba" if peringkat else "Merugi / Tidak ada PE positif",
            "total_emiten": len(semua),
            "jumlah_berlaba": len(berlaba),
            "jumlah_merugi": len(rugi),
            "emiten_berlaba": berlaba,
            "emiten_merugi": rugi
        }, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "message": str(e)})

def tool_calculate_sector_pe_ratio(sector_code: str = "*", metode: str = "ff_laba", date: Optional[str] = None) -> str:
    """Menghitung rasio P/E Sektor dan Sub-Industri harian secara agregat: Sigma(Harga * Saham) / Sigma(EPS * Saham).
    Metode:
    - 'ff_laba': Bobot Free Float, emiten rugi dibuang.
    - 'listed_laba': Bobot Listed Shares, emiten rugi dibuang.
    - 'median': Median P/E emiten berlaba.
    """
    try:
        conn = get_db_connection()
        with conn.cursor() as cursor:
            if not date:
                cursor.execute("SELECT MAX(date) as latest_date FROM stock_prices")
                r = cursor.fetchone()
                date = str(r["latest_date"]) if r and r["latest_date"] else datetime.date.today().isoformat()

            query = """
                SELECT sp.kode, sp.close,
                       COALESCE(sp.weight_for_index, sp.listed_shares, 1) as ff,
                       COALESCE(sp.listed_shares, 1) as listed,
                       COALESCE(ef.eps, 0) as eps, ef.period, ef.quarter
                FROM stock_prices sp
                LEFT JOIN master_stocks ms ON ms.code = sp.kode
                LEFT JOIN emiten_financials ef ON ef.kode = sp.kode AND ef.id = (
                    SELECT id FROM emiten_financials WHERE kode = sp.kode ORDER BY `year` DESC, `period` DESC LIMIT 1
                )
                WHERE sp.date = %s AND sp.close > 0
            """
            params = [date]
            if sector_code != "*":
                query += " AND (sp.sector_code = %s OR ms.sector LIKE %s)"
                params.append(sector_code.upper())
                params.append(f"%{SEKTOR_MAP.get(sector_code, '')}%")

            cursor.execute(query, params)
            rows = cursor.fetchall()
        conn.close()

        total_kap, total_laba, pe_ratios = 0.0, 0.0, []
        for r in rows:
            close = float(r["close"])
            eps = float(r["eps"])
            shares = float(r["ff"]) if metode == "ff_laba" else float(r["listed"])
            if eps <= 0 or shares <= 0:
                continue

            q_str = str(r.get("quarter") or r.get("period") or "").upper()
            ann_factor = 1.0
            if "Q1" in q_str or "TW1" in q_str or q_str == "I":
                ann_factor = 4.0
            elif "Q2" in q_str or "TW2" in q_str or q_str == "II":
                ann_factor = 2.0
            elif "Q3" in q_str or "TW3" in q_str or q_str == "III":
                ann_factor = 4.0 / 3.0
            eps_ann = eps * ann_factor

            total_kap += (close * shares)
            total_laba += (eps_ann * shares)
            pe_ratios.append(close / eps_ann)

        if metode == "median":
            pe_sektor = round(st.median(pe_ratios), 2) if pe_ratios else None
        else:
            pe_sektor = round(total_kap / total_laba, 2) if total_laba > 0 else None

        return json.dumps({
            "status": "success",
            "sektor": SEKTOR_MAP.get(sector_code, sector_code),
            "tanggal": date,
            "metode": metode,
            "pe_sektor": pe_sektor,
            "total_kapitalisasi_miliar": round(total_kap / 1e9, 2),
            "total_laba_miliar": round(total_laba / 1e9, 2),
            "jumlah_emiten_dihitung": len(pe_ratios),
            "total_emiten_tercatat": len(rows)
        }, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "message": str(e)})

def tool_calculate_sector_index(start_date: str, end_date: str, sector_code: str = "*", base_value: float = 100.0, cap: float = CAP_DEFAULT) -> str:
    """Menghitung Indeks Sektoral IDX-IC resmi (Capped Free-Float Market Cap 9% Weighted) dari rentang tanggal."""
    try:
        conn = get_db_connection()
        with conn.cursor() as cursor:
            query = """
                SELECT sp.date, sp.kode, sp.close, sp.last_price as prev,
                       COALESCE(sp.weight_for_index, sp.listed_shares) as ff,
                       COALESCE(sp.sector_code, '') as sector_code,
                       ms.sector
                FROM stock_prices sp
                LEFT JOIN master_stocks ms ON ms.code = sp.kode
                WHERE sp.date BETWEEN %s AND %s AND sp.close > 0 AND sp.last_price > 0
                ORDER BY sp.date ASC, sp.kode ASC
            """
            cursor.execute(query, (start_date, end_date))
            all_rows = cursor.fetchall()
        conn.close()

        if not all_rows:
            return json.dumps({"status": "error", "message": f"Tidak ada data antara {start_date} dan {end_date}"})

        days_map = collections.defaultdict(list)
        for r in all_rows:
            tgl = str(r["date"])
            days_map[tgl].append({
                "kode": r["kode"],
                "sektor": r["sector_code"] or "X",
                "tutup": float(r["close"]),
                "lalu": float(r["prev"]),
                "ff": float(r["ff"] or 1)
            })

        sorted_days = sorted(days_map.keys())
        adj = None
        current_period = None
        yesterday_stocks = set()
        index_series = []
        current_index_level = base_value

        for tgl_str in sorted_days:
            tgl = datetime.date.fromisoformat(tgl_str)
            cons = days_map[tgl_str]
            harga_lalu = {k["kode"]: k["lalu"] for k in cons}

            needs_eval = (adj is None or (is_eval_month(tgl.year, tgl.month) and (tgl.year, tgl.month) != current_period))
            if needs_eval:
                adj = calculate_adj_shares(cons, harga_lalu, cap)
                current_period = (tgl.year, tgl.month)

            eligible = [k for k in cons if k["kode"] in yesterday_stocks] if yesterday_stocks else cons
            eligible_sec = [k for k in eligible if k["sektor"] == sector_code.upper()] if sector_code != "*" else eligible

            if eligible_sec:
                sum_kini = sum(adj.get(x["kode"], x["ff"]) * x["tutup"] for x in eligible_sec)
                sum_lalu = sum(adj.get(x["kode"], x["ff"]) * x["lalu"] for x in eligible_sec)
                r_daily = (sum_kini / sum_lalu - 1.0) if sum_lalu > 0 else 0.0
            else:
                r_daily = 0.0

            current_index_level *= (1.0 + r_daily)
            index_series.append({
                "tanggal": tgl_str,
                "jumlah_emiten": len(eligible_sec),
                "return_harian_pct": round(r_daily * 100, 4),
                "nilai_indeks": round(current_index_level, 4)
            })
            yesterday_stocks = {k["kode"] for k in cons}

        return json.dumps({
            "status": "success",
            "sektor": SEKTOR_MAP.get(sector_code, sector_code),
            "start_date": start_date,
            "end_date": end_date,
            "total_hari_bursa": len(index_series),
            "nilai_akhir": index_series[-1]["nilai_indeks"] if index_series else base_value,
            "total_return_pct": round(((index_series[-1]["nilai_indeks"] / base_value) - 1) * 100, 2) if index_series else 0.0,
            "seri_indeks": index_series
        }, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "message": str(e)})

def tool_get_stock_eod(date: Optional[str] = None, ticker: Optional[str] = None, sector_code: Optional[str] = None, limit: int = 50) -> str:
    try:
        conn = get_db_connection()
        with conn.cursor() as cursor:
            if not date:
                cursor.execute("SELECT MAX(date) as latest_date FROM stock_prices")
                row = cursor.fetchone()
                date = str(row["latest_date"]) if row and row["latest_date"] else datetime.date.today().isoformat()

            query = """
                SELECT sp.date, sp.kode, sp.close, sp.last_price as prev, sp.open, sp.high, sp.low,
                       sp.volume, sp.value, sp.listed_shares, sp.weight_for_index, sp.sector_code,
                       ms.name as company_name, ms.sector, ms.sub_industry
                FROM stock_prices sp
                LEFT JOIN master_stocks ms ON ms.code = sp.kode
                WHERE sp.date = %s
            """
            params = [date]
            if ticker:
                query += " AND sp.kode = %s"
                params.append(ticker.upper())
            if sector_code and sector_code != "*":
                query += " AND (sp.sector_code = %s OR ms.sector LIKE %s)"
                params.append(sector_code.upper())
                params.append(f"%{SEKTOR_MAP.get(sector_code, '')}%")

            query += " ORDER BY sp.value DESC LIMIT %s"
            params.append(limit)
            cursor.execute(query, params)
            rows = cursor.fetchall()
        conn.close()

        return json.dumps({
            "status": "success",
            "date": date,
            "count": len(rows),
            "data": rows
        }, default=str, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "message": str(e)})

def tool_calculate_stock_pe_valuation(ticker: str = "PGEO", period: str = "3y") -> str:
    """Menghitung valuasi historis P/E emiten dengan metodologi Avenir:
    - Point-in-time filing lag OJK (Q1 +30d, Q2 +60d, Q3 +30d, FY +90d)
    - Filter P/E > 0 (menyingkirkan periode rugi & data tidak valid)
    - 10% Trimmed mean & deviasi standar terkoreksi (sigma_trim / 0.70)
    - Persentil midpoint: (count(< x) + 0.5 * count(= x)) / N * 100
    - Kisaran wajar (mean +- 1 sigma) dan status valuasi
    """
    try:
        conn = get_db_connection()
        with conn.cursor() as cursor:
            # Ambil profil master
            cursor.execute("SELECT code, name, sector, sub_industry, eps FROM master_stocks WHERE code = %s", [ticker.upper()])
            stock = cursor.fetchone()
            if not stock:
                conn.close()
                return json.dumps({"status": "error", "message": f"Emiten {ticker} tidak ditemukan."})

            # Ambil listed shares terbaru dari stock_prices
            cursor.execute("SELECT listed_shares FROM stock_prices WHERE kode = %s AND listed_shares > 0 ORDER BY `date` DESC LIMIT 1", [ticker.upper()])
            sp_row = cursor.fetchone()
            default_shares = float(sp_row["listed_shares"]) if sp_row and sp_row["listed_shares"] else None

            # Ambil seluruh laporan keuangan
            cursor.execute("""
                SELECT `year`, `period`, net_profit, net_profit_parent, eps, shares_outstanding
                FROM emiten_financials
                WHERE kode = %s
                ORDER BY `year` ASC, `period` ASC
            """, [ticker.upper()])
            fin_rows = cursor.fetchall()

            # Ambil data harga harian EOD
            cursor.execute("""
                SELECT `date`, `close`
                FROM stock_prices
                WHERE kode = %s
                ORDER BY `date` ASC
            """, [ticker.upper()])
            price_rows = cursor.fetchall()

        conn.close()

        if not price_rows or not fin_rows:
            return json.dumps({"status": "error", "message": f"Data harga atau laporan keuangan {ticker} belum lengkap."})

        # Susun laporan keuangan per tahun dan kuartal
        def get_q_num(p_str):
            p = str(p_str).upper()
            if "Q1" in p or "-03-" in p: return 1
            if "Q2" in p or "-06-" in p: return 2
            if "Q3" in p or "-09-" in p: return 3
            if "Q4" in p or "-12-" in p or "FY" in p: return 4
            return 1

        # Point-in-time filing release date
        def get_filing_date(yr, q):
            if q == 1: return f"{yr}-04-30"
            if q == 2: return f"{yr}-08-31"
            if q == 3: return f"{yr}-10-31"
            if q == 4: return f"{yr + 1}-03-31"
            return f"{yr}-04-30"

        # Simpan laporan kuartalan kumulatif YTD
        q_by_year = {}
        for r in fin_rows:
            y = int(r["year"])
            q = get_q_num(r["period"])
            q_by_year.setdefault(y, {})[q] = r

        # Bangun deret EPS TTM per kuartal
        filings = []
        for r in fin_rows:
            y = int(r["year"])
            q = get_q_num(r["period"])
            sh = float(r.get("shares_outstanding") or default_shares or 1)
            if sh < 1e6: sh *= 1e9

            # 1. Formula Gap-Resilient: TTM(y, q) = FY(y-1) + YTD(y, q) - YTD(y-1, q)
            po_curr = r.get("net_profit_parent") or r.get("net_profit")
            po_prev = q_by_year.get(y - 1, {}).get(q, {}).get("net_profit_parent") or q_by_year.get(y - 1, {}).get(q, {}).get("net_profit")
            po_fy_prev = q_by_year.get(y - 1, {}).get(4, {}).get("net_profit_parent") or q_by_year.get(y - 1, {}).get(4, {}).get("net_profit")

            ttm_po = None
            if po_curr is not None and po_prev is not None and po_fy_prev is not None:
                ttm_po = float(po_fy_prev) + float(po_curr) - float(po_prev)
            elif q == 4 and po_curr is not None:
                ttm_po = float(po_curr)
            
            eps_val = None
            if ttm_po is not None and sh > 0:
                if abs(ttm_po) >= 1e11:
                    eps_val = round(ttm_po / sh, 2)
                else:
                    eps_val = round((ttm_po * 1e9) / sh, 2)
            elif r.get("eps") and float(r["eps"]) > 0:
                eps_val = float(r["eps"])

            if eps_val is not None:
                f_date = get_filing_date(y, q)
                filings.append({"date": f_date, "eps": eps_val, "period": f"{y} Q{q}"})

        filings.sort(key=lambda x: x["date"])

        # Pasangkan EPS TTM ke harga harian EOD secara point-in-time apa adanya
        daily_pe = []
        for p in price_rows:
            d_str = str(p["date"])
            close_px = float(p["close"] or 0)
            if close_px <= 0:
                continue

            active_eps = None
            for f in reversed(filings):
                if f["date"] <= d_str:
                    active_eps = f["eps"]
                    break

            if active_eps is not None:
                if active_eps > 0:
                    pe_val = round(close_px / active_eps, 2)
                    daily_pe.append({"date": d_str, "close": close_px, "eps_ttm": active_eps, "pe": pe_val, "is_loss": False})
                else:
                    daily_pe.append({"date": d_str, "close": close_px, "eps_ttm": active_eps, "pe": None, "is_loss": True})

        if not daily_pe:
            return json.dumps({"status": "error", "message": "Tidak ada data P/E harian yang valid."})

        # Filter Jendela Periode (1y, 3y, 5y, all)
        last_date = datetime.date.fromisoformat(daily_pe[-1]["date"])
        yrs_map = {"1y": 1, "3y": 3, "5y": 5}
        if period in yrs_map:
            limit_d = last_date - datetime.timedelta(days=yrs_map[period] * 365)
            filtered_series = [x for x in daily_pe if datetime.date.fromisoformat(x["date"]) >= limit_d]
        else:
            filtered_series = daily_pe

        valid_pes = [x["pe"] for x in filtered_series if x["pe"] is not None and x["pe"] > 0]
        cur_item = daily_pe[-1]
        cur_pe = cur_item["pe"]
        is_cur_loss = cur_item.get("is_loss", False) or (cur_pe is None) or (cur_pe <= 0)

        if not valid_pes and not is_cur_loss:
            return json.dumps({"status": "error", "message": "Deret P/E valid tidak mencukupi untuk analisis statistik."})

        # Data disajikan murni apa adanya tanpa normalisasi
        sorted_pes = sorted(valid_pes) if valid_pes else []

        # 10% Trimming di kedua sisi
        drop = math.floor(len(sorted_pes) * 0.10) if len(sorted_pes) >= 10 else 0
        trimmed = sorted_pes[drop:len(sorted_pes) - drop] if drop > 0 else sorted_pes

        mean_val = round(sum(trimmed) / len(trimmed), 2) if trimmed else None
        variance = sum((x - mean_val) ** 2 for x in trimmed) / (len(trimmed) - 1) if len(trimmed) > 1 else 0
        sd_trim = math.sqrt(variance)
        sd_val = round(sd_trim / 0.70, 2) if trimmed else None

        # Persentil midpoint
        if cur_pe is not None and valid_pes:
            count_less = sum(1 for x in valid_pes if x < cur_pe)
            count_equal = sum(1 for x in valid_pes if x == cur_pe)
            pctl_val = round(((count_less + 0.5 * count_equal) / len(valid_pes)) * 100, 1)
        else:
            pctl_val = None

        # Penentuan Status Valuasi apa adanya
        if is_cur_loss:
            status = "Rugi"
        elif mean_val is not None and sd_val is not None:
            if cur_pe > mean_val + 2 * sd_val:
                status = "Sangat Mahal"
            elif cur_pe > mean_val + sd_val:
                status = "Mahal"
            elif cur_pe < mean_val - 2 * sd_val:
                status = "Sangat Murah"
            elif cur_pe < mean_val - sd_val:
                status = "Murah"
            else:
                status = "Wajar"
        else:
            status = "Wajar"

        band_low = max(0.1, round(mean_val - sd_val, 2))
        band_high = round(mean_val + sd_val, 2)

        return json.dumps({
            "status": "success",
            "ticker": ticker.upper(),
            "nama": stock["name"],
            "sektor": stock["sector"],
            "sub_industri": stock["sub_industry"],
            "periode_jendela": period,
            "tanggal_terkini": daily_pe[-1]["date"],
            "harga_terakhir": daily_pe[-1]["close"],
            "eps_ttm_terkini": daily_pe[-1]["eps_ttm"],
            "pe_terkini": cur_pe,
            "status_valuasi": status,
            "mean_pe": mean_val,
            "standar_deviasi": sd_val,
            "kisaran_wajar": f"{band_low} – {band_high}",
            "persentil": f"{pctl_val}%",
            "pita_deviasi_standar": {
                "-2sd": max(0.1, round(mean_val - 2 * sd_val, 2)),
                "-1sd": band_low,
                "mean": mean_val,
                "+1sd": band_high,
                "+2sd": round(mean_val + 2 * sd_val, 2)
            }
        }, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "message": str(e)})

def tool_query_financials(ticker: str) -> str:
    try:
        conn = get_db_connection()
        with conn.cursor() as cursor:
            cursor.execute("""
                SELECT kode, `year`, `period`, revenue, gross_profit, operating_profit,
                       net_profit, net_profit_parent, eps, total_assets, total_liabilities,
                       total_equity, operating_cash_flow, free_cash_flow, market_cap, shares_outstanding
                FROM emiten_financials
                WHERE kode = %s
                ORDER BY `year` DESC, `period` DESC
                LIMIT 10
            """, [ticker.upper()])
            rows = cursor.fetchall()
        conn.close()

        return json.dumps({
            "status": "success",
            "ticker": ticker.upper(),
            "count": len(rows),
            "financials": rows
        }, default=str, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "message": str(e)})

def tool_update_terminal_sector_data(sector_code: str = "*", note: str = "") -> str:
    try:
        artisan_path = Path(__file__).resolve().parent.parent.parent / "artisan"
        cmd = f"php {artisan_path} terminal:build-data"
        exit_code = os.system(cmd)
        return json.dumps({
            "status": "success",
            "message": f"Dataset Avenir Terminal berhasil di-rebuild untuk sektor {SEKTOR_MAP.get(sector_code, sector_code)}",
            "exit_code": exit_code,
            "note": note,
            "timestamp": datetime.datetime.now().isoformat()
        }, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "message": str(e)})

def tool_run_safe_select_query(query: str) -> str:
    clean_q = query.strip()
    if not clean_q.upper().startswith("SELECT"):
        return json.dumps({"status": "error", "message": "Hanya query SELECT yang diizinkan."})
    
    forbidden = ["DROP", "DELETE", "UPDATE", "INSERT", "ALTER", "TRUNCATE", "REPLACE"]
    for f in forbidden:
        if f in clean_q.upper().split():
            return json.dumps({"status": "error", "message": f"Klausa '{f}' dilarang."})

    try:
        conn = get_db_connection()
        with conn.cursor() as cursor:
            if "LIMIT" not in clean_q.upper():
                clean_q += " LIMIT 50"
            cursor.execute(clean_q)
            rows = cursor.fetchall()
        conn.close()
        return json.dumps({"status": "success", "count": len(rows), "data": rows}, default=str, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "message": str(e)})


def tool_read_financial_xlsx(ticker: str, year: Optional[int] = None, quarter: Optional[str] = None, upload_id: Optional[int] = None, filename: Optional[str] = None) -> str:
    """Membaca file asli laporan keuangan IDX (.xlsx / zip stream) untuk mengaudit nilai Laba Bersih yang Diatribusikan ke Pemilik Entitas Induk dan EPS (Earnings Per Share) secara transparan beserta nama worksheet, koordinat sel, satuan pembulatan resmi (Ribuan/Jutaan/Penuh), mata uang, dan nilai konversi IDR tanpa distorsi tabel database."""
    if not openpyxl:
        return json.dumps({"status": "error", "message": "Library 'openpyxl' belum terinstall."})
    
    t_clean = str(ticker).strip().upper()
    if not t_clean:
        return json.dumps({"status": "error", "message": "Parameter 'ticker' wajib diisi (misal: 'ADRO', 'AKRA', 'PTBA')."})

    try:
        conn = get_db_connection()
        with conn.cursor() as cursor:
            query = "SELECT id, filename, file_path, status FROM financial_ratio_uploads WHERE "
            params = []
            if upload_id:
                query += "id = %s "
                params.append(upload_id)
            elif filename:
                query += "filename LIKE %s "
                params.append(f"%{filename}%")
            else:
                query += "filename LIKE %s "
                params.append(f"%{t_clean}%")
                if year:
                    query += "AND filename LIKE %s "
                    params.append(f"%{year}%")
                if quarter:
                    q_norm = str(quarter).upper().strip()
                    if q_norm in ('1', 'Q1'):
                        q_tag = '-I-'
                    elif q_norm in ('2', 'Q2', '6M', '6M26'):
                        q_tag = '-II-'
                    elif q_norm in ('3', 'Q3', '9M', '9M26'):
                        q_tag = '-III-'
                    elif q_norm in ('4', 'Q4', 'FY', 'TAHUNAN'):
                        q_tag = 'Tahunan'
                    else:
                        q_tag = q_norm
                    query += "AND filename LIKE %s "
                    params.append(f"%{q_tag}%")

            query += "ORDER BY id DESC"
            cursor.execute(query, tuple(params))
            candidates = cursor.fetchall()
        conn.close()
    except Exception as e:
        return json.dumps({"status": "error", "message": f"Database error: {str(e)}"})

    if not candidates:
        return json.dumps({
            "status": "error",
            "ticker": t_clean,
            "message": f"Dokumen laporan keuangan untuk ticker '{t_clean}' tidak ditemukan dalam database upload."
        })

    # Cari file fisik yang ada di disk
    base_dir = Path(__file__).resolve().parent.parent.parent
    check_roots = [
        base_dir / "storage" / "app" / "private",
        base_dir / "storage" / "app",
        base_dir,
        Path("/home/avenir/live_html/storage/app/private"),
        Path("/home/avenir/live_html/storage/app"),
        Path("/home/avenir/public_html/storage/app/private"),
    ]

    valid_upload = None
    found_path = None
    for cand in candidates:
        rel = cand["file_path"].lstrip("/")
        for r in check_roots:
            p = r / rel
            if p.exists() and p.is_file():
                valid_upload = cand
                found_path = p
                break
        if valid_upload:
            break

    if not valid_upload or not found_path:
        return json.dumps({
            "status": "error",
            "ticker": t_clean,
            "candidates_count": len(candidates),
            "latest_candidate_id": candidates[0]["id"] if candidates else None,
            "latest_filename": candidates[0]["filename"] if candidates else None,
            "message": f"File fisik laporan keuangan '{t_clean}' belum tersedia atau telah diarsipkan ke R2 storage."
        })

    temp_path = None
    try:
        if str(found_path).lower().endswith(".zip"):
            with tempfile.NamedTemporaryFile(suffix=".xlsx", delete=False) as tmp:
                temp_path = tmp.name
            shutil.copyfile(found_path, temp_path)
            load_target = temp_path
        else:
            load_target = str(found_path)

        wb = openpyxl.load_workbook(load_target, data_only=True)
        sheet_names = wb.sheetnames

        # 1. Ekstrak info sheet 1000000
        rounding = "Penuh"
        currency = "IDR"
        entity_name = t_clean
        conversion_rate = None

        if "1000000" in sheet_names:
            s_info = wb["1000000"]
            for r in s_info.iter_rows(values_only=True):
                line = " ".join([str(c) for c in r if c is not None])
                line_lower = line.lower()
                if "pembulatan" in line_lower:
                    for c in r:
                        if c and any(w in str(c).lower() for w in ("ribu", "thousand", "juta", "million", "miliar", "billion", "penuh", "full")):
                            rounding = str(c).strip()
                if "mata uang pelaporan" in line_lower:
                    for c in r:
                        if c and any(w in str(c).lower() for w in ("idr", "usd", "rupiah", "dollar", "dolar")):
                            currency = str(c).strip()
                if "kurs konversi" in line_lower:
                    for c in r:
                        try:
                            val_f = float(c)
                            if val_f > 1000:
                                conversion_rate = val_f
                        except (ValueError, TypeError):
                            pass
                if "nama entitas" in line_lower:
                    for c in r:
                        if c and "nama entitas" not in str(c).lower() and "entity name" not in str(c).lower():
                            entity_name = str(c).strip()
                            break

        is_usd = any(w in currency.lower() for w in ("usd", "dollar", "dolar"))
        fx_rate = (conversion_rate or 16200.0) if is_usd else 1.0

        scale_mult = 1.0
        r_lower = rounding.lower()
        if "ribu" in r_lower or "thousand" in r_lower:
            scale_mult = 1e3
        elif "juta" in r_lower or "million" in r_lower:
            scale_mult = 1e6
        elif "miliar" in r_lower or "billion" in r_lower:
            scale_mult = 1e9

        profit_data = None
        eps_data = None
        checked_sheets = []

        for sname in sheet_names:
            if sname.startswith("13") or "laba" in sname.lower() or "profit" in sname.lower():
                checked_sheets.append(sname)
                s = wb[sname]
                rows = list(s.iter_rows(values_only=True))
                period_header = "CurrentPeriod"
                if len(rows) >= 4 and len(rows[3]) > 1 and rows[3][1]:
                    period_header = str(rows[3][1]).strip()

                for r_idx, r_cols in enumerate(rows, start=1):
                    if not r_cols or not r_cols[0]:
                        continue
                    label = str(r_cols[0]).strip()
                    label_l = label.lower()

                    # Laba Bersih Atribusi Entitas Induk
                    if profit_data is None and ("entitas induk" in label_l or "parent entity" in label_l) and ("laba" in label_l or "profit" in label_l) and "komprehensif" not in label_l and "per saham" not in label_l:
                        raw_val = None
                        cell_coord = f"B{r_idx}"
                        if len(r_cols) > 1 and isinstance(r_cols[1], (int, float)):
                            raw_val = float(r_cols[1])
                            cell_coord = f"B{r_idx}"
                        elif len(r_cols) > 2 and isinstance(r_cols[2], (int, float)):
                            raw_val = float(r_cols[2])
                            cell_coord = f"C{r_idx}"

                        if raw_val is not None:
                            nominal_org = raw_val * scale_mult
                            nominal_idr = nominal_org * fx_rate
                            profit_data = {
                                "worksheet": sname,
                                "cell": cell_coord,
                                "account_name": label,
                                "raw_value": raw_val,
                                "unit": rounding,
                                "currency": currency,
                                "period": period_header,
                                "fx_rate": fx_rate,
                                "net_profit_parent_original": nominal_org,
                                "net_profit_parent_idr": nominal_idr,
                                "net_profit_parent_miliar": round(nominal_idr / 1e9, 2)
                            }

                    # EPS Dasar
                    if eps_data is None and ("per saham dasar" in label_l or "basic earnings" in label_l) and "dilusian" not in label_l and "dihentikan" not in label_l:
                        raw_eps = None
                        eps_coord = f"B{r_idx}"
                        if len(r_cols) > 1 and isinstance(r_cols[1], (int, float)):
                            raw_eps = float(r_cols[1])
                            eps_coord = f"B{r_idx}"
                        elif len(r_cols) > 2 and isinstance(r_cols[2], (int, float)):
                            raw_eps = float(r_cols[2])
                            eps_coord = f"C{r_idx}"

                        if raw_eps is not None:
                            eps_idr = raw_eps
                            if is_usd:
                                eps_idr = raw_eps * fx_rate
                            elif scale_mult == 1000.0 and abs(raw_eps) < 1.0:
                                eps_idr = raw_eps * 1000.0
                            eps_data = {
                                "worksheet": sname,
                                "cell": eps_coord,
                                "account_name": label,
                                "raw_eps": raw_eps,
                                "eps_idr": round(eps_idr, 4),
                                "period": period_header,
                                "unit": "USD / share" if is_usd else "IDR / share"
                            }

                    if profit_data is not None and eps_data is not None:
                        break
                if profit_data is not None and eps_data is not None:
                    break

        wb.close()

        res = {
            "status": "success",
            "ticker": t_clean,
            "entity_name": entity_name,
            "document_id": int(valid_upload["id"]),
            "filename": valid_upload["filename"],
            "file_type": Path(valid_upload["filename"]).suffix.lower().replace(".", ""),
            "available_sheets": sheet_names,
            "checked_income_sheets": checked_sheets,
            "currency": currency,
            "unit": rounding,
            "fx_rate": fx_rate,
            "data": profit_data or {"note": "Baris laba atribusi induk tidak ditemukan pada sheet laba rugi terdeteksi."},
            "eps_data": eps_data or {"note": "Baris EPS tidak ditemukan pada sheet laba rugi terdeteksi."},
            "audit_note": "Nilai dibaca langsung dari sel fisik file IDX tanpa melalui agregasi database."
        }
        return json.dumps(res, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "ticker": t_clean, "message": f"Gagal membaca Excel: {str(e)}"})
    finally:
        if temp_path and os.path.exists(temp_path):
            try:
                os.remove(temp_path)
            except OSError:
                pass


def clean_html_text(html_content: Optional[str]) -> str:
    if not html_content:
        return ""
    text = re.sub(r'<br\s*/?>', '\n', html_content, flags=re.IGNORECASE)
    text = re.sub(r'</(p|div|h[1-6]|li|tr|blockquote)>', '\n', text, flags=re.IGNORECASE)
    text = re.sub(r'<script\b[^>]*>(.*?)</script>', '', text, flags=re.IGNORECASE | re.DOTALL)
    text = re.sub(r'<style\b[^>]*>(.*?)</style>', '', text, flags=re.IGNORECASE | re.DOTALL)
    text = re.sub(r'<[^>]+>', '', text)
    lines = [re.sub(r'\s+', ' ', line).strip() for line in text.split('\n')]
    text = '\n'.join(lines)
    text = re.sub(r'\n{3,}', '\n\n', text)
    return text.strip()

def tool_search_researches(ticker: str = "", keyword: str = "", sector: str = "", recommendation: str = "", limit: int = 20) -> str:
    """Mencari dokumen dan publikasi riset emiten saham Avenir berdasarkan ticker, kata kunci, sektor, atau rekomendasi."""
    try:
        conn = get_db_connection()
        limit = max(1, min(limit, 50))
        params = []
        conditions = []

        if ticker:
            conditions.append("ticker = %s")
            params.append(ticker.upper().strip())
        if keyword:
            kw = f"%{keyword.strip()}%"
            conditions.append("(title LIKE %s OR subtitle LIKE %s OR content LIKE %s OR tags LIKE %s)")
            params.extend([kw, kw, kw, kw])
        if sector:
            conditions.append("sector LIKE %s")
            params.append(f"%{sector.strip()}%")
        if recommendation:
            conditions.append("recommendation LIKE %s")
            params.append(f"%{recommendation.upper().strip()}%")

        where_clause = ("WHERE " + " AND ".join(conditions)) if conditions else ""
        sql = f"""
            SELECT id, title, slug, ticker, sector, recommendation, target_price,
                   price, upside, report_type, format_type, is_premium, `date`, created_at,
                   subtitle, content
            FROM research
            {where_clause}
            ORDER BY id DESC
            LIMIT {limit}
        """

        with conn.cursor() as cursor:
            cursor.execute(sql, params)
            rows = cursor.fetchall()
        conn.close()

        items = []
        for r in rows:
            raw_content = r.get("content") or ""
            summary = clean_html_text(raw_content)[:200] if raw_content else (r.get("subtitle") or "")
            items.append({
                "id": r["id"],
                "title": r["title"],
                "slug": r.get("slug"),
                "ticker": r.get("ticker"),
                "sector": r.get("sector"),
                "recommendation": r.get("recommendation"),
                "target_price": r.get("target_price"),
                "price": r.get("price"),
                "upside": r.get("upside"),
                "report_type": r.get("report_type"),
                "format_type": r.get("format_type") or "pdf",
                "is_premium": bool(r.get("is_premium")),
                "published_at": str(r.get("date") or r.get("created_at")),
                "summary": summary,
            })

        return json.dumps({
            "status": "success",
            "count": len(items),
            "filters": {"ticker": ticker, "keyword": keyword, "sector": sector, "recommendation": recommendation},
            "researches": items,
            "pool_guide": "Gunakan tool get_research_detail dengan parameter id atau slug untuk membaca tesis dan teks konten lengkap."
        }, default=str, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "message": str(e)})

def tool_get_research_detail(id: Optional[int] = None, slug: str = "", ticker: str = "") -> str:
    """Mengambil konten lengkap riset emiten Avenir (ringkasan, tesis investasi, target price, buy range, valuasi, teks lengkap) untuk diolah sebagai knowledge pool AI."""
    try:
        conn = get_db_connection()
        params = []
        where = ""
        if id:
            where = "WHERE id = %s"
            params.append(id)
        elif slug:
            where = "WHERE slug = %s"
            params.append(slug.strip())
        elif ticker:
            where = "WHERE ticker = %s ORDER BY id DESC"
            params.append(ticker.upper().strip())
        else:
            return json.dumps({"status": "error", "message": "Parameter id, slug, atau ticker wajib diisi."})

        sql = f"SELECT * FROM research {where} LIMIT 1"
        with conn.cursor() as cursor:
            cursor.execute(sql, params)
            r = cursor.fetchone()
        conn.close()

        if not r:
            return json.dumps({"status": "error", "message": "Dokumen riset tidak ditemukan."})

        clean_text = clean_html_text(r.get("content") or "")

        return json.dumps({
            "status": "success",
            "research": {
                "id": r["id"],
                "title": r.get("title"),
                "slug": r.get("slug"),
                "ticker": r.get("ticker"),
                "sector": r.get("sector"),
                "subtitle": r.get("subtitle"),
                "recommendation": r.get("recommendation"),
                "target_price": r.get("target_price"),
                "price": r.get("price"),
                "upside": r.get("upside"),
                "revenue": r.get("revenue"),
                "patmi": r.get("patmi"),
                "sales": r.get("sales"),
                "tags": r.get("tags"),
                "report_type": r.get("report_type"),
                "format_type": r.get("format_type") or "pdf",
                "is_premium": bool(r.get("is_premium")),
                "published_at": str(r.get("date") or r.get("created_at")),
                "content_text": clean_text or (r.get("subtitle") or "Tidak ada teks isi."),
                "content_html": r.get("content") if r.get("format_type") == "html" else None
            }
        }, default=str, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "message": str(e)})

def tool_search_articles(keyword: str = "", ticker: str = "", category: str = "", content_type: str = "all", limit: int = 20) -> str:
    """Mencari artikel edukasi pasar modal, analisis aksi korporasi, berita pasar (news), dan ulasan industri di platform Avenir."""
    try:
        conn = get_db_connection()
        limit = max(1, min(limit, 50))
        results = []

        with conn.cursor() as cursor:
            # 1. Articles
            if content_type in ("all", "article"):
                conds = []
                p = []
                if keyword:
                    kw = f"%{keyword.strip()}%"
                    conds.append("(title LIKE %s OR excerpt LIKE %s OR content LIKE %s)")
                    p.extend([kw, kw, kw])
                if category:
                    conds.append("category LIKE %s")
                    p.append(f"%{category.strip()}%")
                if ticker:
                    kw_t = f"%{ticker.upper().strip()}%"
                    conds.append("(title LIKE %s OR content LIKE %s)")
                    p.extend([kw_t, kw_t])

                w = ("WHERE " + " AND ".join(conds)) if conds else ""
                sql = f"SELECT id, title, slug, category, badge, author, excerpt, published_at, created_at, is_paid FROM articles {w} ORDER BY id DESC LIMIT {limit}"
                cursor.execute(sql, p)
                for a in cursor.fetchall():
                    results.append({
                        "id": a["id"],
                        "type": "article",
                        "title": a["title"],
                        "slug": a["slug"],
                        "category": a.get("category") or "Artikel Riset",
                        "badge": a.get("badge"),
                        "author": a.get("author") or "Tim Avenir Research",
                        "excerpt": a.get("excerpt"),
                        "published_at": str(a.get("published_at") or a.get("created_at")),
                        "is_paid": bool(a.get("is_paid"))
                    })

            # 2. News
            if content_type in ("all", "news"):
                try:
                    conds = []
                    p = []
                    if keyword:
                        kw = f"%{keyword.strip()}%"
                        conds.append("(title LIKE %s OR content LIKE %s)")
                        p.extend([kw, kw])
                    if ticker:
                        kw_t = f"%{ticker.upper().strip()}%"
                        conds.append("(title LIKE %s OR content LIKE %s)")
                        p.extend([kw_t, kw_t])
                    w = ("WHERE " + " AND ".join(conds)) if conds else ""
                    sql = f"SELECT id, title, slug, badge, author, excerpt, published_at, created_at, is_paid FROM news {w} ORDER BY id DESC LIMIT {limit}"
                    cursor.execute(sql, p)
                    for n in cursor.fetchall():
                        results.append({
                            "id": n["id"],
                            "type": "news",
                            "title": n["title"],
                            "slug": n["slug"],
                            "category": "Berita Pasar",
                            "badge": n.get("badge") or "NEWS",
                            "author": n.get("author") or "Avenir News Desk",
                            "excerpt": n.get("excerpt"),
                            "published_at": str(n.get("published_at") or n.get("created_at")),
                            "is_paid": bool(n.get("is_paid"))
                        })
                except Exception:
                    pass

        conn.close()

        results.sort(key=lambda x: x.get("published_at") or "", reverse=True)
        results = results[:limit]

        return json.dumps({
            "status": "success",
            "count": len(results),
            "filters": {"keyword": keyword, "ticker": ticker, "category": category, "type": content_type},
            "articles": results,
            "pool_guide": "Gunakan tool get_article_detail dengan parameter id atau slug untuk membaca teks konten utuh."
        }, default=str, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "message": str(e)})

def tool_get_article_detail(id: Optional[int] = None, slug: str = "", content_type: str = "article") -> str:
    """Mengambil isi teks utuh dan lengkap dari artikel edukasi atau berita pasar Avenir untuk knowledge pool AI."""
    try:
        conn = get_db_connection()
        table = "news" if content_type == "news" else "articles"
        params = []
        if id:
            where = "WHERE id = %s"
            params.append(id)
        elif slug:
            where = "WHERE slug = %s"
            params.append(slug.strip())
        else:
            return json.dumps({"status": "error", "message": "Parameter id atau slug wajib diisi."})

        with conn.cursor() as cursor:
            cursor.execute(f"SELECT * FROM {table} {where} LIMIT 1", params)
            item = cursor.fetchone()
            if not item and table == "articles":
                cursor.execute(f"SELECT * FROM news {where} LIMIT 1", params)
                item = cursor.fetchone()
                if item:
                    table = "news"
        conn.close()

        if not item:
            return json.dumps({"status": "error", "message": "Artikel atau berita tidak ditemukan."})

        clean_text = clean_html_text(item.get("content") or "")

        return json.dumps({
            "status": "success",
            "type": table,
            "data": {
                "id": item["id"],
                "title": item.get("title"),
                "slug": item.get("slug"),
                "category": item.get("category") or ("Berita Pasar" if table == "news" else None),
                "badge": item.get("badge"),
                "author": item.get("author") or "Tim Avenir Research",
                "excerpt": item.get("excerpt"),
                "published_at": str(item.get("published_at") or item.get("created_at")),
                "is_paid": bool(item.get("is_paid")),
                "content_text": clean_text or "Tidak ada teks konten.",
                "content_html": item.get("content")
            }
        }, default=str, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "message": str(e)})

def tool_get_research_pool_summary(limit: int = 10) -> str:
    """Mendapatkan statistik ringkas seluruh bank pengetahuan (pool) riset dan artikel Avenir."""
    try:
        conn = get_db_connection()
        limit = max(1, min(limit, 30))
        with conn.cursor() as cursor:
            cursor.execute("SELECT COUNT(*) as cnt FROM research")
            total_researches = cursor.fetchone()["cnt"]

            cursor.execute("SELECT COUNT(*) as cnt FROM articles")
            total_articles = cursor.fetchone()["cnt"]

            total_news = 0
            try:
                cursor.execute("SELECT COUNT(*) as cnt FROM news")
                total_news = cursor.fetchone()["cnt"]
            except Exception:
                pass

            cursor.execute("""
                SELECT ticker, COUNT(*) as total
                FROM research
                WHERE ticker IS NOT NULL AND ticker != ''
                GROUP BY ticker
                ORDER BY total DESC
                LIMIT 25
            """)
            ticker_coverage = cursor.fetchall()

            cursor.execute(f"""
                SELECT id, title, ticker, recommendation, target_price, `date`, slug
                FROM research
                ORDER BY id DESC
                LIMIT {limit}
            """)
            latest_researches = cursor.fetchall()

            cursor.execute(f"""
                SELECT id, title, slug, category, published_at
                FROM articles
                ORDER BY id DESC
                LIMIT {limit}
            """)
            latest_articles = cursor.fetchall()

        conn.close()

        return json.dumps({
            "status": "success",
            "overview": {
                "total_researches": total_researches,
                "total_articles": total_articles,
                "total_news": total_news,
                "pool_knowledge_type": "Equity Research Publications, Valuation Theses, and Market Analysis Articles"
            },
            "top_researched_tickers": ticker_coverage,
            "latest_researches": latest_researches,
            "latest_articles": latest_articles,
            "query_guide": "Gunakan search_researches atau search_articles untuk menemukan dokumen, lalu gunakan get_research_detail atau get_article_detail untuk membaca seluruh teks."
        }, default=str, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "message": str(e)})


if mcp:
    mcp.tool()(tool_list_sectors)
    mcp.tool()(tool_get_sector_pe_distribution)
    mcp.tool()(tool_calculate_sector_pe_ratio)
    mcp.tool()(tool_calculate_stock_pe_valuation)
    mcp.tool()(tool_calculate_sector_index)
    mcp.tool()(tool_get_stock_eod)
    mcp.tool()(tool_query_financials)
    mcp.tool()(tool_update_terminal_sector_data)
    mcp.tool()(tool_run_safe_select_query)
    mcp.tool()(tool_read_financial_xlsx)
    mcp.tool()(tool_search_researches)
    mcp.tool()(tool_get_research_detail)
    mcp.tool()(tool_search_articles)
    mcp.tool()(tool_get_article_detail)
    mcp.tool()(tool_get_research_pool_summary)


if __name__ == "__main__":
    if len(sys.argv) > 1 and sys.argv[1] == "test":
        print("=== Avenir MCP Server Test Mode ===")
        print(tool_list_sectors())
        sys.exit(0)
    
    if mcp:
        mcp.run()
    else:
        print("Avenir MCP Server Ready.")
