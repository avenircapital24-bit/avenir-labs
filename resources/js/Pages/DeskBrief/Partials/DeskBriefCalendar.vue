<template>
  <div class="card w-full">
    <div class="chd">
      <div class="chd-left"><div class="t"><b>8.</b>CATALYST CALENDAR</div></div>
      <div class="chd-scroll-arrows">
        <button type="button" @click="scrollCalendar(-1)" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
        <button type="button" @click="scrollCalendar(1)" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
      </div>
    </div>
    <div class="caltabs">
      <span class="caltab" :class="{ on: activeTab === 'upcoming' }" @click="activeTab = 'upcoming'">Upcoming</span>
      <span class="caltab" :class="{ on: activeTab === 'past' }" @click="activeTab = 'past'">Past Events</span>
    </div>
    <div ref="calWrapRef" class="cal2-wrap table-scroll-wrapper">
      <table class="cal2">
        <thead><tr><th>Date</th><th>Event</th><th>Imp</th></tr></thead>
        <tbody>
          <tr v-for="(c, idx) in filteredCatalysts" :key="idx">
            <td class="dt">{{ c.date }}</td>
            <td class="ev" v-html="c.event"></td>
            <td><span :class="'lvl-' + (c.impact === 'High' ? 'high' : (c.impact === 'Medium' ? 'med' : 'low'))" style="font-weight:700;font-size:9px">● {{ c.impact }}</span></td>
          </tr>
        </tbody>
      </table>
    </div>
    <div class="viewall" @click="showModal = true" style="cursor:pointer">View Full Calendar →</div>
    
    <!-- Modal -->
    <Teleport to="body">
      <div v-if="showModal" class="calmodal show" @click.self="showModal = false">
        <div class="calmodal-box">
          <div class="calmodal-hd">
            <span class="t">Catalyst Calendar</span>
            <button class="nav-btn" @click="prevMonth">‹</button>
            <span class="mo">{{ monthYearLabel }}</span>
            <button class="nav-btn" @click="nextMonth">›</button>
            <button class="x" @click="showModal = false">✕</button>
          </div>
          <div class="calmodal-body" @click="closeBubble" ref="modalBody">
            <div class="calgrid">
              <div class="dow">Sun</div><div class="dow">Mon</div><div class="dow">Tue</div><div class="dow">Wed</div><div class="dow">Thu</div><div class="dow">Fri</div><div class="dow">Sat</div>
              
              <div v-for="empty in emptyDaysStart" :key="'e1'+empty" class="calcell empty"></div>
              
              <div v-for="d in daysInMonth" :key="'d'+d" class="calcell" :class="{'has-ev': getEventsForDay(d).length > 0, 'selected': selectedDay === d, 'today': isToday(d)}" @click.stop="openBubble($event, d)">
                <div class="dnum">{{ d }}</div>
                <div class="caldots" v-if="getEventsForDay(d).length > 0">
                  <div v-for="(ev, i) in getEventsForDay(d).slice(0, 5)" :key="i" class="caldot" :class="ev.impact.toLowerCase() === 'high' ? 'high' : (ev.impact.toLowerCase() === 'medium' ? 'med' : 'low')"></div>
                  <div v-if="getEventsForDay(d).length > 5" style="font-size:8px;color:var(--muted);margin-left:2px">+</div>
                </div>
              </div>
              
              <div v-for="empty in emptyDaysEnd" :key="'e2'+empty" class="calcell empty"></div>
            </div>
            <div class="calmodal-legend">
              <span><i style="background:var(--red)"></i> High impact</span>
              <span><i style="background:var(--amber)"></i> Medium</span>
              <span><i style="background:var(--green)"></i> Low</span>
            </div>
          </div>
        </div>
      </div>
      
      <!-- Bubble -->
      <div v-if="bubbleVisible" class="calbubble show" :style="bubbleStyle" @click.stop>
        <div class="bdate">{{ bubbleDateStr }}</div>
        <div v-for="(ev, i) in bubbleEvents" :key="i" class="brow">
          <div class="btop">
            <span class="bname">{{ ev.event }}</span>
            <span class="bimp" :class="ev.impact.toLowerCase() === 'high' ? 'high' : (ev.impact.toLowerCase() === 'medium' ? 'med' : 'low')">{{ ev.impact }}</span>
          </div>
          <div class="bnote" v-if="ev.note">{{ ev.note }}</div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue';

