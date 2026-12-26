export const HIJAU = '#22c98d', MERAH = '#ff5c72', KUNING = '#e0a940', BIRU = '#4d9fff', UNGU = '#b794f6', TOSKA = '#2ee6d6';
/** Warna garis broker di Aktivitas Broker, urutannya tetap supaya satu broker tidak berganti warna saat yang lain dimatikan. */
export const DERET = [HIJAU, BIRU, TOSKA, MERAH, KUNING, UNGU, '#f08cc4', '#9aa7b4'];
/** Warna asal broker, sama dengan Sankey yang lama. */
export const ASAL = { foreign: MERAH, bumn: HIJAU, domestic: UNGU };
export const NAMA_ASAL = { foreign: 'asing', bumn: 'BUMN', domestic: 'domestik' };
export const NAMA_GOLONGAN = { institutional: 'institusi', retail: 'ritel', mixed: 'campuran', unknown: 'belum digolongkan' };
export const warnaBroker = (reg, k) => ASAL[reg[k]?.asal] ?? '#7a808c';
export const namaBroker = (reg, k) => reg[k]?.nama ?? 'nama belum terdaftar';
