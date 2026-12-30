import assert from 'node:assert/strict';
import test from 'node:test';
import { dalamBrowserAplikasi } from '../../resources/js/Utils/browserAplikasi.js';

const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko)';
const ANDROID = 'Mozilla/5.0 (Linux; Android 15; SM-S921B';

test('browser di dalam aplikasi dikenali', () => {
    for (const ua of [
        `${IPHONE} Mobile/22B83 Instagram 360.0.0.30.109 (iPhone15,2; iOS 18_1)`,
        `${ANDROID} Build/AP3A; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0 Mobile Safari/537.36 Instagram 360.0.0.52.192 Android`,
        `${IPHONE} Mobile/22B83 [FBAN/FBIOS;FBAV/490.0.0.33.108]`,
        `${ANDROID}; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0 Mobile Safari/537.36`,
    ]) assert.equal(dalamBrowserAplikasi(ua), true, ua);
});

test('browser biasa tidak ikut kena', () => {
    for (const ua of [
        `${IPHONE} Version/18.1 Mobile/15E148 Safari/604.1`,
        `${IPHONE} CriOS/131.0 Mobile/15E148 Safari/604.1`,
        `${ANDROID}) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36`,
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
        '',
    ]) assert.equal(dalamBrowserAplikasi(ua), false, ua);
});