const props = defineProps({
  catalysts: { type: Array, default: () => [] }
});

const activeTab = ref('upcoming');
const showModal = ref(false);
const calWrapRef = ref(null);

function scrollCalendar(dir) {
  const el = calWrapRef.value;
  if (!el) return;
  el.scrollBy({ left: dir * 240, behavior: 'smooth' });
}

const defaultCatalysts = [
  { date: '27 Jun', event: 'US Durable Goods Orders', impact: 'Medium', region: 'US', isPast: false },
  { date: '30 Jun', event: 'Indonesia Inflation Jun', impact: 'High', region: 'ID', isPast: false },
  { date: '1 Jul',  event: 'China Caixin Manufacturing PMI', impact: 'Medium', region: 'CN', isPast: false },
  { date: '3 Jul',  event: 'Indonesia FX Reserves Jun', impact: 'Low', region: 'ID', isPast: false },
  { date: '8 Jul',  event: 'BI Board of Governors Meeting', impact: 'High', region: 'ID', isPast: false },
  { date: '23 Mei', event: 'Indonesia GDP 1Q25 (Final)', impact: 'High', region: 'ID', isPast: true },
  { date: '27 Mei', event: 'US Durable Goods Orders Apr', impact: 'Medium', region: 'US', isPast: true },
  { date: '28 Mei', event: 'FOMC Minutes (Mei)', impact: 'Medium', region: 'US', isPast: true },
];

const activeCatalysts = computed(() => {
  return props.catalysts && props.catalysts.length > 0 ? props.catalysts : defaultCatalysts;
});

const filteredCatalysts = computed(() => {
  return activeCatalysts.value.filter(c => {
    const isPast = c.isPast !== undefined ? c.isPast : (c.is_past !== undefined ? !!c.is_past : false);
    return activeTab.value === 'upcoming' ? !isPast : isPast;
  }).slice(0, 8);
});

// Modal Logic
const currentDate = new Date();
const viewMonth = ref(currentDate.getMonth());
const viewYear = ref(currentDate.getFullYear());

const monthYearLabel = computed(() => {
  const d = new Date(viewYear.value, viewMonth.value, 1);
  return d.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });
});

const daysInMonth = computed(() => new Date(viewYear.value, viewMonth.value + 1, 0).getDate());
const emptyDaysStart = computed(() => new Date(viewYear.value, viewMonth.value, 1).getDay());
const emptyDaysEnd = computed(() => {
  const total = emptyDaysStart.value + daysInMonth.value;
  return total % 7 === 0 ? 0 : 7 - (total % 7);
});

const isToday = (d) => {
  const today = new Date();
  return today.getDate() === d && today.getMonth() === viewMonth.value && today.getFullYear() === viewYear.value;
};

// API proxy ready structure - mapped from events
const allEvents = computed(() => {
  return activeCatalysts.value.map(c => {
    let parsedDate = null;
    const dStr = c.raw_date || c.date;
    if (dStr) {
      if (typeof dStr === 'string' && dStr.match(/^\d{4}-\d{2}-\d{2}/)) {
        const parts = dStr.split('T')[0].split('-');
        parsedDate = new Date(parseInt(parts[0]), parseInt(parts[1]) - 1, parseInt(parts[2]));
      } else {
        try {
          if (dStr.length <= 6) {
            parsedDate = new Date(`${dStr} ${viewYear.value}`);
          } else {
            parsedDate = new Date(dStr);
          }
        } catch(e) {}
      }
    }
    
    return { ...c, parsedObj: parsedDate };
  });
});

const getEventsForDay = (d) => {
  return allEvents.value.filter(ev => {
    if (!ev.parsedObj || isNaN(ev.parsedObj)) return false;
    return ev.parsedObj.getDate() === d && ev.parsedObj.getMonth() === viewMonth.value && ev.parsedObj.getFullYear() === viewYear.value;
  });
};

const prevMonth = () => {
  viewMonth.value--;
  if(viewMonth.value < 0) { viewMonth.value = 11; viewYear.value--; }
  closeBubble();
};
const nextMonth = () => {
  viewMonth.value++;
  if(viewMonth.value > 11) { viewMonth.value = 0; viewYear.value++; }
  closeBubble();
};

// Bubble
const bubbleVisible = ref(false);
const bubbleEvents = ref([]);
const bubbleDateStr = ref('');
const bubbleStyle = ref({});
const selectedDay = ref(null);

