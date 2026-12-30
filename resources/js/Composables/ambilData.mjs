/**
 * Pengambilan data yang tidak bisa menunggu selamanya.
 * Batas waktunya dihitung sejak kabar terakhir dari server, jadi unduhan besar di jaringan pelan tetap selesai selama datanya masih mengalir.
 */
export const PESAN_LAMA = 'Server belum menjawab. Cek koneksi internet, lalu coba lagi.';

export async function ambilTeks(url, { diam = 30000 } = {}) {
    const batal = new AbortController();
    let jam;
    const kabar = () => { clearTimeout(jam); jam = setTimeout(() => batal.abort(), diam); };
    kabar();
    try {
        const res = await fetch(url, { signal: batal.signal, headers: { Accept: 'application/json, text/plain, */*' } });
        // Sesi yang habis dijawab dengan pengalihan ke halaman masuk, bukan datanya
        const kode = res.redirected && /\/login/.test(res.url) ? 401 : res.status;
        if (kode === 401 || kode === 419) throw Object.assign(new Error('Sesi masukmu sudah habis. Muat ulang halaman, lalu masuk lagi.'), { kode });
        if (!res.ok) throw Object.assign(new Error(`Data gagal dimuat (kode ${kode}). Coba lagi sebentar lagi.`), { kode });
        kabar();
        if (!res.body?.getReader) return await res.text();
        const baca = res.body.getReader(), urai = new TextDecoder();
        let teks = '';
        for (;;) {
            const { done, value } = await baca.read();
            if (done) return teks + urai.decode();
            kabar();
            teks += urai.decode(value, { stream: true });
        }
    } catch (e) {
        if (batal.signal.aborted) throw new Error(PESAN_LAMA);
        if (e instanceof TypeError) throw new Error('Tidak bisa terhubung ke server. Cek koneksi internet, lalu coba lagi.');
        throw e;
    } finally {
        clearTimeout(jam);
    }
}

/** fetch biasa yang dibatalkan kalau seluruh jawabannya belum selesai dalam `batas`. Untuk data pelengkap yang boleh gagal. */
export function fetchBatas(url, batas = 60000) {
    const batal = new AbortController();
    const jam = setTimeout(() => batal.abort(), batas);
    jam.unref?.();
    return fetch(url, { signal: batal.signal });
}
