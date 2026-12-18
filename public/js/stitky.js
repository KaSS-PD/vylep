/* Štítky galéria – štítky k dielam pre Galériu Imricha Vysočana (A4, 2 × 7, 105 × 42 mm).
 * Prenesené z Tomášovho nástroja „Štítky Galéria Vysočana“. Dáta: window.KASSStitky. */
(function(){
'use strict';
const D = window.KASSStitky || {};
const LOGO = D.logo || '';
const LOGO_AR = 1.50701;
const SAMPLE = "Emília JAKUBISOVÁ\nZÁMOCKÉ DIVADLO\n2009, akryl na plátne\n\nEmília JAKUBISOVÁ\nNAŠA LEHOTA POD\nVTÁČNIKOM [15]\n2010, maľba na plátne\n\nImrich VYSOČAN\nV KABINETE I.\n1965, olej na plátne";
const P = {LW:297.64, LH:119.06, TX:24.09, TW:189.92, YW:193.0, ABL:37.66, TBL:58.4, YBL:96.66, TMAX:79.93, LT:49.05, LWD:58.68, LR:18.43, ASC:1923/2048, CAP:1465/2048, SHIFT:8.5, UPOS:261/2048};
const $ = id => document.getElementById('ks-'+id);
const fonts = {R:null, B:null};
let ctx = document.createElement('canvas').getContext('2d');

// ---------- storage ----------
function lsGet(k){try{return localStorage.getItem(k)}catch(e){return null}}
function lsSet(k,v){try{localStorage.setItem(k,v)}catch(e){}}

// ---------- parsing ----------
const isYear = s => /^(\d{4}(\s*[–-]\s*\d{2,4})?|nedat\w*|n\.?\s?d\.?)$/i.test(s);
function fmtAuthor(a){
  a=a.replace(/\s+/g,' ').trim(); if(!a) return '';
  const w=a.split(' '); const last=w.pop();
  return (w.length? w.join(' ')+' ':'') + last.toLocaleUpperCase('sk');
}
function fmtTech(t){t=t.replace(/\s+/g,' ').trim().replace(/\bplatne\b/g,'plátne').replace(/[.;,]$/,''); return t? t[0].toLocaleLowerCase('sk')+t.slice(1):''}
function fmtYear(y){y=y.trim(); return /^nedat/i.test(y)?'nedatované':y}
function parseLegacy(text, defAuthor){
  const out=[];
  for(let raw of text.split(/\r?\n/)){
    const line=raw.trim(); if(!line||/:\s*$/.test(line)) continue;
    let cells;
    if(raw.includes('\t')) cells=raw.split('\t');
    else if(line.includes(';')) cells=line.split(';');
    else if(line.includes('|')) cells=line.split('|');
    else {
      const m=line.match(/^(.+?):\s+(.+?)\s+(\d{4}|nedat\S*)\s*,\s*(.+)$/i);
      if(m){out.push({a:fmtAuthor(m[1]),t:m[2],y:fmtYear(m[3]),m:fmtTech(m[4])});continue}
      const m2=line.match(/^(.+?)\s+(\d{4}|nedat\S*)\s*,\s*(.+)$/i);
      if(m2){out.push({a:fmtAuthor(defAuthor),t:m2[1],y:fmtYear(m2[2]),m:fmtTech(m2[3])});continue}
      out.push({a:fmtAuthor(defAuthor),t:line,y:'',m:''});continue;
    }
    cells=cells.map(c=>c.replace(/\s+/g,' ').trim()).filter(c=>c!=='');
    cells=cells.filter(c=>!(c.length<=10&&/\d/.test(c)&&!isYear(c)&&(c.match(/\p{L}/gu)||[]).length<3) && !/\d\s*[x×X]\s*\d|\bcm\b/.test(c));
    if(!cells.length || cells.some(c=>/^(názov|nazov|p\.\s?č|rok vzniku|technika)/i.test(c))) continue;
    let yi=cells.findIndex(isYear), a='',t='',y='',m='';
    if(yi>=0){y=cells[yi];const pre=cells.slice(0,yi);m=cells.slice(yi+1).join(', ');
      if(pre.length>=2){a=pre[0];t=pre.slice(1).join(' ')} else t=pre[0]||'';}
    else if(cells.length>=4){[a,t,y,m]=cells} else {[t,y,m]=cells}
    out.push({a:fmtAuthor(a||defAuthor),t:t||'',y:fmtYear(y||''),m:fmtTech(m||'')});
  }
  return out.map(o=>({...o,t:o.t.replace(/\s+/g,' ').trim()}));
}

// ---------- layout ----------
const FAM = '"TrebL","Trebuchet MS"', FAMH = "'TrebL','Trebuchet MS'";
function measure(txt,size,bold){ctx.font=(bold?'bold ':'')+size+'px '+FAM; return ctx.measureText(txt).width}
function wrap(txt,size,bold,W){
  const lines=[];let cur='';
  for(const w of txt.split(' ')){const t=cur?cur+' '+w:w; if(cur&&measure(t,size,bold)>W){lines.push(cur);cur=w}else cur=t}
  if(cur) lines.push(cur); return lines;
}
const SZ=/\s*\[(\d+(?:[.,]\d+)?)\]\s*$/;
function takeSize(line){const m=line.match(SZ);return m?[line.replace(SZ,''),parseFloat(m[1].replace(',','.'))]:[line,null]}
function parse(text){
  const out=[];
  for(const blk of text.replace(/\r/g,'').split(/\n[ \t]*\n/)){
    const b=blk.split('\n').map(x=>x.replace(/\s+/g,' ').trim()).filter(Boolean);
    if(!b.length) continue;
    let a=(b[0]==='-'||b[0]==='?')?'':fmtAuthor(b[0]), tl=[], d='', ts=null, ds=null;
    if(b.length===2) tl=[b[1]];
    else if(b.length>=3){tl=b.slice(1,-1); d=b[b.length-1]}
    const segLines=[];
    for(const x0 of tl){const segs=[];segLines.push(segs);const x=x0.replace(/\s*\[\s*\]\s*/g,' ').trim();const re=/\[(\d+(?:[.,]\d+)?)\]/g;let last=0,m;
      while((m=re.exec(x))){const t=x.slice(last,m.index).trim();if(t)segs.push({t,s:parseFloat(m[1].replace(',','.'))});else{const v=parseFloat(m[1].replace(',','.'));const prev=segs.length?segs:(segLines.length>1?segLines[segLines.length-2]:[]);if(prev.length)prev[prev.length-1].s=v}last=re.lastIndex}
      const rest=x.slice(last).trim();if(rest)segs.push({t:rest,s:null});}
    tl=segLines.filter(g=>g.length);
    if(d){const m=[...d.matchAll(/\[(\d+(?:[.,]\d+)?)\]/g)];if(m.length)ds=parseFloat(m[m.length-1][1].replace(',','.'));d=d.replace(/\s*\[(\d+(?:[.,]\d+)?)?\s*\]\s*/g,' ').trim()}
    out.push({a,tl,d,ts,ds,noA:b[0]==='-'});
  }
  return out;
}
function toBlocks(list){return list.map(o=>[o.a||'?',wrap(o.t,17,true,P.TW).join('\n'),[o.y,o.m].filter(Boolean).join(', ')].filter((x,i)=>i<2||x).join('\n')).join('\n\n')}
function looksLegacy(t){return /\t/.test(t)||t.split('\n').some(l=>l.split(';').length>=3)||/^.+?:\s+.+\s(\d{4}|nedat)/im.test(t)}
function flowLine(tokens,W){
  const out=[];let cur=[],x=0;
  const push=()=>{if(!cur.length)return;const runs=[];for(const t of cur){const r=runs[runs.length-1];if(r&&r.s===t.s){r.t+=' '+t.w}else runs.push({t:t.w,s:t.s,x:t.x})}
    out.push({runs,s:Math.max(...cur.map(t=>t.s)),w:x});cur=[];x=0};
  for(const t of tokens){
    const sp=cur.length?measure(' ',t.s,true):0, w=measure(t.w,t.s,true);
    if(cur.length&&x+sp+w>W)push();
    const sp2=cur.length?measure(' ',t.s,true):0;
    cur.push({w:t.w,s:t.s,x:x+sp2});x+=sp2+w;
  }
  push();return out;
}
function layout(l){
  {let pend=[],last=null;for(const segs of l.tl)for(const g of segs){if(g.s==null){pend.push(g);continue}g.e=g.s;pend.forEach(p=>p.e=g.s);pend=[];last=g.s}pend.forEach(p=>p.e=last)}
  const auto=l.tl.some(segs=>segs.some(g=>g.e==null));
  let as=17, lines, bls, wide;
  while(true){
    lines=l.tl.map(segs=>flowLine(segs.flatMap(g=>g.t.split(' ').filter(Boolean).map(w=>({w,s:g.e??as}))),1e9)[0]);
    wide=lines.some(ln=>ln.w>P.TW+0.5);
    const autoWide=lines.some((ln,j)=>ln.w>P.TW+0.5&&l.tl[j].some(g=>g.e==null));
    const autoTall=l.tl.some((segs,j)=>j>0&&segs.some(g=>g.e==null))||l.tl.some(segs=>segs.some(g=>g.e==null))&&lines.length>1;
    bls=[];let y=0;lines.forEach((ln,j)=>{y=j?y+ln.s:P.TBL-17*P.CAP+ln.s*P.CAP;bls.push(y)});
    const lastBl=bls.length?bls[bls.length-1]:P.TBL;
    break;
  }
  const lastBl=bls.length?bls[bls.length-1]:P.TBL;
  const sh=Math.min(P.SHIFT,Math.max(0,(lastBl-P.TMAX)/2));
  bls=bls.map(v=>v-sh);
  let ys=l.ds||12;
  const ylines=l.d?[l.d]:[];
  return {size:as,lines,bls,ylines,ys,sh,shrunk:auto&&as<17,yshrunk:!l.ds&&ys<12,wide,ywide:!!l.d&&measure(l.d,ys,false)>P.YW+0.5,over:lastBl>P.TMAX+2*P.SHIFT+0.5};
}

// ---------- preview ----------
function esc(s){return String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))}
function span(x,bl,size,bold,txt){return `<span style="left:${x}pt;top:${(bl-P.ASC*size).toFixed(2)}pt;font:${bold?'bold ':''}${size}pt/normal ${FAMH}">${esc(txt)}</span>`}
function labelHTML(l,L,k){
  const x=(k%2)*P.LW, y=Math.floor(k/2)*P.LH; let h='';
  if(l.a){h+=span(P.TX,(P.ABL-L.sh),15,false,l.a);h+=`<div class="ks-u" style="left:${P.TX}pt;top:${(P.ABL-L.sh)+15*P.UPOS-.46}pt;width:${measure(l.a,15,false)}pt"></div>`}
  L.lines.forEach((ln,j)=>ln.runs.forEach(r=>h+=span(P.TX+r.x,L.bls[j],r.s,true,r.t)));
  L.ylines.forEach((ln,j)=>h+=span(P.TX,P.YBL+L.sh+j*L.ys*1.2083,L.ys,false,ln));
  h+=`<img src="${LOGO}" alt="" style="left:${P.LW-P.LR-P.LWD}pt;top:${P.LT}pt;width:${P.LWD}pt;height:${P.LWD/LOGO_AR}pt">`;
  return `<div class="ks-lab" style="left:${x}pt;top:${y}pt">${h}</div>`;
}
let items=[], lays=[];
function render(){
  const src=$('src').value, def='';
  lsSet('kass_stitky_src',src);
  items=parse(src); lays=items.map(layout);
  const box=$('sheets');
  if(!items.length){box.innerHTML='<div class="ks-empty">Vlož textové podklady vľavo – tu sa ukážu hárky.</div>';}
  else{
    let h='';const pages=Math.ceil(items.length/14);
    for(let p=0;p<pages;p++){
      let labs='';for(let k=0;k<14&&p*14+k<items.length;k++){const i=p*14+k;labs+=labelHTML(items[i],lays[i],k)}
      h+=`<div class="ks-sheetwrap"><h2>Hárok ${p+1} z ${pages}</h2><div class="ks-sheet"><div class="ks-inner">${labs}</div></div></div>`;
    }
    box.innerHTML=h; scale();
  }
  const g={};const add=(k,i)=>(g[k]=g[k]||[]).push(i+1);
  items.forEach((it,i)=>{const L=lays[i];
    if(!it.a&&!it.noA)add('Chýba autor (doplň namiesto ?, bez autora: -)',i);
    if(!it.tl.length)add('Chýba názov',i);
    if(!it.d)add('Chýba rok a technika',i);
    if(L.wide)add('Riadok názvu zasahuje do loga – rozdeľ ho Enterom alebo zmenši písmo',i);
    if(L.over)add('Názov zasahuje do riadku s rokom – zmenši písmo',i);
    if(L.ywide)add('Rok a technika sa nezmestia – skráť alebo zmenši písmo',i);});
  $('warn').innerHTML=Object.entries(g).map(([k,v])=>`<li>${esc(k)}: <b>štítok ${v.join(', ')}</b></li>`).join('');
  const pl=(n,a,b,c)=>n+' '+(n===1?a:n>=2&&n<=4?b:c);const hp=Math.ceil(items.length/14);
  $('st').textContent='';
  requestAnimationFrame(()=>{if(typeof fitTA==='function')fitTA()});
  updBtn();
}
function scale(){for(const s of document.querySelectorAll('.ks-sheet')){s.firstChild.style.transform=`scale(${s.clientWidth/(595.28*4/3)})`}}
const ro=new ResizeObserver(scale); ro.observe($('sheets'));

