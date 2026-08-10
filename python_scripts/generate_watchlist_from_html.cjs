const fs = require('fs');
const path = require('path');
const vm = require('vm');

const htmlPath = path.join(__dirname, '../docs/PRD/watchlist/Avenir-Watchlist-5.html');
const outputPath = path.join(__dirname, '../storage/app/watchlist_latest.json');

console.log('[WatchlistGenerator] Reading HTML source from:', htmlPath);

if (!fs.existsSync(htmlPath)) {
    console.error('[WatchlistGenerator] File HTML not found:', htmlPath);
    process.exit(1);
}

const htmlContent = fs.readFileSync(htmlPath, 'utf8');

// Extract script tags content
const scriptMatches = [...htmlContent.matchAll(/<script>([\s\S]*?)<\/script>/g)];
let scriptCode = scriptMatches.map(m => m[1]).join('\n');

// Replace top-level const/let declarations so Node VM exports them to global scope
scriptCode = scriptCode.replace(/(?:const|let|var)\s+_UNI\s*=/g, 'var _UNI=');
scriptCode = scriptCode.replace(/(?:const|let|var)\s+_TRACK\s*=/g, 'var _TRACK=');
scriptCode = scriptCode.replace(/(?:const|let|var)\s+_FIN\s*=/g, 'var _FIN=');
scriptCode = scriptCode.replace(/(?:const|let|var)\s+_QR\s*=/g, 'var _QR=');
scriptCode = scriptCode.replace(/(?:const|let|var)\s+SECTIONS\s*=/g, 'var SECTIONS=');
scriptCode = scriptCode.replace(/(?:const|let|var)\s+FUND_SECTIONS\s*=/g, 'var FUND_SECTIONS=');
scriptCode = scriptCode.replace(/(?:const|let|var)\s+FUND\s*=/g, 'var FUND=');
scriptCode = scriptCode.replace(/(?:const|let|var)\s+FMETRIC\s*=/g, 'var FMETRIC=');
scriptCode = scriptCode.replace(/let ROWS\s*=[^;]+;/g, 'var ROWS = null, ACTIVE = "all", HITS = {}, CONF = {}, NET = {}, ENTRY = {}, MODE = "trading";');
scriptCode = scriptCode.replace(/let FROWS\s*=[^;]+;/g, 'var FROWS = null, FACTIVE = "all", FHITS = {}, FCONF = {}, FNET = {};');

const mockElement = { innerHTML: '', addEventListener: () => {}, querySelectorAll: () => [], classList: { add: () => {}, remove: () => {} } };
const mockWindow = {
    console: console,
    Math: Math,
    Date: Date,
    parseInt: parseInt,
    parseFloat: parseFloat,
    isFinite: isFinite,
    isNaN: isNaN,
    Array: Array,
    Object: Object,
    String: String,
    Number: Number,
    RegExp: RegExp,
    document: {
        getElementById: () => mockElement,
        querySelector: () => mockElement,
        querySelectorAll: () => [],
        addEventListener: () => {},
    },
    setTimeout: () => {},
    setInterval: () => {},
};
mockWindow.window = mockWindow;

const context = vm.createContext(mockWindow);

try {
    vm.runInContext(scriptCode, context);

    if (context.dayRows && context._UNI) {
        context.ROWS = context.dayRows(context._UNI.days.length - 1);
        context.buildIndex();
        context.buildEntries();
        if (typeof context.buildFundIndex === 'function') {
            context.buildFundIndex();
        }
    }

    const _UNI = context._UNI;
    const SECTIONS = context.SECTIONS || [];
    const FUND_SECTIONS = context.FUND_SECTIONS || [];
    const HITS = context.HITS || {};
    const FHITS = context.FHITS || {};
    const CONF = context.CONF || {};
    const FNET = context.FNET || {};
    const ENTRY = context.ENTRY || {};

    const tradeDate = _UNI && _UNI.days ? _UNI.days[_UNI.days.length - 1] : '2026-08-07';
    const nextSession = '2026-08-10';

    const formatSections = (secList, hitsMap, confMap) => {
        return secList.map(S => {
            return {
                id: S.id,
                name: S.n,
                subtitle: S.sub,
                badge: S.badge,
                screeners: S.items.map(F => {
                    const list = hitsMap[F.n] || [];
                    return {
                        id: F.n.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, ''),
                        name: F.n,
                        tier: F.tier || 1,
                        is_warning: S.badge === 'hindari',
                        description: F.d ? F.d.replace(/<[^>]*>/g, '') : '',
                        rules: F.rules || [],
                        stocks: list.map(st => {
                            const symbol = st.symbol || st.t;
                            return {
                                symbol: symbol,
                                name: st.n || st.name || symbol,
                                close: st.c || st.price || 0,
                                chg_1d: st.chg != null ? parseFloat(st.chg.toFixed(2)) : 0,
                                dist_ma5: st.ma5p != null ? parseFloat(st.ma5p.toFixed(2)) : 0,
                                dist_ma20: st.ma20p != null ? parseFloat(st.ma20p.toFixed(2)) : 0,
                                vol_ratio_20: st.volr != null ? parseFloat(st.volr.toFixed(1)) : 1,
                                value: st.val || (st.mcap ? st.mcap / 100 : 0),
                                high_20d: st.hi || st.close || st.price || 0,
                                dist_high_20d: st.dHi != null ? parseFloat(st.dHi.toFixed(2)) : 0,
                                low_20d: st.lo || 0,
                                dist_low_20d: st.dLo != null ? parseFloat(st.dLo.toFixed(2)) : 0,
                                confirmations: confMap[symbol] || 3,
                                trade_date: ENTRY[symbol] ? ENTRY[symbol].date : tradeDate,
                            };
                        })
                    };
                })
            };
        });
    };

    const resultData = {
        trade_date: tradeDate,
        next_session: nextSession,
        universe_size: _UNI && _UNI.e ? Object.keys(_UNI.e).length : 957,
        screened_count: context.ROWS ? context.ROWS.length : 215,
        advancing_count: context.ROWS ? context.ROWS.filter(r => r.chg > 0).length : 125,
        sections: formatSections(SECTIONS, HITS, CONF),
        fundamental_sections: formatSections(FUND_SECTIONS, FHITS, FNET),
    };

    fs.mkdirSync(path.dirname(outputPath), { recursive: true });
    fs.writeFileSync(outputPath, JSON.stringify(resultData, null, 2), 'utf8');
    console.log('[WatchlistGenerator] Successfully generated watchlist_latest.json from Avenir-Watchlist-5.html!');
    console.log('[WatchlistGenerator] Total Trading Sections:', resultData.sections.length);
    console.log('[WatchlistGenerator] Total Fundamental Sections:', resultData.fundamental_sections.length);
    console.log('[WatchlistGenerator] Sample Trading Screener Stocks:', resultData.sections[0]?.screeners[0]?.stocks?.map(s => s.symbol));
    console.log('[WatchlistGenerator] Sample Fundamental Screener Stocks:', resultData.fundamental_sections[0]?.screeners[0]?.stocks?.map(s => s.symbol));
    process.exit(0);
} catch (err) {
    console.error('[WatchlistGenerator] Error generating JSON:', err);
    process.exit(1);
}
