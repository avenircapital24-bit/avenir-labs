<template>
  <div class="tf-shell">
    <div v-if="comingSoon" class="tf-coming-soon">
      <div class="tf-cs-badge">COMING SOON</div>
      <h2>Tesis &amp; Forecast Teknikal</h2>
      <p>
        Fitur Tesis &amp; Forecast (bias 4 indikator + proyeksi analog 10 sesi) sedang dalam tahap
        verifikasi demo dan akan segera dibuka untuk seluruh pengguna Live.
      </p>
    </div>
    <div v-else ref="hostEl" id="tesisView"></div>
  </div>
</template>

<script setup>
import { ref, watch, onMounted } from 'vue';
import { createAvenirPicksEngine } from '@/Composables/Watchlist/avenirPicksEngine';
import { createAvenirTesisEngine } from '@/Composables/Watchlist/avenirTesisEngine';

const props = defineProps({
  uni: { type: Object, required: true },
  benchmarks: { type: Object, default: () => ({ ihsg: { d: [], c: [] }, lq45: { d: [], c: [] } }) },
  comingSoon: { type: Boolean, default: false },
  selectedDate: { type: String, default: '' },
});

const hostEl = ref(null);
let mounted = false;
let tesisEngine = null;

function initEngine() {
  if (props.comingSoon || mounted || !hostEl.value || !props.uni?.days?.length) return;
  mounted = true;
  const picksEngine = createAvenirPicksEngine(props.uni, props.benchmarks || { ihsg: { d: [], c: [] }, lq45: { d: [], c: [] } });
  tesisEngine = createAvenirTesisEngine(props.uni, picksEngine, hostEl.value);
  if (props.selectedDate) {
    tesisEngine.setDate(props.selectedDate);
  }
  tesisEngine.open();
}

onMounted(initEngine);
watch(() => [props.uni, props.comingSoon], initEngine);
watch(() => props.selectedDate, (newDate) => {
  if (tesisEngine && newDate) {
    tesisEngine.setDate(newDate);
  }
});
</script>

<style scoped>
.tf-shell {
  width: 100%;
  min-height: 360px;
}
.tf-coming-soon {
  max-width: 620px;
  margin: 48px auto;
  padding: 32px 28px;
  border-radius: 10px;
  border: 1px solid #324939;
  background: #15221a;
  color: #eff6ec;
  text-align: center;
}
.tf-cs-badge {
  display: inline-block;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.12em;
  padding: 4px 10px;
  border-radius: 4px;
  border: 1px solid rgba(224, 178, 92, 0.45);
  background: rgba(224, 178, 92, 0.12);
  color: #e0b25c;
  margin-bottom: 12px;
}
.tf-coming-soon h2 {
  margin: 0 0 8px;
  font-size: 20px;
  font-weight: 700;
  color: #ffffff;
}
.tf-coming-soon p {
  margin: 0;
  font-size: 14px;
  line-height: 1.6;
  color: #a3b8a6;
}
</style>

<style>
#tesisView { --green: #7fd39b; display: flex; flex-direction: column; gap: 16px; }

