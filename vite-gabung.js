import { existsSync, readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * Dashboard dan editor admin ditulis sebagai beberapa file yang saling memakai fungsi satu sama lain,
 * jadi harus berada dalam satu blok yang sama. Plugin ini menyatukannya saat build atau npm run dev.
 * Isi dashboard.js dan form.js cuma daftar urutannya, tiap file bagian tetap diedit sendiri-sendiri.
 */
const AKAR = resolve(dirname(fileURLToPath(import.meta.url)), 'resources');
const CSS = resolve(AKAR, 'css/admin-cms');

// Warna untuk grafik dibaca dari tokens.css, supaya tidak pernah beda dari CSS-nya
function token(css, pilih) {
    const blok = (s) => css.split(`${s}{`)[1].split('}')[0];
    const semua = {};
    for (const [, k, v] of `${blok(':root')};${blok(pilih)}`.matchAll(/--([\w-]+):([^;]+);/g)) semua[k] = v.trim();
    return Object.fromEntries(
        Object.entries(semua)
            .filter(([k, v]) => v.startsWith('#') || k === 'font' || k === 'r')
            .map(([k, v]) => [k, k === 'r' ? v.replace('px', '') : v]),
    );
}

/**
 * Menyisipkan modul lain sebagai fungsi, supaya kode yang juga dipakai halaman lain cuma punya satu sumber dan tetap satu blok.
 * Penandanya: /*@sisip alamat namaA,namaB*\/ null. Hasilnya fungsi yang mengembalikan { namaA, namaB }.
 */
export function sisip(file, baca, sudah = new Set()) {
    if (sudah.has(file)) return '';
    sudah.add(file);
    if (file.endsWith('.json')) throw new Error(`${file}: JSON harus lewat import`);
    const kode = baca(file)
        .replace(/^import\s+(\{[^}]*\}|\w+)\s+from\s+'([^']+)'(?:\s+with\s*\{[^}]*\})?;?/gm, (_, nama, dari) => {
            const rawTujuan = resolve(dirname(file), dari);
            const tujuan = existsSync(rawTujuan) ? rawTujuan : (existsSync(`${rawTujuan}.js`) ? `${rawTujuan}.js` : rawTujuan);
            if (dari.endsWith('.json')) return `const ${nama} = ${JSON.stringify(JSON.parse(baca(tujuan)))};`;
            if (/\bas\b/.test(nama)) throw new Error(`${file}: import dengan nama lain belum didukung`);
            return sisip(tujuan, baca, sudah);
        })
        .replace(/^export (?=(?:const|let|function|class) )/gm, '');
    const sisa = kode.match(/^(?:import|export)\b.*/m);
    if (sisa) throw new Error(`${file}: belum bisa disisipkan, ${sisa[0]}`);
    return kode;
}
export const isiSisip = (kode, akar, baca) => kode.replace(/\/\*@sisip (\S+) (\S+)\*\/ null/g, (_, dari, nama) => `() => {\n${sisip(resolve(akar, dari), baca)}\nreturn { ${nama} };\n}`);

/**
 * Workspace mitra memakai alat yang sama dengan dashboard admin, tapi kode bisnis admin tidak ikut dikirim ke mitra.
 * Yang ada di antara /*@admin*\/ dan /*@umum*\/ (atau akhir file) cuma masuk ke dashboard admin.
 */
export const tanpaAdmin = (kode) => kode.replace(/\/\*@admin\*\/[\s\S]*?(?:\/\*@umum\*\/|$(?![\s\S]))/g, '');

export default function gabung() {
    const baca = (ctx, f) => { ctx.addWatchFile(f); return readFileSync(f, 'utf8'); };

    return {
        name: 'avenir-gabung-admin',
        enforce: 'pre',
        transform(kode, id) {
            const file = id.split('?')[0];

            if (/\/css\/admin-cms\/(dash|form)\.css$/.test(file)) {
                return kode
                    .replace('/*TOKENS*/', () => baca(this, resolve(CSS, 'tokens.css')))
                    .replace('/*ISI*/', () => baca(this, resolve(CSS, 'isi.css')).replaceAll('&', '.write'));
            }

            const m = file.match(/\/js\/admin-cms\/(dashboard|form|mitra)\.js$/);
            if (!m) return null;

            const daftar = JSON.parse(kode.match(/@gabung\s+(\[[^\]]*\])/)[1]);
            /* Nama yang memakai garis miring diambil dari folder lain, misalnya "dashboard/grafik" */
            const mitra = m[1] === 'mitra';
            const ambil = (n) => baca(this, resolve(dirname(file), n.includes('/') ? '.' : m[1], `${n}.js`));
            let isi = daftar.map((n) => (mitra ? tanpaAdmin(ambil(n)) : ambil(n))).join('\n');
            const bocor = mitra && isi.match(/\/admin\/[\w-]+|\bD\.(members|payments|packages|pendings|pool|log)\b/);
            if (bocor) throw new Error(`mitra.js: kode admin ikut terbawa, ${bocor[0]}`);
            isi = isiSisip(isi, resolve(dirname(file), m[1]), (f) => baca(this, f));
            let awal;
            if (m[1] !== 'form') {
                const css = baca(this, resolve(CSS, 'tokens.css')).replace(/\/\*[\s\S]*?\*\//g, '');
                awal = `const TOK=${JSON.stringify({ gelap: token(css, ':root,[data-theme=gelap]'), terang: token(css, '[data-theme=terang]') })};`;
            } else {
                const css = baca(this, resolve(CSS, 'isi.css')).replaceAll('&', '.isi').replaceAll('\n', '');
                awal = `const ISI_CSS=${JSON.stringify(css)};`;
            }
            return { code: `{\n${awal}\n${isi}\n}\n`, map: null };
        },
    };
}
