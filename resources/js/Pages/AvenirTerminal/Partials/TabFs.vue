<script setup>
import { ref, onMounted, watch, computed, nextTick } from 'vue';
import IncomeStatementChart from '@/Components/IncomeStatementChart.vue';

const subTab = ref('income'); // 'income' | 'balance' | 'cashflow'
const periodType = ref('Annual'); // 'Annual' | 'Quarterly'
const mode = ref('currency'); // 'currency' | 'percent'
const viewMode = ref('table'); // 'table' | 'chart'
const selectedCurrency = ref(null); // 'USD' | 'IDR'
const loading = ref(false);
const rawData = ref(null);
const dynamicData = ref(null);
const dynamicUnit = ref('billion');
const userChangedDynamicUnit = ref(false);
const dynamicBasis = ref('standalone');
const selectedSourceCell = ref(null);
const currentTicker = ref('—');

// Chart instance reference
let chartInstance = null;

// Collapsible section states
const expandedSections = ref({
  revenue: true,
  cogs: true,
  operating_exp: true,
  non_operating: true,
  attributable: true,
  current_assets: true,
  non_current_assets: true,
  current_liab: true,
  non_current_liab: true,
  equity_breakdown: true,
  cfo_breakdown: true,
  cfi_breakdown: true,
  cff_breakdown: true,
});

function toggleSection(key) {
  expandedSections.value[key] = !expandedSections.value[key];
}

const collapsedDynamicGroups = ref({});

function toggleDynamicGroup(rowKey) {
  collapsedDynamicGroups.value[rowKey] = !collapsedDynamicGroups.value[rowKey];
}

const visibleDynamicRows = computed(() => {
  const rows = dynamicData.value?.rows || [];
  if (!rows.length) return [];
  const byKey = {};
  for (const r of rows) {
    byKey[r.row_key] = r;
  }
  return rows.filter((r) => {
    let pKey = r.parent_key;
    let guard = 0;
    while (pKey && byKey[pKey] && guard < 12) {
      if (collapsedDynamicGroups.value[pKey]) return false;
      pKey = byKey[pKey].parent_key;
      guard++;
    }
    return true;
  });
});

const allExpanded = computed(() => {
  if (dynamicData.value?.has_dynamic_data) {
    return Object.values(collapsedDynamicGroups.value).every(v => !v);
  }
  return Object.values(expandedSections.value).every(Boolean);
});

function toggleAllSections() {
  if (dynamicData.value?.has_dynamic_data) {
    const shouldCollapse = allExpanded.value;
    const next = {};
    for (const r of (dynamicData.value?.rows || [])) {
      if (r.has_children) {
        next[r.row_key] = shouldCollapse;
      }
    }
    collapsedDynamicGroups.value = next;
    return;
  }
  const target = !allExpanded.value;
  for (const key in expandedSections.value) {
    expandedSections.value[key] = target;
  }
}

// Check whether current emiten is banking/financials
const isBanking = computed(() => {
  const s = (rawData.value?.sector || '').toLowerCase();
  const sub = (rawData.value?.sub_industry || '').toLowerCase();
  const bankTickers = [
    'BBCA','BBRI','BMRI','BBNI','BBTN','BRIS','BTPS','BDMN','BNGA','NISP','MEGA',
    'BNII','PNBS','AGRO','BBYB','ARTO','BBHI','BABP','BSIM','BCIC','BJBR','BJTM',
    'BGTG','BTPN','BNLI','BVIC','NOBU','BINA','DNAR','MASB','AMAR','BEKS','BACA',
    'BBKP','BNBA','BABP','BKSW'
  ];
  return s.includes('bank') || s.includes('financial') || s.includes('keuangan') || sub.includes('bank') || bankTickers.includes(currentTicker.value);
});

// Fetch dynamic XLSX-faithful financial statement (PRD v2.0)
async function loadDynamicFinancialData(ticker, allowAutoSwitch = true) {
  if (!ticker || ticker === '—') return;
  const upperTk = ticker.toUpperCase();
  try {
    const res = await fetch(`/api/emiten/${upperTk}/dynamic-financials?statement=${subTab.value}&mode=${periodType.value}&unit=${dynamicUnit.value}&basis=${dynamicBasis.value}`);
    if (res.ok) {
      const json = await res.json();
      if (json && json.has_dynamic_data) {
        const idealUnit = json.currency === 'USD' ? 'million' : 'billion';
        if (allowAutoSwitch && !userChangedDynamicUnit.value && dynamicUnit.value !== idealUnit) {
          dynamicUnit.value = idealUnit;
          const uRes = await fetch(`/api/emiten/${upperTk}/dynamic-financials?statement=${subTab.value}&mode=${periodType.value}&unit=${idealUnit}&basis=${dynamicBasis.value}`);
          if (uRes.ok) {
            dynamicData.value = await uRes.json();
            return;
          }
        }
        dynamicData.value = json;
        return;
      }
      // Jika Annual belum ada di fs_* tapi Quarterly ada (contoh AALI/AADI), otomatis alihkan ke Quarterly
      if (allowAutoSwitch && periodType.value === 'Annual') {
        const qRes = await fetch(`/api/emiten/${upperTk}/dynamic-financials?statement=${subTab.value}&mode=Quarterly&unit=${dynamicUnit.value}&basis=${dynamicBasis.value}`);
        if (qRes.ok) {
          const qJson = await qRes.json();
          if (qJson && qJson.has_dynamic_data) {
            periodType.value = 'Quarterly';
            const idealUnit = qJson.currency === 'USD' ? 'million' : 'billion';
            if (!userChangedDynamicUnit.value && dynamicUnit.value !== idealUnit) {
              dynamicUnit.value = idealUnit;
              const uqRes = await fetch(`/api/emiten/${upperTk}/dynamic-financials?statement=${subTab.value}&mode=Quarterly&unit=${idealUnit}&basis=${dynamicBasis.value}`);
              if (uqRes.ok) {
                dynamicData.value = await uqRes.json();
                return;
              }
            }
            dynamicData.value = qJson;
            return;
          }
        }
      }
    }
  } catch (err) {
    console.warn('Dynamic Financials API fetch error:', err);
  }
  dynamicData.value = null;
}

function formatDynamicCell(cell) {
  if (!cell || cell.fact_status === 'NULL_EMPTY' || cell.value === null || cell.value === undefined) return '—';
  if (cell.fact_status === 'ERROR') return 'ERR';
  if (cell.fact_status === 'EXPLICIT_ZERO' || cell.value === 0) return '0';
  const num = Number(cell.value);
  const absFormatted = Math.abs(num).toLocaleString('id-ID', {
    minimumFractionDigits: cell.unit_family === 'EPS' ? 2 : 2,
    maximumFractionDigits: cell.unit_family === 'EPS' ? 4 : 2,
  });
  return num < 0 ? `(${absFormatted})` : absFormatted;
}

// Fetch financial statement data
async function loadFinancialData(ticker, currencyOverride = null) {
  if (!ticker) return;
  const upperTk = ticker.toUpperCase();
  if (upperTk !== currentTicker.value) {
    userChangedDynamicUnit.value = false;
  }
  currentTicker.value = upperTk;
  loading.value = true;
  loadDynamicFinancialData(currentTicker.value);

  if (currencyOverride) {
    selectedCurrency.value = currencyOverride;
  }

  const currParam = selectedCurrency.value ? `?currency=${selectedCurrency.value}` : '';

  try {
    const res = await fetch(`/api/emiten/${currentTicker.value}/financials${currParam}`);
    if (res.ok) {
      const json = await res.json();
      if (json && (json.annual?.length || json.quarterly?.length)) {
        rawData.value = json;
        if (!selectedCurrency.value || !currencyOverride) {
          selectedCurrency.value = json.currency || 'IDR';
        }
        loading.value = false;
        renderChartIfNeeded();
        return;
      }
    }
  } catch (err) {
    console.warn('API Financials fetch error, fallback to __TERMINAL_DB:', err);
  }

  // Fallback to window.__TERMINAL_DB.QREAL or synthesized buildQuarters if API response is empty/failed
  const qData = (window.__TERMINAL_DB && window.__TERMINAL_DB.QREAL && window.__TERMINAL_DB.QREAL[currentTicker.value])
    ? window.__TERMINAL_DB.QREAL[currentTicker.value]
    : ((typeof window !== 'undefined' && window.QREAL && window.QREAL[currentTicker.value]) ? window.QREAL[currentTicker.value] : null);

  if (qData && qData.labels && qData.labels.length > 0) {
    rawData.value = formatQrealFallback(qData);
  } else {
    rawData.value = null;
  }
  loading.value = false;
  renderChartIfNeeded();
}

