// Isi tab Pasar memakai grafik Desk Brief, yang di layar sentuh membiarkan nilainya menempel sesudah jari diangkat.
const GRAFIK = '.apexcharts-canvas, .rrgstage, .macro-pt';

/**
 * Di dalam host, nilai grafik tampil selama jari menahan dan hilang begitu dilepas. Sentuhan di atas grafik tidak diteruskan
 * ke penangan bawaan grafiknya, tapi diterjemahkan jadi gerakan tetikus. Tetikus sendiri tidak berubah. Mengembalikan fungsi pelepas.
 */
export function tahanGrafik(host) {
  let kena = null, tunda = 0;
  const kirim = (el, jenis, p, bubbles) => el.dispatchEvent(new MouseEvent(jenis, { bubbles, cancelable: true, clientX: p.x, clientY: p.y }));
  const lepas = () => {
    clearTimeout(tunda); if (!kena) return;
    const { el, buka, x, y } = kena; kena = null; if (!buka) return;
    kirim(el, 'mouseout', { x, y }, true);
    for (let n = el; n && n !== host; n = n.parentElement) kirim(n, 'mouseleave', { x, y }, false);
  };
  const tampil = () => { if (!kena) return; clearTimeout(tunda); kena.buka = true; kirim(kena.el, 'mousemove', kena, true); };
  const diGrafik = e => { const ya = !!e.target.closest?.(GRAFIK); if (ya) e.stopPropagation(); return ya; };
  const putus = new AbortController(), o = { signal: putus.signal, passive: true, capture: true };
  host.addEventListener('touchstart', e => {
    lepas(); if (!diGrafik(e) || e.touches.length > 1) return;
    const { clientX: x, clientY: y } = e.touches[0]; kena = { el: e.target, x, y, x0: x, y0: y, buka: false }; tunda = setTimeout(tampil, 120);
  }, o);
  // Geser ke samping langsung membaca nilai. Geser ke atas atau bawah menggulir halaman, dan tidak semua peramban mengirim touchcancel.
  host.addEventListener('touchmove', e => {
    if (!diGrafik(e) || !kena) return;
    kena.x = e.touches[0].clientX; kena.y = e.touches[0].clientY; const dx = Math.abs(kena.x - kena.x0), dy = Math.abs(kena.y - kena.y0);
    if (dy > (kena.buka ? 40 : 8) && dy > dx * (kena.buka ? 2 : 1)) return lepas();
    if (kena.buka || Math.abs(kena.x - kena.x0) > 6) tampil();
  }, o);
  // Tanpa preventDefault peramban mengirim gerakan tetikus tiruan sesudah ketukan, dan nilainya muncul lagi.
  host.addEventListener('touchend', e => { diGrafik(e); if (!kena) return; if (e.cancelable) e.preventDefault(); lepas(); }, { ...o, passive: false });
  host.addEventListener('touchcancel', e => { diGrafik(e); lepas(); }, o);
  host.addEventListener('contextmenu', e => { if (kena) e.preventDefault(); }, { ...o, passive: false });
  return () => { lepas(); putus.abort(); };
}
