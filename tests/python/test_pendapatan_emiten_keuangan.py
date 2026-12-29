"""
Pendapatan bank, asuransi, dan pembiayaan di scripts/parse_idx_xbrl.py. Angka dan urutan barisnya disalin dari xlsx IDX aslinya.
Jalankan: python3 -m unittest discover tests/python
"""
import os
import sys
import tempfile
import unittest

import openpyxl

sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', '..', 'scripts'))
from parse_idx_xbrl import parse_idx_xbrl_file  # noqa: E402

OCI = [
    ('Jumlah laba (rugi)', 1.0),
    ('Jumlah pendapatan komprehensif lainnya yang tidak akan direklasifikasi ke laba rugi, setelah pajak', 2909006.0),
    ('Jumlah pendapatan komprehensif lainnya, setelah pajak', 3348446.0),
]


def baca(kode, lembar, baris, catatan=None):
    wb = openpyxl.Workbook()
    ws = wb.active
    ws.title = lembar
    ws.append([f'[{lembar}] Statement of profit or loss'])
    for label, nilai in baris + OCI:
        ws.append([label, nilai, None, label])
    # Lembar kembarannya selalu ada di file IDX dengan angka kosong
    kembar = wb.create_sheet(lembar[0] + ('22' if lembar[1:3] == '31' else '12') + lembar[3:])
    for label, _ in baris + OCI:
        kembar.append([label, None, None, label])
    if catatan:
        cs = wb.create_sheet('4631100')
        for label, nilai in catatan:
            cs.append([label, nilai])
    with tempfile.TemporaryDirectory() as d:
        path = os.path.join(d, f'FinancialStatement-2025-Tahunan-{kode}.xlsx')
        wb.save(path)
        return parse_idx_xbrl_file(path)


class PendapatanEmitenKeuangan(unittest.TestCase):
    def test_bank_bukan_pendapatan_komprehensif(self):
        r = baca('BMRI', '4312000', [
            ('Pendapatan bunga', 139649437.0), ('Pendapatan pengelolaan dana oleh bank sebagai mudharib', 24763029.0),
            ('Beban bunga', 50000000.0), ('Hak pihak ketiga atas bagi hasil dana syirkah temporer', 8202431.0),
            ('Pendapatan dari premi asuransi', 15000000.0), ('Jumlah laba operasional', 77000000.0), ('Jumlah laba (rugi) sebelum pajak penghasilan', 77000000.0),
        ])
        self.assertEqual(r['revenue'], 164412466.0)
        self.assertEqual(r['gross_profit'], 106210035.0)

    def test_bank_syariah(self):
        r = baca('BRIS', '4312000', [
            ('Pendapatan pengelolaan dana oleh bank sebagai mudharib', 28265491.0), ('Hak pihak ketiga atas bagi hasil dana syirkah temporer', 9136405.0),
            ('Jumlah laba operasional', 10000000.0), ('Jumlah laba (rugi) sebelum pajak penghasilan', 10000000.0),
        ])
        self.assertEqual((r['revenue'], r['gross_profit'], r['interest_expense']), (28265491.0, 19129086.0, 9136405.0))

    def test_pembiayaan_semua_pos_pendapatan_sebelum_pos_lain(self):
        r = baca('BFIN', '8322000', [
            ('Pendapatan bunga dan keuangan', 26551.0), ('Pendapatan dari murabahah dan istishna', 76582.0), ('Premi penjaminan', 0.0),
            ('Pendapatan dari ijarah', 39736.0), ('Pendapatan dari pembiayaan konsumen', 926758.0), ('Pendapatan dari sewa pembiayaan', 1785830.0),
            ('Pendapatan administrasi', 469858.0), ('Penerimaan kembali aset yang telah dihapusbukukan', 113391.0), ('Keuntungan (kerugian) pelepasan aset tetap', 5092.0),
            ('Pendapatan lainnya', 7484.0), ('Beban bunga dan keuangan', 443910.0), ('Jumlah laba (rugi) sebelum pajak penghasilan', 1022685.0),
        ])
        self.assertEqual(r['revenue'], 3438706.0)
        self.assertIsNone(r['gross_profit'])

    def test_asuransi_memakai_premi(self):
        r = baca('ASRM', '6312000', [
            ('Pendapatan dari premi asuransi', 673772105383.0), ('Premi reasuransi', 465433341217.0), ('Pendapatan bersih investasi', 6600254506.0),
            ('Beban klaim', 16160051820.0), ('Jumlah laba (rugi) sebelum pajak penghasilan', 13822151742.0),
        ])
        self.assertEqual(r['revenue'], 673772105383.0)

    def test_emiten_umum_tidak_berubah(self):
        r = baca('ASII', '1321000', [
            ('Penjualan dan pendapatan usaha', 157913.0), ('Beban pokok penjualan dan pendapatan', 125461.0), ('Jumlah laba bruto', 32452.0),
            ('Jumlah laba (rugi) sebelum pajak penghasilan', 16733.0),
        ])
        self.assertEqual((r['revenue'], r['gross_profit']), (157913.0, 32452.0))

    def test_emiten_umum_tanpa_penjualan_tetap_kosong(self):
        r = baca('XXXX', '1321000', [('Penjualan dan pendapatan usaha', None), ('Beban umum dan administrasi', 500.0), ('Jumlah laba (rugi) sebelum pajak penghasilan', -500.0)])
        self.assertIsNone(r['revenue'])

    def test_rincian_bunga_bank_hanya_kalau_jumlahnya_sama(self):
        baris = [('Pendapatan bunga', 97964378.0), ('Pendapatan pengelolaan dana oleh bank sebagai mudharib', 948274.0), ('Beban bunga', 1.0), ('Jumlah laba (rugi) sebelum pajak penghasilan', 1.0)]
        catatan = [('Kredit yang diberikan', 67446394.0), ('Pendapatan pembiayaan konsumen', 3625497.0), ('Efek-efek', 25417176.0),
                   ('Penempatan pada Bank Indonesia dan bank lain', 633824.0), ('Lain-lain', 841487.0), ('Subjumlah pendapatan bunga', 97964378.0),
                   ('Pendapatan bagi hasil musyarakah', 0.0), ('Lain-lain', 948274.0), ('Subjumlah pendapatan syariah', 948274.0), ('Jumlah pendapatan bunga dan syariah', 98912652.0)]
        seg = baca('BBCA', '4312000', baris, catatan)['rev_segments']
        self.assertEqual([x['name'] for x in seg], ['Bunga kredit', 'Pembiayaan konsumen', 'Bunga efek-efek', 'Penempatan di BI dan bank lain', 'Bunga lainnya', 'Syariah lainnya'])
        self.assertEqual(sum(x['value'] for x in seg), 98912652.0)
        self.assertEqual(baca('BBCA', '4312000', baris, [('Obligasi pemerintah', 14146067.0)] + catatan)['rev_segments'], [])


if __name__ == '__main__':
    unittest.main()