const openBubble = (e, d) => {
  const evs = getEventsForDay(d);
  if(!evs.length) return;
  
  selectedDay.value = d;
  bubbleEvents.value = evs;
  bubbleDateStr.value = new Date(viewYear.value, viewMonth.value, d).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long' });
  
  const rect = e.currentTarget.getBoundingClientRect();
  let left = rect.left + window.scrollX + rect.width / 2 - 125;
  let top = rect.top + window.scrollY + rect.height + 8;
  
  if (left < 10) left = 10;
  if (left + 250 > window.innerWidth - 10) left = window.innerWidth - 260;
  
  bubbleStyle.value = {
    left: left + 'px',
    top: top + 'px'
  };
  bubbleVisible.value = true;
};

const closeBubble = () => {
  bubbleVisible.value = false;
  selectedDay.value = null;
};
</script>

<style scoped>
.chd{display:flex;align-items:center;justify-content:space-between;margin-bottom:14px}
.chd .t{font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:var(--ink2);font-weight:700}
.chd .t b{color:var(--muted);font-weight:700;margin-right:5px}
.chd .meta{font-size:10.5px;color:var(--muted);display:flex;align-items:center;gap:6px}
.caltabs{display:flex;gap:16px;border-bottom:1px solid var(--line);margin-bottom:6px}
.caltab{font-size:11.5px;font-weight:600;color:var(--muted);padding-bottom:8px;cursor:pointer}
.caltab.on{color:var(--green);border-bottom:2px solid var(--green)}
.cal2{width:100%;border-collapse:collapse;font-size:12px}
.cal2 th{text-align:left;font-size:10px;color:var(--muted);text-transform:uppercase;letter-spacing:.06em;font-weight:600;padding:6px 5px}
.cal2 th:last-child,.cal2 td:last-child{text-align:right}
.cal2 td{padding:8px 5px;border-top:1px solid var(--line);color:var(--ink2)}
.cal2 .dt{color:var(--muted);white-space:nowrap;font-size:10.5px}
.cal2 .ev{color:var(--ink);font-weight:500}
.viewall{font-size:11.5px;color:var(--green);font-weight:600;margin-top:11px}

</style>

<style>
/* ===== calendar modal (grid bulanan) - unscoped for Teleport ===== */
.calmodal, .calbubble {
  --bg:#070E0B; --bg2:#0B1310; --card:#0E1714; --card2:#13201B; --inset:#0B1310;
  --line:#1D2E26; --line2:#24382D; --line3:#2C4435;
  --ink:#E6EFE9; --ink2:#A3BBAE; --muted:#8DA79A; --faint:#5A7268;
  --green:#35D68F; --green2:#2BBF7E; --greend:#1F9E68; --greensoft:rgba(53,214,143,.12);
  --red:#F2596E; --redsoft:rgba(242,89,110,.12); --reddim:#A32F43;
  --amber:#E9B44C; --gold:#C9A227; --blue:#4EA8C9;
  --surface-control:#13201B; --surface-selected:#192A23; --modal-surface-hover:#111B17;
  --modal-overlay:rgba(0,0,0,.72); --modal-shadow:rgba(0,0,0,.6); --bubble-shadow:rgba(0,0,0,.65);
  --sans:'Inter','Segoe UI',system-ui,-apple-system,'Helvetica Neue',Arial,sans-serif;
  --mono:var(--sans);
}

html[data-theme='light'] .calmodal,
html[data-theme='light'] .calbubble {
  --bg:#F5F7F5; --bg2:#FFFFFF; --card:#FFFFFF; --card2:#F8FAF8; --inset:#F0F4F0;
  --line:#E1E7E1; --line2:#D3DDD4; --line3:#B7C6B9;
  --ink:#17211A; --ink2:#36433A; --muted:#536157; --faint:#647168;
  --green:#16723A; --green2:#176333; --greend:#14532D; --greensoft:rgba(22,114,58,.10);
  --red:#B83A2B; --redsoft:rgba(184,58,43,.10); --reddim:#8F3025;
  --amber:#875400; --gold:#805D00; --blue:#1769AA;
  --surface-control:#F1F4F1; --surface-selected:#E5ECE6; --modal-surface-hover:#F4F7F4;
  --modal-overlay:rgba(23,33,26,.42); --modal-shadow:rgba(23,33,26,.18); --bubble-shadow:rgba(23,33,26,.2);
}

