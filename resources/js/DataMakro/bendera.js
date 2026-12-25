// Bendera bulat untuk daftar indeks global, dari halaman Dashboard Makro yang lama.
const GAMBAR = {
  us: '<rect width="28" height="28" fill="#fff"/>'+[0,2,4,6,8,10,12].map(i=>`<rect y="${i*2.16}" width="28" height="2.16" fill="#C8102E"/>`).join('')+'<rect width="13" height="15" fill="#1F3A93"/><circle cx="4" cy="4" r=".9" fill="#fff"/><circle cx="8.5" cy="4" r=".9" fill="#fff"/><circle cx="4" cy="9" r=".9" fill="#fff"/><circle cx="8.5" cy="9" r=".9" fill="#fff"/>',
  jp: '<rect width="28" height="28" fill="#F4F4F4"/><circle cx="14" cy="14" r="6.5" fill="#D7122B"/>',
  hk: '<rect width="28" height="28" fill="#DE2910"/><circle cx="14" cy="14" r="6" fill="none" stroke="#fff" stroke-width="2.2" stroke-dasharray="3.2 2.2"/>',
  cn: '<rect width="28" height="28" fill="#DE2910"/><polygon points="9,4.5 10.6,9 15.3,9 11.5,11.8 12.9,16.3 9,13.5 5.1,16.3 6.5,11.8 2.7,9 7.4,9" fill="#FFDE00"/>',
  kr: '<rect width="28" height="28" fill="#F4F4F4"/><path d="M8 14a6 6 0 0 1 12 0z" fill="#CD2E3A"/><path d="M8 14a6 6 0 0 0 12 0z" fill="#0047A0"/>',
  sg: '<rect width="28" height="14" fill="#EF3340"/><rect y="14" width="28" height="14" fill="#F4F4F4"/><circle cx="8" cy="7" r="3.6" fill="#F4F4F4"/><circle cx="9.4" cy="7" r="3.2" fill="#EF3340"/>',
  au: '<rect width="28" height="28" fill="#012169"/><path d="M0 0L13 9M13 0L0 9" stroke="#F4F4F4" stroke-width="2"/><path d="M6.5 0V9M0 4.5H13" stroke="#E4002B" stroke-width="2"/><circle cx="20" cy="10" r="1.3" fill="#F4F4F4"/><circle cx="23" cy="16" r="1.3" fill="#F4F4F4"/><circle cx="19" cy="21" r="1.3" fill="#F4F4F4"/><circle cx="7" cy="19" r="2" fill="#F4F4F4"/>',
  id: '<rect width="28" height="14" fill="#CE1126"/><rect y="14" width="28" height="14" fill="#F4F4F4"/>',
  gb: '<rect width="28" height="28" fill="#012169"/><path d="M0 0L28 28M28 0L0 28" stroke="#F4F4F4" stroke-width="5"/><path d="M0 0L28 28M28 0L0 28" stroke="#C8102E" stroke-width="1.8"/><path d="M14 0V28M0 14H28" stroke="#F4F4F4" stroke-width="7"/><path d="M14 0V28M0 14H28" stroke="#C8102E" stroke-width="4"/>',
  de: '<rect width="28" height="9.4" fill="#111"/><rect y="9.4" width="28" height="9.4" fill="#DD0000"/><rect y="18.8" width="28" height="9.2" fill="#FFCE00"/>',
  fr: '<rect width="9.4" height="28" fill="#002395"/><rect x="9.4" width="9.3" height="28" fill="#F4F4F4"/><rect x="18.7" width="9.3" height="28" fill="#ED2939"/>',
  eu: '<rect width="28" height="28" fill="#003399"/>'+Array.from({length:12},(_,i)=>{const a=i*Math.PI/6;return `<circle cx="${(14+7.5*Math.cos(a)).toFixed(2)}" cy="${(14+7.5*Math.sin(a)).toFixed(2)}" r="1.1" fill="#FFCC00"/>`}).join(''),
};
/** Bendera negara, atau lingkaran kosong kalau kodenya tidak dikenal. */
export const bendera = kode => `<svg class="dm-bendera" viewBox="0 0 28 28" aria-hidden="true">${GAMBAR[kode] || ''}</svg>`;
