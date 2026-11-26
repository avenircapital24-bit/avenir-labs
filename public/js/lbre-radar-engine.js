/* =====================================================================
   Laporan Bulanan Registrasi Pemegang Efek (LBRE) — IDX, terbit bulanan.
   Data: LBRE[periode 'YYYY-MM'][ticker] = isi laporan apa adanya.
   Analisis = delta bulan ini vs bulan sebelumnya (kolom "sebelumnya" di laporan),
   plus riwayat antar-periode bila beberapa bulan sudah tersimpan.
   ===================================================================== */
(function () {
  'use strict';
  var LBRE = (typeof window !== "undefined" && window.LBRE && typeof window.LBRE === "object") ? window.LBRE : {};
  function syncLbre() {
    if (typeof window !== "undefined" && window.LBRE && typeof window.LBRE === "object" && Object.keys(window.LBRE).length > 0) {
      LBRE = window.LBRE;
    }
    return LBRE;
  }
  if (typeof window !== "undefined") {
    window.LBRE = LBRE;
    window.setLbreData = function (data) {
      if (data && typeof data === "object") {
        LBRE = data;
        window.LBRE = data;
      }
    };
  }
  var HIJAU = '#46C46E', MERAH = '#E2705C', REDUP = '#7C7C76', EMAS = '#C9A227';
  var BULAN = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  var BULAN_P = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); }
  function rb(x) { return x == null || !isFinite(x) ? '—' : Math.round(x).toLocaleString('id-ID'); }
  function pc(x, d) { return x == null || !isFinite(x) ? '—' : x.toLocaleString('id-ID', { minimumFractionDigits: d == null ? 2 : d, maximumFractionDigits: d == null ? 2 : d }) + '%'; }
  /* ===== harga penutupan EOD harian & estimasi nilai (saham × harga) ===== */
  var BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  function tglS(d) { var a = String(d).split('-'); return +a[2] + ' ' + BLN[+a[1] - 1] + ' ' + a[0]; }
  function eodAt(t, tgl) {
    var E = window.AVENIR_EOD; if (!E || !E.c[t]) return null;
    var c = E.c[t], i = E.days.length - 1;
    if (tgl) while (i >= 0 && E.days[i] > tgl) i--;
    while (i >= 0 && !c[i]) i--;
    return i < 0 ? null : { p: c[i], d: E.days[i] };
  }
  function rpS(x) {
    var a = Math.abs(x), f = function (v, d) { return v.toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d }); };
    return a >= 1e12 ? 'Rp ' + f(a / 1e12, 2) + ' T' : a >= 1e9 ? 'Rp ' + f(a / 1e9, 1) + ' M' : a >= 1e6 ? 'Rp ' + f(a / 1e6, 1) + ' jt' : 'Rp ' + Math.round(a).toLocaleString('id-ID');
  }
  window.avRp = function (t, saham) { var e = eodAt(t); return e && saham != null && isFinite(saham) ? rpS(saham * e.p) : '—'; };
  window.avRpD = function (t, d) { var e = eodAt(t); if (!e || d == null || !isFinite(d) || !d) return ''; return '<span style="color:' + (d > 0 ? '#46C46E' : '#E2705C') + '">≈ ' + (d > 0 ? '+' : '−') + rpS(d * e.p) + '</span>'; };
  window.avEodTag = function (t, total) { var e = eodAt(t); if (!e) return ''; return ' · Harga EOD ' + tglS(e.d) + ': <b>Rp ' + e.p.toLocaleString('id-ID') + '</b>' + (total ? ' · kapitalisasi ≈ <b>' + rpS(total * e.p) + '</b>' : ''); };
  window.avEodNote = function (t) { var e = eodAt(t); return e ? '<div class="ovNote">Nilai (est.) = jumlah saham × harga penutupan EOD ' + tglS(e.d) + ' (Rp ' + e.p.toLocaleString('id-ID') + '); ikut bergerak tiap hari bursa. Nilai di bawah Δ saham = perubahan saham × harga EOD terakhir, bukan harga transaksi.</div>' : ''; };
  function sg(x, f) { return x == null || !isFinite(x) ? '—' : (x > 0 ? '+' : x < 0 ? '−' : '') + f(Math.abs(x)); }
  function warna(x) { return !x ? REDUP : x > 0 ? HIJAU : MERAH; }
  function per(p) { var a = p.split('-'); return BULAN_P[+a[1]] + ' ' + a[0]; }
  function perS(p) { var a = p.split('-'); return BULAN[+a[1]] + ' ' + a[0].slice(2); }
  function bulanLalu(p) { var a = p.split('-').map(Number); a[1]--; if (!a[1]) { a[1] = 12; a[0]--; } return a[0] + '-' + (a[1] < 10 ? '0' : '') + a[1]; }
  function kunci(n) { return String(n || '').toLowerCase().replace(/[^a-z]/g, ''); }
  function lev(a, b) { var m = a.length, n = b.length, d = [], i, k; for (i = 0; i <= m; i++) d[i] = [i]; for (k = 0; k <= n; k++) d[0][k] = k;
    for (i = 1; i <= m; i++) for (k = 1; k <= n; k++) d[i][k] = Math.min(d[i - 1][k] + 1, d[i][k - 1] + 1, d[i - 1][k - 1] + (a[i - 1] === b[k - 1] ? 0 : 1)); return d[m][n]; }
  /* nama yang sama walau ejaan berbeda tipis antarbulan (mis. Anggraeni / Anggraini) */
  function samaNama(a, b) { a = kunci(a); b = kunci(b); return a === b || (a.slice(0, 6) === b.slice(0, 6) && lev(a, b) <= 2); }
  /* jabatan rinci dari lampiran BAE (mis. "Wakil Komisaris Utama / Komisaris Independen") */
  function jabL(r, nama) {
    var L = (r && r.baeLamp && r.baeLamp.jabatan) || [], k = kunci(nama);
    var x = L.filter(function (y) { var q = kunci(y.nama); return samaNama(y.nama, nama) || (k.length >= 8 && (q.indexOf(k) === 0 || k.indexOf(q) === 0)) || (k.length >= 8 && q.indexOf(k.slice(0, 10)) === 0); })[0];
    return x || null;
  }
  function judul(s) { return String(s || '').toLowerCase().replace(/(^|[\s\/(])([a-z])/g, function (a, b, c) { return b + c.toUpperCase(); }); }
  function jabD(r, m) { var x = jabL(r, m.nama); return x ? judul(x.jabatan) : m.jabatan; }
  function namaD(r, m) { var x = jabL(r, m.nama); return x && /\($/.test(m.nama.replace(/\s*\w*$/, '(')) && x.nama.length > m.nama.length ? judul(x.nama) : m.nama; }
  function periods() { syncLbre(); return Object.keys(LBRE || {}).sort(); }
  function latest() { var p = periods(); return p[p.length - 1]; }
  function rec(t, p) { syncLbre(); return ((LBRE || {})[p || latest()] || {})[t] || null; }
  function lastRec(t) { var p = periods(); for (var i = p.length - 1; i >= 0; i--) if (LBRE[p[i]] && LBRE[p[i]][t]) return LBRE[p[i]][t]; return null; }
  function ff(r, key) { var x = (r.freefloat || []).filter(function (f) { return f.ket.indexOf(key) === 0; })[0]; return x || null; }
  function ffPct(r) { return ff(r, '% Saham Free Float'); }
  function lt(r, k) { return (r.lt5 || []).filter(function (x) { return x.ket === k; })[0] || null; }
  var PENDEK = [['seluruh pemegang', 'Non-warkat pemegang <5%'], ['Direksi dan Dewan', 'Direksi & komisaris <5%'], ['oleh Pengendali kurang', 'Pengendali <5%'], ['Afiliasi dari Pengendali', 'Afiliasi pengendali <5%'], ['tresuri', 'Treasuri <5%'], ['lock up', 'Lock-up <5%'], ['Modal', 'Modal ventura & PE <5%'], ['sita atau blokir', 'Disita / diblokir <5%'], ['penerima manfaat', 'Disetujui Bursa sebagai free float'], ['Jumlah saham Free Float', 'Saham free float'], ['tercatat di Bursa', 'Saham tercatat di bursa'], ['% Saham Free Float', '% free float']];
  function pendek(k) { for (var i = 0; i < PENDEK.length; i++) if (k.indexOf(PENDEK[i][0]) >= 0) return PENDEK[i][1]; return k; }
  function tr(a, h) { return '<tr' + (a || '') + '>' + h + '</tr>'; }
  function td(v, st) { return '<td' + (st ? ' style="' + st + '"' : '') + '>' + v + '</td>'; }
  var R = 'text-align:right';

  /* ---------- ringkasan delta per emiten ---------- */
  function ringkas(r) {
    var sid = r.sid || {}, f = ffPct(r) || {}, tr5 = lt(r, 'Saham Treasuri') || {};
    var m = (r.mgmt || []).filter(function (x) { return x.prev != null && x.now != null && x.prev !== x.now; });
    var big = (r.big || []).filter(function (x) { return x.prev !== x.now; });
    var mNet = m.reduce(function (a, x) { return a + (x.now - x.prev); }, 0);
    return {
      t: r.ticker, nama: r.nama, period: r.period, koreksi: r.koreksi,
      sidNow: sid.now, sidChg: sid.chg, sidPct: sid.prev ? 100 * sid.chg / sid.prev : null,
      ffNow: f.now, ffChg: f.now != null && f.prev != null ? f.now - f.prev : null,
      trNow: tr5.now, trChg: tr5.now != null && tr5.prev != null ? tr5.now - tr5.prev : null,
      mgmt: m, mNet: mNet, big: big,
      afChg: (function () { var a = ff(r, 'Jumlah saham non-warkat dimiliki oleh Afiliasi'); return a && a.now != null && a.prev != null ? a.now - a.prev : 0; })(),
      shares: (ff(r, 'Jumlah saham tercatat') || {}).now,
      ubo: (r.ubo || []).map(function (u) { return u.nama; }).filter(function (v, i, a) { return a.indexOf(v) === i; })
    };
  }

  /* temuan otomatis: hanya perubahan yang berarti */
  function temuan(S) {
    var out = [];
    S.forEach(function (s) {
      if (s.ffChg != null && Math.abs(s.ffChg) >= 0.5)
        out.push({ w: Math.abs(s.ffChg) * 3, t: s.t, c: s.ffChg < 0 ? MERAH : HIJAU,
          x: 'Free float ' + (s.ffChg < 0 ? 'turun ' : 'naik ') + pc(Math.abs(s.ffChg)).replace('%', ' poin') + ' ke ' + pc(s.ffNow) });
      if (s.sidPct != null && Math.abs(s.sidPct) >= 3)
        out.push({ w: Math.abs(s.sidPct), t: s.t, c: warna(s.sidChg),
          x: 'Jumlah pemegang ' + (s.sidChg > 0 ? 'naik ' : 'turun ') + rb(Math.abs(s.sidChg)) + ' (' + sg(s.sidPct, function (v) { return pc(v, 1); }) + ') ke ' + rb(s.sidNow) });
      s.big.forEach(function (b) {
        var d = (b.nowPct || 0) - (b.prevPct || 0);
        out.push({ w: 6 + Math.abs(d) * 5, t: s.t, c: warna(b.now - b.prev),
          x: esc(b.nama) + (b.now > b.prev ? ' menambah ' : ' mengurangi ') + rb(Math.abs(b.now - b.prev)) + ' saham (' + pc(b.prevPct) + ' → ' + pc(b.nowPct) + ')' });
      });
      s.mgmt.forEach(function (m) {
        out.push({ w: 5, t: s.t, c: warna(m.now - m.prev),
          x: esc(m.jabatan) + ' ' + esc(m.nama) + (m.now > m.prev ? ' menambah ' : ' mengurangi ') + rb(Math.abs(m.now - m.prev)) + ' saham (' + rb(m.prev) + ' → ' + rb(m.now) + ')' });
      });
      if (s.afChg && s.shares && Math.abs(s.afChg) / s.shares >= 0.001) out.push({ w: 5 + 300 * Math.abs(s.afChg) / s.shares, t: s.t, c: s.afChg > 0 ? MERAH : HIJAU,
        x: 'Afiliasi pengendali (porsi <5%) ' + (s.afChg > 0 ? 'menambah ' : 'mengurangi ') + rb(Math.abs(s.afChg)) + ' saham (' + pc(100 * Math.abs(s.afChg) / s.shares) + ' dari saham tercatat)' });
      if (s.trChg) out.push({ w: 4, t: s.t, c: s.trChg > 0 ? EMAS : REDUP,
        x: 'Saham treasuri ' + (s.trChg > 0 ? 'bertambah ' : 'berkurang ') + rb(Math.abs(s.trChg)) + ' (buyback / penjualan kembali)' });
    });
    return out.sort(function (a, b) { return b.w - a.w; });
  }

  function kotak(k, v, n, c) {
    return '<div class="ovKotak"><div class="k">' + esc(k) + '</div><div class="v"' + (c ? ' style="color:' + c + '"' : '') + '>' + v + '</div><div class="n">' + (n || '') + '</div></div>';
  }

  /* =================== GLOBAL: semua emiten =================== */
  var urut = { k: 'sidPct', d: -1 }, pilihP = null;
  function gambarGlobal() {
    var host = document.getElementById('lbreBody'); if (!host) return;
    var P = periods(); if (!P.length) { host.innerHTML = '<div class="kosongGrafik">Belum ada laporan bulanan.</div>'; return; }
    var p = pilihP && LBRE[pilihP] ? pilihP : latest();
    var S = Object.keys(LBRE[p]).map(function (t) { return ringkas(LBRE[p][t]); });
    var naik = S.filter(function (s) { return s.sidChg > 0; }).length;
    var totChg = S.reduce(function (a, s) { return a + (s.sidChg || 0); }, 0);
    var ffT = S.filter(function (s) { return s.ffChg < -0.05; }).length, ffN = S.filter(function (s) { return s.ffChg > 0.05; }).length;
    var mg = S.reduce(function (a, s) { return a + s.mgmt.length; }, 0);
    var kor = S.filter(function (s) { return s.koreksi; }).length;

    var kepala = '<div class="lbHead"><div><div class="lbT">Radar Kepemilikan</div>' +
      '<div class="lbS">Sumber: laporan registrasi pemegang efek bulanan (BAE) · posisi akhir ' + per(p) + ' · ' + S.length + ' emiten · perubahan dibanding akhir bulan sebelumnya</div></div>' +
      (P.length > 1 ? '<select class="lbSel" id="lbPer">' + P.slice().reverse().map(function (x) { return '<option value="' + x + '"' + (x === p ? ' selected' : '') + '>' + per(x) + '</option>'; }).join('') + '</select>' : '') + '</div>';

    var strip = '<div class="ovStrip">' +
      kotak('Emiten melapor', rb(S.length), kor ? kor + ' laporan koreksi' : '') +
      kotak('Δ jumlah pemegang', sg(totChg, rb), naik + ' naik · ' + (S.length - naik) + ' turun', warna(totChg)) +
      kotak('Free float', ffT + ' turun · ' + ffN + ' naik', 'perubahan > 0,05 poin') +
      kotak('Transaksi manajemen', rb(mg), 'direksi/komisaris yang saldonya berubah') + '</div>';

    var T = temuan(S).slice(0, 12);
    var tem = '<div class="lbBox"><div class="lbBT">Perubahan terbesar bulan ini</div>' +
      (T.length ? T.map(function (x) {
        return '<div class="lbTem" data-go="' + x.t + '"><b>' + x.t + '</b><span style="color:' + x.c + '">●</span><span>' + x.x + '</span></div>';
      }).join('') : '<div class="kosongGrafik">Tidak ada perubahan berarti.</div>') + '</div>';

    var kol = [['t', 'Emiten'], ['sidNow', 'Pemegang'], ['sidChg', 'Δ pemegang'], ['sidPct', 'Δ %'], ['ffNow', 'Free float'], ['ffChg', 'Δ FF (poin)'], ['mNet', 'Δ saham manajemen'], ['big', '≥5% berubah'], ['trChg', 'Δ treasuri'], ['ubo', 'Pemilik manfaat']];
    S.sort(function (a, b) {
      var k = urut.k, x = k === 'big' ? a.big.length : k === 'ubo' ? a.ubo.join() : a[k], y = k === 'big' ? b.big.length : k === 'ubo' ? b.ubo.join() : b[k];
      if (typeof x === 'string') return urut.d * x.localeCompare(y);
      return urut.d * ((x == null ? -1e18 : x) - (y == null ? -1e18 : y));
    });
    var tabel = '<div class="tableWrap lbTbl"><table class="tbl"><thead><tr>' + kol.map(function (c, i) {
      return '<th data-srt="' + c[0] + '"' + (i ? ' style="' + R + '"' : '') + '>' + c[1] + (urut.k === c[0] ? (urut.d < 0 ? ' ▾' : ' ▴') : '') + '</th>';
    }).join('') + '</tr></thead><tbody>' + S.map(function (s) {
      return tr(' data-go="' + s.t + '" class="lbRow"',
        td('<b>' + s.t + '</b>' + (s.koreksi ? '<span class="shBadge" style="background:rgba(217,155,62,.14);color:#D99B3E">Koreksi</span>' : '') + '<div class="shSub">' + esc((s.nama || '').slice(0, 34)) + '</div>') +
        td(rb(s.sidNow), R) + td('<span style="color:' + warna(s.sidChg) + '">' + sg(s.sidChg, rb) + '</span>', R) +
        td('<span style="color:' + warna(s.sidChg) + '">' + sg(s.sidPct, function (v) { return pc(v, 1); }) + '</span>', R) +
        td(pc(s.ffNow), R) + td('<span style="color:' + warna(s.ffChg) + '">' + sg(s.ffChg, function (v) { return v.toLocaleString('id-ID', { maximumFractionDigits: 2 }); }) + '</span>', R) +
        td(s.mgmt.length ? '<span style="color:' + warna(s.mNet) + '">' + sg(s.mNet, rb) + '</span><div class="shSub">' + s.mgmt.length + ' orang</div>' : '—', R) +
        td(s.big.length ? s.big.length + ' pihak' : '—', R) +
        td(s.trChg ? '<span style="color:' + (s.trChg > 0 ? EMAS : REDUP) + '">' + sg(s.trChg, rb) + '</span>' : '—', R) +
        td(esc(s.ubo.join(', ').slice(0, 40)) || '—', R));
    }).join('') + '</tbody></table></div>';

    host.innerHTML = kepala + strip + tem + tabel;
    host.querySelectorAll('[data-srt]').forEach(function (th) { th.onclick = function () { var k = th.dataset.srt; urut = { k: k, d: urut.k === k ? -urut.d : -1 }; gambarGlobal(); }; });
    host.querySelectorAll('[data-go]').forEach(function (r) { r.onclick = function () { buka(r.dataset.go); }; });
    var sel = document.getElementById('lbPer'); if (sel) sel.onchange = function () { pilihP = sel.value; gambarGlobal(); };
  }
  function buka(t) {
    window.__lbreTab = true;
    if (window.setSelected) window.setSelected('E:' + t);
    setTimeout(function () {
      if (window.switchTab) window.switchTab('shPane');
      setTimeout(function () { var b = document.querySelector('.shTab[data-sh="lbre"]'); if (b) b.click(); window.scrollTo(0, 0); }, 150);
    }, 150);
  }

  /* =================== DETAIL: satu emiten =================== */
  /* tabel riwayat; rg = jendela bulan (1, 3, 6, 12) mengikuti pilihan periode di grafik */
  function riwayatTabel(t, rg) {
    var Pall = periods().filter(function (p) { return LBRE[p][t]; });
    var akhir = Pall[Pall.length - 1], win = [], q = akhir;
    for (var i = 0; i < rg; i++) { win.push(q); q = bulanLalu(q); }
    var P = Pall.filter(function (p) { return win.indexOf(p) >= 0; }); if (!P.length) P = [akhir];
    var RR = P.map(function (p) { return LBRE[p][t]; });
    var Q = RR.map(ringkas);

      var tab = '<div class="lbBox"><div class="lbBT">Riwayat bulanan</div><div class="tableWrap"><table class="tbl"><thead><tr><th>Periode</th><th style="' + R + '">Pemegang</th><th style="' + R + '">Δ</th><th style="' + R + '">Free float</th><th style="' + R + '">Δ FF</th><th style="' + R + '">≥5% (porsi)</th><th style="' + R + '">Direksi & komisaris</th><th style="' + R + '">Treasuri</th></tr></thead><tbody>' +
        P.slice().reverse().map(function (p) { var r2 = LBRE[p][t], q = ringkas(r2);
          var b5 = (r2.big || []).reduce(function (a, x) { return a + (x.nowPct || 0); }, 0);
          var mg = (r2.mgmt || []).reduce(function (a, x) { return a + (x.now || 0); }, 0);
          return tr('', td(per(p) + (r2.koreksi ? ' <span class="shBadge" style="background:rgba(217,155,62,.14);color:#D99B3E">Koreksi</span>' : '')) + td(rb(q.sidNow), R) + td('<span style="color:' + warna(q.sidChg) + '">' + sg(q.sidChg, rb) + '</span>', R) + td(pc(q.ffNow), R) +
            td('<span style="color:' + warna(q.ffChg) + '">' + sg(q.ffChg, function (v) { return v.toLocaleString('id-ID', { maximumFractionDigits: 2 }); }) + '</span>', R) + td(pc(b5), R) + td(rb(mg), R) + td(rb(q.trNow), R)); }).join('') + '</tbody></table></div></div>';

      /* pemegang >=5% per bulan */
      var namaB = []; RR.forEach(function (r2) { (r2.big || []).forEach(function (x) { if (!namaB.some(function (n) { return samaNama(n, x.nama); })) namaB.push(x.nama); }); });
      var big5 = namaB.length ? '<div class="lbBox"><div class="lbBT">Pemegang ≥5% per bulan</div><div class="tableWrap"><table class="tbl"><thead><tr><th>Pemegang</th>' + P.map(function (p) { return '<th style="' + R + '">' + perS(p) + '</th>'; }).join('') + '<th style="' + R + '">Δ saham sejak ' + perS(P[0]) + '</th></tr></thead><tbody>' +
        namaB.map(function (n) {
          var v = RR.map(function (r2) { return (r2.big || []).filter(function (x) { return samaNama(x.nama, n); }).reduce(function (a, x) { return { now: (a.now || 0) + (x.now || 0), pct: (a.pct || 0) + (x.nowPct || 0) }; }, {}); });
          var first = (RR[0].big || []).filter(function (x) { return samaNama(x.nama, n); })[0], d = v[v.length - 1].now != null && first ? v[v.length - 1].now - first.prev : null;
          return tr('', td('<b>' + esc(n) + '</b>') + v.map(function (z) { return td(z.pct != null ? pc(z.pct) : '—', R); }).join('') + td('<span style="color:' + warna(d) + '">' + sg(d, rb) + '</span>', R));
        }).join('') + '</tbody></table></div></div>' : '';

      /* direksi & komisaris: hanya yang saldonya pernah berubah atau masuk/keluar */
      var namaM = []; RR.forEach(function (r2) { (r2.mgmt || []).forEach(function (x) { var k = namaM.filter(function (n) { return samaNama(n, x.nama); })[0]; if (!k) namaM.push(x.nama); else if (r2 === RR[RR.length - 1]) namaM[namaM.indexOf(k)] = x.nama; }); });
      var rowsM = namaM.map(function (n) {
        var v = RR.map(function (r2) { var x = (r2.mgmt || []).filter(function (y) { return samaNama(y.nama, n); })[0]; return x ? x.now : null; });
        var f0 = (RR[0].mgmt || []).filter(function (y) { return samaNama(y.nama, n); })[0];
        var base = f0 ? f0.prev : null, ada = v.filter(function (z) { return z != null; });
        var berubah = ada.length !== v.length || (base != null && ada.some(function (z) { return z !== base; })) || ada.some(function (z) { return z !== ada[0]; });
        return { n: n, v: v, base: base, berubah: berubah, jab: ((RR[RR.length - 1].mgmt || []).filter(function (y) { return samaNama(y.nama, n); })[0] || f0 || {}).jabatan || 'keluar' };
      }).filter(function (r3) { return r3.berubah; });
      var mgH = '<div class="lbBox"><div class="lbBT">Direksi & komisaris yang saldonya berubah · ' + rowsM.length + ' dari ' + namaM.length + ' orang</div>' + (rowsM.length ? '<div class="tableWrap"><table class="tbl"><thead><tr><th>Nama</th><th>Jabatan</th><th style="' + R + '">Akhir ' + perS(bulanLalu(P[0])) + '</th>' + P.map(function (p) { return '<th style="' + R + '">' + perS(p) + '</th>'; }).join('') + '<th style="' + R + '">Δ total</th></tr></thead><tbody>' +
        rowsM.map(function (r3) { var last = r3.v[r3.v.length - 1], d = last != null && r3.base != null ? last - r3.base : null;
          return tr('', td('<b>' + esc(r3.n) + '</b>') + td(esc(r3.jab)) + td(rb(r3.base), R) + r3.v.map(function (z, i) { var pv = i ? r3.v[i - 1] : r3.base; return td(z == null ? '<span class="shSub">tidak tercantum</span>' : '<span style="color:' + (pv != null && z !== pv ? warna(z - pv) : 'inherit') + '">' + rb(z) + '</span>', R); }).join('') + td('<span style="color:' + warna(d) + '">' + sg(d, rb) + '</span>', R)); }).join('') + '</tbody></table></div>' : '<div class="kosongGrafik">Tidak ada perubahan saldo.</div>') + '</div>';

      /* klasifikasi investor KSEI: perubahan N bulan (dasar = laporan N bulan sebelum akhir, bila ada) */
      var targetBase = Pall[Pall.length - 1]; for (var z = 0; z < rg; z++) targetBase = bulanLalu(targetBase);
      var pBase = Pall.indexOf(targetBase) >= 0 ? targetBase : P[0];
      var pAkhir = Pall[Pall.length - 1], pPrev = Pall.length > 1 ? Pall[Pall.length - 2] : pBase;
      var rA = LBRE[pAkhir][t], rB = LBRE[pBase][t], rP = LBRE[pPrev][t];
      function kmap(r2) { var m = {}; (r2.ksei || []).forEach(function (x) { m[x.tipe] = x.saham; }); return m; }
      var mA = kmap(rA), mB = kmap(rB), mP = kmap(rP);
      var klR = Object.keys(mA).concat(Object.keys(mB).filter(function (k) { return !(k in mA); })).map(function (k) { var a2 = mB[k] || 0, b2 = mA[k] || 0, c2 = mP[k] || 0; return { k: k, a: a2, d: b2 - a2, dm: b2 - c2, now: b2 }; })
        .filter(function (x) { return x.d || x.now; }).sort(function (x, y) { return Math.abs(y.d) - Math.abs(x.d); }).slice(0, 12);
      var totK = (rA.ksei || []).reduce(function (a3, x) { return a3 + (x.saham || 0); }, 0);
      var klH = '<div class="lbBox"><div class="lbBT">Pergeseran klasifikasi investor scripless (KSEI) · ' + perS(pBase) + ' → ' + perS(pAkhir) + '</div>' +
        (pBase === pAkhir ? '<div class="kosongGrafik">Belum ada laporan bulan sebelumnya untuk dibandingkan.</div>' :
        '<div class="tableWrap"><table class="tbl"><thead><tr><th>Kelas</th><th style="' + R + '">' + perS(pBase) + '</th><th style="' + R + '">' + perS(pAkhir) + '</th><th style="' + R + '">Δ bulan terakhir</th><th style="' + R + '">Δ sejak ' + perS(pBase) + '</th><th style="' + R + '">Porsi kini</th></tr></thead><tbody>' +
        klR.map(function (x) { return tr('', td(esc(x.k)) + td(rb(x.a), R) + td(rb(x.now), R) + td('<span style="color:' + warna(x.dm) + '">' + sg(x.dm, rb) + '</span>', R) + td('<b style="color:' + warna(x.d) + '">' + sg(x.d, rb) + '</b>', R) + td(pc(100 * x.now / totK, 1), R)); }).join('') +
        '</tbody></table></div><div class="lbMeta" style="margin:6px 0 0">12 kelas dengan perubahan terbesar sejak ' + per(pBase) + '.</div>') + '</div>';

      return tab + big5 + mgH + klH;
  }

  window.lbreIsi = function (t) {
    var r = lastRec(t);
    if (!r) return '<div class="kosongGrafik">Belum ada Laporan Bulanan Registrasi Pemegang Efek untuk ' + esc(t) + '.</div>';
    var s = ringkas(r), f = ffPct(r) || {}, tot = lt(r, 'Total') || {}, un = r.unlisted || {};
    var tercatat = ff(r, 'Jumlah saham tercatat') || {};
    var meta = '<div class="lbMeta">Posisi akhir <b>' + per(r.period) + '</b> · BAE ' + esc(r.bae || '—') + ' · ' + esc(r.nomor || '') + ' · dikirim ' + esc(r.sent || '—') +
      (r.koreksi ? ' · <span style="color:#D99B3E;font-weight:700">laporan koreksi</span>' : '') + window.avEodTag(t, tot.now) + '</div>';
    var strip = '<div class="ovStrip">' +
      kotak('Jumlah pemegang (SID)', rb(s.sidNow), '<span style="color:' + warna(s.sidChg) + '">' + sg(s.sidChg, rb) + ' (' + sg(s.sidPct, function (v) { return pc(v, 1); }) + ')</span>') +
      kotak('Free float', pc(f.now), '<span style="color:' + warna(s.ffChg) + '">' + sg(s.ffChg, function (v) { return v.toLocaleString('id-ID', { maximumFractionDigits: 2 }); }) + ' poin</span> dari ' + pc(f.prev)) +
      kotak('Saham beredar', rb(tot.now), 'tercatat di bursa ' + rb(tercatat.now)) +
      kotak('Saham treasuri', rb((lt(r, 'Saham Treasuri') || {}).now), s.trChg ? '<span style="color:' + EMAS + '">' + sg(s.trChg, rb) + '</span>' : 'tidak berubah') + '</div>';

    function delta(a, b) { return b == null || a == null ? '—' : '<span style="color:' + warna(b - a) + '">' + sg(b - a, rb) + '</span>'; }
    function flag(x) { return (x.pengendali ? '<span class="shBadge">Pengendali</span>' : '') + (x.afiliasi ? '<span class="shBadge" style="background:rgba(201,162,39,.14);color:#C9A227">Afiliasi</span>' : ''); }

    var ubo = '<div class="lbBox"><div class="lbBT">Pemilik manfaat (UBO)</div>' + ((r.ubo || []).length ? '<div class="tableWrap"><table class="tbl"><thead><tr><th>Pemilik manfaat</th><th>Lewat</th><th style="' + R + '">Kepemilikan</th></tr></thead><tbody>' +
      r.ubo.map(function (u) { return tr('', td('<b>' + esc(u.nama) + '</b><div class="shSub">' + esc(u.alamat) + '</div>') + td(u.langsung === 'Ya' ? 'Langsung' : esc(u.pemegangLangsung || '—')) + td(esc(u.kepemilikan), R)); }).join('') +
      '</tbody></table></div>' : '<div class="kosongGrafik">Tidak dilaporkan.</div>') + '</div>';

    var big = '<div class="lbBox"><div class="lbBT">Pemegang saham ≥5%</div>' + ((r.big || []).length ? '<div class="tableWrap"><table class="tbl"><thead><tr><th>Pemegang</th><th style="' + R + '">Sebelumnya</th><th style="' + R + '">Bulan ini</th><th style="' + R + '">Δ saham</th><th style="' + R + '">Nilai (est.)</th><th style="' + R + '">Porsi</th></tr></thead><tbody>' +
      r.big.map(function (x) { return tr('', td('<b>' + esc(x.nama) + '</b>' + flag(x)) + td(rb(x.prev), R) + td(rb(x.now), R) + td(delta(x.prev, x.now) + (x.now !== x.prev ? '<div class="shSub">' + window.avRpD(t, x.now - x.prev) + '</div>' : ''), R) + td(window.avRp(t, x.now), R) + td(pc(x.prevPct) + ' → <b>' + pc(x.nowPct) + '</b>', R)); }).join('') +
      '</tbody></table></div>' : '<div class="kosongGrafik">Tidak ada pemegang ≥5% di luar direksi/komisaris.</div>') + '</div>';

    var mg = (r.mgmt || []).slice().sort(function (a, b) { return (b.now || 0) - (a.now || 0); });
    var mgmt = '<div class="lbBox"><div class="lbBT">Kepemilikan direksi & komisaris</div>' + (mg.length ? '<div class="tableWrap"><table class="tbl"><thead><tr><th>Nama</th><th>Jabatan</th><th style="' + R + '">Sebelumnya</th><th style="' + R + '">Bulan ini</th><th style="' + R + '">Δ saham</th><th style="' + R + '">Nilai (est.)</th><th style="' + R + '">Porsi</th></tr></thead><tbody>' +
      mg.map(function (x) { return tr('', td('<b>' + esc(namaD(r, x)) + '</b>' + flag(x)) + td(esc(jabD(r, x))) + td(rb(x.prev), R) + td(rb(x.now), R) + td(delta(x.prev, x.now) + (x.now !== x.prev ? '<div class="shSub">' + window.avRpD(t, x.now - x.prev) + '</div>' : ''), R) + td(window.avRp(t, x.now), R) + td(pc(x.nowPct, 4), R)); }).join('') +
      '</tbody></table></div>' : '<div class="kosongGrafik">Tidak dilaporkan.</div>') + '</div>';

    /* struktur: ≥5% + direksi ≥5% + publik + treasuri (dari tabel <5% dan ≥5%) */
    var bigSum = (r.big || []).reduce(function (a, x) { return a + (x.now || 0); }, 0) + (r.mgmt || []).filter(function (x) { return (x.nowPct || 0) >= 5; }).reduce(function (a, x) { return a + x.now; }, 0);
    var parts = [['Pemegang ≥5%', bigSum, '#5FA0D8'], ['Publik non-warkat', (lt(r, 'Publik - Non Warkat') || {}).now, HIJAU], ['Publik warkat', (lt(r, 'Publik - Warkat') || {}).now, '#2E9E55'], ['Treasuri', (lt(r, 'Saham Treasuri') || {}).now, EMAS]];
    var totS = tot.now || parts.reduce(function (a, x) { return a + (x[1] || 0); }, 0);
    var bar = '<div class="lbBar">' + parts.map(function (x) { var w = 100 * (x[1] || 0) / totS; return w > 0.05 ? '<i style="width:' + w + '%;background:' + x[2] + '" title="' + x[0] + ' ' + pc(w) + '"></i>' : ''; }).join('') + '</div>' +
      '<div class="lbLeg">' + parts.map(function (x) { return '<span><i style="background:' + x[2] + '"></i>' + x[0] + ' <b>' + pc(100 * (x[1] || 0) / totS) + '</b></span>'; }).join('') + '</div>';
    var struk = '<div class="lbBox"><div class="lbBT">Struktur kepemilikan</div>' + bar + '</div>';

    var ffRows = (r.freefloat || []).map(function (x) {
      var isP = x.ket.indexOf('%') === 0;
      return tr('', td('<span title="' + esc(x.ket) + '">' + esc(pendek(x.ket)) + '</span>') + td(isP ? pc(x.prev) : rb(x.prev), R) + td(isP ? pc(x.now) : rb(x.now), R) + td(isP ? '<span style="color:' + warna(x.now - x.prev) + '">' + sg(x.now - x.prev, function (v) { return v.toLocaleString('id-ID', { maximumFractionDigits: 2 }); }) + '</span>' : delta(x.prev, x.now), R));
    }).join('');
    if (un.now != null) ffRows += tr('', td('Jumlah saham tidak tercatat') + td(rb(un.prev), R) + td(rb(un.now), R) + td(delta(un.prev, un.now), R));
    var ffBox = '<div class="lbBox"><div class="lbBT">Perhitungan free float</div><div class="tableWrap"><table class="tbl lbWrap"><thead><tr><th>Keterangan</th><th style="' + R + '">Bulan lalu</th><th style="' + R + '">Bulan ini</th><th style="' + R + '">Δ</th></tr></thead><tbody>' + ffRows + '</tbody></table></div></div>';

    var nwt = '<div class="lbBox"><div class="lbBT">Saham non-warkat menurut tipe pemegang</div><div class="tableWrap"><table class="tbl lbWrap"><tbody>' +
      (r.nonwarkatType || []).map(function (x) { return tr('', td(esc(x.tipe)) + td(rb(x.saham), R) + td(tot.now ? pc(100 * x.saham / tot.now) : '—', R)); }).join('') + '</tbody></table></div></div>';

    var ks = (r.ksei || []).filter(function (x) { return x.saham > 0; }).sort(function (a, b) { return b.saham - a.saham; });
    var ksTot = ks.reduce(function (a, x) { return a + x.saham; }, 0), mx = ks.length ? ks[0].saham : 1;
    var kseiBox = '<div class="lbBox"><div class="lbBT">Klasifikasi investor scripless (KSEI)</div>' + ks.map(function (x, i) {
      return '<div class="lbK' + (i >= 12 ? ' lbMore' : '') + '"><span class="nm">' + esc(x.tipe) + '</span><span class="br"><i style="width:' + (100 * x.saham / mx) + '%"></i></span><span class="vl">' + pc(100 * x.saham / ksTot, 1) + '</span><span class="sh">' + rb(x.saham) + '</span></div>';
    }).join('') + (ks.length > 12 ? '<div class="lbAll" onclick="this.parentNode.classList.add(\'open\');this.remove()">Tampilkan semua ' + ks.length + ' kelas</div>' : '') + '</div>';

    /* komposisi pemilik dari lampiran BAE (format Datindo dsb.) */
    var kom = '';
    if (r.baeLamp && (r.baeLamp.komposisi || []).length) {
      var K = r.baeLamp.komposisi, G = {};
      K.forEach(function (x) { var g = G[x.grup] = G[x.grup] || { ps: 0, saham: 0, pct: 0 }; g.ps += x.ps; g.saham += x.saham; g.pct += x.pct; });
      var totPs = K.reduce(function (a, x) { return a + x.ps; }, 0);
      var bar2 = '<div class="lbBar">' + ['Nasional', 'Asing'].filter(function (g) { return G[g]; }).map(function (g, i) { return '<i style="width:' + G[g].pct + '%;background:' + (i ? '#5B8DEF' : '#46C46E') + '" title="' + g + ' ' + pc(G[g].pct) + '"></i>'; }).join('') + '</div>' +
        '<div class="lbLeg"><span><i style="background:#46C46E"></i>Nasional ' + pc((G.Nasional || {}).pct) + '</span><span><i style="background:#5B8DEF"></i>Asing ' + pc((G.Asing || {}).pct) + '</span></div>';
      var rows = K.slice().sort(function (a, b) { return b.pct - a.pct; });
      kom = '<div class="lbBox"><div class="lbBT">Komposisi pemilik menurut status · lampiran BAE ' + per(r.baeLamp.period) + '</div>' + bar2 +
        '<div class="tableWrap"><table class="tbl"><thead><tr><th>Status pemilik</th><th>Kelompok</th><th style="' + R + '">Pemegang</th><th style="' + R + '">Saham</th><th style="' + R + '">Porsi</th></tr></thead><tbody>' +
        rows.map(function (x) { return tr('', td('<b>' + esc(x.status) + '</b>') + td('<span class="shSub">' + esc(x.grup) + '</span>') + td(rb(x.ps), R) + td(rb(x.saham), R) + td(pc(x.pct, 3), R)); }).join('') +
        tr('', td('<b>Total</b>') + td('') + td('<b>' + rb(totPs) + '</b>', R) + td('<b>' + rb(K.reduce(function (a, x) { return a + x.saham; }, 0)) + '</b>', R) + td('<b>' + pc(K.reduce(function (a, x) { return a + x.pct; }, 0), 2) + '</b>', R)) +
        '</tbody></table></div><div class="shSub" style="margin-top:6px">Jumlah pemegang di lampiran BAE dihitung per rekening/pemilik, jadi bisa berbeda dari jumlah SID di laporan registrasi.</div></div>';
    }

    /* riwayat antar-periode */
    var P = periods().filter(function (p) { return LBRE[p][t]; });
    var hist = '<div class="lbBox lbIC" data-t="' + esc(t) + '"></div>';
    if (P.length > 1) hist += '<div class="lbHT" data-t="' + esc(t) + '">' + riwayatTabel(t, pilihR[t] || 12) + '</div>';
    return '<div class="lbDet">' + meta + strip + hist + '<div class="lbTwo">' + ubo + struk + '</div>' + big + kom + mgmt + '<div class="lbTwo">' + ffBox + '<div>' + nwt + kseiBox + '</div></div></div>';
  };



  /* =========== Grafik tren 12 bulan (interaktif) =========== */
  var METRIK = [
    { k: 'sid', l: 'Jumlah pemegang', f: rb, df: function (v) { return sg(v, rb); }, c: '#46C46E' },
    { k: 'ff', l: 'Free float', f: function (v) { return pc(v); }, df: function (v) { return sg(v, function (x) { return x.toLocaleString('id-ID', { maximumFractionDigits: 2 }); }) + ' poin'; }, c: '#5FA0D8' },
    { k: 'b5', l: 'Pemegang ≥5%', f: function (v) { return pc(v); }, df: function (v) { return sg(v, function (x) { return x.toLocaleString('id-ID', { maximumFractionDigits: 2 }); }) + ' poin'; }, c: '#9B6CFF' },
    { k: 'mg', l: 'Saham direksi & komisaris', f: rb, df: function (v) { return sg(v, rb); }, c: '#C9A227' },
    { k: 'tr', l: 'Saham treasuri', f: rb, df: function (v) { return sg(v, rb); }, c: '#D99B3E' }
  ];
  function nilaiBulan(r, prev) {
    var f = ffPct(r) || {}, s = r.sid || {}, t5 = lt(r, 'Saham Treasuri') || {};
    var b5 = (r.big || []).reduce(function (a, x) { return a + ((prev ? x.prevPct : x.nowPct) || 0); }, 0) +
      (r.mgmt || []).filter(function (x) { return ((prev ? x.prevPct : x.nowPct) || 0) >= 5; }).reduce(function (a, x) { return a + ((prev ? x.prevPct : x.nowPct) || 0); }, 0);
    var mg = (r.mgmt || []).reduce(function (a, x) { return a + ((prev ? x.prev : x.now) || 0); }, 0);
    return prev ? { sid: s.prev, ff: f.prev, b5: b5, mg: mg, tr: t5.prev } : { sid: s.now, ff: f.now, b5: b5, mg: mg, tr: t5.now };
  }
  function seriTahun(t) {
    var P = periods().filter(function (p) { return LBRE[p][t]; }); if (!P.length) return null;
    var akhir = P[P.length - 1], bln = [], p = akhir;
    for (var i = 0; i < 12; i++) { bln.unshift(p); p = bulanLalu(p); }
    var map = {};
    P.forEach(function (q, i) {
      var r = LBRE[q][t]; map[q] = { v: nilaiBulan(r, false), src: 'Registrasi ' + per(q) + (r.koreksi ? ' (koreksi)' : '') };
      var lalu = bulanLalu(q); if (!map[lalu]) map[lalu] = { v: nilaiBulan(r, true), src: 'kolom "bulan sebelumnya" laporan ' + per(q) };
    });
    return bln.map(function (q) { return { p: q, d: map[q] || null }; });
  }
  var pilihM = {}, pilihR = {};
  function gambarChart(box) {
    var t = box.dataset.t, S = seriTahun(t); if (!S) { box.innerHTML = ''; return; }
    var mk = pilihM[t] || 'sid', M = METRIK.filter(function (m) { return m.k === mk; })[0];
    var rg = pilihR[t] || 12, D = S.slice(rg === 1 ? -2 : 12 - rg);
    var ada = D.filter(function (x) { return x.d && x.d.v[mk] != null; });
    var W = Math.max(300, box.clientWidth - 28), H = 230, L = 56, Rr = 22, T = 16, B = 30;
    var pw = W - L - Rr, ph = H - T - B;
    var vals = ada.map(function (x) { return x.d.v[mk]; });
    var mn = Math.min.apply(null, vals), mx = Math.max.apply(null, vals);
    if (!vals.length) { mn = 0; mx = 1; }
    var pad = (mx - mn) * 0.15 || Math.abs(mx) * 0.05 || 1; mn -= pad; mx += pad;
    if (mk !== 'ff' && mk !== 'b5' && mn < 0) mn = 0;
    /* batang: satu slot per bulan; jumlah (pemegang, saham) mulai dari 0, persen dari batas bawah yang dibulatkan */
    var vmax = vals.length ? Math.max.apply(null, vals) : 1;
    if (mk === 'ff' || mk === 'b5') { mn = Math.max(0, Math.floor(Math.min.apply(null, vals.length ? vals : [0]) - 1)); mx = Math.ceil(vmax + 0.5); } else { mn = 0; mx = (vmax || 1) * 1.12; }
    var slot = pw / D.length, bw = Math.min(46, slot * 0.62);
    var X = function (i) { return L + slot * (i + 0.5); };
    var Y = function (v) { return T + ph * (1 - (v - mn) / (mx - mn)); };
    var g = '';
    for (var k = 0; k <= 4; k++) { var vv = mn + (mx - mn) * k / 4, yy = Y(vv);
      g += '<line x1="' + L + '" x2="' + (W - Rr) + '" y1="' + yy + '" y2="' + yy + '" stroke="#1F2B27"/><text x="' + (L - 8) + '" y="' + (yy + 3.5) + '" text-anchor="end" class="lbAx">' + (mk === 'ff' || mk === 'b5' ? vv.toFixed(1) + '%' : vv >= 1e9 ? (vv / 1e9).toFixed(1) + ' M' : vv >= 1e6 ? (vv / 1e6).toFixed(1) + ' jt' : vv >= 1e3 ? Math.round(vv / 1e3) + ' rb' : Math.round(vv)) + '</text>'; }
    var pvV = null;
    D.forEach(function (x, i) {
      var lompat = slot < 40 && (D.length - 1 - i) % 2 === 1;
      if (!lompat) g += '<text x="' + X(i) + '" y="' + (H - 9) + '" text-anchor="middle" class="lbAx' + (x.d ? '' : ' lbAxOff') + '">' + perS(x.p) + '</text>';
      var v = x.d ? x.d.v[mk] : null;
      if (v == null) { g += '<rect x="' + (X(i) - bw / 2) + '" y="' + (T + ph - 3) + '" width="' + bw + '" height="3" rx="1.5" fill="#1E2925"/>'; return; }
      var y = Y(v), h = Math.max(2, T + ph - y), naik = pvV == null ? null : v - pvV;
      var col = M.c;
      g += '<rect class="lbBarR" data-i="' + i + '" x="' + (X(i) - bw / 2) + '" y="' + y + '" width="' + bw + '" height="' + h + '" rx="3" fill="' + col + '" fill-opacity="' + (i === D.length - 1 ? 1 : .55) + '"/>';
      if (naik != null && naik !== 0 && slot >= 34) g += '<text x="' + X(i) + '" y="' + (y - 6) + '" text-anchor="middle" class="lbBv" fill="' + warna(naik) + '">' + (naik > 0 ? '▲' : '▼') + '</text>';
      pvV = v;
    });
    g += '<rect class="lbHl" x="0" y="' + T + '" width="' + slot + '" height="' + ph + '" fill="rgba(255,255,255,.04)" style="display:none"/>';
    g += '<rect class="lbHit" x="' + L + '" y="' + T + '" width="' + pw + '" height="' + ph + '" fill="transparent"/>';
    var first = ada[0], last = ada[ada.length - 1];
    var dl = first && last && first !== last ? last.d.v[mk] - first.d.v[mk] : null;
    var head = '<div class="lbICh"><div><div class="lbBT" style="margin:0">Tren ' + rg + ' bulan · ' + per(D[0].p) + ' – ' + per(D[D.length - 1].p) + '</div>' +
      '<div class="lbICv">' + (last ? M.f(last.d.v[mk]) : '—') + (dl != null ? ' <span style="color:' + warna(mk === 'ff' ? dl : dl) + '">' + M.df(dl) + '</span><span class="lbICs"> sejak ' + perS(first.p) + '</span>' : '') + '</div>' +
      '<div class="lbICs">' + ada.length + ' dari ' + D.length + ' bulan punya data · bulan tanpa laporan atau kolom kosong dibiarkan kosong</div></div>' +
      '<div class="lbICc"><div class="lbSeg">' + [[1, '1B'], [3, '3B'], [6, '6B'], [12, '1Y']].map(function (z) { return '<button data-lbr="' + z[0] + '"' + (rg === z[0] ? ' class="on"' : '') + '>' + z[1] + '</button>'; }).join('') + '</div></div></div>' +
      '<div class="lbPills">' + METRIK.map(function (m) { return '<button data-lbm="' + m.k + '"' + (m.k === mk ? ' class="on" style="border-color:' + m.c + ';color:' + m.c + '"' : '') + '>' + m.l + '</button>'; }).join('') + '</div>';
    box.innerHTML = head + '<div class="lbSvg"><svg width="' + W + '" height="' + H + '">' + g + '</svg><div class="lbTip"></div></div>';
    box.__D = D; box.__X = X; box.__Y = Y; box.__M = M; box.__mk = mk; box.__W = W;
    var svg = box.querySelector('svg'), tip = box.querySelector('.lbTip'), hl = svg.querySelector('.lbHl');
    function sembunyi() { tip.style.display = 'none'; hl.style.display = 'none'; }
    function arahkan(cx) {
      var best = 0, bd = 1e9; D.forEach(function (x, i) { var d = Math.abs(X(i) - cx); if (d < bd) { bd = d; best = i; } });
      var x = D[best], v = x.d ? x.d.v[mk] : null;
      hl.setAttribute('x', X(best) - slot / 2); hl.style.display = '';
      var pv = null; for (var i = best - 1; i >= 0; i--) if (D[i].d && D[i].d.v[mk] != null) { pv = D[i]; break; }
      tip.innerHTML = '<b>' + per(x.p) + '</b>' + (v == null ? '<div class="lbTn">Belum ada laporan registrasi</div>' :
        '<div class="lbTv" style="color:' + M.c + '">' + M.f(v) + '</div>' + (pv ? '<div>' + M.df(v - pv.d.v[mk]) + ' vs ' + perS(pv.p) + '</div>' : '') + '<div class="lbTn">' + esc(x.d.src) + '</div>');
      tip.style.display = 'block';
      var tx = X(best) + slot / 2 + 6; if (tx + 190 > W) tx = X(best) - slot / 2 - 196; tip.style.left = tx + 'px'; tip.style.top = (v != null ? Math.max(4, Math.min(Y(v) - 10, T + ph - 90)) : T) + 'px';
    }
    svg.addEventListener('mousemove', function (e) { var r = svg.getBoundingClientRect(); arahkan(e.clientX - r.left); });
    svg.addEventListener('touchstart', function (e) { var r = svg.getBoundingClientRect(); arahkan(e.touches[0].clientX - r.left); }, { passive: true });
    svg.addEventListener('touchmove', function (e) { var r = svg.getBoundingClientRect(); arahkan(e.touches[0].clientX - r.left); }, { passive: true });
    svg.addEventListener('mouseleave', sembunyi);
    box.querySelectorAll('[data-lbm]').forEach(function (b) { b.onclick = function () { pilihM[t] = b.dataset.lbm; gambarChart(box); }; });
    box.querySelectorAll('[data-lbr]').forEach(function (b) { b.onclick = function () { pilihR[t] = +b.dataset.lbr; gambarChart(box); var ht = document.querySelector('.lbHT[data-t="' + t + '"]'); if (ht) ht.innerHTML = riwayatTabel(t, pilihR[t]); }; });
    box.__w = box.clientWidth;
  }
  function pindai() { document.querySelectorAll('.lbIC').forEach(function (b) { if (!b.__init || Math.abs((b.__w || 0) - b.clientWidth) > 4) { b.__init = 1; if (b.clientWidth) gambarChart(b); } }); }
  /* geser baris tab ke tab aktif (seluler) dan matikan penanda 'masih ada' di ujung */
  function gulir() {
    document.querySelectorAll('.shTabs, .subnav.nav-oi').forEach(function (c) {
      var on = c.querySelector('.shTab.on, a.active');
      if (on && !c.__gl) { c.__gl = 1; var x = on.offsetLeft - (c.clientWidth - on.offsetWidth) / 2; if (x > 0) c.scrollLeft = x; }
      c.classList.toggle('ujung', c.scrollLeft + c.clientWidth >= c.scrollWidth - 4);
      if (!c.__sc) { c.__sc = 1; c.addEventListener('scroll', function () { c.classList.toggle('ujung', c.scrollLeft + c.clientWidth >= c.scrollWidth - 4); }, { passive: true }); }
    });
  }
  new MutationObserver(function () { pindai(); gulir(); }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
  window.addEventListener('resize', function () { clearTimeout(window.__lbRz); window.__lbRz = setTimeout(pindai, 150); });

  /* =========== Manajemen dari LBRE → menu Pemegang Saham & Insider =========== */
  function akhirBulan(p) { var a = p.split('-').map(Number), d = new Date(Date.UTC(a[0], a[1], 0)); return d.toISOString().slice(0, 10); }
  function idxSetelah(t, nama, tgl) {
    var L = ((typeof LAPORAN_IDX !== 'undefined' && LAPORAN_IDX) || []).filter(function (x) { return x.ticker === t && samaNama(x.pelapor, nama) && x.tanggalLapor > tgl; });
    return L.sort(function (a, b) { return a.tanggalLapor.localeCompare(b.tanggalLapor); });
  }
  function posisiManajemen(t) {
    var P = periods().filter(function (p) { return LBRE[p][t]; }); if (!P.length) return [];
    var p = P[P.length - 1], r = LBRE[p][t], tgl = akhirBulan(p);
    var tot = (lt(r, 'Total') || {}).now || (ff(r, 'Jumlah saham tercatat') || {}).now;
    function porsi(sh, rep) { return tot && sh != null ? 100 * sh / tot : rep; }
    return (r.mgmt || []).map(function (m) {
      var I = idxSetelah(t, m.nama, tgl), x = I[I.length - 1];
      return { nama: namaD(r, m), jabatan: jabD(r, m), status: m.pengendali ? 'Pengendali' : m.afiliasi ? 'Afiliasi pengendali' : '',
        lbre: m.now, lbrePct: m.nowPct, lbreDelta: m.prev != null && m.now != null ? m.now - m.prev : null, periode: p,
        shares: x ? x.sahamSesudah : m.now, pct: x ? x.suaraSesudah : porsi(m.now, m.nowPct),
        delta: x ? x.sahamSesudah - m.now : (m.prev != null && m.now != null ? m.now - m.prev : null),
        sumber: x ? 'Laporan IDX ' + x.tanggalLapor : 'Registrasi ' + perS(p), idx: I };
    }).sort(function (a, b) { return (b.shares || 0) - (a.shares || 0); });
  }
  (function isiRoster() {
    var roster = window.AVENIR_MANAGEMENT_ROSTER = (window.AVENIR_MANAGEMENT_ROSTER || []).slice();
    var hold = window.AVENIR_MANAGEMENT_HOLDINGS = (window.AVENIR_MANAGEMENT_HOLDINGS || []).slice();
    var tk = {}; periods().forEach(function (p) { Object.keys(LBRE[p]).forEach(function (t) { tk[t] = 1; }); });
    Object.keys(tk).forEach(function (t) {
      posisiManajemen(t).forEach(function (m) {
        roster.push({ ticker: t, name: m.nama, role: m.jabatan, verified: true, shares: m.shares, pct: m.pct, delta: m.delta, status: m.status, source: m.sumber });
      });
      var P = periods().filter(function (p) { return LBRE[p][t]; });
      P.forEach(function (p, i) {
        (LBRE[p][t].mgmt || []).forEach(function (m) {
          if (i === 0 && m.prev != null) hold.push({ ticker: t, name: m.nama, as_of: akhirBulan(bulanLalu(p)), shares: m.prev, pct: m.prevPct, verified: true, source: 'Registrasi ' + perS(p) + ' (kolom sebelumnya)' });
          hold.push({ ticker: t, name: m.nama, as_of: akhirBulan(p), shares: m.now, pct: m.nowPct, verified: true, source: 'Registrasi ' + perS(p) });
        });
      });
      ((typeof LAPORAN_IDX !== 'undefined' && LAPORAN_IDX) || []).filter(function (x) { return x.ticker === t; }).forEach(function (x) {
        var tg = (x.transaksi || []).map(function (z) { return z.tanggal; }).sort().pop() || x.tanggalLapor;
        hold.push({ ticker: t, name: x.pelapor, as_of: tg, shares: x.sahamSesudah, pct: x.suaraSesudah, verified: true, source: 'Laporan IDX ' + x.tanggalLapor });
      });
    });
  })();
  window.lbreMgmtBlock = function (t) {
    var M = posisiManajemen(t);
    var head = '<div class="ovChartHead" style="margin-top:18px">Kepemilikan direksi & komisaris<span>';
    if (!M.length) return head + 'laporan registrasi bulanan</span></div><div class="kosongGrafik">Belum ada Laporan Bulanan Registrasi Pemegang Efek untuk ' + esc(t) + '.</div>';
    var nIdx = M.filter(function (m) { return m.idx.length; }).length;
    return head + 'registrasi ' + per(M[0].periode) + (nIdx ? ' · ' + nIdx + ' diperbarui laporan IDX harian' : ' · belum ada laporan IDX sesudahnya') + '</span></div>' +
      '<div class="tableWrap" style="margin-top:8px"><table class="tbl"><thead><tr><th>Nama</th><th>Jabatan</th><th style="' + R + '">Saham</th><th style="' + R + '">Nilai (est.)</th><th style="' + R + '">Porsi</th><th style="' + R + '">Δ saham</th><th>Sumber posisi</th></tr></thead><tbody>' +
      M.map(function (m) {
        return tr(' class="histRow" data-hist="' + esc(m.nama) + '" data-ticker="' + esc(t) + '" style="cursor:pointer" title="Klik untuk riwayat"',
          td('<b>' + esc(m.nama) + '</b>' + (m.status ? '<span class="shBadge">' + (m.status === 'Pengendali' ? 'Pengendali' : 'Afiliasi') + '</span>' : '')) + td(esc(m.jabatan)) +
          td(rb(m.shares), R) + td(window.avRp(t, m.shares), R) + td(pc(m.pct, 4), R) + td('<span style="color:' + warna(m.delta) + '">' + sg(m.delta, rb) + '</span>' + (m.delta ? '<div class="shSub">' + window.avRpD(t, m.delta) + '</div>' : ''), R) +
          td(m.idx.length ? '<span style="color:' + HIJAU + '">' + esc(m.sumber) + '</span><div class="shSub">registrasi ' + perS(m.periode) + ': ' + rb(m.lbre) + '</div>' : esc(m.sumber)));
      }).join('') + '</tbody></table></div>' +
      window.avEodNote(t) + '<div class="ovNote">Posisi dari Laporan Bulanan Registrasi Pemegang Efek; bila ada laporan perubahan kepemilikan IDX sesudah akhir bulan itu, posisi diganti saldo sesudah transaksi terakhir dan Δ dihitung terhadap posisi registrasi.</div>';
  };

  /* ---------- pasang ---------- */
  function pasang() {
    if (typeof TAB_MODE !== 'undefined') TAB_MODE.lbrePane = 'global';
    var a = document.querySelector('.subnav a[data-nav="lbrePane"]');
    if (a && !a.__lb) { a.__lb = 1; a.addEventListener('click', function () { if (window.switchTab) window.switchTab('lbrePane'); setTimeout(gambarGlobal, 30); }); }
    gambarGlobal();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(pasang, 300); });
  else setTimeout(pasang, 300);
  window.lbreGlobal = gambarGlobal;
  window.lbrePindai = pindai;
  window.lbreSeriTahun = seriTahun;
  window.lbreGambarChart = gambarChart;
  window.lbreRiwayatTabel = riwayatTabel;
})();
