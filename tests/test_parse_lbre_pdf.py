import io
import json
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