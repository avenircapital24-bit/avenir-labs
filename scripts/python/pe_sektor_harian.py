"""
pe_sektor_harian.py — P/E sektor dan sub-industri HARIAN, dihitung dari
konstituennya sendiri memakai arsip Ringkasan Saham.

    python3 pe_sektor_harian.py ekstrak  "/arsip/Ringkasan_Saham-*.xlsx"
    python3 pe_sektor_harian.py hitung
    python3 pe_sektor_harian.py kalibrasi


MENGAPA MODUL INI ADA
=====================
Grafik valuasi sebelumnya menurunkan garis sektor dari P/E BULANAN terbitan
IDX, lalu diinterpolasi antar bulan. Cara itu tidak memakai arsip Ringkasan
Saham sama sekali, dan bentuk garisnya jadi mulus semu karena laba dianggap
bergerak lurus antar bulan.

Modul ini menghitung P/E sektor langsung dari konstituennya, sehingga:
  - benar-benar harian, tanpa interpolasi
  - sub-industri mana pun bisa dihitung, bukan hanya 11 sektor terbitan IDX
  - satu sumber data dengan indeks sektor bikinan sendiri

Catatan: ini BUKAN modul pembangun indeks. Level indeks sektor dibangun oleh
indeks_sektor_idx.py, yang memakai kapitalisasi free float dengan cap 9 persen
sesuai aturan IDX. Keduanya memakai arsip yang sama tapi menjawab hal berbeda:
yang satu level indeks, yang ini rasio valuasi.


RUMUS
=====
Agregat, yaitu seluruh kapitalisasi dibagi seluruh laba:

    P/E sektor = Sigma(harga_i x saham_i) / Sigma(EPS_i x saham_i)

Tiga pilihan yang mengubah hasil, disetel lewat METODE:

  "ff_laba"     saham = Weight For Index (free float), emiten rugi dibuang
  "listed_laba" saham = Listed Shares, emiten rugi dibuang
  "median"      median P/E emiten berlaba, tahan pencilan

Emiten rugi dibuang karena laba negatif mengurangi penyebut dan membuat P/E
sektor melonjak tanpa alasan ekonomi. Pada 18 Sep 2026, memasukkan emiten rugi
menaikkan P/E seluruh pasar dari 14,11 ke 17,63.

EPS memakai kolom Trailing EPS berkas Financial Data and Ratio, bersifat
melangkah: tetap sampai laporan keuangan berikutnya terbit.


SEBERAPA DEKAT DENGAN IDX
=========================
Uji satu hari, 18 Sep 2026, seluruh pasar, terhadap Market PER IDX akhir
Agustus 2026 sebesar 13,16:

    agregat free float, hanya berlaba      12,24
    agregat listed, hanya berlaba          14,11
    median P/E berlaba                     15,51
    agregat listed, semua emiten           17,63

Yang terdekat free float tanpa emiten rugi, tapi masih meleset sekitar
7 persen. Satu hari belum cukup untuk mengunci metode. Jalankan mode kalibrasi
dengan arsip panjang sebelum memutuskan METODE mana yang dipakai di produksi.
"""

import sys, os, glob, csv, re, json, datetime, collections, statistics as st
import warnings
warnings.filterwarnings("ignore")
import openpyxl

KODE, REMARKS, PENUTUPAN = 1, 3, 10
TANGGAL, LISTED, WEIGHT = 6, 20, 22

METODE = "ff_laba"
CACHE = "cache_pe_sektor.csv"
KELUARAN = "pe_sektor_harian.csv"
FOLDER_FD = "/mnt/project/"

SEKTOR = {"A": "Energi", "B": "Barang Baku", "C": "Perindustrian",
          "D": "Konsumen Primer", "E": "Konsumen Nonprimer", "F": "Kesehatan",
          "G": "Keuangan", "H": "Properti & Real Estat", "I": "Teknologi",
          "J": "Infrastruktur", "K": "Transportasi & Logistik"}
BLN = {"Jan": 1, "Feb": 2, "Mar": 3, "Apr": 4, "May": 5, "Jun": 6,
       "Jul": 7, "Aug": 8, "Sep": 9, "Oct": 10, "Nov": 11, "Dec": 12}

# berkas IDX yang diketahui cacat, jangan dipakai
BUANG_FD = {"2025-04"}


# ============================================================== ekstraksi

