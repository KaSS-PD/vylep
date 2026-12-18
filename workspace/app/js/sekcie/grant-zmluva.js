/* ===== Grant – záložka Zmluva (od 2.1.12): dokumenty zmluvy a dodatkov, „Načítať zmluvu“ cez Claude, záväzky a celé znenie po článkoch.
   Súbory zmluvy sú v záložke Dokumenty v sekcii „Zmluva“ (g.docs s kind „zmluva“); od 2.1.15 ich táto záložka už neukazuje – nahrávajú sa pretiahnutím na „Načítať zmluvu“. Znenie je v poli grantu contractSecs [{id,t,body}]
   (len na čítanie – má sa zhodovať s podpísanou zmluvou), záväzky v contractDuties [{id,t,due,when,art,kind,taskId}], zdroj v contractSrc / contractAt.
   Úloha zo záväzku je bežná úloha grantu (kolekcia tasks, grantId) – na starosti ju dostane zodpovedný za grant (g.lead), ak je vyplnený.
   Časť programu – plugin ju vloží do app/index.html na miesto riadku //@subor js/sekcie/grant-zmluva.js. Nie je to samostatný skript. ===== */
S._gzsel=S._gzsel||{};
const GZ_KIND=[["termin","Termíny",BLUE],["sprava","Vyúčtovanie a správy",OCHRE],["financie","Financie a doklady",TEAL],["publicita","Publicita a logo",PURPLE],["zmeny","Oznamovanie zmien",ORANGE],["ine","Ostatné",GRAY]];
const gzKind=k=>GZ_KIND.find(x=>x[0]===k)||GZ_KIND[GZ_KIND.length-1];
const gzDocs=g=>(g.docs||[]).map((d,i)=>({d,i})).filter(x=>x.d.kind==="zmluva");
const gzSecs=g=>Array.isArray(g.contractSecs)?g.contractSecs:[];
const gzDuties=g=>Array.isArray(g.contractDuties)?g.contractDuties:[];
const gzTask=d=>{const t=d&&d.taskId?get("tasks",d.taskId):null;return t&&!t._stub?t:null;};
const gzDone=d=>{const t=gzTask(d);return!!t&&isDone(t);};
const gzSvg=(p,w)=>`<svg viewBox="0 0 24 24" width="${w||22}" height="${w||22}" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">${p}</svg>`;
const GZ_IC={doc:'<path d="M14 3H6v18h12V7z"/><path d="M14 3v4h4"/>',duty:'<path d="M9 6h11M9 12h11M9 18h11"/><path d="m3.5 6 1.2 1.2L7 5M3.5 12l1.2 1.2L7 11M3.5 18l1.2 1.2L7 17"/>',
  art:'<path d="M5 4h14v16H5z"/><path d="M8 8h8M8 12h8M8 16h5"/>',ai:'<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>'};
const gzNorm=t=>String(t||"").toLowerCase().normalize("NFD").replace(/[̀-ͯ]/g,"").replace(/[^a-z0-9]+/g," ").trim();
const gzCnt=n=>n===1?"1 otvorený":n>1&&n<5?n+" otvorené":n+" otvorených";

