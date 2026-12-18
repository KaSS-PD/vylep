/* ===== Sekcia Podujatia: zoznam (galéria/tabuľka) a hlavná karta detailu podujatia.
   Časť programu – plugin ju vloží do app/index.html na miesto riadku //@subor js/sekcie/podujatia.js. Nie je to samostatný skript. ===== */
/* ----- Podujatia ----- */
/* od 2.0.15 len dve záložky: V príprave (nápad, príprava, prebieha) · Zrealizované (aj zrušené); posledný stav v zozname = stav nového podujatia */
const ETABS=[["planovane","V príprave",["napad","prebieha","priprava"]],["zrealizovane","Zrealizované",["zrusene","zrealizovane"]]];
function eventCard(e){
  const u=coverUrl(e,640);
  const d=e.date?`${fdate(e.date)}${e.time?" "+esc(e.time):""}${e.dateTo&&e.dateTo!==e.date?" → "+fdate(e.dateTo):""}`:"";
  return`<div class="gcard" data-open="events:${esc(e.id)}" tabindex="0" role="link"><div class="gimg" style="background:${gradFor(e.id)}">${u?`<img src="${esc(u)}" alt="" loading="lazy" style="object-position:${esc(posOf(e))}">`:""}</div>
  <div class="gbody"><b>${esc(e.name||"Podujatie")}</b>${d?`<div class="gl">${d}</div>`:""}${e.place?`<div class="gl">${esc(e.place)}</div>`:""}</div></div>`;
}
/* podujatie po termíne (posledný deň je už za nami) v stave „V príprave“ alebo „Prebieha“ sa samo prepne na „Zrealizované“ (od 2.0.41);
   nápady sa nemenia. Robí sa raz po načítaní, len u toho, kto smie upravovať podujatia. */
function evAutoDone(){
  if(S.evAuto||S.loading||!S.live||S.readOnly||!accEdit("events"))return;S.evAuto=true;
  const td=today(),L=S.d.events.filter(e=>["priprava","prebieha"].includes(e.status||"priprava")&&(e.dateTo||e.date)&&(e.dateTo||e.date)<td);
  if(L.length)setTimeout(async()=>{for(const e of L)await upd("events",e.id,{status:"zrealizovane"});},0);
}
VIEWS.podujatia=()=>{
  const A=S.d.events,tabs=ETABS;
  const tab=tabs.find(t=>t[0]===S.ef.tab)||tabs[0];
  let list=A.filter(e=>tab[2].includes(e.status||"priprava"));
  list.sort(tab[0]==="zrealizovane"||tab[0]==="zrusene"?(a,b)=>(b.date||"").localeCompare(a.date||""):(a,b)=>(a.date||"9999").localeCompare(b.date||"9999"));
  const defs=esc(JSON.stringify({status:tab[2][tab[2].length-1]}));
  const head=`<div class="head"><h1>Podujatia</h1></div>
  <div class="ptabs" role="tablist">${tabs.map(([k,l])=>`<button role="tab" data-etab="${k}" aria-selected="${tab[0]===k}">${l}</button>`).join("")}</div>`;
  if(S.ef.mode==="list")return head+`<div class="panel">${list.length?table([
    ["Dátum",e=>e.date?`<b>${fdateS(e.date)}</b>${e.dateTo&&e.dateTo!==e.date?` – ${fdateS(e.dateTo)}`:""}${e.time?`<div class="meta">${esc(e.time)}</div>`:""}`:'<span class="meta">bez dátumu</span>'],
    ["Podujatie",e=>`<span class="cut">${esc(e.name||"Podujatie")}</span>`,"t"],["Miesto",e=>esc(e.place||"")],["Stav",e=>chip("estat",e.status)],["Projekt",e=>pdot(e.projectId)],
    ["Granty",e=>{const n=(e.grantIds||[]).length;return n?`<span class="meta">${n}</span>`:"";}],["Návštevnosť",e=>e.visitors?String(e.visitors):"","num"]
  ],list,e=>"events:"+esc(e.id)):`<div class="empty">V tejto skupine nie sú žiadne podujatia.</div>`}</div>`;
  return head+`<div class="gal">${list.map(eventCard).join("")}<button class="gnew" data-create="events" data-defs='${defs}'>+ Nové podujatie</button></div>`;
};

const EV_PIN='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>';   /* ikona miesta v hlavičke podujatia */
VIEWS.podujatie=()=>{
  const e=get("events",S.id);if(!e)return`<div class="empty">Podujatie sa nenašlo.<br><button class="btn" data-go="podujatia">Späť na podujatia</button></div>`;
  const id=esc(e.id),p=get("projects",e.projectId),col=p?p.color||GRAY:PINK;
  const L=related("events",e,"ledger");const exp=sum(L.filter(x=>x.type!=="prijem"),x=>x.amount),inc=sum(L.filter(x=>x.type==="prijem"),x=>x.amount);
  const n=e.date?daysTo(e.date):null;
  const tm=String(e.time||"").trim(),tmE=esc(tm)+(/h\s*$/i.test(tm)?"":" h"),tmS=tm?` o ${tmE}`:"",when=e.date?`${fdate(e.date)}${tmS}${e.dateTo&&e.dateTo!==e.date?" → "+fdate(e.dateTo):""}`:(tm?tmE:"");
  const rel=e.status==="zrealizovane"||n==null?"":n>0?`o ${n} ${n===1?"deň":n<5?"dni":"dní"}`:n===0?"dnes":"";
  const url=e.url?(/^https?:/.test(e.url)?e.url:"https://"+e.url):"";
  /* hlavička: dátum a miesto s ikonou namiesto nadpisu (od 2.1.0), bez riadku „projekt“ */
  const cov=coverUrl(e,640),PEN='<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>';
  return`  <section class="hero evc cov" style="--pc:${esc(col)}">${cov?`<div class="evimg"><img src="${esc(cov)}" alt="" style="object-position:${esc(posOf(e))}"></div>`:`<div class="evimg" style="background:${gradFor(e.id)}"></div>`}
  <div class="evinfo"><div class="spread" style="align-items:flex-start;flex-wrap:nowrap"><div style="min-width:0"><h1>${esc(e.name||"Podujatie")}</h1></div>
    <div class="row" style="flex:none;flex-wrap:nowrap;gap:8px">${stChip("estat","events",e)}${driveIco(folderId(e.driveFolder))}<button class="evedit" data-peek="events:${id}" title="Upraviť" aria-label="Upraviť podujatie">${PEN}</button></div></div>
    <div class="facts evf"><div class="evfi"><span class="evic" role="img" aria-label="Dátum" title="Dátum">${ICON.kalendar}</span><div><b>${when||"—"}</b>${rel?`<span class="evrel"> · ${rel}</span>`:""}</div></div>
      <div class="evfi evmiesto"><span class="evic" role="img" aria-label="Miesto" title="Miesto">${EV_PIN}</span><div><b>${esc(e.place||"—")}</b></div></div></div>
    ${url?`<div class="row" style="margin-top:14px"><a class="btn sm" href="${esc(url)}" target="_blank" rel="noopener">FB event</a></div>`:""}
    ${e.note?`<p class="desc">${esc(e.note)}</p>`:""}</div></section>
  ${eventTabs(e)}`;
};



