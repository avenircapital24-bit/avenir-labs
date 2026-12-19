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
.market-strip { --brand:var(--brand-accent); --status-ticker-up:#34D399; --status-ticker-down:#F87171; padding-block:14px 16px; border-bottom:1px solid var(--brand-border); background:var(--brand-paper); color:var(--brand-ink); font-family:var(--font-sans, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif); transition:background-color 180ms ease, color 180ms ease, border-color 180ms ease; }
.market-shell { width:min(100% - 48px,1440px); margin-inline:auto; }
.market-meta { display:flex; align-items:center; justify-content:space-between; gap:24px; margin-bottom:10px; color:var(--brand-muted); font-size:10px; letter-spacing:.04em; }
.market-meta i { width:6px; height:6px; display:inline-block; margin-right:7px; background:var(--brand); }
.market-meta small { font-family:system-ui; font-size:9px; font-weight:700; letter-spacing:.1em; }
.marquee-container { overflow:hidden; white-space:nowrap; background:#0D1913; color:#ECF3EE; mask-image:linear-gradient(90deg, transparent, #000 3%, #000 97%, transparent); }
.marquee-content { width:max-content; display:flex; animation:market-marquee 42s linear infinite; }
.marquee-content:hover { animation-play-state:paused; }
.ticker-item { min-width:168px; display:grid; grid-template-columns:1fr auto; align-items:center; gap:2px 12px; padding:7px 16px; border-left:1px solid #243A2F; font-variant-numeric:tabular-nums; }
.ticker-item strong,.ticker-item>span { font-family:system-ui; font-size:12px; }
.ticker-item>span { font-weight:700; }
.ticker-item small { grid-column:2; font-family:system-ui; font-size:10px; text-align:right; }
.ticker-item .up { color:var(--status-ticker-up); }
.ticker-item .down { color:var(--status-ticker-down); }
@keyframes market-marquee { to { transform:translateX(-50%); } }
@media (max-width:680px) { .market-shell { width:min(100% - 24px,1440px); } .market-meta { font-size:9px; } .market-meta small { display:none; } .ticker-item { min-width:150px; padding-inline:12px; } }
@media (prefers-reduced-motion:reduce) { .marquee-content { width:100%; overflow-x:auto; animation:none; } .marquee-container { mask-image:none; } }
</style>
