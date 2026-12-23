import unittest
from unittest.mock import patch

from scripts import parse_idx_pdf


def disclosure(quantity='4.384.200,00', after='2.449.725.329,00', holder='Example Investor',
               price='53,00', action='Pembelian', before='2.445.341.129,00'):
    header = f'{"Jenis":<84}{"Jumlah":<20}{"Klasifikasi":<12}{"Harga":<8}{"Tanggal":<8}Tujuan'
    trade = f'{action:<84}{quantity:>16}    {"Saham":<12}{price:>7} {"Des-":<8}Trade'
    return '\n'.join([
        'Nomor : TEST/1                                                 21 Desember 2026',
        'Nama Perusahaan Tbk : TEST - Test Issuer',
        f'Nama (sesuai SID) : {holder}',
        f'Jumlah Saham Sebelum Transaksi : {before} Unit',
        f'Jumlah Saham Setelah Transaksi : {after} Unit',
        header, '', ' ' * 124 + '15-', trade, ' ' * 124 + '2026', '',
    ])


class ParseIdxPdfTest(unittest.TestCase):
    def parse(self, text):
        with patch.object(parse_idx_pdf, 'extract_text_from_pdf', return_value=text):
            return parse_idx_pdf.parse_single_pdf('disclosure.pdf')

    def test_dates_are_distinct_and_nominal_uses_trade_columns(self):
        for quantity in ['4.384.200,00', '4384200']:
            with self.subTest(quantity=quantity):
                r = self.parse(disclosure(quantity=quantity))
                self.assertEqual(r['status'], 'success')
                self.assertEqual(r['transaction_date'], '2026-12-15')
                self.assertEqual(r['report_date'], '2026-12-21')
                self.assertEqual(r['delta_shares'], 4384200)
                self.assertEqual(r['total_value'], 232362600)

    def test_sqmi_like_position_conflict_is_quarantined(self):
        r = self.parse(disclosure(after='2.489.183.129,00'))
        self.assertEqual(r['status'], 'quarantined')
        self.assertIn('share_quantity_conflict', r['reasons'])
        self.assertEqual(r['total_value'], 232362600)

    def test_missing_identity_and_direction_conflict_are_quarantined(self):
        r = self.parse(disclosure(holder='null', action='Penjualan'))
        self.assertEqual(r['status'], 'quarantined')
        self.assertIn('missing_holder', r['reasons'])
        self.assertIn('direction_conflict', r['reasons'])

    def test_missing_transaction_date_does_not_use_report_date(self):
        r = self.parse(disclosure().replace('15-', '   '))
        self.assertIsNone(r['transaction_date'])
        self.assertIn('missing_transaction_date', r['reasons'])