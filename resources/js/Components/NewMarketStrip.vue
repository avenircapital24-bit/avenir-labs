<script setup>
import { onMounted, onUnmounted, ref } from 'vue';

const defaultTickers = [
  'BBCA', 'BBRI', 'BMRI', 'AMMN', 'BREN', 'TLKM', 'ASII', 'UNTR', 'TPIA', 'INDF',
].map(symbol => ({ symbol, price: 'Loading...', change: '...', isUp: true }));

const marketTickers = ref(defaultTickers);
const updatedAt = ref(new Date());
let pollInterval = null;

const loadTickers = async () => {
  try {
    const response = await fetch('/api/market-tickers');
    if (!response.ok) throw new Error(`Market ticker request failed: ${response.status}`);
    const data = await response.json();
    if (Array.isArray(data) && data.length) {
      marketTickers.value = data;
      updatedAt.value = new Date();
    }
  } catch {
    marketTickers.value = marketTickers.value.map(ticker => ({
      ...ticker,
      price: ticker.price === 'Loading...' ? 'N/A' : ticker.price,
      change: ticker.change === '...' ? '0.00%' : ticker.change,
    }));
  }
};

onMounted(() => {
  loadTickers();
  pollInterval = window.setInterval(loadTickers, 60000);
});

onUnmounted(() => {
  if (pollInterval) window.clearInterval(pollInterval);
});
</script>

<template>
  <section class="market-strip" aria-label="Data pasar terbaru">
    <div class="market-shell market-meta">
      <span><i aria-hidden="true"></i> Diperbarui {{ updatedAt.toLocaleString('id-ID', { day:'2-digit', month:'short', hour:'2-digit', minute:'2-digit' }) }} WIB</span>
      <small>AVENIR EOD DATABASE</small>
    </div>
    <div class="market-shell marquee-container">
      <div class="marquee-content">
        <template v-for="loop in 2" :key="loop">
          <article v-for="ticker in marketTickers" :key="`${ticker.symbol}-${loop}`" class="ticker-item">
            <strong>{{ ticker.symbol }}</strong>
            <span>{{ ticker.price }}</span>
            <small :class="ticker.isUp ? 'up' : 'down'">{{ ticker.change }}</small>
          </article>
        </template>
      </div>
    </div>
  </section>
</template>

<style scoped>
.market-strip { --emerald:#008f5a; --ink:#111713; --paper:#fff; padding-block:14px 18px; border-bottom:1px solid var(--ink); background:var(--ink); color:var(--paper); font-family:'Roboto',Arial,sans-serif; }
.market-shell { width:min(100% - 48px,1440px); margin-inline:auto; }
.market-meta { display:flex; justify-content:space-between; gap:24px; margin-bottom:12px; color:#b8c1bb; font-size:11px; letter-spacing:.04em; }
.market-meta i { width:7px; height:7px; display:inline-block; margin-right:7px; background:var(--emerald); }
.market-meta small { font-size:10px; font-weight:800; letter-spacing:.1em; }
.marquee-container { overflow:hidden; white-space:nowrap; }
.marquee-content { width:max-content; display:flex; animation:market-marquee 38s linear infinite; }
.marquee-content:hover { animation-play-state:paused; }
.ticker-item { min-width:176px; display:grid; grid-template-columns:1fr auto; gap:2px 12px; padding:8px 18px; border-left:1px solid #455048; font-variant-numeric:tabular-nums; }
.ticker-item strong,.ticker-item>span { font-size:13px; }
.ticker-item>span { font-weight:700; }
.ticker-item small { grid-column:1 / -1; font-size:11px; }
.ticker-item .up { color:#43c68a; }
.ticker-item .down { color:#ef7777; }
@keyframes market-marquee { to { transform:translateX(-50%); } }
@media (max-width:680px) { .market-shell { width:min(100% - 24px,1440px); } .market-meta { font-size:10px; } .market-meta small { display:none; } }
@media (prefers-reduced-motion:reduce) { .marquee-content { width:100%; overflow-x:auto; animation:none; } }
</style>
