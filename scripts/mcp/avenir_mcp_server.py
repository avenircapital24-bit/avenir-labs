#!/usr/bin/env python3
"""
Avenir Terminal MCP Server
==========================
Model Context Protocol (MCP) Server untuk Avenir Research Platform.
Menyediakan integrasi langsung antara Claude AI (Desktop/Remote) dengan Database Avenir (MySQL).

Fitur Utama:
1. Akses data EOD Stock Summary IDX hasil upload Excel di Admin Panel.
2. Perhitungan Indeks Sektoral IDX-IC resmi: Capped Free-Float Adjusted Market Cap (Cap 9%).
3. Verifikasi & Analisis pembobotan konstituen sektor.
4. Update formula / data langsung ke Avenir Terminal.
5. Safe Read-Only Database Queries untuk audit.
"""

import sys
import os
import json
import datetime
import collections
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

# Sektor IDX-IC Resmi BEI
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
        raise RuntimeError("Library 'pymysql' belum terinstall. Jalankan: pip install pymysql")
    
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
    """Jadwal evaluasi mayor IDX:
    - Sejak Mei 2024: Feb, Mei, Agu, Nov
    - Sebelum Mei 2024: Feb, Agu
    """
    if (year, month) >= (2024, 5):
        return month in (2, 5, 8, 11)
    return month in (2, 8)

def calculate_adj_shares(constituents: List[Dict[str, Any]], price_map: Dict[str, float], cap: float = CAP_DEFAULT) -> Dict[str, int]:
    """Menghitung Adjusted Shares (Adj.Si) dengan capping berulang hingga tidak ada emiten > cap."""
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


# =========================================================================
# MCP Server Definition (menggunakan FastMCP jika tersedia)
# =========================================================================
try:
    from mcp.server.fastmcp import FastMCP
    mcp = FastMCP("Avenir Terminal MCP Server")
except Exception:
    mcp = None


def tool_list_sectors() -> str:
    """Menampilkan daftar kode sektor IDX-IC dan namanya."""
    data = [{"kode": k, "nama": v} for k, v in SEKTOR_MAP.items()]
    return json.dumps({"status": "success", "sectors": data}, indent=2)

