// Pengurai kriteria AI Screener: kalimat bahasa Indonesia menjadi filter yang bisa diperiksa dan diubah pembaca.
// Kriteria yang tidak dikenali selalu ditolak, tidak pernah diabaikan diam-diam.
import { num, uang } from '../format.js';

const short=n=>n==null?'–':Math.abs(n)>=1e9?num(n/1e9,2)+' B':Math.abs(n)>=1e6?num(n/1e6,2)+' jt':Math.abs(n)>=1e3?num(n/1e3,1)+' K':num(n,0);
export const SECTORS={'Energy':'Energi','Basic Materials':'Bahan baku','Industrials':'Industri','Consumer Cyclicals':'Konsumer siklikal','Consumer Non-Cyclicals':'Konsumer primer','Healthcare':'Kesehatan','Financials':'Keuangan','Properties & Real Estate':'Properti','Technology':'Teknologi','Infrastructures':'Infrastruktur','Transportation & Logistic':'Transportasi & logistik'};
const fnum=(label,unit='number',note='')=>({label,unit,note});
export const F={
 ai_prob:fnum('Skor AI','number','Peluang (0–100) bahwa return 5 sesi ke depan mengungguli median pasar, dari model yang dilatih pada riwayat harian. Akurasinya ada di kartu Mesin AI.'),
 anomaly:fnum('Skor anomali transaksi','number','Seberapa tidak biasa volume, frekuensi, ukuran lot, antrean, arus asing, gap, dan rentang hari ini dibanding seluruh saham likuid (rata-rata z-score kuadrat). ≥2 = sangat tidak biasa.'),
 similar:{label:'Mirip dengan',unit:'text'},
 pe:fnum('P/E','multiple','Kapitalisasi pasar ÷ laba pemilik induk 4 kuartal terakhir dari laporan keuangan di Terminal, dalam rupiah; hanya laba positif.'),
 pbv:fnum('PBV','multiple','Kapitalisasi pasar ÷ ekuitas pemilik induk dari laporan terakhir di Terminal, dalam rupiah; hanya ekuitas positif.'),
 roe:fnum('ROE','pct','Laba pemilik induk 4 kuartal terakhir ÷ ekuitas laporan terakhir.'),
 npm_ttm:fnum('NPM TTM','pct','Laba pemilik induk TTM ÷ pendapatan TTM; tidak digunakan untuk sektor keuangan.'),
 profit_growth:fnum('Pertumbuhan laba YoY','pct','Laba pemilik induk kumulatif periode terakhir vs periode sama setahun lalu; basis pembanding harus positif.'),
 profit_growth_ttm:fnum('Pertumbuhan laba TTM','pct','TTM terakhir dibanding TTM setahun sebelumnya; hanya pasangan mata uang dan skala yang konsisten.'),
 revenue_growth:fnum('Pertumbuhan pendapatan YoY','pct','Pendapatan kumulatif vs periode yang sama setahun lalu; sektor keuangan dikecualikan.'),
 der:fnum('Utang berbunga / ekuitas','multiple','Hanya utang berbunga yang tersedia, bukan seluruh liabilitas. Sektor keuangan dikecualikan.'),
 price:fnum('Harga','money','Harga penutupan terbaru.'),market_cap:fnum('Kapitalisasi pasar','money','Harga penutupan × jumlah saham tercatat pada tanggal yang sama.'),
 traded_value:fnum('Nilai transaksi','money','Nilai transaksi saham pada sesi terbaru, dalam rupiah.'),
 volume:fnum('Volume','shares','Jumlah lembar diperdagangkan pada sesi terbaru.'),volume_ratio:fnum('Volume / rata-rata 20 sesi','multiple','Volume hari ini ÷ rata-rata 20 sesi sebelumnya; hari ini tidak masuk penyebut.'),
 frequency:fnum('Frekuensi','number','Jumlah transaksi sesi terbaru.'),frequency_ratio:fnum('Frekuensi / rata-rata 20 sesi','multiple','Frekuensi hari ini ÷ rata-rata 20 sesi sebelumnya.'),
 lots_per_trade:fnum('Lot per transaksi','lots','Volume lembar ÷ frekuensi ÷ 100. Rata-rata transaksi, bukan identitas pembeli.'),
 lot_ratio:fnum('Lot/transaksi vs 20 sesi','multiple','Lot per transaksi hari ini dibanding agregat volume/frekuensi 20 sesi sebelumnya.'),
 ma20_gap:fnum('Harga vs MA20','pct','Selisih harga terhadap rata-rata penutupan 20 sesi, termasuk sesi terbaru.'),
 ma60_gap:fnum('Harga vs MA60','pct','Selisih harga terhadap rata-rata penutupan 60 sesi.'),
 ma_trend:fnum('MA20 vs MA60','pct','Selisih rata-rata 20 sesi terhadap rata-rata 60 sesi.'),
 return5:fnum('Return 5 sesi','pct'),return20:fnum('Return 20 sesi','pct'),return63:fnum('Return 63 sesi','pct'),
 range63:fnum('Rentang harga 63 sesi','pct','(Penutupan tertinggi ÷ penutupan terendah − 1) × 100 pada 63 sesi. Ambang sideways dapat diubah.'),
 rsi14:fnum('RSI 14','number','Relative Strength Index 14 sesi (Wilder) dari penutupan harian. <30 jenuh jual, >70 jenuh beli.'),
 volatility20:fnum('Volatilitas 20 sesi','pct','Simpangan baku return harian 20 sesi terakhir.'),
 high63_gap:fnum('Jarak dari tertinggi 63 sesi','pct','Harga ÷ penutupan tertinggi 63 sesi − 1. 0% berarti sedang di titik tertinggi.'),
 low63_gap:fnum('Jarak dari terendah 63 sesi','pct','Harga ÷ penutupan terendah 63 sesi − 1.'),
 turnover:fnum('Turnover harian','pct','Volume hari ini ÷ saham tercatat.'),
 bidoffer:fnum('Antrean bid vs offer','pct','(Bid vol − offer vol) ÷ (bid vol + offer vol) × 100 pada penutupan. Positif = antrean beli lebih tebal.'),
 konsensus:fnum('Skor konsensus screener','number','Jumlah screener Trading yang menandai saham dikurangi screener peringatan pada penutupan yang sama (sama dengan tab Trading).'),
 obv_delta20:fnum('Perubahan OBV 20 sesi','shares','Jumlah signed volume 20 sesi. Perubahan kumulatif, bukan level OBV absolut.'),
 ad_delta20:fnum('Perubahan A/D 20 sesi','shares','Jumlah ((2C−H−L)/(H−L)) × volume selama 20 sesi; high = low memberi kontribusi nol.'),
 foreign_net5_shares:fnum('Neto asing 5 sesi','shares','Foreign buy − sell, dijumlahkan dalam lembar; bukan rupiah.'),
 foreign_net20_shares:fnum('Neto asing 20 sesi','shares','Foreign buy − sell 20 sesi, dalam lembar.'),
 foreign_pct5:fnum('Neto asing / volume 5 sesi','pct','Jumlah neto asing 5 sesi ÷ volume total pada 5 sesi yang sama.'),
 sector:{label:'Sektor',unit:'sector'},sub_industry:{label:'Subindustri',unit:'text'},is_sharia:{label:'Syariah',unit:'bool'},symbol:{label:'Kode saham',unit:'text'}
};
export const PRESETS=[
 {name:'Pilihan model AI',query:'Pilihan AI, nilai transaksi minimal 1 miliar'},
 {name:'AI + asing masuk',query:'Pilihan AI, asing net buy 5 hari, nilai transaksi minimal 1 miliar'},
 {name:'Transaksi tidak biasa',query:'Anomali, nilai transaksi minimal 1 miliar'},
 {name:'Mirip BBCA',query:'Mirip BBCA'},
 {name:'Valuasi & kualitas',query:'PE < 15, ROE > 15%, nilai transaksi minimal 100 juta'},
 {name:'Volume mulai masuk',query:'Harga di atas MA20, volume minimal 1,5x, nilai transaksi minimal 100 juta'},
 {name:'Sideways + OBV',query:'Sideways 3 bulan, OBV naik, frekuensi mengecil, nilai transaksi minimal 100 juta'},
 {name:'Laba TTM tumbuh',query:'Laba TTM tumbuh di atas 20%, PE < 20'},
 {name:'Bank ber-PBV rendah',query:'Bank dengan PBV < 2 dan ROE > 15%'},
 {name:'Asing + tren harga',query:'Asing net buy 5 hari, harga di atas MA20, nilai transaksi minimal 1 miliar'},
 {name:'Breakout 3 bulan',query:'Dekat tertinggi 63 sesi, volume minimal 1,5x, nilai transaksi minimal 1 miliar'},
 {name:'Oversold + akumulasi',query:'RSI < 35, A/D naik, nilai transaksi minimal 500 juta'},
 {name:'Konsensus screener',query:'Masuk konsensus, nilai transaksi minimal 1 miliar'},
 {name:'Tenang & murah',query:'Volatilitas < 2%, PE < 12, ROE > 10%'}
];
export const ops={'<':'<','>':'>','<=':'≤','>=':'≥','=':'=','!=':'≠'};
export function format(key,v){if(v==null||typeof v==='number'&&!Number.isFinite(v))return '–';const unit=F[key]?.unit;if(unit==='money')return uang(v);if(unit==='pct')return num(v,2)+'%';if(unit==='multiple')return num(v,2)+'×';if(unit==='shares')return short(v)+' lbr';if(unit==='lots')return num(v,1)+' lot';if(unit==='bool')return v?'Ya':'Tidak';if(unit==='sector')return SECTORS[v]||v;return typeof v==='string'?v:num(v,Number.isInteger(v)?0:key==='anomaly'?2:1);}
export function validRule(r){return r&&F[r.key]&&Object.hasOwn(ops,r.op)&&(['text','sector'].includes(F[r.key].unit)?typeof r.value==='string'&&r.value.length>0&&r.value.length<100:typeof r.value==='number'&&Number.isFinite(r.value));}
export function uniqueRules(rr){return rr.filter((r,i,a)=>validRule(r)&&a.findIndex(x=>x.key===r.key&&x.op===r.op&&x.value===r.value)===i);}

