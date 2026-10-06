"""
Grafik P/E harian emiten vs sub-industri, sektor, dan IHSG (dua versi: gelap dan institusi).

Sumber data
- EPS, sektor, sub-industri, dan anggota grup: file "Financial Data and Ratio" bulanan IDX (xlsx).
- P/E sektor dan pasar bulanan: file "Summary Financial Ratio by Industry" IDX (xlsx).
  Bulan yang tidak punya file Summary dihitung dari median P/E emiten di Financial Data and Ratio,
  lalu dikalibrasi ke angka IDX memakai bulan-bulan yang tumpang tindih.
- Harga penutupan harian dan listed shares: tabel stock_prices di basis data Avenir (MySQL),
  atau CSV dengan kolom kode,date,close,listed_shares.
- IHSG harian: CSV ekspor Investing (kolom Date dan Price). Bila tidak ada, dipakai indeks
  kapitalisasi seluruh saham yang ada di sumber harga.

Metode
- P/E emiten harian = harga penutupan / EPS bulan berjalan dari Financial Data and Ratio.
  EPS negatif tetap dipakai apa adanya (P/E negatif ditampilkan).
- P/E sub-industri harian = median P/E anggota sub-industri dengan EPS > 0 dan P/E 1 sampai 300.
- P/E sektor dan IHSG harian = P/E bulanan x (indeks hari itu / indeks akhir bulan).
- Kisaran wajar = rata-rata terpangkas 10% dari P/E positif +/- 1 sigma (sigma terpangkas / 0,70).

Pemakaian
    pip install pandas numpy matplotlib openpyxl pymysql
    python pe_harian_avenir.py --ticker ADMG --fdr-dir ./fdr --summary-dir ./summary \
        --ihsg-csv "./Jakarta Stock Exchange Composite Index Historical Data.csv" --start 2024-01-01
    # tanpa basis data:
    python pe_harian_avenir.py --ticker ADMG --fdr-dir ./fdr --summary-dir ./summary --prices-csv harga.csv

Koneksi MySQL dibaca dari variabel lingkungan AVENIR_DB_HOST, AVENIR_DB_PORT, AVENIR_DB_USER,
AVENIR_DB_PASS, AVENIR_DB_NAME (default db_avenir_live).
"""
import argparse, glob, json, logging, os, re, warnings
import numpy as np
import pandas as pd
import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt
import matplotlib.dates as mdates

warnings.filterwarnings("ignore")
logging.getLogger("matplotlib.font_manager").setLevel(logging.ERROR)
MONTHS = {m: i for i, m in enumerate(["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"], 1)}
FDR_COLS = ["No", "Sector", "SubCode", "SubInd", "Code", "Name", "Sharia", "FSDate", "FYE", "Type", "Opinion",
            "Assets", "Liab", "Equity", "Sales", "EBT", "Profit", "ProfitAttr", "EPS", "BV", "PE", "PBV",
            "DE", "ROA", "ROE", "NPM"]


# ----------------------------------------------------------------- pembaca file IDX
def month_of(path):
    """'Financial_Data_and_Ratio_-_Aug_2026_1.xlsx' atau '... - Aug 2026.xlsx' -> '2026-08'."""
    m = re.search(r"(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[ _-]+(\d{4})", os.path.basename(path))
    return f"{m.group(2)}-{MONTHS[m.group(1)]:02d}" if m else None


def group_by_month(paths):
    out = {}
    for p in paths:
        k = month_of(p)
        if k:
            out.setdefault(k, []).append(p)
    return {k: sorted(v)[-1] for k, v in out.items()}  # bila ada dua file di bulan yang sama, pakai yang terakhir


def load_fdr(fdr_dir):
    """Gabungkan semua Financial Data and Ratio bulanan jadi satu tabel panjang."""
    files = group_by_month(glob.glob(os.path.join(fdr_dir, "*Financial*Data*Ratio*.xls*")))
    frames = []
    for month, path in sorted(files.items()):
        df = pd.read_excel(path, header=None, skiprows=5).iloc[:, 1:27]
        df.columns = FDR_COLS
        df = df[df["Code"].notna() & df["Sector"].notna()].copy()
        for c in ["EPS", "PE", "PBV", "ProfitAttr", "BV"]:
            df[c] = pd.to_numeric(df[c], errors="coerce")
        df["month"] = month
        frames.append(df[["month", "Code", "Name", "Sector", "SubCode", "SubInd", "FSDate", "EPS", "PE"]])
    if not frames:
        raise SystemExit("File Financial Data and Ratio tidak ditemukan di " + fdr_dir)
    return pd.concat(frames, ignore_index=True)