function grantContractTab(g){
  const gid=esc(g.id),ed=accEditRec("grants",g)&&!S.readOnly,DOCS=gzDocs(g),SEC=gzSecs(g),DU=gzDuties(g);
  const ids=["zav",...SEC.map(x=>"a:"+x.id)];   /* od 2.1.15 bez položky „Zmluva a dodatky“ – súbory zmluvy sú v záložke Dokumenty */
  const sel=ids.includes(S._gzsel[g.id])?S._gzsel[g.id]:"zav";
  const open=DU.filter(d=>!gzDone(d)).length;
  const it=(k,ic,t,sm)=>`<button type="button" class="txi${sel===k?" on":""}" data-gzsel="${gid}|${esc(k)}">${gzSvg(ic)}<span class="txt"><b>${esc(t)}</b>${sm?`<small>${sm}</small>`:""}</span></button>`;
  const list=it("zav",GZ_IC.duty,"Záväzky",DU.length?(open?gzCnt(open):"všetko splnené"):"zatiaľ nič")
    +(SEC.length?`<div class="gdsep"></div>${SEC.map(x=>it("a:"+x.id,GZ_IC.art,x.t||"Bez názvu","")).join("")}`:"")
    +(ed?`<div class="gdsep"></div>${aiDropBox("zmluva",gid,"Načítať zmluvu","data-gzai")}`:"");
  const head=(t,sub,act)=>`<div class="txhead"><div style="min-width:0;flex:1"><div class="kick">Zmluva / ${esc(g.name||"Grant")}</div><div class="txtitle" style="font-size:28px;font-weight:600;line-height:1.2">${esc(t)}</div>${sub?`<p class="meta" style="margin:8px 0 0;white-space:normal">${sub}</p>`:""}</div>${act?`<div class="row" style="flex:none;gap:4px">${act}</div>`:""}</div>`;
  let main;
  if(sel==="zav"){
    const order=GZ_KIND.map(x=>x[0]),L=DU.slice().sort((a,b)=>order.indexOf(gzKind(a.kind)[0])-order.indexOf(gzKind(b.kind)[0])||String(a.due||"9999").localeCompare(String(b.due||"9999")));
    let rows="",last="";
    L.forEach(d=>{const k=gzKind(d.kind),t=gzTask(d),dn=gzDone(d),dk=`${gid}|${esc(d.id)}`;
      if(k[0]!==last){last=k[0];rows+=`<li class="ulhead"><i class="txdot uldot" style="background:${k[2]}"></i><span class="t">${esc(k[1])}</span></li>`;}
      rows+=`<li class="ulsub${dn?" uldone":""}"${t?` data-open="tasks:${esc(t.id)}"`:""}>${t?`<button class="check ${dn?"on":""}" data-done="${esc(t.id)}" aria-label="Hotové"></button>`:""}<span class="t">${esc(d.t||"Bez názvu")}</span>`
        +(d.art?`<span class="meta">${esc(d.art)}</span>`:"")+`<span class="meta">${d.due?dueHtml(d.due,dn):esc(d.when||"")}</span>`
        +(t?(t.assignee?`<span class="meta">${who(t.assignee)}</span>`:""):ed?`<button type="button" class="btn sm" data-gzt="${dk}" title="Vytvoriť z tohto záväzku úlohu">+ Úloha</button>`:"")
        +(ed?`<button type="button" class="x" data-gzdel="${dk}" title="Odstrániť záväzok" aria-label="Odstrániť záväzok">×</button>`:"")+`</li>`;});
    main=`<div class="panel txmain ulmain">${head("K čomu sme sa zaviazali",DU.length?"Záväzky zo zmluvy. Úlohy z nich sú aj v záložke Úlohy, v Kalendári a v Prehľade – kliknutím úlohu otvoríte.":"")}`
      +(DU.length||ed?`<ul class="items lk telist gzlist">${rows}${ed?`<li class="teamnew tenew">${gzSvg('<path d="M12 5v14M5 12h14"/>',18)}<input type="text" class="tnin" data-keep data-gzadd="${gid}" placeholder="Nový záväzok…" maxlength="200" autocomplete="off" aria-label="Pridať záväzok"></li>`:""}</ul>`:"")
      +(!DU.length?`<div class="empty">${ed?"Pretiahnite podpísanú zmluvu (PDF) aj dodatky na políčko „Načítať zmluvu“ vľavo – súbory sa uložia do záložky Dokumenty a Claude prepíše znenie po článkoch, vypíše, k čomu sme sa zaviazali, a z vybraných záväzkov pripraví úlohy. Záväzok môžete dopísať aj ručne vyššie."+(DOCS.length?" Zmluvu už máte v Dokumentoch – stačí kliknúť na „Načítať zmluvu“.":""):"Zatiaľ žiadne záväzky."}</div>`:"")+`</div>`;
  }else{
    const x=SEC.find(y=>"a:"+y.id===sel);
    main=`<div class="panel txmain">${head(x.t||"Bez názvu","",`<button type="button" class="tplus" data-gzcopy="${gid}|${esc(x.id)}" title="Kopírovať text" aria-label="Kopírovať text">${TXI.copy}</button>`)}<div class="gzbody">${esc(x.body||"")}</div></div>`;
  }
  return`<div class="txm"><div class="txlist galist">${list}</div><div style="min-width:0">${main}</div></div>`;
}

