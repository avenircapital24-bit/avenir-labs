import { onMounted, onUnmounted, ref } from 'vue';

/* Warna yang ditulis untuk latar gelap, dipetakan ke padanan Desk Brief di tema terang. */
const PADANAN = {
  '#FFFFFF': '#17211A', '#E5E7EB': '#36433A',
  '#35D68F': '#16723A', '#F2596E': '#B83A2B', '#E9B44C': '#875400', '#4EA8C9': '#1769AA',
};

const cahaya = rgb => {
  const [r, g, b] = rgb.map(v => {
    const s = v / 255;
    return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};

/** Warna yang sama, digelapkan seperlunya sampai kontrasnya 5 banding 1 di kartu putih. */
export function warnaTerang(hex) {
  const kunci = String(hex).toUpperCase();
  if (PADANAN[kunci]) return PADANAN[kunci];
  if (!/^#[0-9A-F]{6}$/.test(kunci)) return hex;
  let rgb = [1, 3, 5].map(i => parseInt(kunci.slice(i, i + 2), 16));
  while (1.05 / (cahaya(rgb) + 0.05) < 5) rgb = rgb.map(v => Math.floor(v * 0.96));
  return `#${rgb.map(v => v.toString(16).padStart(2, '0')).join('')}`;
}

/** terang: ikut tombol tema. warna(hex): hex aslinya di tema gelap, padanan terbacanya di tema terang. */
export function useTemaTerang() {
  const baca = () => typeof document !== 'undefined' && document.documentElement.dataset.theme === 'light';
  const terang = ref(baca());
  let pengamat;
  onMounted(() => {
    terang.value = baca();
    pengamat = new MutationObserver(() => { terang.value = baca(); });
    pengamat.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
  });
  onUnmounted(() => pengamat?.disconnect());

  return { terang, warna: hex => (terang.value ? warnaTerang(hex) : hex) };
}
