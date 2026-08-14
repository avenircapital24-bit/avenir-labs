<script setup>
// Header navigation component for search box and tab buttons
</script>

<template>
  <div class="top">
    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
      <div style="width:320px">
        <select id="emSel" style="width:100%"></select>
      </div>
      <div>
        <div class="hdr-tit" id="emTitle">—</div>
        <div class="hdr-sub" id="emSub">—</div>
      </div>
    </div>
    <div style="text-align:right">
      <div style="font-size:10px;color:var(--muted);letter-spacing:.06em;text-transform:uppercase">Harga Terakhir</div>
      <div class="hdr-px" id="emPx">—</div>
      <div class="hdr-chg" id="emChg">—</div>
    </div>
  </div>

  <div class="tabs view-tabs" id="mainTabs">
    <button class="fk on" data-v="financial">Fundamental <span class="tag">FA</span></button>
    <button class="fk" data-v="risk">Technical &amp; Risk <span class="tag">TA</span></button>
    <button class="fk" data-v="trx">Transaksi <span class="tag">TX</span></button>
    <button class="fk" data-v="pola">Pola <span class="tag">PT</span></button>
    <button class="fk" data-v="algo">Algo <span class="tag">AL</span></button>
    <button class="fk" data-v="quant">Quant <span class="tag">QT</span></button>
    <button class="fk" data-v="flow">Flow <span class="tag">FL</span></button>
    <button class="fk" data-v="profile">Profile <span class="tag">PF</span></button>
  </div>
  
  <div class="nav" style="display:none">
    <span class="nv on" data-v="financial"></span><span class="nv" data-v="risk"></span><span class="nv" data-v="trx"></span><span class="nv" data-v="pola"></span><span class="nv" data-v="algo"></span><span class="nv" data-v="quant"></span><span class="nv" data-v="flow"></span><span class="nv" data-v="profile"></span>
  </div>
</template>
