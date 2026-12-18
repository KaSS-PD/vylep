/* ===== Grant – záložka Žiadosť: editor po častiach formulára (ako Texty podujatia).
   Časti sú v poli grantu appSections [{id,title,hint,limit,body,st}]; od 2.1.13 môže mať časť viac blokov blocks [{id,t,body,limit}] (napr. riadky tabuľky
   „Cieľová skupina“) – vtedy sa body a limit časti nepoužívajú; časť bez blokov je ako doteraz jeden text. Časť sa dá potiahnuť na inú časť a stane sa jej blokom.
   komentáre v kolekcii comments s parent „grants:<id>~<časť>“.
   Doterajšie pole „Text žiadosti“ (g.text) sa ukazuje ako prvá časť a upravuje priamo g.text – nič sa neprevádza ani nemaže.
   Časť programu – plugin ju vloží do app/index.html na miesto riadku //@subor js/sekcie/grant-ziadost.js. Nie je to samostatný skript. ===== */
S._gasel=S._gasel||{};
const GA_LEG="__text";                                   /* časť z doterajšieho poľa „Text žiadosti“ */
const gaList=g=>{const a=Array.isArray(g.appSections)?g.appSections:[];
  return(String(g.text||"").trim()?[{id:GA_LEG,title:"Text žiadosti",hint:"Doterajší text žiadosti (pôvodné pole).",body:g.text,legacy:true}]:[]).concat(a);};
const gaMulti=t=>Array.isArray(t.blocks)&&t.blocks.length>0;
const gaHasText=t=>gaMulti(t)?t.blocks.some(b=>String(b.body||"").trim()):!!String(t.body||"").trim();
const gaSt=t=>t.st||(gaHasText(t)?"rozpracovane":"nezacate");
const gaBw=n=>n===1?"1 blok":n<5?n+" bloky":n+" blokov";
const GA_MV=d=>`<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="${d<0?"M12 19V5M6 11l6-6 6 6":"M12 5v14M6 13l6 6 6-6"}"/></svg>`;
/* bloky časti: nadpis, text, počet znakov a limit pri každom; pod posledným „+ Pridať blok“ */
function gaBlocksHtml(t,k){const B=t.blocks,n=B.length;
  return B.map((b,i)=>{const bk=`${k}|${esc(b.id)}`,lim=+b.limit||0;
    return`<div class="gablk"><div class="gabhead"><input type="text" class="gabttl" data-gab="${bk}|t" value="${esc(b.t||"")}" placeholder="Nadpis bloku (napr. deti do 6 rokov)" maxlength="200" aria-label="Nadpis bloku">
      <div class="row" style="flex:none;gap:2px">${i?`<button type="button" class="tplus" data-gabmv="${bk}|-1" title="Posunúť vyššie" aria-label="Posunúť vyššie">${GA_MV(-1)}</button>`:""}${i<n-1?`<button type="button" class="tplus" data-gabmv="${bk}|1" title="Posunúť nižšie" aria-label="Posunúť nižšie">${GA_MV(1)}</button>`:""}<button type="button" class="tplus" data-gabcopy="${bk}" title="Kopírovať text bloku" aria-label="Kopírovať text bloku">${TXI.copy}</button><button type="button" class="tplus tdel" data-gabdel="${bk}" title="Odstrániť blok" aria-label="Odstrániť blok">${TI.del}</button></div></div>
      <textarea class="txbody gabody gafit" rows="1" data-gab="${bk}|body" placeholder="Text bloku…">${esc(b.body||"")}</textarea>
      <div class="txfoot gabfoot"><span id="gastat-${esc(b.id)}">${gaCount(b)}</span><label style="display:flex;align-items:center;gap:6px">Limit znakov <input type="number" min="0" step="1" data-gab="${bk}|limit" value="${lim||""}" placeholder="—" style="width:92px;padding:3px 8px"></label></div></div>`;}).join("")
    +`<div class="gabadd"><button type="button" class="btn sm" data-gabadd="${k}">+ Pridať blok</button></div>`;}
