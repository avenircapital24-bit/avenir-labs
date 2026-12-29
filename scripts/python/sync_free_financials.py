#!/usr/bin/env python3

def _wajib_env(nama):
    """Baca variabel environment wajib; gagal dengan pesan jelas bila kosong."""
    nilai = os.environ.get(nama)
    if not nilai:
        raise SystemExit(
            f"Variabel environment {nama} belum diisi. "
            f"Set dulu sebelum menjalankan skrip ini."
        )
    return nilai


"""
sync_free_financials.py — 0-Token Fundamental Sync Engine (TradingView Scanner + yfinance)
Mengisi & menyelaraskan tabel `emiten_financials` dan `master_stocks` secara gratis (0 token Invezgo).
Mendukung:
1. Snapshot & Rasio TTM dari TradingView Scanner (FactSet).
2. Pemetaan khusus Sektor Perbankan (NII, Pendapatan Bunga Bruto, EBT) sesuai standar Stockbit/Analis.
3. Deteksi otomatis mata uang (USD vs IDR) dan konversi kurs USD/IDR otomatis.
4. Filter baris hantu/parsial dan normalisasi satuan ke Miliar IDR (`unit = 'billion'`).
"""

import os
import sys
import time
import math
import argparse
import datetime
import requests
import pandas as pd
import yfinance as yf
import pymysql
import warnings

warnings.filterwarnings("ignore")

BANK_SET = {
    "BBRI", "BBCA", "BMRI", "BTPN", "BBNI", "BRIS", "BBTN", "ARTO",
    "BDMN", "BNGA", "BNLI", "BTPS", "MEGA", "NISP", "PNBN", "BJBR", "BJTM",
    "BBYB", "AGRO", "BABP", "BACA", "BBHI", "BBKP", "BBMD", "BCIC", "BGTG",
    "BINA", "BKSW", "BMAS", "BNBA", "BNII", "BSIM", "BVIC", "DNAR", "INPC",
    "MAYA", "MCOR", "NOBU", "SDRA", "BANK", "AMAR", "BBMD", "BTPN"
}


def load_env(env_path: str) -> dict:
    env = {}
    if os.path.exists(env_path):
        with open(env_path, "r", encoding="utf-8") as f:
            for line in f:
                line = line.strip()
                if not line or line.startswith("#") or "=" not in line:
                    continue
                k, v = line.split("=", 1)
                k = k.strip()
                v = v.strip().strip('"').strip("'")
                env[k] = v
    return env


def get_db_connection(base_dir: str):
    env = load_env(os.path.join(base_dir, ".env"))
    return pymysql.connect(
        host=env.get("DB_HOST", os.environ.get("AVENIR_DB_HOST", "127.0.0.1")),
        port=int(env.get("DB_PORT", os.environ.get("AVENIR_DB_PORT", 3306))),
        user=env.get("DB_USERNAME", os.environ.get("AVENIR_DB_USER", "root")),
        password=env.get("DB_PASSWORD", _wajib_env("AVENIR_DB_PASS")),
        database=env.get("DB_DATABASE", os.environ.get("AVENIR_DB_NAME", "db_avenir")),
        charset="utf8mb4",
        autocommit=False,
    )


def clean_num(val):
    if val is None or pd.isna(val):
        return None
    try:
        v = float(val)
        return None if (math.isnan(v) or math.isinf(v)) else v
    except Exception:
        return None


def get_row_val(df: pd.DataFrame, col, names: list):
    if df is None or df.empty or col not in df.columns:
        return None
    for n in names:
        if n in df.index:
            v = clean_num(df.loc[n, col])
            if v is not None:
                return v
    idx_map = {str(i).lower(): i for i in df.index}
    for n in names:
        if n.lower() in idx_map:
            v = clean_num(df.loc[idx_map[n.lower()], col])
            if v is not None:
                return v
    return None