/* úloha zo záväzku (rovnaká pri načítaní aj pri „+ Úloha“) */
async function gzMakeTask(g,d){
  const t={title:String(d.t||"Záväzok zo zmluvy").slice(0,200),status:"inbox",priority:"normalne",org:"ars",grantId:g.id,
    note:"Záväzok zo zmluvy"+(d.art?" ("+d.art+")":"")+(d.when&&d.when!==fdate(d.due||"")?": "+d.when:"")+"."};
  if(g.projectId)t.projectId=g.projectId;if(d.due)t.due=d.due;if(g.lead)t.assignee=g.lead;
  return await add("tasks",t)||"";
}
async function gzSaveDuties(gid,fn){const g=get("grants",gid);if(!g)return;const a=fn(gzDuties(g).map(x=>Object.assign({},x)));if(a)await upd("grants",gid,{contractDuties:a});}

document.addEventListener("click",async ev=>{const q=s=>ev.target.closest&&ev.target.closest(s);let x;
  if((x=q("[data-gzsel]"))){const[gid,k]=x.dataset.gzsel.split("|");S._gzsel[gid]=k;render();return;}
  if((x=q("[data-gzai]"))){ev.preventDefault();gzOpen(x.dataset.gzai);return;}
  if((x=q("[data-gzcopy]"))){const[gid,sid]=x.dataset.gzcopy.split("|"),g=get("grants",gid),s=g&&gzSecs(g).find(y=>y.id===sid);if(!s)return;
    try{await navigator.clipboard.writeText((s.t?s.t+"\n\n":"")+(s.body||""));toast("Text skopírovaný.");}catch(_){toast("Kopírovanie sa nepodarilo.");}return;}
});
/* „+ Úloha“ a „×“ v zachytávacej fáze – riadok s úlohou má data-open a inak by sa otvoril aj jej bočný panel */
document.addEventListener("click",async ev=>{const q=s=>ev.target.closest&&ev.target.closest(s);let x;
  if((x=q("[data-gzt]"))){ev.stopPropagation();const[gid,did]=x.dataset.gzt.split("|"),g=get("grants",gid),d=g&&gzDuties(g).find(y=>y.id===did);if(!d)return;
    x.disabled=true;const tid=await gzMakeTask(g,d);if(!tid){x.disabled=false;return;}
    await gzSaveDuties(gid,a=>a.map(y=>y.id===did?Object.assign(y,{taskId:tid}):y));toast("Úloha vytvorená.");return;}
  if((x=q("[data-gzdel]"))){ev.stopPropagation();const[gid,did]=x.dataset.gzdel.split("|"),g=get("grants",gid),d=g&&gzDuties(g).find(y=>y.id===did);if(!d)return;
    if(!await ask(`Odstrániť záväzok „${d.t||"Bez názvu"}“?${gzTask(d)?" Jeho úloha ostane.":""}`,"Odstrániť"))return;
    await gzSaveDuties(gid,a=>a.filter(y=>y.id!==did));return;}
},true);
document.addEventListener("keydown",async ev=>{const t=ev.target;if(!t||ev.key!=="Enter"||!t.dataset||!t.dataset.gzadd)return;const v=t.value.replace(/\s+/g," ").trim();if(!v)return;t.value="";
  await gzSaveDuties(t.dataset.gzadd,a=>[...a,{id:"z"+Date.now().toString(36),t:v,kind:"ine"}]);});

