
"""
generate_terminal_cache.py — Engine Sinkronisasi P/E Harian & Sektor Avenir Terminal
Menghasilkan:
1. storage/app/cache_eps.json (Mapping EPS point-in-time per emiten)
2. storage/app/pe_sektor_harian.csv (Deret P/E harian pasar, sektor, dan sub-industri)
"""

import sys, os, glob, csv, re, json, datetime, collections, tempfile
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

def load_env(env_path):
    env = {}
    if os.path.exists(env_path):
        with open(env_path, "r", encoding="utf-8") as f:
            for line in f:
                line = line.strip()
                if not line or line.startswith("#") or "=" not in line:
                    continue
                k, v = line.split("=", 1)
                env[k.strip()] = v.strip().strip('"').strip("'")
    return env


def _resolve_db_config(root=None):
    """Ambil konfigurasi DB dari .env Laravel (DB_*), lalu environment (AVENIR_DB_*).
    Gagal dengan pesan jelas bila user/nama database/sandi tak ada."""
    if root is None:
        root = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
    env = load_env(os.path.join(root, ".env"))
    def pick(k_env, k_proc, default=None):
        return env.get(k_env) or os.environ.get(k_proc, default)
    host = pick("DB_HOST", "AVENIR_DB_HOST", "127.0.0.1")
    port = int(pick("DB_PORT", "AVENIR_DB_PORT", "3306"))
    user = pick("DB_USERNAME", "AVENIR_DB_USER")
    database = pick("DB_DATABASE", "AVENIR_DB_NAME")
    password = env.get("DB_PASSWORD") or os.environ.get("AVENIR_DB_PASS")
    kurang = [n for n, v in [("DB_USERNAME/AVENIR_DB_USER", user),
                             ("DB_DATABASE/AVENIR_DB_NAME", database),
                             ("DB_PASSWORD/AVENIR_DB_PASS", password)] if not v]
    if kurang:
        raise SystemExit(
            "Konfigurasi database tak lengkap: " + ", ".join(kurang) +
            ". Isi .env Laravel (DB_*) atau environment AVENIR_DB_*."
        )
    return host, port, user, password, database


def get_db_connection():
    host, port, user, password, database = _resolve_db_config()
    return pymysql.connect(host=host, port=port, user=user, password=password, database=database)