def fetch_tradingview_snapshot() -> dict:
    tv_cols = [
        "name", "close", "market_cap_basic", "total_shares_outstanding_fundamental",
        "earnings_per_share_basic_ttm", "earnings_per_share_fq",
        "price_earnings_ttm", "price_book_fq", "return_on_equity",
        "return_on_assets", "debt_to_equity",
        "total_revenue_ttm", "net_income_ttm", "free_cash_flow_ttm"
    ]
    try:
        resp = requests.post(
            "https://scanner.tradingview.com/indonesia/scan",
            json={
                "filter": [{"left": "exchange", "operation": "equal", "right": "IDX"}],
                "columns": tv_cols,
                "range": [0, 1200]
            },
            headers={"User-Agent": "Mozilla/5.0"},
            timeout=25
        ).json()
        return {
            row["d"][0]: dict(zip(tv_cols, row["d"]))
            for row in resp.get("data", []) if row.get("d")
        }
    except Exception as e:
        print(f"[Warning] Gagal menarik TradingView scanner: {e}")
        return {}


def fetch_usd_idr_rate() -> float:
    try:
        fx = yf.Ticker("USDIDR=X")
        rate = clean_num(fx.fast_info.get("lastPrice"))
        if rate and 10000 < rate < 25000:
            return rate
    except Exception:
        pass
    return 15800.0


def to_billion(val, fx_mult: float):
    if val is None:
        return None
    return round((val * fx_mult) / 1e9, 2)


def map_quarter(dt) -> tuple:
    if hasattr(dt, "year"):
        y = int(dt.year)
        m = int(dt.month)
        p_str = dt.strftime("%Y-%m-%d")
    else:
        s = str(dt)[:10]
        y = int(s[:4])
        m = int(s[5:7])
        p_str = s

    if m <= 3:
        q = "Q1"
    elif m <= 6:
        q = "Q2"
    elif m <= 9:
        q = "Q3"
    else:
        q = "Q4"
    return y, q, p_str