// ---------- fonts ----------
function ab2b64(buf){let s='';const b=new Uint8Array(buf);for(let i=0;i<b.length;i+=0x8000)s+=String.fromCharCode.apply(null,b.subarray(i,i+0x8000));return btoa(s)}
async function useFont(kind,buf){
  fonts[kind]=buf;
  try{const ff=new FontFace('TrebL',buf.slice(0),{weight:kind==='B'?'700':'400'});await ff.load();document.fonts.add(ff)}catch(e){}
  
}
function os2(buf){try{const v=new DataView(buf),n=v.getUint16(4);for(let i=0;i<n;i++){const o=12+16*i;if(String.fromCharCode(v.getUint8(o),v.getUint8(o+1),v.getUint8(o+2),v.getUint8(o+3))==='OS/2')return {v,off:v.getUint32(o+8)}}}catch(e){}return null}
function isItalic(name,buf){
  if(/italic|oblique|kurz/i.test(name)) return true;
  const t=os2(buf);try{return !!(t&&(t.v.getUint16(t.off+62)&1))}catch(e){return false}
}
function isBold(name,buf){
  if(/bd|bold/i.test(name)) return true;
  try{const v=new DataView(buf),n=v.getUint16(4);for(let i=0;i<n;i++){const o=12+16*i;if(String.fromCharCode(v.getUint8(o),v.getUint8(o+1),v.getUint8(o+2),v.getUint8(o+3))==='OS/2'){const off=v.getUint32(o+8);return v.getUint16(off+4)>=600}}}catch(e){}
  return false;
}
function updBtn(){$('dl').disabled=!(items.length&&fonts.R&&fonts.B&&window.jspdf)}
function pismaInfo(){
  const ch=[];if(!fonts.R)ch.push('obyčajné');if(!fonts.B)ch.push('tučné');
  $('pis').textContent=ch.length?'Na PDF treba písmo Trebuchet MS ('+ch.join(' a ')+'). Pretiahni sem súbory .ttf, uložia sa raz pre všetkých.':'';
  updBtn();
}
async function nahrajPismo(f){
  const buf=await f.arrayBuffer();
  if(isItalic(f.name,buf)){$('st').textContent='Kurzívu ('+f.name+') štítky nepoužívajú, preskočil som ju.';return}
  const kind=isBold(f.name,buf)?'B':'R';
  const fd=new FormData();fd.append('action','kass_stitky_pismo_nahrat');fd.append('nonce',D.nonce);fd.append('typ',kind);fd.append('pismo',f);
  $('st').textContent='Nahrávam písmo '+f.name+'…';
  try{const res=await fetch(D.ajax,{method:'POST',body:fd,credentials:'same-origin'});const j=await res.json();
    if(!j||!j.success)throw new Error(j&&j.data||'chyba');
    await useFont(kind,buf);$('st').textContent='Písmo '+(kind==='B'?'tučné':'obyčajné')+' je uložené.';render();
  }catch(e){$('st').textContent='Písmo sa nepodarilo uložiť: '+(e&&e.message||e)}
  pismaInfo();
}