def load_summary(summary_dir, sector_name):
    """P/E sektor dan Market PER bulanan dari Summary Financial Ratio by Industry."""
    files = group_by_month(glob.glob(os.path.join(summary_dir, "*Summary*Financial*Ratio*.xls*")))
    sec, mkt = {}, {}
    for month, path in files.items():
        s = pd.read_excel(path, header=None)
        for _, r in s.iterrows():
            label = str(r[1]).strip()
            if re.match(r"^[A-Z]\.\s", label) and sector_name.lower() in label.lower():
                sec[month] = float(r[4])
            if label.lower() == "market per":
                mkt[month] = float(r[2])
    return sec, mkt


# ----------------------------------------------------------------- harga harian
def load_prices_mysql(codes, start):
    import pymysql
    conn = pymysql.connect(host=os.environ.get("AVENIR_DB_HOST", "localhost"),
                           port=int(os.environ.get("AVENIR_DB_PORT", 3306)),
                           user=os.environ.get("AVENIR_DB_USER"), password=os.environ.get("AVENIR_DB_PASS"),
                           database=os.environ.get("AVENIR_DB_NAME", "db_avenir_live"))
    ph = ",".join(["%s"] * len(codes))
    q = f"SELECT kode, date, close, listed_shares FROM stock_prices WHERE kode IN ({ph}) AND date >= %s AND close > 0"
    df = pd.read_sql(q, conn, params=list(codes) + [start])
    # return harian seluruh pasar (pengganti IHSG bila CSV IHSG tidak ada)
    qm = """WITH s AS (SELECT date, close, listed_shares, LAG(close) OVER (PARTITION BY kode ORDER BY date) pc
                       FROM stock_prices WHERE date >= %s AND close > 0 AND listed_shares > 0)
            SELECT date, SUM(listed_shares*close)/SUM(listed_shares*pc) AS r
            FROM s WHERE pc > 0 AND close/pc BETWEEN 0.6 AND 1.6 GROUP BY date ORDER BY date"""
    mret = pd.read_sql(qm, conn, params=[start]).set_index("date")["r"]
    conn.close()
    df["date"] = pd.to_datetime(df["date"]); mret.index = pd.to_datetime(mret.index)
    return df, mret


def load_prices_csv(path, start):
    df = pd.read_csv(path)
    df["date"] = pd.to_datetime(df["date"])
    df = df[(df["date"] >= start) & (df["close"] > 0)]
    mret = cap_weighted_returns(df)  # seluruh kode di CSV sebagai proksi pasar
    return df, mret


def cap_weighted_returns(px):
    """Return harian berbobot kapitalisasi; lonjakan di luar 0,6 sampai 1,6 kali dibuang (aksi korporasi)."""
    p = px.sort_values(["kode", "date"]).copy()
    p["pc"] = p.groupby("kode")["close"].shift()
    p = p[(p["pc"] > 0) & (p["listed_shares"] > 0) & (p["close"] / p["pc"]).between(0.6, 1.6)]
    g = p.assign(a=p["listed_shares"] * p["close"], b=p["listed_shares"] * p["pc"]).groupby("date")
    return g["a"].sum() / g["b"].sum()


def load_ihsg_csv(path):
    ih = pd.read_csv(path)
    ih["Date"] = pd.to_datetime(ih["Date"], format="%m/%d/%Y")
    ih["P"] = ih["Price"].astype(str).str.replace(",", "").astype(float)
    return ih.set_index("Date")["P"].sort_index()


