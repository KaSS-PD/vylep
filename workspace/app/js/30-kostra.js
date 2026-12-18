/* ===== Kostra aplikácie: navigácia a adresa (go), vykreslenie stránky (render), ľavé menu, dolná lišta, spoločné kliknutia a klávesy, menu + Nové, ťahanie kariet.
   Časť spoločného programu – plugin ju vloží do app/index.html na miesto riadku //@subor js/30-kostra.js. Nie je to samostatný skript. ===== */
/* ================= navigation ================= */
function go(view,id,isBack){
  id=id||null;
  if(!accView(view)){view="prehlad";id=null;}
  {const ce={projekt:"projects",grant:"grants",podujatie:"events"}[view],r=ce&&id?get(ce,id):null;if(r&&r._stub){toast("Tento záznam je mimo vášho prístupu – vidíte len jeho názov.");return;}}   /* oblasť bez prístupu – server dáta aj tak neposiela */
  if(!isBack&&(S.view!==view||S.id!==id)){S.hist=S.hist||[];S.hist.push({view:S.view,id:S.id});if(S.hist.length>50)S.hist.shift();try{history.pushState({n:S.hist.length},"");}catch(_){}}
  S.view=view;S.id=id;closeSide();
  try{const u=urlFor(ACT[view]||view);if(curUrl()!==u.replace(/\/$/,""))history.replaceState(history.state,"",u);}catch(_){}
  if(view!=="projekt"&&view!=="grant"&&view!=="podujatie")closeDrawer();
  render();const m=$("#main");if(m)m.scrollTop=0;
}
function goBack(){
  if(DW){closeDrawer();return;}
  const h=(S.hist||[]).pop();if(h)go(h.view,h.id,true);else if(S.view!=="prehlad")go("prehlad",null,true);
}
const URLB=(window.KASSP&&window.KASSP.base)||"";
const urlFor=k=>k==="prehlad"?(URLB?URLB+"/":"#/"):(URLB?URLB+"/"+k:"#/"+k);   /* Prehľad = len /priestor/ (od 2.0.50) */
const curUrl=()=>URLB?location.pathname.replace(/\/$/,""):location.hash;
const hashView=()=>{let k="";if(URLB){const r=location.pathname.slice(URLB.length).replace(/^\/+|\/+$/g,"").split("/")[0];k=r||(location.hash||"").replace(/^#\/?/,"").split("/")[0];}else k=(location.hash||"").replace(/^#\/?/,"").split("/")[0];return NAV.some(n=>n!=="-"&&n[0]===k)?k:"";};
window.addEventListener("popstate",()=>{
  const hv=hashView(),h=(S.hist||[]);const last=h[h.length-1],lastSec=last&&(ACT[last.view]||last.view);
  if(!DW&&hv&&hv!==(ACT[S.view]||S.view)&&hv!==lastSec){go(hv);return;}
  if(h.length||DW)goBack();});
function navBar(){
  const sec=ACT[S.view]||S.view,secL=(NAV.find(n=>n!=="-"&&n[0]===sec)||[0,""])[1];
  const ent={projekt:"projects",grant:"grants",podujatie:"events"}[S.view];const r=ent&&get(ent,S.id);
  const can=(S.hist||[]).length||S.view!=="prehlad";
  return`<div class="navbar"><button class="nb-back" data-back ${can?"":"disabled"} aria-label="Späť" title="Späť (Alt+←)"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg></button>
  <nav class="nb-path" aria-label="Kde som">${r?`<button data-go="${sec}">${esc(secL)}</button><span>/</span><b>${esc(ttl(ent,r))}</b>`:`<b>${esc(secL||"Prehľad")}</b>`}</nav></div>`;
}
function openRec(e,id){
  if(e==="invg")return invGroupOpen(decodeURIComponent(id));   /* Inventár: karta veci (skupina rovnakých kusov) */
  if(e==="pk"){const[a,b]=String(id).split("~");return pkOpen(a,b);}   /* zadanie podkladu podujatia */
  if(e==="mkt"){const[a,b]=String(id).split("~");return mkOpen(a,b);}   /* položka marketingu podujatia (z Kalendára) */
  {const r=get(e,id);if(r&&r._stub){toast("Tento záznam je mimo vášho prístupu – vidíte len jeho názov.");return;}}
  if(e==="prog"&&drOpen(id))return;   /* dielo / bod programu: záložka Dramaturgia jeho podujatia */
  if(e==="zab")return zbOpenEvent(id);   /* zabezpečenie: záložka Zabezpečenie jeho podujatia, karta záznamu */
  if(e==="projects")return go("projekt",id);
  if(e==="grants")return go("grant",id);
  if(e==="events")return go("podujatie",id);
  openDrawer(e,id);
}
async function create(e,defs,opts){
  const base={};
  if(e==="tasks")Object.assign(base,{status:"inbox",priority:"normalne",org:"kass"});
  if(e==="ledger")Object.assign(base,{type:"vydavok",account:"banka",date:today(),state:"kryte",paid:true});
  if(e==="projects")Object.assign(base,{status:"priprava",color:COLORS[S.d.projects.length%COLORS.length]});
  if(e==="grants")Object.assign(base,{status:"napad",checklist:GRANT_CL.map(t=>({t,d:false}))});
  if(e==="events")Object.assign(base,{status:"priprava"});
  if(e==="prog")Object.assign(base,{status:"nevybavene",kind:"dielo",day:"oba"});
  if(e==="contacts")Object.assign(base,{ctype:"osoba"});
  if(e==="invTech")Object.assign(base,{state:"ok",cat:"vlastne"});
  if(e==="invMoves"){Object.assign(base,{date:today(),qty:1,pay:"hotovost",handover:"odovzdane"});const it=defs&&defs.itemId?get("invItems",defs.itemId):null;if(it&&+it.price)base.amount=+it.price;}
  const data=Object.assign(base,defs||{});
  if(!(ENT[e].title in data))data[ENT[e].title]="";
  const id=await add(e,data);
  if(id)openDrawer(e,id,true);
  return id;
}

/* ================= shell render ================= */
const ICON={
  prehlad:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>',
  kalendar:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>',
  ulohy:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 6h11M9 12h11M9 18h11"/><path d="m3.5 6 1.2 1.2L7 5M3.5 12l1.2 1.2L7 11M3.5 18l1.2 1.2L7 17"/></svg>',
  projekty:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>',
  granty:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/></svg>',
  podujatia:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M5.6 18.4l2.1-2.1M16.3 7.7l2.1-2.1"/><circle cx="12" cy="12" r="3"/></svg>',
  financie:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19V9M10 19V5M16 19v-7M22 19H2"/></svg>',
  kontakty:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5M16 4.5a3.5 3.5 0 0 1 0 7M18 14.6c1.9.7 3.1 2.5 3.5 5.4"/></svg>',
  inventar:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="m3 7.5 9 4.5 9-4.5M12 12v9"/></svg>',
  nastavenia:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>',
  zabezpecenie:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z"/><path d="m9 12 2 2 4-4"/></svg>',
  menu:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 7h16M4 12h16M4 17h16"/></svg>'
};
const NAV=[["prehlad","Prehľad"],["kalendar","Kalendár"],["ulohy","Úlohy"],"-",["podujatia","Podujatia"],"-",["kontakty","Kontakty"]];   /* KaSS: projekty, granty, financie a inventár sú vypnuté (kód ostal) */   /* Nastavenia sú od 1.94.0 vo WordPresse (KaSS → Nastavenia) */
const ACT={projekt:"projekty",grant:"granty",podujatie:"podujatia"};

function render(){
  renderSide();renderBottom();
  const v=$("#view");
  const ae=document.activeElement,fid=ae&&v.contains(ae)&&ae.id?ae.id:null,sel=fid&&ae.selectionStart!=null?[ae.selectionStart,ae.selectionEnd]:null;
  const fval=fid&&ae.dataset&&(ae.dataset.zb!==undefined||ae.dataset.keep!==undefined)&&ae.type!=="checkbox"?ae.value:null;   /* rozpísaný text v poli (data-zb, data-keep) prežije prekreslenie stránky */
  if(S.loading){v.innerHTML=`<div class="empty">Načítavam dáta tímu…</div>`;return;}
  const notice=!S.live?`<div class="notice">Aplikácia sa nespojila s databázou – zmeny sa neuložia. Obnovte stránku; ak to nepomôže, odhláste sa a znova prihláste do WordPressu.</div>`
    :(S.readOnly?`<div class="notice">Máte prístup len na čítanie. Ak potrebujete upravovať, požiadajte správcu webu o rolu „Tím KaSS“.</div>`:"");
  if(!S.ctFix&&!S.readOnly&&S.live){S.ctFix=true;const miss=S.d.contacts.filter(c=>!c.ctype),vol=S.d.contacts.filter(c=>c.tags==null&&(c.volunteer===true||(c.volunteer==null&&c.role==="dobrovolnik"))),orgm=S.d.contacts.filter(c=>c.orgId&&c.orgIds==null),orgByName=(()=>{const k=v=>String(v||"").trim().replace(/\s+/g," ").toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g,""),m={};S.d.contacts.filter(c=>c.ctype&&c.ctype!=="osoba").forEach(c=>{const a=k(c.name);if(a)(m[a]=m[a]||[]).push(c.id);});return S.d.contacts.filter(c=>c.org&&!orgList(c).length).map(c=>({c,ids:m[k(c.org)]||[]})).filter(x=>x.ids.length===1);})();if(miss.length||vol.length||orgm.length||orgByName.length)setTimeout(()=>{orgByName.forEach(({c,ids})=>upd("contacts",c.id,{orgIds:ids,org:""}));orgm.forEach(c=>upd("contacts",c.id,{orgIds:[c.orgId],orgId:""}));miss.forEach(c=>upd("contacts",c.id,{ctype:"osoba"}));vol.forEach(c=>upd("contacts",c.id,{tags:["dobrovolnik"],volunteer:null}));},0);}
  const f=VIEWS[S.view]||VIEWS.prehlad;
  v.innerHTML=navBar()+notice+f();
  if(fid){const el=document.getElementById(fid);if(el){if(fval!==null&&el.value!==fval)el.value=fval;el.focus();if(sel&&el.setSelectionRange)try{el.setSelectionRange(sel[0],sel[1]);}catch(_){}}}
  bindView();renderPdfThumbs(v);accSweep();evAutoDone();accLockView();accBlur(document.getElementById("view"));accBlur(document.getElementById("side"));
  if(DW)drawerRefresh();else if(S.invG)invGroupRefresh();
}
function colSide(){try{return localStorage.getItem("kassp_sidecol")==="1";}catch(_){return false;}}
function applySideCol(){const a=document.querySelector(".app");if(a)a.classList.toggle("sidecolp",colSide());}
function renderSide(){applySideCol();
  const act=ACT[S.view]||S.view;
  const myOpen=S.d.tasks.filter(t=>!isDone(t)&&isMine(t.assignee)).length;
  /* KaSS: v bočnej lište pod menu najbližšie podujatia (nezrealizované a nezrušené, od dneška, najviac 8) */
  const td0=today(),upEv=S.d.events.filter(e=>!["zrealizovane","zrusene"].includes(e.status)&&(!e.date||(e.dateTo||e.date)>=td0)).sort((a,b)=>(a.date||"9999")<(b.date||"9999")?-1:1).slice(0,8);
  const evNav=upEv.length?`<div class="nav evnav"><div class="sep"></div><div class="navh nl">Najbližšie podujatia</div>${upEv.map(e=>`<button data-open="events:${esc(e.id)}" title="${esc(e.name||"Podujatie")}" ${S.view==="podujatie"&&S.id===e.id?'aria-current="page"':""}><i class="dot" style="background:${optC("estat",e.status)}"></i><span class="nl"><span class="evn">${esc(e.name||"Podujatie")}</span><span class="evd">${e.date?fdateS(e.date):"bez dátumu"}</span></span></button>`).join("")}</div>`:"";
  const me=S.me;
  $("#side").innerHTML=`
  <div class="brand"><span class="bmark"><b class="logo-k" aria-hidden="true">K</b></span><div class="btxt"><b>KaSS</b><span>Workspace</span></div></div>
  <div class="sidetools"><button class="btn pri" data-new title="Nové" aria-label="Nové">+<span class="nl">&nbsp;Nové</span></button><button class="btn srch" data-search title="Hľadať (Ctrl+K)" aria-label="Hľadať"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/></svg></button></div>
  <div class="nav">${NAV.filter(n=>n==="-"||accView(n[0])).filter((n,i,a)=>n!=="-"||(i&&a[i-1]!=="-"&&a.slice(i+1).some(x=>x!=="-"))).map(n=>n==="-"?'<div class="sep"></div>':`<button data-go="${n[0]}" ${act===n[0]?'aria-current="page"':""}>${ICON[n[0]]}<span class="nl">${n[1]}</span>${n[0]==="ulohy"&&myOpen?`<span class="n">${myOpen}</span>`:""}</button>`).join("")}</div>${evNav}
  <button type="button" class="sidecol" data-sidecol title="${colSide()?"Rozbaliť menu":"Zbaliť menu"}" aria-label="${colSide()?"Rozbaliť menu":"Zbaliť menu"}"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="${colSide()?"M9 6l6 6-6 6":"M15 6l-6 6 6 6"}"/></svg><span class="nl">Zbaliť menu</span></button>
  <div class="who">${me&&me.avatarUrl?`<img class="av" alt="" src="${esc(me.avatarUrl)}">`:""}<span>${esc((me&&me.name)||"Neprihlásený")}${S.readOnly?" (len čítanie)":""}</span></div>`;
}
function renderBottom(){
  const act=ACT[S.view]||S.view;
  $("#bottom").innerHTML=[["prehlad","Prehľad"],["ulohy","Úlohy"],["kalendar","Kalendár"],["podujatia","Podujatia"]].filter(([k])=>accView(k)).map(([k,l])=>`<button data-go="${k}" ${act===k?'aria-current="page"':""}>${ICON[k]}${l}</button>`).join("")+`<button data-menu>${ICON.menu}Menu</button>`;
}
function openSide(){$("#side").classList.add("open");$("#sidescrim").hidden=false;}
function closeSide(){const s=$("#side");if(s)s.classList.remove("open");const c=$("#sidescrim");if(c)c.hidden=true;}

/* ================= global events ================= */
document.addEventListener("click",e=>{
  const t=e.target;
  const q=s=>t.closest(s);
  let el;
  {const m=$("#newmenu");if(m&&m.dataset.for&&!q("#newmenu")&&!q("[data-stpick]"))closeNewMenu();}   /* ponuka stavov sa zatvorí pri kliknutí kamkoľvek inam (aj na tlačidlo, ktoré má vlastnú akciu) */
  if((el=q("[data-stpick]"))){e.stopPropagation();const open=$("#newmenu");if(open&&open.dataset.for===el.dataset.stpick){closeNewMenu();return;}stMenu(el);return;}
  if((el=q("[data-stset]"))){e.stopPropagation();const[k,id,v]=el.dataset.stset.split(":");closeNewMenu();const r=get(k,id);if(r&&r.status!==v)upd(k,id,{status:v});return;}
  if((el=q("[data-ck-toggle]"))){e.stopPropagation();toggleCheck(el.dataset.ckToggle,+el.dataset.i);return;}
  if((el=q("[data-lpaid]"))){e.stopPropagation();const l=get("ledger",el.dataset.lpaid);if(l)upd("ledger",l.id,{paid:l.paid===false});return;}
  if((el=q("[data-done]"))){e.stopPropagation();const tk=get("tasks",el.dataset.done);if(tk)upd("tasks",tk.id,{status:isDone(tk)?"tyzden":"hotove",doneAt:isDone(tk)?null:Date.now()});return;}
  if(q("select"))return;
  if((el=q("[data-pdel]"))){e.stopPropagation();ask("Odobrať zo spolupráce?","Odobrať").then(ok=>{if(ok)del("partnerships",el.dataset.pdel);});return;}
  if((el=q("[data-pnew]"))){e.stopPropagation();const evId=el.dataset.pnew;(async()=>{const cid=await add("contacts",{name:"",ctype:"organizacia",role:"partner"});if(cid){await add("partnerships",{eventId:evId,contactId:cid,state:"oslovit"});openDrawer("contacts",cid,true);}})();return;}
  if((el=q("[data-unlink]"))){e.stopPropagation();const[a,b]=el.dataset.unlink.split("|");const[e1,i1]=a.split(":"),[t1,i2]=b.split(":");link(e1,i1,t1,i2,false);return;}
  if((el=q("[data-linknew]"))){e.stopPropagation();const[a,t1]=el.dataset.linknew.split("|");const[e1,i1]=a.split(":");linkNew(e1,i1,t1);return;}
  if(q("[data-back]")){goBack();return;}
  if((el=q("[data-go]"))){e.preventDefault();go(el.dataset.go,el.dataset.id);return;}
  if((el=q("[data-open]"))){if(q("a,select,input"))return;const[k,id]=el.dataset.open.split(":");openRec(k,id);return;}
  if((el=q("[data-peek]"))){const[k,id]=el.dataset.peek.split(":");openDrawer(k,id);return;}
  if((el=q("[data-create]"))){let defs={};try{defs=JSON.parse(el.dataset.defs||"{}");}catch(_){}closeNewMenu();create(el.dataset.create,defs);return;}
  if(q("[data-sidecol]")){try{localStorage.setItem("kassp_sidecol",colSide()?"0":"1");}catch(_){}renderSide();return;}
  if(q("[data-new]")){e.stopPropagation();newMenu(q("[data-new]"));return;}
  if(q("[data-search]")){closeSide();openSearch();return;}
  if(q("[data-menu]")){openSide();return;}
  if(q("[data-export]")){exportCsv(q("[data-export]").dataset.export,q("[data-export]").dataset.id);return;}
  if(!q(".newmenu"))closeNewMenu();
});
document.addEventListener("keydown",e=>{
  if((e.metaKey||e.ctrlKey)&&e.key.toLowerCase()==="k"){e.preventDefault();openSearch();}
  else if(e.key==="Escape"){if($("#layer2").innerHTML)return;if($("#layer").innerHTML){$("#layer").innerHTML="";return;}if(DW)closeDrawer();closeNewMenu();closeSide();}
});
function newMenu(anchor){
  if(ACC&&!["tasks","events","contacts"].some(accEdit))return;
  closeNewMenu();const r=anchor.getBoundingClientRect();
  const m=document.createElement("div");m.className="newmenu";m.id="newmenu";
  m.style.left=Math.min(r.left,innerWidth-220)+"px";m.style.top=(r.bottom+6)+"px";m.style.position="fixed";
  m.innerHTML=[["tasks","Úloha"],["events","Podujatie"],["contacts","Kontakt"]].filter(([k])=>accEdit(k)).map(([k,l])=>`<button data-create="${k}">${l}</button>`).join("");
  document.body.appendChild(m);m.querySelector("button").focus();
}
function closeNewMenu(){const m=$("#newmenu");if(m)m.remove();document.querySelectorAll('[data-stpick][aria-expanded="true"]').forEach(x=>x.removeAttribute("aria-expanded"));}
/* ponuka stavov pod štítkom stavu (rovnaká plávajúca ponuka ako „+ Nové“); vybraný stav sa hneď uloží */
function stMenu(anchor){
  closeNewMenu();const[k,id,o]=anchor.dataset.stpick.split(":");const r=get(k,id);if(!r)return;
  const m=document.createElement("div");m.className="newmenu stmenu";m.id="newmenu";m.dataset.for=anchor.dataset.stpick;m.setAttribute("role","menu");m.style.position="fixed";
  m.innerHTML=(OPT[o]||[]).map(([v,l,c])=>`<button type="button" role="menuitemradio" aria-checked="${r.status===v}" data-stset="${k}:${esc(id)}:${v}"><i style="background:${c}"></i>${esc(l)}</button>`).join("");
  document.body.appendChild(m);const a=anchor.getBoundingClientRect(),w=m.offsetWidth,h=m.offsetHeight;
  m.style.left=Math.max(8,Math.min(a.right-w,innerWidth-w-8))+"px";m.style.top=(a.bottom+6+h>innerHeight-8&&a.top-6-h>8?a.top-6-h:a.bottom+6)+"px";
  (m.querySelector('[aria-checked="true"]')||m.querySelector("button")).focus({preventScroll:true});
  anchor.setAttribute("aria-expanded","true");
  m.addEventListener("keydown",ev=>{if(ev.key==="Escape"){ev.stopPropagation();closeNewMenu();anchor.focus();return;}if(ev.key!=="ArrowDown"&&ev.key!=="ArrowUp")return;ev.preventDefault();const b=[...m.querySelectorAll("button")],i=b.indexOf(document.activeElement);b[(i+(ev.key==="ArrowDown"?1:b.length-1))%b.length].focus();});
}
addEventListener("scroll",()=>{const m=$("#newmenu");if(m&&m.dataset.for)closeNewMenu();},true);

/* drag & drop (boards) */
function bindDnD(root){
  root.querySelectorAll("[data-drag]").forEach(c=>c.ondragstart=ev=>{ev.dataTransfer.setData("text/plain",c.dataset.drag);});
  root.querySelectorAll("[data-drop]").forEach(col=>{
    col.ondragover=ev=>{ev.preventDefault();col.classList.add("drop");};
    col.ondragleave=()=>col.classList.remove("drop");
    col.ondrop=ev=>{ev.preventDefault();col.classList.remove("drop");
      const[k,id]=ev.dataTransfer.getData("text/plain").split(":");const[e2,f,v]=col.dataset.drop.split(":");
      if(k!==e2)return;const r=get(k,id);if(!r||r[f]===v)return;
      const patch={[f]:v};if(k==="tasks"&&v==="hotove")patch.doneAt=Date.now();upd(k,id,patch);};
  });
}