// ---------- size buttons ----------
$('tools').addEventListener('mousedown',e=>{if(e.target.closest('button'))e.preventDefault()});
$('tools').addEventListener('click',e=>{
  const b=e.target.closest('button[data-ins]');if(!b)return;
  const ta=$('src'),ins=b.dataset.ins,st=ta.selectionStart,en=ta.selectionEnd,v=ta.value;
  const pre=v.slice(0,st),post=v.slice(en);
  const sp=pre&&!/\s$/.test(pre)?' ':'';
  ta.value=pre+sp+ins+post;
  const caret=ins==='[]'?pre.length+sp.length+1:pre.length+sp.length+ins.length;
  ta.focus();ta.setSelectionRange(caret,caret);render();
});

let userH=parseFloat(lsGet('kass_stitky_h'))||0, fitting=false;
function fitTA(){
  const ta=$('src'), side=document.querySelector('.ks-side');
  if(!matchMedia('(min-width:901px)').matches){ta.style.maxHeight='';return}
  const cs=getComputedStyle(side);const inner=side.clientHeight-parseFloat(cs.paddingTop)-parseFloat(cs.paddingBottom);
  let other=0;for(const el of side.children){if(el.tagName==='INPUT')continue;other+=el.getBoundingClientRect().height}
  const gaps=parseFloat(cs.rowGap||cs.gap||0)*([...side.children].filter(e=>e.tagName!=='INPUT').length-1);
  const max=Math.max(120,ta.getBoundingClientRect().height+inner-other-gaps-8);
  fitting=true;ta.style.maxHeight=max+'px';ta.style.height=(userH?Math.min(userH,max):max)+'px';requestAnimationFrame(()=>fitting=false);
}
new ResizeObserver(()=>{if(fitting)return;const h=$('src').getBoundingClientRect().height;if(Math.abs(h-parseFloat($('src').style.height||0))>2){userH=h;lsSet('kass_stitky_h',String(h))}}).observe($('src'));
addEventListener('resize',fitTA);
let undoVal=null,undoT;
$('clr').addEventListener('click',()=>{const v=$('src').value;if(!v.trim())return;undoVal=v;$('src').value='';render();$('undo').hidden=false;clearTimeout(undoT);undoT=setTimeout(()=>{$('undo').hidden=true;undoVal=null},10000)});
$('undo').addEventListener('click',()=>{if(undoVal!=null){$('src').value=undoVal;render()}$('undo').hidden=true;undoVal=null});

