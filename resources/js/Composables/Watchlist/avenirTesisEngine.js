
/* Tesis & Forecast: setiap saham konsensus dibuatkan tesis teknikal lengkap dan
   forecast 10 hari bursa dari analog historis. Terpisah dari tab Trading.
   Aturan tanpa melihat masa depan: forecast pada hari `at` hanya memakai kejadian
   analog yang hasil 10 sesinya sudah diketahui pada hari `at` (i + 10 <= at). */
export function createAvenirTesisEngine(U, picksEngine, hostEl) {
'use strict';
const E=U.e,N=U.days.length,H=10,K=80,MINI=60;
const VALID=x=>typeof x==='number'&&Number.isFinite(x);
const esc=s=>String(s??'').replace(/[&<>"']/g,k=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[k]));
const rp=x=>VALID(x)?Math.round(x).toLocaleString('id-ID'):'–';
const dec=(x,d=2)=>VALID(x)?x.toLocaleString('id-ID',{minimumFractionDigits:d,maximumFractionDigits:d}):'–';
const pct=(x,d=2)=>VALID(x)?(x>0?'+':x<0?'−':'')+dec(Math.abs(x),d)+'%':'–';
const MON=['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
const dLong=s=>{const [y,m,d]=s.split('-').map(Number);return d+' '+MON[m-1]+' '+y;};
const dShort=s=>{const [,m,d]=s.split('-');return d+'/'+m;};
function tick(p){return p<200?1:p<500?2:p<2000?5:p<5000?10:25;}
const rnd=p=>{const t=tick(p);return Math.round(p/t)*t;};
const quant=(arr,q)=>{if(!arr.length)return null;const a=[...arr].sort((x,y)=>x-y),pos=(a.length-1)*q,lo=Math.floor(pos),hi=Math.ceil(pos);return a[lo]+(a[hi]-a[lo])*(pos-lo);};

/* ---------- Indikator per saham (dihitung sekali) ---------- */
const SER=new Map();
function series(sym){
 if(SER.has(sym))return SER.get(sym);
 const e=E[sym];if(!e)return null;
 const n=e.c.length,c=new Array(n),o=new Array(n),h=new Array(n),l=new Array(n),live=new Array(n);
 let last=null;
 for(let i=0;i<n;i++){
  const x=e.c[i]>0?e.c[i]:null;live[i]=!!(x&&e.h[i]>0&&e.l[i]>0&&(e.v[i]||0)>0);
  if(x)last=x;c[i]=last;
  o[i]=e.o[i]>0?e.o[i]:last;h[i]=e.h[i]>0?e.h[i]:last;l[i]=e.l[i]>0?e.l[i]:last;
 }
 const sma=p=>{const out=new Array(n).fill(null);let s=0,k=0;for(let i=0;i<n;i++){if(c[i]==null){k=0;s=0;continue;}s+=c[i];k++;if(k>p){s-=c[i-p];k=p;}if(k===p)out[i]=s/p;}return out;};
 const ema=(a,p)=>{const k=2/(p+1),out=new Array(n).fill(null);let v=null;for(let i=0;i<n;i++){if(a[i]==null){out[i]=v;continue;}v=v==null?a[i]:a[i]*k+v*(1-k);out[i]=v;}return out;};
 const ma20=sma(20),ma60=sma(60),ma10=sma(10);
 const e12=ema(c,12),e26=ema(c,26),macd=e12.map((x,i)=>x!=null&&e26[i]!=null?x-e26[i]:null),sig=ema(macd,9),hist=macd.map((x,i)=>x!=null&&sig[i]!=null?x-sig[i]:null);
 const rsi=new Array(n).fill(null);{let g=0,ls=0,k=0;for(let i=1;i<n;i++){if(c[i]==null||c[i-1]==null)continue;const d=c[i]-c[i-1];k++;if(k<=14){g+=Math.max(d,0)/14;ls+=Math.max(-d,0)/14;if(k===14)rsi[i]=ls===0?100:100-100/(1+g/ls);continue;}g=(g*13+Math.max(d,0))/14;ls=(ls*13+Math.max(-d,0))/14;rsi[i]=ls===0?100:100-100/(1+g/ls);}}
 const atr=new Array(n).fill(null);{let a=null,k=0;for(let i=1;i<n;i++){if(c[i-1]==null||h[i]==null)continue;const tr=Math.max(h[i]-l[i],Math.abs(h[i]-c[i-1]),Math.abs(l[i]-c[i-1]));k++;a=a==null?tr:k<=14?(a*(k-1)+tr)/k:(a*13+tr)/14;if(k>=14)atr[i]=a;}}
 const ratio=(arr)=>{const out=new Array(n).fill(null);for(let i=0;i<n;i++){let s=0,k=0;for(let j=Math.max(0,i-19);j<=i;j++)if((arr[j]||0)>0){s+=arr[j];k++;}if(k>=10&&(arr[i]||0)>0)out[i]=arr[i]/(s/k);}return out;};
 const vr=ratio(e.v),fr=ratio(e.f||[]);
 const out={sym,name:e.n,c,o,h,l,live,v:e.v,f:e.f||[],val:e.val,fn:e.fn||[],bo:e.bo||[],ma10,ma20,ma60,macd,sig,hist,rsi,atr,vr,fr};
 SER.set(sym,out);return out;
}

/* ---------- Fitur analog ---------- */
const FEAT_NAMES=['ret5','ret20','jarakMA20','jarakMA60','rsi','macdHist','volume','atr','posisi20'];
function features(s,i){
 if(i<MINI||!s.live[i])return null;
 const c=s.c;if(!(c[i]>0&&c[i-5]>0&&c[i-20]>0)||s.ma60[i]==null||s.rsi[i]==null||s.hist[i]==null||s.atr[i]==null)return null;
 let mx=-Infinity,mn=Infinity;for(let j=i-19;j<=i;j++){mx=Math.max(mx,s.h[j]);mn=Math.min(mn,s.l[j]);}
 return [c[i]/c[i-5]-1,c[i]/c[i-20]-1,c[i]/s.ma20[i]-1,c[i]/s.ma60[i]-1,s.rsi[i]/100,s.hist[i]/c[i],Math.log(Math.max(.1,Math.min(10,s.vr[i]||1))),s.atr[i]/c[i],mx>mn?(c[i]-mn)/(mx-mn):.5];
}
let BANK=null;
function bank(){
 if(BANK)return BANK;
 const rows=[],thr=window.AMBANG_NILAI||1e9;
 for(const sym of Object.keys(E)){
  const s=series(sym);
  for(let i=MINI;i+H<N;i++){
   if(((s.val[i]||0)*1e6)<thr)continue;
   const x=features(s,i);if(!x)continue;
   let ok=true,mx=-Infinity,mn=Infinity;for(let j=i+1;j<=i+H;j++){if(!(E[sym].c[j]>0)){ok=false;break;}mx=Math.max(mx,s.h[j]);mn=Math.min(mn,s.l[j]);}
   if(!ok)continue;
   rows.push({sym,i,x,fwd:s.c[i+H]/s.c[i]-1,up:mx/s.c[i]-1,dn:mn/s.c[i]-1});
  }
 }
 /* return pasar per hari (rata-rata semua sampel likuid hari itu) untuk varian excess */
 const mk=new Map();for(const r of rows){const a=mk.get(r.i)||[0,0];a[0]+=r.fwd;a[1]++;mk.set(r.i,a);}
 for(const r of rows){const a=mk.get(r.i);r.mkt=a[0]/a[1];r.ex=r.fwd-r.mkt;}
 BANK=rows;BANK.mk=mk;return rows;
}
const FC=new Map(),CFG={k:K,vol:true,widen:1.65,target:'excess'};
function forecast(sym,at){
 const key=sym+':'+at+':'+CFG.k+':'+CFG.vol+':'+CFG.widen+':'+CFG.target;if(FC.has(key))return FC.get(key);
 const s=series(sym),q=features(s,at);if(!q)return null;
 const pool=bank().filter(r=>r.i+H<=at);if(pool.length<CFG.k*3)return null;
 const m=q.length,mu=new Array(m).fill(0),sd=new Array(m).fill(0);
 for(const r of pool)for(let k=0;k<m;k++)mu[k]+=r.x[k]/pool.length;
 for(const r of pool)for(let k=0;k<m;k++)sd[k]+=(r.x[k]-mu[k])**2/pool.length;
 for(let k=0;k<m;k++)sd[k]=Math.sqrt(sd[k])||1;
 const scored=pool.map(r=>{let d=0;for(let k=0;k<m;k++)d+=((r.x[k]-q[k])/sd[k])**2;return {r,d:Math.sqrt(d)+(r.sym===sym?-.15:0)};}).sort((a,b)=>a.d-b.d).slice(0,CFG.k);
 /* Kisaran dilebarkan 1,65x terhadap median: tanpa itu hanya ~42% realisasi masuk kisaran 20–80
    pada uji 40 hari, karena analog dari hari yang sama saling berkorelasi. Dengan 1,65x ~62%. */
 /* Return analog diskalakan ke volatilitas saham yang diproyeksikan (ATR% saham ini / ATR% analog). */
 const qa=q[7],sc=z=>CFG.vol?Math.max(.4,Math.min(2.5,qa/z.r.x[7])):1;
 const fw=scored.map(z=>(CFG.target==='excess'?z.r.ex:z.r.fwd)*sc(z)),c=s.c[at];
 const med=quant(fw,.5),w=CFG.widen,qq=p=>med+(quant(fw,p)-med)*w;
 const out={n:scored.length,self:scored.filter(z=>z.r.sym===sym).length,
  med,p10:qq(.1),p20:qq(.2),p80:qq(.8),p90:qq(.9),
  pUp:fw.filter(x=>x>0).length/fw.length,ups:scored.map(z=>z.r.up*sc(z)),dns:scored.map(z=>z.r.dn*sc(z)),fws:fw,
  analogs:scored.slice(0,6).map(z=>({sym:z.r.sym,date:U.days[z.r.i],fwd:z.r.ex})),close:c};
 out.proj=c*(1+out.med);out.lo=c*(1+out.p20);out.hi=c*(1+out.p80);
 const half=(out.p80-out.p20)/2||1e-9,sep=Math.abs(out.med)/half,edge=Math.abs(out.pUp-.5);
 /* Ambang ketat: pada uji 40 sesi, tingkat konviksi longgar tidak membedakan akurasi arah. */
 out.conviction=edge>=.35&&sep>=.6?'Tinggi':edge>=.2&&sep>=.35?'Sedang':'Rendah';
 /* Bias dari 4 cek teknikal: close vs MA20, close vs MA60, histogram MACD, net asing 5 sesi.
    Analog dulu dipakai sebagai bias, tapi bank analog Jun–Des 2026 rata-rata turun 5% per 10 sesi
    sehingga hampir semua saham jadi Bearish. Pada uji 40 sesi, aturan teknikal ini tepat arah 54%
    terhadap pasar (analog lama 43%); Bullish rata-rata mengalahkan pasar +4,3%.
    Proyeksi kini return relatif terhadap rata-rata saham likuid (netral terhadap arah pasar). */
 {let f5=0;for(let j=Math.max(0,at-4);j<=at;j++)f5+=s.fn[j]||0;
  const ck=[s.ma20[at]!=null?(c>s.ma20[at]?1:-1):0,s.ma60[at]!=null?(c>s.ma60[at]?1:-1):0,s.hist[at]!=null?(s.hist[at]>0?1:-1):0,f5>0?1:f5<0?-1:0];
  out.tech=ck.reduce((a,b)=>a+b,0);out.techUp=ck.filter(x=>x>0).length;}
 out.bias=out.tech>=3?'Bullish':out.tech<=-3?'Bearish':'Netral';
 {const agree=out.bias==='Bullish'?out.med>0&&out.pUp>=.55?2:out.med>0?1:0:out.bias==='Bearish'?out.med<0&&out.pUp<=.45?2:out.med<0?1:0:0;
  out.conviction=out.bias==='Netral'?'Rendah':agree===2&&Math.abs(out.tech)===4?'Tinggi':agree>=1?'Sedang':'Rendah';}
 FC.set(key,out);return out;
}
/* ---------- Level: swing pivot + rata-rata bergerak ---------- */
function levels(s,at){
 const c=s.c[at],a=s.atr[at]||c*.02,res=[],sup=[];
 for(let j=Math.max(3,at-60);j<=at-2;j++){
  let isH=true,isL=true;for(let k=j-3;k<=Math.min(at,j+3);k++){if(k===j)continue;if(s.h[k]>s.h[j])isH=false;if(s.l[k]<s.l[j])isL=false;}
  if(isH&&s.h[j]>c*1.003)res.push(s.h[j]);if(isL&&s.l[j]<c*.997)sup.push(s.l[j]);
 }
 sup.push(s.l[at]<c*.997?s.l[at]:null);
 for(const m of [s.ma20[at],s.ma60[at]])if(m&&m<c*.997)sup.push(m);else if(m&&m>c*1.003)res.push(m);
 const pick=(arr,dir)=>{const xs=arr.filter(VALID).sort((x,y)=>dir*(x-y)),out=[];for(const x of xs){if(!out.length||Math.abs(x-out[out.length-1])>=.5*a)out.push(x);if(out.length===2)break;}return out;};
 const R=pick(res,1),S=pick(sup,-1);
 while(R.length<2)R.push((R.length?R[R.length-1]:c)+a*(R.length?1:1.2));
 while(S.length<2)S.push((S.length?S[S.length-1]:c)-a*(S.length?1:1.2));
 return {r1:rnd(R[0]),r2:rnd(R[1]),s1:rnd(S[0]),s2:rnd(S[1]),atr:a};
}

/* ---------- Struktur ---------- */
function structure(s,at){
 const c=s.c[at],m20=s.ma20[at],m60=s.ma60[at],r5=c/s.c[at-5]-1;
 let hh=-Infinity;for(let j=at-20;j<at;j++)hh=Math.max(hh,s.h[j]);
 const up=m20>m60;
 if(c>m20&&up){if(c>=hh)return {k:'BREAKOUT',d:'penembusan di atas puncak 20 sesi',t:'breakout dalam tren naik'};if(r5<0)return {k:'PULLBACK',d:'koreksi terukur dalam tren naik',t:'pullback dalam tren naik'};return {k:'TREN NAIK',d:'kelanjutan tren naik',t:'kelanjutan tren naik'};}
 if(c>m20&&!up)return {k:'PEMULIHAN',d:'upaya pemulihan di atas MA20 saat MA20 masih di bawah MA60',t:'pemulihan menuju MA60'};
 if(c<m20&&c>m60)return {k:'KOREKSI',d:'koreksi di bawah MA20 namun masih di atas MA60',t:'koreksi yang tertahan MA60'};
 if(c<m20&&c<m60)return {k:'TREN TURUN',d:'tekanan di bawah MA20 dan MA60',t:'pantulan dari tren turun'};
 return {k:'KONSOLIDASI',d:'pergerakan mendatar di sekitar rata-rata',t:'konsolidasi'};
}

/* ---------- Rakitan tesis ---------- */
function build(item,at){
 const sym=item.symbol,s=series(sym);if(!s)return null;
 const fc=forecast(sym,at),lv=levels(s,at),st=structure(s,at);
 const c=s.c[at],prev=s.c[at-1],chg=prev?100*(c/prev-1):0,hl=s.h[at]-s.l[at],pos=hl>0?(c-s.l[at])/hl:.5;
 const hist=s.hist[at],histP=s.hist[at-1],rsi=s.rsi[at],vr=s.vr[at]||0,fr=s.fr[at]||0;
 const fn5=s.fn.slice(at-4,at+1).reduce((a,b)=>a+(b||0),0);
 const names=item.positive.map(p=>p.name);
 const T={sym,name:s.name,at,date:U.days[at],c,chg,pos,hist,histP,rsi,vr,fr,fn5,bo:s.bo[at],lv,st,fc,item,names,ma20:s.ma20[at],ma60:s.ma60[at],low:s.l[at],high:s.h[at]};
 T.summary=summaryText(T);T.outlook=outlookText(T);T.closing=closingText(T);
 T.pros=prosList(T);T.cons=consList(T);
 return T;
}
const join=a=>a.length<=1?(a[0]||''):a.slice(0,-1).join(', ')+' dan '+a[a.length-1];
function summaryText(T){
 const t=[];
 const tested=T.chg<0?`setelah menguji Rp${rp(T.low)}`:`setelah sempat menyentuh Rp${rp(T.high)}`;
 t.push(`${T.sym} ditutup Rp${rp(T.c)} (${pct(T.chg)}) ${tested}.`);
 if(T.names.length)t.push(`${join(T.names.slice(0,3))} menunjukkan ${T.st.d}.`);else t.push(`Struktur harga menunjukkan ${T.st.d}.`);
 const above20=T.c>T.ma20,above60=T.c>T.ma60;
 t.push(above20&&above60?`Harga masih di atas MA20/60 (Rp${rp(T.ma20)}/Rp${rp(T.ma60)}).`:!above20&&!above60?`Harga berada di bawah MA20/60 (Rp${rp(T.ma20)}/Rp${rp(T.ma60)}).`:`Harga ${above20?'di atas':'di bawah'} MA20 (Rp${rp(T.ma20)}) dan ${above60?'di atas':'di bawah'} MA60 (Rp${rp(T.ma60)}).`);
 const vR=Math.round(T.vr*100)/100,flow=vR<.7&&T.chg<0?'belum menunjukkan tekanan jual meluas':vR>=1.5&&T.chg<0?'menandakan tekanan jual yang nyata':vR>=1.5&&T.chg>=0?'mengonfirmasi minat beli':vR<.7?'menunjukkan partisipasi yang tipis':'masih di kisaran normal';
 t.push(`Volume ${dec(T.vr)}× dan frekuensi ${dec(T.fr)}× ${flow}.`);
 const mac=T.hist>0?(T.hist<T.histP?`histogram MACD menyusut ke +${dec(T.hist)}`:`histogram MACD melebar ke +${dec(T.hist)}`):(T.hist>T.histP?`histogram MACD masih negatif tetapi menyempit ke ${dec(T.hist)}`:`histogram MACD makin negatif ke ${dec(T.hist)}`);
 const conflict=(T.rsi>=50)!==(T.hist>T.histP);
 t.push(`RSI ${dec(T.rsi,1)}, ${conflict?'tetapi ':'dan '}${mac}${T.pos<.4?' dan candle berakhir di separuh bawah rentangnya':T.pos>.6?' dan candle ditutup dekat puncak rentangnya':''}.`);
 const k=T.st.k;
 t.push(k==='PULLBACK'||k==='KOREKSI'?(T.pos<.5?'Pantulan belum terkonfirmasi.':'Ada tanda awal pantulan, tetapi perlu penutupan lanjutan.'):k==='BREAKOUT'?(T.vr>=1.2?'Penembusan didukung volume.':'Penembusan belum didukung volume yang meyakinkan.'):k==='TREN TURUN'?'Tren utama belum berbalik.':'Arah lanjutan menunggu konfirmasi volume.');
 return t.join(' ');
}
function outlookText(T){
 const {s1,s2,r1,r2}=T.lv,f=T.fc,k=T.st.k,band=v=>`Rp${rp(v)}–${rp(v+tick(v)*(v<500?5:2))}`;
 const pr=f?Math.round(100*f.ups.filter(x=>x>=r1/T.c-1).length/f.n):null;
 const pb=f?Math.round(100*f.fws.filter(x=>x<=s2/T.c-1).length/f.n):null;
 if(k==='BREAKOUT'||k==='TREN NAIK')return `Selama bertahan di atas ${band(s1)}, jalur lanjutan mengarah ke Rp${rp(r1)}–${rp(r2)}${pr!=null?` (analog menyentuh R1 pada ${pr}% kasus)`:''}. Penutupan di bawah Rp${rp(s2)} membatalkan skenario ${T.st.t}${pb!=null?`; analog yang berakhir di bawahnya ${pb}%`:''}.`;
 return `Uji ${band(s1)} dulu. Jika bertahan, pemulihan berpeluang menguji Rp${rp(r1)}–${rp(r2)}${pr!=null?` (analog menyentuh R1 pada ${pr}% kasus)`:''}. Jika jebol, pantau Rp${rp(s2)}; penutupan di bawahnya melemahkan tesis ${T.st.t}${pb!=null?` (analog yang berakhir di bawahnya ${pb}%)`:''}.`;
}
function closingText(T){
 return `Tesis tetap berlaku selama struktur ${T.st.t} bertahan di atas Rp${rp(T.lv.s2)}.`;
}
function prosList(T){
 const a=T.item.positive.map(p=>`Screener <b>${esc(p.name)}</b> (${esc(p.group)})`);
 if(T.c>T.ma20&&T.ma20>T.ma60)a.push('MA20 di atas MA60, tren menengah masih naik');
 if(T.rsi>=50&&T.rsi<=70)a.push(`RSI ${dec(T.rsi,1)} di zona sehat, belum jenuh beli`);
 if(T.hist>0)a.push('MACD masih di atas garis sinyal');
 if(T.fn5>0)a.push('Asing mencatat net beli selama 5 sesi terakhir');
 if(VALID(T.bo)&&T.bo>30)a.push(`Antrean beli lebih tebal (bid-offer ${dec(T.bo,1)})`);
 if(T.vr<.7&&T.chg<0)a.push('Koreksi terjadi dengan volume tipis');
 return a;
}
function consList(T){
 const a=T.item.warnings.map(p=>`Peringatan <b>${esc(p.name)}</b>`);
 if(T.hist>0&&T.hist<T.histP)a.push('Momentum MACD melemah (histogram menyusut)');
 if(T.hist<=0)a.push('MACD di bawah garis sinyal');
 if(T.rsi>70)a.push(`RSI ${dec(T.rsi,1)} sudah jenuh beli`);
 if(T.c<T.ma20)a.push('Harga di bawah MA20');
 if(T.fn5<0)a.push('Asing mencatat net jual selama 5 sesi terakhir');
 if(T.pos<.4)a.push('Candle ditutup di separuh bawah rentang harian');
 if(T.fc&&T.fc.conviction==='Rendah')a.push('Sebaran hasil analog lebar, keyakinan forecast rendah');
 const ext=T.ma20?100*(T.c/T.ma20-1):0;if(ext>8)a.push(`Harga ${dec(ext,1)}% di atas MA20, rawan mean reversion`);
 return a;
}
function telegramText(T){
 const f=T.fc,ai=NARR.get(T.sym+'|'+T.date);
 if(ai&&ai.ok&&narrMode==='ai')return [`AVENIRLABS | ${T.sym} TECHNICAL VIEW`,`${dLong(T.date)} · D1 · Konsensus +${T.item.net}`,'',ai.text,'',f?`Projected close: Rp${rp(f.proj)} (${pct(100*f.med)})`:'',f?`Estimated closing range: Rp${rp(f.lo)}–${rp(f.hi)}`:'',`Bias: ${f?f.bias:'–'}`,`Conviction: ${f?f.conviction:'–'}`,'','Bukan rekomendasi transaksi.'].join('\n');
 return [`AVENIRLABS | ${T.sym} TECHNICAL VIEW`,`${dLong(T.date)} · D1 · Konsensus +${T.item.net}`,'',T.summary,'','OUTLOOK 10 HARI BURSA',T.outlook,'',
  f?`Projected close: Rp${rp(f.proj)} (${pct(100*f.med)})`:'Projected close: –',f?`Estimated closing range: Rp${rp(f.lo)}–${rp(f.hi)}`:'',`Bias: ${f?f.bias:'–'}`,`Conviction: ${f?f.conviction:'–'}`,'',T.closing].join('\n');
}

/* ---------- Kartu grafik (canvas, bisa diunduh PNG) ---------- */
const COL={bg:'#1c2c22',head:'#17251c',panel:'#1e3024',grid:'#2d4435',ink:'#f2f7ef',ink2:'#c2d6c3',muted:'#8fa692',green:'#7fd18f',red:'#ee8a78',ma20:'#e1eede',ma60:'#d6bb5e',amber:'#e0b25c',cone:'rgba(201,162,39,.16)'};
function drawCard(cv,T){
 const W=860,HH=1100,dpr=2,s=series(T.sym),at=T.at,f=T.fc,lv=T.lv;
 cv.width=W*dpr;cv.height=HH*dpr;cv.style.width='100%';cv.style.maxWidth=W+'px';cv.style.aspectRatio=W+'/'+HH;
 const g=cv.getContext('2d');g.setTransform(dpr,0,0,dpr,0,0);
 const F=(w,sz)=>`${w} ${sz}px Arial,Arimo,'Liberation Sans',sans-serif`;
 const txt=(t,x,y,o={})=>{g.font=F(o.w||400,o.s||12);g.fillStyle=o.c||COL.ink;g.textAlign=o.a||'left';g.textBaseline=o.b||'alphabetic';g.fillText(t,x,y);};
 g.fillStyle=COL.bg;g.fillRect(0,0,W,HH);
 g.fillStyle=COL.head;g.fillRect(0,0,W,74);
 txt('Avenir',40,44,{w:700,s:30});g.font=F(700,30);const aw=g.measureText('Avenir').width;txt('Labs',40+aw,44,{w:400,s:30,c:COL.green});
 txt('AVENIR RESEARCH · TESIS & FORECAST',40,62,{w:700,s:10,c:COL.ink2});
 txt(dLong(T.date).toUpperCase(),W-40,38,{w:700,s:13,a:'right'});txt('GRAFIK HARIAN / IDX',W-40,56,{s:10,c:COL.muted,a:'right'});
 txt(T.sym,40,140,{w:700,s:52});txt('IDX / IDR',42,160,{s:11,c:COL.muted});
 txt(rp(T.c),W-40,132,{w:700,s:40,a:'right'});txt(`${pct(T.chg)} / HARI`,W-40,154,{w:700,s:11,c:T.chg>=0?COL.green:COL.red,a:'right'});
 txt(`${T.st.k} · ${(f?f.bias:'–').toUpperCase()}`,42,190,{w:700,s:12,c:COL.amber});txt(`SESI ${dShort(T.date)}`,W-40,190,{s:10,c:COL.muted,a:'right'});
 // panel harga
 const L=70,R=W-200,PT=215,PB=600,bars=Math.min(at+1,90),from=at-bars+1,slots=bars+H+2,xw=(R-L)/slots,X=i=>L+(i-from+.5)*xw;
 let mx=-Infinity,mn=Infinity;for(let i=from;i<=at;i++){mx=Math.max(mx,s.h[i]);mn=Math.min(mn,s.l[i]);}
 for(const v of [lv.r2,lv.s2,f&&f.hi,f&&f.lo].filter(VALID)){mx=Math.max(mx,v);mn=Math.min(mn,v);}
 const pad=(mx-mn)*.08;mx+=pad;mn-=pad;const Y=v=>PB-(v-mn)/(mx-mn)*(PB-PT);
 g.strokeStyle=COL.grid;g.lineWidth=1;
 const step=Math.pow(10,Math.floor(Math.log10((mx-mn)/4)));const st2=[1,2,2.5,5,10].map(k=>k*step).find(k=>(mx-mn)/k<=6)||step*10;
 for(let v=Math.ceil(mn/st2)*st2;v<=mx;v+=st2){g.beginPath();g.moveTo(L,Y(v));g.lineTo(R,Y(v));g.stroke();txt(rp(v),L-8,Y(v)+3,{s:9,c:COL.muted,a:'right'});}
 g.beginPath();g.moveTo(X(at)+xw/2,PT);g.lineTo(X(at)+xw/2,HH-170);g.strokeStyle='#445c4a';g.stroke();
 txt('— MA20',L+6,PT-6,{s:9,c:COL.ma20});txt('— MA60',L+58,PT-6,{s:9,c:COL.ma60});
 const cw=Math.max(1.5,xw*.62);
 for(let i=from;i<=at;i++){if(!s.live[i])continue;const up=s.c[i]>=s.o[i],cc=up?COL.green:COL.red;g.strokeStyle=cc;g.fillStyle=cc;g.beginPath();g.moveTo(X(i),Y(s.h[i]));g.lineTo(X(i),Y(s.l[i]));g.stroke();const y1=Y(Math.max(s.o[i],s.c[i])),y2=Y(Math.min(s.o[i],s.c[i]));g.fillRect(X(i)-cw/2,y1,cw,Math.max(1,y2-y1));}
 const line=(arr,col)=>{g.beginPath();let st=false;for(let i=from;i<=at;i++){if(arr[i]==null)continue;st?g.lineTo(X(i),Y(arr[i])):g.moveTo(X(i),Y(arr[i]));st=true;}g.strokeStyle=col;g.lineWidth=1.3;g.stroke();g.lineWidth=1;};
 line(s.ma20,COL.ma20);line(s.ma60,COL.ma60);
 // realisasi (jika hari lampau)
 g.fillStyle='rgba(185,194,189,.55)';for(let i=at+1;i<=Math.min(N-1,at+H);i++)if(E[T.sym].c[i]>0){g.beginPath();g.arc(X(i),Y(E[T.sym].c[i]),2,0,7);g.fill();}
 if(f){const x0=X(at),x1=X(at+H);g.fillStyle=COL.cone;g.beginPath();g.moveTo(x0,Y(T.c));g.lineTo(x1,Y(f.hi));g.lineTo(x1,Y(f.lo));g.closePath();g.fill();g.setLineDash([4,3]);g.strokeStyle=COL.ma60;g.beginPath();g.moveTo(x0,Y(T.c));g.lineTo(x1,Y(f.proj));g.stroke();g.setLineDash([]);}
 // level + label kanan
 const lab=[['R2',lv.r2,COL.green],['R1',lv.r1,COL.green],['EST. CLOSE',f?f.proj:null,COL.ma60],['S1',lv.s1,COL.red],['S2',lv.s2,COL.red]].filter(z=>VALID(z[1]));
 const boxX=R+40,boxY0=Math.max(PT,Math.min(PB-lab.length*24,Y(lv.r2)-12));
 lab.forEach(([n,v,cc],k)=>{const y=Y(v),by=boxY0+k*24;g.setLineDash([2,3]);g.strokeStyle='rgba(185,194,189,.35)';g.beginPath();g.moveTo(X(from+Math.floor(bars*.75)),y);g.lineTo(R,y);g.stroke();g.setLineDash([]);g.strokeStyle='#445c4a';g.beginPath();g.moveTo(R,y);g.lineTo(boxX-4,by+8);g.stroke();g.fillStyle=COL.panel;g.fillRect(boxX,by,W-40-boxX,18);txt(n,boxX+6,by+13,{w:700,s:9,c:cc});txt(rp(v),W-46,by+13,{w:700,s:10,a:'right'});});
 // sub-panel
 const sub=(y0,h,label,right,fnDraw)=>{g.strokeStyle=COL.grid;g.beginPath();g.moveTo(40,y0-16);g.lineTo(W-40,y0-16);g.stroke();txt(label,40,y0-2,{w:700,s:10,c:COL.ink2});txt(right,W-40,y0-2,{s:10,c:COL.ink2,a:'right'});fnDraw(y0+6,h);};
 const bars2=(arr,y0,h,colFn)=>{let m=0;for(let i=from;i<=at;i++)m=Math.max(m,Math.abs(arr[i]||0));if(!m)return;for(let i=from;i<=at;i++){const v=arr[i]||0,hh=Math.abs(v)/m*h;g.fillStyle=colFn(i,v);g.fillRect(X(i)-cw/2,y0+h-hh,cw,hh);}};
 sub(640,40,'VOLUME',`${dec(T.vr)}× / RATA-RATA 20`,(y,h)=>bars2(s.v,y,h,i=>s.c[i]>=s.o[i]?'rgba(127,209,143,.6)':'rgba(238,138,120,.6)'));
 sub(712,36,'RSI 14',dec(T.rsi),(y,h)=>{const Yr=v=>y+h-(v/100)*h;g.strokeStyle=COL.grid;for(const v of [30,70]){g.beginPath();g.moveTo(L,Yr(v));g.lineTo(R,Yr(v));g.stroke();}g.beginPath();let st=false;for(let i=from;i<=at;i++){if(s.rsi[i]==null)continue;st?g.lineTo(X(i),Yr(s.rsi[i])):g.moveTo(X(i),Yr(s.rsi[i]));st=true;}g.strokeStyle=COL.ma20;g.stroke();});
 sub(780,40,'MACD 12/26/9',`MACD ${dec(s.macd[at])}  SINYAL ${dec(s.sig[at])}  Δ ${dec(T.hist)}`,(y,h)=>{let m=0;for(let i=from;i<=at;i++)m=Math.max(m,Math.abs(s.macd[i]||0),Math.abs(s.sig[i]||0),Math.abs(s.hist[i]||0));if(!m)return;const mid=y+h/2,Ym=v=>mid-v/m*h/2;for(let i=from;i<=at;i++){const v=s.hist[i]||0;g.fillStyle=v>=0?'rgba(127,209,143,.6)':'rgba(238,138,120,.6)';g.fillRect(X(i)-cw/2,Math.min(mid,Ym(v)),cw,Math.abs(Ym(v)-mid));}for(const [arr,cc] of [[s.macd,COL.ma20],[s.sig,COL.ma60]]){g.beginPath();let st=false;for(let i=from;i<=at;i++){if(arr[i]==null)continue;st?g.lineTo(X(i),Ym(arr[i])):g.moveTo(X(i),Ym(arr[i]));st=true;}g.strokeStyle=cc;g.stroke();}});
 sub(852,40,'FREKUENSI',`${dec(T.fr)}× / RATA-RATA 20`,(y,h)=>{bars2(s.f,y,h,()=>'rgba(185,194,189,.55)');const ticks=[from,from+Math.floor(bars/4),from+Math.floor(bars/2),from+Math.floor(3*bars/4),at];for(const i of ticks)txt(dShort(U.days[i]),X(i),y+h+13,{s:9,c:COL.muted,a:'center'});txt('H+10',X(at+H),y+h+13,{s:9,c:COL.muted,a:'center'});});
 // strip bawah
 const y=948;g.strokeStyle=COL.grid;g.beginPath();g.moveTo(40,y);g.lineTo(W-40,y);g.stroke();
 const cols=[['STRUKTUR',T.st.k,COL.amber],['VOLUME',`${dec(T.vr)}× RATA-RATA`,T.vr>=1?COL.green:COL.red],['BIAS 10 SESI',(f?f.bias:'–').toUpperCase(),f&&f.bias==='Bullish'?COL.green:f&&f.bias==='Bearish'?COL.red:COL.ink2],['KONVIKSI',(f?f.conviction:'–').toUpperCase(),COL.ink2]];
 cols.forEach(([a,b,cc],k)=>{const x=40+k*(W-80)/4.6;txt(a,x,y+20,{w:700,s:9,c:COL.muted});txt(b,x,y+40,{w:700,s:12,c:cc});});
 txt(`SKOR +${T.item.net}`,W-40,y+40,{w:700,s:12,c:COL.green,a:'right'});
 g.strokeStyle=COL.grid;g.beginPath();g.moveTo(40,y+56);g.lineTo(W-40,y+56);g.stroke();
 txt(f?`Forecast 10 sesi ${rp(f.proj)} · kisaran ${rp(f.lo)}–${rp(f.hi)} · konviksi ${f.conviction.toLowerCase()} · analog historis n=${f.n}`:'Forecast belum tersedia: riwayat indikator belum cukup.',40,y+80,{s:10,c:COL.muted});
 txt('Sumber: Avenir Research ID',40,y+98,{s:9,c:COL.faint||COL.muted});txt('Bukan rekomendasi transaksi',W-40,y+98,{s:9,c:COL.muted,a:'right'});
}


/* ---------- Redaksi Claude ----------
   Halaman menghitung semua angka; Claude hanya menulis narasi dari angka itu.
   Setiap angka di jawaban dicocokkan dengan data. Satu angka saja tidak cocok -> kembali ke template. */
let samplePromise=null,narrMode='ai';
const NARR=new Map(),NKEY='avenir-tesis-redaksi-v1';
try{const raw=JSON.parse(localStorage.getItem(NKEY)||'{}');for(const [k,v] of Object.entries(raw))NARR.set(k,v);}catch{}
function saveNarr(){try{const o={};[...NARR.entries()].slice(-150).forEach(([k,v])=>{if(v.ok)o[k]=v;});localStorage.setItem(NKEY,JSON.stringify(o));}catch{}}
function getSample(){if(!samplePromise)samplePromise=(async()=>{try{return window.claude&&typeof window.claude.use==='function'?await window.claude.use('sample'):null;}catch{return null;}})();return samplePromise;}
function templateHTML(T){return `<p>${esc(T.summary)}</p><h4 class="tf-h4">Outlook 10 hari bursa</h4><p>${esc(T.outlook)}</p><p class="tf-muted">${esc(T.closing)}</p>`;}
function ihsgFilter(date){
 const B=window.AvenirBacktest&&window.AvenirBacktest.data;if(B){const i=B.days.indexOf(date);if(i>=0)return !!B.regime[i];}
 const AB=window.AvenirBenchmarks;if(!AB)return null;const v=[];for(const d of U.days){if(d>date)break;const x=AB.close('ihsg',d);if(x>0)v.push(x);}
 if(v.length<50)return null;const ma=n=>v.slice(-n).reduce((a,b)=>a+b,0)/n;return ma(20)>ma(50);
}
function facts(T){
 const lv=T.lv,c=T.c,a=lv.atr,flt=ihsgFilter(T.date),dist=x=>pct(100*(x/c-1),1);
 return {kode:T.sym,nama:T.name,tanggal:dLong(T.date),harga_penutupan:'Rp'+rp(c),perubahan_harian:pct(T.chg),harga_terendah_hari_ini:'Rp'+rp(T.low),harga_tertinggi_hari_ini:'Rp'+rp(T.high),
  posisi_penutupan_dalam_rentang_harian:Math.round(100*T.pos)+'% dari bawah',ma20:'Rp'+rp(T.ma20),ma60:'Rp'+rp(T.ma60),harga_vs_ma20:T.c>T.ma20?'di atas':'di bawah',harga_vs_ma60:T.c>T.ma60?'di atas':'di bawah',
  volume_dibanding_rata20:dec(T.vr)+'×',frekuensi_dibanding_rata20:dec(T.fr)+'×',rsi14:dec(T.rsi,1),histogram_macd_hari_ini:(T.hist>0?'+':'')+dec(T.hist),histogram_macd_kemarin:(T.histP>0?'+':'')+dec(T.histP),
  arah_histogram_macd:T.hist>=T.histP?'melebar/naik':'menyusut/turun',asing_5_sesi:T.fn5>0?'net beli':T.fn5<0?'net jual':'netral',struktur_teknikal:T.st.t,skor_konsensus:'+'+T.item.net,
  jumlah_screener_pendukung:T.item.positive.length,jumlah_peringatan:T.item.warnings.length,
  level:{s1:'Rp'+rp(lv.s1),s2_batas_tesis:'Rp'+rp(lv.s2),r1:'Rp'+rp(lv.r1),r2:'Rp'+rp(lv.r2)},
  jarak_dari_penutupan:{ke_r1:dist(lv.r1),ke_r2:dist(lv.r2),ke_s1:dist(lv.s1),ke_s2:dist(lv.s2)},atr14:'Rp'+rp(a)+' ('+dec(100*a/c,1)+'% per hari)',
  aturan_strategi:{filter_ihsg_ma20_di_atas_ma50:flt==null?'tidak diketahui':flt?'aktif (posisi baru boleh dibuka)':'nonaktif (tidak membuka posisi baru)',
   sl_awal_bila_masuk_di_harga_penutupan:'Rp'+rp(c-1.5*a),tp1_bila_masuk_di_harga_penutupan:'Rp'+rp(c+1.5*a),
   cara_keluar:'hanya lewat SL; setelah TP1 tersentuh, SL naik minimal ke modal lalu mengikuti 3×ATR di bawah penutupan tertinggi; tanpa batas hari'}};
}
function prompt(F){
 return 'Anda penulis riset teknikal Avenir Research untuk saham Bursa Efek Indonesia. Tulis redaksi tesis teknikal harian untuk satu saham, dalam Bahasa Indonesia yang luwes dan profesional, seperti analis menulis untuk investor ritel yang paham dasar teknikal.\n\n'+
 'ATURAN WAJIB\n- Pakai HANYA angka yang ada di DATA, tulis persis seperti di DATA (format Indonesia, mis. Rp1.655 dan 3,50%). Jangan menghitung angka baru, jangan membulatkan, jangan mengarang angka, berita, atau peristiwa.\n'+
 '- Jangan menyebut nama screener; gunakan maknanya.\n- Jangan memerintah membeli atau menjual. Paparkan kondisi, skenario, dan batas tesis.\n'+
 '- Bila sinyal bertentangan (mis. MACD membaik tetapi penutupan lemah), rangkai dan jelaskan maknanya.\n'+
 '- Paragraf terakhir menjelaskan posisi saham terhadap aturan strategi: status filter IHSG, SL awal dan TP1 bila masuk di harga penutupan. Jika filter IHSG nonaktif, tegaskan saham ini masuk pantauan, bukan entri.\n'+
 '- Tanpa judul, tanpa bullet, tanpa markdown. 3 sampai 4 paragraf pendek, total 120–180 kata. Jangan membuat proyeksi harga penutupan.\n\nDATA\n'+JSON.stringify(F,null,1)+'\n\nTulis redaksinya sekarang.';
}
const NUM_RE=/[−\-+]?\d{1,3}(?:\.\d{3})+(?:,\d+)?|[−\-+]?\d+(?:,\d+)?/g;
const toNum=t=>Math.abs(parseFloat(t.replace(/[−+\-]/g,'').replace(/\./g,'').replace(',','.')));
function verify(text,F){
 const allowed=new Set();const add=v=>{if(Number.isFinite(v))allowed.add(Math.round(v*1000)/1000);};
 (JSON.stringify(F).match(NUM_RE)||[]).forEach(t=>add(toNum(t)));
 [1,2,3,4,5,10,14,20,50,60,1.5].forEach(add);
 const bad=[];for(const t of (text.match(NUM_RE)||[])){const v=toNum(t);let ok=allowed.has(Math.round(v*1000)/1000);if(!ok)for(const a of allowed)if(Math.abs(a-v)<=Math.max(0.006,Math.abs(a)*1e-6)){ok=true;break;}if(!ok&&!bad.includes(t.trim()))bad.push(t.trim());}
 return bad;
}
function paras(text){return text.split(/\n\s*\n/).map(x=>x.trim()).filter(Boolean).map(x=>`<p>${esc(x.replace(/\*\*/g,''))}</p>`).join('');}
function narrShow(T){
 const key=T.sym+'|'+T.date,n=NARR.get(key),body=document.getElementById('tfNarrBody'),note=document.getElementById('tfNarrNote'),ctl=document.getElementById('tfNarrCtl');if(!body)return;
 const okAI=n&&n.ok,mode=okAI?narrMode:'tpl';
 ctl.innerHTML=(okAI?`<div class="tf-seg" role="group" aria-label="Sumber redaksi"><button type="button" data-tf="nmode" data-v="ai" aria-pressed="${mode==='ai'}">Claude</button><button type="button" data-tf="nmode" data-v="tpl" aria-pressed="${mode==='tpl'}">Template</button></div>`:'')+
  (SAMPLE_OK?`<button type="button" class="tf-btn tf-sm" data-tf="nwrite">${okAI?'Tulis ulang':'Tulis dengan Claude'}</button>`:'');
 body.innerHTML=mode==='ai'?paras(n.text):templateHTML(T);
 note.textContent=mode==='ai'?'Redaksi ditulis Claude dari data halaman ini. Semua angka sudah dicocokkan dengan data.':
  n&&!n.ok?`Redaksi Claude tidak dipakai karena memuat angka yang tidak ada di data (${n.bad.join(', ')}). Ditampilkan versi template.`:
  SAMPLE_OK?'Versi template. Ketuk "Tulis dengan Claude" untuk redaksi yang lebih luwes; angkanya tetap dari data halaman.':
  'Versi template. Redaksi Claude aktif bila halaman dibuka sebagai artifact di claude.ai.';
}
let SAMPLE_OK=false;
async function narrWrite(T){
 const sample=await getSample();if(!sample)return;
 const body=document.getElementById('tfNarrBody'),note=document.getElementById('tfNarrNote'),ctl=document.getElementById('tfNarrCtl');
 const F=facts(T),key=T.sym+'|'+T.date;
 ctl.innerHTML='<span class="tf-think">Claude sedang menulis…</span>';note.textContent='Angka diambil dari data halaman; hasil dicek sebelum ditampilkan.';
 const live=document.createElement('div');live.className='tf-live';body.replaceChildren(live);
 try{
  const res=await sample(prompt(F),{modelTier:'default',onText:({text})=>{live.textContent=text;}});
  const text=(res.text||'').trim(),bad=verify(text,F);
  NARR.set(key,{text,ok:!bad.length&&text.length>80,bad,at:Date.now()});if(!bad.length)narrMode='ai';saveNarr();
 }catch(e){
  note.textContent=e&&e.code==='not_granted'?'Izin memakai Claude belum diberikan. Ditampilkan versi template.':e&&e.code==='rate_limited'?'Batas pemakaian Claude tercapai. Coba lagi sebentar lagi.':'Claude gagal menulis redaksi. Ditampilkan versi template.';
  body.innerHTML=templateHTML(T);ctl.innerHTML=`<button type="button" class="tf-btn tf-sm" data-tf="nwrite">Coba lagi</button>`;return;
 }
 if(host._T&&host._T.sym===T.sym)narrShow(T);
}
function narrInit(T){
 narrShow(T);
 getSample().then(s=>{SAMPLE_OK=!!s;if(host._T&&host._T.sym===T.sym)narrShow(T);});
}

/* ---------- Tampilan ---------- */
const state={at:N-1,sel:null,minScore:3};
let host=null;
function list(){return picksEngine.consensus(state.at,state.minScore).map(it=>build(it,state.at)).filter(Boolean);}
function tagCls(b){return b==='Bullish'?'tf-up':b==='Bearish'?'tf-dn':'tf-flat';}
function logoHTML(symbol){
 const cleanSym=esc(String(symbol||'').replace(/\.JK$/i,''));
 const fallback=cleanSym.slice(0,2);
 return `<span class="tf-logo-wrap"><img src="https://assets.stockbit.com/logos/companies/${cleanSym}.png" class="tf-logo-img" alt="${cleanSym}" onerror="this.style.display='none';this.nextElementSibling.style.display='inline-flex'" /><span class="tf-logo-fallback" style="display:none">${fallback}</span></span>`;
}
function renderList(){
 const items=list(),opts=[];for(let i=N-1;i>=Math.max(MINI+5,N-40);i--)opts.push(`<option value="${i}"${i===state.at?' selected':''}>${dLong(U.days[i])}</option>`);
 const past=state.at+H<N;
 host.innerHTML=`<section class="tf">
 <header class="tf-head"><div><p class="tf-kick">TESIS &amp; FORECAST</p><h1>Tesis konsensus ${dLong(U.days[state.at])}</h1></div>
 <div class="tf-ctl"><label>Tanggal sinyal<select id="tfDate">${opts.join('')}</select></label><label>Skor minimal<select id="tfMin">${[3,4,5].map(v=>`<option value="${v}"${v===state.minScore?' selected':''}>+${v}</option>`).join('')}</select></label><button type="button" class="tf-btn" data-tf="calib">Uji akurasi forecast</button></div></header>
 ${past?`<p class="tf-note">Tanggal lampau: realisasi 10 sesi sesudahnya sudah diketahui dan ditampilkan apa adanya.</p>`:''}
 <div id="tfCalib"></div>
 ${items.length?`<div class="tf-grid">${items.map(T=>{const f=T.fc,real=past&&E[T.sym].c[T.at+H]>0?E[T.sym].c[T.at+H]:null;return `<button type="button" class="tf-card" data-tf="open" data-s="${T.sym}">
  <span class="tf-row"><span class="tf-sym-wrap">${logoHTML(T.sym)}<b class="tf-sym">${T.sym}</b></span><span class="tf-tag ${tagCls(f&&f.bias)}">${f?f.bias:'–'}</span></span>
  <span class="tf-name">${esc(T.name)}</span>
  <span class="tf-row"><span class="tf-px">Rp${rp(T.c)}</span><span class="${T.chg>=0?'tf-up':'tf-dn'}">${pct(T.chg)}</span></span>
  <span class="tf-kv"><span>Struktur</span><b>${T.st.k}</b></span>
  <span class="tf-kv"><span>Proyeksi 10 sesi</span><b>${f?`Rp${rp(f.proj)} (${pct(100*f.med)})`:'–'}</b></span>
  <span class="tf-kv"><span>Kisaran</span><b>${f?`${rp(f.lo)}–${rp(f.hi)}`:'–'}</b></span>
  <span class="tf-kv"><span>Konviksi · skor</span><b>${f?f.conviction:'–'} · +${T.item.net}</b></span>
  ${real!=null?`<span class="tf-kv"><span>Realisasi H+10</span><b class="${real>=T.c?'tf-up':'tf-dn'}">Rp${rp(real)} ${f&&real>=f.lo&&real<=f.hi?'· dalam kisaran':'· di luar kisaran'}</b></span>`:''}
  <span class="tf-more">Buka tesis lengkap →</span></button>`;}).join('')}</div>`:`<div class="tf-empty">Tidak ada saham dengan skor konsensus +${state.minScore} atau lebih pada tanggal ini.</div>`}
 </section>`;
}

/* ---------- Grafik interaktif detail tesis ----------
   SVG digambar ulang mengikuti lebar kotak. Semua warna lewat variabel CSS (style="fill:var(..)"),
   sehingga mode gelap dan terang mengikuti tema halaman tanpa digambar ulang. */
const IC={win:(typeof innerWidth==='number'&&innerWidth<520)?66:100,real:true,ro:null};
function tfChart(box,T){
 const s=series(T.sym),at=T.at,f=T.fc,lv=T.lv,NSV='http://www.w3.org/2000/svg';
 const mk=(t,a,p)=>{const e=document.createElementNS(NSV,t);for(const k in a)e.setAttribute(k,a[k]);p&&p.appendChild(e);return e;};
 const tx=(p,x,y,t,st,a)=>{const e=mk('text',Object.assign({x,y,'font-size':11,style:'fill:var(--tfc-muted)'+(st?';'+st:'')},a||{}),p);e.textContent=t;return e;};
 const ctl=`<div class="tf-ic-bar"><div class="tf-ic-lg"><span><i style="background:var(--tfc-ma20)"></i>MA20</span><span><i style="background:var(--tfc-ma60)"></i>MA60</span><span><i class="dash" style="border-color:var(--tfc-up)"></i>Ke R2</span><span><i class="dash" style="border-color:var(--tfc-gold)"></i>Dasar (proyeksi)</span><span><i class="dash" style="border-color:var(--tfc-dn)"></i>Ke S2</span></div>
 <div class="tf-ic-tog">${[[22,'1 bulan'],[66,'3 bulan'],[100,'100 sesi'],[0,'Semua']].map(([v,l])=>`<button type="button" data-icw="${v}" aria-pressed="${IC.win===v}">${l}</button>`).join('')}${at+1<N?`<button type="button" data-icr="1" aria-pressed="${IC.real}">Realisasi</button>`:''}</div></div>
 <div class="tf-ic-rd" id="tfIcRd"></div><div class="tf-ic-svg"></div>`;
 box.innerHTML=ctl;const sv=box.querySelector('.tf-ic-svg');
 const draw=()=>{
  sv.innerHTML='';const W=sv.clientWidth||600,mob=W<520;
  const from=IC.win?Math.max(0,at-IC.win+1):Math.max(0,s.c.findIndex(x=>x!=null)),realEnd=IC.real?Math.min(N-1,at+H):at,nb=at-from+1,slots=nb/(mob?.76:.68);
  const padL=mob?40:48,padR=mob?84:112,top=6,hP=mob?260:340,hV=mob?50:58,hR=mob?44:50,hM=mob?56:64,hF=mob?44:50,gap=34;
  const yV=top+hP+gap,yR=yV+hV+gap,yM=yR+hR+gap,yF=yM+hM+gap,Ht=yF+hF+22;
  const svg=mk('svg',{viewBox:`0 0 ${W} ${Ht}`,height:Ht,width:'100%',role:'img','aria-label':`Grafik harian ${T.sym} dengan MA20, MA60, level, proyeksi 10 sesi, volume, RSI, MACD dan arus asing`},sv);
  const pw=W-padL-padR,stp=pw/slots,cw=Math.max(1.4,stp*.62),xA0=padL+stp*nb,xE=xA0+(padL+pw-xA0)*.9,stF=(xE-xA0)/H,X=i=>i<=at?padL+stp*(i-from+.5):xA0+stF*(i-at);
  let hi=-Infinity,lo=Infinity;for(let i=from;i<=realEnd;i++){if(!s.live[i])continue;hi=Math.max(hi,s.h[i]);lo=Math.min(lo,s.l[i]);}
  for(const v of [lv.r2,lv.r1,lv.s1,lv.s2,f&&f.proj].filter(VALID)){hi=Math.max(hi,v);lo=Math.min(lo,v);}
  const pd=(hi-lo)*.06;hi+=pd;lo-=pd;const Y=v=>top+(hi-v)/(hi-lo)*hP;
  const r=(hi-lo)/6,p10=10**Math.floor(Math.log10(r)),m=r/p10,sp=(m<1.5?1:m<3?2:m<7?5:10)*p10;
  for(let v=Math.ceil(lo/sp)*sp;v<hi;v+=sp){mk('line',{x1:padL,x2:padL+pw,y1:Y(v),y2:Y(v),style:'stroke:var(--tfc-grid)'},svg);tx(svg,padL-6,Y(v)+4,rp(v),'',{'font-size':10.5,'text-anchor':'end'});}
  const xA=X(at)+stp/2;
  mk('rect',{x:xA,y:top,width:padL+pw-xA,height:hP,style:'fill:var(--tfc-soft);opacity:.45'},svg);
  mk('line',{x1:xA,x2:xA,y1:top,y2:Ht-18,'stroke-dasharray':'2 3',style:'stroke:var(--tfc-muted);opacity:.7'},svg);
  {const a0=lv.atr||T.c*.02,c0=T.c,proj=f?f.proj:c0,P={
    up:[c0,c0-.3*a0,lv.r1,lv.r1-.4*a0,(lv.r1+lv.r2)/2,lv.r2],
    base:[c0,c0-.3*a0,(c0+proj)/2+.35*a0,(c0+proj)/2-.2*a0,proj+.15*a0,proj],
    dn:[c0,c0+.1*a0,lv.s1,(lv.s1+lv.s2)/2+.15*a0,lv.s2+.2*a0,lv.s2]};
   const col={up:'--tfc-up',base:'--tfc-gold',dn:'--tfc-dn'};
   for(const k in P){const p=P[k];let d='';p.forEach((v,j)=>{const x=xA+(X(at+H)-xA)*j/(p.length-1);d+=(j?'L':'M')+x.toFixed(1)+','+Y(v).toFixed(1);});
    mk('path',{d,fill:'none','stroke-dasharray':'5 4','stroke-width':1.6,style:`stroke:var(${col[k]})`},svg);mk('circle',{cx:X(at+H),cy:Y(p.at(-1)),r:3.4,style:`fill:var(${col[k]})`},svg);}
   mk('circle',{cx:xA,cy:Y(c0),r:3,style:'fill:var(--tfc-ink)'},svg);}
  const LV=[['R2',lv.r2,'--tfc-up'],['R1',lv.r1,'--tfc-up'],['S1',lv.s1,'--tfc-gold'],['S2',lv.s2,'--tfc-dn']].filter(z=>VALID(z[1]));
  LV.sort((a,b)=>b[1]-a[1]);const BY=[];LV.forEach(([,v],j)=>{BY[j]=Math.max(Y(v),j?BY[j-1]+20:top+9);});const ov=BY.length?BY.at(-1)-(top+hP-9):0;if(ov>0){for(let j=BY.length-1;j>=0;j--){BY[j]-=ov;if(j&&BY[j-1]>BY[j]-20)BY[j-1]=BY[j]-20;}}
  LV.forEach(([k,v,c],j)=>{const y=Y(v);if(k!=='EST')mk('line',{x1:padL,x2:padL+pw,y1:y,y2:y,'stroke-dasharray':'4 4',style:`stroke:var(${c});opacity:.7`},svg);
   const by=BY[j];mk('rect',{x:padL+pw-3,y:y-1.5,width:6,height:3,rx:1,style:`fill:var(${c})`},svg);
   mk('rect',{x:padL+pw+10,y:by-9,width:padR-12,height:18,rx:4,style:'fill:var(--tfc-soft)'},svg);tx(svg,padL+pw+15,by+4,k==='EST'?'Proyeksi':k,`fill:var(${c});font-weight:700`,{'font-size':mob?9.5:10.5});tx(svg,W-4,by+4,rp(v),'fill:var(--tfc-ink);font-weight:650',{'text-anchor':'end','font-size':mob?9.5:10.5});});
  for(let i=from;i<=realEnd;i++){if(!s.live[i])continue;const c=s.c[i]>=s.o[i]?'--tfc-up':'--tfc-dn',g=mk('g',{style:`opacity:${i>at?.5:1}`},svg);
   mk('line',{x1:X(i),x2:X(i),y1:Y(s.h[i]),y2:Y(s.l[i]),style:`stroke:var(${c})`},g);mk('rect',{x:X(i)-cw/2,y:Y(Math.max(s.o[i],s.c[i])),width:cw,height:Math.max(1,Math.abs(Y(s.o[i])-Y(s.c[i]))),style:`fill:var(${c})`},g);}
  const line=(arr,c,yf,w,a,b)=>{let d='';for(let i=a;i<=b;i++){if(arr[i]==null)continue;d+=(d?'L':'M')+X(i).toFixed(1)+','+yf(arr[i]).toFixed(1);}mk('path',{d,fill:'none','stroke-width':w||1.3,style:`stroke:var(${c})`},svg);};
  {const cp=mk('clipPath',{id:'tfClipP'},mk('defs',{},svg));mk('rect',{x:padL,y:top,width:pw,height:hP},cp);}
  line(s.ma20,'--tfc-ma20',Y,1.4,from,realEnd);line(s.ma60,'--tfc-ma60',Y,1.4,from,realEnd);svg.querySelectorAll('path').forEach((p,k,a)=>{if(k>=a.length-2)p.setAttribute('clip-path','url(#tfClipP)');});
  const head=(y,t,id)=>{mk('line',{x1:0,x2:W,y1:y-20,y2:y-20,style:'stroke:var(--tfc-rule)'},svg);tx(svg,0,y-6,t,'fill:var(--tfc-ink);font-weight:700',{'font-size':12});tx(svg,W-2,y-6,'','fill:var(--tfc-ink);font-weight:650',{id,'text-anchor':'end','font-size':12});};
  let vm=0;for(let i=from;i<=realEnd;i++)vm=Math.max(vm,s.v[i]||0);
  head(yV,'VOLUME','icV');for(let i=from;i<=realEnd;i++){const h=(s.v[i]||0)/(vm||1)*hV;mk('rect',{x:X(i)-cw/2,y:yV+hV-h,width:cw,height:h,style:`fill:var(${s.c[i]>=s.o[i]?'--tfc-up':'--tfc-dn'});opacity:${i>at?.45:.8}`},svg);}
  const YR=v=>yR+(100-v)/100*hR;head(yR,'RSI 14','icR');for(const v of [30,50,70])mk('line',{x1:padL,x2:padL+pw,y1:YR(v),y2:YR(v),'stroke-dasharray':v===50?'':'3 3',style:'stroke:var(--tfc-grid)'},svg);[30,70].forEach(v=>tx(svg,padL+pw+6,YR(v)+4,String(v),'',{'font-size':10}));line(s.rsi,'--tfc-gold',YR,1.2,from,realEnd);
  let mm=1e-9;for(let i=from;i<=realEnd;i++)mm=Math.max(mm,Math.abs(s.macd[i]||0),Math.abs(s.sig[i]||0),Math.abs(s.hist[i]||0));mm*=1.1;const YM=v=>yM+hM/2-v/mm*hM/2;
  head(yM,'MACD 12/26/9','icM');mk('line',{x1:padL,x2:padL+pw,y1:YM(0),y2:YM(0),style:'stroke:var(--tfc-grid)'},svg);
  for(let i=from;i<=realEnd;i++){const v=s.hist[i];if(v==null)continue;mk('rect',{x:X(i)-cw/2,y:Math.min(YM(0),YM(v)),width:cw,height:Math.abs(YM(v)-YM(0)),style:`fill:var(${v>=0?'--tfc-up':'--tfc-dn'});opacity:${i>at?.4:.7}`},svg);}
  line(s.macd,'--tfc-ma20',YM,1.1,from,realEnd);line(s.sig,'--tfc-gold',YM,1.1,from,realEnd);
  const fp=i=>(s.v[i]||0)>0&&s.fn[i]!=null?100*s.fn[i]/(s.v[i]*1000):null;let fm=1e-9;for(let i=from;i<=realEnd;i++){const v=fp(i);if(v!=null)fm=Math.max(fm,Math.abs(v));}
  const YF=v=>yF+hF/2-v/fm*hF/2;head(yF,'ASING BERSIH','icF');mk('line',{x1:padL,x2:padL+pw,y1:YF(0),y2:YF(0),'stroke-dasharray':'3 3',style:'stroke:var(--tfc-grid)'},svg);
  for(let i=from;i<=realEnd;i++){const v=fp(i);if(v==null)continue;mk('rect',{x:X(i)-cw/2,y:Math.min(YF(0),YF(v)),width:cw,height:Math.max(.5,Math.abs(YF(v)-YF(0))),style:`fill:var(${v>=0?'--tfc-up':'--tfc-dn'});opacity:${i>at?.45:.8}`},svg);}
  const span=realEnd-from+1,ev=Math.ceil(span/Math.max(3,Math.floor(pw/90)));for(let i=from;i<=realEnd;i+=ev)tx(svg,i===from?padL:X(i),Ht-5,dShort(U.days[i]),'',{'font-size':10,'text-anchor':i===from?'start':'middle'});
  tx(svg,X(at+H),Ht-5,'H+10','',{'font-size':10,'text-anchor':'middle'});
  const cx=mk('line',{y1:top,y2:Ht-18,style:'stroke:var(--tfc-ink);opacity:0'},svg),dot=mk('circle',{r:3.5,style:'fill:var(--tfc-ink);opacity:0'},svg);
  const hit=mk('rect',{x:padL,y:top,width:pw,height:Ht-top-18,fill:'none','pointer-events':'all',style:'cursor:crosshair'},svg);
  const show=i=>{const c=s.c[i],o=s.o[i],ch=i>0&&s.c[i-1]?100*(c/s.c[i-1]-1):null,fv=fp(i),q=id=>svg.querySelector('#'+id);
   document.getElementById('tfIcRd').innerHTML=`<b>${dLong(U.days[i])}</b>${i>at?' · realisasi':''}<span>O <b>${rp(o)}</b></span><span>H <b>${rp(s.h[i])}</b></span><span>L <b>${rp(s.l[i])}</b></span><span>C <b class="${c>=o?'tf-up':'tf-dn'}">${rp(c)}</b> ${ch!=null?pct(ch):''}</span><span>MA20 <b>${rp(s.ma20[i])}</b></span><span>MA60 <b>${rp(s.ma60[i])}</b></span>`;
   q('icV').textContent=`${dec((s.v[i]||0)*1000/1e6,1)} jt lbr · ${dec(s.vr[i])}×`;q('icR').textContent=dec(s.rsi[i]);q('icM').textContent=mob?`${dec(s.macd[i],1)} · ${dec(s.sig[i],1)} · Δ ${dec(s.hist[i],1)}`:`MACD ${dec(s.macd[i])} · SINYAL ${dec(s.sig[i])} · Δ ${dec(s.hist[i])}`;q('icF').textContent=fv==null?'–':pct(fv,1)+' dari volume';};
  const pick=e=>{const b=svg.getBoundingClientRect(),px=((e.touches?e.touches[0].clientX:e.clientX)-b.left)*W/b.width;const i=Math.max(from,Math.min(realEnd,from+Math.floor((px-padL)/stp)));cx.setAttribute('x1',X(i));cx.setAttribute('x2',X(i));cx.style.opacity=.35;dot.setAttribute('cx',X(i));dot.setAttribute('cy',Y(s.c[i]));dot.style.opacity=1;show(i);};
  hit.addEventListener('pointermove',pick);hit.addEventListener('pointerdown',pick);hit.addEventListener('touchmove',pick,{passive:true});
  hit.addEventListener('pointerleave',()=>{cx.style.opacity=0;dot.style.opacity=0;show(at);});show(at);
 };
 box.onclick=e=>{const w=e.target.closest('[data-icw]'),rr=e.target.closest('[data-icr]');if(w){IC.win=+w.dataset.icw;tfChart(box,T);}else if(rr){IC.real=!IC.real;tfChart(box,T);}};
 if(IC.ro)IC.ro.disconnect();IC.ro=new ResizeObserver(()=>draw());IC.ro.observe(sv);draw();
}
function renderDetail(sym){
 const it=picksEngine.consensus(state.at,state.minScore).find(x=>x.symbol===sym);
 const T=it&&build(it,state.at);if(!T){state.sel=null;return renderList();}
 const f=T.fc,lv=T.lv,past=state.at+H<N,real=past&&E[sym].c[state.at+H]>0?E[sym].c[state.at+H]:null;
 host.innerHTML=`<section class="tf">
 <button type="button" class="tf-back" data-tf="back">← Semua tesis ${dLong(T.date)}</button>
 <header class="tf-head"><div class="tf-head-main">${logoHTML(T.sym)}<div><p class="tf-kick">${T.sym} · KONSENSUS +${T.item.net} · ${T.st.k}</p><h1>${esc(T.name)}</h1><p class="tf-sub">Penutupan ${dLong(T.date)} Rp${rp(T.c)} (${pct(T.chg)}). Masuk konsensus sejak ${dLong(T.item.entryDate)}, umur ${T.item.age} sesi.</p></div></div>
 <div class="tf-ctl"><button type="button" class="tf-btn" data-tf="copy">Salin teks Telegram</button><button type="button" class="tf-btn tf-main" data-tf="png">Unduh grafik PNG</button></div></header>
 <div class="tf-split"><div class="tf-chart tf-ic" id="tfChart"></div>
 <div class="tf-side">
  <div class="tf-box"><h3>Forecast 10 hari bursa</h3>${f?`<dl class="tf-dl">
   <div><dt>Projected close</dt><dd>Rp${rp(f.proj)} <small>${pct(100*f.med)}</small></dd></div>
   <div><dt>Kisaran (persentil 20–80)</dt><dd>Rp${rp(f.lo)}–${rp(f.hi)}</dd></div>
   <div><dt>Kisaran lebar (10–90)</dt><dd>Rp${rp(T.c*(1+f.p10))}–${rp(T.c*(1+f.p90))}</dd></div>
   <div><dt>Peluang mengalahkan pasar</dt><dd>${Math.round(100*f.pUp)}%</dd></div>
   <div><dt>Peluang sentuh R1 / R2</dt><dd>${Math.round(100*f.ups.filter(x=>x>=lv.r1/T.c-1).length/f.n)}% / ${Math.round(100*f.ups.filter(x=>x>=lv.r2/T.c-1).length/f.n)}%</dd></div>
   <div><dt>Peluang tutup di bawah S2</dt><dd>${Math.round(100*f.fws.filter(x=>x<=lv.s2/T.c-1).length/f.n)}%</dd></div>
   <div><dt>Bias · konviksi</dt><dd><span class="${tagCls(f.bias)}">${f.bias}</span> · ${f.conviction} <small>${f.techUp}/4 cek positif</small></dd></div>
   <div><dt>Analog</dt><dd>n=${f.n} (${f.self} dari ${T.sym} sendiri)</dd></div>
   ${real!=null?`<div><dt>Realisasi H+10</dt><dd class="${real>=T.c?'tf-up':'tf-dn'}">Rp${rp(real)} ${real>=f.lo&&real<=f.hi?'dalam kisaran':'di luar kisaran'}</dd></div>`:''}
  </dl>`:'<p class="tf-muted">Riwayat indikator belum cukup untuk forecast.</p>'}</div>
  <div class="tf-box"><h3>Level kunci</h3><dl class="tf-dl">
   <div><dt>R2</dt><dd class="tf-up">Rp${rp(lv.r2)}</dd></div><div><dt>R1</dt><dd class="tf-up">Rp${rp(lv.r1)}</dd></div>
   <div><dt>S1</dt><dd class="tf-dn">Rp${rp(lv.s1)}</dd></div><div><dt>S2 · batas tesis</dt><dd class="tf-dn">Rp${rp(lv.s2)}</dd></div>
   <div><dt>ATR 14</dt><dd>Rp${rp(lv.atr)} (${dec(100*lv.atr/T.c,1)}%)</dd></div></dl></div>
 </div></div>
 <div class="tf-cols">
  <article class="tf-box tf-wide"><div class="tf-narr-head"><h3>Tesis</h3><div class="tf-narr-ctl" id="tfNarrCtl"></div></div><div id="tfNarrBody">${templateHTML(T)}</div><p class="tf-narr-note" id="tfNarrNote"></p></article>
  <article class="tf-box"><h3>Pendukung tesis</h3><ul class="tf-ul tf-pro">${T.pros.map(x=>`<li>${x}</li>`).join('')||'<li>–</li>'}</ul></article>
  <article class="tf-box"><h3>Risiko &amp; yang melemahkan</h3><ul class="tf-ul tf-con">${T.cons.map(x=>`<li>${x}</li>`).join('')||'<li>Tidak ada catatan risiko teknikal menonjol.</li>'}</ul></article>
  ${f?`<article class="tf-box tf-wide"><h3>Analog historis terdekat</h3><div class="tf-tw"><table class="tf-t"><thead><tr><th>Saham</th><th>Tanggal</th><th>Return 10 sesi vs pasar</th></tr></thead><tbody>${f.analogs.map(a=>`<tr><td>${a.sym}</td><td>${(([y,m,d])=>+d+' '+MON[m-1].slice(0,3)+' '+y)(a.date.split('-'))}</td><td class="${a.fwd>=0?'tf-up':'tf-dn'}">${pct(100*a.fwd)}</td></tr>`).join('')}</tbody></table></div><p class="tf-src">Fitur analog: ${FEAT_NAMES.join(', ')}. Jarak dihitung setelah standardisasi.</p></article>`:''}
 </div></section>`;
 tfChart(document.getElementById('tfChart'),T);
 narrInit(T);
 host._T=T;
}
function calibStats(minScore=3,days=30){
 let n=0,inR=0,dirN=0,dirHit=0,ae=0,down=0;const byC={Tinggi:[0,0],Sedang:[0,0],Rendah:[0,0]};const end=N-1-H,start=Math.max(MINI+5,end-days+1);
 for(let at=start;at<=end;at++)for(const it of picksEngine.consensus(at,minScore)){
  const f=forecast(it.symbol,at),real=E[it.symbol].c[at+H];if(!f||!(real>0))continue;
  n++;if(real<f.close)down++;if(real>=f.lo&&real<=f.hi)inR++;ae+=Math.abs(real/f.proj-1);
  if(f.bias!=='Netral'){dirN++;const ok=(f.bias==='Bullish')===(real>f.close);if(ok)dirHit++;byC[f.conviction][0]++;if(ok)byC[f.conviction][1]++;}
 }
 return {n,inR,dirN,dirHit,ae,start,end,down,byC};
}
function calibrate(){
 const box=document.getElementById('tfCalib');if(!box)return;
 box.innerHTML='<div class="tf-note">Menghitung…</div>';
 setTimeout(()=>{
  const {n,inR,dirN,dirHit,ae,start,end,down,byC}=calibStats(state.minScore,30);
  box.innerHTML=n?`<div class="tf-calib"><div><span>Forecast diuji</span><b>${n}</b><small>${dLong(U.days[start])} – ${dLong(U.days[end])}</small></div><div><span>Realisasi dalam kisaran 20–80</span><b>${Math.round(100*inR/n)}%</b><small>sasaran sekitar 60%</small></div><div><span>Arah bias tepat</span><b>${dirN?Math.round(100*dirHit/dirN)+'%':'–'}</b><small>${dirN} non-netral · pembanding: ${Math.round(100*down/n)}% saham konsensus memang turun</small></div><div><span>Rata-rata selisih absolut</span><b>${dec(100*ae/n,1)}%</b><small>terhadap projected close</small></div></div><p class="tf-src">Arah tepat per konviksi: ${['Tinggi','Sedang','Rendah'].map(k=>`${k} ${byC[k][0]?Math.round(100*byC[k][1]/byC[k][0])+'% (n='+byC[k][0]+')':'–'}`).join(' · ')}</p>`:'<div class="tf-note">Belum ada forecast lampau yang bisa dinilai.</div>';
 },20);
}
function onClick(e){
 const b=e.target.closest('[data-tf]');if(!b)return;const a=b.dataset.tf;
 if(a==='open'){state.sel=b.dataset.s;renderDetail(state.sel);window.scrollTo({top:0,behavior:'smooth'});}
 else if(a==='back'){state.sel=null;renderList();}
 else if(a==='calib')calibrate();
 else if(a==='nwrite'&&host._T)narrWrite(host._T);
 else if(a==='nmode'&&host._T){narrMode=b.dataset.v;narrShow(host._T);}
 else if(a==='copy'&&host._T){const t=telegramText(host._T);(navigator.clipboard?navigator.clipboard.writeText(t):Promise.reject()).then(()=>{b.textContent='Tersalin';setTimeout(()=>b.textContent='Salin teks Telegram',1600);}).catch(()=>{const ta=document.createElement('textarea');ta.value=t;document.body.append(ta);ta.select();try{document.execCommand('copy');b.textContent='Tersalin';}catch{}ta.remove();});}
 else if(a==='png'){const cv=document.createElement('canvas');drawCard(cv,host._T);const l=document.createElement('a');l.download=`${host._T.sym}-tesis-${host._T.date}.png`;l.href=cv.toDataURL('image/png');l.click();}
}
function onChange(e){
 if(e.target.id==='tfDate'){state.at=Number(e.target.value);state.sel=null;renderList();}
 if(e.target.id==='tfMin'){state.minScore=Number(e.target.value);state.sel=null;renderList();}
}
function setDate(dateStr){
 const idx=dateStr?U.days.indexOf(dateStr):-1;
 if(idx>=0&&idx!==state.at){state.at=idx;state.sel=null;if(host)renderList();}
}
function open(){
 if(!host){host=hostEl;host.addEventListener('click',onClick);host.addEventListener('change',onChange);}
 if(!host.innerHTML)host.innerHTML='<div class="loading"><span class="spin"></span>Menyusun tesis…</div>';
 setTimeout(()=>state.sel?renderDetail(state.sel):renderList(),10);
}
return {bank,CFG,calibStats,open,setDate,build,forecast,levels,telegramText,state};
}