def extract_statement_rows(
    ticker: str,
    inc: pd.DataFrame,
    bal: pd.DataFrame,
    cf: pd.DataFrame,
    period_type: str,
    fx_mult: float,
    shares_tv: float,
    mc_tv: float,
):
    rows = []
    dates = set()
    for df in (inc, bal, cf):
        if df is not None and not df.empty:
            dates.update(df.columns)

    is_bank = ticker in BANK_SET

    for dt in sorted(dates, reverse=True):
        y, q, p_str = map_quarter(dt)
        if y < 2019 or y > 2030:
            continue

        net_inc = get_row_val(inc, dt, [
            "Net Income Common Stockholders",
            "Net Income",
            "Net Income Continuous Operations"
        ])
        net_total = get_row_val(inc, dt, ["Net Income", "Net Income Including Noncontrolling Interests"]) or net_inc
        assets = get_row_val(bal, dt, ["Total Assets"])

        # Filter baris hantu/parsial
        if net_inc is None and assets is None:
            continue

        if is_bank:
            net_rev = get_row_val(inc, dt, ["Total Revenue"])
            non_int_inc = get_row_val(inc, dt, ["Non Interest Income", "Total Non Interest Income"]) or 0.0
            int_exp_raw = get_row_val(inc, dt, ["Interest Expense", "Total Interest Expense"])
            int_inc_raw = get_row_val(inc, dt, ["Interest Income", "Total Interest Income"])
            nii_raw = get_row_val(inc, dt, ["Net Interest Income"])

            if net_rev is not None and non_int_inc != 0:
                gp = net_rev - non_int_inc
            else:
                gp = nii_raw if nii_raw is not None else net_rev

            # Fallback bank menengah (seperti BBTN) ketika Non Interest Income digabung di Total Revenue
            if non_int_inc == 0 and net_rev is not None and nii_raw is not None and net_rev > nii_raw and int_exp_raw is not None:
                rev = net_rev + abs(int_exp_raw)
            elif gp is not None and int_exp_raw is not None:
                rev = gp + abs(int_exp_raw)
            else:
                rev = int_inc_raw if int_inc_raw is not None else net_rev

            op_inc = get_row_val(inc, dt, ["Pretax Income", "Operating Income"])
        else:
            rev = get_row_val(inc, dt, ["Total Revenue", "Operating Revenue"])
            gp = get_row_val(inc, dt, ["Gross Profit"])
            op_inc = get_row_val(inc, dt, ["Operating Income"])

        ebitda = get_row_val(inc, dt, ["EBITDA", "Normalized EBITDA"])
        ebt = get_row_val(inc, dt, ["Pretax Income"])
        int_exp = get_row_val(inc, dt, ["Interest Expense", "Interest Expense Non Operating"])
        sga = get_row_val(inc, dt, ["Selling General And Administration"])
        da = get_row_val(cf, dt, ["Depreciation And Amortization", "Depreciation Amortization Depletion"])

        liab = get_row_val(bal, dt, ["Total Liabilities Net Minority Interest", "Total Liabilities"])
        eq = get_row_val(bal, dt, ["Stockholders Equity", "Common Stock Equity"])
        debt = get_row_val(bal, dt, ["Total Debt", "Long Term Debt"])
        cash = get_row_val(bal, dt, ["Cash And Cash Equivalents", "Cash Cash Equivalents And Short Term Investments"])
        rec = get_row_val(bal, dt, ["Accounts Receivable", "Receivables"])
        inv = get_row_val(bal, dt, ["Inventory"])
        curr_assets = get_row_val(bal, dt, ["Current Assets"])
        curr_liab = get_row_val(bal, dt, ["Current Liabilities"])
        non_curr_liab = get_row_val(bal, dt, ["Total Non Current Liabilities Net Minority Interest"])

        shares = get_row_val(bal, dt, ["Ordinary Shares Number", "Share Issued"]) or shares_tv

        eps = get_row_val(inc, dt, ["Basic EPS", "Diluted EPS"])
        if eps is not None:
            eps = round(eps * fx_mult, 2)
        elif net_inc is not None and shares and shares > 0:
            eps = round((net_inc * fx_mult) / shares, 2)

        bvps = None
        if eq is not None and shares and shares > 0:
            bvps = round((eq * fx_mult) / shares, 2)

        cfo = get_row_val(cf, dt, ["Operating Cash Flow", "Cash Flowsfromusedin Operating Activities Direct", "Cash Flow From Continuing Operating Activities"])
        cfi = get_row_val(cf, dt, ["Investing Cash Flow", "Cash Flowsfromusedin Investing Activities Direct"])
        cff = get_row_val(cf, dt, ["Financing Cash Flow", "Cash Flowsfromusedin Financing Activities Direct"])
        capex = get_row_val(cf, dt, ["Capital Expenditure", "Purchase Of PPE"])
        fcf = get_row_val(cf, dt, ["Free Cash Flow"])
        if fcf is None and cfo is not None and capex is not None:
            fcf = cfo + capex if capex < 0 else cfo - capex

        rows.append({
            "kode": ticker,
            "period_type": period_type,
            "period": p_str if period_type == "Quarterly" else "FY",
            "year": y,
            "quarter": q if period_type == "Quarterly" else None,
            "currency": "IDR",
            "unit": "billion",
            "revenue": to_billion(rev, fx_mult),
            "gross_profit": to_billion(gp, fx_mult),
            "operating_profit": to_billion(op_inc, fx_mult),
            "general_admin_expenses": to_billion(abs(sga) if sga is not None else None, fx_mult),
            "ebitda": to_billion(ebitda, fx_mult),
            "profit_before_tax": to_billion(ebt, fx_mult),
            "interest_expense": to_billion(abs(int_exp) if int_exp is not None else None, fx_mult),
            "depreciation": to_billion(da, fx_mult),
            "da_total": to_billion(da, fx_mult),
            "net_profit": to_billion(net_total, fx_mult),
            "net_profit_parent": to_billion(net_inc, fx_mult),
            "eps": eps,
            "total_assets": to_billion(assets, fx_mult),
            "cash_and_equivalents": to_billion(cash, fx_mult),
            "receivables": to_billion(rec, fx_mult),
            "inventory": to_billion(inv, fx_mult),
            "current_assets": to_billion(curr_assets, fx_mult),
            "total_liabilities": to_billion(liab, fx_mult),
            "short_term_liabilities": to_billion(curr_liab, fx_mult),
            "long_term_liabilities": to_billion(non_curr_liab, fx_mult),
            "interest_bearing_debt": to_billion(debt, fx_mult),
            "total_equity": to_billion(eq, fx_mult),
            "bvps": bvps,
            "operating_cash_flow": to_billion(cfo, fx_mult),
            "investing_cash_flow": to_billion(cfi, fx_mult),
            "financing_cash_flow": to_billion(cff, fx_mult),
            "capex": to_billion(capex, fx_mult),
            "free_cash_flow": to_billion(fcf, fx_mult),
            "market_cap": round(mc_tv / 1e9, 2) if mc_tv else None,
            "shares_outstanding": int(shares) if shares else None,
            "validation_status": "Verified",
            "data_source": "yfinance_tv",
        })

    return rows