# ----------------------------------------------------------------- perhitungan
def compute(args):
    fdr = load_fdr(args.fdr_dir)
    last_month = fdr["month"].max()
    me = fdr[(fdr["Code"] == args.ticker) & (fdr["month"] == last_month)]
    if me.empty:
        raise SystemExit(f"{args.ticker} tidak ada di Financial Data and Ratio {last_month}")
    sector, subcode, subname = me.iloc[0][["Sector", "SubCode", "SubInd"]]
    sub_codes = sorted(fdr.loc[fdr["SubCode"] == subcode, "Code"].unique())
    sec_codes = sorted(fdr.loc[fdr["Sector"] == sector, "Code"].unique())
    eps = fdr.set_index(["Code", "month"])["EPS"].to_dict()
    mkey = lambda d: min(d.strftime("%Y-%m"), last_month)  # setelah file terakhir, pakai EPS terbaru

    codes = sorted(set(sub_codes) | set(sec_codes))
    fetch_from = (pd.Timestamp(args.start) - pd.Timedelta(days=20)).strftime("%Y-%m-%d")
    px, mret = load_prices_csv(args.prices_csv, fetch_from) if args.prices_csv else load_prices_mysql(codes, fetch_from)
    px["month"] = px["date"].map(mkey)
    px["eps"] = [eps.get((k, m), np.nan) for k, m in zip(px["kode"], px["month"])]
    px["pe"] = px["close"] / px["eps"].replace(0, np.nan)
    px = px[px["date"] >= args.start]

    # 1. P/E emiten (EPS negatif tetap dipakai)
    t = px[px["kode"] == args.ticker].set_index("date")["pe"].sort_index()

    # 2. median P/E sub-industri, hanya EPS > 0 dan P/E 1 sampai 300
    s = px[px["kode"].isin(sub_codes) & (px["eps"] > 0) & px["pe"].between(1, 300)]
    sub = s.groupby("date")["pe"].median()

    # 3. P/E sektor dan pasar bulanan, dengan kalibrasi untuk bulan tanpa Summary
    idx_sec, idx_mkt = load_summary(args.summary_dir, sector)
    own = lambda x: x[(x >= 1) & (x <= 300)].median()
    own_sec = fdr[fdr["Sector"] == sector].groupby("month")["PE"].apply(own).to_dict()
    own_mkt = fdr.groupby("month")["PE"].apply(own).to_dict()
    ov = sorted(set(idx_sec) & set(own_sec))
    cs = float(np.median([idx_sec[k] / own_sec[k] for k in ov])) if ov else 1.0
    cm = float(np.median([idx_mkt[k] / own_mkt[k] for k in ov if k in idx_mkt])) if ov else 1.0
    months = sorted(fdr["month"].unique())
    pe_sec = {k: idx_sec.get(k, own_sec.get(k, np.nan) * cs) for k in months}
    pe_mkt = {k: idx_mkt.get(k, own_mkt.get(k, np.nan) * cm) for k in months}

    # 4. indeks harian untuk menggerakkan P/E bulanan
    sec_idx = cap_weighted_returns(px[px["kode"].isin(sec_codes)]).cumprod()
    mkt_idx = mret[mret.index >= args.start].cumprod()
    if args.ihsg_csv and os.path.exists(args.ihsg_csv):
        ih = load_ihsg_csv(args.ihsg_csv)
        ih = ih[ih.index >= args.start]
        tail = mkt_idx[mkt_idx.index > ih.index.max()]
        if len(tail):  # sambung dengan return pasar setelah tanggal terakhir CSV
            tail = tail / mkt_idx.loc[:ih.index.max()].iloc[-1] * ih.iloc[-1]
        mkt_idx = pd.concat([ih, tail])

    def anchor(I, pem):
        I = I.dropna().sort_index()
        mk = I.index.map(mkey)
        ref = I.groupby(mk).transform("last")
        return pd.Series([pem.get(k, np.nan) for k in mk], index=I.index) * I / ref

    D = pd.DataFrame({"emiten": t, "sub": sub, "sec": anchor(sec_idx, pe_sec), "ihsg": anchor(mkt_idx, pe_mkt)})
    D = D[D.index >= args.start].sort_index()
    D["emiten"] = D["emiten"].ffill()

    # 5. kisaran wajar dari P/E positif
    pos = np.sort(D["emiten"][D["emiten"] > 0].dropna().values)
    n = len(pos); cut = int(round(0.1 * n))
    trim = pos[cut:n - cut] if n - 2 * cut > 2 else pos
    mean = float(trim.mean()) if n else np.nan
    sig = float(trim.std(ddof=1) / 0.70) if len(trim) > 1 else np.nan
    cur = float(D["emiten"].iloc[-1])
    pct = float((np.sum(pos < cur) + 0.5 * np.sum(pos == cur)) / n * 100) if n else np.nan
    lo, hi = mean - sig, mean + sig
    status = "Rugi" if cur <= 0 else ("Murah" if cur < lo else ("Mahal" if cur > hi else "Wajar"))
    S = dict(ticker=args.ticker, sector=sector, subcode=subcode, subname=subname, cur=cur, status=status, pct=pct,
             lo=lo, hi=hi, mean=mean, npos=n, last=str(D.index[-1].date()),
             first_pos=str(D["emiten"][D["emiten"] > 0].index.min().date()) if n else None,
             minpe=float(D["emiten"].min()), mindate=str(D["emiten"].idxmin().date()),
             minEPS=float(eps.get((args.ticker, mkey(D["emiten"].idxmin())), np.nan)),
             sub=float(D["sub"].dropna().iloc[-1]), sec=float(D["sec"].dropna().iloc[-1]),
             ihsg=float(D["ihsg"].dropna().iloc[-1]), calib_sector=cs, calib_market=cm)
    return D, S


