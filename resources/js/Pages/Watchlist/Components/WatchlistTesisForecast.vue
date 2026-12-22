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
});

const hostEl = ref(null);
let mounted = false;

function initEngine() {
  if (props.comingSoon || mounted || !hostEl.value || !props.uni?.days?.length) return;
  mounted = true;
  const picksEngine = createAvenirPicksEngine(props.uni, props.benchmarks || { ihsg: { d: [], c: [] }, lq45: { d: [], c: [] } });
  const tesisEngine = createAvenirTesisEngine(props.uni, picksEngine, hostEl.value);
  tesisEngine.open();
}

onMounted(initEngine);
watch(() => [props.uni, props.comingSoon], initEngine);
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