function switchCurrency(targetCurr) {
  if (selectedCurrency.value === targetCurr) return;
  selectedCurrency.value = targetCurr;
  loadFinancialData(currentTicker.value, targetCurr);
}

function formatQrealFallback(qData) {
  if (!qData) return null;
  const quarterly = (qData.labels || []).map((lbl, idx) => {
    const rev = qData.rev?.[idx] ?? qData.rev_q?.[idx];
    const gp = qData.gp?.[idx];
    const op = qData.op?.[idx] ?? qData.ebt_q?.[idx];
    const ni = qData.ni?.[idx] ?? qData.ni_q?.[idx];
    const po = qData.po?.[idx] ?? qData.po_q?.[idx] ?? ni;
    const cogsCalc = (gp !== undefined && gp !== null && rev !== undefined && rev !== null) ? (gp - rev) : null;
    const opexCalc = (op !== undefined && op !== null && gp !== undefined && gp !== null) ? (op - gp) : null;

    let yVal = 2025, pVal = 'Q1';
    const parts = String(lbl || '').trim().split(/\s+/);
    if (parts.length >= 2) {
      if (parts[0].toUpperCase().startsWith('Q')) {
        pVal = parts[0].toUpperCase();
        yVal = parseInt(parts[1].length === 2 ? '20' + parts[1] : parts[1]) || 2025;
      } else {
        yVal = parseInt(parts[0].length === 2 ? '20' + parts[0] : parts[0]) || 2025;
        pVal = parts[1].toUpperCase();
      }
    }

    return {
      year: yVal,
      period: pVal,
      period_type: 'Quarterly',
      revenue: rev,
      interest_income: qData.int_inc?.[idx] ?? rev,
      sharia_income: qData.sharia_inc?.[idx] ?? null,
      gross_profit: gp,
      interest_expense: qData.int_exp?.[idx] ?? (cogsCalc ? Math.abs(cogsCalc) : null),
      sharia_expense: qData.sharia_exp?.[idx] ?? null,
      selling_expenses: qData.s_exp?.[idx] ?? null,
      general_admin_expenses: qData.ga_exp?.[idx] ?? (opexCalc ? Math.abs(opexCalc) : null),
      operating_profit: op,
      ebitda: qData.ebitda?.[idx] ?? op,
      profit_before_tax: qData.ebt?.[idx] ?? qData.ebt_q?.[idx] ?? op,
      net_profit: ni,
      net_profit_parent: po,
      total_assets: qData.as?.[idx],
      cash_and_equivalents: qData.cash?.[idx] ?? null,
      receivables: qData.rec?.[idx] ?? null,
      inventory: qData.inv?.[idx] ?? null,
      current_assets: qData.curr_assets?.[idx] ?? null,
      non_current_assets: qData.non_curr_assets?.[idx] ?? null,
      total_liabilities: qData.lb?.[idx],
      short_term_liabilities: qData.short_term_liab?.[idx] ?? null,
      long_term_liabilities: qData.long_term_liab?.[idx] ?? null,
      total_equity: qData.eq?.[idx],
      operating_cash_flow: qData.cfo?.[idx],
      investing_cash_flow: qData.cfi?.[idx],
      financing_cash_flow: qData.cff?.[idx],
      capex: qData.capex?.[idx] ?? null,
      free_cash_flow: qData.fcf?.[idx] ?? null,
      eps: qData.eps?.[idx] ?? null,
      bvps: qData.bvps?.[idx] ?? null,
    };
  }).reverse();

  const annualLabels = qData.annual?.labels || ['2025', '2024', '2023', '2022'];
  const annual = annualLabels.map((lbl, idx) => {
    const rev = qData.annual?.rev?.[idx] ?? (qData.rev?.[idx] ? qData.rev[idx] * 4 : null);
    const gp = qData.annual?.gp?.[idx];
    const op = qData.annual?.op?.[idx] ?? (qData.op?.[idx] ? qData.op[idx] * 4 : null);
    const ni = qData.annual?.ni?.[idx] ?? (qData.ni?.[idx] ? qData.ni[idx] * 4 : null);
    const po = qData.annual?.po?.[idx] ?? ni;
    const cogsCalc = (gp !== undefined && gp !== null && rev !== undefined && rev !== null) ? (gp - rev) : null;
    const opexCalc = (op !== undefined && op !== null && gp !== undefined && gp !== null) ? (op - gp) : null;

    return {
      year: parseInt(String(lbl).replace('12M ', '')) || (2025 - idx),
      period: 'FY',
      period_type: 'Annual',
      revenue: rev,
      interest_income: qData.annual?.int_inc?.[idx] ?? rev,
      sharia_income: qData.annual?.sharia_inc?.[idx] ?? null,
      gross_profit: gp,
      interest_expense: qData.annual?.int_exp?.[idx] ?? (cogsCalc ? Math.abs(cogsCalc) : null),
      sharia_expense: qData.annual?.sharia_exp?.[idx] ?? null,
      selling_expenses: qData.annual?.s_exp?.[idx] ?? null,
      general_admin_expenses: qData.annual?.ga_exp?.[idx] ?? (opexCalc ? Math.abs(opexCalc) : null),
      operating_profit: op,
      ebitda: qData.annual?.ebitda?.[idx] ?? op,
      profit_before_tax: qData.annual?.ebt?.[idx] ?? op,
      net_profit: ni,
      net_profit_parent: po,
      total_assets: qData.annual?.as?.[idx] ?? qData.as?.[idx],
      cash_and_equivalents: qData.annual?.cash?.[idx] ?? null,
      receivables: qData.annual?.rec?.[idx] ?? null,
      inventory: qData.annual?.inv?.[idx] ?? null,
      current_assets: qData.annual?.curr_assets?.[idx] ?? null,
      non_current_assets: qData.annual?.non_curr_assets?.[idx] ?? null,
      total_liabilities: qData.annual?.lb?.[idx] ?? qData.lb?.[idx],
      short_term_liabilities: qData.annual?.short_term_liab?.[idx] ?? null,
      long_term_liabilities: qData.annual?.long_term_liab?.[idx] ?? null,
      total_equity: qData.annual?.eq?.[idx] ?? qData.eq?.[idx],
      operating_cash_flow: qData.annual?.cfo?.[idx] ?? qData.cfo?.[idx],
      investing_cash_flow: qData.annual?.cfi?.[idx] ?? qData.cfi?.[idx],
      financing_cash_flow: qData.annual?.cff?.[idx] ?? qData.cff?.[idx],
      capex: qData.annual?.capex?.[idx] ?? null,
      eps: qData.annual?.eps?.[idx] ?? qData.eps?.[idx],
      bvps: qData.annual?.bvps?.[idx] ?? qData.bvps?.[idx],
    };
  }).reverse();

  return { symbol: currentTicker.value, annual, quarterly };
}

// Helper to check if a row field has a valid non-null numeric value across any displayed column
function hasValue(field) {
  if (!columns.value || columns.value.length === 0) return false;
  return columns.value.some(c => {
    let val;
    if (typeof field === 'function') {
      val = field(c);
    } else {
      val = c[field];
    }
    return val !== null && val !== undefined && val !== '' && !isNaN(parseFloat(val));
  });
}

// Periods to display in table columns
const columns = computed(() => {
  if (!rawData.value) return [];
  let list = periodType.value === 'Annual' ? (rawData.value.annual || []) : (rawData.value.quarterly || []);
  if (periodType.value === 'Annual' && list.length === 0 && rawData.value.quarterly?.length > 0) {
    const q4Items = rawData.value.quarterly.filter(q => {
      const p = String(q.period || q.quarter || '').toUpperCase();
      return p.includes('Q4') || p.includes('12-31') || p.includes('FY');
    });
    if (q4Items.length > 0) {
      list = q4Items.map(q => ({
        ...q,
        period: 'FY',
        period_type: 'Annual',
      }));
    }
  }

  // Defensive sorting: urutkan secara strictly descending (kuartal/tahun terbaru di paling kiri)
  const sorted = [...list].sort((a, b) => {
    const yA = parseInt(a.year) || 0;
    const yB = parseInt(b.year) || 0;
    if (yA !== yB) return yB - yA;
    const getQ = (item) => {
      const p = String(item.period || item.quarter || '').toUpperCase();
      if (p.includes('4') || p.includes('FY') || p.includes('12')) return 4;
      if (p.includes('3') || p.includes('09')) return 3;
      if (p.includes('2') || p.includes('06')) return 2;
      return 1;
    };
    return getQ(b) - getQ(a);
  });

  return sorted.slice(0, 5); // display up to 5 latest periods
});

