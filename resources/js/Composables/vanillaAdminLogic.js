// Tab: Admin Panel & Excel Parsing Logic

export function createAdminModule(ctx) {
  const { monthlyData, monthlyIsSeed, saveMonthly, renderAll, entities, overrides, saveOverrides } = ctx;

  let admSelected = null;
  let admSearch = '';

  function renderAdmin() {
    const host = document.getElementById('adminBody');
    if (!host) return;

    const list = Object.values(entities).filter(e => e.kind === 'issuer');
    const q = admSearch.trim().toUpperCase();
    const filtered = list.filter(e => (e.ticker && e.ticker.includes(q)) || (e.label && e.label.toUpperCase().includes(q)));

    const overrideCount = Object.keys(overrides).length;
    const cards = filtered.slice(0, 15).map(e => {
      const ov = overrides[e.key] || {};
      const hasOv = Object.keys(ov).length > 0;
      return `<div class="adminCard ${hasOv ? 'hasOverride' : ''}">
        <div class="adminCardHead">
          <h4>${e.ticker || e.label}</h4>
          ${hasOv ? '<span class="tag good">Manual override aktif</span>' : '<span class="tag muted">Default KSEI</span>'}
        </div>
        <div class="adminCardBody">
          <div class="muted small">${e.label}</div>
          ${ov.ubo ? `<div class="small" style="margin-top:4px">UBO: <b>${ov.ubo}</b> (${ov.uboPct || 0}%)</div>` : ''}
          <div class="adminBtnRow" style="margin-top:8px">
            <button class="miniBtn" onclick="admEdit('${e.key}')">Edit Override</button>
            ${hasOv ? `<button class="miniBtn danger" onclick="admDelete('${e.key}')">Hapus Override</button>` : ''}
          </div>
        </div>
      </div>`;
    }).join('');

    host.innerHTML = `<div class="readCard intel">
      <h4>Panel Admin & Input Manual Data Ownership</h4>
      <p>Total emiten: <b>${list.length}</b> · Manual override aktif: <b>${overrideCount}</b>. Unggah data KSEI bulanan atau lakukan override manual UBO & grup emiten di bawah ini.</p>
    </div>
    <div class="filterBar" style="margin-top:14px">
      <input id="admSearch" placeholder="Cari emiten di admin..." value="${admSearch.replace(/"/g, '&quot;')}"/>
    </div>
    <div class="adminGrid" style="margin-top:14px;display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px">
      ${cards || '<p class="muted">Tidak ada emiten cocok.</p>'}
    </div>`;

    const si = document.getElementById('admSearch');
    if (si) si.oninput = e => { admSearch = e.target.value; renderAdmin(); };
  }

  // Safe file upload handler that preserves existing datasets
  function handleMonthlyUploadParsed(parsed) {
    if (!parsed || !parsed.kind || !parsed.date || !parsed.issuers) return false;
    
    // PRESERVE EXISTING DATASETS IF SEED
    if (monthlyIsSeed) {
      if (!monthlyData.satu) monthlyData.satu = [];
      if (!monthlyData.klas) monthlyData.klas = [];
      if (!monthlyData.tipe) monthlyData.tipe = [];
    }

    monthlyData[parsed.kind] = (monthlyData[parsed.kind] || []).filter(s => s.date !== parsed.date);
    monthlyData[parsed.kind].push({ date: parsed.date, issuers: parsed.issuers, uploadedAt: new Date().toISOString() });
    saveMonthly();
    renderAll();
    return true;
  }

  return { renderAdmin, handleMonthlyUploadParsed };
}