/* ===== „Načítať zmluvu“ cez Claude: zmluva a dodatky (PDF z dokumentov, nahraté alebo odkaz) → kontrola → uloží sa len vybrané ===== */
function gzOpen(gid,pre){const g=get("grants",gid);if(!g)return;
  aiSource(gid,{title:"Načítať zmluvu",intro:"Claude prečíta zmluvu (aj s dodatkami), prepíše jej znenie po článkoch, vypíše, k čomu sme sa zaviazali, a navrhne údaje grantu.",
    urlLabel:"Odkaz na zmluvu (PDF alebo stránka, napr. Centrálny register zmlúv)",url:"",kind:"zmluva",multi:true,pre,endpoint:"ai/zmluva",wait:"Claude číta zmluvu",
    ok:j=>Array.isArray(j.articles)||Array.isArray(j.duties),done:(j,src,url,box,close)=>gzReview(gid,j,src,box,close)});}
const GZ_F=[["contractNo","Číslo zmluvy","t"],["approved","Schválená suma","n"],["spendFrom","Čerpanie od","d"],["realFrom","Realizácia od","d"],["realTo","Realizácia do","d"],
  ["settleDue","Termín vyúčtovania","d"],["cofinReq","Povinné spolufinancovanie","n"],["shiftPct","Povolený presun medzi položkami (%)","p"]];
