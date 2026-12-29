"""Regresi: skrip cache/sinkron DB harus membaca sandi hanya dari environment,
tanpa nilai bawaan tertulis, dan gagal dengan pesan jelas bila kosong."""
import os, re, pathlib, subprocess, sys

SKRIP = ["generate_terminal_cache.py", "sync_free_financials.py"]
DIR = pathlib.Path(__file__).resolve().parent

def _src(nama):
    return (DIR / nama).read_text()

def test_tanpa_sandi_bawaan():
    for nama in SKRIP:
        s = _src(nama)
        assert re.search(r'AVENIR_DB_PASS["\']\s*,\s*["\']', s) is None, f"{nama}: masih ada sandi bawaan"
        assert '_wajib_env("AVENIR_DB_PASS")' in s, f"{nama}: tidak membaca lewat _wajib_env"
        assert 'raise SystemExit' in s, f"{nama}: tidak gagal dengan pesan jelas"

def test_helper_gagal_jelas():
    # _wajib_env harus melempar SystemExit berisi nama variabel saat kosong
    ns = {"os": os}
    src = _src(SKRIP[0])
    m = re.search(r'def _wajib_env.*?\n(?:    .*\n|\n)+', src)
    assert m, "definisi _wajib_env tak ditemukan"
    exec(m.group(0), ns)
    os.environ.pop("AVENIR_DB_PASS", None)
    try:
        ns["_wajib_env"]("AVENIR_DB_PASS")
    except SystemExit as e:
        assert "AVENIR_DB_PASS" in str(e)
    else:
        raise AssertionError("tidak melempar SystemExit saat env kosong")

if __name__ == "__main__":
    test_tanpa_sandi_bawaan(); test_helper_gagal_jelas()
    print("OK: kedua tes regresi lolos")