# ----------------------------------------------------------------- tampilan
SERIF = ["Liberation Serif", "Times New Roman", "DejaVu Serif"]
SANS = ["Liberation Sans", "Arial", "DejaVu Sans"]
idn = lambda v, d=2: f"{v:,.{d}f}".replace(",", "X").replace(".", ",").replace("X", ".")
xfmt = lambda v, p=None: ("−" if v < 0 else "") + f"{abs(v):g}×"
MLAB = {1: "Jan", 7: "Jul"}


def axes_limits(D, S):
    """Sumbu kiri untuk emiten, sumbu kanan diatur supaya garis pembanding mengisi 20% sampai 50% tinggi grafik."""
    e = D["emiten"].dropna()
    lmin = min(e.min(), 0); lmax = max(e.max(), S["hi"] if np.isfinite(S["hi"]) else 0)
    span = lmax - lmin
    left = (lmin - 0.08 * span, lmax + 0.12 * span)
    r = D[["sub", "sec", "ihsg"]].stack()
    rspan = (r.max() - r.min()) / 0.30
    rlow = r.min() - 0.20 * rspan
    return left, (rlow, rlow + rspan)


def style_axes(ax, ax2, D, left, right, c_left, c_right, grid):
    ax.set_ylim(*left); ax2.set_ylim(*right)
    ax.yaxis.set_major_locator(plt.MaxNLocator(7)); ax.yaxis.set_major_formatter(plt.FuncFormatter(xfmt))
    ax2.yaxis.set_major_locator(plt.MaxNLocator(5, integer=True))
    lo2 = max(0, right[0]); ax2.set_yticks([v for v in ax2.get_yticks() if lo2 <= v <= right[1]])
    for y in ax.get_yticks():
        if left[0] < y < left[1] and y != 0:
            ax.axhline(y, color=grid, lw=0.8, zorder=0)
    ax.tick_params(axis="y", colors=c_left, labelsize=14, length=0, pad=8)
    ax2.tick_params(axis="y", colors=c_right, labelsize=14, length=0, pad=6)
    for a in (ax, ax2):
        for s in a.spines.values():
            s.set_visible(False)
    ax.set_xlim(D.index[0] - pd.Timedelta(days=10), D.index[-1] + pd.Timedelta(days=10))
    ax.xaxis.set_major_locator(mdates.MonthLocator(bymonth=[1, 7]))
    ax.xaxis.set_major_formatter(plt.FuncFormatter(
        lambda x, p: f"{MLAB[mdates.num2date(x).month]} {mdates.num2date(x).strftime('%y')}"))
    ax.tick_params(axis="x", colors=c_left, labelsize=15, length=0, pad=10)
    ax.set_zorder(ax2.get_zorder() + 1); ax.patch.set_visible(False)


