import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

const read = path => readFileSync(new URL(`../${path}`, import.meta.url), 'utf8');
const vue = read('resources/js/Pages/AvenirTerminal/Partials/TabProfile.vue');
const engine = read('resources/js/terminal/avenir-terminal-engine.js');
const section = (start, end) => engine.slice(engine.indexOf(start), engine.indexOf(end, engine.indexOf(start)));
const tmp = mkdtempSync(join(tmpdir(), 'avenir-profile-'));

try {
    const file = join(tmp, 'profile.html');
    const profile = `<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <style>${read('public/css/avenir-terminal.css')}${vue.match(/<style>([\s\S]+)<\/style>/)[1]}</style>
    ${vue.match(/<template>([\s\S]+)<\/template>/)[1].replace('class="view"', 'class="view on"')}
    <script>
    let active = 'AADI';
    const OWNDATA = { AADI: { asof: '2026-07-31', total: 41.1, public: 58.9, holders: [{ n: 'Pemegang saham fixture', p: 41.1, s: 100 }] } };
    const fetchRealProfileOwnershipFor = code => new Promise(resolve => requests[code] = resolve);
    const requests = {};
    const renderUboCard = () => {};
    const createSafeDOMProxy = () => ({});
    ${section('const COMPANY_PROFILES', 'const DB_PROFILE_CACHE')}
    ${section('function drawOwnership(code)', '/* ============ ANALITIK KUANTITATIF TEKNIKAL')}
    const get = id => document.getElementById(id);
    const verify = (ok, message) => { if (!ok) throw Error(message); };
    (async () => {
        renderCompanyProfile(active);
        const paragraphs = [...get('pfCoDesc').querySelectorAll('p')].slice(0, 2);
        verify(paragraphs.map(p => p.textContent).join(' ').trim().split(/\\s+/).length >= 100, 'Profil AADI kurang dari 100 kata');
        verify(get('pfCoDesc').querySelectorAll('a').length === 2, 'Sumber resmi');
        verify(get('pfSubsidiaries').textContent.includes('88,47%'), 'Kepemilikan efektif anak usaha');
        verify(get('pfVenturesList').textContent.includes('Terminal Curah Utama'), 'Ventura bersama');
        verify(get('pfDirectors').textContent.includes('Julius Aslan'), 'Direksi');
        verify(get('pfCommissioners').textContent.includes('Primus Dorimulu'), 'Komisaris');
        verify(!document.querySelector('#pfStrip, #pfRatio, #pfQChart'), 'Blok analisis duplikat');
        const company = get('pf-company-title').closest('section').getBoundingClientRect();
        const management = get('pf-management-title').closest('section').getBoundingClientRect();
        const wide = innerWidth >= 1024;
        verify(wide ? company.top === management.top && company.right < management.left : company.bottom <= management.top && company.left === management.left, 'Layout Profil desktop/HP');
        const rows = get('pfSubsidiaries').querySelectorAll('li');
        const first = rows[0].getBoundingClientRect();
        const second = rows[1].getBoundingClientRect();
        verify(wide ? first.top === second.top && first.right < second.left : first.bottom <= second.top, 'Layout daftar anak usaha');
        verify(document.documentElement.scrollWidth === document.documentElement.clientWidth, 'AADI overflow');
        drawOwnership(active);
        requests.AADI(null);
        await Promise.resolve();
        verify(!get('pfOwnRegion').hidden && get('pfOwnTable').textContent.includes('41,10%'), 'Pemegang saham tersedia');
        drawOwnership(active);
        active = 'CHEK';
        renderCompanyProfile(active);
        drawOwnership(active);
        requests.CHEK(null);
        requests.AADI(null);
        await Promise.resolve();
        verify(get('pfCoDesc').textContent.includes('belum tersedia'), 'Profil emiten belum lengkap');
        verify(get('pfSubsidiaries').textContent.includes('belum tersedia') && get('pfJointVentures').hidden, 'Data AADI tidak terbawa');
        verify(get('pfOwnRegion').hidden && get('pfOwnEmpty').textContent.includes('belum tersedia') && !get('pfOwnTable').textContent, 'Data saham kosong tanpa angka palsu');
        active = 'ACRO';
        renderCompanyProfile(active);
        drawOwnership(active);
        requests.ACRO({ profile: { segments: ['Penjualan hook dan loop'], segment_period: '2026-09-30', management_period: '2026-06', management: { directors: [['Direktur fixture', 'Direksi']], commissioners: [['Komisaris fixture', 'Komisaris']] } } });
        await Promise.resolve();
        verify(get('pfCoDesc').textContent.includes('Penjualan hook dan loop') && get('pfCoDesc').textContent.includes('2026-09-30'), 'Segmen ACRO dari API');
        verify(get('pfDirectors').textContent.includes('Direktur fixture') && get('pfCommissioners').textContent.includes('periode 2026-06'), 'Manajemen parsial dengan sumber LBRE');
        verify(get('pfSubsidiaries').textContent.includes('belum tersedia'), 'Anak usaha tidak disimpulkan dari segmen');
        verify(innerWidth === Number(frameElement.width) && document.documentElement.scrollWidth === document.documentElement.clientWidth, 'Lebar viewport atau overflow halaman');
        frameElement.dataset.result = 'pass';
    })().catch(error => { frameElement.dataset.result = error.message; });
    </script>`;
    for (const [width, height] of [[1366, 900], [390, 844]]) {
        writeFileSync(file, `<!doctype html><iframe id="profile" width="${width}" height="${height}" style="border:0"></iframe><script>document.querySelector('iframe').srcdoc = ${JSON.stringify(profile).replaceAll('<', '\\u003c')};</script>`);
        const result = execFileSync(process.env.CHROME_BIN || 'google-chrome', [
            '--headless', '--no-first-run', '--disable-dev-shm-usage', `--user-data-dir=${join(tmp, 'chrome')}`,
            '--dump-dom', pathToFileURL(file).href,
        ], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'], timeout: 20000 });
        assert.equal(result.match(/ data-result="([^"]+)"/)?.[1], 'pass', `${width}×${height}`);
        console.log(`Profil AADI dan skenario data kosong CHEK: ${width}×${height} lulus`);
    }
} finally {
    rmSync(tmp, { recursive: true, force: true });
}
