<template>
  <div>
    <div class="layout">
      <div>
        <div class="panelHead">
          <h3>Investor Network</h3>
          <div><span class="muted small" id="netMeta"></span> <button type="button" class="btn" id="fitBtn" style="margin-left:8px" @click="handleRecenter">Re-center</button></div>
        </div>
        <div ref="wrapRef" class="networkWrap" style="width:100%; min-height:420px; position:relative;">
          <div class="nethint">Panah menunjuk dari <b>pemilik → yang dimiliki</b>. Hover node untuk lihat % kepemilikan · scroll = zoom · drag area kosong = geser · drag bulatan = pindah · klik = fokus</div>
          <div class="netctrls">
            <div class="netbtn" id="netZoomIn">+</div>
            <div class="netbtn" id="netZoomOut">−</div>
            <div class="netbtn" id="netFit" title="Fit ke tengah">⤢</div>
          </div>
          <div class="netlegend">
            <span class="lg"><span class="dot" style="background:#40e07a"></span>Domestic</span>
            <span class="lg"><span class="dot" style="background:#ff5c67"></span>Foreign</span>
            <span class="lg"><span class="dot" style="background:#9b6cff"></span>Emiten/holdco</span>
            <span class="lg"><span class="dot" style="background:#f6c247"></span>Government</span>
            <span class="lg"><span class="dot" style="background:#8a6d1f;border:1.5px solid #e8b923"></span>Pengendali</span>
          </div>
          <svg class="svgnet" id="networkSvg" style="width:100%; height:100%; min-height:420px; display:block;"></svg>
          <div id="netTip"></div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue';

const wrapRef = ref(null);
let ro = null;
let lastW = 0;
let lastH = 0;

function handleRecenter() {
  if (typeof window !== 'undefined' && window.__NET) {
    window.__NET.k = 1;
    window.__NET.tx = 0;
    window.__NET.ty = 0;
  }
  if (typeof window !== 'undefined' && typeof window.renderNetwork === 'function') {
    window.renderNetwork(true);
  }
}

onMounted(() => {
  const triggerLayout = () => {
    if (typeof window !== 'undefined' && typeof window.renderAll === 'function') {
      window.renderAll();
    } else if (typeof window !== 'undefined' && typeof window.renderNetwork === 'function') {
      window.renderNetwork(true);
    }
  };

  requestAnimationFrame(triggerLayout);
  setTimeout(triggerLayout, 80);
  setTimeout(triggerLayout, 250);
  setTimeout(triggerLayout, 600);

  if (typeof ResizeObserver !== 'undefined' && wrapRef.value) {
    ro = new ResizeObserver((entries) => {
      const cr = entries[0]?.contentRect;
      if (!cr) return;
      const w = Math.round(cr.width);
      const h = Math.round(cr.height);
      if (w < 80 || h < 80) return;
      const net = typeof window !== 'undefined' ? window.__NET : null;
      const prevW = lastW || net?.W || 0;
      const prevH = lastH || net?.H || 0;
      if (net?.needsRelayout || prevW < 80 || prevH < 80 || Math.abs(w - prevW) > 36 || Math.abs(h - prevH) > 36) {
        lastW = w;
        lastH = h;
        if (typeof window.renderNetwork === 'function') {
          window.renderNetwork(true);
        }
      }
    });
    ro.observe(wrapRef.value);
  }
});

onUnmounted(() => {
  if (ro) {
    ro.disconnect();
    ro = null;
  }
});
</script>
