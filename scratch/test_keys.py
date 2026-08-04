import json
from build_ownership_excel import get_entity_key, clean_corp_name, parse_ownership_mapping_excel

with open('public/storage/master_stocks.json', 'r') as f:
    ms_data = json.load(f)
    master_stocks = ms_data.get('byCode', {})

print("=== Testing get_entity_key for PT BARITO PACIFIC TBK ===")
k1 = get_entity_key('investor', 'PT BARITO PACIFIC TBK', master_stocks)
print("Key for 'PT BARITO PACIFIC TBK':", k1)

k2 = get_entity_key('issuer', 'BRPT')
print("Key for issuer 'BRPT':", k2)

print("\n=== Testing clean_corp_name ===")
print("clean('PT BARITO PACIFIC TBK'):", clean_corp_name("PT BARITO PACIFIC TBK"))
print("clean('PT Barito Pacific Tbk'):", clean_corp_name("PT Barito Pacific Tbk"))

print("\n=== Checking master_stocks for BRPT ===")
print("BRPT in master_stocks:", 'BRPT' in master_stocks)
if 'BRPT' in master_stocks:
    print("BRPT name in master_stocks:", master_stocks['BRPT'].get('name'))
    print("clean(BRPT name):", clean_corp_name(master_stocks['BRPT'].get('name')))

print("\n=== Testing get_entity_key for PRAJOGO PANGESTU ===")
k3 = get_entity_key('investor', 'PRAJOGO PANGESTU', master_stocks)
k4 = get_entity_key('investor', 'Prajogo Pangestu', master_stocks)
print("Key for 'PRAJOGO PANGESTU':", k3)
print("Key for 'Prajogo Pangestu':", k4)

mapping = parse_ownership_mapping_excel('docs/PRD/ownership/Ownership_Mapping-3.xlsx')
print("\n=== Mapping for BREN ===")
print("BREN in mapping:", mapping.get('BREN'))
print("BRPT in mapping:", mapping.get('BRPT'))
