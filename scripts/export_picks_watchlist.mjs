import fs from 'node:fs';
import path from 'node:path';
import { createHash } from 'node:crypto';

// Offline exporter: never decode the full history inside an MCP HTTP request.
const [input, output, origin = 'demo', revision = 'unknown'] = process.argv.slice(2);
if (!input || !output || !['demo', 'live_reference'].includes(origin)) {
  throw new Error('Usage: node scripts/export_picks_watchlist.mjs INPUT OUTPUT demo|live_reference [revision]');
}
const raw = fs.readFileSync(input);
const snapshot = JSON.parse(raw);
const hash = createHash('sha256').update(raw).digest('hex');
const sessions = { ...snapshot.history };
const validDate = (date) => /^\d{4}-\d{2}-\d{2}$/.test(date);
if (!validDate(snapshot.trade_date)) throw new Error('Invalid snapshot date');
sessions[snapshot.trade_date] ??= snapshot;
fs.mkdirSync(output, { recursive: true });
const write = (name, data) => {
  const target = path.join(output, name);
  const tmp = `${target}.${process.pid}.tmp`;
  fs.writeFileSync(tmp, JSON.stringify(data));
  fs.renameSync(tmp, target);
};
const dates = [];
const archiveDir = path.join(output, 'archive');
fs.mkdirSync(archiveDir, { recursive: true });
for (const [date, session] of Object.entries(sessions)) {
  if (!validDate(date) || session.trade_date !== date) throw new Error(`Invalid session: ${date}`);
  const { sections, consensus, next_session } = session;
  const fundamental_sections = origin === 'demo' ? (session.fundamental_sections ?? (date === snapshot.trade_date ? snapshot.fundamental_sections : undefined)) : undefined;
  write(`${date}.json`, {
    trade_date: date, next_session, sections, consensus, fundamental_sections,
    provenance: { origin, snapshot_id: hash, engine: snapshot.engine ?? null, generated_at: snapshot.generated_at ?? null,
      definitions_sha256: snapshot.definitions_sha256 ?? null,
      revision, bid_offer_method: origin === 'live_reference' ? 'ohlc_proxy' : 'baseline_or_missing' },
  });
  // Preserve first imported consensus for each date; never overwrite it with a later recalculation.
  const archive = path.join(archiveDir, `${date}.json`);
  if (!fs.existsSync(archive) && ['active4', 'active3', 'removed'].every(group => Array.isArray(consensus?.[group]))) {
    const groups = Object.fromEntries(['active4', 'active3', 'removed'].map(group => [group, (consensus[group] ?? []).map(({ outcome_next, outcome_now, ...card }) => card)]));
    const tmp = `${archive}.${process.pid}.tmp`;
    fs.writeFileSync(tmp, JSON.stringify({ trade_date: date, consensus: groups, provenance: { origin, snapshot_id: hash, generated_at: snapshot.generated_at ?? null, engine: snapshot.engine ?? null, archive_kind: 'first_imported_snapshot' } }));
    try { fs.linkSync(tmp, archive); } catch (error) { if (error.code !== 'EEXIST') throw error; } finally { fs.unlinkSync(tmp); }
  }
  dates.push(date);
}
// Publish last. Readers reject mismatched snapshot IDs during replacement.
write('index.json', { snapshot_id: hash, origin, dates });
console.log(JSON.stringify({ origin, snapshot_id: hash, sessions: dates.length }));