def upsert_financial_row(cursor, row: dict):
    now_str = datetime.datetime.now().strftime("%Y-%m-%d %H:%M:%S")
    if row["period_type"] == "Quarterly":
        cursor.execute(
            "SELECT id FROM emiten_financials WHERE kode=%s AND period_type='Quarterly' AND year=%s AND quarter=%s LIMIT 1",
            (row["kode"], row["year"], row["quarter"])
        )
    else:
        cursor.execute(
            "SELECT id FROM emiten_financials WHERE kode=%s AND period_type='Annual' AND year=%s LIMIT 1",
            (row["kode"], row["year"])
        )
    existing = cursor.fetchone()

    cols = [k for k in row.keys() if k not in ("kode", "period_type", "year", "quarter")]
    if existing:
        row_id = existing[0]
        set_clause = ", ".join([f"`{c}`=%s" for c in cols]) + ", `updated_at`=%s"
        vals = [row[c] for c in cols] + [now_str, row_id]
        cursor.execute(f"UPDATE emiten_financials SET {set_clause} WHERE id=%s", vals)
    else:
        all_cols = list(row.keys()) + ["created_at", "updated_at"]
        placeholders = ", ".join(["%s"] * len(all_cols))
        col_str = ", ".join([f"`{c}`" for c in all_cols])
        vals = list(row.values()) + [now_str, now_str]
        cursor.execute(f"INSERT INTO emiten_financials ({col_str}) VALUES ({placeholders})", vals)