def draw_lines(ax, ax2, D, c_emiten, c_sub, c_sec, c_ih, band_color, band_alpha, mean_color, zero_color, S):
    if np.isfinite(S["lo"]):
        ax.axhspan(S["lo"], S["hi"], color=band_color, alpha=band_alpha, lw=0, zorder=1)
        ax.axhline(S["mean"], color=mean_color, lw=1.2, ls=(0, (6, 5)), zorder=2)
    ax.axhline(0, color=zero_color, lw=1, zorder=1)
    ax2.plot(D.index, D["ihsg"], color=c_ih, lw=1.8)
    ax2.plot(D.index, D["sec"], color=c_sec, lw=1.8)
    ax2.plot(D.index, D["sub"], color=c_sub, lw=2.0)
    ax.plot(D.index, D["emiten"], color=c_emiten, lw=2.4, zorder=5)


def plot_dark(D, S, path):
    BG, CREAM, DIM, GRID = "#13201a", "#efe6cf", "#9aa59d", "#24332b"
    C_SUB, C_SEC, C_IH = "#6fbf98", "#e0a36a", "#d6b36a"
    fig = plt.figure(figsize=(16, 9.1), dpi=100); fig.patch.set_facecolor(BG)
    fig.text(0.062, 0.925, S["ticker"], fontsize=44, color=CREAM, family=SERIF, va="center")
    fig.text(0.062, 0.868, f"P/E harian terhadap riwayatnya sendiri, {S['subname']}, Sektor {S['sector']}, dan IHSG",
             fontsize=15.5, color=DIM, family=SANS, va="center")
    band = f"{idn(S['lo'], 1)}–{idn(S['hi'], 1)}" if np.isfinite(S["lo"]) else "-"
    stats = [("P/E TTM", idn(S["cur"]), CREAM), ("Status", S["status"], "#d9b46c"),
             ("Persentil", f"{S['pct']:.0f}%" if np.isfinite(S["pct"]) else "-", CREAM), ("Kisaran wajar", band, CREAM),
             (S["subname"], idn(S["sub"]), C_SUB), (S["sector"], idn(S["sec"]), C_SEC), ("IHSG", idn(S["ihsg"]), C_IH)]
    for i, (l, v, c) in enumerate(stats):
        x = 0.062 + i * 0.117
        fig.text(x, 0.775, l, fontsize=13.5, color=DIM, family=SANS, va="center")
        fig.text(x, 0.718, v, fontsize=22, color=c, family=SANS, weight="bold", va="center")
    ax = fig.add_axes([0.062, 0.135, 0.665, 0.53]); ax.set_facecolor(BG); ax2 = ax.twinx()
    left, right = axes_limits(D, S)
    draw_lines(ax, ax2, D, CREAM, C_SUB, C_SEC, C_IH, "#ffffff", 0.07, DIM, "#3a4a41", S)
    style_axes(ax, ax2, D, left, right, CREAM, C_IH, GRID)
    ax.scatter([D.index[-1]], [D["emiten"].iloc[-1]], s=60, color=CREAM, zorder=6)
    if np.isfinite(S["lo"]):
        ax.text(D.index[0] + pd.Timedelta(days=18), S["hi"] + 0.02 * (left[1] - left[0]), f"Kisaran wajar {band}×",
                fontsize=12.5, color=DIM, family=SANS, va="bottom")
    ax.spines["bottom"].set_visible(True); ax.spines["bottom"].set_color("#3a4a41")
    items = [(f"{S['ticker']}  (kiri)", CREAM), (f"{S['subname']}  (kanan)", C_SUB),
             (f"Sektor {S['sector']}  (kanan)", C_SEC), ("IHSG  (kanan)", C_IH)]
    for i, (txt, c) in enumerate(items):
        y = 0.64 - i * 0.052
        fig.lines.append(plt.Line2D([0.752, 0.768], [y, y], transform=fig.transFigure, color=c, lw=2))
        fig.text(0.777, y, txt, fontsize=15, color=c, family=SANS, va="center")
    fig.text(0.062, 0.055, "Data dari basis data Avenir Research serta Financial Data and Ratio dan Summary Financial Ratio by Industry IDX.\n"
             f"Kisaran wajar dari P/E positif sejak {S['first_pos']}. P/E sektor dan IHSG di luar file Summary dari median emiten, dikalibrasi ke IDX.",
             fontsize=11.5, color="#6f7b73", family=SANS, style="italic", va="center", linespacing=1.5)
    fig.savefig(path, facecolor=BG); plt.close(fig)