.tf-head{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap;padding-bottom:14px;border-bottom:1px solid #324939}

.tf-kick{font-size:10px;letter-spacing:.1em;color:var(--green);font-weight:700;margin-bottom:6px}

.tf-head h1{font-size:24px;color:#f2f8ef;letter-spacing:-.01em}

.tf-sub{font-size:13px;color:#96ac99;max-width:70ch;margin-top:6px;line-height:1.5}

.tf-ctl{display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap}

.tf-ctl label{display:flex;flex-direction:column;gap:4px;font-size:10px;color:#96ac99}

.tf-ctl select{background:#1d2e23;border:1px solid #324939;color:#f2f8ef;border-radius:4px;padding:8px 10px;font-size:13px}

.tf-btn{background:#1d2e23;border:1px solid #324939;color:#d1e6ce;border-radius:4px;padding:9px 14px;font-size:13px;cursor:pointer}

.tf-btn:hover{border-color:#556f5b;color:#f2f8ef}
.tf-btn.tf-main{background:#506956;border-color:#506956;color:#ffffff}

.tf-note{font-size:12px;color:#96ac99;background:#1d2d23;border:1px solid #314938;border-radius:4px;padding:10px 12px}

.tf-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:12px}

.tf-card{display:flex;flex-direction:column;gap:8px;text-align:left;background:#1c2c22;border:1px solid #2e4535;border-radius:4px;padding:16px;color:inherit;font:inherit;cursor:pointer;transition:border-color .15s,background .15s}

.tf-card:hover{border-color:#445c4a;background:#223629}

.tf-row{display:flex;justify-content:space-between;align-items:center;gap:8px}

.tf-sym{font-size:18px;color:#f2f8ef;letter-spacing:.02em}
.tf-name{font-size:12px;color:#96ac99;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

.tf-px{font-size:15px;color:#f2f8ef;font-weight:700;font-variant-numeric:tabular-nums}

.tf-kv{display:flex;justify-content:space-between;gap:10px;font-size:12px;border-top:1px solid #273d2f;padding-top:7px}
.tf-kv span{color:#96ac99}
.tf-kv b{font-variant-numeric:tabular-nums;color:#f2f8ef;text-align:right}

.tf-more{font-size:12px;color:var(--green);margin-top:2px}

.tf-tag{font-size:11px;font-weight:700;border-radius:4px;padding:3px 9px;border:1px solid currentColor}

.tf-up{color:var(--green)}
.tf-dn{color:var(--red)}
.tf-flat{color:var(--amber)}

.tf-empty{border:1px dashed #374f3e;border-radius:4px;padding:30px;text-align:center;color:#96ac99}

.tf-back{align-self:flex-start;background:none;border:0;color:var(--green);font-size:13px;cursor:pointer;padding:4px 0}

.tf-split{display:grid;grid-template-columns:minmax(0,1.55fr) minmax(280px,1fr);gap:14px;align-items:start}

.tf-chart{background:#1c2c22;border:1px solid #2d4435;border-radius:4px;padding:8px;display:flex;justify-content:center}

.tf-ic{display:block;padding:12px}

.tf-ic{--tfc-ink:var(--ink,#afdeb7);--tfc-muted:var(--muted,#cde3ca);--tfc-grid:var(--line,#455d4b);--tfc-rule:var(--line2,#59735f);--tfc-soft:var(--brand-soft,#395240);--tfc-up:var(--green,#83cd90);--tfc-dn:var(--red,#ee8a78);--tfc-gold:var(--amber,#e0b25c);--tfc-ma20:#a9cfd0;--tfc-ma60:var(--amber,#e0b25c)}

html[data-theme=light] .tf-ic{--tfc-ma20:#2f7f86}

.tf-ic-bar{display:flex;justify-content:space-between;gap:8px 12px;flex-wrap:wrap;align-items:center;margin-bottom:8px}

.tf-ic-lg{display:flex;gap:12px;flex-wrap:wrap;font-size:11.5px;color:var(--tfc-muted)}
.tf-ic-lg span{display:inline-flex;align-items:center;gap:5px}
.tf-ic-lg i{width:14px;height:2px;display:inline-block}
.tf-ic-lg i.dash{height:0;border-top:2px dashed}

.tf-ic-tog{display:flex;gap:6px;flex-wrap:wrap}
.tf-ic-tog button{font:inherit;font-size:12px;min-height:30px;padding:4px 10px;border-radius:4px;border:1px solid var(--tfc-rule);background:transparent;color:var(--tfc-muted);cursor:pointer}
.tf-ic-tog button[aria-pressed=true]{background:var(--tfc-soft);border-color:var(--brand-primary,#afdeb7);color:var(--tfc-ink);font-weight:650}

.tf-ic-rd{display:flex;flex-wrap:wrap;gap:2px 12px;font-size:12px;color:var(--tfc-muted);min-height:20px;margin-bottom:4px}
.tf-ic-rd b{color:var(--tfc-ink);font-weight:650}

.tf-ic-svg{width:100%;touch-action:pan-y}
.tf-ic-svg svg{display:block}

.tf-chart canvas{display:block;height:auto}

.tf-side{display:flex;flex-direction:column;gap:12px}

.tf-box{background:#1c2c22;border:1px solid #2e4535;border-radius:4px;padding:16px 18px;display:flex;flex-direction:column;gap:10px}

.tf-box h3{font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#96ac99}

.tf-box p{font-size:14px;line-height:1.65;color:#ddecda}

.tf-dl{display:flex;flex-direction:column}
.tf-dl>div{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px solid #263c2e}
.tf-dl>div:last-child{border-bottom:0}

.tf-dl dt{font-size:12.5px;color:#96ac99}
.tf-dl dd{font-size:13px;font-weight:700;color:#f2f8ef;text-align:right;font-variant-numeric:tabular-nums}
.tf-dl dd small{font-weight:400;color:#96ac99;margin-left:4px}

.tf-cols{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.tf-wide{grid-column:1/-1}

.tf-ul{list-style:none;display:flex;flex-direction:column;gap:7px;font-size:13px;line-height:1.5}

.tf-ul li{padding-left:16px;position:relative}
.tf-ul li:before{content:"";position:absolute;left:2px;top:.6em;width:6px;height:6px;border-radius:50%}

.tf-pro li:before{background:var(--green)}
.tf-con li:before{background:var(--red)}

.tf-muted{color:#96ac99!important;font-size:12.5px!important}

.tf-tw{overflow-x:auto}
.tf-t{width:100%;border-collapse:collapse;font-size:13px;font-variant-numeric:tabular-nums}

.tf-t th{font-size:10px;text-align:left;color:#96ac99;font-weight:500;padding:8px 12px;border-bottom:1px solid #324939;text-transform:uppercase;letter-spacing:.05em}

.tf-t td{padding:9px 12px;border-bottom:1px solid #263c2e}
.tf-t th:last-child,.tf-t td:last-child{text-align:right}

.tf-src,.tf-box p.tf-src{font-size:11px;color:#748d79;line-height:1.5}

.tf-calib{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}

.tf-calib>div{background:#1c2c22;border:1px solid #2e4535;border-radius:4px;padding:12px 14px;display:flex;flex-direction:column;gap:3px}

.tf-calib span{font-size:11px;color:#96ac99}
.tf-calib b{font-size:22px;color:#f2f8ef}
.tf-calib small{font-size:10px;color:#748d79}
.tf-split{grid-template-columns:1fr}
.tf-calib{grid-template-columns:repeat(2,1fr)}
.tf-cols{grid-template-columns:1fr}
.tf-head h1{font-size:20px}
.tf-ctl{width:100%}
.tf-ctl label,.tf-ctl .tf-btn{flex:1}


.tf-narr-head{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}

.tf-narr-ctl{display:flex;gap:8px;align-items:center;flex-wrap:wrap}

.tf-seg{display:inline-flex;background:#19281e;border:1px solid #2e4535;border-radius:4px;padding:3px;gap:2px}

.tf-seg button{background:transparent;border:0;color:#96ac99;font-size:12px;padding:5px 12px;border-radius:4px;cursor:pointer}

.tf-seg button[aria-pressed="true"]{background:#506956;color:#ffffff}

.tf-btn.tf-sm{padding:6px 12px;font-size:12px}

.tf-h4{font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:#96ac99;margin-top:4px}

.tf-narr-note{font-size:11px!important;color:#748d79!important;line-height:1.5!important}

.tf-live{white-space:pre-wrap;font-size:14px;line-height:1.65;color:#ddecda}

.tf-think{font-size:12px;color:var(--green)}

/* Judul modul lain disamakan */
.bt-head h1,.tf-head h1,.ai h1,.ap h1,.at-head h1{font-weight:760;letter-spacing:-.035em;color:var(--brand-ink)}

.bt-kick,.tf-kick{color:var(--brand-primary)}

.bt-btn,.tf-btn{border-radius:4px}

.bt-box,.bt-card,.bt-rules>div,.tf-box,.tf-card,.tf-calib>div{background:var(--brand-surface);border-color:var(--brand-border);border-radius:4px}
html[data-theme=light] .tf-head{border-bottom:1px solid #dbe4d8}
html[data-theme=light] .tf-head h1{color:#497533}
html[data-theme=light] .tf-sub{color:#697a6c}
html[data-theme=light] .tf-ctl label{color:#697a6c}
html[data-theme=light] .tf-ctl select{background:#ffffff;border:1px solid #dbe4d8;color:#497533}
html[data-theme=light] .tf-btn{background:#ffffff;border:1px solid #dbe4d8;color:#406f39}
html[data-theme=light] .tf-btn:hover{border-color:#b1c0b2;color:#497533}
html[data-theme=light] .tf-btn.tf-main{background:#bbc8ba;border-color:#bbc8ba;color:#111c14}
html[data-theme=light] .tf-note{color:#697a6c;background:#fefefe;border:1px solid #dbe4d8}
html[data-theme=light] .tf-card{background:#fdfdfc;border:1px solid #dee7db}
html[data-theme=light] .tf-card:hover{border-color:#ced9cb;background:#f2f6f0}
html[data-theme=light] .tf-sym{color:#497533}
html[data-theme=light] .tf-name{color:#697a6c}
html[data-theme=light] .tf-px{color:#497533}
html[data-theme=light] .tf-kv{border-top:1px solid #e4ece1}
html[data-theme=light] .tf-kv span{color:#697a6c}
html[data-theme=light] .tf-kv b{color:#497533}
html[data-theme=light] .tf-empty{border:1px dashed #d7e1d4;color:#697a6c}
html[data-theme=light] .tf-chart{background:#fdfdfc;border:1px solid #dfe7dc}
html[data-theme=light] .tf-ic{--tfc-ink:var(--ink,#31773d);--tfc-muted:var(--muted,#406e3a);--tfc-grid:var(--line,#cdd9cb);--tfc-rule:var(--line2,#abbaac);--tfc-soft:var(--brand-soft,#d5dfd2);--tfc-up:var(--green,#30783d);--tfc-dn:var(--red,#bf412c);--tfc-gold:var(--amber,#9a6400);--tfc-ma20:#556759;--tfc-ma60:var(--amber,#9a6400)}
html[data-theme=light][data-theme=light] .tf-ic{--tfc-ma20:#38969f}
html[data-theme=light] .tf-ic-tog button[aria-pressed=true]{border-color:var(--brand-primary,#31773d)}
html[data-theme=light] .tf-box{background:#fdfdfc;border:1px solid #dee7db}
html[data-theme=light] .tf-box h3{color:#697a6c}
html[data-theme=light] .tf-box p{color:#426f39}
html[data-theme=light] .tf-dl>div{border-bottom:1px solid #e5ede2}
html[data-theme=light] .tf-dl dt{color:#697a6c}
html[data-theme=light] .tf-dl dd{color:#497533}
html[data-theme=light] .tf-dl dd small{color:#697a6c}
html[data-theme=light] .tf-muted{color:#697a6c!important}
html[data-theme=light] .tf-t th{color:#697a6c;border-bottom:1px solid #dbe4d8}
html[data-theme=light] .tf-t td{border-bottom:1px solid #e5ede2}
html[data-theme=light] .tf-src,html[data-theme=light] .tf-box p.tf-src{color:#8a9b8d}
html[data-theme=light] .tf-calib>div{background:#fdfdfc;border:1px solid #dee7db}
html[data-theme=light] .tf-calib span{color:#697a6c}
html[data-theme=light] .tf-calib b{color:#497533}
html[data-theme=light] .tf-calib small{color:#8a9b8d}
html[data-theme=light] .tf-seg{background:#f9faf6;border:1px solid #dee7db}
html[data-theme=light] .tf-seg button{color:#697a6c}
html[data-theme=light] .tf-seg button[aria-pressed="true"]{background:#bbc8ba;color:#111c14}
html[data-theme=light] .tf-h4{color:#697a6c}
html[data-theme=light] .tf-narr-note{color:#8a9b8d!important}
html[data-theme=light] .tf-live{color:#426f39}
html[data-theme=light] .bt-head h1,html[data-theme=light] .tf-head h1,html[data-theme=light] .ai h1,html[data-theme=light] .ap h1,html[data-theme=light] .at-head h1{color:var(--brand-ink)}
html[data-theme=light] .bt-kick,html[data-theme=light] .tf-kick{color:var(--brand-primary)}
html[data-theme=light] .bt-box,html[data-theme=light] .bt-card,html[data-theme=light] .bt-rules>div,html[data-theme=light] .tf-box,html[data-theme=light] .tf-card,html[data-theme=light] .tf-calib>div{background:var(--brand-surface);border-color:var(--brand-border)}

/* produksi: sembunyikan catatan internal */
.dkWarn,.konsnote,.ai-how,.ai-data-note,#tfNarrNote,.tf-src,.at-chart-footer,.at-benchmark-source,.at-rules-strip,#apMethod,.apx-hint,#apTableFoot,#aiAssist.off{display:none!important}

/* Penyelarasan UI/UX dengan card Watchlist & Avenir Picks + Icon Ticker */
.tf-card,.tf-box,.tf-chart,.tf-calib,.tf-note,.tf-empty{background:#141f18;border-color:#26392c;border-radius:8px}
.tf-card{transition:border-color .16s ease,background .16s ease,transform .16s ease}
.tf-card:hover{border-color:#3f5e48;background:#19281f;transform:translateY(-1px)}
.tf-ctl select,.tf-btn{border-radius:6px}
.tf-sym-wrap{display:inline-flex;align-items:center;gap:8px;min-width:0}
.tf-head-main{display:flex;align-items:flex-start;gap:12px}
.tf-head-main .tf-logo-wrap{width:34px;height:34px;margin-top:2px}
.tf-head-main .tf-logo-img,.tf-head-main .tf-logo-fallback{width:34px;height:34px;border-radius:8px;font-size:13px}
.tf-logo-wrap{width:24px;height:24px;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center}
.tf-logo-img{width:24px;height:24px;border-radius:6px;object-fit:contain;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.06)}
.tf-logo-fallback{width:24px;height:24px;border-radius:6px;background:rgba(16,185,129,.18);color:#34d399;font-weight:700;font-size:10px;display:inline-flex;align-items:center;justify-content:center;text-transform:uppercase}
</style>
