// Tab: Klasifikasi Pemegang Saham (Holder Type Breakdown)

import { monthLabel, shortMonthLabel } from './vanillaCoreState';

export function createKlasifikasiModule(ctx) {
  const { monthlySnapshot, monthlyDates, monthlyIsSeed, seedBadge, emptyMonthly, setSelected } = ctx;

  const CLS_COLORS = ['#35d06f', '#3aa0ff', '#f6c247', '#9b6cff', '#21d4c4', '#ff5c67', '#e8894a', '#c77dff', '#5ad1c4', '#8fa09a', '#d98cff', '#7fb0ff'];

  let klasSearch = '';
  let klasDate = 'latest';

  function clsLabel(k) {
    const map = { 'SECURITIES COMPANY (SC)': 'Sekuritas', 'PENSION FUNDS (PF)': 'Dana Pensiun', 'FINANCIAL INSTITUTIONAL (IB)': 'Lembaga Keuangan', 'INSURANCE (IS)': 'Asuransi', 'FOUNDATION (FD)': 'Yayasan', 'INDIVIDUAL (ID)': 'Individu', 'MUTUAL FUNDS (MF)': 'Reksadana', 'PRIVATE EQUITY': 'Private Equity', 'TRUSTEE BANK': 'Trustee', 'STATE OWNED ENTERPRISES': 'BUMN', 'STATE OWNED COMPANY': 'BUMN', 'SOVEREIGN WEALTH FUND': 'SWF', 'INVESTMENT MANAGER': 'Manajer Investasi' };
    return map[k] || k.replace(/\s*\([^)]*\)/, '').split(' ').slice(0, 2).map(w => w[0] + w.slice(1).toLowerCase()).join(' ');
  }

  function renderKlasifikasi() {
    const host = document.getElementById('klasBody');
    if (!host) return;
    const snap = monthlySnapshot('klas', klasDate === 'latest' ? null : klasDate);
    if (!snap || !snap.issuers) {
      host.innerHTML = emptyMonthly('Klasifikasi Pemegang Saham', 'file "klas" (breakdown jenis pemegang)');
      return;
    }
    const badge = monthlyIsSeed ? seedBadge() : '';
    const kdates = monthlyDates('klas');
    const q = klasSearch.trim().toUpperCase();
    let entries = Object.entries(snap.issuers);
    if (q) entries = entries.filter(([t]) => t.includes(q));
    entries.sort((a, b) => a[0].localeCompare(b[0]));
    const shown = entries.slice(0, 20);
    const hero = `<div class="readCard intel" style="margin-bottom:14px"><h4>Klasifikasi Pemegang Saham (KSEI)${badge}</h4>
      <p>Snapshot bulanan komposisi saham scripless per <b>jenis pemegang</b> (bank, sekuritas, dana pensiun, asuransi, korporasi, individu, dll) untuk ${Object.keys(snap.issuers).length} emiten per <b>${snap.date || '—'}</b>. Menunjukkan struktur kepemilikan institusional vs ritel tiap emiten.</p></div>`;
    const dselBtn = kdates.length > 1 ? `<button type="button" class="customDateBtn" onclick="triggerKlasDatePicker()">📅 ${monthLabel(snap.date || klasDate)} ▼</button>` : '';
    const bar = `<div class="filterBar">${dselBtn}<input id="klasSearch" placeholder="Cari emiten..." value="${klasSearch.replace(/"/g, '&quot;')}"/><span class="muted small" style="align-self:center">Menampilkan ${Math.min(20, entries.length)} dari ${entries.length} emiten${entries.length > 20 ? ' — ketik untuk cari lainnya' : ''} · per ${snap.date || ''}</span></div>`;
    const cards = shown.map(([t, d]) => {
      const labelTotals = {};
      Object.entries(d.comp || {}).forEach(([k, v]) => {
        const lbl = clsLabel(k);
        const valNum = v != null && !isNaN(v) ? Number(v) : 0;
        if (valNum > 0) labelTotals[lbl] = (labelTotals[lbl] || 0) + valNum;
      });
      const sumVals = Object.values(labelTotals).reduce((a, b) => a + b, 0);
      const total = (d.total != null && !isNaN(d.total) && Number(d.total) >= sumVals) ? Number(d.total) : (sumVals || 1);
      const items = Object.entries(labelTotals)
        .map(([lbl, v]) => ({ k: lbl, v, pct: (v / total) * 100 }))
        .sort((a, b) => b.v - a.v);

      const barHtml = items.slice(0, 10).map((it, i) => `<span style="width:${it.pct.toFixed(2)}%;background:${CLS_COLORS[i % CLS_COLORS.length]}" title="${it.k}: ${it.pct.toFixed(2)}%"></span>`).join('');
      const legHtml = items.slice(0, 6).map((it, i) => `<span class="li"><span class="sw" style="background:${CLS_COLORS[i % CLS_COLORS.length]}"></span>${it.k} ${it.pct.toFixed(1)}%</span>`).join('');
      const logoUrl = `https://assets.stockbit.com/logos/companies/${t.toUpperCase()}.png`;
      const logoHtml = `<div class="stk-logo-wrap" style="width:28px;height:28px;border-radius:5px;background:#18221c;border:1px solid rgba(255,255,255,0.15);overflow:hidden;display:flex;align-items:center;justify-content:center;flex-shrink:0">
        <img src="${logoUrl}" alt="${t}" style="width:100%;height:100%;object-fit:contain;padding:1px" onerror="this.onerror=null;this.parentElement.innerHTML='<span style=\"font-size:10px;font-weight:800;color:#46C46E\">${t.slice(0,2)}</span>'" />
      </div>`;

      return `<div class="groupCard" style="cursor:pointer" onclick="window.openTerminal('${t}')">
        <div class="groupCardHead" style="display:flex;align-items:center;justify-content:space-between;gap:8px">
          <div style="display:flex;align-items:center;gap:10px">
            ${logoHtml}
            <div>
              <h3 style="margin:0;font-size:14.5px;font-weight:800;color:#fff;display:flex;align-items:center;gap:6px">
                <span>${t}</span>
              </h3>
              <div class="gc" style="font-size:11px;color:var(--muted)">${items.length} jenis pemegang</div>
            </div>
          </div>
          <button type="button" class="btn-terminal-sm" style="background:rgba(63,179,107,0.12);border:1px solid rgba(63,179,107,0.35);color:#46C46E;font-size:11px;font-weight:700;padding:4px 8px;border-radius:6px;cursor:pointer;white-space:nowrap" onclick="event.stopPropagation();window.openTerminal('${t}')">
            Terminal →
          </button>
        </div>
        <div class="groupCardBody"><div class="mbar" style="height:12px">${barHtml}</div><div class="blegend" style="margin-top:8px">${legHtml}</div></div>
      </div>`;
    }).join('');
    host.innerHTML = hero + bar + `<div class="groupGrid">${cards || '<p class="muted">Tidak ada emiten cocok.</p>'}</div>`;
    const si = document.getElementById('klasSearch');
    if (si) si.oninput = e => { klasSearch = e.target.value; const p = e.target.selectionStart; renderKlasifikasi(); const n = document.getElementById('klasSearch'); if (n) { n.focus(); n.setSelectionRange(p, p); } };
  }

  function triggerKlasDatePicker() {
    const kdates = monthlyDates('klas');
    const options = kdates.map(d => ({ val: d, label: monthLabel(d) }));
    if (window.openDatePickerModal) {
      window.openDatePickerModal({
        title: 'Pilih Periode Klasifikasi',
        options: options,
        selected: klasDate === 'latest' ? (options[0] ? options[0].val : '') : klasDate,
        onSelect: (val) => {
          klasDate = val;
          renderKlasifikasi();
        }
      });
    }
  }

  // Per-issuer holder-type classification card (Line Chart / Tren Historis)
  function klasCardIssuer(ticker) {
    const dates = monthlyDates('klas');
    if (!dates || !dates.length) return '';

    const sortedDates = dates.slice().sort();
    const validDates = [];
    const dateCompMap = {};
    const allLabels = new Set();
    let latestDate = '';

    sortedDates.forEach(d => {
      const snap = monthlySnapshot('klas', d);
      if (snap && snap.issuers) {
        const info = snap.issuers[ticker] || snap.issuers[ticker.toUpperCase()] || snap.issuers[ticker.trim()];
        if (info && info.comp && Object.keys(info.comp).length > 0) {
          const labelTotals = {};
          Object.entries(info.comp).forEach(([k, v]) => {
            const lbl = clsLabel(k);
            const valNum = v != null && !isNaN(v) ? Number(v) : 0;
            if (valNum > 0) {
              labelTotals[lbl] = (labelTotals[lbl] || 0) + valNum;
            }
          });

          const sumVals = Object.values(labelTotals).reduce((a, b) => a + b, 0);
          if (sumVals > 0) {
            const tot = (info.total != null && !isNaN(info.total) && Number(info.total) >= sumVals)
              ? Number(info.total)
              : sumVals;

            const labelPcts = {};
            Object.entries(labelTotals).forEach(([lbl, valNum]) => {
              let pct = tot > 0 ? (valNum / tot) * 100 : 0;
              if (isNaN(pct)) pct = 0;
              labelPcts[lbl] = pct;
              allLabels.add(lbl);
            });

            validDates.push(d);
            dateCompMap[d] = labelPcts;
            latestDate = snap.date || d;
          }
        }
      }
    });

    if (!validDates.length) return '';

    const xLabels = validDates.map(d => shortMonthLabel(d));
    const latestComp = dateCompMap[validDates[validDates.length - 1]] || {};

    const topCats = [...allLabels]
      .sort((a, b) => (latestComp[b] || 0) - (latestComp[a] || 0))
      .slice(0, 5);

    if (!topCats.length) return '';

    const series = topCats.map((cat, idx) => ({
      name: cat,
      data: validDates.map(d => dateCompMap[d][cat] || 0),
      color: CLS_COLORS[idx % CLS_COLORS.length]
    }));

    const chartId = 'klas_chart_' + Math.random().toString(36).substr(2, 9);
    const svgChart = ctx.renderLineChartSVG(series, xLabels, { minY: 0, maxY: 100, chartId });

    const legend = topCats.map((cat, idx) => {
      const pct = latestComp[cat] || 0;
      return `<span class="li" style="cursor:pointer;user-select:none;transition:all 0.2s ease" data-chart-legend="${chartId}" data-series-idx="${idx}" onclick="toggleChartSeries('${chartId}', ${idx})" onmouseenter="highlightChartSeries('${chartId}', ${idx}, true)" onmouseleave="highlightChartSeries('${chartId}', ${idx}, false)"><span class="sw" style="background:${CLS_COLORS[idx % CLS_COLORS.length]}"></span>${cat} <b>${pct.toFixed(1)}%</b></span>`;
    }).join('');

    return `<div class="readCard" style="border-color:rgba(58,160,255,.28)">
      <div class="cardHeadRow">
        <h4>Klasifikasi pemegang saham</h4>
        <span class="muted small">Snapshot ${latestDate || '—'}</span>
      </div>
      <div class="segLabel">Tren historis per jenis pemegang scripless ${ticker}</div>
      <div style="margin-top:10px;margin-bottom:8px">${svgChart}</div>
      <div class="blegend" style="margin-top:6px;display:flex;gap:12px;flex-wrap:wrap">${legend}</div>
    </div>`;
  }

  return { renderKlasifikasi, clsLabel, triggerKlasDatePicker, klasCardIssuer };
}