def ekstrak(pola):
    """Ringkasan Saham -> cache: tanggal, kode, subkode, close, listed, ff."""
    berkas = sorted(glob.glob(pola))
    if not berkas:
        sys.exit(f"Tidak ada berkas yang cocok: {pola}")

    sudah = set()
    if os.path.exists(CACHE):
        with open(CACHE) as fh:
            for r in csv.DictReader(fh):
                sudah.add(r["tanggal"])
        print(f"Cache memuat {len(sudah)} tanggal, dilewati.")

    baru = 0
    perlu_header = not os.path.exists(CACHE)
    with open(CACHE, "a", newline="") as fh:
        w = csv.writer(fh)
        if perlu_header:
            w.writerow(["tanggal", "kode", "subkode", "close", "listed", "ff"])
        for b in berkas:
            try:
                wb = openpyxl.load_workbook(b, data_only=True, read_only=True)
                baris = list(wb["Sheet1"].iter_rows(min_row=1, values_only=True))
                wb.close()
            except Exception as e:
                print(f"  GAGAL {os.path.basename(b)}: {e}")
                continue
            if len(baris) < 2:
                continue
            
            # Dinamis cari index kolom dari header (row 1)
            header = [str(x).strip().lower() if x else "" for x in baris[0]]
            
            idx_kode = header.index("kode") if "kode" in header else KODE
            idx_rem = header.index("remarks") if "remarks" in header else REMARKS
            idx_close = header.index("close") if "close" in header else PENUTUPAN
            idx_tgl = header.index("tanggal") if "tanggal" in header else TANGGAL
            idx_list = header.index("listed shares") if "listed shares" in header else LISTED
            idx_ff = header.index("weight for index") if "weight for index" in header else WEIGHT

            bag = str(baris[1][idx_tgl]).strip()
            
            # Coba beberapa format tanggal
            m = re.search(r'(\d{1,2})[-\s/]+([A-Za-z]+|\d{1,2})[-\s/]+(\d{4})', bag)
            tgl = None
            if m:
                d, mo, y = m.groups()
                if mo.isalpha() and mo[:3].capitalize() in BLN:
                    tgl = datetime.date(int(y), BLN[mo[:3].capitalize()], int(d)).isoformat()
                elif mo.isdigit():
                    tgl = datetime.date(int(y), int(mo), int(d)).isoformat()
            
            if not tgl:
                try:
                    # fallback datetime object dari openpyxl
                    if isinstance(baris[1][idx_tgl], datetime.datetime):
                        tgl = baris[1][idx_tgl].date().isoformat()
                except:
                    pass

            if not tgl:
                print(f"  LEWAT {os.path.basename(b)}: tanggal tak terbaca ({bag})")
                continue
                
            if tgl in sudah:
                continue
                
            for r in baris[1:]:
                if not r or len(r) <= max(idx_rem, idx_kode, idx_close, idx_list, idx_ff):
                    continue
                rem = str(r[idx_rem] or "")
                
                m_sub = re.search(r'\b([A-K]\d{3})\b', rem)
                if not m_sub:
                    continue
                subkode = m_sub.group(1)
                
                try:
                    c = float(r[idx_close]); l = float(r[idx_list]); f = float(r[idx_ff])
                except (TypeError, ValueError):
                    continue
                if c <= 0 or l <= 0:
                    continue
                w.writerow([tgl, r[idx_kode], subkode, c, l, f])
            sudah.add(tgl); baru += 1
            if baru % 100 == 0:
                print(f"  {baru} berkas baru, terakhir {tgl}")
    print(f"Selesai. {baru} tanggal baru.")


def muat_eps():
    """{kode: {bulan: eps}} dari berkas Financial Data and Ratio."""
    out = collections.defaultdict(dict)
    for f in sorted(glob.glob(FOLDER_FD + "Financial_Data_and_Ratio_-_*.xlsx")):
        m = re.search(r"-_([A-Z][a-z]{2})_(\d{4})", f)
        b = f"{m.group(2)}-{BLN[m.group(1)]:02d}"
        if b in BUANG_FD:
            continue
        ws = openpyxl.load_workbook(f, data_only=True).active
        for r in ws.iter_rows(min_row=6, values_only=True):
            if r[5] is None:
                continue
            try:
                bv = float(r[20])
                if 0 < bv < 1:        # baris cacat
                    continue
                out[r[5]][b] = float(r[19])
            except (TypeError, ValueError):
                continue
    return out


def muat_cache():
    if not os.path.exists(CACHE):
        sys.exit(f"{CACHE} belum ada. Jalankan mode 'ekstrak' dulu.")
    hari = collections.defaultdict(list)
    with open(CACHE) as fh:
        for r in csv.DictReader(fh):
            hari[r["tanggal"]].append(
                (r["kode"], r["subkode"], float(r["close"]),
                 float(r["listed"]), float(r["ff"])))
    return [(datetime.date.fromisoformat(t), hari[t]) for t in sorted(hari)]


# ================================================================= hitung

def eps_berlaku(eps_kode, bulan):
    """EPS TTM yang berlaku pada bulan tersebut, dibawa maju."""
    k = [b for b in eps_kode if b <= bulan]
    return eps_kode[max(k)] if k else None


def pe_kelompok(anggota, eps_map, bulan, metode=METODE):
    """anggota: [(kode, subkode, close, listed, ff)]"""
    kap = laba = 0.0
    rasio = []
    for kode, _, close, listed, ff in anggota:
        e = eps_berlaku(eps_map.get(kode, {}), bulan)
        if e is None or e <= 0:          # emiten rugi dibuang
            continue
        sh = ff if metode == "ff_laba" else listed
        if sh <= 0:
            continue
        kap += close * sh
        laba += e * sh
        rasio.append(close / e)
    if metode == "median":
        return st.median(rasio) if rasio else None
    return kap / laba if laba > 0 else None


