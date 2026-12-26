import { inject, reactive } from 'vue';

/**
 * Pilihan di menu Flow. Disimpan di satu tempat supaya tetap berlaku saat emitennya diganti, dan karena beberapa dipakai bersama:
 * `rentang.ringkas` dipakai Broker Summary, Net per Golongan, Analisis, dan HHI; saringan `summary` juga berlaku di Broker
 * Distribution; saringan `flow` juga berlaku di Daily Activity, Posisi dan P/L, dan Analisis lanjutan.
 * Rentang: banyak sesi, 'ytd', atau 'semua'.
 */
export const setelanAwal = () => reactive({
  rentang: { sme: 'semua', intensitas: 1, ringkas: 1, sebar: 1, flow: 'semua', posisi: 1, asal: 'semua', netharga: 'semua', rotasi: 'semua', mikro: 'semua' },
  summary: { investor: 'ALL', pasar: 'ALL' }, flow: { investor: 'ALL', pasar: 'ALL' },
  net: true, satuan: 'nilai', lilin: true, laba: 'total', buka: { asal: true, golongan: true },
});
export const KUNCI_SETELAN = Symbol('flow-setelan');
export const pakaiSetelan = () => inject(KUNCI_SETELAN, setelanAwal, true);
