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
import json
import datetime
import collections
import statistics as st
from pathlib import Path
from typing import Optional, List, Dict, Any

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
            cursor.execute("SELECT code, name, sector, sub_industry, listed_shares FROM master_stocks WHERE code = %s", [ticker.upper()])
            focus = cursor.fetchone()
            if not focus:
                conn.close()
                return json.dumps({"status": "error", "message": f"Emiten {ticker} tidak ditemukan di master stock."})

            sub_ind = focus.get("sub_industry") or focus.get("sector")
            sec_name = focus.get("sector")

            query = """
                SELECT ms.code as kode, ms.name as company_name, ms.sector, ms.sub_industry,
                       sp.close, COALESCE(sp.listed_shares, ms.listed_shares, 1) as listed_shares,
                       ef.eps, ef.pe_ratio, ef.tahun, ef.periode
                FROM master_stocks ms
                LEFT JOIN stock_prices sp ON sp.kode = ms.code AND sp.date = %s
                LEFT JOIN emiten_financials ef ON ef.kode = ms.code AND ef.id = (
                    SELECT id FROM emiten_financials WHERE kode = ms.code ORDER BY tahun DESC, periode DESC LIMIT 1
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

            if close > 0 and eps > 0:
                pe = close / eps
                item = {
                    "kode": r["kode"],
                    "nama": r["company_name"],
                    "harga": close,
                    "eps": eps,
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
                       COALESCE(ef.eps, 0) as eps
                FROM stock_prices sp
                LEFT JOIN master_stocks ms ON ms.code = sp.kode
                LEFT JOIN emiten_financials ef ON ef.kode = sp.kode AND ef.id = (
                    SELECT id FROM emiten_financials WHERE kode = sp.kode ORDER BY tahun DESC, periode DESC LIMIT 1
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
            total_kap += (close * shares)
            total_laba += (eps * shares)
            pe_ratios.append(close / eps)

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

def tool_query_financials(ticker: str) -> str:
    try:
        conn = get_db_connection()
        with conn.cursor() as cursor:
            cursor.execute("""
                SELECT kode, tahun, periode, revenue, net_income, total_assets, total_liabilities,
                       total_equity, operating_cash_flow, free_cash_flow, eps, pe_ratio, pbv_ratio,
                       roe, roa, npm, der, dividend_yield
                FROM emiten_financials
                WHERE kode = %s
                ORDER BY tahun DESC, periode DESC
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


if mcp:
    mcp.tool()(tool_list_sectors)
    mcp.tool()(tool_get_sector_pe_distribution)
    mcp.tool()(tool_calculate_sector_pe_ratio)
    mcp.tool()(tool_calculate_sector_index)
    mcp.tool()(tool_get_stock_eod)
    mcp.tool()(tool_query_financials)
    mcp.tool()(tool_update_terminal_sector_data)
    mcp.tool()(tool_run_safe_select_query)


if __name__ == "__main__":
    if len(sys.argv) > 1 and sys.argv[1] == "test":
        print("=== Avenir MCP Server Test Mode ===")
        print(tool_list_sectors())
        sys.exit(0)
    
    if mcp:
        mcp.run()
    else:
        print("Avenir MCP Server Ready.")
