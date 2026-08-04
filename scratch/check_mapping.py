import sys, json, os
sys.path.append('scripts')
from build_ownership_excel import parse_ownership_mapping_excel, get_entity_key, clean_corp_name

default_mapping = "docs/PRD/ownership/Ownership_Mapping-4.xlsx"
if not os.path.exists(default_mapping):
    default_mapping = "docs/PRD/ownership/Ownership_Mapping-3.xlsx"
mapping_data = parse_ownership_mapping_excel(default_mapping)

print("=== BREN mapping ===")
print(mapping_data.get('BREN'))

print("\n=== BRPT mapping ===")
print(mapping_data.get('BRPT'))
