/**
 * Browser di dalam aplikasi (Instagram, Facebook, Threads, TikTok, LINE, dan WebView Android lain).
 * Google menolak login dari browser seperti ini, jadi halaman masuk dan daftar memberi tahu lebih dulu.
 */
export const dalamBrowserAplikasi = (ua = globalThis.navigator?.userAgent ?? '') =>
    /Instagram|FBAN|FBAV|FB_IAB|Barcelona|musical_ly|BytedanceWebview|TikTok|\bLine\/|; wv\)/i.test(ua);
