// Tab: Domestik vs Asing (Tipe Pemegang Saham)

import { monthLabel, shortMonthLabel, fmtShares } from './vanillaCoreState';

export function createTipeModule(ctx) {
  const { monthlyData, monthlySnapshot, monthlyDates, monthlyIsSeed, seedBadge, emptyMonthly, setSelected } = ctx;

  let tipeSort = 'foreign';
  let tipeSearch = '';
  let tipeDate = 'latest';

  function renderTipe() {
    const host = document.getElementById('tipeBody');
    if (!host) return;
    const snap = monthlySnapshot('tipe', tipeDate === 'latest' ? null : tipeDate);
    if (!snap || !snap.issuers) {
      host.innerHTML = emptyMonthly('Kepemilikan Domestik vs Asing', 'file "tipe" (breakdown domestik/asing)');
      return;
    }
    const badge = monthlyIsSeed ? seedBadge() : '';
    const tdates = monthlyDates('tipe');
    const tq = tipeSearch.trim().toUpperCase();
    let arr = Object.entries(snap.issuers).map(([t, d]) => {
      const tot = d.total || (d.domestic + d.foreign) || 1;
      return { ticker: t, dom: d.domestic, foreign: d.foreign, total: tot, foreignPct: d.foreign / tot * 100, domPct: d.domestic / tot * 100 };
    });

    const mktDom = arr.reduce((a, x) => a + x.dom, 0), mktFor = arr.reduce((a, x) => a + x.foreign, 0), mktTot = mktDom + mktFor || 1;
    if (tq) arr = arr.filter(x => x.ticker.includes(tq));
    arr.sort((a, b) => tipeSort === 'foreign' ? b.foreignPct - a.foreignPct : b.domPct - a.domPct);
    const shown = arr.slice(0, 20);

    const hero = `<div class="readCard intel" style="margin-bottom:14px"><h4>Kepemilikan Domestik vs Asing (KSEI)${badge}</h4>
      <p>Snapshot bulanan komposisi domestik vs asing untuk ${Object.keys(snap.issuers).length} emiten per <b>${snap.date || '—'}</b>. Secara agregat pasar: <b style="color:var(--green)">${(mktDom / mktTot * 100).toFixed(1)}% domestik</b> · <b style="color:#ff8087">${(mktFor / mktTot * 100).toFixed(1)}% asing</b>.</p></div>`;
    const dselBtn = tdates.length > 1 ? `<button type="button" class="customDateBtn" onclick="triggerTipeDatePicker()">📅 ${monthLabel(snap.date || tipeDate)} ▼</button>` : '';
    const bar = `<div class="filterBar">${dselBtn}<input id="tipeSearch" placeholder="Cari emiten..." value="${tipeSearch.replace(/"/g, '&quot;')}"/><span class="muted small" style="align-self:center">Urutkan:</span>
      <span class="fchip ${tipeSort === 'foreign' ? 'on' : ''}" data-ts="foreign">Asing tertinggi</span>
      <span class="fchip ${tipeSort === 'dom' ? 'on' : ''}" data-ts="dom">Domestik tertinggi</span></div>`;
    const rows = shown.map(x => {
      const logoUrl = `https://assets.stockbit.com/logos/companies/${x.ticker.toUpperCase()}.png`;
      const logoHtml = `<div style="width:24px;height:24px;border-radius:4px;background:#18221c;border:1px solid rgba(255,255,255,0.15);overflow:hidden;display:inline-flex;align-items:center;justify-content:center;vertical-align:middle;flex-shrink:0;margin-right:8px">
        <img src="${logoUrl}" alt="${x.ticker}" style="width:100%;height:100%;object-fit:contain;padding:1px" onerror="this.onerror=null;this.parentElement.innerHTML='<span style=\"font-size:9px;font-weight:800;color:#46C46E\">${x.ticker.slice(0,2)}</span>'" />
      </div>`;
      return `<tr style="cursor:pointer" onclick="window.openTerminal('${x.ticker}')">
        <td>
          <div style="display:flex;align-items:center">
            ${logoHtml}
            <span class="linkish" style="font-weight:700;color:#fff">${x.ticker}</span>
          </div>
        </td>
        <td style="width:34%"><div class="mbar" style="height:10px"><span style="width:${x.domPct.toFixed(2)}%;background:var(--green)"></span><span style="width:${x.foreignPct.toFixed(2)}%;background:#ff5c67"></span></div></td>
        <td style="color:var(--green);font-weight:700">${x.domPct.toFixed(2)}%</td>
        <td style="color:#ff8087;font-weight:700">${x.foreignPct.toFixed(2)}%</td>
        <td class="muted">${fmtShares(x.total)}</td>
        <td>
          <button type="button" class="btn-terminal-sm" style="background:rgba(63,179,107,0.12);border:1px solid rgba(63,179,107,0.35);color:#46C46E;font-size:10.5px;font-weight:700;padding:3px 7px;border-radius:5px;cursor:pointer;white-space:nowrap" onclick="event.stopPropagation();window.openTerminal('${x.ticker}')">
            Terminal →
          </button>
        </td>
      </tr>`;
    }).join('');
    const table = `<div class="panel" style="box-shadow:none"><div class="panelHead"><h3>Komposisi domestik/asing per emiten</h3><span class="muted small">Menampilkan ${shown.length} dari ${arr.length}${arr.length > 20 ? ' — ketik untuk cari lainnya' : ''}</span></div>
      <div class="tableWrap"><table class="tbl"><thead><tr><th>Emiten</th><th>Visual (Dom / Asing)</th><th>Domestik %</th><th>Asing %</th><th>Total Scripless</th><th>Aksi</th></tr></thead>
      <tbody>${rows || '<tr><td colspan="6" class="muted">Tidak ada emiten cocok.</td></tr>'}</tbody></table></div></div>`;
    host.innerHTML = hero + bar + table;

    const si = document.getElementById('tipeSearch');
    if (si) si.oninput = e => { tipeSearch = e.target.value; const p = e.target.selectionStart; renderTipe(); const n = document.getElementById('tipeSearch'); if (n) { n.focus(); n.setSelectionRange(p, p); } };
    host.querySelectorAll('.fchip[data-ts]').forEach(ch => ch.onclick = () => { tipeSort = ch.dataset.ts; renderTipe(); });
  }

  function triggerTipeDatePicker() {
    const tdates = monthlyDates('tipe');
    const options = tdates.map(d => ({ val: d, label: monthLabel(d) }));
    if (window.openDatePickerModal) {
      window.openDatePickerModal({
        title: 'Pilih Periode Domestik vs Asing',
        options: options,
        selected: tipeDate === 'latest' ? (options[0] ? options[0].val : '') : tipeDate,
        onSelect: (val) => {
          tipeDate = val;
          renderTipe();
        }
      });
    }
  }

  // Per-issuer domestic/foreign card (Line Chart / Tren Historis)
  function tipeCardIssuer(ticker) {
    const dates = monthlyDates('tipe');
    const sortedDates = (dates && dates.length) ? dates.slice().sort() : [];
    const pointsDom = [];
    const pointsFor = [];
    const validDates = [];
    let latestDate = '';

    if (sortedDates.length > 0) {
      sortedDates.forEach(d => {
        const snap = monthlySnapshot('tipe', d);
        if (snap && snap.issuers) {
          const info = snap.issuers[ticker] || snap.issuers[ticker.toUpperCase()] || snap.issuers[ticker.trim()];
          if (info) {
            const dom = info.domestic != null && !isNaN(info.domestic) ? Number(info.domestic) : (info.dom != null && !isNaN(info.dom) ? Number(info.dom) : (info.local != null && !isNaN(info.local) ? Number(info.local) : 0));
            const foreign = info.foreign != null && !isNaN(info.foreign) ? Number(info.foreign) : (info.for != null && !isNaN(info.for) ? Number(info.for) : 0);
            
            if (dom > 0 || foreign > 0) {
              const sumDF = dom + foreign;
              const tot = (info.total != null && !isNaN(info.total) && Number(info.total) >= sumDF) ? Number(info.total) : sumDF;
              
              let domPct = (dom / tot) * 100;
              let forPct = (foreign / tot) * 100;

              if (isNaN(domPct)) domPct = 0;
              if (isNaN(forPct)) forPct = 0;

              const sumPct = domPct + forPct;
              if (sumPct > 0) {
                domPct = (domPct / sumPct) * 100;
                forPct = (forPct / sumPct) * 100;
              }

              pointsDom.push(domPct);
              pointsFor.push(forPct);
              validDates.push(d);
              latestDate = snap.date || d;
            }
          }
        }
      });
    }

    // FALLBACK LOGIC: If no tipe snapshots exist or validDates is empty for ticker, calculate from 'satu' (KSEI >=1%)
    if (!validDates.length) {
      const satuSnaps = monthlyData.satu || [];
      satuSnaps.slice().sort((a, b) => String(a.date || '').localeCompare(String(b.date || ''))).forEach(snap => {
        const list = snap.issuers ? (snap.issuers[ticker] || snap.issuers[ticker.toUpperCase()]) : null;
        if (list && list.length) {
          let domSum = 0, forSum = 0;
          list.forEach(h => {
            if (h.lf === 'F') forSum += (h.pct || 0);
            else domSum += (h.pct || 0);
          });
          if (domSum > 0 || forSum > 0) {
            const totSum = domSum + forSum;
            pointsDom.push((domSum / totSum) * 100);
            pointsFor.push((forSum / totSum) * 100);
            validDates.push(snap.date);
            latestDate = snap.date;
          }
        }
      });
    }

    // Still empty? Use audit summary for single point
    if (!validDates.length && ctx.audits && ctx.audits[`E:${ticker}`]) {
      const audit = ctx.audits[`E:${ticker}`];
      const forPct = audit.foreignPct || 0;
      const domPct = Math.max(0, 100 - forPct);
      pointsDom.push(domPct);
      pointsFor.push(forPct);
      validDates.push('2026-06-30');
      latestDate = 'Latest';
    }

    if (!validDates.length) return '';

    const xLabels = validDates.map(d => shortMonthLabel(d));
    const latestDom = pointsDom[pointsDom.length - 1] || 0;
    const latestFor = pointsFor[pointsFor.length - 1] || 0;
    const prevDom = pointsDom.length > 1 ? pointsDom[pointsDom.length - 2] : null;
    const domDiff = prevDom != null ? (latestDom - prevDom) : 0;

    const chartId = 'tipe_chart_' + Math.random().toString(36).substr(2, 9);
    const svgChart = ctx.renderLineChartSVG([
      { name: 'Domestik', data: pointsDom, color: 'var(--green)' },
      { name: 'Asing', data: pointsFor, color: '#ff5c67' }
    ], xLabels, { minY: 0, maxY: 100, chartId });

    const diffTag = prevDom != null 
      ? `<span style="font-size:11px;color:${domDiff >= 0 ? 'var(--green)' : '#ff5c67'};margin-left:6px">${domDiff >= 0 ? '▲ +' : '▼ '}${domDiff.toFixed(2)} ppt MoM</span>` 
      : '';

    return `<div class="readCard" style="border-color:rgba(53,208,111,.28)">
      <div class="cardHeadRow">
        <h4>Domestik vs Asing</h4>
        <span class="muted small">Snapshot ${latestDate || '—'}</span>
      </div>
      <div class="segLabel">Tren historis kepemilikan scripless ${ticker}${diffTag}</div>
      <div style="margin-top:10px;margin-bottom:8px">${svgChart}</div>
      <div class="blegend" style="margin-top:6px;display:flex;gap:14px;flex-wrap:wrap">
        <span class="li" style="cursor:pointer;user-select:none;transition:all 0.2s ease" data-chart-legend="${chartId}" data-series-idx="0" onclick="toggleChartSeries('${chartId}', 0)" onmouseenter="highlightChartSeries('${chartId}', 0, true)" onmouseleave="highlightChartSeries('${chartId}', 0, false)"><span class="sw" style="background:var(--green)"></span>Domestik <b>${latestDom.toFixed(2)}%</b></span>
        <span class="li" style="cursor:pointer;user-select:none;transition:all 0.2s ease" data-chart-legend="${chartId}" data-series-idx="1" onclick="toggleChartSeries('${chartId}', 1)" onmouseenter="highlightChartSeries('${chartId}', 1, true)" onmouseleave="highlightChartSeries('${chartId}', 1, false)"><span class="sw" style="background:#ff5c67"></span>Asing <b>${latestFor.toFixed(2)}%</b></span>
      </div>
    </div>`;
  }

  return { renderTipe, triggerTipeDatePicker, tipeCardIssuer };
}