function gzReview(gid,j,src,box,close){
  const g=get("grants",gid)||{},F=j.fields||{},isD=v=>/^\d{4}-\d{2}-\d{2}$/.test(String(v||"").trim());
  const arts=(j.articles||[]).filter(a=>a&&String(a.body||a.title||"").trim()).map(a=>({t:String(a.title||"").trim().slice(0,200),body:String(a.body||"")}));
  const have=new Set(gzDuties(g).map(d=>gzNorm(d.t)));
  const duties=(j.duties||[]).filter(d=>d&&String(d.what||"").trim()).map(d=>({t:String(d.what).trim().slice(0,200),due:isD(d.due)?String(d.due).trim():"",when:String(d.when||"").trim().slice(0,160),art:String(d.article||"").trim().slice(0,60),kind:gzKind(d.kind)[0]}))
    .map(d=>Object.assign(d,{dup:have.has(gzNorm(d.t))}));
  const shw=(v,t)=>t==="p"?esc(String(v))+" %":aivShow(v,t==="p"?"n":t);
  const flds=GZ_F.filter(([k,,t])=>{const v=F[k];if(v==null||String(v).trim()==="")return false;return t==="d"?isD(v):t==="t"?true:isFinite(+v);}).map(([k,l,t])=>{const cur=g[k]??"",nv=t==="t"||t==="d"?String(F[k]).trim():+F[k];
    return{k,l,t,cur,nv,same:String(cur)===String(nv),empty:cur===""||cur==null};});
  if(!arts.length&&!duties.length&&!flds.length){box.innerHTML=`<h2 style="margin:0 0 10px">Načítať zmluvu</h2><p style="white-space:normal">Claude v dokumente nenašiel zmluvu.</p><div class="row" style="justify-content:flex-end"><button class="btn" data-a="x">Zavrieť</button></div>`;box.querySelector('[data-a="x"]').onclick=close;return;}
  const old=gzSecs(g).length,chars=arts.reduce((n,a)=>n+a.body.length,0);
  box.innerHTML=`<h2 style="margin:0 0 4px">Skontrolujte načítanú zmluvu</h2><p class="small muted" style="margin:0 0 12px">Zdroj: ${esc(src)}. Uloží sa len to, čo je zaškrtnuté.</p>
    ${arts.length?`<h3 style="margin:0 0 6px">Znenie zmluvy</h3><div class="aivlist"><label class="aivrow"><input type="checkbox" id="gz-arts" checked><span class="aivl">${arts.length} ${arts.length===1?"časť":arts.length<5?"časti":"častí"}</span><span class="aivv">${esc(arts.slice(0,4).map(a=>a.t).join(" · "))}${arts.length>4?" …":""}<small>${chars.toLocaleString("sk-SK")} znakov${old?` – nahradí doterajšie znenie (${old} ${old===1?"časť":old<5?"časti":"častí"})`:""}</small></span></label></div>`:""}
    ${duties.length?`<h3 style="margin:16px 0 6px">Záväzky</h3><p class="small muted" style="margin:0 0 6px">Všetky nové záväzky sa uložia do zoznamu. Zaškrtnuté sa stanú aj úlohami ku grantu${g.lead?` (na starosti: ${esc(personName(g.lead)||"zodpovedný za grant")})`:""}.</p>
      <div class="aivlist">${duties.map((d,i)=>`<label class="aivrow${d.dup?" same":""}"><input type="checkbox" data-zi="${i}" ${d.dup?"disabled":d.due?"checked":""}><span class="aivl">${d.due?esc(fdate(d.due)):esc(d.when||"—")}</span><span class="aivv">${esc(d.t)}<small>${esc(gzKind(d.kind)[1])}${d.art?" · "+esc(d.art):""}${d.due&&d.when&&!d.when.includes(fdate(d.due))?" · "+esc(d.when):""}${d.dup?" · taký záväzok už máte – nepridá sa":""}</small></span></label>`).join("")}</div>`:""}
    ${flds.length?`<h3 style="margin:16px 0 6px">Údaje grantu</h3><div class="aivlist">${flds.map((x,i)=>`<label class="aivrow${x.same?" same":""}"><input type="checkbox" data-fi="${i}" ${x.empty?"checked":""} ${x.same?"disabled":""}><span class="aivl">${esc(x.l)}</span><span class="aivv">${shw(x.nv,x.t)}${x.same?"<small>rovnaké ako teraz</small>":!x.empty?`<small>teraz: ${shw(x.cur,x.t)}</small>`:""}</span></label>`).join("")}</div>`:""}
    <p class="small muted" style="margin:10px 0 0">${aiCost(j.usage,j.model)}</p>
    <div class="row" style="justify-content:flex-end;margin-top:12px"><button class="btn" data-a="x">Zrušiť</button><button class="btn pri" data-a="save">Uložiť</button></div>`;
  box.querySelector('[data-a="x"]').onclick=close;
  box.querySelector('[data-a="save"]').onclick=async()=>{
    const g1=get("grants",gid);if(!g1){close();return;}
    const p={},mk=new Set([...box.querySelectorAll("input[data-zi]:checked")].map(c=>+c.dataset.zi));
    box.querySelectorAll("input[data-fi]:checked").forEach(c=>{const x=flds[+c.dataset.fi];p[x.k]=x.nv;});
    const useArts=!!(box.querySelector("#gz-arts")&&box.querySelector("#gz-arts").checked);
    const nd=duties.filter(d=>!d.dup);
    if(!useArts&&!nd.length&&!Object.keys(p).length){toast("Nič nie je vybrané.");return;}
    box.innerHTML=`<h2 style="margin:0 0 10px">Načítať zmluvu</h2><div class="aivwait"><span class="aivspin" aria-hidden="true"></span><span>Ukladám…</span></div>`;
    const t0=Date.now().toString(36),gx=Object.assign({},g1,p);let nt=0;
    const add2=[];for(const[i,d]of duties.entries()){if(d.dup)continue;const row={id:"z"+t0+i,t:d.t,due:d.due,when:d.when,art:d.art,kind:d.kind};
      if(mk.has(i)){const tid=await gzMakeTask(gx,row);if(tid){row.taskId=tid;nt++;}}add2.push(row);}
    if(useArts)Object.assign(p,{contractSecs:arts.map((a,i)=>({id:"a"+t0+i,t:a.t,body:a.body}))});
    if(add2.length)p.contractDuties=[...gzDuties(get("grants",gid)||g1),...add2];
    p.contractSrc=String(src||"").slice(0,200);p.contractAt=Date.now();
    close();await upd("grants",gid,p);S._gzsel[gid]=add2.length?"zav":useArts&&p.contractSecs.length?"a:"+p.contractSecs[0].id:"zav";render();
    toast([useArts?"znenie zmluvy":"",add2.length?"záväzky: "+add2.length:"",nt?"úlohy: "+nt:"",Object.keys(p).filter(k=>GZ_F.some(f=>f[0]===k)).length?"údaje grantu":""].filter(Boolean).join(", ").replace(/^./,c=>c.toUpperCase())+" – uložené.",5000);};
}