def plot_institusi(D, S, path, headline=None):
    INK, GRAY, LG, GREEN = "#1d2420", "#5d6661", "#e6e9e6", "#3f7f45"
    C_SUB, C_SEC, C_IH = "#2f8f6a", "#c9772f", "#a8892f"
    phrase = {"Wajar": "kini di kisaran wajar", "Murah": "di bawah kisaran wajar",
              "Mahal": "di atas kisaran wajar", "Rugi": "masih negatif"}[S["status"]]
    turned = S["first_pos"] and pd.Timestamp(S["first_pos"]) > D.index[0] + pd.Timedelta(days=30)
    headline = headline or (f"{S['ticker']} kembali mencetak laba, P/E {phrase}" if turned else f"P/E {S['ticker']} {phrase}")
    d0, d1 = D.index[0], D.index[-1]
    fig = plt.figure(figsize=(16, 10), dpi=100); fig.patch.set_facecolor("white")
    fig.text(0.062, 0.94, f"VALUASI EMITEN  |  {S['ticker']}", fontsize=13, color=GREEN, family=SANS, weight="bold", va="center")
    fig.text(0.062, 0.885, headline, fontsize=34, color=INK, family=SERIF, weight="bold", va="center")
    bulan = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus", "September", "Oktober", "November", "Desember"]
    fig.text(0.062, 0.833, f"P/E harian {S['ticker']} terhadap {S['subname']}, sektor {S['sector']}, dan IHSG, "
             f"{bulan[d0.month - 1]} {d0.year} sampai {bulan[d1.month - 1]} {d1.year}",
             fontsize=16, color=GRAY, family=SERIF, style="italic", va="center")
    band = f"{idn(S['lo'], 1)}–{idn(S['hi'], 1)}×" if np.isfinite(S["lo"]) else "-"
    st = [("P/E TTM", f"{idn(S['cur'])}×"), ("Kisaran wajar", band), ("Status", S["status"]),
          ("Persentil", f"{S['pct']:.0f}%" if np.isfinite(S["pct"]) else "-"), (S["subname"], f"{idn(S['sub'])}×"),
          (S["sector"], f"{idn(S['sec'])}×"), ("IHSG", f"{idn(S['ihsg'])}×")]
    fig.lines.append(plt.Line2D([0.062, 0.938], [0.795, 0.795], transform=fig.transFigure, color=INK, lw=1.2))
    for i, (l, v) in enumerate(st):
        x = 0.062 + i * 0.125
        fig.text(x, 0.765, l.upper(), fontsize=10.5, color=GRAY, family=SANS, va="center")
        fig.text(x, 0.728, v, fontsize=19, color=INK, family=SERIF, weight="bold", va="center")
    fig.lines.append(plt.Line2D([0.062, 0.938], [0.698, 0.698], transform=fig.transFigure, color=LG, lw=1))
    items = [(f"{S['ticker']} (kiri)", INK), (f"{S['subname']} (kanan)", C_SUB), (f"{S['sector']} (kanan)", C_SEC), ("IHSG (kanan)", C_IH)]
    x = 0.062
    for txt, c in items:
        fig.lines.append(plt.Line2D([x, x + 0.022], [0.668, 0.668], transform=fig.transFigure, color=c, lw=2.4))
        fig.text(x + 0.03, 0.668, txt, fontsize=12.5, color=c, family=SANS, va="center")
        x += 0.03 + 0.0075 * len(txt) + 0.04
    ax = fig.add_axes([0.062, 0.12, 0.835, 0.51]); ax2 = ax.twinx()
    left, right = axes_limits(D, S)
    draw_lines(ax, ax2, D, INK, C_SUB, C_SEC, C_IH, GREEN, 0.10, GREEN, "#9aa39d", S)
    style_axes(ax, ax2, D, left, right, INK, GRAY, LG)
    ax.spines["bottom"].set_visible(True); ax.spines["bottom"].set_color("#9aa39d")
    H = left[1] - left[0]
    box = dict(boxstyle="square,pad=0.5", fc="white", ec=INK, lw=0.9)
    arrow = dict(arrowstyle="-", color=INK, lw=0.9, ls=(0, (3, 3)))
    if S["minpe"] < 0 and abs(S["minpe"]) > 3 * max(S["hi"], 1):  # lonjakan negatif karena EPS mendekati nol
        md = pd.Timestamp(S["mindate"])
        ax.annotate(f"EPS 12 bulan {('minus ' + idn(abs(S['minEPS']))) if S['minEPS'] < 0 else idn(S['minEPS'])}\n"
                    f"P/E sempat −{abs(S['minpe']):.0f}×", xy=(md, S["minpe"]),
                    xytext=(md - pd.Timedelta(days=255), left[0] + 0.11 * H),
                    fontsize=12, color=INK, family=SANS, bbox=box, arrowprops=arrow, va="center")
    if turned:
        fp = pd.Timestamp(S["first_pos"])
        ax.annotate(f"EPS berbalik positif\nsejak {bulan[fp.month - 1]} {fp.year}", xy=(fp, D["emiten"].loc[fp:].iloc[0]),
                    xytext=(fp - pd.Timedelta(days=225), left[1] - 0.055 * H),
                    fontsize=12, color=INK, family=SANS, bbox=box, arrowprops=arrow, va="center")
    if np.isfinite(S["lo"]):
        ax.text(d0 + pd.Timedelta(days=18), S["mean"] + 0.015 * H,
                f"Kisaran wajar {band}, dari P/E positif sejak {bulan[pd.Timestamp(S['first_pos']).month - 1]} {pd.Timestamp(S['first_pos']).year}",
                fontsize=11.5, color=GREEN, family=SANS, va="bottom")
    fig.lines.append(plt.Line2D([0.062, 0.938], [0.065, 0.065], transform=fig.transFigure, color=LG, lw=1))
    fig.text(0.062, 0.038, "Data dari basis data Avenir Research serta Financial Data and Ratio dan Summary Financial Ratio by Industry IDX.\n"
             "Bukan rekomendasi investasi.", fontsize=11, color=GRAY, family=SANS, va="center", linespacing=1.5)
    fig.text(0.938, 0.038, "AVENIR RESEARCH", fontsize=15, color=GREEN, family=SANS, weight="bold", ha="right", va="center")
    fig.savefig(path, facecolor="white"); plt.close(fig)