def tool_get_stock_eod(date: Optional[str] = None, ticker: Optional[str] = None, sector_code: Optional[str] = None, limit: int = 50) -> str:
    """Mengambil data EOD ringkasan saham dari database Avenir.
    Parameter:
    - date: Format YYYY-MM-DD (opsional, default: tanggal perdagangan terakhir)
    - ticker: Kode saham misal 'BBCA', 'ASII' (opsional)
    - sector_code: Kode sektor A-K (opsional)
    - limit: Batas jumlah baris (default 50)
    """
    try:
        conn = get_db_connection()
        with conn.cursor() as cursor:
            # Cari tanggal terakhir jika date kosong
            if not date:
                cursor.execute("SELECT MAX(date) as latest_date FROM stock_prices")
                row = cursor.fetchone()
                date = str(row["latest_date"]) if row and row["latest_date"] else datetime.date.today().isoformat()

            query = """
                SELECT sp.date, sp.kode, sp.close, sp.last_price as prev, sp.open, sp.high, sp.low,
                       sp.volume, sp.value, sp.listed_shares, sp.weight_for_index, sp.sector_code,
                       ms.name as company_name, ms.sector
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

def tool_get_sector_constituents_weights(date: str, sector_code: str, cap: float = CAP_DEFAULT) -> str:
    """Menghitung bobot konstituen saham dalam satu sektor pada tanggal tertentu sebelum dan sesudah capping 9%.
    Parameter:
    - date: Format YYYY-MM-DD
    - sector_code: Kode sektor IDX-IC (A sampai K, atau '*' untuk seluruh pasar)
    - cap: Batas capping bobot (default 0.09 atau 9%)
    """
    try:
        conn = get_db_connection()
        with conn.cursor() as cursor:
            query = """
                SELECT sp.kode, sp.close, sp.last_price as prev,
                       COALESCE(sp.weight_for_index, sp.listed_shares) as ff,
                       ms.name as company_name
                FROM stock_prices sp
                LEFT JOIN master_stocks ms ON ms.code = sp.kode
                WHERE sp.date = %s AND sp.close > 0
            """
            params = [date]
            if sector_code and sector_code != "*":
                query += " AND (sp.sector_code = %s OR ms.sector LIKE %s)"
                params.append(sector_code.upper())
                params.append(f"%{SEKTOR_MAP.get(sector_code, '')}%")

            cursor.execute(query, params)
            rows = cursor.fetchall()
        conn.close()

        if not rows:
            return json.dumps({"status": "error", "message": f"Tidak ada data saham untuk sektor {sector_code} pada tanggal {date}"})

        price_map = {r["kode"]: float(r["close"]) for r in rows}
        raw_mc = {r["kode"]: float(r["close"]) * float(r["ff"] or 1) for r in rows}
        tot_raw_mc = sum(raw_mc.values()) or 1.0

        adj_shares = calculate_adj_shares(rows, price_map, cap=cap)
        adj_mc = {k: adj_shares[k] * price_map[k] for k in adj_shares}
        tot_adj_mc = sum(adj_mc.values()) or 1.0

        results = []
        for r in rows:
            k = r["kode"]
            raw_w = (raw_mc.get(k, 0.0) / tot_raw_mc) * 100
            adj_w = (adj_mc.get(k, 0.0) / tot_adj_mc) * 100
            is_capped = adj_w < raw_w and raw_w > (cap * 100 - 0.5)

            results.append({
                "kode": k,
                "nama": r["company_name"],
                "harga": price_map[k],
                "free_float_shares": int(r["ff"] or 0),
                "adj_shares": adj_shares.get(k, 0),
                "bobot_murni_pct": round(raw_w, 3),
                "bobot_terkoreksi_pct": round(adj_w, 3),
                "status_capping": "CAPPED (9%)" if is_capped else "NORMAL"
            })

        results.sort(key=lambda x: x["bobot_terkoreksi_pct"], reverse=True)

        return json.dumps({
            "status": "success",
            "sektor": SEKTOR_MAP.get(sector_code, sector_code),
            "tanggal": date,
            "jumlah_emiten": len(results),
            "cap_limit_pct": cap * 100,
            "konstituen": results
        }, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "message": str(e)})

def tool_calculate_sector_index(start_date: str, end_date: str, sector_code: str = "*", base_value: float = 100.0, cap: float = CAP_DEFAULT) -> str:
    """Menghitung Indeks Sektoral IDX-IC resmi (Capped Free-Float Market Cap 9% Weighted) dari rentang tanggal.
    Parameter:
    - start_date: YYYY-MM-DD
    - end_date: YYYY-MM-DD
    - sector_code: Kode sektor A-K, atau '*' untuk seluruh pasar/IHSG
    - base_value: Nilai awal indeks pada hari pertama (default 100.0)
    - cap: Batas pangkas bobot per emiten (default 0.09)
    """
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

        # Kelompokkan per tanggal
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

            # Evaluasi mayor (Feb, Mei, Agu, Nov)
            needs_eval = (adj is None or (is_eval_month(tgl.year, tgl.month) and (tgl.year, tgl.month) != current_period))
            if needs_eval:
                adj = calculate_adj_shares(cons, harga_lalu, cap)
                current_period = (tgl.year, tgl.month)

            eligible = [k for k in cons if k["kode"] in yesterday_stocks] if yesterday_stocks else cons

            if sector_code != "*":
                eligible_sec = [k for k in eligible if k["sektor"] == sector_code.upper()]
            else:
                eligible_sec = eligible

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

def tool_query_financials(ticker: str) -> str:
    """Mengambil ringkasan laporan keuangan dan rasio fundamental emiten dari database Avenir."""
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

def tool_update_terminal_sector_data(sector_code: str, note: str = "") -> str:
    """Menginstruksikan Avenir Terminal untuk memperbarui data indeks sektor dan memicu rebuild dataset terminal."""
    try:
        # Panggil artisan terminal:build-data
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
    """Menjalankan query SELECT read-only untuk verifikasi data (DILARANG query DROP/DELETE/UPDATE/INSERT)."""
    clean_q = query.strip()
    if not clean_q.upper().startswith("SELECT"):
        return json.dumps({"status": "error", "message": "Hanya query SELECT yang diperbolehkan demi keamanan."})
    
    # Blokir potensi manipulasi berbahaya
    forbidden = ["DROP", "DELETE", "UPDATE", "INSERT", "ALTER", "TRUNCATE", "REPLACE", "GRANT", "REVOKE"]
    for f in forbidden:
        if f in clean_q.upper().split():
            return json.dumps({"status": "error", "message": f"Klausa '{f}' dilarang dalam mode read-only."})

    try:
        conn = get_db_connection()
        with conn.cursor() as cursor:
            # Pastikan ada limit
            if "LIMIT" not in clean_q.upper():
                clean_q += " LIMIT 100"
            cursor.execute(clean_q)
            rows = cursor.fetchall()
        conn.close()

        return json.dumps({
            "status": "success",
            "row_count": len(rows),
            "data": rows
        }, default=str, indent=2)
    except Exception as e:
        return json.dumps({"status": "error", "message": str(e)})


# Daftarkan ke FastMCP jika ada
if mcp:
    mcp.tool()(tool_list_sectors)
    mcp.tool()(tool_get_stock_eod)
    mcp.tool()(tool_get_sector_constituents_weights)
    mcp.tool()(tool_calculate_sector_index)
    mcp.tool()(tool_query_financials)
    mcp.tool()(tool_update_terminal_sector_data)
    mcp.tool()(tool_run_safe_select_query)


if __name__ == "__main__":
    if len(sys.argv) > 1 and sys.argv[1] == "test":
        print("=== Avenir MCP Server Test Mode ===")
        print("Sectors list:")
        print(tool_list_sectors())
        print("\nGet EOD:")
        print(tool_get_stock_eod(limit=2))
        sys.exit(0)
    
    if mcp:
        mcp.run()
    else:
        print("Avenir MCP Server Ready. Jalankan dengan FastMCP runner atau tambahkan 'test' argumen.")
