"""Regresi + eksekusi: kedua skrip mengambil konfigurasi DB dari .env Laravel (DB_*)
lalu environment (AVENIR_DB_*), tanpa nilai bawaan tertanam / database salah, dan
gagal dengan pesan jelas HANYA bila kredensial benar-benar kosong.
Jalankan: python3 scripts/python/test_db_pass_env.py"""
import os, re, sys, types, tempfile, pathlib

DIR = pathlib.Path(__file__).resolve().parent
GEN = (DIR / "generate_terminal_cache.py").read_text()
SYNC = (DIR / "sync_free_financials.py").read_text()
CMD = (DIR.parents[1] / "app/Console/Commands/BuildTerminalDataCommand.php").read_text()

def _extract(src, name):
    m = re.search(r'(?ms)^def %s\b.*?(?=^\S)' % re.escape(name), src + "\n\x00")
    assert m, "fungsi %s tak ditemukan" % name
    return m.group(0).replace("\x00", "")

def _stub_pymysql(rec):
    mod = types.SimpleNamespace()
    def connect(**kw):
        rec.append(kw); return object()
    mod.connect = connect
    return mod

def _ns(src, names):
    ns = {"os": os}
    for n in names:
        exec(_extract(src, n), ns)
    return ns

def _clear_env():
    for k in ["AVENIR_DB_HOST","AVENIR_DB_PORT","AVENIR_DB_USER","AVENIR_DB_NAME","AVENIR_DB_PASS"]:
        os.environ.pop(k, None)

def _write_env(d, **kv):
    p = pathlib.Path(d) / ".env"
    p.write_text("\n".join(f'{k}={v}' for k, v in kv.items()) + "\n")
    return d

# ---- static guards ----
def test_static():
    for nama, s in [("generate", GEN), ("sync", SYNC)]:
        assert "db_avenir_live" not in s, f"{nama}: masih default ke database live"
        assert re.search(r'AVENIR_DB_PASS["\']\s*,\s*["\']', s) is None, f"{nama}: sandi bawaan"
        assert "_wajib_env" not in s, f"{nama}: helper lama masih ada"
    assert "putenv(" not in CMD, "caller: putenv harusnya dihapus"
    assert "$pyRet !== 0" in CMD and "Log::warning" in CMD, "caller: kegagalan tak terlihat"
    assert "@exec(" not in CMD, "caller: @exec diam-diam"
    # tulis atomik + tidak menelan kegagalan + tidak menimpa kosong
    assert "_tulis_atomik" in GEN and "os.replace" in GEN and "tempfile" in GEN, "generate: bukan tulis atomik"
    assert "Catatan koneksi DB" not in GEN, "generate: masih menelan error DB"
    assert GEN.count("sys.exit(1)") >= 3, "generate: tak berhenti saat gagal/kosong"
    # pesan ke admin tanpa rincian server (output skrip tak masuk log/pesan)
    assert "array_slice($pyOut" not in CMD, "caller: jangan bocorkan keluaran skrip ke log"

# ---- generate_terminal_cache: resolve reads .env, targets right DB, clear abort ----
def test_generate_resolve():
    _clear_env()
    ns = _ns(GEN, ["load_env", "_resolve_db_config"])
    with tempfile.TemporaryDirectory() as d:
        _write_env(d, DB_HOST="demo-host", DB_PORT="3307", DB_USERNAME="demo_user",
                   DB_DATABASE="db_avenir_demo", DB_PASSWORD="x-env-pass")
        host, port, user, pw, db = ns["_resolve_db_config"](root=d)
        assert (host, port, user, pw, db) == ("demo-host", 3307, "demo_user", "x-env-pass", "db_avenir_demo"), (host,port,user,pw,db)
    # missing password -> clear SystemExit
    with tempfile.TemporaryDirectory() as d:
        _write_env(d, DB_USERNAME="u", DB_DATABASE="db_x")
        try:
            ns["_resolve_db_config"](root=d); raise AssertionError("tak abort saat sandi kosong")
        except SystemExit as e:
            assert "DB_PASSWORD" in str(e)

def test_generate_connect_uses_resolved():
    _clear_env()
    rec = []
    ns = {"os": os, "pymysql": _stub_pymysql(rec)}
    for n in ["load_env", "_resolve_db_config", "get_db_connection"]:
        exec(_extract(GEN, n), ns)
    with tempfile.TemporaryDirectory() as d:
        _write_env(d, DB_HOST="h2", DB_PORT="3306", DB_USERNAME="u2",
                   DB_DATABASE="db_demo2", DB_PASSWORD="p2")
        # point resolver at temp root
        _orig = ns["_resolve_db_config"]
        ns["get_db_connection"].__globals__["_resolve_db_config"] = (lambda root=None, _o=_orig, _d=d: _o(root=_d))
        ns["get_db_connection"]()
    assert rec and rec[-1]["database"] == "db_demo2" and rec[-1]["user"] == "u2" and rec[-1]["password"] == "p2", rec

# ---- sync_free_financials: DB_PASSWORD present -> NO abort (eager-eval bug fixed) ----
def test_sync_no_abort_when_env_has_pass():
    _clear_env()
    rec = []
    ns = {"os": os, "pymysql": _stub_pymysql(rec)}
    for n in ["load_env", "get_db_connection"]:
        exec(_extract(SYNC, n), ns)
    with tempfile.TemporaryDirectory() as d:
        _write_env(d, DB_HOST="sh", DB_USERNAME="su", DB_DATABASE="sdb", DB_PASSWORD="spass")
        ns["get_db_connection"](d)   # must NOT raise
    assert rec and rec[-1]["password"] == "spass" and rec[-1]["database"] == "sdb", rec

def test_sync_abort_when_no_pass():
    _clear_env()
    ns = {"os": os, "pymysql": _stub_pymysql([])}
    for n in ["load_env", "get_db_connection"]:
        exec(_extract(SYNC, n), ns)
    with tempfile.TemporaryDirectory() as d:
        _write_env(d, DB_HOST="sh", DB_USERNAME="su", DB_DATABASE="sdb")  # no DB_PASSWORD
        try:
            ns["get_db_connection"](d); raise AssertionError("tak abort saat sandi kosong")
        except SystemExit as e:
            assert "DB_PASSWORD" in str(e) or "AVENIR_DB_PASS" in str(e)

if __name__ == "__main__":
    test_static()
    test_generate_resolve()
    test_generate_connect_uses_resolved()
    test_sync_no_abort_when_env_has_pass()
    test_sync_abort_when_no_pass()
    print("OK: 5 tes lolos (eksekusi nyata resolusi DB + penjagaan statik)")
