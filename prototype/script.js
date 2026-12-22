'use strict';
// Labels table cells for the phone layout of .stack tables
new MutationObserver(()=>{for(const c of document.querySelectorAll('.stack td:not([data-l])')){let i=0,p=c;while(p=p.previousElementSibling)i+=p.colSpan;c.dataset.l=c.closest('table').rows[0].cells[i]?.textContent||''}}).observe(document,{childList:true,subtree:true});

{
const $=s=>document.querySelector(s);
const pad=n=>String(n).padStart(2,'0');
const ymd=d=>`${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`;
const pd=s=>{const[y,m,d]=s.split('-').map(Number);return new Date(y,m-1,d)};
const addD=(s,n)=>{const d=pd(s);d.setDate(d.getDate()+n);return ymd(d)};
const monday=s=>addD(s,-((pd(s).getDay()+6)%7));
const DOW=['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
const DAYL=['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
const DAYF=['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
const MON=['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
const MONL=['January','February','March','April','May','June','July','August','September','October','November','December'];
const wi=s=>(pd(s).getDay()+6)%7;
const dw=s=>DOW[wi(s)];
const fmtD=s=>{const d=pd(s);return d.getDate()+' '+MON[d.getMonth()]};
const dayS=s=>dw(s)+' '+fmtD(s);
const longD=s=>{const d=pd(s);return DAYL[d.getDay()]+', '+d.getDate()+' '+MONL[d.getMonth()]};
const hm=x=>pad(Math.floor(x)%24)+':'+pad(Math.round((x%1)*60));
const t12=x=>{x=((x%24)+24)%24;let h=Math.floor(x),m=Math.round((x-h)*60);if(m===60){h++;m=0}return `${h%12||12}${m?':'+pad(m):''}${h%24<12?'am':'pm'}`};
const rng=(s,e)=>`${t12(s)}–${t12(e)}`;
const toH=v=>{const[a,b]=v.split(':').map(Number);return a+(b||0)/60};
const fh=h=>`${Math.round(h*10)/10}h`;
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>S.cur==='₹'?'₹'+Math.round(n).toLocaleString('en-IN'):S.cur+Math.round(n).toLocaleString('en-AU');
const kmoney=n=>n>=1000?S.cur+(Math.round(n/100)/10)+'k':S.cur+Math.round(n);
const uid=()=>Math.random().toString(36).slice(2,10);
const plural=(n,w)=>`${n} ${n===1?w:w==='person'?'people':w+'s'}`;
const TODAY=ymd(new Date());
const PAL=['#2639e0','#e0352b','#d98a00','#5b3df5','#0f8a6a','#c2357a','#3f7fd6','#8a5a1f'];
const TK=['M','D','E'];
const KEY='shiftgrid-store-1',VER=3;
const TT={dashboard:'Dashboard',roster:'Roster',people:'People',requests:'Requests',reports:'Reports',me:'Employee app',setup:'Shift rules'};
let S,U,M={},hist=[];
const view=$('#view'),ov=$('#ov');

/* ---------- model helpers ----------
   A shift is {id,emp,date,s,e,brk,note} with s/e in hours from midnight (e may pass 24),
   or an all-day duty {id,emp,date,duty:'SR'} that carries no hours. */
const week=ws=>[...Array(7)].map((_,i)=>addD(ws,i));
const emp=id=>S.emps.find(e=>e.id===id);
const first=n=>n.split(' ')[0];
const band=x=>x.duty?'X':x.s<10?'M':x.s<15?'D':'E';
const bName=k=>k==='X'?'All-day duty':S.types[k].name;
const dur=x=>x.duty?0:Math.max(0,x.e-x.s-(x.brk||0)/60);
const brkS=m=>m>=60?`${m/60}h break`:`${m}m break`;
const onLeave=(id,d)=>S.leave.find(l=>l.emp===id&&l.status==='approved'&&l.from<=d&&l.to>=d);
const pendLeave=(id,d)=>S.leave.find(l=>l.emp===id&&l.status==='pending'&&l.from<=d&&l.to>=d);
const lvLabel=l=>l.kind==='Unavailable'||l.kind==='Day off'?l.kind:`${l.kind} leave`;
const lvClash=l=>l.kind==='Unavailable'?'marked unavailable':l.kind==='Day off'?'on a day off':`on ${l.kind.toLowerCase()} leave`;
const shOf=(id,d)=>S.shifts.filter(x=>x.emp===id&&x.date===d);
const timed=(id,d,skip)=>S.shifts.find(x=>x.emp===id&&x.date===d&&!x.duty&&x.id!==skip);
const inWk=(d,ws)=>d>=ws&&d<=addD(ws,6);
const wkHours=(id,ws,skip)=>S.shifts.reduce((a,x)=>a+(x.emp===id&&x.id!==skip&&inWk(x.date,ws)?dur(x):0),0);
const dutyDays=(id,ws)=>S.shifts.filter(x=>x.emp===id&&x.duty&&inWk(x.date,ws)).length;
const cost=x=>{const e=emp(x.emp);return e?dur(x)*(e.rate||0):0};
const trade=d=>S.trading[wi(d)];
const tradeS=d=>{const T=trade(d);return !T||T.closed?'Closed':rng(T.s,T.e)};
const tplT=(k,d)=>{const T=S.types[k],tr=trade(d);return{s:T.s,e:T.close&&tr&&!tr.closed?tr.e+.5:T.e}};
const slots=d=>{const T=trade(d),o=[];if(!T||T.closed)return o;for(let t=T.s;t<T.e-1e-6;t+=.5)o.push(t);return o};
const onFloor=(d,t)=>S.shifts.filter(x=>x.date===d&&!x.duty&&x.s<=t+1e-6&&x.e>=t+.5-1e-6&&emp(x.emp)).length;
function gapsDay(d){
  const o=[];let cur=null;
  slots(d).forEach(t=>{const n=S.minStaff-onFloor(d,t);
    if(n>0){if(cur&&Math.abs(cur.e-t)<1e-6){cur.e=t+.5;cur.n=Math.max(cur.n,n)}else{cur={d,s:t,e:t+.5,n};o.push(cur)}}else cur=null});
  return o;
}
const gapsD=ds=>ds.flatMap(gapsDay);
const pending=()=>S.leave.filter(l=>l.status==='pending').length+S.swaps.filter(s=>s.status==='pending').length;
const shiftTxt=x=>x.duty?`${x.duty} (all day)`:`${rng(x.s,x.e)}${x.brk?` (${brkS(x.brk)})`:''}${x.note?` ${x.note}`:''}`;

function warn(id,d,s,e,skip){
  const em=emp(id),l=onLeave(id,d);
  if(l)return l.kind==='Unavailable'?'Unavailable':l.kind==='Day off'?'Day off':'On leave';
  if(S.shifts.some(x=>x.emp===id&&x.date===d&&x.id!==skip))return 'Already working';
  if(s!=null){
    const p=timed(id,addD(d,-1),skip),n=timed(id,addD(d,1),skip);
    if((p&&24+s-p.e<S.rest)||(n&&24+n.s-e<S.rest))return 'Short rest';
    if(em&&em.hours&&wkHours(id,monday(d),skip)+(e-s)>em.hours)return 'Over max hours';
  }
  return '';
}
function issues(ws){
  const o=[];
  S.emps.forEach(e=>{
    week(ws).forEach(d=>{
      const m=shOf(e.id,d);
      if(m.length>1)o.push({e,d,id:m[1].id,k:'Double shift',msg:`${e.name} has ${m.length} shifts on ${dayS(d)}`});
      const l=m.length&&onLeave(e.id,d);
      if(l)o.push({e,d,id:m[0].id,k:lvLabel(l),msg:`${e.name} is ${lvClash(l)} but rostered on ${dayS(d)}`});
      const p=timed(e.id,addD(d,-1)),c=timed(e.id,d);
      if(p&&c){const g=24+c.s-p.e;if(g<S.rest)o.push({e,d,id:c.id,k:'Short rest',msg:`${e.name} gets only ${fh(g)} rest before ${dayS(d)}`})}
    });
    const h=wkHours(e.id,ws);
    if(e.hours&&h>e.hours)o.push({e,d:null,id:null,k:'Over max hours',msg:`${e.name}: ${fh(h)} in week of ${fmtD(ws)}, ${fh(h-e.hours)} over the ${e.hours}h limit`});
  });
  return o;
}
function upcoming(){
  const end=addD(TODAY,6),wks=[...new Set([monday(TODAY),monday(end)])];
  return wks.flatMap(issues).filter(i=>!i.d||(i.d>=TODAY&&i.d<=end));
}
// Fill each short period with the shift template that covers it best, giving it to whoever has the fewest hours.
function autofill(ws){
  let n=0;
  week(ws).forEach((d,di)=>{
    const skip=new Set();
    for(let it=0;it<60;it++){
      const short=slots(d).map(t=>({t,n:S.minStaff-onFloor(d,t)})).filter(x=>x.n>0);
      if(!short.length)break;
      const opts=TK.filter(k=>!skip.has(k)).map(k=>{const tt=tplT(k,d);return{k,...tt,score:short.reduce((a,x)=>a+(x.t>=tt.s-1e-6&&x.t+.5<=tt.e+1e-6?x.n:0),0)}}).filter(o=>o.score>0).sort((a,b)=>b.score-a.score);
      if(!opts.length)break;
      const o=opts[0];
      const c=S.emps.filter(e=>e.auto!==false).map((e,i)=>({e,h:wkHours(e.id,ws),r:(i+di*5)%S.emps.length})).filter(x=>!warn(x.e.id,d,o.s,o.e)).sort((a,b)=>a.h-b.h||a.r-b.r);
      if(!c.length){skip.add(o.k);continue}
      S.shifts.push({id:uid(),emp:c[0].e.id,date:d,s:o.s,e:o.e,brk:0,note:''});n++;
    }
  });
  return n;
}

/* ---------- roster data: week of 21 Dec 2026 ---------- */
function seed(){
  const W='2026-12-21';
  const P=[['Garima','Manager',false],['Gajalpreet'],['Amarpreet'],['Amandeep Kaur'],['Manpreet Kaur'],['Inderjit Kaur'],['Aqsa Usman'],
    ['Jaspreet Kaur'],['Gurmilan Kaur'],['Bhavi Chaudhari'],['Jagroop'],['Harleen'],['Gagandeep','New staff']];
  S={ver:VER,cur:'$',minStaff:2,rest:10,
    trading:[{s:9,e:22},{s:9,e:22},{s:9,e:22},{s:9,e:22},{s:9,e:23},{s:9,e:23},{s:9,e:22}],
    holidays:{'2026-12-25':'Christmas','2026-12-26':'Boxing Day'},
    types:{M:{name:'Opening',s:8.5,e:15.5},D:{name:'Midday',s:10.5,e:15.5},E:{name:'Closing',s:15.5,e:22.5,close:true}},
    emps:P.map((p,i)=>({id:'e'+(i+1),name:p[0],role:p[1]||'Team member',hours:0,rate:30,color:PAL[i%PAL.length],auto:p[2]!==false})),
    shifts:[],leave:[],swaps:[],pub:{[W]:true}};
  // times as written on the sheet: starts from 7 to 11 are morning, everything else is afternoon or evening
  const h12=(v,end)=>{let[a,b]=v.split(':').map(Number);const x=a+(b||0)/60;return end||a<7||a===12?(a===12?x:x+12):x};
  const id=n=>S.emps.find(e=>e.name===n).id;
  const R={
    'Gajalpreet':[,'10:30-3:30','8:30-3:30','8:30-3:30','8:30-11:30|60','4:00-11:30','8:30-3:30'],
    'Amarpreet':['3:30-10:30','3:30-10:30','3:30-10:30','3:30-10:30','8:30-11:30|60','4:00-11:30','3:30-10:30'],
    'Amandeep Kaur':['8:30-3:30','X','X','X','X','X','X'],
    'Inderjit Kaur':['3:30-10:30','8:30-3:30',,'8:30-3:30','10:30-11:30|60','8:30-4:00','8:30-3:30'],
    'Aqsa Usman':[,'3:30-10:30',,'3:30-10:30','3:30-11:30','5:00-11:00','3:30-10:30'],
    'Jaspreet Kaur':['5:30-10:00',,'3:30-10:30','X','6:00-10:00||eve',,'5:00-10:00||eve'],
    'Gurmilan Kaur':[,'5:30-10:30||kitchen','8:30-3:30',,'3:30-11:30','8:30-4:00','9:30-5:00'],
    'Bhavi Chaudhari':[,'5:30-10:00','5:30-10:00','5:30-10:00'],
    'Jagroop':['8:30-2:30||Chat section','8:30-2:30||Chat section',,'10:30-2:30','9:30-3:30','9:30-5:00'],
    'Harleen':[,,,'6:00-9:00',,'6:00-9:00','6:00-9:00'],
    'Gagandeep':['10:30-3:30','X','X','X','X','11:00-3:00','10:30-3:30']};
  Object.entries(R).forEach(([n,days])=>days.forEach((v,i)=>{
    if(!v)return;const d=addD(W,i),e=id(n);
    if(v==='X'){S.leave.push({id:uid(),emp:e,kind:'Unavailable',from:d,to:d,status:'approved',reason:'',at:W});return}
    const[t,brk,note]=v.split('|'),[a,b]=t.split('-');
    S.shifts.push({id:uid(),emp:e,date:d,s:h12(a),e:h12(b,true),brk:+brk||0,note:note||''});
  }));
  ['SR',,'SR','Wanneroo','SR','SR','SR'].forEach((v,i)=>{if(v)S.shifts.push({id:uid(),emp:id('Garima'),date:addD(W,i),duty:v,note:''})});
  S.leave.push({id:uid(),emp:id('Garima'),kind:'Day off',from:addD(W,1),to:addD(W,1),status:'approved',reason:'',at:W});
  // two sample requests, so the approval flow can be shown
  S.leave.push({id:uid(),emp:id('Manpreet Kaur'),kind:'Annual',from:'2026-12-29',to:'2026-12-30',status:'pending',reason:'',at:W});
  const hx=S.shifts.find(x=>x.emp===id('Harleen')&&x.date==='2026-12-26');
  if(hx)S.swaps.push({id:uid(),shift:hx.id,from:id('Harleen'),to:id('Bhavi Chaudhari'),status:'pending',reason:'',at:W});
}

/* ---------- shared bits ---------- */
const av=e=>`<span class="av" style="background:${e.color||'#555'}">${esc(e.name.split(' ').map(w=>w[0]).slice(0,2).join(''))}</span>`;
const fig=(l,v,c)=>`<div class="fig ${c||''}"><b>${v}</b><span>${l}</span></div>`;
const wkNav=ws=>`<button class="btn ic" data-act="wk" data-n="-7" aria-label="Previous week">‹</button><button class="btn" data-act="wk" data-n="0">This week</button><button class="btn ic" data-act="wk" data-n="7" aria-label="Next week">›</button><h2>${fmtD(ws)} – ${fmtD(addD(ws,6))} ${pd(addD(ws,6)).getFullYear()}</h2>`;
const hoursTxt=(e,ws)=>{const h=wkHours(e.id,ws),dd=dutyDays(e.id,ws);return h||!dd?`${fh(h)}${e.hours?` of ${e.hours}h`:''}`:plural(dd,'duty day')};
function chip(x,b){
  const k=band(x);
  return `<div class="chip t-${k} ${b?'bad':''}" draggable="true" role="button" tabindex="0" data-act="chip" data-id="${x.id}">${x.duty?`${esc(x.duty)}<small>All-day duty</small>`:`${rng(x.s,x.e)}<small>${fh(dur(x))}${x.brk?` · ${brkS(x.brk)}`:''}</small>`}${x.note?`<small class="nt">${esc(x.note)}</small>`:''}${b?`<em>${esc(b)}</em>`:''}</div>`;
}
function cell(e,d,bad){
  const m=shOf(e.id,d),l=onLeave(e.id,d),p=!l&&pendLeave(e.id,d);
  return `<td class="cell ${d===TODAY?'today':''}" tabindex="0" data-act="cell" data-emp="${e.id}" data-date="${d}">${l&&!m.length?`<div class="${l.kind==='Unavailable'?'una':'lvc'}">${esc(lvLabel(l))}</div>`:''}${m.map(x=>chip(x,bad[x.id])).join('')}${p?'<div class="pl">Leave requested</div>':''}</td>`;
}
function timeline(d){
  const T=trade(d),open=T&&!T.closed,day=S.shifts.filter(x=>x.date===d&&emp(x.emp)&&!x.duty);
  const s0=Math.floor(Math.min(open?T.s:9,...day.map(x=>x.s))-.5),e0=Math.ceil(Math.max(open?T.e:21,...day.map(x=>x.e))+.25);
  const P=x=>(x-s0)/(e0-s0)*100;
  const nowD=new Date(),nowH=nowD.getHours()+nowD.getMinutes()/60;
  const now=d===TODAY&&nowH>=s0&&nowH<=e0?`<i class="now" style="left:${P(nowH)}%"></i>`:'';
  const opn=open?`<span class="op" style="left:${P(T.s)}%;width:${P(T.e)-P(T.s)}%"></span>`:'';
  const list=S.emps.map(e=>({e,m:shOf(e.id,d),l:onLeave(e.id,d)})).filter(o=>o.m.length||o.l)
    .sort((a,b)=>(a.m.find(x=>!x.duty)?.s??(a.m.length?-1:99))-(b.m.find(x=>!x.duty)?.s??(b.m.length?-1:99)));
  if(!list.length)return `<p class="empty">Nobody is rostered on ${dayS(d)} yet.</p>`;
  const rows=list.map(o=>`<div class="tl-r"><div class="tl-n">${av(o.e)}<span>${esc(o.e.name)}</span></div><div class="tl-t">${opn}${o.m.map(x=>x.duty
    ?`<div class="tb t-X" role="button" tabindex="0" data-act="chip" data-id="${x.id}" style="left:0;width:100%">${esc(x.duty)} · all-day duty</div>`
    :`<div class="tb t-${band(x)}" role="button" tabindex="0" title="${rng(x.s,x.e)}${x.brk?' · '+brkS(x.brk):''}" data-act="chip" data-id="${x.id}" style="left:${P(x.s)}%;width:${P(x.e)-P(x.s)}%">${rng(x.s,x.e)}</div>`).join('')}${o.l&&!o.m.length?`<div class="tb ${o.l.kind==='Unavailable'?'una':'lvc'}" style="left:0;width:100%">${esc(lvLabel(o.l))}</div>`:''}${now}</div></div>`).join('');
  const cov=open?`<div class="tl-r tl-cv"><div class="tl-n"><span>On the floor</span></div><div class="tl-t">${slots(d).map(t=>{const n=onFloor(d,t);return `<i class="${n<S.minStaff?'lo':''}" style="left:${P(t)}%;width:${P(t+.5)-P(t)}%" title="${t12(t)}: ${n} on the floor">${n}</i>`}).join('')}</div></div>`:'';
  const ticks=[];for(let h=Math.ceil(s0/2)*2;h<=e0;h+=2)ticks.push(`<span style="left:${P(h)}%">${t12(h)}</span>`);
  return `<div class="tl"><div class="tl-r tl-ax"><div></div><div class="tl-t ax">${ticks.join('')}</div></div>${cov}${rows}</div>`;
}

/* ---------- views ---------- */
const R={
dashboard(){
  const ds=[...Array(7)].map((_,i)=>addD(TODAY,i));
  const tod=S.shifts.filter(x=>x.date===TODAY&&emp(x.emp));
  const n=new Date(),h=n.getHours()+n.getMinutes()/60;
  const nowOn=S.shifts.filter(x=>!x.duty&&((x.date===TODAY&&h>=x.s&&h<x.e)||(x.date===addD(TODAY,-1)&&h+24>=x.s&&h+24<x.e))).length;
  const g=gapsD(ds),iss=upcoming(),pn=pending();
  const wc=S.shifts.filter(x=>inWk(x.date,monday(TODAY))).reduce((a,x)=>a+cost(x),0);
  const rows=ds.map(d=>{const sl=slots(d),ok=sl.filter(t=>onFloor(d,t)>=S.minStaff).length;return{d,need:sl.length,have:ok}});
  const att=[
    ...iss.map(i=>`<li class="bad"><b>${esc(i.k)}</b><span>${esc(i.msg)}</span>${i.id?`<button class="lnk" data-act="chip" data-id="${i.id}">Fix</button>`:'<a class="lnk" href="#roster">View</a>'}</li>`),
    ...g.map(x=>`<li><b>Short-staffed</b><span>${dayS(x.d)} · ${rng(x.s,x.e)} · ${x.n} more needed</span><button class="lnk" data-act="gap" data-date="${x.d}" data-s="${x.s}" data-e="${x.e}">Fill</button></li>`),
    ...S.leave.filter(l=>l.status==='pending').map(l=>`<li><b>Leave request</b><span>${esc(emp(l.emp)?.name)} · ${l.from===l.to?dayS(l.from):dayS(l.from)+' – '+dayS(l.to)}</span><a class="lnk" href="#requests">Review</a></li>`),
    ...S.swaps.filter(s=>s.status==='pending').map(s=>`<li><b>Cover request</b><span>${esc(first(emp(s.from)?.name||''))} → ${esc(first(emp(s.to)?.name||''))}</span><a class="lnk" href="#requests">Review</a></li>`)];
  const hol=S.holidays[TODAY];
  return `<section class="band">
    <p class="date">${longD(TODAY)}${hol?` · ${esc(hol)}`:''} · Trading ${tradeS(TODAY)}</p>
    <h2 class="find">${plural(tod.length,'person')} rostered today${g.length?`, ${plural(g.length,'short-staffed period')} in the next 7 days`:', and the next 7 days are fully covered'}</h2>
    <div class="figs">${fig('On duty right now',nowOn)}${fig('Short-staffed periods, next 7 days',g.length,g.length?'bad':'')}${fig('Roster issues',iss.length,iss.length?'bad':'')}${fig('Requests waiting',pn)}${fig('Wages this week',money(wc))}</div>
  </section>
  <section class="band two">
    <div class="panel"><div class="ph"><h3>Today's shifts</h3><button class="lnk" data-act="dayview">Open in roster</button></div>${timeline(TODAY)}</div>
    <div class="stack3">
      <div class="panel"><div class="ph"><h3>Needs attention</h3><span class="who-am">${att.length} items</span></div>${att.length?`<ul class="att">${att.join('')}</ul>`:'<p class="empty">All clear. Nothing needs you right now.</p>'}</div>
      <div class="panel"><div class="ph"><h3>Trading hours covered, next 7 days</h3></div><div class="cov">${rows.map(r=>`<div class="cv"><span>${dayS(r.d)}</span><div class="trk"><i class="${r.have<r.need?'o':''}" style="width:${r.need?r.have/r.need*100:100}%"></i></div><em class="${r.have<r.need?'red':''}">${r.need?Math.round(r.have/r.need*100)+'%':'Closed'}</em></div>`).join('')}</div><p class="sub" style="font-size:14px">Covered means at least ${plural(S.minStaff,'person')} on the floor.</p></div>
    </div>
  </section>`;
},
roster(){
  const ws=U.ws,ds=week(ws),iss=issues(ws),bad={};
  iss.forEach(i=>{if(i.id)bad[i.id]=i.k});
  const g=gapsD(ds);
  const st=S.pub[ws]===true?['Published','pub']:S.pub[ws]==='changed'?['Changes not published','chg']:['Draft','draft'];
  const sh=S.shifts.filter(x=>inWk(x.date,ws)&&emp(x.emp));
  if(!ds.includes(U.day))U.day=ds.includes(TODAY)?TODAY:ws;
  const top=`<div class="bar1"><div class="wk">${wkNav(ws)}<span class="pill ${st[1]}">${st[0]}</span></div>
    <div class="tools"><div class="seg"><button data-act="vw" data-v="week" class="${U.view==='week'?'on':''}">Week</button><button data-act="vw" data-v="day" class="${U.view==='day'?'on':''}">Day</button></div></div></div>
    <div class="bar2"><span class="sum">${plural(sh.filter(x=>!x.duty).length,'shift')} · ${fh(sh.reduce((a,x)=>a+dur(x),0))} · ${money(sh.reduce((a,x)=>a+cost(x),0))}</span>
    <button class="btn" data-act="auto" ${g.length?'':'disabled'}>${g.length?`Auto-fill ${plural(g.length,'gap')}`:'Fully covered'}</button><button class="btn" data-act="copyPrev">Copy last week</button><button class="btn" data-act="clearWk">Clear week</button><button class="btn" data-act="csv">Copy as CSV</button><button class="btn pri" data-act="publish">${S.pub[ws]===true?'Re-send roster':'Publish roster'}</button></div>
    ${iss.length?`<div class="iss"><b>${plural(iss.length,'issue')} to resolve</b>${iss.map(i=>i.id?`<button class="ib" data-act="chip" data-id="${i.id}"><em>${esc(i.k)}</em> · ${esc(i.msg)}</button>`:`<span class="ib"><em>${esc(i.k)}</em> · ${esc(i.msg)}</span>`).join('')}</div>`:''}`;
  if(U.view==='day')return `<div class="band">${top}<div class="days scroll">${ds.map(d=>`<button class="dchip ${d===U.day?'on':''}" data-act="pickday" data-d="${d}">${d===TODAY?'Today':dayS(d)}</button>`).join('')}</div><div class="panel" style="margin-top:12px"><p class="sub" style="margin:0 0 6px">${longD(U.day)}${S.holidays[U.day]?` · ${esc(S.holidays[U.day])}`:''} · Trading ${tradeS(U.day)}</p>${timeline(U.day)}</div></div>`;
  return `<div class="band">${top}<div class="scroll gw"><table class="roster" id="rt"><thead><tr><th class="who">Team member</th>${ds.map(d=>`<th class="${d===TODAY?'today':''}">${dw(d)} <b>${pd(d).getDate()}</b><small class="trd">${tradeS(d)}</small>${S.holidays[d]?`<span class="hol">${esc(S.holidays[d])}</span>`:''}</th>`).join('')}</tr></thead><tbody>
    <tr class="grp"><th class="who">Coverage<small>${plural(S.emps.length,'person')}</small></th>${ds.map(d=>{const gg=g.filter(x=>x.d===d);return `<td>${gg.length?gg.map(x=>`<button class="gap" data-act="gap" data-date="${d}" data-s="${x.s}" data-e="${x.e}">${rng(x.s,x.e)}<br>${x.n} short</button>`).join(''):slots(d).length?'<span class="ok">Covered</span>':'<span class="ok">Closed</span>'}</td>`}).join('')}</tr>
    ${S.emps.map(e=>`<tr><th class="who">${av(e)}<div class="nm"><b>${esc(e.name)}</b><small>${esc(e.role)}</small><small class="${e.hours&&wkHours(e.id,ws)>e.hours?'red':''}">${hoursTxt(e,ws)}</small></div></th>${ds.map(d=>cell(e,d,bad)).join('')}</tr>`).join('')}
  </tbody></table></div><p class="who-am">Click a cell to add a shift, click a shift to change it, or drag a shift onto another cell to move or swap it.</p></div>`;
},
people(){
  return `<div class="band"><div class="bar2" style="margin-top:0"><input id="q" type="search" placeholder="Search name or role" value="${esc(U.q)}" aria-label="Search people" style="max-width:320px"><span class="sum"></span><button class="btn pri" data-act="empNew">Add team member</button></div>
  <div class="panel scroll" style="margin-top:14px"><table class="tbl stack"><thead><tr><th>Name</th><th>Max hours a week</th><th>This week</th><th>Hourly rate</th><th>Next shift</th></tr></thead><tbody id="pbody"></tbody></table></div></div>`;
},
requests(){
  const P=U.rq==='pending',pn=pending();
  const L=S.leave.filter(l=>(l.status==='pending')===P&&(P||!['Unavailable','Day off'].includes(l.kind))),W=S.swaps.filter(s=>(s.status==='pending')===P);
  const cards=[...W.map(swCard),...L.map(lvCard)].join('');
  return `<div class="band"><div class="seg"><button data-act="rq" data-v="pending" class="${P?'on':''}">Waiting (${pn})</button><button data-act="rq" data-v="done" class="${P?'':'on'}">Decided</button></div>
  ${cards?`<div class="reqs">${cards}</div>`:`<p class="empty">${P?'No requests waiting. Requests from the Employee app land here.':'Nothing decided yet.'}</p>`}</div>`;
},
reports(){
  const ws=U.ws,ds=week(ws),sh=S.shifts.filter(x=>inWk(x.date,ws)&&emp(x.emp));
  const tot=sh.reduce((a,x)=>a+cost(x),0),hrs=sh.reduce((a,x)=>a+dur(x),0);
  const ot=S.emps.reduce((a,e)=>a+(e.hours?Math.max(0,wkHours(e.id,ws)-e.hours):0),0);
  const per=S.emps.map(e=>({e,h:wkHours(e.id,ws),c:sh.filter(x=>x.emp===e.id).reduce((a,x)=>a+cost(x),0)})).sort((a,b)=>b.h-a.h);
  const scale=Math.max(40,...per.map(x=>x.h),...S.emps.map(e=>e.hours||0)),maxC=Math.max(1,...per.map(x=>x.c));
  const day=ds.map(d=>({d,c:sh.filter(x=>x.date===d).reduce((a,x)=>a+cost(x),0)})),maxDay=Math.max(1,...day.map(x=>x.c));
  const mix=[...TK,'X'].map(k=>({k,n:sh.filter(x=>band(x)===k).length})).filter(x=>x.n);
  const hol=sh.filter(x=>S.holidays[x.date]&&!x.duty).length;
  return `<div class="band"><div class="bar1"><div class="wk">${wkNav(ws)}</div><button class="btn" data-act="csv">Copy roster as CSV</button></div></div>
  <section class="band"><h2 class="find">${hrs?`${fh(hrs)} rostered this week, ${money(tot)} in planned wages`:'No shifts planned for this week yet'}</h2>
  <div class="figs">${fig('Rostered hours',fh(hrs))}${fig('Planned wages',money(tot))}${fig('Hours over limits',fh(ot),ot?'bad':'')}${fig('Shifts on public holidays',hol)}</div></section>
  <section class="band two">
    <div class="panel"><div class="ph"><h3>Hours per person</h3><span class="who-am">A line marks a max-hours limit, where one is set</span></div>${per.map(({e,h})=>`<div class="hr"><span>${esc(e.name)}</span><div class="trk"><i class="${e.hours&&h>e.hours?'o':''}" style="width:${h/scale*100}%"></i>${e.hours?`<span class="mk" style="left:${e.hours/scale*100}%"></span>`:''}</div><em class="${e.hours&&h>e.hours?'red':''}">${hoursTxt(e,ws)}</em></div>`).join('')}</div>
    <div class="stack3">
      <div class="panel"><h3>Wages by person</h3><div style="margin-top:10px">${per.filter(x=>x.c).map(x=>`<div class="hr"><span>${esc(x.e.name)}</span><div class="trk"><i style="width:${x.c/maxC*100}%;background:${x.e.color}"></i></div><em>${money(x.c)}</em></div>`).join('')||'<p class="empty">No wages yet.</p>'}</div></div>
      <div class="panel"><h3>Wages by day</h3><div class="cols">${day.map(x=>`<div class="col"><b>${x.c?kmoney(x.c):''}</b><i style="height:${x.c/maxDay*140}px"></i><span>${dw(x.d)}</span></div>`).join('')}</div></div>
      <div class="panel"><h3>Shift mix</h3>${mix.length?`<div class="mix">${mix.map(x=>`<div class="t-${x.k}" style="flex:${x.n}">${esc(x.k==='X'?'Duty':bName(x.k))} ${x.n}</div>`).join('')}</div><p class="sub" style="font-size:14px">Opening starts before 10am, midday before 3pm, closing from 3pm.</p>`:'<p class="empty">No shifts.</p>'}</div>
    </div>
  </section>`;
},
me(){
  const e=emp(U.me)||S.emps[0];U.me=e.id;
  const ws=monday(TODAY);
  const my=S.shifts.filter(x=>x.emp===e.id&&x.date>=TODAY).sort((a,b)=>a.date<b.date?-1:a.date>b.date?1:(a.s||0)-(b.s||0));
  const nx=my[0],mates=S.emps.filter(o=>o.id!==e.id);
  const li=d=>{const m=shOf(e.id,d),l=onLeave(e.id,d);return `<li class="${d===TODAY?'tdy':''} ${d<TODAY?'past':''}"><span class="pd"><b>${pd(d).getDate()}</b>${dw(d)}</span><span>${m.length?m.map(x=>`<span class="pc t-${band(x)}">${x.duty?esc(x.duty)+' · all day':rng(x.s,x.e)}</span>${x.note?` <small class="off">${esc(x.note)}</small>`:''}`).join(' '):l?`<span class="pc ${l.kind==='Unavailable'?'una':'lvc'}">${esc(lvLabel(l))}</span>`:'<span class="off">Day off</span>'}</span>${S.pub[monday(d)]?'':'<small class="dr">Draft</small>'}</li>`};
  const mine=[...S.leave.filter(l=>l.emp===e.id&&!['Unavailable','Day off'].includes(l.kind)).map(l=>({at:l.at,t:`${l.kind} leave · ${l.from===l.to?fmtD(l.from):fmtD(l.from)+' – '+fmtD(l.to)}`,s:l.status})),...S.swaps.filter(s=>s.from===e.id).map(s=>{const x=S.shifts.find(y=>y.id===s.shift);return{at:s.at,t:`Cover by ${first(emp(s.to)?.name||'')}${x?' · '+fmtD(x.date):''}`,s:s.status}})].sort((a,b)=>a.at<b.at?1:-1);
  return `<div class="band mebar"><label class="fl">Viewing as<select id="meSel">${S.emps.map(o=>`<option value="${o.id}" ${o.id===e.id?'selected':''}>${esc(o.name)}</option>`).join('')}</select></label><p>What a team member sees on their phone. Requests sent here appear in the Super admin's Requests.</p></div>
  <div class="band mewrap"><div class="phone"><div class="notch"></div>
    <p class="hi">Hi ${esc(first(e.name))}</p><p class="ph-sub">${hoursTxt(e,ws)} rostered this week</p>
    ${nx?`<div class="nxt t-${band(nx)}"><small>${nx.date===TODAY?'Today':dayS(nx.date)} · next shift</small><b>${nx.duty?esc(nx.duty)+' · all day':rng(nx.s,nx.e)}</b><small>${nx.duty?'All-day duty':fh(dur(nx))+(nx.brk?' · '+brkS(nx.brk):'')}${nx.note?' · '+esc(nx.note):''}</small></div>`:'<div class="nxt lvc"><b>No upcoming shifts</b></div>'}
    <p class="wkl">This week</p><ul class="pl2">${week(ws).map(li).join('')}</ul>
    <p class="wkl">Next week</p><ul class="pl2">${week(addD(ws,7)).map(li).join('')}</ul>
  </div>
  <div class="mecol">
    <form id="lvF" class="panel frm"><h3>Request leave</h3>
      <div class="row2"><label class="fl">Type<select id="lvKind"><option>Annual</option><option>Personal</option><option>Sick</option></select></label><label class="fl">Reason<input id="lvWhy" placeholder="Optional"></label></div>
      <div class="row2"><label class="fl">From<input id="lvFrom" type="date" min="${TODAY}" value="${addD(TODAY,7)}"></label><label class="fl">To<input id="lvTo" type="date" min="${TODAY}" value="${addD(TODAY,8)}"></label></div>
      <div class="acts"><button class="btn pri">Send leave request</button></div></form>
    <form id="swF" class="panel frm"><h3>Ask a colleague to cover a shift</h3>
      <label class="fl">My shift<select id="swShift">${my.filter(x=>!x.duty).map(x=>`<option value="${x.id}">${dayS(x.date)} · ${rng(x.s,x.e)}</option>`).join('')||'<option value="">No upcoming shifts</option>'}</select></label>
      <div class="row2"><label class="fl">Colleague<select id="swTo">${mates.map(o=>`<option value="${o.id}">${esc(o.name)}</option>`).join('')}</select></label><label class="fl">Reason<input id="swWhy" placeholder="Optional"></label></div>
      <div class="acts"><button class="btn pri" ${my.some(x=>!x.duty)?'':'disabled'}>Send cover request</button></div></form>
    <div class="panel"><h3>My requests</h3>${mine.length?`<ul class="mr">${mine.map(x=>`<li><span>${esc(x.t)}</span><span class="s-${x.s}">${x.s[0].toUpperCase()+x.s.slice(1)}</span></li>`).join('')}</ul>`:'<p class="empty">No requests yet.</p>'}</div>
  </div></div>`;
},
setup(){
  return `<div class="band two eq">
  <div class="panel"><h3>Trading hours</h3><p class="sub">Coverage is checked across these hours every day.</p><div class="scroll"><table class="tbl"><thead><tr><th>Day</th><th>Opens</th><th>Closes</th><th>Closed</th></tr></thead><tbody>${S.trading.map((T,i)=>`<tr><td>${DAYF[i]}</td><td><input type="time" id="tro-${i}" data-tr="${i}" data-f="s" value="${hm(T.s)}" ${T.closed?'disabled':''} aria-label="${DAYF[i]} opens"></td><td><input type="time" id="trc-${i}" data-tr="${i}" data-f="e" value="${hm(T.e)}" ${T.closed?'disabled':''} aria-label="${DAYF[i]} closes"></td><td><input type="checkbox" id="trx-${i}" data-tr="${i}" data-f="closed" ${T.closed?'checked':''} aria-label="${DAYF[i]} closed" style="width:22px;min-height:22px"></td></tr>`).join('')}</tbody></table></div>
  <p class="sub">Public holidays: ${Object.entries(S.holidays).sort().map(([d,n])=>`${esc(n)} (${fmtD(d)})`).join(', ')||'none'}.</p></div>
  <div class="stack3">
    <div class="panel"><h3>Shift templates</h3><p class="sub">Used by Auto-fill and the quick buttons when adding a shift.</p><div class="scroll"><table class="tbl"><thead><tr><th></th><th>Name</th><th>Starts</th><th>Ends</th></tr></thead><tbody>${TK.map(t=>{const T=S.types[t];return `<tr><td><span class="sw t-${t}"></span></td><td><input id="tn-${t}" data-ty="${t}" data-f="name" value="${esc(T.name)}" aria-label="Template name"></td><td><input id="ts-${t}" type="time" data-ty="${t}" data-f="s" value="${hm(T.s)}" aria-label="Start time"></td><td>${T.close?'30 min after closing':`<input id="te-${t}" type="time" data-ty="${t}" data-f="e" value="${hm(T.e)}" aria-label="End time">`}</td></tr>`}).join('')}</tbody></table></div></div>
    <div class="panel"><h3>Rules</h3>
      <div class="row2"><label class="fl">Minimum staff on the floor<input id="minStaff" type="number" min="1" max="20" value="${S.minStaff}"></label><label class="fl">Minimum rest between shifts (hours)<input id="restIn" type="number" min="0" max="16" step="0.5" value="${S.rest}"></label></div>
      <label class="fl">Currency<select id="cur">${['$','₹','£','€'].map(c=>`<option ${c===S.cur?'selected':''}>${c}</option>`).join('')}</select></label></div>
  </div></div>
  <div class="band"><div class="panel"><h3>Roster data</h3><p class="sub">Go back to the roster for 21 – 27 Dec 2026 as it was imported, discarding every change.</p><div class="acts" style="justify-content:flex-start"><button class="btn dan" data-act="reset">Reload original roster</button></div></div></div>`;
}
};

function lvCard(l){
  const e=emp(l.emp);if(!e)return '';
  const days=Math.round((pd(l.to)-pd(l.from))/864e5)+1;
  const sh=S.shifts.filter(x=>x.emp===l.emp&&x.date>=l.from&&x.date<=l.to);
  const also=S.leave.filter(o=>o!==l&&o.status==='approved'&&o.from<=l.to&&o.to>=l.from&&!['Unavailable','Day off'].includes(o.kind)).map(o=>first(emp(o.emp)?.name||''));
  return `<article class="req"><header>${av(e)}<div><b>${esc(e.name)}</b><small>${esc(e.role)}</small></div><span class="tag">${esc(lvLabel(l))}</span></header>
  <p class="when">${days>1?`${dayS(l.from)} – ${dayS(l.to)}`:dayS(l.from)}<small>${plural(days,'day')}</small></p>
  ${l.reason?`<p class="why">${esc(l.reason)}</p>`:''}
  ${l.status==='pending'?`<p class="imp ${sh.length?'red':''}">${sh.length?`${plural(sh.length,'rostered shift')} in this period. Approving removes ${sh.length>1?'them':'it'} from the roster.`:'No shifts rostered in this period.'}${also.length?` Also on leave then: ${also.map(esc).join(', ')}.`:''}</p><div class="acts"><button class="btn" data-act="lvno" data-id="${l.id}">Decline</button><button class="btn pri" data-act="lvok" data-id="${l.id}">Approve</button></div>`:`<p class="st ${l.status}">${l.status==='approved'?'Approved':'Declined'}</p>`}</article>`;
}
function swCard(s){
  const x=S.shifts.find(y=>y.id===s.shift),a=emp(s.from),b=emp(s.to);if(!a||!b)return '';
  const w=x&&s.status==='pending'?warn(b.id,x.date,x.s,x.e,x.id):'';
  return `<article class="req"><header>${av(a)}<div><b>${esc(a.name)}</b><small>${esc(a.role)}</small></div><span class="tag">Cover request</span></header>
  <p class="when">${x?`${dayS(x.date)}<small>${x.duty?esc(x.duty):rng(x.s,x.e)}</small>`:'Shift removed'}</p>
  <p class="why">Asks ${esc(b.name)} to take this shift${s.reason?`: ${esc(s.reason)}`:'.'}</p>
  ${s.status==='pending'?`<p class="imp ${w?'red':''}">${!x?'This shift no longer exists.':w?`${esc(first(b.name))}: ${w.toLowerCase()}.`:`${esc(first(b.name))} is free that day.`}</p><div class="acts"><button class="btn" data-act="swno" data-id="${s.id}">Decline</button><button class="btn pri" data-act="swok" data-id="${s.id}" ${x?'':'disabled'}>Approve</button></div>`:`<p class="st ${s.status}">${s.status==='approved'?'Approved':'Declined'}</p>`}</article>`;
}
function drawPeople(){
  const q=U.q.toLowerCase(),ws=monday(TODAY);
  const list=S.emps.filter(e=>(e.name+' '+e.role).toLowerCase().includes(q));
  $('#pbody').innerHTML=list.map(e=>{const nx=S.shifts.filter(x=>x.emp===e.id&&x.date>=TODAY).sort((a,b)=>a.date<b.date?-1:1)[0];
    return `<tr data-act="empEdit" data-id="${e.id}" tabindex="0"><td><div class="pn">${av(e)}<div><b>${esc(e.name)}</b><small>${esc(e.role)}</small></div></div></td><td>${e.hours?e.hours+'h':'No limit'}</td><td class="${e.hours&&wkHours(e.id,ws)>e.hours?'red':''}">${hoursTxt(e,ws)}</td><td>${money(e.rate||0)}/h</td><td>${nx?`${nx.date===TODAY?'Today':dayS(nx.date)} · ${nx.duty?esc(nx.duty):rng(nx.s,nx.e)}`:'None'}</td></tr>`}).join('')||`<tr><td colspan="5" class="empty">No one matches “${esc(U.q)}”.</td></tr>`;
  $('.sum').textContent=plural(list.length,'person');
}

/* ---------- render, state ---------- */
function route(){const h=location.hash.slice(1);return R[h]?h:'dashboard'}
function persist(){try{localStorage.setItem(KEY,JSON.stringify({S,U}))}catch(e){}}
function render(){
  const r=route();
  document.querySelectorAll('#nav a').forEach(a=>a.classList.toggle('on',a.hash==='#'+r));
  $('#ttl').textContent=TT[r];
  $('#undo').disabled=!hist.length;
  view.innerHTML=R[r]();
  if(r==='people')drawPeople();
  const pn=pending(),iN=upcoming().length;
  $('#bReq').textContent=pn;$('#bReq').hidden=!pn;
  $('#bRos').textContent=iN;$('#bRos').hidden=!iN;
  persist();
}
function commit(fn,msg,ws){
  hist.push(JSON.stringify(S));if(hist.length>60)hist.shift();
  fn();
  if(ws&&S.pub[ws]===true)S.pub[ws]='changed';
  render();
  const m=typeof msg==='function'?msg():msg;
  if(m)toast(m,true);
}
function undo(){if(!hist.length)return;S=JSON.parse(hist.pop());shut();render();toast('Undone')}
function toast(m,u){
  const d=document.createElement('div');d.className='toast';
  d.innerHTML=`<span></span>${u?'<button data-act="undo">Undo</button>':''}`;d.firstChild.textContent=m;
  const box=$('#toasts');box.append(d);while(box.children.length>3)box.firstChild.remove();
  setTimeout(()=>d.remove(),4500);
}
function modal(t,b){
  $('#dlgT').textContent=t;$('#dlgB').innerHTML=b;ov.hidden=false;
  setTimeout(()=>{const f=$('#dlgB').querySelector('input,select,button');(f||$('#dlg')).focus()},30);
}
function shut(){ov.hidden=true;M={}}
function confirmBox(t,txt,label,fn){M={ok:fn};modal(t,`<p class="sub">${txt}</p><div class="acts"><button class="btn" data-act="shut">Cancel</button><button class="btn pri" data-act="ok">${label}</button></div>`)}
const brkSel=v=>`<select id="mBrk">${[0,15,30,45,60].map(m=>`<option value="${m}" ${m===(v||0)?'selected':''}>${m?brkS(m):'No break'}</option>`).join('')}</select>`;
const readTimes=()=>{const a=$('#mS').value,b=$('#mE').value;if(!a||!b)return null;const s=toH(a);let e=toH(b);if(e<=s)e+=24;return{s,e}};

/* ---------- dialogs ---------- */
function openCell(id,d){
  const e=emp(id),l=onLeave(id,d);M={emp:id,date:d};
  modal('Add shift',`<p class="sub">${esc(e.name)} · ${longD(d)} · Trading ${tradeS(d)}${l?` · ${esc(lvLabel(l))}`:''}</p>
  <div class="opts">${TK.map(t=>{const tt=tplT(t,d),w=warn(id,d,tt.s,tt.e);return `<button class="opt t-${t}" data-act="assign" data-t="${t}"><b>${esc(S.types[t].name)}</b><span>${rng(tt.s,tt.e)}</span>${w?`<em>${w}</em>`:''}</button>`}).join('')}</div>
  <p class="fl" style="margin-bottom:0">Or set your own times</p>
  <div class="row3"><label class="fl">Starts<input id="mS" type="time" value="09:00"></label><label class="fl">Ends<input id="mE" type="time" value="15:00"></label><label class="fl">Break${brkSel(0)}</label></div>
  <label class="fl">Note (optional)<input id="mNote" placeholder="For example: kitchen, chat section"></label>
  <div class="acts">${l&&['Unavailable','Day off'].includes(l.kind)?`<button class="btn dan" data-act="unmark">Clear ${esc(l.kind.toLowerCase())}</button>`:`<button class="btn" data-act="mark" data-k="Day off">Day off</button><button class="btn" data-act="mark" data-k="Unavailable">Unavailable</button>`}<button class="btn pri" data-act="assignCustom">Add shift</button></div>`);
}
function openChip(id){
  const x=S.shifts.find(s=>s.id===id);if(!x)return;
  const e=emp(x.emp);M={id};
  const who=`<label class="fl">Who works it<select id="mWho">${S.emps.map(o=>{const w=o.id===x.emp?'':warn(o.id,x.date,x.s,x.e,x.id);return `<option value="${o.id}" ${o.id===x.emp?'selected':''}>${esc(o.name)}${w?' · '+w:''}</option>`}).join('')}</select></label>`;
  modal(x.duty?'Edit duty':'Edit shift',`<p class="sub">${esc(e.name)} · ${longD(x.date)} · Trading ${tradeS(x.date)}</p>
  ${x.duty?`<label class="fl">Duty<input id="mDuty" value="${esc(x.duty)}"></label>`:`<div class="row3"><label class="fl">Starts<input id="mS" type="time" value="${hm(x.s)}"></label><label class="fl">Ends<input id="mE" type="time" value="${hm(x.e)}"></label><label class="fl">Break${brkSel(x.brk)}</label></div>`}
  ${who}<label class="fl">Note<input id="mNote" value="${esc(x.note||'')}" placeholder="Optional"></label>
  <div class="acts"><button class="btn dan" data-act="del">Delete</button><button class="btn pri" data-act="saveChip">Save</button></div>`);
}
function openGap(d,s,e){
  const ws=monday(d);
  const k=TK.map(k=>{const tt=tplT(k,d);return{k,...tt,o:Math.min(tt.e,e)-Math.max(tt.s,s)}}).sort((a,b)=>b.o-a.o)[0];
  M={date:d};
  const list=S.emps.map(o=>({o,w:warn(o.id,d,k.s,k.e),h:wkHours(o.id,ws)})).sort((a,b)=>(!!a.w-!!b.w)||a.h-b.h);
  modal('Fill short-staffed period',`<p class="sub">${longD(d)} · ${rng(s,e)} needs more people on the floor</p>
  <div class="row3"><label class="fl">Shift starts<input id="mS" type="time" value="${hm(k.s)}"></label><label class="fl">Ends<input id="mE" type="time" value="${hm(k.e)}"></label><label class="fl">Break${brkSel(0)}</label></div>
  <ul class="cands">${list.map(x=>`<li>${av(x.o)}<div><b>${esc(x.o.name)}</b><small>${fh(x.h)} this week</small></div>${x.w?`<span class="wn">${x.w}</span>`:'<span class="okt">Available</span>'}<button class="btn ${x.w?'':'pri'}" data-act="fill" data-emp="${x.o.id}">Assign</button></li>`).join('')}</ul>`);
}
function openEmp(id){
  const e=id?emp(id):{name:'',role:'Team member',hours:0,rate:30};M={empId:id};
  modal(id?'Edit team member':'Add team member',`<form id="empF"><label class="fl">Full name<input id="fName" required value="${esc(e.name)}" autocomplete="off"></label><label class="fl">Role<input id="fRole" required value="${esc(e.role)}"></label>
  <div class="row2"><label class="fl">Max hours a week (0 for no limit)<input id="fHrs" type="number" min="0" max="80" step="1" value="${e.hours||0}"></label><label class="fl">Hourly rate (${esc(S.cur)})<input id="fRate" type="number" min="0" step="0.5" value="${e.rate||0}"></label></div>
  <div class="acts">${id?'<button type="button" class="btn dan" data-act="empDel">Remove from team</button>':''}<button class="btn pri" type="submit">${id?'Save changes':'Add to team'}</button></div></form>`);
}
function move(id,to,d){
  const x=S.shifts.find(s=>s.id===id);if(!x||(x.emp===to&&x.date===d))return;
  const y=S.shifts.find(s=>s.emp===to&&s.date===d);
  const ws1=monday(x.date);
  commit(()=>{if(y){y.emp=x.emp;y.date=x.date}x.emp=to;x.date=d;if(S.pub[ws1]===true)S.pub[ws1]='changed'},y?'Shifts swapped':`Moved to ${first(emp(to).name)}, ${dayS(d)}`,monday(d));
}
function copyText(txt,ok){
  const fail=()=>modal('Copy roster',`<p class="sub">Select all and copy.</p><textarea class="ta" readonly>${esc(txt)}</textarea>`);
  try{navigator.clipboard.writeText(txt).then(()=>toast(ok),fail)}catch(e){fail()}
}
const cellTxt=(e,d)=>shOf(e.id,d).map(shiftTxt).join(' + ')||(onLeave(e.id,d)?lvLabel(onLeave(e.id,d)):'');

/* ---------- actions ---------- */
const A={
  shut,undo,
  ok(){const f=M.ok;shut();f&&f()},
  wk(t){const n=+t.dataset.n;U.ws=n?addD(U.ws,n):monday(TODAY);render()},
  vw(t){U.view=t.dataset.v;render()},
  pickday(t){U.day=t.dataset.d;render()},
  dayview(){U.view='day';U.ws=monday(TODAY);U.day=TODAY;location.hash='roster'},
  rq(t){U.rq=t.dataset.v;render()},
  cell(t){openCell(t.dataset.emp,t.dataset.date)},
  chip(t){openChip(t.dataset.id)},
  gap(t){openGap(t.dataset.date,+t.dataset.s,+t.dataset.e)},
  assign(t){const{emp:id,date}=M,tt=tplT(t.dataset.t,date),note=$('#mNote').value.trim();shut();commit(()=>S.shifts.push({id:uid(),emp:id,date,s:tt.s,e:tt.e,brk:0,note}),`${first(emp(id).name)}: ${rng(tt.s,tt.e)} on ${dayS(date)}`,monday(date))},
  assignCustom(){const{emp:id,date}=M,tt=readTimes(),brk=+$('#mBrk').value,note=$('#mNote').value.trim();if(!tt)return toast('Enter a start and end time');shut();commit(()=>S.shifts.push({id:uid(),emp:id,date,s:tt.s,e:tt.e,brk,note}),`${first(emp(id).name)}: ${rng(tt.s,tt.e)} on ${dayS(date)}`,monday(date))},
  mark(t){const{emp:id,date}=M,k=t.dataset.k;shut();commit(()=>S.leave.push({id:uid(),emp:id,kind:k,from:date,to:date,status:'approved',reason:'',at:TODAY}),`${first(emp(id).name)}: ${k.toLowerCase()} on ${dayS(date)}`,monday(date))},
  unmark(){const{emp:id,date}=M,l=onLeave(id,date);shut();if(!l)return;commit(()=>{S.leave=S.leave.filter(x=>x!==l)},'Cleared',monday(date))},
  fill(t){const{date}=M,id=t.dataset.emp,tt=readTimes(),brk=+$('#mBrk').value;if(!tt)return toast('Enter a start and end time');shut();commit(()=>S.shifts.push({id:uid(),emp:id,date,s:tt.s,e:tt.e,brk,note:''}),`${first(emp(id).name)} works ${rng(tt.s,tt.e)} on ${dayS(date)}`,monday(date))},
  saveChip(){const x=S.shifts.find(s=>s.id===M.id);if(!x)return shut();const who=$('#mWho').value,note=$('#mNote').value.trim();
    let tt=null,brk=0,duty='';if(x.duty){duty=$('#mDuty').value.trim()||x.duty}else{tt=readTimes();brk=+$('#mBrk').value;if(!tt)return toast('Enter a start and end time')}
    shut();commit(()=>{x.emp=who;x.note=note;if(x.duty)x.duty=duty;else{x.s=tt.s;x.e=tt.e;x.brk=brk}},'Shift saved',monday(x.date))},
  del(){const x=S.shifts.find(s=>s.id===M.id);shut();if(!x)return;commit(()=>{S.shifts=S.shifts.filter(s=>s!==x)},'Shift deleted',monday(x.date))},
  auto(){let n=0;commit(()=>{n=autofill(U.ws)},()=>{const left=gapsD(week(U.ws)).length;return n?`Added ${plural(n,'shift')}${left?`. ${plural(left,'gap')} left: nobody free without a rest or availability clash`:'. Every trading hour is covered'}`:'Nobody is free to fill the gaps without a rest or availability clash'},U.ws)},
  copyPrev(){const p=addD(U.ws,-7);let n=0;commit(()=>{S.shifts.filter(x=>inWk(x.date,p)).forEach(x=>{const d=addD(x.date,7);if(emp(x.emp)&&!shOf(x.emp,d).length&&!onLeave(x.emp,d)){S.shifts.push({...x,id:uid(),date:d});n++}})},()=>n?`Copied ${plural(n,'shift')} from last week`:'Nothing to copy: last week is empty or these days are already filled',U.ws)},
  clearWk(){const n=S.shifts.filter(x=>inWk(x.date,U.ws)).length;if(!n)return toast('This week is already empty');confirmBox('Clear this week?',`This removes all ${n} shifts from ${fmtD(U.ws)} – ${fmtD(addD(U.ws,6))}. You can undo straight after.`,'Clear week',()=>commit(()=>{S.shifts=S.shifts.filter(x=>!inWk(x.date,U.ws))},'Week cleared',U.ws))},
  csv(){const ds=week(U.ws),rows=[['Employee','Role',...ds.map(dayS),'Hours']];
    S.emps.forEach(e=>rows.push([e.name,e.role,...ds.map(d=>cellTxt(e,d)),Math.round(wkHours(e.id,U.ws)*10)/10]));
    copyText(rows.map(r=>r.map(c=>`"${String(c).replace(/"/g,'""')}"`).join(',')).join('\n'),'Roster copied as CSV. Paste it into Excel or Google Sheets.')},
  publish(){const ws=U.ws,i=issues(ws).length,g=gapsD(week(ws)).length;
    const go=()=>commit(()=>{S.pub[ws]=true},`Roster for ${fmtD(ws)} – ${fmtD(addD(ws,6))} published to ${plural(S.emps.length,'team member')}`);
    if(i||g)confirmBox('Publish with open items?',`This week still has ${plural(i,'issue')} and ${plural(g,'short-staffed period')}. Team members will see the roster as it is.`,'Publish anyway',go);else go()},
  lvok(t){const l=S.leave.find(x=>x.id===t.dataset.id);let n=0;commit(()=>{l.status='approved';const b=S.shifts.length;S.shifts=S.shifts.filter(x=>!(x.emp===l.emp&&x.date>=l.from&&x.date<=l.to));n=b-S.shifts.length;if(n)[...new Set([monday(l.from),monday(l.to)])].forEach(w=>{if(S.pub[w]===true)S.pub[w]='changed'})},()=>`Leave approved${n?`. ${plural(n,'shift')} removed from the roster`:''}`)},
  lvno(t){const l=S.leave.find(x=>x.id===t.dataset.id);commit(()=>{l.status='declined'},'Leave declined')},
  swok(t){const s=S.swaps.find(x=>x.id===t.dataset.id),x=S.shifts.find(y=>y.id===s.shift);commit(()=>{s.status='approved';if(x){x.emp=s.to;const w=monday(x.date);if(S.pub[w]===true)S.pub[w]='changed'}},`${first(emp(s.to).name)} now covers the shift`)},
  swno(t){const s=S.swaps.find(x=>x.id===t.dataset.id);commit(()=>{s.status='declined'},'Cover request declined')},
  empNew(){openEmp(null)},
  empEdit(t){openEmp(t.dataset.id)},
  empDel(){const id=M.empId,e=emp(id);confirmBox(`Remove ${esc(e.name)}?`,'Their shifts and requests are removed too. You can undo straight after.','Remove',()=>commit(()=>{S.emps=S.emps.filter(x=>x.id!==id);S.shifts=S.shifts.filter(x=>x.emp!==id);S.leave=S.leave.filter(x=>x.emp!==id);S.swaps=S.swaps.filter(x=>x.from!==id&&x.to!==id)},`${e.name} removed`))},
  reset(){confirmBox('Reload the original roster?','Every change is replaced by the roster for 21 – 27 Dec 2026 as imported.','Reload',()=>{seed();hist=[];U.ws=monday(TODAY);U.day=TODAY;U.me='e2';render();toast('Original roster reloaded')})}
};
const F={
  empF(){const v={name:$('#fName').value.trim(),role:$('#fRole').value.trim(),hours:Math.max(0,+$('#fHrs').value||0),rate:Math.max(0,+$('#fRate').value||0)};
    if(!v.name)return;const id=M.empId;shut();
    commit(()=>{if(id)Object.assign(emp(id),v);else S.emps.push({id:'e'+uid(),color:PAL[S.emps.length%PAL.length],auto:true,...v})},id?`${first(v.name)} saved`:`${first(v.name)} added to the team`)},
  lvF(){const from=$('#lvFrom').value,to=$('#lvTo').value||from;
    if(!from)return toast('Pick a start date');if(to<from)return toast('The end date is before the start date');
    commit(()=>S.leave.push({id:uid(),emp:U.me,kind:$('#lvKind').value,from,to,status:'pending',reason:$('#lvWhy').value.trim(),at:TODAY}),'Leave request added to the Super admin’s Requests')},
  swF(){const sid=$('#swShift').value,to=$('#swTo').value;if(!sid||!to)return;
    if(S.swaps.some(s=>s.shift===sid&&s.status==='pending'))return toast('You already asked for cover on this shift');
    commit(()=>S.swaps.push({id:uid(),shift:sid,from:U.me,to,status:'pending',reason:$('#swWhy').value.trim(),at:TODAY}),`Cover request for ${first(emp(to).name)} added to the Super admin’s Requests`)}
};

/* ---------- events ---------- */
document.addEventListener('click',e=>{const t=e.target.closest('[data-act]');if(!t||t.disabled)return;const f=A[t.dataset.act];if(f){e.preventDefault();f(t)}});
ov.addEventListener('click',e=>{if(e.target===ov)shut()});
document.addEventListener('submit',e=>{e.preventDefault();F[e.target.id]?.()});
document.addEventListener('change',e=>{
  const t=e.target;
  if(t.id==='meSel'){U.me=t.value;render()}
  else if(t.dataset.ty){const ty=t.dataset.ty,f=t.dataset.f,v=t.value;
    commit(()=>{const T=S.types[ty];if(f==='name')T.name=v.trim()||T.name;else if(v){if(f==='s')T.s=toH(v);else{let x=toH(v);if(x<=T.s)x+=24;T.e=x}if(!T.close&&T.e<=T.s)T.e+=24}},'Shift template updated')}
  else if(t.dataset.tr){const i=+t.dataset.tr,f=t.dataset.f;
    commit(()=>{const T=S.trading[i];if(f==='closed')T.closed=t.checked;else if(t.value){const x=toH(t.value);if(f==='s')T.s=x;else T.e=x<=T.s?x+24:x}},`${DAYF[i]} trading hours updated`)}
  else if(t.id==='minStaff')commit(()=>{S.minStaff=Math.max(1,Math.min(20,Math.round(+t.value)||1))},`At least ${plural(Math.max(1,Math.round(+t.value)||1),'person')} on the floor`);
  else if(t.id==='restIn')commit(()=>{S.rest=Math.max(0,Math.min(16,+t.value||0))},`Minimum rest set to ${+t.value||0}h`);
  else if(t.id==='cur')commit(()=>{S.cur=t.value},'Currency updated');
});
document.addEventListener('input',e=>{if(e.target.id==='q'){U.q=e.target.value;drawPeople();persist()}});
document.addEventListener('keydown',e=>{
  if(e.key==='Escape'&&!ov.hidden)shut();
  else if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='z'&&!/INPUT|TEXTAREA|SELECT/.test(document.activeElement?.tagName||'')){e.preventDefault();undo()}
  else if((e.key==='Enter'||e.key===' ')&&e.target.matches?.('[data-act]:not(button):not(a)')){e.preventDefault();e.target.click()}
});
let dragId=null;
document.addEventListener('dragstart',e=>{const c=e.target.closest?.('.chip');if(!c)return;dragId=c.dataset.id;e.dataTransfer.setData('text/plain',dragId);e.dataTransfer.effectAllowed='move'});
document.addEventListener('dragover',e=>{const td=e.target.closest?.('td.cell');if(!td||!dragId)return;e.preventDefault();document.querySelectorAll('td.over').forEach(x=>x!==td&&x.classList.remove('over'));td.classList.add('over')});
document.addEventListener('dragend',()=>{dragId=null;document.querySelectorAll('td.over').forEach(x=>x.classList.remove('over'))});
document.addEventListener('drop',e=>{const td=e.target.closest?.('td.cell');if(!td||!dragId)return;e.preventDefault();const id=dragId;dragId=null;move(id,td.dataset.emp,td.dataset.date)});
addEventListener('hashchange',()=>{shut();render();$('#main').scrollTop=0});
addEventListener('claude:export',e=>{if(!$('#rt'))return;const ds=week(U.ws);
  e.detail.setRows('#rt',S.emps.map(x=>({Employee:x.name,Role:x.role,...Object.fromEntries(ds.map(d=>[dayS(d),cellTxt(x,d)||'Off'])),Hours:Math.round(wkHours(x.id,U.ws)*10)/10})))});

/* ---------- boot ---------- */
function start(d){
  let saved=d&&d.S?d:null;
  if(!saved)try{saved=JSON.parse(localStorage.getItem(KEY)||'null')}catch(e){}
  if(saved&&saved.S&&saved.S.ver===VER){S=saved.S;U=saved.U}else{seed();U=null}
  U=Object.assign({ws:monday(TODAY),view:'week',day:TODAY,me:'e2',rq:'pending',q:''},U||{});
  render();
}
const H=window.claude?.hot;
H?.snapshot?.(()=>({S,U}));
H?.ready?H.ready(start):start(H?.data??{});
}
