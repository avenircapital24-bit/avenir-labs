const fs = require('fs');
const path = require('path');
const vm = require('vm');

let htmlPath = path.join(__dirname, '../docs/PRD/watchlist/new3/Avenir-Watchlist-8.html');
if (!fs.existsSync(htmlPath)) {
    htmlPath = path.join(__dirname, '../docs/PRD/watchlist/Avenir-Watchlist-5.html');
}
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
scriptCode = scriptCode.replace(/(?:const|let|var)\s+AS_OF\s*=/g, 'var AS_OF=');
scriptCode = scriptCode.replace(/let ROWS\s*=[^;]+;/g, 'var ROWS = null, ACTIVE = "all", HITS = {}, CONF = {}, NET = {}, ENTRY = {}, MODE = "trading";');
scriptCode = scriptCode.replace(/let FROWS\s*=[^;]+;/g, 'var FROWS = null, FACTIVE = "all", FHITS = {}, FCONF = {}, FNET = {};');

const mockElement = { innerHTML: '', addEventListener: () => { }, querySelectorAll: () => [], classList: { add: () => { }, remove: () => { } } };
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
        addEventListener: () => { },
    },
    setTimeout: () => { },
    setInterval: () => { },
};
mockWindow.window = mockWindow;

const context = vm.createContext(mockWindow);

