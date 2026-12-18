/* ===== Sekcia Prehľad: súhrn, moje úlohy, najbližšie podujatia, termíny, posledné zmeny.
   Časť programu – plugin ju vloží do app/index.html na miesto riadku //@subor js/sekcie/prehlad.js. Nie je to samostatný skript. ===== */
VIEWS.prehlad=()=>{
  const me=meId(),td=today();
  const open=S.d.tasks.filter(t=>!isDone(t));
  const mine=open.filter(t=>isMine(t.assignee)).sort((a,b)=>(a.status==="tyzden"?0:1)-(b.status==="tyzden"?0:1)||byDue(a,b));
  const late=open.filter(t=>t.due&&t.due<td);
  const lc=ledgerCalc();
  const ag=agenda().filter(a=>a.kind!=="mkt"&&a.kind!=="pk"&&!a.done&&a.d>=addDays(td,-30)&&a.d<=addDays(td,30)&&(a.kind!=="task"||a.d<=addDays(td,14)));
  const upEv=S.d.events.filter(e=>e.date&&e.date>=td&&e.date<=addDays(td,60)&&e.status!=="zrusene").sort((a,b)=>a.date<b.date?-1:1);
  const feed=[];KEYS.filter(k=>k!=="comments"&&k!=="partnerships"&&k!=="zab"&&k!=="zabd"&&k!=="invItems"&&k!=="invMoves"&&k!=="invTech").forEach(k=>S.d[k].forEach(r=>feed.push({k,r,t:r.updatedAt||r.createdAt||0})));
  S.d.comments.forEach(c=>{const[k,id]=(c.parent||"").split(":");const r=get(k,id);if(r)feed.push({k,r,t:c.at,c});});
  feed.sort((a,b)=>b.t-a.t);
  const first=S.me?(S.me.firstName||(S.me.name||"").split(" ")[0]):"";
  const dstr=new Date().toLocaleDateString("sk-SK",{weekday:"long",day:"numeric",month:"long"});
  return`<div class="head"><div><h1>${first?`Ahoj, ${esc(first)}`:"Prehľad"}</h1><p class="sub">${esc(dstr)}</p></div>
    <div class="row"><button class="btn pri" data-create="tasks">Nová úloha</button></div></div>
  <!-- súhrnný riadok (banka, pokladňa, úlohy, granty) zrušený v 2.0.49 -->
  <div class="grid3">
    <div class="stack">
      <div class="panel"><div class="spread"><h2>${me?"Moje úlohy":"Otvorené úlohy"}</h2><button class="btn ghost sm" data-go="ulohy">Všetky úlohy</button></div>
        ${(me?mine:open.sort(byDue)).length?`<ul class="items">${(me?mine:open).slice(0,12).map(taskLi).join("")}</ul>`:`<div class="empty">${me?"Nemáte priradené žiadne otvorené úlohy.":"Žiadne otvorené úlohy."}</div>`}</div>
      <div class="panel"><div class="spread"><h2>Najbližšie podujatia</h2><button class="btn ghost sm" data-go="podujatia">Všetky podujatia</button></div>
        ${upEv.length?`<ul class="items">${upEv.slice(0,8).map(e=>`<li data-open="events:${esc(e.id)}"><i class="dot" style="background:${optC("estat",e.status)}"></i><span class="t">${esc(e.name||"Podujatie")}</span><span class="meta">${fdateS(e.date)}</span></li>`).join("")}</ul>`:`<div class="empty">V najbližších dvoch mesiacoch nie je naplánované žiadne podujatie.</div>`}</div>
    </div>
    <div class="stack">
      <div class="panel"><div class="spread"><h2>Termíny</h2><button class="btn ghost sm" data-go="kalendar">Kalendár</button></div>
        ${ag.length?`<ul class="items">${ag.slice(0,14).map(a=>`<li data-open="${a.open}"><i class="dot" style="background:${a.c}"></i><span class="t">${esc(a.txt)}</span><span class="meta">${a.d<td?`<span class="late">${fdateS(a.d)}</span>`:a.d===td?'<span class="late">dnes</span>':fdateS(a.d)}</span></li>`).join("")}</ul>`:`<div class="empty">Najbližší mesiac bez termínov.</div>`}</div>
      <div class="panel"><h2 style="margin-bottom:6px">Posledné zmeny v tíme</h2>
        ${feed.length?`<ul class="items feed">${feed.slice(0,10).map(f=>`<li data-open="${f.k}:${esc(f.r.id)}"><span class="t"><span class="muted small">${esc(ENT[f.k].one)}${f.c?" · komentár":""}</span> ${esc(ttl(f.k,f.r))}</span><span class="meta">${esc(personName(f.c?f.c.by:(f.r.updatedBy||f.r.createdBy))||"")} ${rel(f.t)}</span></li>`).join("")}</ul>`:`<div class="empty">Zatiaľ žiadna aktivita.</div>`}</div>
    </div>
  </div>`;
};