// Format numeric values: dukung presisi desimal tanpa pembulatan ekstrim
function fmtVal(val, isPercentMode = false, baseRev = null) {
  if (val === null || val === undefined) return '-';
  const num = parseFloat(val);
  if (isNaN(num)) return '-';

  if (isPercentMode && baseRev && parseFloat(baseRev) !== 0) {
    const pct = (num / parseFloat(baseRev)) * 100;
    return (pct >= 0 ? '+' : '') + pct.toFixed(1) + '%';
  }

  const abs = Math.abs(num);
  const isUsd = (selectedCurrency.value === 'USD' || rawData.value?.currency === 'USD');
  // Jika dalam IDR dan nilai >= 1000 Miliar, format sebagai Triliun (T). Untuk USD tetap gunakan Juta USD (M) sesuai standar Stockbit
  if (!isUsd && abs >= 1000) {
    const inT = num / 1000;
    const absT = Math.abs(inT).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return inT < 0 ? `(${absT} T)` : `${absT} T`;
  }

  // Format currency dalam Miliar (B) untuk IDR atau Juta USD (M) untuk USD
  const absFormatted = abs.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
  const suffix = isUsd ? 'M' : 'B';
  if (num < 0) {
    return `(${absFormatted} ${suffix})`;
  }
  return `${absFormatted} ${suffix}`;
}

// Chart rendering using Chart.js
function renderChartIfNeeded() {
  if (viewMode.value !== 'chart') return;

  nextTick(() => {
    const canvas = document.getElementById('fsChartCanvas');
    if (!canvas) return;

    if (chartInstance) {
      chartInstance.destroy();
      chartInstance = null;
    }

    if (!window.Chart || !columns.value || columns.value.length === 0) return;

    const labels = columns.value.map(c => periodType.value === 'Annual' ? `12M ${c.year}` : `${c.period || 'Q'} ${c.year}`).reverse();
    const colsReversed = [...columns.value].reverse();

    let datasets = [];

    if (subTab.value === 'income') {
      datasets = [
        {
          type: 'bar',
          label: 'Revenue',
          data: colsReversed.map(c => c.revenue || 0),
          backgroundColor: 'rgba(167, 139, 250, 0.85)',
          borderColor: '#A78BFA',
          borderWidth: 1,
          yAxisID: 'y',
        },
        {
          type: 'bar',
          label: 'Net Income',
          data: colsReversed.map(c => c.net_profit || 0),
          backgroundColor: 'rgba(77, 166, 255, 0.85)',
          borderColor: '#4DA6FF',
          borderWidth: 1,
          yAxisID: 'y',
        },
        {
          type: 'line',
          label: 'Net Margin (%)',
          data: colsReversed.map(c => (c.revenue && c.net_profit) ? parseFloat(((c.net_profit / c.revenue) * 100).toFixed(1)) : 0),
          borderColor: '#4DD0E1',
          backgroundColor: '#4DD0E1',
          borderWidth: 2,
          pointRadius: 4,
          tension: 0.2,
          yAxisID: 'y1',
        }
      ];
    } else if (subTab.value === 'balance') {
      datasets = [
        {
          type: 'bar',
          label: 'Total Assets',
          data: colsReversed.map(c => c.total_assets || 0),
          backgroundColor: 'rgba(77, 166, 255, 0.85)',
          borderColor: '#4DA6FF',
          borderWidth: 1,
          yAxisID: 'y',
        },
        {
          type: 'bar',
          label: 'Total Liabilities',
          data: colsReversed.map(c => c.total_liabilities || 0),
          backgroundColor: 'rgba(45, 212, 191, 0.85)',
          borderColor: '#2DD4BF',
          borderWidth: 1,
          yAxisID: 'y',
        },
        {
          type: 'line',
          label: 'Total Equity',
          data: colsReversed.map(c => c.total_equity || 0),
          borderColor: '#00C878',
          backgroundColor: '#00C878',
          borderWidth: 2,
          pointRadius: 4,
          tension: 0.2,
          yAxisID: 'y',
        }
      ];
    } else { // cashflow
      datasets = [
        {
          type: 'bar',
          label: 'Operating Cash Flow (CFO)',
          data: colsReversed.map(c => c.operating_cash_flow || 0),
          backgroundColor: 'rgba(77, 208, 225, 0.85)',
          borderColor: '#4DD0E1',
          borderWidth: 1,
          yAxisID: 'y',
        },
        {
          type: 'bar',
          label: 'Investing Cash Flow (CFI)',
          data: colsReversed.map(c => c.investing_cash_flow || 0),
          backgroundColor: 'rgba(240, 169, 75, 0.85)',
          borderColor: '#F0A94B',
          borderWidth: 1,
          yAxisID: 'y',
        },
        {
          type: 'bar',
          label: 'Financing Cash Flow (CFF)',
          data: colsReversed.map(c => c.financing_cash_flow || 0),
          backgroundColor: 'rgba(167, 139, 250, 0.85)',
          borderColor: '#A78BFA',
          borderWidth: 1,
          yAxisID: 'y',
        }
      ];
    }

    const ctx = canvas.getContext('2d');
    chartInstance = new window.Chart(ctx, {
      type: 'bar',
      data: { labels, datasets },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: { labels: { color: '#9aa0a6', font: { family: 'ui-system-ui, system-ui', size: 11 } } },
          tooltip: {
            backgroundColor: '#181e29',
            borderColor: '#2e3646',
            borderWidth: 1,
            titleColor: '#e8eaed',
            bodyColor: '#e8eaed',
          }
        },
        scales: {
          x: { ticks: { color: '#9aa0a6' }, grid: { color: 'rgba(255,255,255,0.05)' } },
          y: {
            type: 'linear', display: true, position: 'left',
            ticks: { color: '#9aa0a6', callback: v => v + ' B' },
            grid: { color: 'rgba(255,255,255,0.05)' }
          },
          y1: subTab.value === 'income' ? {
            type: 'linear', display: true, position: 'right',
            ticks: { color: '#4DD0E1', callback: v => v + '%' },
            grid: { drawOnChartArea: false }
          } : undefined
        }
      }
    });
  });
}

function scrollFsTable(direction) {
  const el = document.querySelector('.fs-table-wrapper');
  if (el) {
    el.scrollBy({ left: direction === 'left' ? -260 : 260, behavior: 'smooth' });
  }
}

watch([subTab, periodType, viewMode], () => {
  if (currentTicker.value && currentTicker.value !== '—') {
    loadDynamicFinancialData(currentTicker.value, false);
  }
  renderChartIfNeeded();
});

watch([dynamicUnit, dynamicBasis], () => {
  if (currentTicker.value && currentTicker.value !== '—') {
    loadDynamicFinancialData(currentTicker.value, false);
  }
});

onMounted(() => {
  // Global window handler for tab switching engine
  window.renderFs = function() {
    const activeTk = document.getElementById('tlTicker')?.innerText || (typeof window !== 'undefined' ? window.active : null) || '—';
    if (activeTk && activeTk !== '—') {
      if (activeTk !== currentTicker.value) selectedCurrency.value = null;
      loadFinancialData(activeTk);
    }
  };

  // Initial load
  const activeTk = document.getElementById('tlTicker')?.innerText || (typeof window !== 'undefined' ? window.active : null) || '—';
  if (activeTk && activeTk !== '—') loadFinancialData(activeTk);

  // Observer for ticker changes in header
  const tickerEl = document.getElementById('tlTicker');
  if (tickerEl) {
    const observer = new MutationObserver(() => {
      const newTk = tickerEl.innerText.trim();
      if (newTk && newTk !== currentTicker.value) {
        selectedCurrency.value = null;
        loadFinancialData(newTk);
      }
    });
    observer.observe(tickerEl, { childList: true, characterData: true, subtree: true });
  }
});
</script>

