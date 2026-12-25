// Isi tab Pasar memakai grafik Desk Brief, yang di layar sentuh membiarkan nilainya menempel sesudah jari diangkat.
const GRAFIK = '.apexcharts-canvas, .rrgstage, .macro-pt';

/** Di dalam host, nilai grafik tampil selama jari menahan dan hilang begitu dilepas. Tetikus tidak berubah. Mengembalikan fungsi pelepas. */
export function tahanGrafik(host) {
  let kena = null, tunda = 0;
  const kirim = (el, jenis, p, bubbles) => el.dispatchEvent(new MouseEvent(jenis, { bubbles, cancelable: true, clientX: p.x, clientY: p.y }));
  const lepas = () => {
    if (!kena) return;
    clearTimeout(tunda); const { el, x, y } = kena; kena = null;
    kirim(el, 'mouseout', { x, y }, true);
    for (let n = el; n && n !== host; n = n.parentElement) kirim(n, 'mouseleave', { x, y }, false);
  };
  const putus = new AbortController(), o = { signal: putus.signal, passive: true, capture: true };
  host.addEventListener('touchstart', e => {
    lepas(); const el = e.target; if (e.touches.length > 1 || !el.closest?.(GRAFIK)) return;
    kena = { el, x: e.touches[0].clientX, y: e.touches[0].clientY }; tunda = setTimeout(() => kena && kirim(el, 'mousemove', kena, true), 120);
  }, o);
  host.addEventListener('touchmove', e => { if (kena && Math.hypot(e.touches[0].clientX - kena.x, e.touches[0].clientY - kena.y) > 6) clearTimeout(tunda); }, o);
  // Tanpa ini peramban mengirim gerakan tetikus tiruan sesudah ketukan, dan nilainya muncul lagi.
  host.addEventListener('touchend', e => { if (!kena) return; if (e.cancelable) e.preventDefault(); setTimeout(lepas); }, { ...o, passive: false });
  host.addEventListener('touchcancel', () => setTimeout(lepas), o);
  host.addEventListener('contextmenu', e => { if (kena) e.preventDefault(); }, { ...o, passive: false });
  return () => { clearTimeout(tunda); kena = null; putus.abort(); };
}
