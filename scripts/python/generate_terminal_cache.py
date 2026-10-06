import glob, json, os, re
import pandas as pd
import argparse

MONTHS = {m: i for i, m in enumerate(["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"], 1)}

def month_of(path):
    m = re.search(r"(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[ _-]+(\d{4})", os.path.basename(path))
    return f"{m.group(2)}-{MONTHS[m.group(1)]:02d}" if m else None

def group_by_month(paths):
    out = {}
    for p in paths:
        k = month_of(p)
        if k: out.setdefault(k, []).append(p)
    return {k: sorted(v)[-1] for k, v in out.items()}

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--fdr-dir", required=True)
    args = ap.parse_args()

    files = group_by_month(glob.glob(os.path.join(args.fdr_dir, "*Financial*Data*Ratio*.xls*")))
    eps_dict = {}
    for month, path in sorted(files.items()):
        df = pd.read_excel(path, header=None, skiprows=5).iloc[:, [4, 18]] # Code, EPS
        df.columns = ["Code", "EPS"]
        df = df.dropna(subset=["Code", "EPS"])
        for _, row in df.iterrows():
            code = str(row["Code"]).strip()
            try:
                eps = float(row["EPS"])
                if code not in eps_dict:
                    eps_dict[code] = {}
                eps_dict[code][month] = eps
            except:
                pass
            
    out_path = os.path.join(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))), "storage", "app", "cache_eps.json")
    with open(out_path, "w") as f:
        json.dump(eps_dict, f)
    print(f"Berhasil meng-generate {out_path} dengan data EPS dari IDX Excel.")

if __name__ == "__main__":
    main()