.calmodal{position:fixed;inset:0;z-index:300;display:none;align-items:center;justify-content:center;background:var(--modal-overlay);backdrop-filter:blur(3px)}
.calmodal.show{display:flex}
.calmodal-box{background:var(--card);border:1px solid var(--line2);border-radius:14px;width:min(920px,94vw);max-height:90vh;overflow:hidden;display:flex;flex-direction:column;box-shadow:0 24px 70px var(--modal-shadow)}
.calmodal-hd{display:flex;align-items:center;gap:14px;padding:16px 20px;border-bottom:1px solid var(--line)}
.calmodal-hd .t{font-size:14px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:var(--ink)}
.calmodal-hd .mo{font-size:13px;color:var(--ink2);font-weight:600;font-family:var(--mono)}
.calmodal-hd .nav-btn{background:var(--surface-control);border:1px solid var(--line2);color:var(--ink2);border-radius:7px;width:30px;height:30px;cursor:pointer;font-size:15px;display:flex;align-items:center;justify-content:center}
.calmodal-hd .nav-btn:hover{background:var(--surface-selected);color:var(--green)}
.calmodal-hd .x{margin-left:auto;background:var(--surface-control);border:1px solid var(--line2);color:var(--muted);border-radius:7px;width:30px;height:30px;cursor:pointer;font-size:16px;display:flex;align-items:center;justify-content:center}
.calmodal-hd .x:hover{color:var(--red);border-color:var(--reddim)}
.calmodal-body{padding:16px 20px 20px;overflow-y:auto}
.calgrid{display:grid;grid-template-columns:repeat(7,1fr);gap:5px}
.calgrid .dow{font-size:9px;text-transform:uppercase;letter-spacing:.08em;color:var(--muted);font-weight:700;text-align:center;padding:4px 0 8px}
.calcell{min-height:64px;background:var(--inset);border:1px solid var(--line);border-radius:7px;padding:5px 6px;display:flex;flex-direction:column;gap:4px;position:relative;box-sizing:border-box}
.calcell.empty{background:transparent;border:none}
.calcell.has-ev{cursor:pointer}
.calcell.has-ev:hover{border-color:var(--line3);background:var(--modal-surface-hover)}
.calcell.today{border-color:var(--green2);box-shadow:inset 0 0 0 1px var(--green2)}
.calcell .dnum{font-size:10px;font-weight:700;color:var(--ink2);font-family:var(--mono)}
.calcell.today .dnum{color:var(--green)}
.caldots{display:flex;flex-wrap:wrap;gap:3px;margin-top:1px}
.caldot{width:7px;height:7px;border-radius:50%}
.caldot.high{background:var(--red)}
.caldot.med{background:var(--amber)}
.caldot.low{background:var(--green)}
.calcell.selected{border-color:var(--green);box-shadow:0 0 0 1px var(--green)}
.calmodal-legend{display:flex;gap:16px;margin-top:14px;font-size:10px;color:var(--muted)}
.calmodal-legend span{display:flex;align-items:center;gap:5px}
.calmodal-legend i{width:9px;height:9px;border-radius:50%;display:inline-block}

/* bubble popover detail event */
.calbubble{position:absolute;z-index:320;opacity:0;pointer-events:none;transform:translateY(6px);transition:opacity .12s,transform .12s;background:var(--card2);border:1px solid var(--line3);border-radius:11px;padding:11px 13px;width:250px;box-shadow:0 16px 44px var(--bubble-shadow);box-sizing:border-box}
.calbubble.show{opacity:1;pointer-events:auto;transform:translateY(0)}
.calbubble .bdate{font-size:10px;font-family:var(--mono);color:var(--muted);text-transform:uppercase;letter-spacing:.06em;margin-bottom:8px}
.calbubble .brow{padding:7px 0;border-top:1px solid var(--line)}
.calbubble .brow:first-of-type{border-top:none;padding-top:2px}
.calbubble .btop{display:flex;align-items:baseline;justify-content:space-between;gap:10px}
.calbubble .bname{font-size:12px;font-weight:600;color:var(--ink);line-height:1.3}
.calbubble .bimp{font-size:8.5px;font-weight:700;white-space:nowrap;padding-top:1px}
.calbubble .bimp.high{color:var(--red)}
.calbubble .bimp.med{color:var(--amber)}
.calbubble .bimp.low{color:var(--green)}
.calbubble .bnote{font-size:9.5px;color:var(--muted);margin-top:3px;line-height:1.4}
.calbubble .bnote b{color:var(--green)}
</style>