def hitung(metode=METODE):
    seri = muat_cache()
    eps = muat_eps()
    print(f"{len(seri)} hari bursa, metode {metode}")

    kol_sek = list(SEKTOR)
    subkode = sorted({a[1] for _, ang in seri for a in ang})
    with open(KELUARAN, "w", newline="") as fh:
        w = csv.writer(fh)
        w.writerow(["tanggal", "kelompok", "jenis", "pe", "jumlah_emiten"])
        for tgl, ang in seri:
            bulan = f"{tgl.year}-{tgl.month:02d}"
            w.writerow([tgl, "PASAR", "pasar",
                        _bulat(pe_kelompok(ang, eps, bulan, metode)), len(ang)])
            for s in kol_sek:
                grup = [a for a in ang if a[1][0] == s]
                if grup:
                    w.writerow([tgl, SEKTOR[s], "sektor",
                                _bulat(pe_kelompok(grup, eps, bulan, metode)), len(grup)])
            for sk in subkode:
                grup = [a for a in ang if a[1] == sk]
                if grup:
                    w.writerow([tgl, sk, "subindustri",
                                _bulat(pe_kelompok(grup, eps, bulan, metode)), len(grup)])
    print(f"Tersimpan: {KELUARAN}")


def _bulat(v):
    return "" if v is None else round(v, 4)


# ============================================================== kalibrasi

def kalibrasi():
    """Bandingkan tiap metode dengan P/E bulanan terbitan IDX."""
    seri = muat_cache()
    eps = muat_eps()

    resmi_pasar, resmi_sektor = {}, collections.defaultdict(dict)
    for f in sorted(glob.glob(FOLDER_FD.replace("project", "project") +
                              "Summary_Financial_Ratio_by_Industry_-_*.xlsx")):
        m = re.search(r"-_([A-Z][a-z]{2})_(\d{4})", f)
        b = f"{m.group(2)}-{BLN[m.group(1)]:02d}"
        ws = openpyxl.load_workbook(f, data_only=True).active
        for r in ws.iter_rows(values_only=True):
            c = [x for x in r if x is not None]
            if not c:
                continue
            l = str(c[0]).strip()
            if l == "Market PER" and len(c) > 1:
                resmi_pasar[b] = float(c[1])
            elif len(l) > 2 and l[1] == "." and l[0] in SEKTOR and len(c) > 3:
                try:
                    resmi_sektor[l[0]][b] = float(c[3])
                except (TypeError, ValueError):
                    pass

    # bandingkan pada hari bursa terakhir tiap bulan
    akhir = {}
    for tgl, ang in seri:
        akhir[f"{tgl.year}-{tgl.month:02d}"] = (tgl, ang)

    beririsan = [b for b in akhir if b in resmi_pasar]
    if not beririsan:
        print("Tidak ada bulan yang beririsan antara cache Ringkasan Saham dan")
        print("berkas Summary Financial Ratio. Kalibrasi memerlukan hari bursa")
        print("terakhir pada bulan-bulan yang P/E resminya sudah terbit.")
        print(f"  cache   : {sorted(akhir)[0]} sampai {sorted(akhir)[-1]}")
        print(f"  Summary : {min(resmi_pasar)} sampai {max(resmi_pasar)}")
        return
    print(f"{'metode':16s} {'MAE pasar':>11s} {'MAE sektor':>12s}   n")
    for metode in ("ff_laba", "listed_laba", "median"):
        gp, gs = [], []
        for b, (tgl, ang) in akhir.items():
            if b in resmi_pasar:
                v = pe_kelompok(ang, eps, b, metode)
                if v:
                    gp.append(abs(v - resmi_pasar[b]))
            for s in SEKTOR:
                if b in resmi_sektor.get(s, {}):
                    grup = [a for a in ang if a[1][0] == s]
                    v = pe_kelompok(grup, eps, b, metode) if grup else None
                    if v:
                        gs.append(abs(v - resmi_sektor[s][b]))
        p = sum(gp) / len(gp) if gp else float("nan")
        q = sum(gs) / len(gs) if gs else float("nan")
        print(f"{metode:16s} {p:10.3f}x {q:11.3f}x   {len(gp)} bulan")
    if len(akhir) < 6:
        print(f"\nBaru {len(akhir)} bulan dalam cache. Kalibrasi butuh arsip panjang")
        print("sebelum METODE dikunci untuk produksi.")


if __name__ == "__main__":
    if len(sys.argv) < 2:
        print(__doc__); sys.exit(1)
    m = sys.argv[1]
    if m == "ekstrak":
        ekstrak(sys.argv[2] if len(sys.argv) > 2 else "Ringkasan_Saham-*.xlsx")
    elif m == "hitung":
        hitung(sys.argv[2] if len(sys.argv) > 2 else METODE)
    elif m == "kalibrasi":
        kalibrasi()
    else:
        sys.exit("Mode: ekstrak | hitung | kalibrasi")