// ---------- documents ----------
const W_NS='http://schemas.openxmlformats.org/wordprocessingml/2006/main';
function wText(el){let t='';for(const n of el.getElementsByTagNameNS(W_NS,'*')){if(n.localName==='t')t+=n.textContent;else if(n.localName==='tab')t+=' ';else if(n.localName==='br')t+=' '}return t.replace(/\s+/g,' ').trim()}
async function readDocx(buf){
  const zip=await JSZip.loadAsync(buf);
  const xml=new DOMParser().parseFromString(await zip.file('word/document.xml').async('string'),'application/xml');
  const body=xml.getElementsByTagNameNS(W_NS,'body')[0], out=[];
  for(const el of body.children){
    if(el.localName==='p'){const t=wText(el);if(t)out.push(t)}
    else if(el.localName==='tbl'){for(const tr of el.children){if(tr.localName!=='tr')continue;const cells=[...tr.children].filter(c=>c.localName==='tc').map(wText);if(cells.some(Boolean))out.push(cells.join('\t'))}}
  }
  return out.join('\n');
}
function readXlsx(buf){const wb=XLSX.read(buf,{type:'array'});return wb.SheetNames.map(n=>XLSX.utils.sheet_to_csv(wb.Sheets[n],{FS:'\t',blankrows:false})).join('\n')}
async function readFile(f){
  const ext=f.name.split('.').pop().toLowerCase(), buf=await f.arrayBuffer();
  if(ext==='docx') return readDocx(buf);
  if(ext==='xlsx'||ext==='xls') return readXlsx(buf);
  let t=new TextDecoder('utf-8').decode(buf);
  if(ext==='csv'&&!t.includes('\t')) t=t.split(/\r?\n/).map(l=>l.includes(';')?l:l.replace(/,(?=(?:[^"]*"[^"]*")*[^"]*$)/g,'\t')).join('\n').replace(/"/g,'');
  return t;
}
async function loadFiles(files){
  const parts=[];
  for(const f of files.filter(f=>/\.(ttf|otf)$/i.test(f.name)))await nahrajPismo(f);
  files=files.filter(f=>!/\.(ttf|otf)$/i.test(f.name));
  for(const f of files){try{parts.push((await readFile(f)).trim())}catch(e){$('st').textContent='Súbor '+f.name+' sa nepodarilo prečítať.'}}
  if(!parts.length) return;
  const cur=$('src').value.trim();$('src').value=(cur?cur+'\n\n':'')+toBlocks(parseLegacy(parts.join('\n'),'')); render();
}
$('docin').addEventListener('change',e=>{loadFiles([...e.target.files]);e.target.value=''});
$('src').addEventListener('paste',e=>{const t=e.clipboardData&&e.clipboardData.getData('text/plain');if(!t||!looksLegacy(t))return;e.preventDefault();const ta=$('src'),blk=toBlocks(parseLegacy(t,''));const before=ta.value.slice(0,ta.selectionStart).replace(/\s*$/,''),after=ta.value.slice(ta.selectionEnd).replace(/^\s*/,'');ta.value=[before,blk,after].filter(Boolean).join('\n\n');render()});
for(const el of [$('drop'),$('src')]){
  el.addEventListener('dragover',e=>{e.preventDefault();$('drop').classList.add('over')});
  el.addEventListener('dragleave',()=>$('drop').classList.remove('over'));
  el.addEventListener('drop',e=>{$('drop').classList.remove('over');if(e.dataTransfer.files.length){e.preventDefault();loadFiles([...e.dataTransfer.files])}});
}

// ---------- PDF ----------
async function makePDF(){
  const {jsPDF}=window.jspdf;
  const doc=new jsPDF({unit:'pt',format:'a4'});
  doc.addFileToVFS('treb.ttf',ab2b64(fonts.R));doc.addFont('treb.ttf','Treb','normal');
  doc.addFileToVFS('trebbd.ttf',ab2b64(fonts.B));doc.addFont('trebbd.ttf','Treb','bold');
  doc.setProperties({title:'Štítky – Galéria Imricha Vysočana'});
  items.forEach((l,i)=>{
    if(i&&i%14===0)doc.addPage();
    const k=i%14,x0=(k%2)*P.LW,y0=Math.floor(k/2)*P.LH,L=lays[i];
    if(l.a){doc.setFont('Treb','normal');doc.setFontSize(15);doc.text(l.a,x0+P.TX,y0+(P.ABL-L.sh));
      const w=doc.getTextWidth(l.a);doc.setLineWidth(15*127/2048);const uy=y0+(P.ABL-L.sh)+15*P.UPOS;doc.line(x0+P.TX,uy,x0+P.TX+w,uy)}
    doc.setFont('Treb','bold');doc.setFontSize(L.size);
    L.lines.forEach((ln,j)=>ln.runs.forEach(r=>{doc.setFontSize(r.s);doc.text(r.t,x0+P.TX+r.x,y0+L.bls[j])}));
    doc.setFont('Treb','normal');doc.setFontSize(L.ys);
    L.ylines.forEach((ln,j)=>doc.text(ln,x0+P.TX,y0+P.YBL+L.sh+j*L.ys*1.2083));
    doc.addImage(LOGO,'PNG',x0+P.LW-P.LR-P.LWD,y0+P.LT,P.LWD,P.LWD/LOGO_AR,'logo','FAST');
  });
  return doc.output('blob');
}
$('dl').addEventListener('click',async()=>{
  $('st').textContent='Pripravujem PDF…';
  try{
    const blob=await makePDF();
    const url=URL.createObjectURL(blob),a=document.createElement('a');
    a.href=url;a.download='Stitky.pdf';document.body.appendChild(a);a.click();a.remove();
    setTimeout(()=>URL.revokeObjectURL(url),60000);
    $('st').textContent='PDF uložené. Tlač v mierke 100 %.';
  }catch(e){$('st').textContent='Nepodarilo sa: '+(e&&e.message||e)}
});

// ---------- init ----------
{const v=lsGet('kass_stitky_src');$('src').value=v==null?SAMPLE:(looksLegacy(v)?toBlocks(parseLegacy(v,'')):v.replace(/\n[ \t]*\n(?:[ \t]*\n)+/g,'\n\n'))}
let t;for(const id of ['src'])$(id).addEventListener('input',()=>{clearTimeout(t);t=setTimeout(render,200)});
(async()=>{
  for(const k of ['R','B']){if(!(D.pisma&&D.pisma[k]))continue;
    try{const res=await fetch(D.pismoUrl+'&typ='+k,{credentials:'same-origin'});if(res.ok)await useFont(k,await res.arrayBuffer())}catch(e){}}
  pismaInfo();
  try{await document.fonts.load('17px "Trebuchet MS"');await document.fonts.load('bold 17px "Trebuchet MS"')}catch(e){}
  render();
})();
render();

})();