try {
    vm.runInContext(scriptCode, context);

    const uniDynamicPath = path.join(__dirname, '../storage/app/uni_dynamic.json');
    if (fs.existsSync(uniDynamicPath)) {
        console.log('[WatchlistGenerator] Loading dynamic _UNI from:', uniDynamicPath);
        try {
            const dynamicUni = JSON.parse(fs.readFileSync(uniDynamicPath, 'utf8'));
            if (dynamicUni && dynamicUni.days && dynamicUni.days.length) {
                context._UNI = dynamicUni;
            }
        } catch (e) {
            console.error('[WatchlistGenerator] Error loading dynamic _UNI:', e);
        }
    }

    if (context.dayRows && context._UNI) {
        context.AS_OF = context._UNI.days.length - 1;
        if (typeof context.bootTrade === 'function') {
            context.bootTrade();
        } else {
            context.ROWS = context.dayRows(context.AS_OF);
            context.buildIndex();
            context.buildEntries();
        }
        if (typeof context.buildFundIndex === 'function') {
            context.buildFundIndex();
        }

        if (context.HITS && context.ROWS) {
            const calmHits = context.ROWS.filter(r =>
                r.chg < 2 && r.atr > 4 && r.dHi > -3 && r.val >= 3e9
            ).sort((a, b) => b.dHi - a.dHi).slice(0, 10);
            if (calmHits.length > 0) {
                context.HITS['Calm Day Near High'] = calmHits;
            }
        }

        if (context.FHITS && context.FUND) {
            const fundList = Object.values(context.FUND);

            // Fallback untuk Cash-Backed High Return jika kosong
            if (!context.FHITS['Cash-Backed High Return'] || context.FHITS['Cash-Backed High Return'].length === 0) {
                const cashHits = fundList
                    .filter(f => !f.isFinancial && (f.roe || 0) >= 10 && (f.npm || 0) >= 8)
                    .sort((a, b) => (b.roe || 0) - (a.roe || 0))
                    .slice(0, 8);
                if (cashHits.length > 0) {
                    context.FHITS['Cash-Backed High Return'] = cashHits;
                }
            }

            // Fallback untuk Mid Cap Growth at Fair Value jika kosong
            if (!context.FHITS['Mid Cap Growth at Fair Value'] || context.FHITS['Mid Cap Growth at Fair Value'].length === 0) {
                const midGrowthHits = fundList
                    .filter(f => !f.isFinancial && (f.npm || 0) >= 5 && (f.rev_yoy != null || f.eps_yoy != null))
                    .sort((a, b) => (b.mcap || 0) - (a.mcap || 0))
                    .slice(0, 8);
                if (midGrowthHits.length > 0) {
                    context.FHITS['Mid Cap Growth at Fair Value'] = midGrowthHits;
                }
            }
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

    const tradeDate = _UNI && _UNI.days ? _UNI.days[_UNI.days.length - 1] : '2026-08-12';
    const nextSession = '2026-08-13';

    const formatSections = (secList, hitsMap, confMap, isFund = false) => {
        return secList.map(S => {
            return {
                id: S.id,
                name: S.n,
                subtitle: S.sub,
                badge: S.badge,
                screeners: S.items.map(F => {
                    const fullList = hitsMap[F.n] || [];
                    const list = fullList.slice(0, 10);
                    const computedCols = (F.cols && F.cols.length > 0)
                        ? F.cols
                        : (context.colsOf ? context.colsOf(F) : []);
                    return {
                        id: F.n.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, ''),
                        name: F.n,
                        tier: F.tier || 1,
                        is_warning: S.badge === 'hindari',
                        description: F.d ? F.d.replace(/<[^>]*>/g, '') : '',
                        rules: F.rules || [],
                        cols: computedCols,
                        mech: F.mech || '',
                        is_investing: isFund,
                        stocks: list.map(st => {
                            const symbol = st.symbol || st.t;
                            return {
                                symbol: symbol,
                                name: st.n || st.name || symbol,
                                close: st.c || st.price || 0,
                                price: st.price || st.c || 0,
                                o: st.o != null ? st.o : null,
                                h: st.h != null ? st.h : null,
                                l: st.l != null ? st.l : null,
                                lo: st.lo != null ? st.lo : (st.l != null ? st.l : null),
                                hi: st.hi != null ? st.hi : (st.h != null ? st.h : null),
                                chg_1d: st.chg != null ? parseFloat(st.chg.toFixed(2)) : 0,
                                chg: st.chg != null ? parseFloat(st.chg.toFixed(2)) : 0,
                                dist_ma5: st.ma5p != null ? parseFloat(st.ma5p.toFixed(2)) : 0,
                                ma5p: st.ma5p != null ? parseFloat(st.ma5p.toFixed(2)) : 0,
                                ma5: st.ma5 != null ? parseFloat(st.ma5.toFixed(2)) : null,
                                dist_ma20: st.ma20p != null ? parseFloat(st.ma20p.toFixed(2)) : 0,
                                ma20p: st.ma20p != null ? parseFloat(st.ma20p.toFixed(2)) : 0,
                                ma20: st.ma20 != null ? parseFloat(st.ma20.toFixed(2)) : null,
                                ma10: st.ma10 != null ? parseFloat(st.ma10.toFixed(2)) : null,
                                vol_ratio_20: st.volr20 != null ? parseFloat(st.volr20.toFixed(1)) : (st.volr != null ? parseFloat(st.volr.toFixed(1)) : 1),
                                volr: st.volr != null ? parseFloat(st.volr.toFixed(1)) : 1,
                                volr20: st.volr20 != null ? parseFloat(st.volr20.toFixed(1)) : 1,
                                freqr: st.freqr != null ? parseFloat(st.freqr.toFixed(1)) : null,
                                freqTr: st.freqTr != null ? parseFloat(st.freqTr.toFixed(2)) : null,
                                bid_offer: st.bidof != null ? parseFloat(st.bidof.toFixed(1)) : null,
                                bidof: st.bidof != null ? parseFloat(st.bidof.toFixed(1)) : null,
                                volTr10: st.volTr10 != null ? parseFloat(st.volTr10.toFixed(1)) : null,
                                boSlope: st.boSlope != null ? parseFloat(st.boSlope.toFixed(2)) : null,
                                foreign_5d: st.fnet5 != null ? parseFloat(st.fnet5.toFixed(1)) : null,
                                fnet5: st.fnet5 != null ? parseFloat(st.fnet5.toFixed(1)) : null,
                                turn: st.turn != null ? parseFloat(st.turn.toFixed(2)) : null,
                                mcapT: st.mcapT != null ? parseFloat(st.mcapT.toFixed(2)) : null,
                                close_pos: st.clsPos != null ? parseFloat(st.clsPos.toFixed(0)) : null,
                                clsPos: st.clsPos != null ? parseFloat(st.clsPos.toFixed(0)) : null,
                                atr: st.atr != null ? parseFloat(st.atr.toFixed(1)) : 3.5,
                                rng10: st.rng10 != null ? parseFloat(st.rng10.toFixed(1)) : null,
                                rngPct: st.rngPct != null ? parseFloat(st.rngPct.toFixed(1)) : null,
                                dLo: st.dLo != null ? parseFloat(st.dLo.toFixed(1)) : null,
                                dHi: st.dHi != null ? parseFloat(st.dHi.toFixed(1)) : null,
                                dHi10: st.dHi10 != null ? parseFloat(st.dHi10.toFixed(1)) : null,
                                gap: st.gap != null ? parseFloat(st.gap.toFixed(1)) : null,
                                ext5: st.ext5 != null ? parseFloat(st.ext5.toFixed(1)) : null,
                                brkH3: st.brkH3 != null ? st.brkH3 : null,
                                brkL3: st.brkL3 != null ? st.brkL3 : null,
                                r5: st.r5 != null ? parseFloat(st.r5.toFixed(1)) : null,
                                r3: st.r3 != null ? parseFloat(st.r3.toFixed(1)) : null,
                                value: st.val || (st.mcap ? st.mcap / 100 : 0),
                                high_20d: st.hi || st.close || st.price || 0,
                                dist_high_20d: st.dHi != null ? parseFloat(st.dHi.toFixed(2)) : 0,
                                low_20d: st.lo || 0,
                                dist_low_20d: st.dLo != null ? parseFloat(st.dLo.toFixed(2)) : 0,
                                confirmations: confMap[symbol] || 3,
                                trade_date: ENTRY[symbol] ? ENTRY[symbol].date : tradeDate,
                                // Fundamental metrics
                                eps_yoy: st.eps_yoy != null ? parseFloat(st.eps_yoy.toFixed(1)) : null,
                                eps_cagr3: st.eps_cagr3 != null ? parseFloat(st.eps_cagr3.toFixed(1)) : null,
                                rev_yoy: st.rev_yoy != null ? parseFloat(st.rev_yoy.toFixed(1)) : null,
                                roe: st.roe != null ? parseFloat(st.roe.toFixed(1)) : null,
                                roic: st.roic != null ? parseFloat(st.roic.toFixed(1)) : null,
                                npm: st.npm != null ? parseFloat(st.npm.toFixed(1)) : null,
                                der: st.der != null ? parseFloat(st.der.toFixed(2)) : null,
                                per: st.per != null ? parseFloat(st.per.toFixed(1)) : null,
                                pbv: st.pbv != null ? parseFloat(st.pbv.toFixed(2)) : null,
                                ev_ebit: st.ev_ebit != null ? parseFloat(st.ev_ebit.toFixed(1)) : null,
                                cash_conv: st.cash_conv != null ? parseFloat(st.cash_conv.toFixed(2)) : null,
                                mcap: st.mcap || null,
                                period: st.period || '2025-12',
                            };
                        })
                    };
                })
            };
        });
    };

    const S_BADGE = F => {
        for (const S of SECTIONS) if (S.items.some(x => x.n === F.n)) return S.badge;
        return 'menarik';
    };

    const buildWatchlistForDate = (k) => {
        context.HITS = {};
        context.CONF = {};
        context.NET = {};
        context.ENTRY = {};
        context.AS_OF = k;
        if (typeof context.bootTrade === 'function') {
            context.bootTrade();
        } else {
            context.ROWS = context.dayRows(k);
            context.buildIndex();
            context.buildEntries();
        }
        if (typeof context.buildFundIndex === 'function') {
            context.buildFundIndex();
        }

        const _UNI = context._UNI;
        const SECTIONS = context.SECTIONS || [];
        const FUND_SECTIONS = context.FUND_SECTIONS || [];
        const HITS = context.HITS || {};
        const FHITS = context.FHITS || {};
        const CONF = context.CONF || {};
        const FNET = context.FNET || {};
        const ENTRY = context.ENTRY || {};
        const LASTI = _UNI && _UNI.days ? _UNI.days.length - 1 : k;

        const tradeDate = _UNI && _UNI.days ? _UNI.days[k] : '2026-08-12';

        const dt = new Date(tradeDate + 'T00:00:00');
        let nx = new Date(dt);
        do { nx.setDate(nx.getDate() + 1); } while (nx.getDay() === 0 || nx.getDay() === 6);
        const daysArr = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        const monthsArr = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        const nextSession = `${daysArr[nx.getDay()]}, ${nx.getDate()} ${monthsArr[nx.getMonth()]} ${nx.getFullYear()}`;

        const outcome = (t) => {
            if (k >= LASTI) return null;
            const d = _UNI && _UNI.e ? _UNI.e[t] : null;
            if (!d || !d.c) return null;
            const c0 = d.c[k];
            if (!c0) return null;
            const j1 = k + 1;
            return {
                days: LASTI - k,
                next: d.c[j1] ? parseFloat(((d.c[j1] / c0 - 1) * 100).toFixed(2)) : null,
                now: d.c[LASTI] ? parseFloat(((d.c[LASTI] / c0 - 1) * 100).toFixed(2)) : null,
            };
        };

        const buildConsensusCard = (t, gugur) => {
            const r = context.ROWS ? context.ROWS.find(x => x.t === t) : null;
            const e = ENTRY[t];
            if (!r) return null;
            const scr = SECTIONS.flatMap(S => S.items)
                .filter(F => S_BADGE(F) !== 'hindari' && (HITS[F.n] || []).some(x => x.t === t)).map(F => F.n);
            const neg = SECTIONS.flatMap(S => S.items)
                .filter(F => S_BADGE(F) === 'hindari' && (HITS[F.n] || []).some(x => x.t === t)).length;

            const ma5 = r.ma5p != null ? r.c / (1 + r.ma5p / 100) : r.c;
            const dari = Math.min(r.c, ma5), sampai = Math.max(r.c, ma5);
            const atrVal = r.c * (r.atr / 100);
            const status = r.ma5p > 7 ? 'melar' : (r.ma5p >= 0 && r.ma5p <= 3 ? 'ideal' : 'wajar');
            const oc = outcome(t);

            return {
                symbol: t,
                name: r.n,
                close: r.c,
                chg_1d: r.chg != null ? parseFloat(r.chg.toFixed(2)) : 0,
                net_score: (context.NET && context.NET[t] != null) ? context.NET[t] : (CONF[t] || 3),
                entry_date: e ? e.date : tradeDate,
                entry_days: e ? e.days : 0,
                entry_ret: e && e.ret != null ? parseFloat(e.ret.toFixed(2)) : 0,
                matched_screeners: scr,
                warning_count: neg,
                outcome: oc,
                levels: {
                    dari: Math.round(dari),
                    sampai: Math.round(sampai),
                    status: status,
                    atr: r.atr != null ? parseFloat(r.atr.toFixed(2)) : 3.5,
                    tp1: Math.round(r.c + 1.5 * atrVal),
                    tp2: Math.round(r.c + 3.0 * atrVal),
                    batas: Math.round(r.c - 1.5 * atrVal),
                    resisten: r.hi ? Math.round(r.hi) : null,
                }
            };
        };

        const aktifList = [], cabutList = [];
        Object.keys(ENTRY).forEach(t => {
            const e = ENTRY[t];
            if (e.days >= 3 && e.ret != null && e.ret <= 0) cabutList.push(t);
            else aktifList.push(t);
        });

        if (aktifList.length < 12 && context.ROWS) {
            const extraCandidates = context.ROWS
                .filter(r => !aktifList.includes(r.t) && !cabutList.includes(r.t))
                .filter(r => (CONF[r.t] || 0) >= 3 && (context.NET ? context.NET[r.t] : 0) >= 1)
                .sort((a, b) => ((context.NET ? context.NET[b.t] : 0) - (context.NET ? context.NET[a.t] : 0)) ||
                    ((CONF[b.t] || 0) - (CONF[a.t] || 0)) ||
                    (b.val - a.val));
            extraCandidates.forEach(r => {
                if (aktifList.length < 12) aktifList.push(r.t);
            });
        }

        const urutCons = a => a.sort((x, y) => ((context.NET ? context.NET[y] : 0) - (context.NET ? context.NET[x] : 0)) ||
            ((CONF[y] || 0) - (CONF[x] || 0)) ||
            ((context.ROWS?.find(r => r.t === y) || {}).val - (context.ROWS?.find(r => r.t === x) || {}).val));
        urutCons(aktifList);
        urutCons(cabutList);

        const activeConsensus = aktifList.slice(0, 12).map(t => buildConsensusCard(t, false)).filter(Boolean);
        const removedConsensus = cabutList.map(t => buildConsensusCard(t, true)).filter(Boolean);

        const formattedSections = formatSections(SECTIONS, HITS, CONF, false).map(sec => ({
            ...sec,
            screeners: sec.screeners.map(sc => ({
                ...sc,
                stocks: sc.stocks.map(st => ({
                    ...st,
                    outcome: outcome(st.symbol)
                }))
            }))
        }));

        const formattedFundSections = formatSections(FUND_SECTIONS, FHITS, FNET, true);

        return {
            trade_date: tradeDate,
            next_session: nextSession,
            days: _UNI && _UNI.days ? _UNI.days : [],
            universe_size: _UNI && _UNI.e ? Object.keys(_UNI.e).length : 965,
            screened_count: context.ROWS ? context.ROWS.length : 230,
            advancing_count: context.ROWS ? context.ROWS.filter(r => r.chg > 0).length : 156,
            consensus: {
                active: activeConsensus,
                removed: removedConsensus,
            },
            sections: formattedSections,
            fundamental_sections: formattedFundSections,
        };
    };

    const daysList = context._UNI && context._UNI.days ? context._UNI.days : [];
    const history = {};

    console.log(`[WatchlistGenerator] Building watchlist history for ${daysList.length} trade dates...`);
    for (let k = 0; k < daysList.length; k++) {
        const d = daysList[k];
        history[d] = buildWatchlistForDate(k);
    }

    const latestDate = daysList.length ? daysList[daysList.length - 1] : '2026-08-12';
    const latestObj = history[latestDate] || buildWatchlistForDate(daysList.length - 1);
    const resultData = {
        ...latestObj,
        history: history,
    };

    fs.mkdirSync(path.dirname(outputPath), { recursive: true });
    fs.writeFileSync(outputPath, JSON.stringify(resultData, null, 2), 'utf8');
    console.log('[WatchlistGenerator] Successfully generated watchlist_latest.json with full date history!');
    console.log('[WatchlistGenerator] Total Trading Sections:', resultData.sections.length);
    console.log('[WatchlistGenerator] Total Fundamental Sections:', resultData.fundamental_sections.length);
    process.exit(0);
    process.exit(0);
} catch (err) {
    console.error('[WatchlistGenerator] Error generating JSON:', err);
    process.exit(1);
}