/** @param stocks baris saham AI Screener @param coverage jumlah saham yang punya tiap data */
export function buatKriteria(stocks,coverage){
const SYMBOLS=new Set(stocks.map(r=>r.symbol)),SIMC={};
function mirip(sym){return SIMC[sym]||=new Set((stocks.find(r=>r.symbol===sym)?.ai?.mirip||[]).map(x=>x[0]));}
function ruleLabel(r){const f=F[r.key];return f.label+' '+ops[r.op]+' '+(f.unit==='sector'?(SECTORS[r.value]||r.value):f.unit==='bool'?(r.value?'Ya':'Tidak'):f.unit==='text'?r.value:format(r.key,r.value));}
function matches(row,r){if(r.key==='similar')return mirip(r.value).has(row.symbol)===(r.op!=='!=');const v=row[r.key];if(v==null||typeof v==='number'&&!Number.isFinite(v))return false;switch(r.op){case '>':return v>r.value;case '>=':return v>=r.value;case '<':return v<r.value;case '<=':return v<=r.value;case '!=':return v!==r.value;default:return v===r.value;}}
const NUM='(-?\\d+(?:[.,]\\d+)?)';
const OP='(>=|<=|>|<|=|minimal|minimum|min\\b|maksimal|maksimum|maks\\b|max\\b|setidaknya|paling sedikit|lebih dari|di\\s*atas|di\\s*bawah|kurang dari|under|over|above|below|paling banyak)';
const UNIT='(?:\\s*(triliun|trilyun|miliar|milyar|juta|ribu|billion|million|jt|rb|tn|tr|bn|t|b|m|k|x|×|kali|lot|lembar|%))?';
function number(s){return Number(String(s).replace(',','.'));}
function unitScale(u){return /^(t|tn|tr|triliun|trilyun)$/.test(u||'')?1e12:/^(b|bn|miliar|milyar|billion)$/.test(u||'')?1e9:/^(m|jt|juta|million)$/.test(u||'')?1e6:/^(rb|ribu|k)$/.test(u||'')?1e3:1;}
function operator(s){if(['>','<','>=','<=','='].includes(s))return s;if(/minimal|minimum|^min$|setidaknya|paling sedikit/.test(s))return '>=';if(/maksimal|maksimum|^maks$|^max$|paling banyak/.test(s))return '<=';return /kurang|bawah|under|below/.test(s)?'<':'>';}
function parse(query){
 const rules=[],notes=[],errors=[];let s=query.toLowerCase().normalize('NFKC').replace(/[–—]/g,'-').replace(/≥/g,'>=').replace(/≤/g,'<=').replace(/\bdiatas\b/g,'di atas').replace(/\bdibawah\b/g,'di bawah');
 if(s.length>700)return{rules,notes,errors:['Batasi pencarian sampai 700 karakter.']};
 if(/\b(atau|or)\b/.test(s))errors.push('Gabungan ATAU belum didukung. Pisahkan pencarian atau gunakan filter sektor. Semua filter saat ini memakai DAN.');
 function add(key,op,value,source='query'){rules.push({key,op,value,source});}
 function take(re,fn){s=s.replace(re,(...args)=>{fn(...args);return ' ';});}
 take(/\b(sektor|subindustri|kode)\s*(!=|=)\s*"([^"]+)"/g,(all,k,op,v)=>{const canonical=k==='kode'?(SYMBOLS.has(v.toUpperCase())?v.toUpperCase():null):k==='sektor'?Object.keys(SECTORS).find(z=>z.toLowerCase()===v.toLowerCase()):stocks.map(z=>z.sub_industry).find(z=>z&&z.toLowerCase()===v.toLowerCase());if(canonical)add(k==='sektor'?'sector':k==='kode'?'symbol':'sub_industry',op,canonical);else errors.push('Sektor/subindustri tidak tersedia: '+v);});
 const specs=[
 ['profit_growth_ttm','(?:pertumbuhan\\s+laba(?:\\s+bersih)?\\s+ttm|(?:laba(?:\\s+bersih)?\\s+ttm)(?:\\s*(?:tumbuh|growth|naik))?)'],
 ['profit_growth','(?:pertumbuhan\\s+laba(?:\\s+bersih)?|laba(?:\\s+bersih)?\\s*(?:tumbuh|growth|naik))'],
 ['revenue_growth','(?:pertumbuhan\\s+(?:revenue|pendapatan)|(?:revenue|pendapatan)\\s*(?:tumbuh|growth|naik))'],
 ['foreign_pct5','(?:neto\\s+asing\\s*[/]\\s*volume\\s*5\\s*(?:sesi|hari))'],
 ['npm_ttm','(?:npm(?:\\s+ttm)?|net\\s+profit\\s+margin|mar(?:gin|jin)(?:\\s+laba(?:\\s+bersih)?)?)'],
 ['pe','(?:p\\s*[/]\\s*e|p\\s*e|per)\\b'],['pbv','pbv\\b'],['roe','roe\\b'],['der','(?:der|utang\\s+berbunga\\s*[/]\\s*ekuitas)\\b'],
 ['ma20_gap','harga\\s+vs\\s+ma20'],['ma60_gap','harga\\s+vs\\s+ma60'],['ma_trend','ma20\\s+vs\\s+ma60'],
 ['obv_delta20','obv'],['ad_delta20','a\\s*[/]\\s*d'],['foreign_net5_shares','neto\\s+asing\\s+5\\s+(?:sesi|hari)'],['foreign_net20_shares','neto\\s+asing\\s+20\\s+(?:sesi|hari)'],['lot_ratio','rasio\\s+lot'],
 ['market_cap','(?:kapitalisasi(?:\\s+pasar)?|market\\s*cap|mcap)'],['traded_value','(?:nilai\\s+transaksi(?:\\s+harian)?|nilai\\s+harian|transaksi\\s+harian|value)'],
 ['ai_prob','(?:skor|peluang|probabilitas)\\s+ai'],['anomaly','(?:skor\\s+)?anomali'],['rsi14','rsi(?:\\s*14)?'],['volatility20','(?:volatilitas|volatility)(?:\\s+(?:20\\s*(?:sesi|hari)|harian))?'],['high63_gap','jarak\\s+(?:dari\\s+)?(?:high|tertinggi)(?:\\s+63\\s*sesi)?'],['low63_gap','jarak\\s+(?:dari\\s+)?(?:low|terendah)(?:\\s+63\\s*sesi)?'],['turnover','(?:turnover|perputaran)'],['bidoffer','(?:antrean|bid\\s*(?:vs|/)\\s*offer|bid-offer)'],['konsensus','(?:skor\\s+)?konsensus'],
 ['price','harga(?:\\s+saham)?'],['frequency_ratio','(?:rasio\\s+frekuensi|frekuensi\\s*[/]\\s*(?:20\\s*(?:sesi|hari)|rata-rata))'],
 ['frequency','(?:frekuensi|frequensi|frequency|freq)'],['lots_per_trade','(?:lot\\s+per\\s+transaksi|lot\\s*[/]\\s*transaksi|rata-rata\\s+lot)'],
 ['volume_ratio','volume(?:\\s+harian)?'],['return5','return\\s+5\\s*(?:sesi|hari)'],['return20','return\\s+20\\s*(?:sesi|hari)'],['return63','return\\s+63\\s*(?:sesi|hari)'],
 ['range63','(?:rentang(?:\\s+high-low)?(?:\\s+(?:3\\s+bulan|63\\s+sesi))?)']
 ];
 for(const [key,alias] of specs){const re=new RegExp('\\b'+alias+'\\s*(?:nya\\s*)?'+OP+'\\s*(?:rp\\.?\\s*)?'+NUM+UNIT+'(?![a-z0-9])','g');take(re,(all,op,raw,u)=>{
  let value=number(raw),k=key;u=(u||'').toLowerCase();
  if(['traded_value','market_cap','price'].includes(key)){if(u&&unitScale(u)===1&&u!=='')errors.push('Gunakan juta, miliar, atau triliun untuk '+F[key].label.toLowerCase()+'.');if(u==='m')notes.push('M dibaca juta. Untuk miliar, tulis B atau miliar.');value*=unitScale(u);}
  if(key==='volume_ratio'){
   if(u==='lot'||u==='lembar'||unitScale(u)>1){k='volume';value*=u==='lot'?100:unitScale(u);}
   else if(value>100&&u!=='x'&&u!=='×'&&u!=='kali')errors.push('Untuk volume absolut, tulis satuan lembar atau lot; untuk rasio tulis misalnya volume > 1,5x.');
  }
  if(key==='frequency'&&['x','×','kali'].includes(u))k='frequency_ratio';
  if(key==='lots_per_trade'&&u==='lembar')value/=100;
  if(['foreign_net5_shares','foreign_net20_shares','obv_delta20','ad_delta20'].includes(k)){if(!['','lembar','lot','ribu','rb','k','juta','jt','m','miliar','b'].includes(u))errors.push('Neto asing dan aliran volume memakai lembar, bukan nilai rupiah.');value*=u==='lot'?100:unitScale(u);}
  add(k,operator(op),value);
 });}
 take(/(?:harga\s+)?(?:di\s+)?(atas|bawah)\s+(?:sma|ma)\s*(20|60)\b/g,(all,dir,n)=>add('ma'+n+'_gap',dir==='atas'?'>':'<',0));
 take(/(?:sma|ma)\s*20\s*(>|<|di\s+atas|di\s+bawah)\s*(?:sma|ma)\s*60/g,(all,dir)=>add('ma_trend',dir==='>'||dir.includes('atas')?'>':'<',0));
 take(/\b(?:obv)\s*(naik|turun|positif|negatif)\b(?:\s*(?:selama|dalam)?\s*20\s*(?:sesi|hari))?/g,(all,dir)=>add('obv_delta20',/naik|positif/.test(dir)?'>':'<',0));
 take(/\b(?:a\s*\/\s*d(?:\s+line)?|ad\s*line|accumulation\s*distribution)\s*(naik|turun|positif|negatif)\b(?:\s*20\s*(?:sesi|hari))?/g,(all,dir)=>add('ad_delta20',/naik|positif/.test(dir)?'>':'<',0));
 take(/\b(?:asing\s+(?:net\s+buy|beli\s+bersih)|net\s+buy\s+asing)(?:\s+(5|20)\s*(?:hari|sesi))?\b/g,(all,n)=>add('foreign_net'+(n||5)+'_shares','>',0));
 take(/\b(?:asing\s+(?:net\s+sell|jual\s+bersih)|net\s+sell\s+asing)(?:\s+(5|20)\s*(?:hari|sesi))?\b/g,(all,n)=>add('foreign_net'+(n||5)+'_shares','<',0));
 take(/\bfre(?:k|q)u?ensi\s+(?:kecil|mengecil|turun|mengering)\b/g,()=>{add('frequency_ratio','<',.8);notes.push('Frekuensi mengecil diartikan <0,80× rata-rata 20 sesi. Ambang bisa diubah.');});
 take(/\bvolume\s+(?:besar|melonjak|naik\s+tajam)\b/g,()=>{add('volume_ratio','>=',1.5);notes.push('Volume besar diartikan ≥1,50× rata-rata 20 sesi sebelumnya.');});
 take(/\blot\s+besar\b/g,()=>{add('lots_per_trade','>=',25);notes.push('Lot besar diartikan rata-rata ≥25 lot per transaksi; bukan bukti identitas pembeli.');});
 take(/\bsideways(?:\s*(?:selama|dalam|sekitar))?(?:\s*(?:3\s*bulan|63\s*sesi))?\b/g,()=>{if(!rules.some(x=>x.key==='range63'))add('range63','<=',20);notes.push('Sideways memakai rentang harga penutupan 63 sesi ≤20%, kecuali Anda menentukan batas rentang sendiri.');});
 take(/\b(?:mirip|seperti|serupa|sejenis)\s+(?:dengan\s+)?(?:saham\s+)?([a-z]{4})\b/g,(all,t)=>{const T=t.toUpperCase();if(SYMBOLS.has(T)){add('similar','=',T);notes.push('Mirip '+T+' = 20 saham dengan pola teknikal dan aliran transaksi terdekat menurut model.');}else errors.push('Kode '+T+' tidak ada di daftar.');});
 take(/\b(?:pilihan|rekomendasi|favorit|top|unggulan)\s+(?:model\s+)?ai\b|\bskor\s+ai\s+tinggi\b/g,()=>{add('ai_prob','>=',55);notes.push('Pilihan AI diartikan skor AI ≥ 55 (peluang model mengungguli pasar 5 sesi).');});
 take(/\b(?:anomali|tidak\s+biasa|janggal|aneh)\b/g,()=>{add('anomaly','>=',1.5);notes.push('Anomali diartikan skor anomali transaksi ≥ 1,5.');});
 take(/\brsi\s*(?:14\s*)?(?:oversold|jenuh\s+jual)\b|\b(?:oversold|jenuh\s+jual)\b/g,()=>{add('rsi14','<',30);notes.push('Oversold diartikan RSI 14 < 30.');});
 take(/\brsi\s*(?:14\s*)?(?:overbought|jenuh\s+beli)\b|\b(?:overbought|jenuh\s+beli)\b/g,()=>{add('rsi14','>',70);notes.push('Overbought diartikan RSI 14 > 70.');});
 take(/\b(?:dekat|mendekati|di\s+dekat)\s+(?:high|tertinggi|puncak)(?:\s+(?:63\s*sesi|3\s*bulan))?\b/g,()=>{add('high63_gap','>=',-5);notes.push('Dekat tertinggi diartikan harga maksimal 5% di bawah penutupan tertinggi 63 sesi.');});
 take(/\b(?:breakout|tembus\s+(?:high|tertinggi))(?:\s+(?:63\s*sesi|3\s*bulan))?\b/g,()=>{add('high63_gap','>=',0);notes.push('Breakout diartikan penutupan hari ini menjadi penutupan tertinggi 63 sesi.');});
 take(/\b(?:masuk|lolos)\s+konsensus\b/g,()=>{add('konsensus','>=',3);notes.push('Masuk konsensus diartikan skor konsensus screener ≥ +3.');});
 take(/\b(?:bid\s+(?:tebal|kuat)|antrean\s+beli(?:\s+(?:tebal|kuat))?)\b/g,()=>{add('bidoffer','>=',30);notes.push('Antrean beli tebal diartikan bid vs offer ≥ +30.');});
 take(/\b(?:volatilitas\s+rendah|tidak\s+liar|tenang)\b/g,()=>{add('volatility20','<=',2);notes.push('Volatilitas rendah diartikan simpangan baku return harian 20 sesi ≤ 2%.');});
 take(/\b(?:non[-\s]?syariah|bukan\s+syariah)\b/g,()=>add('is_sharia','=',0));
 take(/\bsyariah\b/g,()=>add('is_sharia','=',1));
 take(/\b(?:tanpa|kecuali|hindari|bukan)\s+(?:saham\s+)?(?:bank|perbankan)\b/g,()=>add('sub_industry','!=','Banks'));
 take(/\b(?:bank|perbankan|banks)\b/g,()=>add('sub_industry','=','Banks'));
 const sectorAliases=[['Consumer Non-Cyclicals','konsumer\\s+(?:primer|non[- ]?siklikal)|consumer\\s+non[- ]?cyclicals'],['Consumer Cyclicals','konsumer\\s+siklikal|consumer\\s+cyclicals'],['Basic Materials','bahan\\s+baku|barang\\s+baku|basic\\s+materials'],['Energy','energi|energy'],['Industrials','perindustrian|industrials|industri'],['Healthcare','kesehatan|healthcare'],['Financials','keuangan|financials'],['Properties & Real Estate','properti|real\\s+estate'],['Technology','teknologi|technology'],['Infrastructures','infrastruktur|infrastructures'],['Transportation & Logistic','transportasi(?:\\s*(?:dan|&)\\s*logistik)?|logistik']];
 for(const [val,alias] of sectorAliases)take(new RegExp('\\b(?:sektor\\s+)?(?:'+alias+')\\b','g'),()=>add('sector','=',val));
 for(const tk of SYMBOLS){const re=new RegExp('\\b'+tk.toLowerCase()+'\\b','g');if(re.test(s)){s=s.replace(re,' ');add('symbol','=',tk);}}
 // Remove only harmless grammar, never unknown criteria.
 s=s.replace(/rata[-\s]rata\s*(?:20\s*(?:hari|sesi))?(?:\s*sebelumnya)?/g,' ').replace(/\b(?:cari|carikan|tolong|bantu|pilih|saring|screening|screen|screener|tampilkan|saham|emiten|yang|dan|dengan|serta|punya|memiliki|rasio|untuk|sektor|juga|saja|aja|dong|yaa|ya|nya|harian|yoy)\b/g,' ').replace(/[,;:.%&()\n]/g,' ').replace(/\s+/g,' ').trim();
 if(s)errors.push('Bagian ini belum terbaca: “'+s+'”. Hapus atau ubah menjadi filter yang tersedia. Kriteria tersebut tidak akan diabaikan.');
 if(!rules.length&&!errors.length)errors.push('Tulis minimal satu kriteria, misalnya PE < 15 atau harga di atas MA20.');
 for(const r of rules){if(F[r.key]&&coverage[r.key]===0)errors.push('Data '+F[r.key].label+' belum tersedia. Hapus filter atau pilih metrik lain.');}
 if(!rules.some(r=>r.key==='traded_value')){add('traded_value','>=',1e8,'default');notes.push('Nilai transaksi minimal Rp100 juta ditambahkan sebagai batas awal; bisa dihapus.');}
 return {rules:uniqueRules(rules),notes:[...new Set(notes)],errors:[...new Set(errors)]};
}
function ruleQuery(r){
 const names={pe:'PE',pbv:'PBV',roe:'ROE',npm_ttm:'NPM TTM',profit_growth:'laba tumbuh',profit_growth_ttm:'laba TTM tumbuh',revenue_growth:'pendapatan tumbuh',der:'DER',price:'harga',market_cap:'kapitalisasi pasar',traded_value:'nilai transaksi',volume:'volume',volume_ratio:'volume',frequency:'frekuensi',frequency_ratio:'frekuensi',lots_per_trade:'lot per transaksi',lot_ratio:'rasio lot',ma20_gap:'harga vs MA20',ai_prob:'skor AI',anomaly:'skor anomali',rsi14:'RSI',volatility20:'volatilitas',high63_gap:'jarak dari tertinggi',low63_gap:'jarak dari terendah',turnover:'turnover',bidoffer:'antrean',konsensus:'skor konsensus',ma60_gap:'harga vs MA60',ma_trend:'MA20 vs MA60',return5:'return 5 sesi',return20:'return 20 sesi',return63:'return 63 sesi',range63:'rentang 63 sesi',obv_delta20:'OBV',ad_delta20:'A/D',foreign_net5_shares:'neto asing 5 sesi',foreign_net20_shares:'neto asing 20 sesi',foreign_pct5:'neto asing / volume 5 sesi'};
 if(r.key==='sector'||r.key==='sub_industry')return (r.key==='sector'?'sektor':'subindustri')+' '+r.op+' "'+r.value+'"';
 if(r.key==='is_sharia')return (r.op==='='?r.value:!r.value)?'syariah':'bukan syariah';
 if(r.key==='symbol')return 'kode '+r.op+' "'+r.value+'"';
 if(r.key==='similar')return 'mirip '+r.value;
 const unit=F[r.key].unit,tail=unit==='pct'?'%':unit==='multiple'?'x':unit==='shares'?' lembar':unit==='lots'?' lot':'';
 return (names[r.key]||F[r.key].label)+' '+r.op+' '+String(r.value).replace('.',',')+tail;
}
return {parse,matches,ruleLabel,ruleQuery};
}
