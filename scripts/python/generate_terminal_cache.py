"""
generate_terminal_cache.py — Engine Sinkronisasi P/E Harian & Sektor Avenir Terminal
Menghasilkan:
1. storage/app/cache_eps.json (Mapping EPS point-in-time per emiten)
2. storage/app/pe_sektor_harian.csv (Deret P/E harian pasar, sektor, dan sub-industri)
"""

import sys, os, glob, csv, re, json, datetime, collections
import argparse
import numpy as np
import pandas as pd
import pymysql
import warnings
warnings.filterwarnings("ignore")

MONTHS = {m: i for i, m in enumerate(["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"], 1)}
FDR_COLS = ["No", "Sector", "SubCode", "SubInd", "Code", "Name", "Sharia", "FSDate", "FYE", "Type", "Opinion",
            "Assets", "Liab", "Equity", "Sales", "EBT", "Profit", "ProfitAttr", "EPS", "BV", "PE", "PBV",
            "DE", "ROA", "ROE", "NPM"]

SEKTOR_NAME_MAP = {
    "A": "Energy", "B": "Basic Materials", "C": "Industrials",
    "D": "Consumer Non-Cyclicals", "E": "Consumer Cyclicals", "F": "Healthcare",
    "G": "Financials", "H": "Properties & Real Estate", "I": "Technology",
    "J": "Infrastructure", "K": "Transportation & Logistics"
}

def month_of(path):
    m = re.search(r"(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[ _-]+(\d{4})", os.path.basename(path))
    return f"{m.group(2)}-{MONTHS[m.group(1)]:02d}" if m else None

def group_by_month(paths):
    out = {}
    for p in paths:
        k = month_of(p)
        if k: out.setdefault(k, []).append(p)
    return {k: sorted(v)[-1] for k, v in out.items()}

def get_db_connection():
    return pymysql.connect(
        host=os.environ.get("AVENIR_DB_HOST", "127.0.0.1"),
        port=int(os.environ.get("AVENIR_DB_PORT", 3306)),
        user=os.environ.get("AVENIR_DB_USER", "user_avenir"),
        password=os.environ.get("AVENIR_DB_PASS", "DemiAllah@1"),
        database=os.environ.get("AVENIR_DB_NAME", "db_avenir_live")
    )

