import sys, os, glob
sys.path.append('scripts')
from build_ownership_excel import parse_monthly_workbook, collect_all_monthly

print("=== Checking parse_monthly_workbook logic ===")

# Let's inspect the condition inside parse_monthly_workbook:
# 1) If 'INVESTOR_NAME' in flat -> returns kind 'satu'
# 2) If 'TOTAL SCRIPLESS' in flat and 'GOVERNMENT' in flat and 'INDIVIDUAL' in flat -> returns kind 'klas'
# 3) If 'STOCK_CODE' in flat or 'JUMLAH_SAHAM_BEREDAR' in flat or 'TOTAL_SAHAM_SCRIPLESS' in flat -> returns kind 'klas'  <-- WAIT! Line 450 returned 'klas'!

# WHY DID LINE 450 RETURN 'klas' INSTEAD OF 'tipe'?
# Let's check line 375 of build_ownership_excel.py!
