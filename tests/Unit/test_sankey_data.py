import json
import os
import sys
import unittest

sys.path.insert(0, os.path.abspath(os.path.join(os.path.dirname(__file__), '../../scripts')))
import sankey_data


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


if __name__ == '__main__':
    unittest.main()