def main():
    ap = argparse.ArgumentParser(description="Pembangun Cache Valuasi & Sektor Avenir Terminal")
    ap.add_argument("--fdr-dir", help="folder file Financial Data and Ratio bulanan IDX (opsional)")
    ap.add_argument("--summary-dir", help="folder file Summary Financial Ratio by Industry (opsional)")
    ap.add_argument("--start", default="2021-01-01")
    ap.add_argument("--eps-rupiah", help="EPS kumulatif emiten pelapor dolar dalam rupiah: {kode: {\"2026-3\": eps atau null}}, ditulis terminal:build-data")
    args = ap.parse_args()

    base_storage = os.path.join(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))), "storage", "app")
    os.makedirs(base_storage, exist_ok=True)
    cache_eps_path = os.path.join(base_storage, "cache_eps.json")
    pe_sektor_path = os.path.join(base_storage, "pe_sektor_harian.csv")

    # EPS pelapor dolar di emiten_financials bisa dalam dolar, jadi yang dipakai hasil penentu mata uang yang sama dengan Fundamental.
    eps_rupiah = {}
    if args.eps_rupiah:
        with open(args.eps_rupiah) as f:
            eps_rupiah = json.load(f) or {}
    # Periode yang barisnya berisi laporan emiten lain. EPS terakhir sebelum periode itu yang berlaku.
    lewati = eps_rupiah.pop("_lewati", {})

    eps_dict = collections.defaultdict(dict)
    master_sector_map = {}
    master_sub_map = {}
    master_subcode_map = {}

    # 1. Muat data dari file Excel FDR jika ada
    fdr_dir = args.fdr_dir or os.path.join(base_storage, "private", "financial-ratios-uploads")
    fdr_files = group_by_month(glob.glob(os.path.join(fdr_dir, "*Financial*Data*Ratio*.xls*")))
    if not fdr_files:
        fdr_files = group_by_month(glob.glob(os.path.join(base_storage, "*Financial*Data*.xls*")))

    for month, path in sorted(fdr_files.items()):
        try:
            df = pd.read_excel(path, header=None, skiprows=5).iloc[:, 1:27]
            df.columns = FDR_COLS
            df = df[df["Code"].notna()].copy()
            for _, r in df.iterrows():
                code = str(r["Code"]).strip().upper()
                try:
                    e = float(r["EPS"])
                    if np.isfinite(e):
                        # EPS di FDR terbitan IDX sudah merupakan Trailing EPS (12-bulan), gunakan apa adanya
                        eps_dict[code][month] = round(e, 2)
                except:
                    pass
                if pd.notna(r["Sector"]):
                    master_sector_map[code] = str(r["Sector"]).strip()
                if pd.notna(r["SubInd"]):
                    master_sub_map[code] = str(r["SubInd"]).strip()
                if pd.notna(r["SubCode"]):
                    master_subcode_map[code] = str(r["SubCode"]).strip()
        except Exception as ex:
            print(f"Peringatan: Gagal membaca {path}: {ex}")

    # 2. Muat/Tambahkan EPS dari DB MySQL emiten_financials jika belum ada di FDR
    try:
        conn = get_db_connection()
        db_fin = pd.read_sql("""
            SELECT kode, year, quarter, period_type, eps, net_profit_parent, net_profit, shares_outstanding 
            FROM emiten_financials 
            WHERE kode IS NOT NULL 
            ORDER BY year ASC, quarter ASC
        """, conn)
        
        # Hitung Annualized / 12-Month basis EPS per emiten dari database
        for kode, group in db_fin.groupby("kode"):
            kode_clean = str(kode).strip().upper().replace('.JK', '')
            for _, row in group.iterrows():
                y = int(row["year"])
                q_raw = str(row["quarter"]).strip() if pd.notna(row["quarter"]) else "Tahunan"
                q_num = 4
                if "Q1" in q_raw or "TW1" in q_raw or q_raw == "I": q_num = 1
                elif "Q2" in q_raw or "TW2" in q_raw or q_raw == "II": q_num = 2
                elif "Q3" in q_raw or "TW3" in q_raw or q_raw == "III": q_num = 3
                elif "Q4" in q_raw or "TW4" in q_raw or q_raw == "IV" or "Tahunan" in q_raw or "FY" in q_raw: q_num = 4

                if row["period_type"] == "Quarterly" and f"{y}-{q_num}" in lewati.get(kode_clean, []):
                    continue

                eps_baris = row["eps"]
                if kode_clean in eps_rupiah:
                    eps_baris = eps_rupiah[kode_clean].get(f"{y}-{q_num}")

                m_str = f"{y}-03" if q_num == 1 else (f"{y}-06" if q_num == 2 else (f"{y}-09" if q_num == 3 else f"{y}-12"))
                
                # Jika emiten punya EPS riil (disimpan apa adanya, termasuk nilai negatif jika rugi)
                if pd.notna(eps_baris) and np.isfinite(float(eps_baris)):
                    raw_eps = float(eps_baris)
                    if m_str not in eps_dict[kode_clean]:
                        # Annualisasi EPS kuartal interim ke basis 12-bulan agar P/E konsisten sepanjang tahun
                        ann_factor = 1.0
                        if q_num == 1:
                            ann_factor = 4.0
                        elif q_num == 2:
                            ann_factor = 2.0
                        elif q_num == 3:
                            ann_factor = 4.0 / 3.0
                        
                        eps_dict[kode_clean][m_str] = round(raw_eps * ann_factor, 2)
        
        # Ambil metadata sektor dari master_stocks jika belum terisi
        ms = pd.read_sql("SELECT code, sector, sub_industry, sub_industry_code FROM master_stocks WHERE code IS NOT NULL", conn)
        for _, r in ms.iterrows():
            c = str(r["code"]).strip().upper()
            if c not in master_sector_map and pd.notna(r["sector"]):
                master_sector_map[c] = str(r["sector"]).strip()
            if c not in master_sub_map and pd.notna(r["sub_industry"]):
                master_sub_map[c] = str(r["sub_industry"]).strip()
            if c not in master_subcode_map and pd.notna(r["sub_industry_code"]):
                master_subcode_map[c] = str(r["sub_industry_code"]).strip()

    except Exception as ex:
        # Hasil lama dibiarkan, daripada diganti dengan yang tidak lengkap.
        sys.exit(f"Database tidak terbaca: {ex}")

    # Simpan cache_eps.json
    with open(cache_eps_path, "w") as f:
        json.dump(eps_dict, f, indent=2)
    print(f"[1/2] Berhasil menyimpan {cache_eps_path} ({len(eps_dict)} emiten)")

    # 3. Hitung P/E Sektor, Sub-Industri, dan Pasar Harian
    try:
        conn = get_db_connection()
        # EPS yang berlaku di satu bulan adalah EPS terakhir sampai bulan itu.
        nomor = lambda b: int(b[:4]) * 12 + int(b[5:7])
        eps_df = pd.DataFrame([(nomor(b), k, float(e)) for k, d in eps_dict.items() for b, e in d.items()], columns=["bulan", "kode", "eps"]).astype({"bulan": "int64"}).sort_values("bulan", kind="stable")

        def harga(tahun):
            """Dibaca per tahun, supaya memorinya tetap kecil di server."""
            px_df = pd.read_sql("""
                SELECT kode, date, close, listed_shares, weight_for_index 
                FROM stock_prices 
                WHERE date >= %s AND date >= %s AND date < %s AND close > 0 AND kode IS NOT NULL 
                ORDER BY date ASC
            """, conn, params=(args.start, f"{tahun}-01-01", f"{tahun + 1}-01-01"))
            if px_df.empty:
                return px_df
            px_df["kode"] = px_df["kode"].astype(str).str.strip().str.upper()
            px_df["date"] = pd.to_datetime(px_df["date"])
            px_df["close"] = px_df["close"].astype(float)
            px_df["bulan"] = (px_df["date"].dt.year * 12 + px_df["date"].dt.month).astype("int64")

            # Free float shares (Weight For Index, fallback listed shares)
            ff_col = pd.to_numeric(px_df["weight_for_index"], errors="coerce")
            ls_col = pd.to_numeric(px_df["listed_shares"], errors="coerce")
            px_df["ff"] = ff_col.fillna(ls_col).fillna(1.0)
            px_df.loc[px_df["ff"] <= 0, "ff"] = 1.0

            # Map sektor dan subsektor
            px_df["sector"] = px_df["kode"].map(master_sector_map)
            px_df["subcode"] = px_df["kode"].map(master_subcode_map)
            px_df["subname"] = px_df["kode"].map(master_sub_map)
            return pd.merge_asof(px_df.drop(columns=["listed_shares", "weight_for_index"]), eps_df, on="bulan", by="kode")

        def pe_kelompok(df, kunci):
            """
            P/E agregat free float per kelompok (Bloomberg / Morningstar Harmonic Capped Mean), sekaligus untuk semua hari dan kelompok di df.
            Bobot satu emiten paling besar 15% agar mega-cap tunggal tidak memonopoli agregat. Hasilnya (kunci, P/E, jumlah emiten).
            """
            v = df[(df["eps"] > 0) & (df["close"] > 0) & (df["ff"] > 0)]
            v = v.assign(ind_pe=(v["close"] / v["eps"]).clip(lower=2.0, upper=65.0), mc=v["close"] * v["ff"])
            v["bobot"] = (v["mc"] / v.groupby(kunci)["mc"].transform("sum")).clip(upper=0.15)
            v["balik"] = v["bobot"] / v["ind_pe"]
            g = v.groupby(kunci).agg(bobot=("bobot", "sum"), balik=("balik", "sum"), n=("bobot", "size"))
            for k, bobot, balik, n in zip(g.index, g["bobot"], g["balik"], g["n"]):
                pe = round(float(bobot / balik), 2) if balik > 0 else 0
                if 2.0 <= pe <= 50.0:
                    yield k, pe, int(n)

        # Ekspor CSV pe_sektor_harian.csv
        raw_series = collections.defaultdict(dict)
        n_series = collections.defaultdict(dict)
        dates = []
        print("Menghitung agregat P/E Free Float...")

        def catat(kelompok, jenis, tanggal, pe, n):
            raw_series[(kelompok, jenis)][tanggal] = pe
            n_series[(kelompok, jenis)][tanggal] = n

        for tahun in range(int(args.start[:4]), datetime.date.today().year + 1):
            df = harga(tahun)
            if df.empty:
                continue
            hari = {t: t.strftime("%Y-%m-%d") for t in df["date"].drop_duplicates()}
            dates.extend(hari)
            for t, pe, n in pe_kelompok(df, "date"):
                catat("PASAR", "pasar", hari[t], pe, n)
            for (t, sektor), pe, n in pe_kelompok(df, ["date", "sector"]):
                if str(sektor).strip():
                    catat(str(sektor).strip(), "sektor", hari[t], pe, n)
            # Sub-industri dicatat dengan kode dan namanya
            nama = df.groupby(["date", "subcode"])["subname"].first()
            for (t, kode), pe, n in pe_kelompok(df, ["date", "subcode"]):
                if not str(kode).strip():
                    continue
                catat(str(kode).strip(), "subindustri", hari[t], pe, n)
                sub = nama.get((t, kode))
                if isinstance(sub, str) and sub and sub != kode:
                    catat(sub.strip(), "subindustri", hari[t], pe, n)
            del df

        conn.close()

        # Terapkan EMA-10 smoothing pada deret waktu harian untuk menghilangkan cliff-jumps antar kuartal
        rows = []
        d_str_list = [pd.Timestamp(dt).strftime("%Y-%m-%d") for dt in dates]
        for (kelompok, jenis), date_dict in raw_series.items():
            vals = []
            for d in d_str_list:
                vals.append(date_dict.get(d, np.nan))
            s = pd.Series(vals, index=d_str_list).ffill().bfill()
            # EMA-10 filter
            s_ema = s.ewm(span=10, adjust=False).mean()
            for d, val in s_ema.items():
                if np.isfinite(val) and val > 0:
                    cnt = n_series[(kelompok, jenis)].get(d, 10)
                    rows.append([d, kelompok, jenis, round(float(val), 2), cnt])

        # Tulis pe_sektor_harian.csv
        with open(pe_sektor_path + ".baru", "w", newline="") as f:
            w = csv.writer(f)
            w.writerow(["tanggal", "kelompok", "jenis", "pe", "jumlah_emiten"])
            w.writerows(rows)
        os.replace(pe_sektor_path + ".baru", pe_sektor_path)

        print(f"[2/2] Berhasil menyimpan {pe_sektor_path} ({len(rows)} baris kalkulasi harian)")

    except Exception as ex:
        sys.exit(f"Error saat menghitung agregat sektor harian: {ex}")

if __name__ == "__main__":
    main()
