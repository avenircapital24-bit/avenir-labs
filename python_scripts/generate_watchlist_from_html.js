const fs = require('fs');
const path = require('path');
const jsdom = require('jsdom');
const { JSDOM } = jsdom;

const htmlPath = path.join(__dirname, '../docs/PRD/watchlist/Avenir-Watchlist-5.html');
const outputPath = path.join(__dirname, '../storage/app/watchlist_latest.json');

console.log('[WatchlistGenerator] Reading HTML source from:', htmlPath);

if (!fs.existsSync(htmlPath)) {
    console.error('[WatchlistGenerator] File HTML not found:', htmlPath);
    process.exit(1);
}

const htmlContent = fs.readFileSync(htmlPath, 'utf8');
const dom = new JSDOM(htmlContent, { runScripts: "dangerously" });
const window = dom.window;

setTimeout(() => {
    try {
        const _UNI = window._UNI;
        const SECTIONS = window.SECTIONS;
        const FUND_SECTIONS = window.FUND_SECTIONS;
        const dayRows = window.dayRows;
        const HITS = window.HITS;
        const FHITS = window.FHITS;
        const CONF = window.CONF;
        const ENTRY = window.ENTRY;

        const tradeDate = _UNI && _UNI.days ? _UNI.days[_UNI.days.length - 1] : '2026-08-07';
        const nextSession = '2026-08-10';

        const formatSections = (secList, hitsMap) => {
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
                                    name: st.n || symbol,
                                    close: st.c || st.price || 0,
                                    chg_1d: st.chg != null ? parseFloat(st.chg.toFixed(2)) : 0,
                                    dist_ma5: st.ma5p != null ? parseFloat(st.ma5p.toFixed(2)) : 0,
                                    dist_ma20: st.ma20p != null ? parseFloat(st.ma20p.toFixed(2)) : 0,
                                    vol_ratio_20: st.volr != null ? parseFloat(st.volr.toFixed(1)) : 1,
                                    value: st.val || 0,
                                    high_20d: st.hi || st.close || 0,
                                    dist_high_20d: st.dHi != null ? parseFloat(st.dHi.toFixed(2)) : 0,
                                    low_20d: st.lo || 0,
                                    dist_low_20d: st.dLo != null ? parseFloat(st.dLo.toFixed(2)) : 0,
                                    confirmations: CONF[symbol] || 3,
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
            screened_count: window.ROWS ? window.ROWS.length : 215,
            advancing_count: window.ROWS ? window.ROWS.filter(r => r.chg > 0).length : 125,
            sections: formatSections(SECTIONS, HITS),
            fundamental_sections: formatSections(FUND_SECTIONS, FHITS),
        };

        fs.mkdirSync(path.dirname(outputPath), { recursive: true });
        fs.writeFileSync(outputPath, JSON.stringify(resultData, null, 2), 'utf8');
        console.log('[WatchlistGenerator] Successfully generated watchlist_latest.json from Avenir-Watchlist-5.html!');
        console.log('[WatchlistGenerator] Total Trading Sections:', resultData.sections.length);
        console.log('[WatchlistGenerator] Total Fundamental Sections:', resultData.fundamental_sections.length);
    } catch (err) {
        console.error('[WatchlistGenerator] Error generating JSON:', err);
        process.exit(1);
    }
}, 500);
