import sys, os, glob
sys.path.append('scripts')
from build_ownership_excel import parse_monthly_workbook

files = glob.glob('storage/app/private/*') + glob.glob('docs/PRD/ownership/*.xlsx')
for f in files:
    if 'tipe' in f.lower() or 'type' in f.lower() or 'klas' in f.lower() or 'satu' in f.lower():
        res = parse_monthly_workbook(f)
        print(f"File: {os.path.basename(f)}")
        print(f"  kind: {res.get('kind')}, date: {res.get('date')}, issuers count: {len(res.get('issuers', {}))}")
        if res.get('issuers'):
            sample_t = list(res['issuers'].keys())[0]
            print(f"  Sample issuer {sample_t}: {res['issuers'][sample_t]}")
        print("-" * 50)
