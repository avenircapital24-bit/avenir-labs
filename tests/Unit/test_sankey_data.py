import json
import os
import sys
import unittest

sys.path.insert(0, os.path.abspath(os.path.join(os.path.dirname(__file__), '../../scripts')))
import sankey_data
import parse_idx_xbrl


class TestSankeyDataTTM(unittest.TestCase):
    def test_build_period_label_quarterly_and_annual(self):
        self.assertIn('2026', sankey_data.build_period_label('2026-09-30', 'FinancialStatement-2026-III-BBCA.xlsx'))
        self.assertIn('2025', sankey_data.build_period_label('2025-12-31', 'FinancialStatement-2025-Tahunan-BBCA.xlsx'))

    def test_find_sheet_returns_none_for_missing(self):
        class DummyWB:
            sheetnames = ['1000000', '1210000']
            def __getitem__(self, name):
                return name
        wb = DummyWB()
        self.assertEqual(sankey_data.find_sheet(wb, '1000000'), '1000000')
        self.assertIsNone(sankey_data.find_sheet(wb, '9999999'))

    def test_sankey_json_structure_if_present(self):
        json_path = os.path.abspath(os.path.join(os.path.dirname(__file__), '../../public/js/sankey_data.json'))
        if not os.path.exists(json_path):
            self.skipTest('public/js/sankey_data.json not present in local workspace')

        with open(json_path, 'r', encoding='utf-8') as f:
            data = json.load(f)

        self.assertGreater(len(data), 0, 'sankey_data.json should not be empty')
        for sym, entry in data.items():
            self.assertIn('nodes', entry, f'{sym} missing nodes')
            self.assertIn('links', entry, f'{sym} missing links')
            self.assertGreater(len(entry['nodes']), 0, f'{sym} has empty nodes')
            self.assertGreater(len(entry['links']), 0, f'{sym} has empty links')

    def test_extract_revenue_by_type_hierarchy_and_reconciliation(self):
        class DummyWS:
            def __init__(self, rows):
                self._rows = rows
            def iter_rows(self, values_only=True):
                return self._rows
            def cell(self, r, c):
                class C:
                    def __init__(self, v): self.value = v
                row = self._rows[r - 1] if r - 1 < len(self._rows) else ()
                return C(row[c - 1] if c - 1 < len(row) else None)

        class DummyWB:
            def __init__(self, sheets):
                self._sheets = sheets
                self.sheetnames = list(sheets.keys())
            def __getitem__(self, k):
                return self._sheets[k]

        # 1. AADI-style hierarchy: grand total + subtotals + leaves -> should keep only leaves & reconcile
        wb_aadi = DummyWB({
            '1617000': DummyWS([
                ('Revenue by type', 'Nama produk atau jasa', 'Jumlah'),
                ('Tipe pendapatan', 'Tipe pendapatan', 1044192),
                ('Pendapatan dari produk', 'Pendapatan dari produk', 988355),
                (None, 'Penjualan batubara', 988355),
                ('Pendapatan dari jasa', 'Pendapatan dari jasa', 55837),
                (None, 'Logistik', 48698),
                (None, 'Lain-lain', 7139),
            ])
        })
        segs, meta = parse_idx_xbrl.extract_revenue_by_type(wb_aadi, 1044192, 1.0, '2026 Q1')
        self.assertEqual(meta['validation_status'], 'reconciled')
        self.assertEqual([s['name'] for s in segs], ['Penjualan batubara', 'Logistik', 'Lainnya'])
        self.assertAlmostEqual(sum(s['value'] for s in segs), 1044192)

        # 2. Unreconciled breakdown -> validation_failed, no forced scaling
        wb_bad = DummyWB({
            '1617000': DummyWS([
                ('Revenue by type', 'Nama produk atau jasa', 'Jumlah'),
                (None, 'Produk A', 500),
                (None, 'Produk B', 100),
            ])
        })
        segs_bad, meta_bad = parse_idx_xbrl.extract_revenue_by_type(wb_bad, 1000, 1.0, '2026 Q3')
        self.assertEqual(segs_bad, [])
        self.assertEqual(meta_bad['validation_status'], 'validation_failed')

        # 3. Empty sheet -> empty
        wb_empty = DummyWB({'1617000': DummyWS([('Revenue by type', None, None)])})
        segs_empty, meta_empty = parse_idx_xbrl.extract_revenue_by_type(wb_empty, 1000, 1.0, '2026 Q3')
        self.assertEqual(segs_empty, [])
        self.assertEqual(meta_empty['validation_status'], 'empty')

    def test_canonical_segment_mapping_moli(self):
        self.assertEqual(parse_idx_xbrl.canonical_segment_name('Ethanol'), 'Etanol')
        self.assertEqual(parse_idx_xbrl.canonical_segment_name('Carbon dioxide'), 'Karbon dioksida')
        self.assertEqual(parse_idx_xbrl.canonical_segment_name('Fertilizer'), 'Pupuk')
        self.assertEqual(parse_idx_xbrl.canonical_segment_name('Others'), 'Lainnya')


if __name__ == '__main__':
    unittest.main()