# ----------------------------------------------------------------- utama
if __name__ == "__main__":
    ap = argparse.ArgumentParser(description="Grafik P/E harian Avenir")
    ap.add_argument("--ticker", required=True)
    ap.add_argument("--fdr-dir", required=True, help="folder file Financial Data and Ratio bulanan")
    ap.add_argument("--summary-dir", required=True, help="folder file Summary Financial Ratio by Industry")
    ap.add_argument("--prices-csv", help="opsional, CSV kode,date,close,listed_shares (tanpa MySQL)")
    ap.add_argument("--ihsg-csv", help="opsional, CSV IHSG ekspor Investing")
    ap.add_argument("--start", default="2024-01-01")
    ap.add_argument("--out", default=".")
    ap.add_argument("--headline", help="opsional, judul versi institusi")
    args = ap.parse_args()

    D, S = compute(args)
    os.makedirs(args.out, exist_ok=True)
    base = os.path.join(args.out, f"{args.ticker}_PE_Harian")
    D.round(4).to_csv(base + "_Data.csv")
    json.dump(S, open(base + "_Ringkasan.json", "w"), indent=1, default=float)
    plot_dark(D, S, base + "_Gelap.png")
    plot_institusi(D, S, base + "_Institusi.png", args.headline)
    print(json.dumps({k: (round(v, 2) if isinstance(v, float) else v) for k, v in S.items()}, indent=1))