const gaLen=b=>String(b||"").length;
const gaWords=b=>String(b||"").trim().split(/\s+/).filter(Boolean).length;
const gaCount=(t)=>{const n=gaLen(t.body),lim=+t.limit||0;return`<span class="${lim&&n>lim?"neg":""}">${n.toLocaleString("sk-SK")}${lim?` / ${lim.toLocaleString("sk-SK")}`:""} znakov</span>&nbsp;&nbsp;·&nbsp;&nbsp;${gaWords(t.body)} slov`;};
const GA_DL='<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v11M7 10l5 5 5-5M5 20h14"/></svg>';
const gaKey=(gid,sid)=>`grants:${gid}~${sid}`;
function grantAppTab(g){
  const T=gaList(g),gid=esc(g.id);S._gasel=S._gasel||{};
  const sel=T.find(t=>t.id===S._gasel[g.id])||T[0]||null;
  const list=T.map((t,i)=>{const st=TXST.find(x=>x[0]===gaSt(t))||TXST[0],on=sel&&t.id===sel.id,lim=+t.limit||0,n=gaLen(t.body);
    return`<div class="txi${on?" on":""}" role="button" tabindex="0" data-gasel="${gid}|${esc(t.id)}"${t.legacy?"":` draggable="true" data-gadrag="${gid}|${esc(t.id)}" title="Potiahnutím na inú časť ju do nej presuniete ako blok"`}><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">${TXI.ic[t.legacy?0:2]}</svg><span class="txt"><b>${esc(t.title||"Bez názvu")}</b></span><i class="txdot" style="background:${st[2]}" title="${st[1]}"></i></div>`;}).join("");
  const fu=g.formUrl?(/^https?:/.test(g.formUrl)?g.formUrl:"https://"+g.formUrl):"";
  let main=`<div class="panel txmain"><div class="txhead"><div style="min-width:0;flex:1"><div class="kick">Žiadosť / ${esc(g.name||"Grant")}</div><div class="txtitle" style="font-size:28px;font-weight:600">Žiadosť</div></div></div>
      <div class="empty" style="padding:22px 26px;text-align:left">Sem si rozpíšete žiadosť po častiach tak, ako ich má formulár grantového systému (napr. Popis projektu, Ciele, Cieľové skupiny, Harmonogram). Časti načítate z formulára žiadosti (PDF alebo odkaz) tlačidlom „Načítať žiadosť“ vľavo, alebo ich pridáte ručne.</div></div>`;
  if(sel){const t=sel,st=gaSt(t),sc=(TXST.find(x=>x[0]===st)||TXST[0])[2],k=`${gid}|${esc(t.id)}`,lim=+t.limit||0;
    const C=S.d.comments.filter(c=>c.parent===gaKey(g.id,t.id)).sort((a,b)=>(a.at||0)-(b.at||0));
    main=`<div class="panel txmain"><div class="txhead"><div style="min-width:0;flex:1"><div class="kick" style="display:flex;align-items:center;gap:8px">${t.legacy?"":`<label class="gastdot" title="Stav: ${esc((TXST.find(x=>x[0]===st)||TXST[0])[1])} – kliknutím zmeníte"><i class="txdot" style="background:${sc}"></i><select data-ga="${k}|st" aria-label="Stav časti">${TXST.map(([v,l])=>`<option value="${v}"${v===st?" selected":""}>${l}</option>`).join("")}</select></label>`}<span>Žiadosť / ${esc(g.name||"Grant")}</span></div>${t.legacy?`<div class="txtitle" style="font-size:28px;font-weight:600">${esc(t.title)}</div>`:`<textarea class="txtitle gattl" rows="1" data-ga="${k}|title" aria-label="Názov časti" maxlength="200" placeholder="Názov časti">${esc(t.title||"")}</textarea><textarea class="gahint gafit" rows="1" data-ga="${k}|hint" placeholder="Pokyn z formulára – čo má táto časť obsahovať…" aria-label="Pokyn z formulára">${esc(t.hint||"")}</textarea>`}</div>
      <div class="row" style="flex:none;gap:8px">${t.legacy?"":`<button type="button" class="tplus tdel" data-gadel="${k}" title="Odstrániť časť" aria-label="Odstrániť časť">${TI.del}</button>`}</div></div>
      ${t.legacy?`<div class="txbar"><span class="meta">${esc(t.hint)}</span></div>`:""}
      ${!t.legacy&&matchMedia("(hover:none)").matches&&T.filter(y=>!y.legacy&&y.id!==t.id).length?`<div class="gamove"><select class="linksel" data-gamove="${k}" aria-label="Presunúť do inej časti ako blok" style="margin:0"><option value="">Presunúť do časti…</option>${T.filter(y=>!y.legacy&&y.id!==t.id).map(y=>`<option value="${esc(y.id)}">${esc(y.title||"Bez názvu")}</option>`).join("")}</select></div>`:""}
      ${gaMulti(t)?gaBlocksHtml(t,k):`<div class="txw"><textarea class="txbody gafit" id="ga-body" data-ga="${k}|body" placeholder="Napíšte text tejto časti…">${esc(t.body||"")}</textarea><button type="button" class="tplus txcp" data-gacopy="${k}" title="Kopírovať text" aria-label="Kopírovať text">${TXI.copy}</button></div>
      <div class="txfoot" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap"><span id="gastat">${gaCount(t)}</span>${t.legacy?"":`<label style="display:flex;align-items:center;gap:6px">Limit znakov <input type="number" min="0" step="1" data-ga="${k}|limit" value="${lim||""}" placeholder="—" style="width:92px;padding:3px 8px"></label>`}</div>${t.legacy?"":`<div class="gabadd"><button type="button" class="btn sm" data-gabadd="${k}" title="Rozdeliť časť na viac blokov (napr. riadky tabuľky)">+ Pridať blok</button></div>`}`}</div>
      <div class="panel" style="margin-top:14px"><h3 style="margin-bottom:6px">Komentáre <span class="meta">${C.length||""}</span></h3>
      ${C.map(c=>`<div class="cmt"><div class="h">${avatar(c.by)}<b>${esc(personName(c.by)||"Niekto")}</b><span>${rel(c.at)}</span>${c.by&&c.by===meId()?`<button class="x" style="margin-left:auto" data-gacdel="${esc(c.id)}" title="Zmazať komentár" aria-label="Zmazať komentár">×</button>`:""}</div><p>${esc(c.text)}</p></div>`).join("")}
      <textarea id="ga-cmt" placeholder="Napíšte komentár k tejto časti…" style="margin-top:8px;min-height:60px;width:100%"></textarea>
      <div class="row" style="justify-content:flex-end;margin-top:6px"><button class="btn sm pri" data-gacsend="${k}">Pridať komentár</button></div></div>`;}
  const nOpen=T.filter(t=>!t.legacy&&gaSt(t)!=="hotove").length;   /* od 2.1.12: všetky časti naraz ako hotové */
  const allDone=nOpen?`<button type="button" class="txi txadd" style="margin-top:0" data-gaall="${gid}" title="Označiť všetky časti žiadosti ako hotové"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg><span class="txt"><b>Všetko hotové</b><small>${nOpen===1?"1 časť nie je hotová":nOpen<5?nOpen+" časti nie sú hotové":nOpen+" častí nie je hotových"}</small></span></button>`:"";
  return`<div class="txm"><div class="txlist galist">${list}<div class="gdsep"></div>${allDone}${aiDropBox("ziadost",gid,"Načítať žiadosť","data-aiziadost")}<button type="button" class="gnew aidrop" data-gaadd="${gid}" title="Pridať vlastnú časť žiadosti"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg><b>Pridať časť</b><small>Vlastná časť, ktorú napíšete sami</small></button>${fu?`<a class="txi txadd" style="margin-top:0" href="${esc(fu)}" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg><span class="txt"><b>Žiadosť v grantovom systéme</b></span></a>`:""}</div><div>${main}</div></div>`;
}
/* zápis jednej časti: doterajší text ide do g.text, ostatné do appSections (mení sa len daná časť) */
function gaSave(gid,sid,patch){const g=get("grants",gid);if(!g)return;
  if(sid===GA_LEG){if("body"in patch)return upd("grants",gid,{text:patch.body});return;}
  const a=(Array.isArray(g.appSections)?g.appSections:[]).map(x=>x.id===sid?Object.assign({},x,patch):x);return upd("grants",gid,{appSections:a});}
/* bloky časti: zmena jedného bloku / celého zoznamu blokov */
function gaSetBlocks(gid,sid,fn){const g=get("grants",gid);if(!g)return;let ok=false;
  const a=(Array.isArray(g.appSections)?g.appSections:[]).map(x=>{if(x.id!==sid)return x;const B=fn((x.blocks||[]).map(b=>Object.assign({},b)),x);if(!B)return x;ok=true;return Object.assign({},x,{blocks:B},B.length?{body:"",limit:null}:{});});
  return ok?upd("grants",gid,{appSections:a}):null;}
const gaBid=i=>"b"+Date.now().toString(36)+(i||0);
/* časť → bloky inej časti (potiahnutím alebo výberom na dotykových zariadeniach); komentáre sa presunú s ňou */
async function gaMerge(gid,from,to){const g=get("grants",gid);if(!g||from===to)return;const L=Array.isArray(g.appSections)?g.appSections:[],A=L.find(x=>x.id===from),B=L.find(x=>x.id===to);if(!A||!B)return;
  if(!await ask(`Presunúť časť „${A.title||"Bez názvu"}“ ako blok do časti „${B.title||"Bez názvu"}“?`,"Presunúť"))return;
  const own=gaMulti(B)?B.blocks.map(b=>Object.assign({},b)):(String(B.body||"").trim()?[{id:gaBid(0),t:"",body:B.body,limit:B.limit??null}]:[]);
  const add=gaMulti(A)?A.blocks.map((b,i)=>Object.assign({},b,{t:b.t||(i?"":A.title||"")})):[{id:gaBid(1),t:A.title||"",body:A.body||"",limit:A.limit??null}];
  const nb=Object.assign({},B,{blocks:[...own,...add],body:"",limit:null});
  await upd("grants",gid,{appSections:L.filter(x=>x.id!==from).map(x=>x.id===to?nb:x)});
  S.d.comments.filter(c=>c.parent===gaKey(gid,from)).forEach(c=>upd("comments",c.id,{parent:gaKey(gid,to)}));
  S._gasel[gid]=to;render();toast("Časť je teraz blokom v „"+(B.title||"Bez názvu")+"“.");}
document.addEventListener("input",ev=>{const t=ev.target;if(!t||!t.dataset||!t.dataset.gab)return;const[,,bid,f]=t.dataset.gab.split("|");if(f!=="body")return;
  const st=document.getElementById("gastat-"+bid);if(st)st.innerHTML=gaCount({body:t.value,limit:(t.closest(".gablk").querySelector('[data-gab$="|limit"]')||{}).value});});
document.addEventListener("change",ev=>{const x=ev.target;if(!x||!x.dataset)return;
  if(x.dataset.gamove){const[gid,sid]=x.dataset.gamove.split("|"),to=x.value;x.value="";if(to)gaMerge(gid,sid,to);return;}
  if(!x.dataset.gab)return;const[gid,sid,bid,f]=x.dataset.gab.split("|");let v=x.value;if(f==="limit")v=v===""?null:Math.max(0,Math.round(+v||0));if(f==="t")v=v.replace(/\s+/g," ").trim();
  gaSetBlocks(gid,sid,B=>{const b=B.find(y=>y.id===bid);if(!b||b[f]===v)return null;b[f]=v;return B;});});
document.addEventListener("click",async ev=>{const t=ev.target;if(!t.closest)return;let el;
  if((el=t.closest("[data-gabadd]"))){const[gid,sid]=el.dataset.gabadd.split("|"),nid=gaBid(9);
    await gaSetBlocks(gid,sid,(B,x)=>gaMulti(x)?[...B,{id:nid,t:"",body:"",limit:null}]:[...(String(x.body||"").trim()?[{id:gaBid(0),t:"",body:x.body,limit:x.limit??null}]:[]),{id:nid,t:"",body:"",limit:null}]);
    setTimeout(()=>{const i=document.querySelector(`[data-gab$="|${nid}|t"]`);if(i)i.focus();},60);return;}
  if((el=t.closest("[data-gabmv]"))){const[gid,sid,bid,d]=el.dataset.gabmv.split("|");gaSetBlocks(gid,sid,B=>{const i=B.findIndex(y=>y.id===bid),j=i+(+d);if(i<0||j<0||j>=B.length)return null;const[m]=B.splice(i,1);B.splice(j,0,m);return B;});return;}
  if((el=t.closest("[data-gabdel]"))){const[gid,sid,bid]=el.dataset.gabdel.split("|"),g=get("grants",gid),x=g&&(g.appSections||[]).find(y=>y.id===sid),b=x&&(x.blocks||[]).find(y=>y.id===bid);if(!b)return;
    if((String(b.body||"").trim()||b.t)&&!await ask(`Odstrániť blok${b.t?" „"+b.t+"“":""}${String(b.body||"").trim()?" aj s jeho textom":""}? Toto sa nedá vrátiť.`,"Odstrániť"))return;
    gaSetBlocks(gid,sid,B=>B.filter(y=>y.id!==bid));return;}
  if((el=t.closest("[data-gabcopy]"))){const ta=el.closest(".gablk").querySelector("textarea");try{await navigator.clipboard.writeText(ta?ta.value:"");toast("Text skopírovaný.");}catch(_){toast("Kopírovanie sa nepodarilo.");}return;}
});
/* časť v zozname vľavo sa dá chytiť a pustiť na inú časť – stane sa jej blokom */
(()=>{let gd=null;const at=(ev,s)=>ev.target.closest&&ev.target.closest(s);
  const clear=()=>document.querySelectorAll(".txi.dropt,.txi.dragging").forEach(x=>x.classList.remove("dropt","dragging"));
  document.addEventListener("dragstart",ev=>{const r=at(ev,"[data-gadrag]");if(!r)return;const[gid,sid]=r.dataset.gadrag.split("|");gd={gid,sid};try{ev.dataTransfer.effectAllowed="move";ev.dataTransfer.setData("text/plain",sid);}catch(_){}setTimeout(()=>r.classList.add("dragging"),0);});
  document.addEventListener("dragover",ev=>{if(!gd)return;const r=at(ev,".txi[data-gadrag]");document.querySelectorAll(".txi.dropt").forEach(x=>{if(x!==r)x.classList.remove("dropt");});
    if(r&&r.dataset.gadrag!==gd.gid+"|"+gd.sid){ev.preventDefault();r.classList.add("dropt");}});
  document.addEventListener("drop",ev=>{if(!gd)return;const r=at(ev,".txi[data-gadrag]");if(!r)return;ev.preventDefault();const[gid,to]=r.dataset.gadrag.split("|"),from=gd.sid;gd=null;clear();if(gid&&to!==from)gaMerge(gid,from,to);});
  document.addEventListener("dragend",()=>{gd=null;clear();});
})();
document.addEventListener("keydown",ev=>{const t=ev.target;if(!t||!t.dataset||!t.dataset.gasel||(ev.key!=="Enter"&&ev.key!==" "))return;ev.preventDefault();t.click();});   /* riadok časti nie je tlačidlo – klávesnica ho vyberie rovnako */
/* od 2.1.17: pokyn a texty v Žiadosti majú výšku podľa obsahu (gafit) – krátky text = nízke pole; Enter v pokyne uloží */
new MutationObserver(()=>document.querySelectorAll("textarea.gafit").forEach(el=>{if(!el._fit){el._fit=1;gaFit(el);if(el.classList.contains("gahint"))el.addEventListener("keydown",e=>{if(e.key==="Enter"){e.preventDefault();el.blur();}});}})).observe(document.documentElement,{childList:true,subtree:true});
document.addEventListener("input",ev=>{const t=ev.target;if(t&&t.classList&&t.classList.contains("gafit"))gaFit(t);});
/* dlhý názov časti sa zalomí do viacerých riadkov – výška podľa textu, Enter uloží */
const gaFit=el=>{el.style.height="auto";el.style.height=el.scrollHeight+"px";};
new MutationObserver(()=>document.querySelectorAll("textarea.gattl").forEach(el=>{if(!el._fit){el._fit=1;gaFit(el);el.addEventListener("keydown",e=>{if(e.key==="Enter"){e.preventDefault();el.blur();}});}})).observe(document.documentElement,{childList:true,subtree:true});
window.addEventListener("resize",()=>document.querySelectorAll("textarea.gattl,textarea.gafit").forEach(gaFit));
document.addEventListener("input",ev=>{const t=ev.target;if(t&&t.classList&&t.classList.contains("gattl"))gaFit(t);});
document.addEventListener("input",ev=>{const t=ev.target;if(!t||!t.dataset||!t.dataset.ga)return;const[gid,sid,f]=t.dataset.ga.split("|");if(f!=="body")return;
  const st=document.getElementById("gastat");const g=get("grants",gid);const x=g&&gaList(g).find(y=>y.id===sid);if(st&&x)st.innerHTML=gaCount(Object.assign({},x,{body:t.value}));});
document.addEventListener("change",ev=>{const x=ev.target.closest&&ev.target.closest("[data-ga]");if(!x)return;const[gid,sid,f]=x.dataset.ga.split("|");
  let v=x.value;if(f==="limit")v=v===""?null:Math.max(0,Math.round(+v||0));if(f==="title")v=v.replace(/\s*\n\s*/g," ").trim()||"Bez názvu";if(f==="hint")v=v.replace(/\s*\n\s*/g," ").trim();gaSave(gid,sid,{[f]:v});});
document.addEventListener("click",async ev=>{const t=ev.target;if(!t.closest)return;let el;
  if((el=t.closest("[data-gasel]"))){const[gid,sid]=el.dataset.gasel.split("|");S._gasel[gid]=sid;render();return;}
  if((el=t.closest("[data-gaall]"))){const g=get("grants",el.dataset.gaall);if(!g)return;const n=(g.appSections||[]).filter(x=>gaSt(x)!=="hotove").length;if(!n)return;
    if(!await ask(`Označiť ${n===1?"1 časť":n<5?n+" časti":n+" častí"} žiadosti ako hotové?`,"Označiť"))return;
    await upd("grants",g.id,{appSections:(g.appSections||[]).map(x=>gaSt(x)==="hotove"?x:Object.assign({},x,{st:"hotove"}))});toast("Všetky časti sú hotové.");return;}
  if((el=t.closest("[data-gaadd]"))){const g=get("grants",el.dataset.gaadd);if(!g)return;const nid="s"+Date.now().toString(36);S._gasel[g.id]=nid;
    await upd("grants",g.id,{appSections:[...(Array.isArray(g.appSections)?g.appSections:[]),{id:nid,title:"Nová časť",hint:"",limit:null,body:""}]});
    setTimeout(()=>{const i=document.querySelector(`[data-ga$="|${nid}|title"]`);if(i){i.focus();i.select();}},60);return;}
  if((el=t.closest("[data-gadel]"))){const[gid,sid]=el.dataset.gadel.split("|"),g=get("grants",gid);if(!g)return;const x=(g.appSections||[]).find(y=>y.id===sid);if(!x)return;
    if(!await ask(`Odstrániť časť „${x.title||"Bez názvu"}“${String(x.body||"").trim()?" aj s jej textom":""}? Toto sa nedá vrátiť.`,"Odstrániť"))return;
    await upd("grants",gid,{appSections:(g.appSections||[]).filter(y=>y.id!==sid)});return;}
  if((el=t.closest("[data-gacopy]"))){const[gid,sid]=el.dataset.gacopy.split("|"),g=get("grants",gid),x=g&&gaList(g).find(y=>y.id===sid);if(!x)return;
    const ta=document.getElementById("ga-body");const txt=ta?ta.value:x.body||"";try{await navigator.clipboard.writeText(txt);toast("Text skopírovaný.");}catch(_){toast("Kopírovanie sa nepodarilo.");}return;}
  if((el=t.closest("[data-gacsend]"))){const[gid,sid]=el.dataset.gacsend.split("|");const ta=document.getElementById("ga-cmt");const txt=ta&&ta.value.trim();if(!txt)return;
    if(await add("comments",{parent:gaKey(gid,sid),text:txt,by:meId()||"",at:Date.now()}))ta.value="";return;}
  if((el=t.closest("[data-gacdel]"))){if(await ask("Zmazať komentár?","Zmazať"))del("comments",el.dataset.gacdel);return;}
});
/* ===== „Načítať žiadosť“ cez Claude: formulár (PDF / odkaz) → navrhnuté časti → pridajú sa len vybrané nové časti.
   Existujúce časti sa nikdy nemenia ani nemažú; časť s rovnakým názvom sa nepridá druhýkrát. ===== */
function gaiOpen(gid,pre){const g=get("grants",gid);if(!g)return;
  aiSource(gid,{title:"Načítať žiadosť",intro:"Claude prečíta formulár žiadosti (vzor z grantového systému alebo vyplnenú žiadosť) a pripraví jeho časti s pokynmi a limitmi znakov; ak je žiadosť vyplnená, prevezme aj text.",
    urlLabel:"Odkaz na formulár žiadosti (PDF alebo stránka)",url:"",kind:"ziadost",pre,endpoint:"ai/ziadost",wait:"Claude číta formulár žiadosti",ok:j=>Array.isArray(j.sections),done:(j,src,url,box,close)=>gaiReview(gid,j,src,box,close)});}
function gaiReview(gid,j,src,box,close){
  const nt=t=>String(t||"").toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g,"").replace(/[^a-z0-9]+/g," ").trim();
  const g=get("grants",gid)||{},have=new Set(gaList(g).map(t=>nt(t.title)));
  const lim=v=>v!=null&&Number.isFinite(+v)&&+v>0?Math.round(+v):null;
  const rows=(j.sections||[]).filter(x=>x&&String(x.title||"").trim()).map(x=>{const bl=(Array.isArray(x.blocks)?x.blocks:[]).filter(b=>b&&(String(b.title||"").trim()||String(b.body||"").trim())).map(b=>({t:String(b.title||"").trim().slice(0,200),body:String(b.body||""),limit:lim(b.limit)}));
    const one=bl.length===1&&!String(x.body||"").trim();
    return{title:String(x.title).trim().slice(0,120),hint:String(x.hint||"").trim(),limit:one?bl[0].limit??lim(x.limit):lim(x.limit),body:one?bl[0].body:String(x.body||""),blocks:bl.length>1?bl:[],dup:have.has(nt(x.title))};});
  const txt=x=>x.body+x.blocks.map(b=>b.body).join("");
  const fin=h=>{box.innerHTML=`<h2 style="margin:0 0 10px">Načítať žiadosť</h2><p style="white-space:normal">${h}</p><div class="row" style="justify-content:flex-end"><button class="btn" data-a="x">Zavrieť</button></div>`;box.querySelector('[data-a="x"]').onclick=close;};
  if(!rows.length)return fin("Claude vo formulári nenašiel žiadne časti, do ktorých sa píše text.");
  box.innerHTML=`<h2 style="margin:0 0 4px">Skontrolujte časti žiadosti</h2><p class="small muted" style="margin:0 0 10px">Zdroj: ${esc(src)}. Zaškrtnuté časti sa pridajú na koniec žiadosti. Časti, ktoré už máte, sa nezmenia.</p>
    <div class="aivlist">${rows.map((x,i)=>`<label class="aivrow${x.dup?" same":""}"><input type="checkbox" data-i="${i}" ${x.dup?"disabled":"checked"}><span class="aivl">${esc(x.title)}</span><span class="aivv">${x.hint?`<span class="aivtx">${esc(x.hint)}</span>`:'<span class="muted">bez pokynu</span>'}<small>${x.dup?"takú časť už máte – nezmení sa":[x.blocks.length?gaBw(x.blocks.length)+": "+x.blocks.map(b=>b.t||"bez nadpisu").join(", "):x.limit?`limit ${x.limit.toLocaleString("sk-SK")} znakov`:"bez limitu",txt(x).trim()?`s textom (${txt(x).length.toLocaleString("sk-SK")} znakov)`:""].filter(Boolean).join(" · ")}</small></span></label>`).join("")}</div>
    ${rows.some(x=>txt(x).trim())?`<label class="aivpick" style="margin-top:10px"><input type="checkbox" id="gai-done" ${rows.filter(x=>txt(x).trim()).length*2>=rows.length?"checked":""}> Žiadosť je už podaná – označiť pridané časti ako hotové</label>`:""}
    <p class="small muted" style="margin:10px 0 0">${aiCost(j.usage,j.model)}</p>
    <div class="row" style="justify-content:flex-end;margin-top:12px"><button class="btn" data-a="x">Zrušiť</button><button class="btn pri" data-a="save">Pridať vybrané</button></div>`;
  box.querySelector('[data-a="x"]').onclick=close;
  box.querySelector('[data-a="save"]').onclick=async()=>{
    const pick=[...box.querySelectorAll("input[data-i]:checked")].map(c=>rows[+c.dataset.i]);
    if(!pick.length){toast("Nič nie je vybrané.");return;}
    const g1=get("grants",gid);if(!g1){close();return;}const t0=Date.now().toString(36);
    const fin=!!(box.querySelector("#gai-done")&&box.querySelector("#gai-done").checked);
    const add=pick.map((x,i)=>Object.assign({id:"s"+t0+i,title:x.title,hint:x.hint,limit:x.blocks.length?null:x.limit,body:x.blocks.length?"":x.body},x.blocks.length?{blocks:x.blocks.map((b,n)=>Object.assign({id:"b"+t0+i+"_"+n},b))}:{},fin?{st:"hotove"}:{}));
    close();await upd("grants",gid,{appSections:[...(Array.isArray(g1.appSections)?g1.appSections:[]),...add]});toast("Pridané časti: "+add.length+".");};
}
document.addEventListener("click",ev=>{const b=ev.target.closest&&ev.target.closest("[data-aiziadost]");if(b){ev.preventDefault();gaiOpen(b.dataset.aiziadost);}});