<template>
  <div class="contents">
    <div class="view" id="v-fs" style="display:none">
      <!-- Header Controls Bar -->
      <div class="card fs-control-card" id="fullRow">
        <div class="fs-controls">
          <!-- Sub-tab Pills -->
          <div class="fs-pills">
            <button class="fs-pill" :class="{ active: subTab === 'income' }" @click="subTab = 'income'">
              Laba Rugi
            </button>
            <button class="fs-pill" :class="{ active: subTab === 'balance' }" @click="subTab = 'balance'">
              Neraca
            </button>
            <button class="fs-pill" :class="{ active: subTab === 'cashflow' }" @click="subTab = 'cashflow'">
              Arus Kas
            </button>
          </div>

          <!-- Right Controls (Period, Currency/%, Expand/Collapse, Table/Chart View) -->
          <div class="fs-options">
            <button @click="toggleAllSections" class="fs-btn-outline" :title="allExpanded ? 'Collapse All' : 'Expand All'">
              <span class="fs-btn-icon">{{ allExpanded ? '⊟' : '⊞' }}</span>
              <span>{{ allExpanded ? 'Tutup Semua' : 'Buka Semua' }}</span>
            </button>

            <select v-model="periodType" class="fs-select">
              <option value="Annual">Annual</option>
              <option value="Quarterly">Quarterly</option>
            </select>

            <select v-if="dynamicData?.has_dynamic_data && periodType === 'Quarterly' && subTab !== 'balance'" v-model="dynamicBasis" class="fs-select" title="Basis Kuartalan">
              <option value="standalone">Standalone (Q)</option>
              <option value="ytd">Reported YTD</option>
            </select>

            <select v-if="dynamicData?.has_dynamic_data" v-model="dynamicUnit" @change="userChangedDynamicUnit = true" class="fs-select" title="Satuan Tampilan">
              <option value="raw">Satuan Penuh</option>
              <option value="million">Juta</option>
              <option value="billion">Miliar</option>
              <option value="trillion">Triliun</option>
            </select>

            <!-- Currency Toggle: USD | IDR (Stockbit Style) -->
            <div class="fs-toggle-grp" title="Pilih Mata Uang (USD / IDR)">
              <button class="fs-btn" :class="{ active: (selectedCurrency === 'USD' || (!selectedCurrency && rawData?.currency === 'USD')) }" @click="switchCurrency('USD')">USD</button>
              <button class="fs-btn" :class="{ active: (selectedCurrency === 'IDR' || (!selectedCurrency && rawData?.currency === 'IDR')) }" @click="switchCurrency('IDR')">IDR</button>
            </div>

            <div class="fs-toggle-grp">
              <button class="fs-btn" :class="{ active: mode === 'currency' }" @click="mode = 'currency'" :title="rawData?.currency === 'USD' ? 'Nominal Juta USD' : 'Nominal IDR Miliar'">$</button>
              <button class="fs-btn" :class="{ active: mode === 'percent' }" @click="mode = 'percent'" title="Persentase YoY / Margin">%</button>
            </div>

            <div class="fs-toggle-grp">
              <button class="fs-btn" :class="{ active: viewMode === 'table' }" @click="viewMode = 'table'" title="Tampilan Tabel">📋</button>
              <button class="fs-btn" :class="{ active: viewMode === 'chart' }" @click="viewMode = 'chart'" title="Tampilan Grafik">📊</button>
            </div>
          </div>
        </div>
      </div>

      <!-- Data Content Card -->
      <div class="card fs-content-card" id="fullRow">
        <div class="chd" style="margin-bottom:14px">
          <div class="chd-left">
            <div class="t">Laporan Keuangan {{ currentTicker }}</div>
            <div class="h">{{ subTab.toUpperCase() }} &middot; {{ periodType }} &middot; {{ mode === 'currency' ? (rawData?.unit || (rawData?.currency === 'USD' ? 'Juta USD' : 'Miliar IDR')) : 'Persentase' }}</div>
          </div>
          <div class="chd-scroll-arrows" v-if="viewMode === 'table'">
            <button @click="scrollFsTable('left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollFsTable('right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>

        <div v-if="loading" class="fs-loading">
          <div class="fs-spinner"></div>
          <span>Memuat Laporan Keuangan {{ currentTicker }}...</span>
        </div>

        <!-- Dynamic Source-Faithful Table (PRD v2.0) -->
        <div v-else-if="viewMode === 'table' && dynamicData?.has_dynamic_data" class="fs-table-wrapper">
          <table class="fs-table">
            <thead>
              <tr>
                <th class="col-item">
                  Akun ({{ dynamicData.currency }} · {{ dynamicUnit === 'raw' ? 'Penuh' : dynamicUnit === 'million' ? 'Juta' : dynamicUnit === 'trillion' ? 'Triliun' : 'Miliar' }})
                </th>
                <th v-for="p in dynamicData.periods" :key="p.period_key" class="col-val">
                  <div>{{ p.period_key }}</div>
                  <div style="font-size:10px;opacity:0.7;font-weight:500;">
                    {{ p.period_end }} · {{ p.audit_status }}
                  </div>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="row in visibleDynamicRows"
                :key="row.row_key"
                :class="{
                  'fs-row-total': row.line_role === 'TOTAL',
                  'fs-row-heading': row.line_role === 'HEADING'
                }"
              >
                <td
                  class="col-item"
                  :style="{
                    paddingLeft: `${12 + (row.depth || 0) * 18}px`,
                    fontWeight: (row.line_role === 'TOTAL' || row.line_role === 'HEADING') ? '700' : '400',
                    color: row.line_role === 'HEADING' ? '#a7f3d0' : undefined,
                    cursor: row.has_children ? 'pointer' : 'default'
                  }"
                  @click="row.has_children && toggleDynamicGroup(row.row_key)"
                >
                  <span
                    v-if="row.has_children"
                    style="display:inline-block;width:14px;margin-right:4px;color:#34d399;font-size:11px;"
                  >{{ collapsedDynamicGroups[row.row_key] ? '▸' : '▾' }}</span>
                  <span v-else-if="(row.depth || 0) > 0" style="display:inline-block;width:14px;margin-right:4px;opacity:0.35;">·</span>
                  <span>{{ row.label_id }}</span>
                  <span v-if="row.is_historical_only" style="font-size:10px;opacity:0.6;margin-left:4px;">(historis)</span>
                </td>
                <td
                  v-for="p in dynamicData.periods"
                  :key="p.period_key"
                  class="col-val"
                  :class="{
                    'neg': (row.cells[p.period_key]?.value ?? 0) < 0,
                    'clickable-cell': !!row.cells[p.period_key]?.source_cell
                  }"
                  :style="row.line_role === 'TOTAL' ? 'font-weight:700;' : ''"
                  @click="row.cells[p.period_key]?.source_cell && (selectedSourceCell = { label: row.label_id, period: p.period_key, ...row.cells[p.period_key] })"
                  :title="row.cells[p.period_key]?.source_cell ? `Sumber: ${row.cells[p.period_key].source_cell} (klik untuk detail)` : ''"
                >
                  {{ formatDynamicCell(row.cells[p.period_key]) }}
                </td>
              </tr>
            </tbody>
          </table>

          <!-- Source Provenance Drawer/Modal -->
          <div v-if="selectedSourceCell" style="margin-top:12px;padding:12px 14px;border-radius:10px;border:1px solid rgba(16,185,129,0.35);background:rgba(16,185,129,0.08);display:flex;justify-content:space-between;align-items:center;gap:12px;font-size:12px;">
            <div>
              <strong>Sumber Fakta — {{ selectedSourceCell.label }} ({{ selectedSourceCell.period }})</strong><br/>
              <span>File: <code>{{ selectedSourceCell.filename }}</code> · Sel: <code>{{ selectedSourceCell.source_cell }}</code> · Basis: <code>{{ selectedSourceCell.period_basis }}</code> · Raw: <code>{{ selectedSourceCell.raw_numeric }}</code> (Skala ×{{ selectedSourceCell.source_scale }})<template v-if="selectedSourceCell.derived_from"> · Derivasi: <code>{{ selectedSourceCell.derived_from }}</code></template></span>
            </div>
            <button @click="selectedSourceCell = null" class="fs-btn-outline" style="padding:4px 10px;">Tutup</button>
          </div>
        </div>

        <div v-else-if="!columns || columns.length === 0" class="nodata">
          Data laporan keuangan {{ currentTicker }} tidak tersedia
          <span>Emiten di luar universe ter-cover atau belum memiliki laporan {{ periodType }}</span>
        </div>

        <div v-else>
          <!-- Table View with Stockbit-Style Expandable Accordion Rows -->
          <div v-if="viewMode === 'table'" class="fs-table-wrapper">
            <table class="fs-table">
              <thead>
                <tr>
                  <th class="col-item">Komponen ({{ rawData?.unit || (rawData?.currency === 'USD' ? 'Juta USD' : 'Miliar IDR') }})</th>
                  <th v-for="c in columns" :key="c.id || c.year + c.period" class="col-val">
                    {{ periodType === 'Annual' ? `12M ${c.year}` : `${c.period || 'Q'} ${c.year}` }}
                  </th>
                </tr>
              </thead>

              <!-- INCOME STATEMENT / LABA RUGI -->
              <tbody v-if="subTab === 'income'">
                <!-- PENDAPATAN (EXPANDABLE) -->
                <tr v-if="hasValue('revenue')" class="row-bold row-parent" @click="toggleSection('revenue')">
                  <td>
                    <span class="chevron">{{ expandedSections.revenue ? '▼' : '▶' }}</span>
                    {{ isBanking ? 'Pendapatan Bunga & Syariah' : 'Penjualan dan Pendapatan Usaha' }}
                  </td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.revenue < 0 }">
                    {{ fmtVal(c.revenue, mode === 'percent', c.revenue) }}
                  </td>
                </tr>
                <template v-if="expandedSections.revenue">
                  <!-- If Banking: Display Pendapatan Bunga, Pendapatan Syariah, etc. -->
                  <template v-if="isBanking">
                    <tr v-if="hasValue(c => c.interest_income ?? c.revenue)" class="sub-row">
                      <td class="indent-1">Pendapatan Bunga</td>
                      <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: (c.interest_income ?? c.revenue) < 0 }">
                        {{ fmtVal(c.interest_income ?? c.revenue, mode === 'percent', c.revenue) }}
                      </td>
                    </tr>
                    <tr v-if="hasValue('sharia_income')" class="sub-row">
                      <td class="indent-1">Pendapatan Syariah</td>
                      <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.sharia_income < 0 }">
                        {{ fmtVal(c.sharia_income, mode === 'percent', c.revenue) }}
                      </td>
                    </tr>
                    <tr v-if="hasValue(c => (c.revenue && c.interest_income && Math.abs(c.revenue - (c.interest_income || 0) - (c.sharia_income || 0)) > 1) ? (c.revenue - (c.interest_income || 0) - (c.sharia_income || 0)) : null)" class="sub-row">
                      <td class="indent-1">Provisi, Komisi &amp; Pendapatan Operasional Lainnya</td>
                      <td v-for="c in columns" :key="c.id || c.year + c.period">
                        {{ fmtVal(c.revenue - (c.interest_income || 0) - (c.sharia_income || 0), mode === 'percent', c.revenue) }}
                      </td>
                    </tr>
                  </template>
                  <!-- If General Industry (Sawit, Mining, Consumer, etc.) -->
                  <template v-else>
                    <tr class="sub-row">
                      <td class="indent-1">Penjualan dan Pendapatan Usaha Bersih</td>
                      <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.revenue < 0 }">
                        {{ fmtVal(c.revenue, mode === 'percent', c.revenue) }}
                      </td>
                    </tr>
                  </template>
                </template>

                <!-- BEBAN POKOK PENJUALAN (EXPANDABLE) -->
                <tr v-if="hasValue(c => c.gross_profit && c.revenue ? c.gross_profit - c.revenue : (c.interest_expense ? -Math.abs(c.interest_expense) : null))" class="row-parent" @click="toggleSection('cogs')">
                  <td class="indent-1">
                    <span class="chevron">{{ expandedSections.cogs ? '▼' : '▶' }}</span>
                    {{ isBanking ? 'Beban Bunga & Bagi Hasil Syariah' : 'Beban Pokok Penjualan dan Pendapatan' }}
                  </td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: (c.gross_profit && c.revenue ? (c.gross_profit - c.revenue) : (c.interest_expense ? -Math.abs(c.interest_expense) : null)) < 0 }">
                    {{ fmtVal(c.gross_profit && c.revenue ? (c.gross_profit - c.revenue) : (c.interest_expense ? -Math.abs(c.interest_expense) : null), mode === 'percent', c.revenue) }}
                  </td>
                </tr>
                <template v-if="expandedSections.cogs">
                  <template v-if="isBanking">
                    <tr v-if="hasValue(c => c.interest_expense ? -Math.abs(c.interest_expense) : (c.gross_profit && c.revenue ? c.gross_profit - c.revenue : null))" class="sub-row">
                      <td class="indent-2">Beban Bunga</td>
                      <td v-for="c in columns" :key="c.id || c.year + c.period" class="neg">
                        {{ fmtVal(c.interest_expense ? -Math.abs(c.interest_expense) : (c.gross_profit && c.revenue ? c.gross_profit - c.revenue : null), mode === 'percent', c.revenue) }}
                      </td>
                    </tr>
                    <tr v-if="hasValue('sharia_expense')" class="sub-row">
                      <td class="indent-2">Beban Hak Pihak Ketiga atas Bagi Hasil Syariah</td>
                      <td v-for="c in columns" :key="c.id || c.year + c.period" class="neg">
                        {{ fmtVal(c.sharia_expense ? -Math.abs(c.sharia_expense) : null, mode === 'percent', c.revenue) }}
                      </td>
                    </tr>
                  </template>
                  <template v-else>
                    <tr class="sub-row">
                      <td class="indent-2">Beban Pokok Penjualan dan Pendapatan</td>
                      <td v-for="c in columns" :key="c.id || c.year + c.period" class="neg">
                        {{ fmtVal(c.gross_profit && c.revenue ? c.gross_profit - c.revenue : (c.interest_expense ? -Math.abs(c.interest_expense) : null), mode === 'percent', c.revenue) }}
                      </td>
                    </tr>
                  </template>
                </template>

                <!-- LABA KOTOR -->
                <tr v-if="hasValue('gross_profit')" class="row-highlight">
                  <td>{{ isBanking ? 'Pendapatan Bunga Bersih (NII)' : 'Jumlah Laba Bruto' }}</td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.gross_profit < 0 }">
                    {{ fmtVal(c.gross_profit, mode === 'percent', c.revenue) }}
                  </td>
                </tr>

                <!-- BEBAN USAHA (OPERASIONAL) (EXPANDABLE) -->
                <tr v-if="hasValue(c => c.operating_profit && c.gross_profit ? c.operating_profit - c.gross_profit : (c.general_admin_expenses ? -Math.abs(c.general_admin_expenses) : null))" class="row-parent" @click="toggleSection('operating_exp')">
                  <td class="indent-1">
                    <span class="chevron">{{ expandedSections.operating_exp ? '▼' : '▶' }}</span>
                    {{ isBanking ? 'Total Beban Operasional Lainnya' : 'Total Beban Usaha (Operasional)' }}
                  </td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: (c.operating_profit && c.gross_profit ? (c.operating_profit - c.gross_profit) : (c.general_admin_expenses ? -Math.abs(c.general_admin_expenses) : null)) < 0 }">
                    {{ fmtVal(c.operating_profit && c.gross_profit ? (c.operating_profit - c.gross_profit) : (c.general_admin_expenses ? -Math.abs(c.general_admin_expenses) : null), mode === 'percent', c.revenue) }}
                  </td>
                </tr>
                <template v-if="expandedSections.operating_exp">
                  <!-- Beban Penjualan (Hanya muncul jika emiten memiliki pos Beban Penjualan) -->
                  <tr v-if="!isBanking && hasValue('selling_expenses')" class="sub-row">
                    <td class="indent-2">Beban Penjualan</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.selling_expenses < 0 }">
                      {{ fmtVal(c.selling_expenses ? -Math.abs(c.selling_expenses) : null, mode === 'percent', c.revenue) }}
                    </td>
                  </tr>

                  <!-- Beban Umum & Administrasi (Hanya muncul jika emiten memiliki pos G&A) -->
                  <tr v-if="hasValue('general_admin_expenses')" class="sub-row">
                    <td class="indent-2">Beban Umum &amp; Administrasi</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period" class="neg">
                      {{ fmtVal(c.general_admin_expenses ? -Math.abs(c.general_admin_expenses) : null, mode === 'percent', c.revenue) }}
                    </td>
                  </tr>

                  <!-- Penyusutan & Amortisasi (Hanya muncul jika pos terpisah dilaporkan) -->
                  <tr v-if="hasValue('depreciation')" class="sub-row">
                    <td class="indent-2">Penyusutan &amp; Amortisasi</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.depreciation < 0 }">
                      {{ fmtVal(c.depreciation ? -Math.abs(c.depreciation) : null, mode === 'percent', c.revenue) }}
                    </td>
                  </tr>

                  <!-- Beban Usaha Lainnya jika belum di-breakdown ke penjualan/administrasi -->
                  <tr v-if="!hasValue('general_admin_expenses') && !hasValue('selling_expenses') && hasValue(c => c.operating_profit && c.gross_profit ? c.operating_profit - c.gross_profit : null)" class="sub-row">
                    <td class="indent-2">Beban Usaha Lain-Lain</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: (c.operating_profit - c.gross_profit) < 0 }">
                      {{ fmtVal(c.operating_profit && c.gross_profit ? (c.operating_profit - c.gross_profit) : null, mode === 'percent', c.revenue) }}
                    </td>
                  </tr>
                </template>

                <!-- LABA USAHA (EBIT) -->
                <tr v-if="hasValue('operating_profit')" class="row-highlight">
                  <td>{{ isBanking ? 'Laba Operasional' : 'Laba Usaha (EBIT)' }}</td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.operating_profit < 0 }">
                    {{ fmtVal(c.operating_profit, mode === 'percent', c.revenue) }}
                  </td>
                </tr>

                <!-- PENGHASILAN / (BEBAN) NON-OPERASIONAL (EXPANDABLE) -->
                <tr v-if="hasValue(c => c.profit_before_tax && c.operating_profit ? c.profit_before_tax - c.operating_profit : (c.interest_expense || c.interest_income ? true : null))" class="row-parent" @click="toggleSection('non_operating')">
                  <td class="indent-1">
                    <span class="chevron">{{ expandedSections.non_operating ? '▼' : '▶' }}</span>
                    Penghasilan / (Beban) Non-Operasional
                  </td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: (c.profit_before_tax && c.operating_profit ? (c.profit_before_tax - c.operating_profit) : null) < 0 }">
                    {{ fmtVal(c.profit_before_tax && c.operating_profit ? (c.profit_before_tax - c.operating_profit) : null, mode === 'percent', c.revenue) }}
                  </td>
                </tr>
                <template v-if="expandedSections.non_operating">
                  <!-- Pendapatan Keuangan & Bunga (Non-Banking) -->
                  <tr v-if="!isBanking && hasValue('interest_income')" class="sub-row">
                    <td class="indent-2">Pendapatan Keuangan &amp; Bunga</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.interest_income < 0 }">
                      {{ fmtVal(c.interest_income, mode === 'percent', c.revenue) }}
                    </td>
                  </tr>

                  <!-- Beban Keuangan & Bunga (Non-Banking) -->
                  <tr v-if="!isBanking && hasValue('interest_expense')" class="sub-row">
                    <td class="indent-2">Beban Keuangan &amp; Bunga</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period" class="neg">
                      {{ fmtVal(c.interest_expense ? -Math.abs(c.interest_expense) : null, mode === 'percent', c.revenue) }}
                    </td>
                  </tr>

                  <!-- Pos Non-Operasional Lain-Lain Bersih -->
                  <tr v-if="hasValue(c => {
                    const totalNonOp = (c.profit_before_tax && c.operating_profit) ? (c.profit_before_tax - c.operating_profit) : null;
                    const intInc = !isBanking && c.interest_income ? parseFloat(c.interest_income) : 0;
                    const intExp = !isBanking && c.interest_expense ? -Math.abs(parseFloat(c.interest_expense)) : 0;
                    const known = intInc + intExp;
                    if (totalNonOp !== null && (intInc !== 0 || intExp !== 0) && Math.abs(totalNonOp - known) > 1) {
                      return totalNonOp - known;
                    }
                    return (!intInc && !intExp) ? totalNonOp : null;
                  })" class="sub-row">
                    <td class="indent-2">Penghasilan / (Beban) Lain-Lain Bersih</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: ((c.profit_before_tax && c.operating_profit ? (c.profit_before_tax - c.operating_profit) : 0) - ((!isBanking && c.interest_income ? parseFloat(c.interest_income) : 0) - (!isBanking && c.interest_expense ? Math.abs(parseFloat(c.interest_expense)) : 0))) < 0 }">
                      {{ fmtVal((c.profit_before_tax && c.operating_profit ? (c.profit_before_tax - c.operating_profit) : 0) - ((!isBanking && c.interest_income ? parseFloat(c.interest_income) : 0) - (!isBanking && c.interest_expense ? Math.abs(parseFloat(c.interest_expense)) : 0)), mode === 'percent', c.revenue) }}
                    </td>
                  </tr>
                </template>

                <!-- LABA SEBELUM PAJAK -->
                <tr v-if="hasValue('profit_before_tax')" class="row-bold">
                  <td>Jumlah Laba Sebelum Pajak Penghasilan</td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.profit_before_tax < 0 }">
                    {{ fmtVal(c.profit_before_tax, mode === 'percent', c.revenue) }}
                  </td>
                </tr>

                <!-- BEBAN PAJAK PENGHASILAN -->
                <tr v-if="hasValue(c => c.net_profit && c.profit_before_tax ? c.net_profit - c.profit_before_tax : null)">
                  <td class="indent-1">Beban (Pendapatan) Pajak Penghasilan</td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period">
                    {{ fmtVal(c.net_profit && c.profit_before_tax ? (c.net_profit - c.profit_before_tax) : null, mode === 'percent', c.revenue) }}
                  </td>
                </tr>

                <!-- LABA BERSIH -->
                <tr v-if="hasValue('net_profit')" class="row-highlight">
                  <td>Jumlah Laba Bersih Periode Berjalan</td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.net_profit < 0 }">
                    {{ fmtVal(c.net_profit, mode === 'percent', c.revenue) }}
                  </td>
                </tr>

                <!-- LABA BERSIH YANG DIATRIBUSIKAN (EXPANDABLE) -->
                <tr v-if="hasValue(c => c.net_profit_parent ?? c.net_profit)" class="row-bold row-parent" @click="toggleSection('attributable')">
                  <td class="indent-1">
                    <span class="chevron">{{ expandedSections.attributable ? '▼' : '▶' }}</span>
                    Laba Bersih Yang Diatribusikan Kepada:
                  </td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: (c.net_profit_parent || c.net_profit) < 0 }">
                    {{ fmtVal(c.net_profit_parent || c.net_profit, mode === 'percent', c.revenue) }}
                  </td>
                </tr>
                <template v-if="expandedSections.attributable">
                  <tr v-if="hasValue(c => c.net_profit_parent ?? c.net_profit)" class="sub-row">
                    <td class="indent-2">Pemilik Entitas Induk</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: (c.net_profit_parent || c.net_profit) < 0 }">
                      {{ fmtVal(c.net_profit_parent || c.net_profit, mode === 'percent', c.revenue) }}
                    </td>
                  </tr>
                  <tr v-if="hasValue(c => (c.net_profit && c.net_profit_parent && Math.abs(c.net_profit - c.net_profit_parent) > 0.01) ? (c.net_profit - c.net_profit_parent) : null)" class="sub-row">
                    <td class="indent-2">Kepentingan Non-Pengendali</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period">
                      {{ fmtVal(c.net_profit && c.net_profit_parent ? (c.net_profit - c.net_profit_parent) : null, mode === 'percent', c.revenue) }}
                    </td>
                  </tr>
                </template>
              </tbody>

              <!-- BALANCE SHEET / NERACA -->
              <tbody v-else-if="subTab === 'balance'">
                <!-- TOTAL ASET LANCAR (EXPANDABLE) -->
                <tr v-if="hasValue(c => c.current_assets ?? c.curr_assets ?? (c.cash_and_equivalents ? (c.cash_and_equivalents + (c.receivables || 0) + (c.inventory || 0)) : null))" class="row-highlight row-parent" @click="toggleSection('current_assets')">
                  <td>
                    <span class="chevron">{{ expandedSections.current_assets ? '▼' : '▶' }}</span>
                    Total Aset Lancar
                  </td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period">
                    {{ fmtVal(c.current_assets ?? c.curr_assets ?? (c.cash_and_equivalents ? (c.cash_and_equivalents + (c.receivables || 0) + (c.inventory || 0)) : null), mode === 'percent', c.total_assets) }}
                  </td>
                </tr>
                <template v-if="expandedSections.current_assets">
                  <tr v-if="hasValue('cash_and_equivalents')" class="sub-row">
                    <td class="indent-1">Kas &amp; Setara Kas</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period">
                      {{ fmtVal(c.cash_and_equivalents, mode === 'percent', c.total_assets) }}
                    </td>
                  </tr>
                  <tr v-if="hasValue(c => c.receivables ?? c.rec)" class="sub-row">
                    <td class="indent-1">Piutang Usaha</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period">
                      {{ fmtVal(c.receivables ?? c.rec, mode === 'percent', c.total_assets) }}
                    </td>
                  </tr>
                  <tr v-if="hasValue('inventory')" class="sub-row">
                    <td class="indent-1">Persediaan Lancar</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period">
                      {{ fmtVal(c.inventory, mode === 'percent', c.total_assets) }}
                    </td>
                  </tr>
                </template>

                <!-- ASET TIDAK LANCAR (EXPANDABLE) -->
                <tr v-if="hasValue(c => c.non_current_assets ?? c.non_curr_assets ?? (c.total_assets && (c.current_assets ?? c.curr_assets) ? c.total_assets - (c.current_assets ?? c.curr_assets) : null))" class="row-parent" @click="toggleSection('non_current_assets')">
                  <td>
                    <span class="chevron">{{ expandedSections.non_current_assets ? '▼' : '▶' }}</span>
                    Aset Tidak Lancar &amp; Tetap
                  </td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period">
                    {{ fmtVal(c.non_current_assets ?? c.non_curr_assets ?? (c.total_assets && (c.current_assets ?? c.curr_assets) ? c.total_assets - (c.current_assets ?? c.curr_assets) : null), mode === 'percent', c.total_assets) }}
                  </td>
                </tr>
                <template v-if="expandedSections.non_current_assets">
                  <tr v-if="hasValue(c => c.non_current_assets ?? c.non_curr_assets ?? (c.total_assets && (c.current_assets ?? c.curr_assets) ? c.total_assets - (c.current_assets ?? c.curr_assets) : null))" class="sub-row">
                    <td class="indent-1">Aset Tetap &amp; Lain-Lain</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period">
                      {{ fmtVal(c.non_current_assets ?? c.non_curr_assets ?? (c.total_assets && (c.current_assets ?? c.curr_assets) ? c.total_assets - (c.current_assets ?? c.curr_assets) : null), mode === 'percent', c.total_assets) }}
                    </td>
                  </tr>
                </template>

                <!-- TOTAL ASET -->
                <tr v-if="hasValue('total_assets')" class="row-bold row-primary">
                  <td>Total Aset</td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period">
                    {{ fmtVal(c.total_assets, mode === 'percent', c.total_assets) }}
                  </td>
                </tr>

                <!-- LIABILITAS JANGKA PENDEK (EXPANDABLE) -->
                <tr v-if="hasValue(c => c.short_term_liabilities ?? c.short_term_liab ?? (c.total_liabilities && (c.long_term_liabilities ?? c.long_term_liab) ? c.total_liabilities - (c.long_term_liabilities ?? c.long_term_liab) : null))" class="row-parent" @click="toggleSection('current_liab')">
                  <td>
                    <span class="chevron">{{ expandedSections.current_liab ? '▼' : '▶' }}</span>
                    {{ isBanking ? 'Liabilitas Segera & Simpanan' : 'Liabilitas Jangka Pendek' }}
                  </td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period">
                    {{ fmtVal(c.short_term_liabilities ?? c.short_term_liab ?? (c.total_liabilities && (c.long_term_liabilities ?? c.long_term_liab) ? c.total_liabilities - (c.long_term_liabilities ?? c.long_term_liab) : null), mode === 'percent', c.total_assets) }}
                  </td>
                </tr>
                <template v-if="expandedSections.current_liab">
                  <tr v-if="hasValue(c => c.short_term_liabilities ?? c.short_term_liab ?? (c.total_liabilities && (c.long_term_liabilities ?? c.long_term_liab) ? c.total_liabilities - (c.long_term_liabilities ?? c.long_term_liab) : null))" class="sub-row">
                    <td class="indent-1">{{ isBanking ? 'Simpanan Nasabah & Simpanan Bank Lain' : 'Utang Usaha & Beban Akrual' }}</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period">
                      {{ fmtVal(c.short_term_liabilities ?? c.short_term_liab ?? (c.total_liabilities && (c.long_term_liabilities ?? c.long_term_liab) ? c.total_liabilities - (c.long_term_liabilities ?? c.long_term_liab) : null), mode === 'percent', c.total_assets) }}
                    </td>
                  </tr>
                </template>

                <!-- LIABILITAS JANGKA PANJANG (EXPANDABLE) -->
                <tr v-if="hasValue(c => c.long_term_liabilities ?? c.long_term_liab ?? (c.total_liabilities && (c.short_term_liabilities ?? c.short_term_liab) ? c.total_liabilities - (c.short_term_liabilities ?? c.short_term_liab) : null))" class="row-parent" @click="toggleSection('non_current_liab')">
                  <td>
                    <span class="chevron">{{ expandedSections.non_current_liab ? '▼' : '▶' }}</span>
                    {{ isBanking ? 'Pinjaman & Efek yang Diterbitkan' : 'Liabilitas Jangka Panjang' }}
                  </td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period">
                    {{ fmtVal(c.long_term_liabilities ?? c.long_term_liab ?? (c.total_liabilities && (c.short_term_liabilities ?? c.short_term_liab) ? c.total_liabilities - (c.short_term_liabilities ?? c.short_term_liab) : null), mode === 'percent', c.total_assets) }}
                  </td>
                </tr>
                <template v-if="expandedSections.non_current_liab">
                  <tr v-if="hasValue(c => c.long_term_liabilities ?? c.long_term_liab ?? (c.total_liabilities && (c.short_term_liabilities ?? c.short_term_liab) ? c.total_liabilities - (c.short_term_liabilities ?? c.short_term_liab) : null))" class="sub-row">
                    <td class="indent-1">{{ isBanking ? 'Pinjaman Diterima & Surat Berharga Diterbitkan' : 'Utang Bank & Liabilitas Jangka Panjang Lainnya' }}</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period">
                      {{ fmtVal(c.long_term_liabilities ?? c.long_term_liab ?? (c.total_liabilities && (c.short_term_liabilities ?? c.short_term_liab) ? c.total_liabilities - (c.short_term_liabilities ?? c.short_term_liab) : null), mode === 'percent', c.total_assets) }}
                    </td>
                  </tr>
                </template>

                <!-- TOTAL LIABILITAS -->
                <tr v-if="hasValue('total_liabilities')" class="row-highlight">
                  <td>Total Liabilitas</td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period">
                    {{ fmtVal(c.total_liabilities, mode === 'percent', c.total_assets) }}
                  </td>
                </tr>

                <!-- TOTAL EKUITAS (EXPANDABLE) -->
                <tr v-if="hasValue('total_equity')" class="row-bold row-parent" @click="toggleSection('equity_breakdown')">
                  <td>
                    <span class="chevron">{{ expandedSections.equity_breakdown ? '▼' : '▶' }}</span>
                    Total Ekuitas
                  </td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period">
                    {{ fmtVal(c.total_equity, mode === 'percent', c.total_assets) }}
                  </td>
                </tr>
                <template v-if="expandedSections.equity_breakdown">
                  <tr v-if="hasValue(c => c.total_equity_parent ?? c.total_equity)" class="sub-row">
                    <td class="indent-1">Ekuitas Pemilik Induk</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period">
                      {{ fmtVal(c.total_equity_parent ?? c.total_equity, mode === 'percent', c.total_assets) }}
                    </td>
                  </tr>
                </template>

                <!-- TOTAL LIABILITAS & EKUITAS -->
                <tr v-if="hasValue(c => c.total_assets ?? (c.total_liabilities && c.total_equity ? c.total_liabilities + c.total_equity : null))" class="row-bold row-primary">
                  <td>Total Liabilitas &amp; Ekuitas</td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period">
                    {{ fmtVal(c.total_assets ?? ((c.total_liabilities && c.total_equity) ? (c.total_liabilities + c.total_equity) : null), mode === 'percent', c.total_assets) }}
                  </td>
                </tr>
              </tbody>

              <!-- CASH FLOW / ARUS KAS -->
              <tbody v-else>
                <!-- ARUS KAS OPERASI (CFO) (EXPANDABLE) -->
                <tr v-if="hasValue('operating_cash_flow')" class="row-bold row-highlight row-parent" @click="toggleSection('cfo_breakdown')">
                  <td>
                    <span class="chevron">{{ expandedSections.cfo_breakdown ? '▼' : '▶' }}</span>
                    Arus Kas dari Aktivitas Operasi (CFO)
                  </td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.operating_cash_flow < 0 }">
                    {{ fmtVal(c.operating_cash_flow, mode === 'percent', c.operating_cash_flow) }}
                  </td>
                </tr>
                <template v-if="expandedSections.cfo_breakdown">
                  <tr v-if="hasValue('operating_cash_flow')" class="sub-row">
                    <td class="indent-1">Kas Masuk / (Keluar) dari Kegiatan Operasi Bersih</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.operating_cash_flow < 0 }">
                      {{ fmtVal(c.operating_cash_flow, mode === 'percent', c.operating_cash_flow) }}
                    </td>
                  </tr>
                </template>

                <!-- ARUS KAS INVESTASI (CFI) (EXPANDABLE) -->
                <tr v-if="hasValue('investing_cash_flow')" class="row-bold row-highlight row-parent" @click="toggleSection('cfi_breakdown')">
                  <td>
                    <span class="chevron">{{ expandedSections.cfi_breakdown ? '▼' : '▶' }}</span>
                    Arus Kas dari Aktivitas Investasi (CFI)
                  </td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.investing_cash_flow < 0 }">
                    {{ fmtVal(c.investing_cash_flow, mode === 'percent', c.operating_cash_flow) }}
                  </td>
                </tr>
                <template v-if="expandedSections.cfi_breakdown">
                  <tr v-if="hasValue('capex')" class="sub-row">
                    <td class="indent-1">Perolehan Aset Tetap (Capex)</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period" class="neg">
                      {{ fmtVal(c.capex ? (-Math.abs(c.capex)) : null, mode === 'percent', c.operating_cash_flow) }}
                    </td>
                  </tr>
                </template>

                <!-- ARUS KAS PENDANAAN (CFF) (EXPANDABLE) -->
                <tr v-if="hasValue('financing_cash_flow')" class="row-bold row-highlight row-parent" @click="toggleSection('cff_breakdown')">
                  <td>
                    <span class="chevron">{{ expandedSections.cff_breakdown ? '▼' : '▶' }}</span>
                    Arus Kas dari Aktivitas Pendanaan (CFF)
                  </td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.financing_cash_flow < 0 }">
                    {{ fmtVal(c.financing_cash_flow, mode === 'percent', c.operating_cash_flow) }}
                  </td>
                </tr>
                <template v-if="expandedSections.cff_breakdown">
                  <tr v-if="hasValue('financing_cash_flow')" class="sub-row">
                    <td class="indent-1">Aktivitas Pendanaan Bersih</td>
                    <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.financing_cash_flow < 0 }">
                      {{ fmtVal(c.financing_cash_flow, mode === 'percent', c.operating_cash_flow) }}
                    </td>
                  </tr>
                </template>

                <!-- FREE CASH FLOW -->
                <tr v-if="hasValue(c => c.free_cash_flow || (c.operating_cash_flow && c.capex ? c.operating_cash_flow - Math.abs(c.capex) : null))" class="row-bold row-primary">
                  <td>Free Cash Flow (FCF)</td>
                  <td v-for="c in columns" :key="c.id || c.year + c.period" :class="{ neg: c.free_cash_flow < 0 }">
                    {{ fmtVal(c.free_cash_flow || (c.operating_cash_flow && c.capex ? c.operating_cash_flow - Math.abs(c.capex) : null), mode === 'percent', c.operating_cash_flow) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Chart View -->
          <div v-else class="fs-chart-wrapper">
            <IncomeStatementChart v-if="subTab === 'income'" :symbol="currentTicker" />
            <div v-else class="rsk-cw h300">
              <canvas id="fsChartCanvas"></canvas>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.fs-control-card {
  padding: 12px 16px;
  margin-bottom: 14px;
}
.fs-controls {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px;
}
.fs-pills {
  display: inline-flex;
  gap: 3px;
  background: #09100e;
  border: 1px solid #23322d;
  border-radius: 9999px;
  padding: 3px;
}
.fs-pill {
  background: transparent;
  border: none;
  color: var(--text-dim, #8fa09a);
  border-radius: 9999px;
  padding: 5px 14px;
  font-size: 11.5px;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.2s ease;
}
.fs-pill:hover {
  color: #e7efe9;
  background: rgba(53, 208, 111, 0.12);
}
.fs-pill.active {
  background: var(--green, #35d06f);
  color: #001b0b;
  font-weight: 700;
  box-shadow: 0 2px 10px rgba(53, 208, 111, 0.35);
}
.fs-options {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}
.fs-btn-outline {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  background: #09100e;
  border: 1px solid #23322d;
  color: #8fa09a;
  border-radius: 9999px;
  padding: 4px 12px;
  font-size: 11.5px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s ease;
}
.fs-btn-outline:hover {
  color: #35d06f;
  border-color: #35d06f;
  background: rgba(53, 208, 111, 0.08);
}
.fs-btn-icon {
  font-size: 13px;
}
.fs-select {
  background: #09100e;
  border: 1px solid #23322d;
  color: #e8eaed;
  border-radius: 9999px;
  padding: 4px 12px;
  font-size: 11.5px;
  font-weight: 500;
  cursor: pointer;
}
.fs-toggle-grp {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  background: #09100e;
  border: 1px solid #23322d;
  border-radius: 9999px;
  padding: 3px;
}
.fs-btn {
  background: transparent;
  border: none;
  color: #8fa09a;
  padding: 4px 11px;
  font-size: 11.5px;
  font-weight: 600;
  border-radius: 9999px;
  cursor: pointer;
  transition: all 0.2s ease;
}
.fs-btn:hover {
  color: #fff;
  background: rgba(53, 208, 111, 0.12);
}
.fs-btn.active {
  background: var(--green, #35d06f);
  color: #001b0b;
  font-weight: 700;
  box-shadow: 0 2px 8px rgba(53, 208, 111, 0.3);
}
.fs-content-card {
  padding: 16px;
}
@media (min-width: 860px) {
  .card.fs-content-card {
    max-height: clamp(500px, calc(100dvh - 230px), 960px) !important;
  }
}
.fs-loading {
  display: flex;
  align-items: center;
  gap: 10px;
  color: #9aa0a6;
  padding: 30px 0;
  justify-content: center;
}
.fs-spinner {
  width: 18px;
  height: 18px;
  border: 2px solid rgba(0, 200, 120, 0.2);
  border-top-color: #00c878;
  border-radius: 50%;
  animation: spin 0.8s linear infinite;
}
@keyframes spin {
  to { transform: rotate(360deg); }
}

/* Stockbit Table Styling */
.fs-table-wrapper {
  overflow-x: auto;
  width: 100%;
}
.fs-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 12.5px;
  color: #e8eaed;
  font-family: var(--mono, system-ui);
}
.fs-table th, .fs-table td {
  padding: 9px 12px;
  border-bottom: 1px solid rgba(255, 255, 255, 0.05);
  white-space: nowrap;
}
.fs-table th {
  font-size: 11px;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #9aa0a6;
  background: rgba(0, 0, 0, 0.2);
}
.fs-table .col-item {
  text-align: left;
  min-width: 220px;
  max-width: 310px;
  width: 300px;
  white-space: normal;
  word-break: break-word;
  line-height: 1.35;
  position: sticky;
  left: 0;
  background: #0c1311;
  z-index: 1;
}
@media (max-width: 767px) {
  .fs-table .col-item, .fs-table th {
    position: static !important;
    left: auto !important;
    top: auto !important;
    min-width: 160px !important;
    max-width: 210px !important;
    background: transparent !important;
  }
}
.fs-table .col-val {
  text-align: right;
  min-width: 96px;
  white-space: nowrap;
}
.fs-table tbody tr:hover {
  background: rgba(255, 255, 255, 0.03);
}
.fs-table td {
  text-align: right;
}
.fs-table td:first-child {
  text-align: left;
}
.row-bold {
  font-weight: 600;
}
.row-highlight {
  font-weight: 700;
  background: rgba(0, 200, 120, 0.04);
}
.row-primary {
  font-weight: 700;
  color: #00c878;
  border-bottom: 2px solid rgba(0, 200, 120, 0.3) !important;
}
.row-parent {
  font-weight: 600;
  cursor: pointer;
  user-select: none;
  transition: background 0.15s ease;
}
.row-parent:hover td:first-child {
  color: #35d06f;
}
.chevron {
  display: inline-block;
  width: 14px;
  font-size: 9px;
  color: #8fa09a;
  margin-right: 4px;
  transition: transform 0.2s ease;
}
.indent-1 {
  padding-left: 24px !important;
  color: #bdc1c6;
}
.indent-2 {
  padding-left: 38px !important;
  color: #9aa0a6;
}
.sub-row td {
  font-size: 11.5px;
  background: rgba(0, 0, 0, 0.2);
  border-bottom: 1px solid rgba(255, 255, 255, 0.03);
}
.neg {
  color: #ff5252;
}
.h300 {
  height: 320px;
}
</style>
