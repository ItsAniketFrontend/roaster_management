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
const MON=['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
const MONL=['January','February','March','April','May','June','July','August','September','October','November','December'];
const dw=s=>DOW[(pd(s).getDay()+6)%7];
const fmtD=s=>{const d=pd(s);return d.getDate()+' '+MON[d.getMonth()]};
const dayS=s=>dw(s)+' '+fmtD(s);
const longD=s=>{const d=pd(s);return DAYL[d.getDay()]+', '+d.getDate()+' '+MONL[d.getMonth()]};
const hm=x=>pad(Math.floor(x)%24)+':'+pad(Math.round((x%1)*60));
const hs=x=>x%1?hm(x):pad(Math.floor(x)%24);
const toH=v=>{const[a,b]=v.split(':').map(Number);return a+(b||0)/60};
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Math.round(n).toLocaleString('en-IN');
const uid=()=>Math.random().toString(36).slice(2,10);
const plural=(n,w)=>`${n} ${n===1?w:w==='person'?'people':w+'s'}`;
const TODAY=ymd(new Date());
const DEPTS=['Operations'];
const DC={Operations:'#0d7680'};
const PAL=['#0d7680','#990f3d','#a8650f','#3d3364','#5b8fd1','#2f7d4f'];
const TK=['M','G','E','N'];
const KEY='shiftgrid-demo-2';
const TT={dashboard:'Dashboard',roster:'Roster',people:'People',requests:'Requests',reports:'Reports',me:'Employee app',setup:'Shift rules'};
let S,U,M={},hist=[];
const view=$('#view'),ov=$('#ov');

/* ---------- model helpers ---------- */
const week=ws=>[...Array(7)].map((_,i)=>addD(ws,i));
const emp=id=>S.emps.find(e=>e.id===id);
const first=n=>n.split(' ')[0];
const dur=t=>S.types[t].e-S.types[t].s;
const onLeave=(id,d)=>S.leave.find(l=>l.emp===id&&l.status==='approved'&&l.from<=d&&l.to>=d);
const pendLeave=(id,d)=>S.leave.find(l=>l.emp===id&&l.status==='pending'&&l.from<=d&&l.to>=d);
const shOf=(id,d)=>S.shifts.filter(x=>x.emp===id&&x.date===d);
const restH=(a,b)=>24+S.types[b].s-S.types[a].e;
const inWk=(d,ws)=>d>=ws&&d<=addD(ws,6);
const wkHours=(id,ws,skip)=>S.shifts.reduce((a,x)=>a+(x.emp===id&&x.id!==skip&&inWk(x.date,ws)?dur(x.type):0),0);
const cost=x=>{const e=emp(x.emp);return e?dur(x.type)*e.rate*(x.type==='N'?1.25:1):0};
const cov=(d,dep,t)=>S.shifts.filter(x=>x.date===d&&x.type===t&&emp(x.emp)?.dept===dep).length;
const gapsD=ds=>{const o=[];ds.forEach(d=>DEPTS.forEach(dep=>TK.forEach(t=>{const n=(S.req[dep]?.[t]||0)-cov(d,dep,t);if(n>0)o.push({d,dep,t,n})})));return o};
const sumN=g=>g.reduce((a,x)=>a+x.n,0);
const pending=()=>S.leave.filter(l=>l.status==='pending').length+S.swaps.filter(s=>s.status==='pending').length;
const tRange=t=>`${hm(S.types[t].s)}–${hm(S.types[t].e)}`;

function warn(id,d,t,skip){
  const e=emp(id);
  if(onLeave(id,d))return 'On leave';
  if(S.shifts.some(x=>x.emp===id&&x.date===d&&x.id!==skip))return 'Already working';
  const p=S.shifts.find(x=>x.emp===id&&x.date===addD(d,-1)&&x.id!==skip);
  const n=S.shifts.find(x=>x.emp===id&&x.date===addD(d,1)&&x.id!==skip);
  if((p&&restH(p.type,t)<11)||(n&&restH(t,n.type)<11))return 'Short rest';
  if(e&&wkHours(id,monday(d),skip)+dur(t)>e.hours)return 'Overtime';
  return '';
}
function issues(ws){
  const o=[];
  S.emps.forEach(e=>{
    week(ws).forEach(d=>{
      const m=shOf(e.id,d);
      if(m.length>1)o.push({e,d,id:m[1].id,k:'Double shift',msg:`${e.name} has ${m.length} shifts on ${dayS(d)}`});
      const l=m.length&&onLeave(e.id,d);
      if(l)o.push({e,d,id:m[0].id,k:'On leave',msg:`${e.name} is on ${l.kind.toLowerCase()} leave but rostered on ${dayS(d)}`});
      const p=shOf(e.id,addD(d,-1))[0];
      if(m[0]&&p){const g=restH(p.type,m[0].type);if(g<11)o.push({e,d,id:m[0].id,k:'Short rest',msg:`${e.name} gets only ${Math.round(g*10)/10}h rest before ${dayS(d)}`})}
    });
    const h=wkHours(e.id,ws);
    if(h>e.hours)o.push({e,d:null,id:null,k:'Overtime',msg:`${e.name}: ${h}h in week of ${fmtD(ws)}, ${h-e.hours}h over contract`});
  });
  return o;
}
function upcoming(){
  const end=addD(TODAY,6),wks=[...new Set([monday(TODAY),monday(end)])];
  return wks.flatMap(issues).filter(i=>!i.d||(i.d>=TODAY&&i.d<=end));
}
function fillOnce(ws,ord,rot,keep){
  let n=0;
  week(ws).forEach((d,di)=>DEPTS.forEach(dep=>ord.forEach(t=>{
    let need=(S.req[dep]?.[t]||0)-cov(d,dep,t);
    while(need-->0){
      const pool=S.emps.filter(e=>e.dept===dep);
      const c=pool.map((e,i)=>({e,h:wkHours(e.id,ws),o:(i+rot+di*(1+rot%3))%pool.length,same:keep&&shOf(e.id,addD(d,-1))[0]?.type===t?0:1}))
        .filter(x=>!warn(x.e.id,d,t)).sort((a,b)=>a.same-b.same||a.h-b.h||a.o-b.o);
      if(!c.length)break;
      S.shifts.push({id:uid(),emp:c[0].e.id,date:d,type:t});n++;
    }
  })));
  return n;
}
// Greedy filling can corner itself on rest rules, so try several orderings and keep the fullest week.
function autofill(ws){
  const base=S.shifts,ORD=[['N','M','E','G'],['M','E','N','G'],['E','N','M','G'],['N','E','M','G'],['M','N','E','G'],['E','M','N','G']];
  let best=base,bestN=0;
  for(let k=0;k<48;k++){
    S.shifts=base.slice();
    const n=fillOnce(ws,ORD[k%6],Math.floor(k/6)%4,k>=24);
    if(n>bestN){best=S.shifts;bestN=n}
    if(!gapsD(week(ws)).length)break;
  }
  S.shifts=best;return bestN;
}

/* ---------- sample data ---------- */
function rng(a){return()=>{a|=0;a=a+0x6D2B79F5|0;let t=Math.imul(a^a>>>15,1|a);t=t+Math.imul(t^t>>>7,61|t)^t;return((t^t>>>14)>>>0)/4294967296}}
function seed(){
  const ws=monday(TODAY);
  const P=[['Aniket',48,300],['Harinder',48,280],['Kushal',48,260],['JJ Singh',48,260]];
  S={seedWk:ws,
    types:{M:{name:'Morning',s:6,e:14},G:{name:'General',s:9,e:17},E:{name:'Evening',s:14,e:22},N:{name:'Night',s:22,e:30}},
    req:{Operations:{M:1,G:0,E:1,N:1}},
    emps:P.map((p,i)=>({id:'e'+(i+1),name:p[0],role:'Team member',dept:DEPTS[0],hours:p[1],rate:p[2],color:PAL[i],type:'Full-time'})),
    shifts:[],leave:[],swaps:[],pub:{}};
  const id=n=>S.emps.find(e=>e.name.startsWith(n)).id;
  const L=(n,kind,a,b,status,reason,at)=>({id:uid(),emp:id(n),kind,from:addD(TODAY,a),to:addD(TODAY,b),status,reason,at:addD(TODAY,at)});
  S.leave=[L('Harinder','Sick',-6,-5,'approved','Viral fever, doctor advised two days rest',-6),L('JJ','Annual',-10,-9,'declined','Trip home',-14),
    L('Kushal','Annual',1,2,'approved','Moving house',-3),L('Harinder','Annual',9,10,'pending','Family wedding',-1),L('Aniket','Casual',4,4,'pending','Family function',0)];
  const an=S.leave[S.leave.length-1];
  [addD(ws,-7),ws,addD(ws,7)].forEach(autofill);
  S.pub[addD(ws,-7)]=true;S.pub[ws]=true;
  // a night shift booked for Kushal before his leave was approved
  const d0=addD(TODAY,1);
  S.shifts=S.shifts.filter(x=>!(x.date===d0&&x.type==='N'));
  S.shifts.push({id:uid(),emp:id('Kushal'),date:d0,type:'N',note:''});
  // JJ Singh: an evening followed by an early morning
  const f=id('JJ'),d1=addD(TODAY,2),d2=addD(TODAY,3);
  S.shifts=S.shifts.filter(x=>!(x.emp===f&&x.date>=d0&&x.date<=d2)&&!(x.date===d1&&x.type==='E')&&!(x.date===d2&&x.type==='M'));
  S.shifts.push({id:uid(),emp:f,date:d1,type:'E'},{id:uid(),emp:f,date:d2,type:'M'});
  // Aniket's pending leave lands on a day he is rostered
  const ds=S.shifts.filter(x=>x.emp===an.emp&&x.date>=addD(TODAY,4)).sort((a,b)=>a.date<b.date?-1:1)[0];
  if(ds){an.from=an.to=ds.date}
  // Harinder asks a free colleague to cover one shift
  for(const x of S.shifts.filter(x=>x.emp===id('Harinder')&&x.date>TODAY&&x.date<=addD(TODAY,8)).sort((a,b)=>a.date<b.date?-1:1)){
    const m=S.emps.find(e=>e.id!==x.emp&&!warn(e.id,x.date,x.type,x.id));
    if(m){S.swaps.push({id:uid(),shift:x.id,from:x.emp,to:m.id,status:'pending',reason:'Doctor appointment',at:TODAY});break}
  }
}

/* ---------- shared bits ---------- */
const av=e=>`<span class="av" style="background:${e.color||DC[e.dept]||'#555'}">${esc(e.name.split(' ').map(w=>w[0]).slice(0,2).join(''))}</span>`;
const fig=(l,v,c)=>`<div class="fig ${c||''}"><b>${v}</b><span>${l}</span></div>`;
const deptSel=()=>DEPTS.length<2?'':`<select id="dept" aria-label="Department"><option value="all">All departments</option>${DEPTS.map(d=>`<option ${U.dept===d?'selected':''}>${d}</option>`).join('')}</select>`;
const wkNav=ws=>`<button class="btn ic" data-act="wk" data-n="-7" aria-label="Previous week">‹</button><button class="btn" data-act="wk" data-n="0">This week</button><button class="btn ic" data-act="wk" data-n="7" aria-label="Next week">›</button><h2>${fmtD(ws)} – ${fmtD(addD(ws,6))} ${pd(addD(ws,6)).getFullYear()}</h2>`;
function chip(x,b){const T=S.types[x.type];return `<div class="chip t-${x.type} ${b?'bad':''}" draggable="true" role="button" tabindex="0" data-act="chip" data-id="${x.id}">${esc(T.name)}<small>${tRange(x.type)}</small>${x.note?`<small>${esc(x.note)}</small>`:''}${b?`<em>${b}</em>`:''}</div>`}
function cell(e,d,bad){
  const m=shOf(e.id,d),l=onLeave(e.id,d),p=!l&&pendLeave(e.id,d);
  return `<td class="cell ${d===TODAY?'today':''}" tabindex="0" data-act="cell" data-emp="${e.id}" data-date="${d}">${l&&!m.length?`<div class="lvc">${esc(l.kind)} leave</div>`:''}${m.map(x=>chip(x,bad[x.id])).join('')}${p?'<div class="pl">Leave requested</div>':''}</td>`;
}
function timeline(d,dept){
  const nowD=new Date(),nowH=nowD.getHours()+nowD.getMinutes()/60;
  const now=d===TODAY&&nowH>=6?`<i class="now" style="left:${(nowH-6)/24*100}%"></i>`:'';
  let rows='';
  DEPTS.filter(x=>dept==='all'||x===dept).forEach(dep=>{
    const list=S.emps.filter(e=>e.dept===dep).map(e=>({e,m:shOf(e.id,d),l:onLeave(e.id,d)})).filter(o=>o.m.length||o.l);
    if(!list.length)return;
    rows+=`<div class="tl-g"><span class="dot" style="background:${DC[dep]}"></span>${dep}</div>`+list.map(o=>`<div class="tl-r"><div class="tl-n">${av(o.e)}<span>${esc(o.e.name)}</span></div><div class="tl-t">${o.m.map(x=>{const T=S.types[x.type],l=Math.max(0,(T.s-6)/24*100),w=Math.min(100-l,(T.e-T.s)/24*100);return `<div class="tb t-${x.type}" role="button" tabindex="0" title="${esc(T.name)} ${tRange(x.type)}" data-act="chip" data-id="${x.id}" style="left:${l}%;width:${w}%">${esc(T.name)} ${hs(T.s)}–${hs(T.e)}</div>`}).join('')}${o.l&&!o.m.length?`<div class="tb lvc" style="left:0;width:100%">${esc(o.l.kind)} leave</div>`:''}${now}</div></div>`).join('');
  });
  const ax=[6,10,14,18,22,26].map(h=>`<span style="left:${(h-6)/24*100}%">${hm(h)}</span>`).join('');
  return rows?`<div class="tl"><div class="tl-r tl-ax"><div></div><div class="tl-t ax">${ax}</div></div>${rows}</div>`:`<p class="empty">Nobody is rostered on ${dayS(d)} yet.</p>`;
}

/* ---------- views ---------- */
const R={
dashboard(){
  const end=addD(TODAY,6),ds=[...Array(7)].map((_,i)=>addD(TODAY,i));
  const tod=S.shifts.filter(x=>x.date===TODAY&&emp(x.emp));
  const n=new Date(),h=n.getHours()+n.getMinutes()/60,yest=addD(TODAY,-1);
  const nowOn=S.shifts.filter(x=>{const T=S.types[x.type];return (x.date===TODAY&&h>=T.s&&h<T.e)||(x.date===yest&&h+24>=T.s&&h+24<T.e)}).length;
  const g=gapsD(ds),gn=sumN(g),iss=upcoming(),pn=pending();
  const wc=S.shifts.filter(x=>inWk(x.date,monday(TODAY))).reduce((a,x)=>a+cost(x),0);
  const rows=ds.map(d=>{let need=0,have=0;DEPTS.forEach(dep=>TK.forEach(t=>{const q=S.req[dep]?.[t]||0;need+=q;have+=Math.min(q,cov(d,dep,t))}));return{d,need,have}});
  const att=[
    ...iss.map(i=>`<li class="bad"><b>${i.k}</b><span>${esc(i.msg)}</span>${i.id?`<button class="lnk" data-act="chip" data-id="${i.id}">Fix</button>`:'<a class="lnk" href="#roster">View</a>'}</li>`),
    ...g.map(x=>`<li><b>Open shift</b><span>${x.dep} · ${S.types[x.t].name} · ${dayS(x.d)}${x.n>1?` (${x.n} needed)`:''}</span><button class="lnk" data-act="gap" data-dep="${x.dep}" data-date="${x.d}" data-t="${x.t}">Fill</button></li>`),
    ...S.leave.filter(l=>l.status==='pending').map(l=>`<li><b>Leave request</b><span>${esc(emp(l.emp)?.name)} · ${l.from===l.to?dayS(l.from):dayS(l.from)+' – '+dayS(l.to)}</span><a class="lnk" href="#requests">Review</a></li>`),
    ...S.swaps.filter(s=>s.status==='pending').map(s=>`<li><b>Cover request</b><span>${esc(first(emp(s.from)?.name||''))} → ${esc(first(emp(s.to)?.name||''))}</span><a class="lnk" href="#requests">Review</a></li>`)];
  return `<section class="band">
    <p class="date">${longD(TODAY)}</p>
    <h2 class="find">${plural(tod.length,'person')} on duty today${gn?`, ${plural(gn,'shift')} still open in the next 7 days`:', and every shift for the next 7 days is covered'}</h2>
    <div class="figs">${fig('On duty right now',nowOn)}${fig('Open shifts, next 7 days',gn,gn?'bad':'')}${fig('Roster issues',iss.length,iss.length?'bad':'')}${fig('Requests waiting',pn)}${fig('Labour cost this week',money(wc))}</div>
  </section>
  <section class="band two">
    <div class="panel"><div class="ph"><h3>Today's shifts</h3><button class="lnk" data-act="dayview">Open in roster</button></div>${timeline(TODAY,'all')}</div>
    <div class="stack3">
      <div class="panel"><div class="ph"><h3>Needs attention</h3><span class="who-am">${att.length} items</span></div>${att.length?`<ul class="att">${att.join('')}</ul>`:'<p class="empty">All clear. Nothing needs you right now.</p>'}</div>
      <div class="panel"><div class="ph"><h3>Coverage, next 7 days</h3></div><div class="cov">${rows.map(r=>`<div class="cv"><span>${dayS(r.d)}</span><div class="trk"><i class="${r.have<r.need?'o':''}" style="width:${r.need?r.have/r.need*100:100}%"></i></div><em class="${r.have<r.need?'red':''}">${r.have}/${r.need}</em></div>`).join('')}</div></div>
    </div>
  </section>`;
},
roster(){
  const ws=U.ws,ds=week(ws),iss=issues(ws),bad={};
  iss.forEach(i=>{if(i.id)bad[i.id]=i.k});
  const g=gapsD(ds),gn=sumN(g);
  const st=S.pub[ws]===true?['Published','pub']:S.pub[ws]==='changed'?['Changes not published','chg']:['Draft','draft'];
  const deps=DEPTS.filter(d=>U.dept==='all'||d===U.dept);
  const sh=S.shifts.filter(x=>inWk(x.date,ws)&&deps.includes(emp(x.emp)?.dept));
  if(!ds.includes(U.day))U.day=ds.includes(TODAY)?TODAY:ws;
  const top=`<div class="bar1"><div class="wk">${wkNav(ws)}<span class="pill ${st[1]}">${st[0]}</span></div>
    <div class="tools">${deptSel()}<div class="seg"><button data-act="vw" data-v="week" class="${U.view==='week'?'on':''}">Week</button><button data-act="vw" data-v="day" class="${U.view==='day'?'on':''}">Day</button></div></div></div>
    <div class="bar2"><span class="sum">${plural(sh.length,'shift')} · ${sh.reduce((a,x)=>a+dur(x.type),0)}h · ${money(sh.reduce((a,x)=>a+cost(x),0))}</span>
    <button class="btn" data-act="auto" ${gn?'':'disabled'}>Auto-fill ${gn} open</button><button class="btn" data-act="copyPrev">Copy last week</button><button class="btn" data-act="clearWk">Clear week</button><button class="btn" data-act="csv">Copy as CSV</button><button class="btn pri" data-act="publish">${S.pub[ws]===true?'Re-send roster':'Publish roster'}</button></div>
    ${iss.length?`<div class="iss"><b>${plural(iss.length,'issue')} to resolve</b>${iss.map(i=>i.id?`<button class="ib" data-act="chip" data-id="${i.id}"><em>${i.k}</em> · ${esc(i.msg)}</button>`:`<span class="ib"><em>${i.k}</em> · ${esc(i.msg)}</span>`).join('')}</div>`:''}`;
  if(U.view==='day')return `<div class="band">${top}<div class="days scroll">${ds.map(d=>`<button class="dchip ${d===U.day?'on':''}" data-act="pickday" data-d="${d}">${d===TODAY?'Today':dayS(d)}</button>`).join('')}</div><div class="panel" style="margin-top:12px">${timeline(U.day,U.dept)}</div></div>`;
  return `<div class="band">${top}<div class="scroll gw"><table class="roster" id="rt"><thead><tr><th class="who">Team member</th>${ds.map(d=>`<th class="${d===TODAY?'today':''}">${dw(d)} <b>${pd(d).getDate()}</b></th>`).join('')}</tr></thead><tbody>${deps.map(dep=>{
    const es=S.emps.filter(e=>e.dept===dep);
    return `<tr class="grp"><th class="who"><span class="dot" style="background:${DC[dep]}"></span>${dep}<small>${es.length} people</small></th>${ds.map(d=>{const gg=g.filter(x=>x.d===d&&x.dep===dep);return `<td>${gg.length?gg.map(x=>`<button class="gap" data-act="gap" data-dep="${dep}" data-date="${d}" data-t="${x.t}">${x.n} ${esc(S.types[x.t].name)} open</button>`).join(''):'<span class="ok">Covered</span>'}</td>`}).join('')}</tr>`+
    es.map(e=>{const h=wkHours(e.id,ws);return `<tr><th class="who">${av(e)}<div class="nm"><b>${esc(e.name)}</b><small>${esc(e.role)}</small><span class="hb"><i class="${h>e.hours?'over':''}" style="width:${Math.min(100,h/e.hours*100)}%"></i></span><small class="${h>e.hours?'red':''}">${h} of ${e.hours}h</small></div></th>${ds.map(d=>cell(e,d,bad)).join('')}</tr>`}).join('');
  }).join('')}</tbody></table></div><p class="who-am">Click a cell to add a shift, click a shift to change it, or drag a shift onto another cell to move or swap it.</p></div>`;
},
people(){
  return `<div class="band"><div class="bar2" style="margin-top:0"><input id="q" type="search" placeholder="Search name or role" value="${esc(U.q)}" aria-label="Search people" style="max-width:320px">${deptSel()}<span class="sum"></span><button class="btn pri" data-act="empNew">Add team member</button></div>
  <div class="panel scroll" style="margin-top:14px"><table class="tbl stack"><thead><tr><th>Name</th><th>Department</th><th>Contract</th><th>This week</th><th>Hourly rate</th><th>Next shift</th></tr></thead><tbody id="pbody"></tbody></table></div></div>`;
},
requests(){
  const P=U.rq==='pending',pn=pending();
  const L=S.leave.filter(l=>(l.status==='pending')===P),W=S.swaps.filter(s=>(s.status==='pending')===P);
  const cards=[...W.map(swCard),...L.map(lvCard)].join('');
  return `<div class="band"><div class="seg"><button data-act="rq" data-v="pending" class="${P?'on':''}">Waiting (${pn})</button><button data-act="rq" data-v="done" class="${P?'':'on'}">Decided</button></div>
  ${cards?`<div class="reqs">${cards}</div>`:`<p class="empty">${P?'No requests waiting. Requests from the Employee app land here.':'Nothing decided yet.'}</p>`}</div>`;
},
reports(){
  const ws=U.ws,ds=week(ws),sh=S.shifts.filter(x=>inWk(x.date,ws)&&emp(x.emp));
  const tot=sh.reduce((a,x)=>a+cost(x),0),hrs=sh.reduce((a,x)=>a+dur(x.type),0);
  const ot=S.emps.reduce((a,e)=>a+Math.max(0,wkHours(e.id,ws)-e.hours),0);
  const one=DEPTS.length<2;
  const byD=(one?S.emps.map(e=>({dep:e.name,col:e.color,c:sh.filter(x=>x.emp===e.id).reduce((a,x)=>a+cost(x),0)})):DEPTS.map(dep=>({dep,col:DC[dep],c:sh.filter(x=>emp(x.emp).dept===dep).reduce((a,x)=>a+cost(x),0)}))).sort((a,b)=>b.c-a.c);
  const maxC=Math.max(1,...byD.map(x=>x.c));
  const per=S.emps.map(e=>({e,h:wkHours(e.id,ws)})).sort((a,b)=>b.h/b.e.hours-a.h/a.e.hours);
  const scale=Math.max(48,...per.map(x=>x.h));
  const day=ds.map(d=>({d,c:sh.filter(x=>x.date===d).reduce((a,x)=>a+cost(x),0)})),maxDay=Math.max(1,...day.map(x=>x.c));
  const mix=TK.map(t=>({t,n:sh.filter(x=>x.type===t).length})).filter(x=>x.n);
  const top=byD[0];
  return `<div class="band"><div class="bar1"><div class="wk">${wkNav(ws)}</div><button class="btn" data-act="csv">Copy roster as CSV</button></div></div>
  <section class="band"><h2 class="find">${sh.length?`${money(tot)} in planned wages across ${plural(sh.length,'shift')}${!one&&top&&tot?`, ${top.dep} is ${Math.round(top.c/tot*100)}% of it`:''}`:'No shifts planned for this week yet'}</h2>
  <div class="figs">${fig('Planned hours',hrs)}${fig('Planned wages',money(tot))}${fig('Overtime hours',ot,ot?'bad':'')}${fig('Night shifts (paid 1.25×)',sh.filter(x=>x.type==='N').length)}</div></section>
  <section class="band two">
    <div class="panel"><div class="ph"><h3>Hours against contract</h3><span class="who-am">Line marks contracted hours</span></div>${per.map(({e,h})=>`<div class="hr"><span>${esc(e.name)}</span><div class="trk"><i class="${h>e.hours?'o':''}" style="width:${h/scale*100}%"></i><span class="mk" style="left:${e.hours/scale*100}%"></span></div><em class="${h>e.hours?'red':''}">${h} / ${e.hours}h</em></div>`).join('')}</div>
    <div class="stack3">
      <div class="panel"><h3>Wages by ${one?'person':'department'}</h3><div style="margin-top:10px">${byD.map(x=>`<div class="hr"><span>${esc(x.dep)}</span><div class="trk"><i style="width:${x.c/maxC*100}%;background:${x.col||'#0d7680'}"></i></div><em>${money(x.c)}</em></div>`).join('')}</div></div>
      <div class="panel"><h3>Wages by day</h3><div class="cols">${day.map(x=>`<div class="col"><b>${x.c?'₹'+Math.round(x.c/1000)+'k':''}</b><i style="height:${x.c/maxDay*140}px"></i><span>${dw(x.d)}</span></div>`).join('')}</div></div>
      <div class="panel"><h3>Shift mix</h3>${mix.length?`<div class="mix">${mix.map(x=>`<div class="t-${x.t}" style="flex:${x.n}">${esc(S.types[x.t].name)} ${x.n}</div>`).join('')}</div>`:'<p class="empty">No shifts.</p>'}</div>
    </div>
  </section>`;
},
me(){
  const e=emp(U.me)||S.emps[0];U.me=e.id;
  const ws=monday(TODAY),h=wkHours(e.id,ws);
  const my=S.shifts.filter(x=>x.emp===e.id&&x.date>=TODAY).sort((a,b)=>a.date<b.date?-1:a.date>b.date?1:S.types[a.type].s-S.types[b.type].s);
  const nx=my[0],mates=S.emps.filter(o=>o.dept===e.dept&&o.id!==e.id);
  const li=d=>{const m=shOf(e.id,d),l=onLeave(e.id,d);return `<li class="${d===TODAY?'tdy':''} ${d<TODAY?'past':''}"><span class="pd"><b>${pd(d).getDate()}</b>${dw(d)}</span><span>${m.length?m.map(x=>`<span class="pc t-${x.type}">${esc(S.types[x.type].name)} ${tRange(x.type)}</span>`).join(' '):l?`<span class="pc lvc">${esc(l.kind)} leave</span>`:'<span class="off">Day off</span>'}</span>${S.pub[monday(d)]?'':'<small class="dr">Draft</small>'}</li>`};
  const mine=[...S.leave.filter(l=>l.emp===e.id).map(l=>({at:l.at,t:`${l.kind} leave · ${l.from===l.to?fmtD(l.from):fmtD(l.from)+' – '+fmtD(l.to)}`,s:l.status})),...S.swaps.filter(s=>s.from===e.id).map(s=>{const x=S.shifts.find(y=>y.id===s.shift);return{at:s.at,t:`Cover by ${first(emp(s.to)?.name||'')}${x?' · '+fmtD(x.date):''}`,s:s.status}})].sort((a,b)=>a.at<b.at?1:-1);
  return `<div class="band mebar"><label class="fl">Viewing as<select id="meSel">${S.emps.map(o=>`<option value="${o.id}" ${o.id===e.id?'selected':''}>${esc(o.name)}${DEPTS.length>1?' · '+o.dept:''}</option>`).join('')}</select></label><p>What a team member sees on their phone. Requests sent here appear in the Super admin's Requests.</p></div>
  <div class="band mewrap"><div class="phone"><div class="notch"></div>
    <p class="hi">Hi ${esc(first(e.name))}</p><p class="ph-sub">${h}h rostered this week · ${e.hours}h contract</p>
    ${nx?`<div class="nxt t-${nx.type}"><small>${nx.date===TODAY?'Today':dayS(nx.date)} · next shift</small><b>${esc(S.types[nx.type].name)} ${tRange(nx.type)}</b><small>${e.dept}${nx.note?' · '+esc(nx.note):''}</small></div>`:'<div class="nxt lvc"><b>No upcoming shifts</b></div>'}
    <p class="wkl">This week</p><ul class="pl2">${week(ws).map(li).join('')}</ul>
    <p class="wkl">Next week</p><ul class="pl2">${week(addD(ws,7)).map(li).join('')}</ul>
  </div>
  <div class="mecol">
    <form id="lvF" class="panel frm"><h3>Request leave</h3>
      <div class="row2"><label class="fl">Type<select id="lvKind"><option>Annual</option><option>Casual</option><option>Sick</option></select></label><label class="fl">Reason<input id="lvWhy" placeholder="Optional"></label></div>
      <div class="row2"><label class="fl">From<input id="lvFrom" type="date" min="${TODAY}" value="${addD(TODAY,7)}"></label><label class="fl">To<input id="lvTo" type="date" min="${TODAY}" value="${addD(TODAY,8)}"></label></div>
      <div class="acts"><button class="btn pri">Send leave request</button></div></form>
    <form id="swF" class="panel frm"><h3>Ask a colleague to cover a shift</h3>
      <label class="fl">My shift<select id="swShift">${my.map(x=>`<option value="${x.id}">${dayS(x.date)} · ${esc(S.types[x.type].name)} ${tRange(x.type)}</option>`).join('')||'<option value="">No upcoming shifts</option>'}</select></label>
      <div class="row2"><label class="fl">Colleague<select id="swTo">${mates.map(o=>`<option value="${o.id}">${esc(o.name)}</option>`).join('')}</select></label><label class="fl">Reason<input id="swWhy" placeholder="Optional"></label></div>
      <div class="acts"><button class="btn pri" ${my.length?'':'disabled'}>Send cover request</button></div></form>
    <div class="panel"><h3>My requests</h3>${mine.length?`<ul class="mr">${mine.map(x=>`<li><span>${esc(x.t)}</span><span class="s-${x.s}">${x.s[0].toUpperCase()+x.s.slice(1)}</span></li>`).join('')}</ul>`:'<p class="empty">No requests yet.</p>'}</div>
  </div></div>`;
},
setup(){
  return `<div class="band two">
  <div class="panel"><h3>Shift types</h3><p class="sub">A shift that ends before it starts runs overnight.</p><div class="scroll"><table class="tbl"><thead><tr><th></th><th>Name</th><th>Starts</th><th>Ends</th><th>Length</th></tr></thead><tbody>${TK.map(t=>{const T=S.types[t];return `<tr><td><span class="sw t-${t}"></span></td><td><input id="tn-${t}" data-ty="${t}" data-f="name" value="${esc(T.name)}" aria-label="Shift name"></td><td><input id="ts-${t}" type="time" data-ty="${t}" data-f="s" value="${hm(T.s)}" aria-label="Start time"></td><td><input id="te-${t}" type="time" data-ty="${t}" data-f="e" value="${hm(T.e)}" aria-label="End time"></td><td>${dur(t)}h</td></tr>`}).join('')}</tbody></table></div>
  <p class="sub">Night hours are costed at 1.25× the hourly rate. Rosters warn when someone gets under 11 hours between shifts or goes over contracted hours.</p></div>
  <div class="panel"><h3>Minimum staff per day</h3><p class="sub">Open-shift counts and Auto-fill use these numbers.</p><div class="scroll"><table class="tbl"><thead><tr><th>Department</th>${TK.map(t=>`<th>${esc(S.types[t].name)}</th>`).join('')}</tr></thead><tbody>${DEPTS.map((d,i)=>`<tr><td>${d}</td>${TK.map(t=>`<td><input class="num" type="number" min="0" max="9" id="rq-${i}-${t}" data-rq="${d}" data-t="${t}" value="${S.req[d]?.[t]||0}" aria-label="${d} ${esc(S.types[t].name)}"></td>`).join('')}</tr>`).join('')}</tbody></table></div></div>
  </div>
  <div class="band"><div class="panel"><h3>Demo data</h3><p class="sub">Start over with the sample team and a fresh roster around today's date.</p><div class="acts" style="justify-content:flex-start"><button class="btn dan" data-act="reset">Reset demo data</button></div></div></div>`;
}
};

function lvCard(l){
  const e=emp(l.emp);if(!e)return '';
  const days=Math.round((pd(l.to)-pd(l.from))/864e5)+1;
  const sh=S.shifts.filter(x=>x.emp===l.emp&&x.date>=l.from&&x.date<=l.to);
  const also=S.leave.filter(o=>o!==l&&o.status==='approved'&&emp(o.emp)?.dept===e.dept&&o.from<=l.to&&o.to>=l.from).map(o=>first(emp(o.emp).name));
  return `<article class="req"><header>${av(e)}<div><b>${esc(e.name)}</b><small>${esc(e.role)} · ${e.dept}</small></div><span class="tag">${esc(l.kind)} leave</span></header>
  <p class="when">${days>1?`${dayS(l.from)} – ${dayS(l.to)}`:dayS(l.from)}<small>${plural(days,'day')}</small></p>
  ${l.reason?`<p class="why">${esc(l.reason)}</p>`:''}
  ${l.status==='pending'?`<p class="imp ${sh.length?'red':''}">${sh.length?`${plural(sh.length,'rostered shift')} in this period. Approving releases ${sh.length>1?'them as open shifts':'it as an open shift'}.`:'No shifts rostered in this period.'}${also.length?` Also off from ${e.dept}: ${also.join(', ')}.`:''}</p><div class="acts"><button class="btn" data-act="lvno" data-id="${l.id}">Decline</button><button class="btn pri" data-act="lvok" data-id="${l.id}">Approve</button></div>`:`<p class="st ${l.status}">${l.status==='approved'?'Approved':'Declined'}</p>`}</article>`;
}
function swCard(s){
  const x=S.shifts.find(y=>y.id===s.shift),a=emp(s.from),b=emp(s.to);if(!a||!b)return '';
  const w=x&&s.status==='pending'?warn(b.id,x.date,x.type,x.id):'';
  return `<article class="req"><header>${av(a)}<div><b>${esc(a.name)}</b><small>${esc(a.role)} · ${a.dept}</small></div><span class="tag">Cover request</span></header>
  <p class="when">${x?`${dayS(x.date)}<small>${esc(S.types[x.type].name)} ${tRange(x.type)}</small>`:'Shift removed'}</p>
  <p class="why">Asks ${esc(b.name)} to take this shift${s.reason?`: ${esc(s.reason)}`:'.'}</p>
  ${s.status==='pending'?`<p class="imp ${w?'red':''}">${!x?'This shift no longer exists.':w?`${esc(first(b.name))}: ${w.toLowerCase()}.`:`${esc(first(b.name))} is free that day and within contract hours.`}</p><div class="acts"><button class="btn" data-act="swno" data-id="${s.id}">Decline</button><button class="btn pri" data-act="swok" data-id="${s.id}" ${x?'':'disabled'}>Approve</button></div>`:`<p class="st ${s.status}">${s.status==='approved'?'Approved':'Declined'}</p>`}</article>`;
}
function drawPeople(){
  const q=U.q.toLowerCase(),ws=monday(TODAY);
  const list=S.emps.filter(e=>(U.dept==='all'||e.dept===U.dept)&&(e.name+' '+e.role).toLowerCase().includes(q));
  $('#pbody').innerHTML=list.map(e=>{const h=wkHours(e.id,ws);const nx=S.shifts.filter(x=>x.emp===e.id&&x.date>=TODAY).sort((a,b)=>a.date<b.date?-1:1)[0];
    return `<tr data-act="empEdit" data-id="${e.id}" tabindex="0"><td><div class="pn">${av(e)}<div><b>${esc(e.name)}</b><small>${esc(e.role)}</small></div></div></td><td>${e.dept}</td><td>${e.type} · ${e.hours}h</td><td class="${h>e.hours?'red':''}">${h}h</td><td>${money(e.rate)}/h</td><td>${nx?`${nx.date===TODAY?'Today':dayS(nx.date)} · ${esc(S.types[nx.type].name)}`:'None'}</td></tr>`}).join('')||`<tr><td colspan="6" class="empty">No one matches “${esc(U.q)}”.</td></tr>`;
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

/* ---------- dialogs ---------- */
function openCell(id,d){
  const e=emp(id);M={emp:id,date:d};
  modal('Add shift',`<p class="sub">${esc(e.name)} · ${longD(d)}${onLeave(id,d)?' · on leave':''}</p>
  <div class="opts">${TK.map(t=>{const w=warn(id,d,t);return `<button class="opt t-${t}" data-act="assign" data-t="${t}"><b>${esc(S.types[t].name)}</b><span>${tRange(t)}</span>${w?`<em>${w}</em>`:''}</button>`}).join('')}</div>
  <label class="fl">Note (optional)<input id="mNote" placeholder="For example: covering for a colleague"></label>`);
}
function openChip(id){
  const x=S.shifts.find(s=>s.id===id);if(!x)return;
  const e=emp(x.emp);M={id};
  modal('Edit shift',`<p class="sub">${esc(e.name)} · ${longD(x.date)}</p>
  <div class="opts">${TK.map(t=>{const w=t===x.type?'':warn(x.emp,x.date,t,x.id);return `<button class="opt t-${t} ${t===x.type?'on':''}" data-act="retype" data-t="${t}"><b>${esc(S.types[t].name)}</b><span>${tRange(t)}</span>${w?`<em>${w}</em>`:''}</button>`}).join('')}</div>
  <label class="fl">Who works it<select id="mWho">${S.emps.filter(o=>o.dept===e.dept).map(o=>{const w=o.id===x.emp?'':warn(o.id,x.date,x.type,x.id);return `<option value="${o.id}" ${o.id===x.emp?'selected':''}>${esc(o.name)}${w?' · '+w:''}</option>`}).join('')}</select></label>
  <label class="fl">Note<input id="mNote" value="${esc(x.note||'')}" placeholder="Optional"></label>
  <div class="acts"><button class="btn dan" data-act="del">Delete shift</button><button class="btn pri" data-act="saveChip">Save</button></div>`);
}
function openGap(dep,d,t){
  const ws=monday(d);M={date:d,t};
  const list=S.emps.filter(e=>e.dept===dep).map(e=>({e,w:warn(e.id,d,t),h:wkHours(e.id,ws)})).sort((a,b)=>(!!a.w-!!b.w)||a.h-b.h);
  modal(`Fill ${S.types[t].name} shift`,`<p class="sub">${dep} · ${longD(d)} · ${tRange(t)}</p>
  <ul class="cands">${list.map(o=>`<li>${av(o.e)}<div><b>${esc(o.e.name)}</b><small>${o.h} of ${o.e.hours}h this week</small></div>${o.w?`<span class="wn">${o.w}</span>`:'<span class="okt">Available</span>'}<button class="btn ${o.w?'':'pri'}" data-act="fill" data-emp="${o.e.id}">Assign</button></li>`).join('')}</ul>`);
}
function openEmp(id){
  const e=id?emp(id):{name:'',role:'',dept:U.dept==='all'?DEPTS[0]:U.dept,hours:48,rate:250};M={empId:id};
  modal(id?'Edit team member':'Add team member',`<form id="empF"><label class="fl">Full name<input id="fName" required value="${esc(e.name)}" autocomplete="off"></label><label class="fl">Role<input id="fRole" required value="${esc(e.role)}"></label>
  <div class="row2"><label class="fl">Department<select id="fDept">${DEPTS.map(d=>`<option ${d===e.dept?'selected':''}>${d}</option>`).join('')}</select></label><label class="fl">Contracted hours a week<input id="fHrs" type="number" min="8" max="60" step="8" value="${e.hours}"></label></div>
  <label class="fl">Hourly rate (₹)<input id="fRate" type="number" min="0" step="10" value="${e.rate}"></label>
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

/* ---------- actions ---------- */
const A={
  shut,undo,
  ok(){const f=M.ok;shut();f&&f()},
  wk(t){const n=+t.dataset.n;U.ws=n?addD(U.ws,n):monday(TODAY);render()},
  vw(t){U.view=t.dataset.v;render()},
  pickday(t){U.day=t.dataset.d;render()},
  dayview(){U.view='day';U.ws=monday(TODAY);U.day=TODAY;U.dept='all';location.hash='roster'},
  rq(t){U.rq=t.dataset.v;render()},
  cell(t){openCell(t.dataset.emp,t.dataset.date)},
  chip(t){openChip(t.dataset.id)},
  gap(t){openGap(t.dataset.dep,t.dataset.date,t.dataset.t)},
  assign(t){const{emp:id,date}=M,ty=t.dataset.t,note=$('#mNote').value.trim();shut();commit(()=>S.shifts.push({id:uid(),emp:id,date,type:ty,note}),`${first(emp(id).name)}: ${S.types[ty].name} on ${dayS(date)}`,monday(date))},
  fill(t){const{date,t:ty}=M,id=t.dataset.emp;shut();commit(()=>S.shifts.push({id:uid(),emp:id,date,type:ty,note:''}),`${first(emp(id).name)} covers ${S.types[ty].name} on ${dayS(date)}`,monday(date))},
  retype(t){const x=S.shifts.find(s=>s.id===M.id);shut();if(!x||x.type===t.dataset.t)return;commit(()=>{x.type=t.dataset.t},`Changed to ${S.types[t.dataset.t].name}`,monday(x.date))},
  saveChip(){const x=S.shifts.find(s=>s.id===M.id),who=$('#mWho').value,note=$('#mNote').value.trim();shut();if(!x)return;commit(()=>{x.emp=who;x.note=note},'Shift saved',monday(x.date))},
  del(){const x=S.shifts.find(s=>s.id===M.id);shut();if(!x)return;commit(()=>{S.shifts=S.shifts.filter(s=>s!==x)},'Shift deleted',monday(x.date))},
  auto(){let n=0;commit(()=>{n=autofill(U.ws)},()=>{const left=sumN(gapsD(week(U.ws)));return n?`Filled ${plural(n,'shift')}${left?`, ${left} still open (nobody free without overtime or short rest)`:''}`:'Nobody is free to fill the open shifts without overtime or short rest'},U.ws)},
  copyPrev(){const p=addD(U.ws,-7);let n=0;commit(()=>{S.shifts.filter(x=>inWk(x.date,p)).forEach(x=>{const d=addD(x.date,7);if(emp(x.emp)&&!shOf(x.emp,d).length&&!onLeave(x.emp,d)){S.shifts.push({id:uid(),emp:x.emp,date:d,type:x.type,note:''});n++}})},()=>n?`Copied ${plural(n,'shift')} from last week`:'Nothing to copy: those days are already filled',U.ws)},
  clearWk(){const n=S.shifts.filter(x=>inWk(x.date,U.ws)).length;if(!n)return toast('This week is already empty');confirmBox('Clear this week?',`This removes all ${n} shifts from ${fmtD(U.ws)} – ${fmtD(addD(U.ws,6))}. You can undo straight after.`,'Clear week',()=>commit(()=>{S.shifts=S.shifts.filter(x=>!inWk(x.date,U.ws))},'Week cleared',U.ws))},
  csv(){const ds=week(U.ws),rows=[['Employee','Department','Role',...ds.map(dayS),'Hours']];
    S.emps.forEach(e=>rows.push([e.name,e.dept,e.role,...ds.map(d=>shOf(e.id,d).map(x=>`${S.types[x.type].name} ${tRange(x.type)}`).join(' + ')||(onLeave(e.id,d)?'Leave':'Off')),wkHours(e.id,U.ws)]));
    copyText(rows.map(r=>r.map(c=>`"${String(c).replace(/"/g,'""')}"`).join(',')).join('\n'),'Roster copied as CSV. Paste it into Excel or Google Sheets.')},
  publish(){const ws=U.ws,i=issues(ws).length,g=sumN(gapsD(week(ws)));
    const go=()=>commit(()=>{S.pub[ws]=true},`Roster for ${fmtD(ws)} – ${fmtD(addD(ws,6))} published to ${plural(S.emps.length,'team member')}`);
    if(i||g)confirmBox('Publish with open items?',`This week still has ${plural(i,'issue')} and ${plural(g,'open shift')}. Team members will see the roster as it is.`,'Publish anyway',go);else go()},
  lvok(t){const l=S.leave.find(x=>x.id===t.dataset.id);let n=0;commit(()=>{l.status='approved';const b=S.shifts.length;S.shifts=S.shifts.filter(x=>!(x.emp===l.emp&&x.date>=l.from&&x.date<=l.to));n=b-S.shifts.length;if(n)[...new Set([monday(l.from),monday(l.to)])].forEach(w=>{if(S.pub[w]===true)S.pub[w]='changed'})},()=>`Leave approved${n?`. ${plural(n,'shift')} released as open`:''}`)},
  lvno(t){const l=S.leave.find(x=>x.id===t.dataset.id);commit(()=>{l.status='declined'},'Leave declined')},
  swok(t){const s=S.swaps.find(x=>x.id===t.dataset.id),x=S.shifts.find(y=>y.id===s.shift);commit(()=>{s.status='approved';if(x){x.emp=s.to;const w=monday(x.date);if(S.pub[w]===true)S.pub[w]='changed'}},`${first(emp(s.to).name)} now covers the shift`)},
  swno(t){const s=S.swaps.find(x=>x.id===t.dataset.id);commit(()=>{s.status='declined'},'Cover request declined')},
  empNew(){openEmp(null)},
  empEdit(t){openEmp(t.dataset.id)},
  empDel(){const id=M.empId,e=emp(id);confirmBox(`Remove ${e.name}?`,'Their shifts and requests are removed too. You can undo straight after.','Remove',()=>commit(()=>{S.emps=S.emps.filter(x=>x.id!==id);S.shifts=S.shifts.filter(x=>x.emp!==id);S.leave=S.leave.filter(x=>x.emp!==id);S.swaps=S.swaps.filter(x=>x.from!==id&&x.to!==id)},`${e.name} removed`))},
  reset(){confirmBox('Reset demo data?','Every change is replaced by the sample team and roster.','Reset',()=>{seed();hist=[];U.ws=monday(TODAY);U.day=TODAY;U.dept='all';U.me='e2';render();toast('Demo data reset')})}
};
const F={
  empF(){const v={name:$('#fName').value.trim(),role:$('#fRole').value.trim(),dept:$('#fDept').value,hours:+$('#fHrs').value||48,rate:+$('#fRate').value||0};
    if(!v.name)return;v.type=v.hours<40?'Part-time':'Full-time';const id=M.empId;shut();
    commit(()=>{if(id)Object.assign(emp(id),v);else S.emps.push({id:'e'+uid(),color:PAL[S.emps.length%PAL.length],...v})},id?`${first(v.name)} saved`:`${first(v.name)} added to ${v.dept}`)},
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
  if(t.id==='dept'){U.dept=t.value;render()}
  else if(t.id==='meSel'){U.me=t.value;render()}
  else if(t.dataset.ty){const ty=t.dataset.ty,f=t.dataset.f,v=t.value;
    commit(()=>{const T=S.types[ty];if(f==='name'){T.name=v.trim()||T.name}else if(v){const end=f==='e'?toH(v):T.e%24;if(f==='s')T.s=toH(v);T.e=end<=T.s?end+24:end}},'Shift type updated')}
  else if(t.dataset.rq){const d=t.dataset.rq,ty=t.dataset.t;commit(()=>{S.req[d][ty]=Math.max(0,Math.min(9,+t.value||0))},`${d}: ${S.types[ty].name} needs ${t.value||0}`)}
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
  e.detail.setRows('#rt',S.emps.filter(x=>U.dept==='all'||x.dept===U.dept).map(x=>({Employee:x.name,Department:x.dept,...Object.fromEntries(ds.map(d=>[dayS(d),shOf(x.id,d).map(s=>S.types[s.type].name+' '+tRange(s.type)).join(' + ')||(onLeave(x.id,d)?'Leave':'Off')])),Hours:wkHours(x.id,U.ws)})))});

/* ---------- boot ---------- */
function start(d){
  let saved=d&&d.S?d:null;
  if(!saved)try{saved=JSON.parse(localStorage.getItem(KEY)||'null')}catch(e){}
  if(saved&&saved.S&&saved.S.seedWk===monday(TODAY)){S=saved.S;U=saved.U}else{seed();U=null}
  U=Object.assign({ws:monday(TODAY),dept:'all',view:'week',day:TODAY,me:'e2',rq:'pending',q:''},U||{});
  render();
}
const H=window.claude?.hot;
H?.snapshot?.(()=>({S,U}));
H?.ready?H.ready(start):start(H?.data??{});
}