def main():
    parser = argparse.ArgumentParser(description="0-Token Fundamental Sync (TradingView + yfinance)")
    parser.add_argument("--ticker", help="Filter kode emiten dipisah koma (misal: BBCA,ADRO,ASII)")
    parser.add_argument("--limit", type=int, default=0, help="Batasi jumlah emiten untuk pengujian")
    parser.add_argument("--sleep", type=float, default=0.6, help="Jeda antar emiten dalam detik")
    args = parser.parse_args()

    base_dir = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
    conn = get_db_connection(base_dir)
    cursor = conn.cursor()

    print("[1/3] Mengambil snapshot rasio TTM seluruh BEI dari TradingView Scanner (0 Token)...")
    tv_map = fetch_tradingview_snapshot()
    print(f"      Berhasil memuat {len(tv_map)} emiten dari TradingView.")

    usd_idr_rate = fetch_usd_idr_rate()
    print(f"      Kurs USD/IDR aktif terdeteksi: Rp {usd_idr_rate:,.2f}")

    if args.ticker:
        tickers = [t.strip().upper() for t in args.ticker.split(",") if t.strip()]
    else:
        cursor.execute("SELECT code FROM master_stocks WHERE code IS NOT NULL AND code != '' ORDER BY code ASC")
        tickers = [r[0].strip().upper() for r in cursor.fetchall()]

    if args.limit > 0:
        tickers = tickers[:args.limit]

    total = len(tickers)
    print(f"[2/3] Memulai sinkronisasi {total} emiten (Currency Auto-Convert + Bank Alignment)...")

    ok_count = 0
    err_count = 0
    rows_upserted = 0
    now_str = datetime.datetime.now().strftime("%Y-%m-%d %H:%M:%S")

    for idx, t_up in enumerate(tickers, 1):
        tv = tv_map.get(t_up, {})
        shares_tv = clean_num(tv.get("total_shares_outstanding_fundamental"))
        mc_tv = clean_num(tv.get("market_cap_basic"))

        # Update master_stocks snapshot rasio dari TradingView
        if tv:
            eps_ttm = clean_num(tv.get("earnings_per_share_basic_ttm"))
            roe_tv = clean_num(tv.get("return_on_equity"))
            per_tv = clean_num(tv.get("price_earnings_ttm"))
            pbv_tv = clean_num(tv.get("price_book_fq"))
            der_tv = clean_num(tv.get("debt_to_equity"))
            close_tv = clean_num(tv.get("close"))
            bv_tv = round(close_tv / pbv_tv, 4) if (close_tv and pbv_tv and pbv_tv > 0) else None
            cursor.execute(
                """
                UPDATE master_stocks
                SET eps = COALESCE(%s, eps),
                    book_value = COALESCE(%s, book_value),
                    roe = COALESCE(%s, roe),
                    avg_per = COALESCE(%s, avg_per),
                    avg_pbv = COALESCE(%s, avg_pbv),
                    avg_der = COALESCE(%s, avg_der),
                    updated_at = %s
                WHERE code = %s
                """,
                (
                    round(eps_ttm, 4) if eps_ttm is not None else None,
                    bv_tv,
                    round(roe_tv, 4) if roe_tv is not None else None,
                    round(per_tv, 4) if per_tv is not None else None,
                    round(pbv_tv, 4) if pbv_tv is not None else None,
                    round(der_tv, 4) if der_tv is not None else None,
                    now_str,
                    t_up,
                ),
            )

        try:
            stock = yf.Ticker(f"{t_up}.JK")
            fin_curr = "IDR"
            try:
                info = stock.info or {}
                fin_curr = str(info.get("financialCurrency") or "IDR").upper()
            except Exception:
                pass

            fx_mult = usd_idr_rate if fin_curr == "USD" else 1.0

            q_rows = extract_statement_rows(
                t_up,
                stock.quarterly_income_stmt,
                stock.quarterly_balance_sheet,
                stock.quarterly_cashflow,
                "Quarterly",
                fx_mult,
                shares_tv,
                mc_tv,
            )
            a_rows = extract_statement_rows(
                t_up,
                stock.income_stmt,
                stock.balance_sheet,
                stock.cashflow,
                "Annual",
                fx_mult,
                shares_tv,
                mc_tv,
            )

            for r in q_rows + a_rows:
                upsert_financial_row(cursor, r)
                rows_upserted += 1

            conn.commit()
            ok_count += 1
            curr_tag = f" [USD->IDR x{usd_idr_rate:,.0f}]" if fin_curr == "USD" else ""
            print(f"  [{idx}/{total}] {t_up}{curr_tag}: {len(q_rows)} kuartal, {len(a_rows)} tahunan OK", flush=True)
        except Exception as e:
            conn.rollback()
            err_count += 1
            print(f"  [{idx}/{total}] {t_up} ERROR: {e}", flush=True)

        if idx < total:
            time.sleep(args.sleep)

    cursor.close()
    conn.close()
    print(f"\n[3/3] Selesai! Emiten Sukses: {ok_count}/{total}, Error: {err_count}, Total Baris Diperbarui: {rows_upserted}")


if __name__ == "__main__":
    main()