def main():
    ap = argparse.ArgumentParser(description="Pembangun Cache Valuasi & Sektor Avenir Terminal")
    ap.add_argument("--fdr-dir", help="folder file Financial Data and Ratio bulanan IDX (opsional)")
    ap.add_argument("--summary-dir", help="folder file Summary Financial Ratio by Industry (opsional)")
    ap.add_argument("--start", default="2021-01-01")
    args = ap.parse_args()

    base_storage = os.path.join(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))), "storage", "app")
    os.makedirs(base_storage, exist_ok=True)
    cache_eps_path = os.path.join(base_storage, "cache_eps.json")
    pe_sektor_path = os.path.join(base_storage, "pe_sektor_harian.csv")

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

                m_str = f"{y}-03" if q_num == 1 else (f"{y}-06" if q_num == 2 else (f"{y}-09" if q_num == 3 else f"{y}-12"))
                
                # Jika emiten punya EPS riil (disimpan apa adanya, termasuk nilai negatif jika rugi)
                if pd.notna(row["eps"]) and np.isfinite(float(row["eps"])):
                    raw_eps = float(row["eps"])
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
        print(f"Gagal membaca data keuangan dari database: {ex}", file=sys.stderr)
        sys.exit(1)

    # Jangan timpa cache lama dengan data kosong.
    if not eps_dict:
        print("Data EPS kosong dari database; cache lama tidak diubah.", file=sys.stderr)
        sys.exit(1)

    # 3. Hitung P/E Sektor, Sub-Industri, dan Pasar Harian
    try:
        conn = get_db_connection()
        print("Mengambil data harga harian dari stock_prices...")
        px_df = pd.read_sql(f"""
            SELECT kode, date, close, listed_shares, weight_for_index 
            FROM stock_prices 
            WHERE date >= '{args.start}' AND close > 0 AND kode IS NOT NULL 
            ORDER BY date ASC
        """, conn)
        conn.close()

        px_df["kode"] = px_df["kode"].astype(str).str.strip().str.upper()
        px_df["date"] = pd.to_datetime(px_df["date"])
        px_df["month"] = px_df["date"].dt.strftime("%Y-%m")

        # Free float shares (Weight For Index, fallback listed shares)
        ff_col = pd.to_numeric(px_df["weight_for_index"], errors="coerce")
        ls_col = pd.to_numeric(px_df["listed_shares"], errors="coerce")
        px_df["ff"] = ff_col.fillna(ls_col).fillna(1.0)
        px_df.loc[px_df["ff"] <= 0, "ff"] = 1.0

        # Map sektor dan subsektor
        px_df["sector"] = px_df["kode"].map(master_sector_map)
        px_df["subcode"] = px_df["kode"].map(master_subcode_map)
        px_df["subname"] = px_df["kode"].map(master_sub_map)

        # Cari EPS berlaku point-in-time apa adanya
        def find_eps(row):
            k = row["kode"]
            m = row["month"]
            d_eps = eps_dict.get(k, {})
            avail = [b for b in d_eps if b <= m]
            if avail:
                return d_eps[max(avail)]
            return np.nan

        px_df["eps"] = px_df.apply(find_eps, axis=1)

        # Helper kalkulasi P/E Agregat Free Float Standard Institusi (Bloomberg / Morningstar Harmonic Capped Mean)
        def calc_ff_pe(sub_df):
            v = sub_df[(sub_df["eps"] > 0) & (sub_df["close"] > 0) & (sub_df["ff"] > 0)].copy()
            if v.empty:
                return None, 0
            v["ind_pe"] = (v["close"] / v["eps"]).clip(lower=2.0, upper=65.0)
            v["mc"] = v["close"] * v["ff"]
            tot_mc = v["mc"].sum()
            if tot_mc <= 0:
                return None, 0
            # Cap bobot konstituen maksimal 15% agar mega-cap tunggal tidak memonopoli agregat
            v["weight"] = (v["mc"] / tot_mc).clip(upper=0.15)
            v["weight"] = v["weight"] / v["weight"].sum()
            
            # Harmonic Mean: 1 / Sum(weight / PE)
            inv_sum = (v["weight"] / v["ind_pe"]).sum()
            if inv_sum > 0:
                res_pe = round(float(1.0 / inv_sum), 2)
                return (res_pe if 2.0 <= res_pe <= 50.0 else None), len(v)
            return None, 0

        # Ekspor CSV pe_sektor_harian.csv
        raw_series = collections.defaultdict(dict)
        n_series = collections.defaultdict(dict)
        dates = sorted(px_df["date"].unique())
        print(f"Menghitung agregat P/E Free Float untuk {len(dates)} hari bursa...")

        for dt in dates:
            d_str = pd.Timestamp(dt).strftime("%Y-%m-%d")
            day_df = px_df[px_df["date"] == dt]
            
            # Pasar: P/E Agregat Free Float
            mkt_pe, mkt_n = calc_ff_pe(day_df)
            if mkt_pe is not None:
                raw_series[("PASAR", "pasar")][d_str] = mkt_pe
                n_series[("PASAR", "pasar")][d_str] = mkt_n

            # Sektor (Level 1): Terpisah independen
            for sec, g_sec in day_df.groupby("sector"):
                if pd.isna(sec) or not str(sec).strip(): continue
                sec_pe, sec_n = calc_ff_pe(g_sec)
                if sec_pe is not None:
                    raw_series[(str(sec).strip(), "sektor")][d_str] = sec_pe
                    n_series[(str(sec).strip(), "sektor")][d_str] = sec_n

            # Sub-Industri (Level 4): Terpisah independen
            for subcode, g_sub in day_df.groupby("subcode"):
                if pd.isna(subcode) or not str(subcode).strip(): continue
                sub_pe, sub_n = calc_ff_pe(g_sub)
                if sub_pe is not None:
                    raw_series[(str(subcode).strip(), "subindustri")][d_str] = sub_pe
                    n_series[(str(subcode).strip(), "subindustri")][d_str] = sub_n
                    subname = g_sub["subname"].dropna().iloc[0] if not g_sub["subname"].dropna().empty else None
                    if subname and subname != subcode:
                        raw_series[(str(subname).strip(), "subindustri")][d_str] = sub_pe
                        n_series[(str(subname).strip(), "subindustri")][d_str] = sub_n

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

    except Exception as ex:
        print(f"Gagal menghitung agregat P/E harian dari database: {ex}", file=sys.stderr)
        sys.exit(1)

    # Tulis atomik: ganti file lama HANYA bila kedua langkah berhasil dan isinya tidak kosong.
    if not rows:
        print("Agregat P/E harian kosong; file lama tidak diubah.", file=sys.stderr)
        sys.exit(1)

    def _tulis_atomik(path, tulis_fn):
        folder = os.path.dirname(path) or "."
        fd, tmp = tempfile.mkstemp(dir=folder, suffix=".tmp")
        try:
            with os.fdopen(fd, "w", newline="") as f:
                tulis_fn(f)
            # mkstemp membuat berkas 0600; samakan izin dengan berkas lama (atau 0644)
            # supaya pengguna situs tetap bisa membacanya walau skrip dijalankan akun lain.
            try:
                izin = os.stat(path).st_mode & 0o777
            except OSError:
                izin = 0o644
            os.chmod(tmp, izin)
            os.replace(tmp, path)
        except Exception:
            try:
                os.unlink(tmp)
            except OSError:
                pass
            raise

    _tulis_atomik(cache_eps_path, lambda f: json.dump(eps_dict, f, indent=2))

    def _tulis_csv(f):
        w = csv.writer(f)
        w.writerow(["tanggal", "kelompok", "jenis", "pe", "jumlah_emiten"])
        w.writerows(rows)

    _tulis_atomik(pe_sektor_path, _tulis_csv)
    print(f"[1/2] cache_eps.json tersimpan ({len(eps_dict)} emiten)")
    print(f"[2/2] pe_sektor_harian.csv tersimpan ({len(rows)} baris kalkulasi harian)")

if __name__ == "__main__":
    main()
