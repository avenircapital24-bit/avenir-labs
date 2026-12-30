// Grafik harian saham konsensus dengan level, proyeksi 10 sesi, volume, RSI, MACD, dan arus asing.
import { num, pct as persen, rp, sah, tglPanjang, tglPendek } from '../format.js';

const H=10,klip='wl-klip',pct=(v,d=2)=>persen(v,d);
const IC={win:null,real:true,ro:null};
/** @param s keluaran deret() @param days tanggal sesi @param at sesi sinyal */
export function grafikTesis(box,T,s,days,at){
 IC.win??=innerWidth<520?66:100;const N=days.length,f=T.fc,lv=T.lv,NSV='http://www.w3.org/2000/svg';
 const mk=(t,a,p)=>{const e=document.createElementNS(NSV,t);for(const k in a)e.setAttribute(k,a[k]);p&&p.appendChild(e);return e;};
 const tx=(p,x,y,t,st,a)=>{const e=mk('text',Object.assign({x,y,'font-size':11,style:'fill:var(--wl-redup)'+(st?';'+st:'')},a||{}),p);e.textContent=t;return e;};
 const ctl=`<div class="wl-kendali"><div class="wl-legenda"><span><i style="background:var(--wl-biru)"></i>MA20</span><span><i style="background:var(--wl-sedang)"></i>MA60</span>${T.garis?.length?`<span><i style="background:var(--wl-utama)"></i>${T.pola.nama}</span>`:''}<span><i class="dash" style="border-color:var(--wl-naik)"></i>Ke R2</span><span><i class="dash" style="border-color:var(--wl-sedang)"></i>Dasar (proyeksi)</span><span><i class="dash" style="border-color:var(--wl-turun)"></i>Ke S2</span></div>
 <div class="wl-saklar">${[[22,'1 bulan'],[66,'3 bulan'],[100,'100 sesi'],[0,'Semua']].map(([v,l])=>`<button type="button" data-icw="${v}" aria-pressed="${IC.win===v}">${l}</button>`).join('')}${at+1<N?`<button type="button" data-icr="1" aria-pressed="${IC.real}">Realisasi</button>`:''}</div></div>
 <div class="wl-baca" data-baca></div><div class="wl-svg"></div>`;
 box.innerHTML=ctl;const sv=box.querySelector('.wl-svg');
 const draw=()=>{
  sv.innerHTML='';const W=sv.clientWidth||600,mob=W<520;
  const from=IC.win?Math.max(0,at-IC.win+1):Math.max(0,s.c.findIndex(x=>x!=null)),realEnd=IC.real?Math.min(N-1,at+H):at,nb=at-from+1,slots=nb/(mob?.76:.68);
  const padL=mob?40:48,padR=mob?84:112,top=6,hP=mob?260:340,hV=mob?50:58,hR=mob?44:50,hM=mob?56:64,hF=mob?44:50,gap=34;
  const yV=top+hP+gap,yR=yV+hV+gap,yM=yR+hR+gap,yF=yM+hM+gap,Ht=yF+hF+22;
  const svg=mk('svg',{viewBox:`0 0 ${W} ${Ht}`,height:Ht,width:'100%',role:'img','aria-label':`Grafik harian ${T.sym} dengan MA20, MA60, level, proyeksi 10 sesi, volume, RSI, MACD dan arus asing`},sv);
  const pw=W-padL-padR,stp=pw/slots,cw=Math.max(1.4,stp*.62),xA0=padL+stp*nb,xE=xA0+(padL+pw-xA0)*.9,stF=(xE-xA0)/H,X=i=>i<=at?padL+stp*(i-from+.5):xA0+stF*(i-at);
  let hi=-Infinity,lo=Infinity;for(let i=from;i<=realEnd;i++){if(!s.live[i])continue;hi=Math.max(hi,s.h[i]);lo=Math.min(lo,s.l[i]);}
  for(const v of [lv.r2,lv.r1,lv.s1,lv.s2,f&&f.proj].filter(sah)){hi=Math.max(hi,v);lo=Math.min(lo,v);}
  const pd=(hi-lo)*.06;hi+=pd;lo-=pd;const Y=v=>top+(hi-v)/(hi-lo)*hP;
  const r=(hi-lo)/6,p10=10**Math.floor(Math.log10(r)),m=r/p10,sp=(m<1.5?1:m<3?2:m<7?5:10)*p10;
  for(let v=Math.ceil(lo/sp)*sp;v<hi;v+=sp){mk('line',{x1:padL,x2:padL+pw,y1:Y(v),y2:Y(v),style:'stroke:var(--wl-garis)'},svg);tx(svg,padL-6,Y(v)+4,rp(v),'',{'font-size':10.5,'text-anchor':'end'});}
  const xA=X(at)+stp/2;
  mk('rect',{x:xA,y:top,width:padL+pw-xA,height:hP,style:'fill:var(--wl-lunak);opacity:.45'},svg);
  mk('line',{x1:xA,x2:xA,y1:top,y2:Ht-18,'stroke-dasharray':'2 3',style:'stroke:var(--wl-redup);opacity:.7'},svg);
  {const a0=lv.atr||T.c*.02,c0=T.c,proj=f?f.proj:c0,P={
    up:[c0,c0-.3*a0,lv.r1,lv.r1-.4*a0,(lv.r1+lv.r2)/2,lv.r2],
    base:[c0,c0-.3*a0,(c0+proj)/2+.35*a0,(c0+proj)/2-.2*a0,proj+.15*a0,proj],
    dn:[c0,c0+.1*a0,lv.s1,(lv.s1+lv.s2)/2+.15*a0,lv.s2+.2*a0,lv.s2]};
   const col={up:'--wl-naik',base:'--wl-sedang',dn:'--wl-turun'};
   for(const k in P){const p=P[k];let d='';p.forEach((v,j)=>{const x=xA+(X(at+H)-xA)*j/(p.length-1);d+=(j?'L':'M')+x.toFixed(1)+','+Y(v).toFixed(1);});
    mk('path',{d,fill:'none','stroke-dasharray':'5 4','stroke-width':1.6,style:`stroke:var(${col[k]})`},svg);mk('circle',{cx:X(at+H),cy:Y(p.at(-1)),r:3.4,style:`fill:var(${col[k]})`},svg);}
   mk('circle',{cx:xA,cy:Y(c0),r:3,style:'fill:var(--wl-tinta)'},svg);}
  const LV=[['R2',lv.r2,'--wl-naik'],['R1',lv.r1,'--wl-naik'],['S1',lv.s1,'--wl-sedang'],['S2',lv.s2,'--wl-turun']].filter(z=>sah(z[1]));
  LV.sort((a,b)=>b[1]-a[1]);const BY=[];LV.forEach(([,v],j)=>{BY[j]=Math.max(Y(v),j?BY[j-1]+20:top+9);});const ov=BY.length?BY.at(-1)-(top+hP-9):0;if(ov>0){for(let j=BY.length-1;j>=0;j--){BY[j]-=ov;if(j&&BY[j-1]>BY[j]-20)BY[j-1]=BY[j]-20;}}
  LV.forEach(([k,v,c],j)=>{const y=Y(v);if(k!=='EST')mk('line',{x1:padL,x2:padL+pw,y1:y,y2:y,'stroke-dasharray':'4 4',style:`stroke:var(${c});opacity:.7`},svg);
   const by=BY[j];mk('rect',{x:padL+pw-3,y:y-1.5,width:6,height:3,rx:1,style:`fill:var(${c})`},svg);
   mk('rect',{x:padL+pw+10,y:by-9,width:padR-12,height:18,rx:4,style:'fill:var(--wl-lunak)'},svg);tx(svg,padL+pw+15,by+4,k==='EST'?'Proyeksi':k,`fill:var(${c});font-weight:700`,{'font-size':mob?9.5:10.5});tx(svg,W-4,by+4,rp(v),'fill:var(--wl-tinta);font-weight:650',{'text-anchor':'end','font-size':mob?9.5:10.5});});
  for(let i=from;i<=realEnd;i++){if(!s.live[i])continue;const c=s.c[i]>=s.badan[i]?'--wl-naik':'--wl-turun',g=mk('g',{style:`opacity:${i>at?.5:1}`},svg);
   mk('line',{x1:X(i),x2:X(i),y1:Y(s.h[i]),y2:Y(s.l[i]),style:`stroke:var(${c})`},g);mk('rect',{x:X(i)-cw/2,y:Y(Math.max(s.badan[i],s.c[i])),width:cw,height:Math.max(1,Math.abs(Y(s.badan[i])-Y(s.c[i]))),style:`fill:var(${c})`},g);}
  const line=(arr,c,yf,w,a,b)=>{let d='';for(let i=a;i<=b;i++){if(arr[i]==null)continue;d+=(d?'L':'M')+X(i).toFixed(1)+','+yf(arr[i]).toFixed(1);}mk('path',{d,fill:'none','stroke-width':w||1.3,style:`stroke:var(${c})`},svg);};
  {const cp=mk('clipPath',{id:klip},mk('defs',{},svg));mk('rect',{x:padL,y:top,width:pw,height:hP},cp);}
  line(s.ma20,'--wl-biru',Y,1.4,from,realEnd);line(s.ma60,'--wl-sedang',Y,1.4,from,realEnd);
  // garis pola dari Terminal: garis batasnya tebal, sudut-sudutnya tipis dengan titik
  for(const {titik,sudut} of T.garis||[]){mk('path',{d:titik.map(([i,v],k)=>(k?'L':'M')+(padL+stp*(i-from+.5)).toFixed(1)+','+Y(v).toFixed(1)).join(''),fill:'none','stroke-width':sudut?1:2.2,'clip-path':'url(#'+klip+')',style:'stroke:var(--wl-utama);opacity:'+(sudut?.55:1)},svg);if(sudut)titik.forEach(([i,v])=>{if(i>=from)mk('circle',{cx:X(i),cy:Y(v),r:3,'clip-path':'url(#'+klip+')',style:'fill:var(--wl-utama)'},svg);});}
  svg.querySelectorAll('path').forEach((p,k,a)=>{if(k>=a.length-2-(T.garis?.length||0))p.setAttribute('clip-path','url(#'+klip+')');});
  const head=(y,t,id)=>{mk('line',{x1:0,x2:W,y1:y-20,y2:y-20,style:'stroke:var(--wl-garis)'},svg);tx(svg,0,y-6,t,'fill:var(--wl-tinta);font-weight:700',{'font-size':12});tx(svg,W-2,y-6,'','fill:var(--wl-tinta);font-weight:650',{id,'text-anchor':'end','font-size':12});};
  let vm=0;for(let i=from;i<=realEnd;i++)vm=Math.max(vm,s.v[i]||0);
  head(yV,'VOLUME','icV');for(let i=from;i<=realEnd;i++){const h=(s.v[i]||0)/(vm||1)*hV;mk('rect',{x:X(i)-cw/2,y:yV+hV-h,width:cw,height:h,style:`fill:var(${s.c[i]>=s.badan[i]?'--wl-naik':'--wl-turun'});opacity:${i>at?.45:.8}`},svg);}
  const YR=v=>yR+(100-v)/100*hR;head(yR,'RSI 14','icR');for(const v of [30,50,70])mk('line',{x1:padL,x2:padL+pw,y1:YR(v),y2:YR(v),'stroke-dasharray':v===50?'':'3 3',style:'stroke:var(--wl-garis)'},svg);[30,70].forEach(v=>tx(svg,padL+pw+6,YR(v)+4,String(v),'',{'font-size':10}));line(s.rsi,'--wl-sedang',YR,1.2,from,realEnd);
  let mm=1e-9;for(let i=from;i<=realEnd;i++)mm=Math.max(mm,Math.abs(s.macd[i]||0),Math.abs(s.sig[i]||0),Math.abs(s.hist[i]||0));mm*=1.1;const YM=v=>yM+hM/2-v/mm*hM/2;
  head(yM,'MACD 12/26/9','icM');mk('line',{x1:padL,x2:padL+pw,y1:YM(0),y2:YM(0),style:'stroke:var(--wl-garis)'},svg);
  for(let i=from;i<=realEnd;i++){const v=s.hist[i];if(v==null)continue;mk('rect',{x:X(i)-cw/2,y:Math.min(YM(0),YM(v)),width:cw,height:Math.abs(YM(v)-YM(0)),style:`fill:var(${v>=0?'--wl-naik':'--wl-turun'});opacity:${i>at?.4:.7}`},svg);}
  line(s.macd,'--wl-biru',YM,1.1,from,realEnd);line(s.sig,'--wl-sedang',YM,1.1,from,realEnd);
  const fp=i=>(s.v[i]||0)>0&&s.fn[i]!=null?100*s.fn[i]/(s.v[i]):null;let fm=1e-9;for(let i=from;i<=realEnd;i++){const v=fp(i);if(v!=null)fm=Math.max(fm,Math.abs(v));}
  const YF=v=>yF+hF/2-v/fm*hF/2;head(yF,'ASING BERSIH','icF');mk('line',{x1:padL,x2:padL+pw,y1:YF(0),y2:YF(0),'stroke-dasharray':'3 3',style:'stroke:var(--wl-garis)'},svg);
  for(let i=from;i<=realEnd;i++){const v=fp(i);if(v==null)continue;mk('rect',{x:X(i)-cw/2,y:Math.min(YF(0),YF(v)),width:cw,height:Math.max(.5,Math.abs(YF(v)-YF(0))),style:`fill:var(${v>=0?'--wl-naik':'--wl-turun'});opacity:${i>at?.45:.8}`},svg);}
  const span=realEnd-from+1,ev=Math.ceil(span/Math.max(3,Math.floor(pw/90)));for(let i=from;i<=realEnd;i+=ev)tx(svg,i===from?padL:X(i),Ht-5,tglPendek(days[i]),'',{'font-size':10,'text-anchor':i===from?'start':'middle'});
  tx(svg,X(at+H),Ht-5,'H+10','',{'font-size':10,'text-anchor':'middle'});
  const cx=mk('line',{y1:top,y2:Ht-18,style:'stroke:var(--wl-tinta);opacity:0'},svg),dot=mk('circle',{r:3.5,style:'fill:var(--wl-tinta);opacity:0'},svg);
  const hit=mk('rect',{x:padL,y:top,width:pw,height:Ht-top-18,fill:'none','pointer-events':'all',style:'cursor:crosshair'},svg);
  const show=i=>{const c=s.c[i],o=s.o[i],ch=i>0&&s.c[i-1]?100*(c/s.c[i-1]-1):null,fv=fp(i),q=id=>svg.querySelector('#'+id);
   box.querySelector('[data-baca]').innerHTML=`<b>${tglPanjang(days[i])}</b>${i>at?' · realisasi':''}<span>O <b>${rp(o)}</b></span><span>H <b>${rp(s.h[i])}</b></span><span>L <b>${rp(s.l[i])}</b></span><span>C <b class="${c>=s.badan[i]?'naik':'turun'}">${rp(c)}</b> ${ch!=null?pct(ch):''}</span><span>MA20 <b>${rp(s.ma20[i])}</b></span><span>MA60 <b>${rp(s.ma60[i])}</b></span>`;
   q('icV').textContent=`${num((s.v[i]||0)/1e6,1)} jt lbr · ${num(s.vr[i])}×`;q('icR').textContent=num(s.rsi[i]);q('icM').textContent=mob?`${num(s.macd[i],1)} · ${num(s.sig[i],1)} · Δ ${num(s.hist[i],1)}`:`MACD ${num(s.macd[i])} · SINYAL ${num(s.sig[i])} · Δ ${num(s.hist[i])}`;q('icF').textContent=fv==null?'–':pct(fv,1)+' dari volume';};
  const pick=e=>{const b=svg.getBoundingClientRect(),px=((e.touches?e.touches[0].clientX:e.clientX)-b.left)*W/b.width;const i=Math.max(from,Math.min(realEnd,from+Math.floor((px-padL)/stp)));cx.setAttribute('x1',X(i));cx.setAttribute('x2',X(i));cx.style.opacity=.35;dot.setAttribute('cx',X(i));dot.setAttribute('cy',Y(s.c[i]));dot.style.opacity=1;show(i);};
  hit.addEventListener('pointermove',pick);hit.addEventListener('pointerdown',pick);hit.addEventListener('touchmove',pick,{passive:true});
  hit.addEventListener('pointerleave',()=>{cx.style.opacity=0;dot.style.opacity=0;show(at);});show(at);
 };
 box.onclick=e=>{const w=e.target.closest('[data-icw]'),rr=e.target.closest('[data-icr]');if(w){IC.win=+w.dataset.icw;grafikTesis(box,T,s,days,at);}else if(rr){IC.real=!IC.real;grafikTesis(box,T,s,days,at);}};
 if(IC.ro)IC.ro.disconnect();let lebar=0;const ubah=()=>{if(!sv.isConnected){IC.ro.disconnect();return;}if(sv.clientWidth&&Math.abs((sv.clientWidth||0)-lebar)>2){lebar=sv.clientWidth;draw();}};draw();lebar=sv.clientWidth;if(typeof ResizeObserver!=='undefined'){IC.ro=new ResizeObserver(ubah);IC.ro.observe(sv);}
}
const COL={bg:'#1c2c22',head:'#17251c',panel:'#1e3024',grid:'#2d4435',ink:'#f2f7ef',ink2:'#c2d6c3',muted:'#8fa692',green:'#7fd18f',red:'#ee8a78',ma20:'#e1eede',ma60:'#d6bb5e',amber:'#e0b25c',cone:'rgba(201,162,39,.16)'};
/** Kartu gambar PNG, warnanya tetap karena dibagikan di luar halaman. */
export function kartuPng(cv,T,s,days,at){
 const W=860,HH=1100,dpr=2,N=days.length,f=T.fc,lv=T.lv;
 cv.width=W*dpr;cv.height=HH*dpr;cv.style.width='100%';cv.style.maxWidth=W+'px';cv.style.aspectRatio=W+'/'+HH;
 const g=cv.getContext('2d');g.setTransform(dpr,0,0,dpr,0,0);
 const F=(w,sz)=>`${w} ${sz}px Arial,Arimo,'Liberation Sans',sans-serif`;
 const txt=(t,x,y,o={})=>{g.font=F(o.w||400,o.s||12);g.fillStyle=o.c||COL.ink;g.textAlign=o.a||'left';g.textBaseline=o.b||'alphabetic';g.fillText(t,x,y);};
 g.fillStyle=COL.bg;g.fillRect(0,0,W,HH);
 g.fillStyle=COL.head;g.fillRect(0,0,W,74);
 txt('Avenir',40,44,{w:700,s:30});g.font=F(700,30);const aw=g.measureText('Avenir').width;txt('Labs',40+aw,44,{w:400,s:30,c:COL.green});
 txt('AVENIR RESEARCH · TESIS & FORECAST',40,62,{w:700,s:10,c:COL.ink2});
 txt(tglPanjang(T.date).toUpperCase(),W-40,38,{w:700,s:13,a:'right'});txt('GRAFIK HARIAN / IDX',W-40,56,{s:10,c:COL.muted,a:'right'});
 txt(T.sym,40,140,{w:700,s:52});txt('IDX / IDR',42,160,{s:11,c:COL.muted});
 txt(rp(T.c),W-40,132,{w:700,s:40,a:'right'});txt(`${pct(T.chg)} / HARI`,W-40,154,{w:700,s:11,c:T.chg>=0?COL.green:COL.red,a:'right'});
 txt(`${T.st.k} · ${(f?f.bias:'–').toUpperCase()}`,42,190,{w:700,s:12,c:COL.amber});txt(`SESI ${tglPendek(T.date)}`,W-40,190,{s:10,c:COL.muted,a:'right'});
 // panel harga
 const L=70,R=W-200,PT=215,PB=600,bars=Math.min(at+1,90),from=at-bars+1,slots=bars+H+2,xw=(R-L)/slots,X=i=>L+(i-from+.5)*xw;
 let mx=-Infinity,mn=Infinity;for(let i=from;i<=at;i++){mx=Math.max(mx,s.h[i]);mn=Math.min(mn,s.l[i]);}
 for(const v of [lv.r2,lv.s2,f&&f.hi,f&&f.lo].filter(sah)){mx=Math.max(mx,v);mn=Math.min(mn,v);}
 const pad=(mx-mn)*.08;mx+=pad;mn-=pad;const Y=v=>PB-(v-mn)/(mx-mn)*(PB-PT);
 g.strokeStyle=COL.grid;g.lineWidth=1;
 const step=Math.pow(10,Math.floor(Math.log10((mx-mn)/4)));const st2=[1,2,2.5,5,10].map(k=>k*step).find(k=>(mx-mn)/k<=6)||step*10;
 for(let v=Math.ceil(mn/st2)*st2;v<=mx;v+=st2){g.beginPath();g.moveTo(L,Y(v));g.lineTo(R,Y(v));g.stroke();txt(rp(v),L-8,Y(v)+3,{s:9,c:COL.muted,a:'right'});}
 g.beginPath();g.moveTo(X(at)+xw/2,PT);g.lineTo(X(at)+xw/2,HH-170);g.strokeStyle='#445c4a';g.stroke();
 txt('— MA20',L+6,PT-6,{s:9,c:COL.ma20});txt('— MA60',L+58,PT-6,{s:9,c:COL.ma60});
 const cw=Math.max(1.5,xw*.62);
 for(let i=from;i<=at;i++){if(!s.live[i])continue;const up=s.c[i]>=s.badan[i],cc=up?COL.green:COL.red;g.strokeStyle=cc;g.fillStyle=cc;g.beginPath();g.moveTo(X(i),Y(s.h[i]));g.lineTo(X(i),Y(s.l[i]));g.stroke();const y1=Y(Math.max(s.badan[i],s.c[i])),y2=Y(Math.min(s.badan[i],s.c[i]));g.fillRect(X(i)-cw/2,y1,cw,Math.max(1,y2-y1));}
 const line=(arr,col)=>{g.beginPath();let st=false;for(let i=from;i<=at;i++){if(arr[i]==null)continue;st?g.lineTo(X(i),Y(arr[i])):g.moveTo(X(i),Y(arr[i]));st=true;}g.strokeStyle=col;g.lineWidth=1.3;g.stroke();g.lineWidth=1;};
 line(s.ma20,COL.ma20);line(s.ma60,COL.ma60);
 if(T.garis?.length){g.save();g.beginPath();g.rect(L,PT,R-L,PB-PT);g.clip();for(const {titik,sudut} of T.garis){g.beginPath();titik.forEach(([i,v],k)=>k?g.lineTo(X(i),Y(v)):g.moveTo(X(i),Y(v)));g.strokeStyle=COL.amber;g.globalAlpha=sudut?.5:1;g.lineWidth=sudut?1:2;g.stroke();}g.restore();txt('— '+T.pola.nama,L+110,PT-6,{s:9,c:COL.amber});}
 // realisasi (jika hari lampau)
 g.fillStyle='rgba(185,194,189,.55)';for(let i=at+1;i<=Math.min(N-1,at+H);i++)if(s.live[i]){g.beginPath();g.arc(X(i),Y(s.c[i]),2,0,7);g.fill();}
 if(f){const x0=X(at),x1=X(at+H);g.fillStyle=COL.cone;g.beginPath();g.moveTo(x0,Y(T.c));g.lineTo(x1,Y(f.hi));g.lineTo(x1,Y(f.lo));g.closePath();g.fill();g.setLineDash([4,3]);g.strokeStyle=COL.ma60;g.beginPath();g.moveTo(x0,Y(T.c));g.lineTo(x1,Y(f.proj));g.stroke();g.setLineDash([]);}
 // level + label kanan
 const lab=[['R2',lv.r2,COL.green],['R1',lv.r1,COL.green],['EST. CLOSE',f?f.proj:null,COL.ma60],['S1',lv.s1,COL.red],['S2',lv.s2,COL.red]].filter(z=>sah(z[1]));
 const boxX=R+40,boxY0=Math.max(PT,Math.min(PB-lab.length*24,Y(lv.r2)-12));
 lab.forEach(([n,v,cc],k)=>{const y=Y(v),by=boxY0+k*24;g.setLineDash([2,3]);g.strokeStyle='rgba(185,194,189,.35)';g.beginPath();g.moveTo(X(from+Math.floor(bars*.75)),y);g.lineTo(R,y);g.stroke();g.setLineDash([]);g.strokeStyle='#445c4a';g.beginPath();g.moveTo(R,y);g.lineTo(boxX-4,by+8);g.stroke();g.fillStyle=COL.panel;g.fillRect(boxX,by,W-40-boxX,18);txt(n,boxX+6,by+13,{w:700,s:9,c:cc});txt(rp(v),W-46,by+13,{w:700,s:10,a:'right'});});
 // sub-panel
 const sub=(y0,h,label,right,fnDraw)=>{g.strokeStyle=COL.grid;g.beginPath();g.moveTo(40,y0-16);g.lineTo(W-40,y0-16);g.stroke();txt(label,40,y0-2,{w:700,s:10,c:COL.ink2});txt(right,W-40,y0-2,{s:10,c:COL.ink2,a:'right'});fnDraw(y0+6,h);};
 const bars2=(arr,y0,h,colFn)=>{let m=0;for(let i=from;i<=at;i++)m=Math.max(m,Math.abs(arr[i]||0));if(!m)return;for(let i=from;i<=at;i++){const v=arr[i]||0,hh=Math.abs(v)/m*h;g.fillStyle=colFn(i,v);g.fillRect(X(i)-cw/2,y0+h-hh,cw,hh);}};
 sub(640,40,'VOLUME',`${num(T.vr)}× / RATA-RATA 20`,(y,h)=>bars2(s.v,y,h,i=>s.c[i]>=s.badan[i]?'rgba(127,209,143,.6)':'rgba(238,138,120,.6)'));
 sub(712,36,'RSI 14',num(T.rsi),(y,h)=>{const Yr=v=>y+h-(v/100)*h;g.strokeStyle=COL.grid;for(const v of [30,70]){g.beginPath();g.moveTo(L,Yr(v));g.lineTo(R,Yr(v));g.stroke();}g.beginPath();let st=false;for(let i=from;i<=at;i++){if(s.rsi[i]==null)continue;st?g.lineTo(X(i),Yr(s.rsi[i])):g.moveTo(X(i),Yr(s.rsi[i]));st=true;}g.strokeStyle=COL.ma20;g.stroke();});
 sub(780,40,'MACD 12/26/9',`MACD ${num(s.macd[at])}  SINYAL ${num(s.sig[at])}  Δ ${num(T.hist)}`,(y,h)=>{let m=0;for(let i=from;i<=at;i++)m=Math.max(m,Math.abs(s.macd[i]||0),Math.abs(s.sig[i]||0),Math.abs(s.hist[i]||0));if(!m)return;const mid=y+h/2,Ym=v=>mid-v/m*h/2;for(let i=from;i<=at;i++){const v=s.hist[i]||0;g.fillStyle=v>=0?'rgba(127,209,143,.6)':'rgba(238,138,120,.6)';g.fillRect(X(i)-cw/2,Math.min(mid,Ym(v)),cw,Math.abs(Ym(v)-mid));}for(const [arr,cc] of [[s.macd,COL.ma20],[s.sig,COL.ma60]]){g.beginPath();let st=false;for(let i=from;i<=at;i++){if(arr[i]==null)continue;st?g.lineTo(X(i),Ym(arr[i])):g.moveTo(X(i),Ym(arr[i]));st=true;}g.strokeStyle=cc;g.stroke();}});
 sub(852,40,'FREKUENSI',`${num(T.fr)}× / RATA-RATA 20`,(y,h)=>{bars2(s.f,y,h,()=>'rgba(185,194,189,.55)');const ticks=[from,from+Math.floor(bars/4),from+Math.floor(bars/2),from+Math.floor(3*bars/4),at];for(const i of ticks)txt(tglPendek(days[i]),X(i),y+h+13,{s:9,c:COL.muted,a:'center'});txt('H+10',X(at+H),y+h+13,{s:9,c:COL.muted,a:'center'});});
 // strip bawah
 const y=948;g.strokeStyle=COL.grid;g.beginPath();g.moveTo(40,y);g.lineTo(W-40,y);g.stroke();
 const cols=[['STRUKTUR',T.st.k,COL.amber],['VOLUME',`${num(T.vr)}× RATA-RATA`,T.vr>=1?COL.green:COL.red],['BIAS 10 SESI',(f?f.bias:'–').toUpperCase(),f&&f.bias==='Bullish'?COL.green:f&&f.bias==='Bearish'?COL.red:COL.ink2],['KONVIKSI',(f?f.konviksi:'–').toUpperCase(),COL.ink2]];
 cols.forEach(([a,b,cc],k)=>{const x=40+k*(W-80)/4.6;txt(a,x,y+20,{w:700,s:9,c:COL.muted});txt(b,x,y+40,{w:700,s:12,c:cc});});
 txt(`SKOR +${T.net}`,W-40,y+40,{w:700,s:12,c:COL.green,a:'right'});
 g.strokeStyle=COL.grid;g.beginPath();g.moveTo(40,y+56);g.lineTo(W-40,y+56);g.stroke();
 txt(f?`Forecast 10 sesi ${rp(f.proj)} · kisaran ${rp(f.lo)}–${rp(f.hi)} · konviksi ${f.konviksi.toLowerCase()} · analog historis n=${f.n}`:'Forecast belum tersedia: riwayat indikator belum cukup.',40,y+80,{s:10,c:COL.muted});
 txt('Sumber: Avenir Research',40,y+98,{s:9,c:COL.faint||COL.muted});txt('Bukan rekomendasi transaksi',W-40,y+98,{s:9,c:COL.muted,a:'right'});
}

