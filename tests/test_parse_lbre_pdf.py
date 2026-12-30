import importlib.util
import io
import json
import subprocess
import sys
import tempfile
import unittest
from contextlib import redirect_stderr, redirect_stdout
from pathlib import Path
from unittest.mock import patch

from scripts import parse_lbre_pdf as lbre


class ParseLbrePdfTest(unittest.TestCase):
    def test_period_variants(self):
        for text, expected in {
            'akhir bulan November 2026': '2026-11',
            'PER : 30 November 2026': '2026-11',
            'Per 31 Oktober 2026': '2026-10',
            'Per tanggal 30-09-2026': '2026-09',
            'Per 31 Agustus\n2026': '2026-08',
            'Per 30 September 2026; posisi akhir bulan Oktober 2026': '2026-10',
        }.items():
            with self.subTest(text=text):
                self.assertEqual(lbre.parse_period_str(text), expected)

    def test_invalid_and_unlabelled_dates_do_not_create_periods(self):
        for text in ['akhir bulan Unknown 2026', 'Per 31 November 2026', 'Surat dikirim 31 Oktober 2026']:
            with self.subTest(text=text):
                self.assertIsNone(lbre.parse_period_str(text))

    def test_import_reports_unparsed_pdf_and_merges_valid_period_without_losing_history(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            source = root / 'test.pdf'
            source.touch()
            output = root / 'lbre_data.json'
            previous = {'2026-11': {'MKNT': {'ticker': 'MKNT'}}}
            output.write_text(json.dumps(previous))
            argv = ['parse_lbre_pdf.py', str(source), '--output', str(output)]
            title = 'Laporan Bulanan\nRegistrasi Pemegang Efek'

            with patch('sys.argv', argv), patch.object(lbre, 'first_page_text', return_value=title):
                with patch.object(lbre, 'parse_lbre', return_value=None), redirect_stderr(io.StringIO()) as errors, redirect_stdout(io.StringIO()):
                    lbre.main()
                self.assertIn('LBRE skipped test.pdf', errors.getvalue())
                self.assertEqual(json.loads(output.read_text()), previous)

                record = {'ticker': 'TEST', 'period': lbre.parse_period_str('Per 31 Oktober 2026')}
                with patch.object(lbre, 'parse_lbre', return_value=record), redirect_stdout(io.StringIO()):
                    lbre.main()
                self.assertEqual(json.loads(output.read_text()), {**previous, '2026-10': {'TEST': record}})

    def test_invalid_existing_json_is_not_overwritten(self):
        with tempfile.TemporaryDirectory() as folder:
            output = Path(folder) / 'lbre_data.json'
            output.write_text('{broken')
            with patch('sys.argv', ['parse_lbre_pdf.py', folder, '--output', str(output)]), redirect_stderr(io.StringIO()), self.assertRaises(SystemExit) as exc:
                lbre.main()
            self.assertEqual(exc.exception.code, 1)
            self.assertEqual(output.read_text(), '{broken')


CONTOH = Path(__file__).parent / 'fixtures' / 'lbre'  # PDF tiruan, semua nama karangan


@unittest.skipUnless(importlib.util.find_spec('pdfplumber'), 'pdfplumber belum terpasang')
class SusunanLbreTest(unittest.TestCase):
    def baca(self, nama):
        return lbre.parse_lbre(str(CONTOH / f'{nama}.pdf'))

    def test_format_baru_direksi_dan_pemegang_besar_satu_tabel(self):
        r = self.baca('format-baru')
        self.assertEqual((r['ticker'], r['period'], r['sent']), ('KRGB', '2026-11', '2026-12-07 10:19'))
        self.assertEqual([m['nama'] for m in r['mgmt']], [f'Pengurus Ke{h}' for h in 'ABCDEFGH'])
        self.assertEqual(r['mgmt'][4]['jabatan'], 'Direksi')
        self.assertEqual([(b['nama'], b['prev'], b['now'], b['nowPct'], b['pengendali'], b['afiliasi']) for b in r['big']],
                         [('PT Induk Karangan', 600000, 590000, 59, True, False), ('Citra Karangan', 55000, 55000, 5.5, False, True)])

    def test_format_baru_bagian_inggris_tidak_ikut(self):
        r = self.baca('format-baru')
        self.assertEqual([x['ket'] for x in r['lt5']], ['Publik - Warkat', 'Publik - Non Warkat', 'Saham Treasuri', 'Total'])
        self.assertEqual([(x['ket'], x['now']) for x in r['freefloat']], [('Jumlah saham Free Float', 240000), ('% Saham Free Float', 24)])
        self.assertEqual([x['tipe'] for x in r['nonwarkatType']], ['Afiliasi dari pengendali', 'Pengendali'])
        self.assertEqual((len(r['ksei']), len(r['ubo']), r['sid']['now']), (2, 1, 7647))

    def test_baris_terpotong_pergantian_halaman_tetap_lengkap(self):
        r = self.baca('format-baru-terpotong')
        self.assertEqual(len(r['mgmt']), 8)
        self.assertEqual([(b['nama'], b['nowPct']) for b in r['big']],
                         [('PT Induk Karangan', 59), ('Citra Karangan', 5.5), ('Dewi Karangan', 6.1), ('PT Empat Karangan', 7.1), ('PT Lima', 8.1)])
        self.assertEqual(len(r['ubo']), 1)

    def test_format_lama_tetap_terbaca_juga_saat_judulnya_di_halaman_lain(self):
        for nama in ('format-lama', 'format-lama-judul-terpisah'):
            with self.subTest(nama=nama):
                r = self.baca(nama)
                self.assertEqual((r['ticker'], r['period'], r['papan']), ('KRGL', '2026-09', 'Utama'))
                self.assertEqual([(m['nama'], m['now'], m['afiliasi']) for m in r['mgmt']], [('Pengurus KeA', 2317900, False), ('Pengurus KeB', 10, True)])
                self.assertEqual([(b['nama'], b['now'], b['nowPct'], b['pengendali']) for b in r['big']], [('PT Induk Karangan', 13333457836, 90.75, True)])

    def test_isi_kosong_hanya_menyentuh_yang_kosong(self):
        with tempfile.TemporaryDirectory() as folder:
            output = Path(folder) / 'lbre_data.json'
            utuh = {'ticker': 'KRGL', 'period': '2026-09', 'mgmt': [{'nama': 'Tetap'}], 'big': [{'nama': 'Tetap'}]}
            lain = {'ticker': 'LAIN', 'period': '2026-11', 'mgmt': [], 'big': []}
            kosong = {'ticker': 'KRGB', 'period': '2026-11', 'mgmt': [], 'big': [], 'sent_months': ['2026-12'], 'baeLamp': {'bae': 'Tetap'}}
            output.write_text(json.dumps({'2026-09': {'KRGL': utuh}, '2026-11': {'KRGB': kosong, 'LAIN': lain}}))
            for putaran, kata in enumerate(('Parsed 1 LBRE', 'Parsed 0 LBRE')):
                with self.subTest(putaran=putaran), patch('sys.argv', ['parse_lbre_pdf.py', str(CONTOH), '--isi-kosong', '--output', str(output)]), \
                        patch.object(lbre, 'collect_tables', wraps=lbre.collect_tables) as dibaca, redirect_stdout(io.StringIO()) as keluaran:
                    lbre.main()
                    self.assertIn(kata if putaran else 'Parsed ', keluaran.getvalue())
                    self.assertEqual(dibaca.call_count, 0 if putaran else 3, 'hanya PDF milik laporan yang kosong yang dibuka')
            data = json.loads(output.read_text())
            self.assertEqual(data['2026-09']['KRGL'], utuh)
            self.assertEqual(data['2026-11']['LAIN'], lain)
            self.assertEqual((len(data['2026-11']['KRGB']['mgmt']), data['2026-11']['KRGB']['baeLamp']), (8, {'bae': 'Tetap'}))

    def test_bagian_inggris_sehalaman_tidak_membuang_akhir_bagian_indonesia(self):
        r = self.baca('format-baru-sehalaman')
        self.assertEqual([b['nama'] for b in r['big']], ['PT Induk Karangan', 'Citra Karangan'])
        self.assertEqual((len(r['lt5']), len(r['freefloat']), len(r['ubo']), r['sid']['now']), (4, 2, 1, 7647))

    def test_isi_kosong_menyebut_yang_tetap_kosong_terpisah_dari_yang_tanpa_pdf(self):
        with tempfile.TemporaryDirectory() as folder:
            output = Path(folder) / 'lbre_data.json'
            ubo = [{'nama': 'Budi Karangan'}]
            output.write_text(json.dumps({'2026-11': {k: {'ticker': k, 'period': '2026-11', 'mgmt': [], 'big': [], 'ubo': ubo} for k in ('KRGB', 'LAIN')}}))
            meleset = {'ticker': 'KRGB', 'period': '2026-11', 'mgmt': [], 'big': [], 'ubo': [], 'freefloat': [], 'v': 1}
            argv = ['parse_lbre_pdf.py', str(CONTOH / 'format-baru.pdf'), '--isi-kosong', '--output', str(output)]
            for _ in range(2):  # yang meleset tidak dicap selesai, jadi putaran kedua membacanya lagi
                with patch('sys.argv', argv), patch.object(lbre, 'parse_lbre', return_value=dict(meleset)), redirect_stdout(io.StringIO()) as keluaran:
                    lbre.main()
                self.assertIn('tetap kosong: 1 laporan (KRGB 2026-11)', keluaran.getvalue())
                self.assertIn('tidak terbaca: 1 laporan (LAIN 2026-11)', keluaran.getvalue())
            self.assertEqual(json.loads(output.read_text())['2026-11']['KRGB']['ubo'], ubo)

    def test_isi_kosong_laporan_awal_tidak_dihitung_mengisi_laporan_koreksi(self):
        with tempfile.TemporaryDirectory() as folder:
            output = Path(folder) / 'lbre_data.json'
            output.write_text(json.dumps({'2026-11': {'KRGB': {'ticker': 'KRGB', 'period': '2026-11', 'koreksi': True, 'mgmt': [], 'big': []}}}))
            with patch('sys.argv', ['parse_lbre_pdf.py', str(CONTOH / 'format-baru.pdf'), '--isi-kosong', '--output', str(output)]), \
                    redirect_stdout(io.StringIO()) as keluaran:
                lbre.main()
            self.assertIn('Terisi: 0 laporan', keluaran.getvalue())
            self.assertIn('tetap kosong: 1 laporan (KRGB 2026-11)', keluaran.getvalue())

    def test_dua_penulis_bersamaan_tidak_saling_menimpa(self):
        with tempfile.TemporaryDirectory() as folder:
            output = Path(folder) / 'lbre_data.json'
            jalan = [subprocess.Popen([sys.executable, lbre.__file__, str(CONTOH / f'{n}.pdf'), '--output', str(output)], stdout=subprocess.DEVNULL)
                     for n in ('format-baru', 'format-lama') * 3]
            self.assertEqual([p.wait() for p in jalan], [0] * 6)
            self.assertEqual({k: list(v) for k, v in json.loads(output.read_text()).items()}, {'2026-11': ['KRGB'], '2026-09': ['KRGL']})
