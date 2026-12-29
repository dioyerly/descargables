(function(){
'use strict';
const $=id=>document.getElementById(id),$$=(q,r)=>[...(r||document).querySelectorAll(q)];
const cl=(x,a=0,b=1)=>Math.min(b,Math.max(a,x));const ss=(a,b,x)=>{const t=cl((x-a)/(b-a));return t*t*(3-2*t)};const lerp=(a,b,t)=>a+(b-a)*t;
const RM=matchMedia('(prefers-reduced-motion:reduce)').matches;

/* inicio: el universo con el núcleo y las portadas en órbita vive en universo.js */
const rot=$('rot'),words=rot?$$('b',rot):[],w2=$$('#rot2 b');let wi=0,w2i=0;
function setWord(i){if(i===wi)return;wi=i;words.forEach((w,k)=>w.classList.toggle('on',k===i))}
function setW2(i){if(i===w2i)return;w2i=i;w2.forEach((w,k)=>w.classList.toggle('on',k===i))}
if(words.length&&!RM)setInterval(()=>{if(scrollY<innerHeight*.15)setWord((wi+1)%words.length)},2200);
/* barra: fondo sólido al bajar; en el teléfono se guarda el logo y quedan solo las secciones */
let sc=-1;function onSc(){const v=scrollY;if(v===sc)return;sc=v;const x=$('hdr');x.classList.toggle('solid',v>40);x.classList.toggle('corta',v>innerHeight*.5)}
addEventListener('scroll',onSc,{passive:true});onSc();

/* visor de páginas */
let imgs=[],title='',ci=0;const lb=$('lb');
function show(){$('lbi').src=imgs[ci];$('lbi').alt=`${title} ${ci+1}`;$('lbc').textContent=`${title} · ${ci+1}/${imgs.length}`}
function openList(list,t,i){imgs=list;title=t;ci=i;show();lb.classList.add('open');$('lbx').focus()}
function open(id,i){const sec=$('p-'+id);if(!sec)return;try{openList(JSON.parse(sec.dataset.imgs),sec.dataset.title||'',i)}catch(e){}}
document.addEventListener('click',e=>{const z=e.target.closest('[data-zoom]');if(z)open(z.dataset.zoom,0);
  const o=e.target.closest('[data-open]');if(o){const host=o.closest('[data-imgs]');if(host){try{const l=JSON.parse(host.dataset.imgs);let t=host.dataset.title||'';const caps=host.dataset.caps?JSON.parse(host.dataset.caps):null;if(caps)t=caps[+o.dataset.open]||'';openList(l,t,+o.dataset.open)}catch(x){}}}});
document.addEventListener('keydown',e=>{if(!lb.classList.contains('open'))return;if(e.key==='Escape')lb.classList.remove('open');if(e.key==='ArrowRight')$('lbn').click();if(e.key==='ArrowLeft')$('lbp').click()});
$('lbx').onclick=()=>lb.classList.remove('open');lb.addEventListener('click',e=>{if(e.target===lb)lb.classList.remove('open')});
$('lbn').onclick=()=>{ci=(ci+1)%imgs.length;show()};$('lbp').onclick=()=>{ci=(ci+imgs.length-1)%imgs.length;show()};
/* visores de landings y demos de apps */
$$('[data-viewer]').forEach(vw=>{const q=c=>vw.querySelector(c),tabs=$$('.vtabs button',vw),fr=q('.vfr'),vp=q('.vp');let loaded=false;
  function pick(b){tabs.forEach(x=>x.classList.toggle('on',x===b));const raw=b.dataset.src,src=raw?'demo.php?f='+encodeURIComponent(raw.split('/').pop()):'';let im=[];try{im=JSON.parse(b.dataset.imgs||'[]')}catch(e){}
    q('.vname').textContent=b.dataset.title;q('.vdesc').textContent=b.dataset.desc||'';const ask=q('.vask');ask.href=b.dataset.link;ask.textContent=b.dataset.label;
    const pr=q('.vprice');if(pr){pr.hidden=!b.dataset.price;if(b.dataset.price)pr.querySelector('b').textContent=b.dataset.price}q('.vtags').innerHTML='';(b.dataset.tags||'').split('|').filter(Boolean).forEach(t=>{const s=document.createElement('span');s.textContent=t;q('.vtags').appendChild(s)});
    q('.vurl').textContent=b.dataset.title.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'')+'.com';
    const old=fr.querySelector('iframe');if(old)old.remove();const ph=q('.vph');const op=q('.vopen');
    if(src){ph.style.display='none';const f=document.createElement('iframe');f.src=src;f.title='Demo: '+b.dataset.title;f.setAttribute('sandbox','allow-scripts allow-forms allow-popups allow-modals allow-popups-to-escape-sandbox');fr.appendChild(f);op.href=src;op.style.display=''}
    else{ph.style.display='';ph.style.backgroundImage=im[0]?`url('${im[0]}')`:'';ph.dataset.open='0';ph.dataset.imgs=JSON.stringify(im);ph.dataset.title=b.dataset.title;ph.style.cursor=im.length?'zoom-in':'';op.style.display='none'}}
  tabs.forEach(b=>b.addEventListener('click',()=>pick(b)));
  $$('.vdev button',vw).forEach(b=>b.addEventListener('click',()=>{$$('.vdev button',vw).forEach(x=>x.classList.toggle('on',x===b));vp.classList.toggle('mob',b.dataset.dev==='m')}));
  const load=()=>{if(!loaded&&!vw.closest('[hidden]')){loaded=true;pick(tabs[0])}};
  new IntersectionObserver(en=>{if(en[0].isIntersecting)load()},{rootMargin:'300px'}).observe(vw);
  new MutationObserver(load).observe(vw.closest('.panel')||vw,{attributes:true,attributeFilter:['hidden']})});
/* demos de apps (a todo el ancho, como agendas) */
$$('[data-app]').forEach(ap=>{const fr=ap.querySelector('.vfr'),vp=ap.querySelector('.vp'),src=ap.dataset.src;let on=false;
  const load=()=>{if(on||!src||ap.closest('[hidden]'))return;on=true;const ph=ap.querySelector('.vph'),f=document.createElement('iframe');if(ph){f.style.cssText='position:absolute;inset:0;opacity:0';f.onload=()=>{f.style.opacity=1;ph.style.display='none'};setTimeout(f.onload,12000)}f.src='demo.php?f='+encodeURIComponent(src.split('/').pop());f.title='Demo: '+ap.dataset.title;f.setAttribute('sandbox','allow-scripts allow-forms allow-popups allow-modals allow-popups-to-escape-sandbox');fr.appendChild(f)};
  new IntersectionObserver(en=>{if(en[0].isIntersecting)load()},{rootMargin:'400px'}).observe(ap);
  new MutationObserver(load).observe(ap.closest('.panel'),{attributes:true,attributeFilter:['hidden']});
  $$('.vdev button',ap).forEach(b=>b.addEventListener('click',()=>{$$('.vdev button',ap).forEach(x=>x.classList.toggle('on',x===b));vp.classList.toggle('mob',b.dataset.dev==='m')}))});
/* secciones: cada una tiene su link (/agendas, /cuadernos/memoria…). Al cambiar, cambia la dirección y se puede copiar */
const tabsEl=$('tabs'),tl=$$('a[data-sec]',tabsEl),IDS=tl.map(a=>a.dataset.sec),URLS={},ALIAS={gratis:'excels'},TIT0=document.title;
tl.forEach(a=>URLS[a.dataset.sec]=a.getAttribute('href'));
let cur=(tl.find(a=>a.classList.contains('on'))||{dataset:{sec:'agendas'}}).dataset.sec;
function hdrH(){const x=$('hdr');return x.classList.contains('corta')||innerWidth>860?(innerWidth>860?x.offsetHeight:tabsEl.offsetHeight):x.offsetHeight}
function goTop(el){el=el||$('panels');const y=el.getBoundingClientRect().top+scrollY;scrollTo({top:Math.max(0,y-(innerWidth>860?$('hdr').offsetHeight:tabsEl.offsetHeight)+1),behavior:'instant'})}
function centrar(){const a=tl.find(x=>x.classList.contains('on'));if(a)tabsEl.scrollLeft=a.offsetLeft-(tabsEl.clientWidth-a.offsetWidth)/2}
function filtrar(id,sub){const p=$(id);if(!p||!p.classList.contains('cat'))return;
  $$('.filtros a',p).forEach(a=>{const on=a.dataset.sub===(sub||'');a.classList.toggle('on',on);if(on&&a.offsetParent){const f=a.parentElement;f.scrollLeft=a.offsetLeft-(f.clientWidth-a.offsetWidth)/2}});
  $$('.tj',p).forEach(t=>{t.hidden=!!sub&&sub!==(id==='mente-clara'?t.dataset.tema:t.dataset.uso)});
  $$('.grupo',p).forEach(g=>{g.hidden=!g.querySelector('.tj:not([hidden])')})}
function activate(id,jump,sub){if(!IDS.includes(id))id='agendas';cur=id;IDS.forEach(k=>{const e=$(k);const on=k===id;if(on&&e.hidden){e.hidden=false;e.classList.remove('enter');void e.offsetWidth;if(!RM)e.classList.add('enter')}else if(!on)e.hidden=true});
  tl.forEach(a=>{const on=a.dataset.sec===id;a.classList.toggle('on',on);if(on)a.setAttribute('aria-current','page');else a.removeAttribute('aria-current')});
  filtrar(id,sub);centrar();if(jump)goTop()}
function link(id,sub){const u=URLS[id]+(sub?'/'+sub:'');if(location.pathname!==u)try{history.pushState({s:id,f:sub||''},'',u)}catch(e){}
  document.title=(tl.find(a=>a.dataset.sec===id)||{textContent:''}).textContent+' · EstrategIA'}
document.addEventListener('click',e=>{const a=e.target.closest('a');if(!a||e.ctrlKey||e.metaKey||e.shiftKey||e.button)return;
  if(a.dataset.sec){e.preventDefault();activate(a.dataset.sec,true,a.dataset.f);link(a.dataset.sec,a.dataset.f);return}
  if('sub' in a.dataset){e.preventDefault();filtrar(cur,a.dataset.sub);link(cur,a.dataset.sub);return}
  const hr=a.getAttribute('href')||'';if(hr[0]!=='#')return;let id=hr.slice(1);if(!id)return;id=ALIAS[id]||id;e.preventDefault();
  if(id==='agendas'&&a.closest('.promo')&&cur==='mente-clara'){goTop();return}
  if(IDS.includes(id)){activate(id,true);link(id)}else if(id==='top')scrollTo({top:0,behavior:'instant'});else{const t=$(id);if(t)scrollTo({top:t.getBoundingClientRect().top+scrollY-hdrH(),behavior:'instant'})}});
function leer(){const p=location.pathname.replace(/\/+$/,'');for(const k of IDS){if(p===URLS[k])return[k,''];if(p.startsWith(URLS[k]+'/'))return[k,p.slice(URLS[k].length+1)]}return null}
addEventListener('popstate',()=>{const r=leer();if(r){activate(r[0],true,r[1]);document.title=tl.find(a=>a.dataset.sec===r[0]).textContent+' · EstrategIA'}else{activate('agendas',false);document.title=TIT0;scrollTo(0,0)}});
/* “Avisame cuando esté”: guarda el mail y muestra el mensaje sin recargar la página */
document.addEventListener('submit',function(e){var f=e.target.closest&&e.target.closest('form[data-aviso]');if(!f)return;e.preventDefault();
  var m=f.querySelector('.msg'),b=f.querySelector('button'),em=f.querySelector('input[type=email]');
  if(!em.value||!em.checkValidity()){m.textContent='Escribí un mail válido.';m.className='msg err';em.focus();return}
  b.disabled=true;m.textContent='Guardando…';m.className='msg';
  fetch('aviso.php',{method:'POST',body:new FormData(f)}).then(function(r){return r.json()}).then(function(j){
    m.textContent=j.msg;m.className='msg '+(j.ok?'ok':'err');if(j.ok){if(window.ttEvent){var ar=f.closest('[data-title]');ttEvent('Lead',{contents:[{content_id:(f.dataset.aviso||''),content_type:'product',content_name:(ar&&ar.dataset.title)||''}]})}em.value='';b.textContent='¡Anotado!'}else{b.disabled=false}
  }).catch(function(){m.textContent='No pudimos guardar tu mail. Probá de nuevo.';m.className='msg err';b.disabled=false})});
/* si el link es de una sección, abre directo ahí; los links viejos (#agendas) también. Sin sección, empieza arriba */
try{history.scrollRestoration='manual'}catch(e){}
{const h0=ALIAS[location.hash.slice(1)]||location.hash.slice(1),r=leer();let ir=false;
if(r){filtrar(r[0],r[1]);ir=true}else if(IDS.includes(h0)){activate(h0,false);ir=true;try{history.replaceState(null,'',URLS[h0]+location.search)}catch(e){}}else if(location.hash){try{history.replaceState(null,'',location.pathname+location.search)}catch(e){}}
let movio=false;['wheel','touchstart','keydown'].forEach(t=>addEventListener(t,()=>movio=true,{passive:true,once:true}));
const pos=()=>{if(movio)return;centrar();if(ir)goTop();else scrollTo(0,0)};
pos();addEventListener('load',()=>setTimeout(pos,0));if(document.fonts&&document.fonts.ready)document.fonts.ready.then(pos)}
})();

/* Próximamente: pasar fotos con flechas, en la misma tarjeta */
(function(){
  document.querySelectorAll('.soonp [data-app], .gratis-p [data-app]').forEach(function(card){
    var imgs=[];try{imgs=JSON.parse(card.dataset.imgs||'[]')}catch(e){}
    var ph=card.querySelector('.vph'),dots=card.querySelectorAll('.sdots i');
    var isG=!!card.closest('.gratis-p');
    /* GRATIS: el visor toma la proporción de cada foto (no se estira ni se recorta) */
    function ratio(u){if(!isG)return;var im=new Image();im.onload=function(){if(im.naturalHeight)card.style.setProperty('--ar',(im.naturalWidth/im.naturalHeight).toFixed(4))};im.src=u}
    if(isG&&imgs.length===1)ratio(imgs[0]);
    if(!ph||imgs.length<2)return;
    var i=0;
    function go(n){i=(n+imgs.length)%imgs.length;ph.style.backgroundImage="url('"+imgs[i]+"')";ratio(imgs[i]);if(ph.hasAttribute('data-open'))ph.dataset.open=String(i);dots.forEach(function(d,k){d.classList.toggle('on',k===i)})}
    go(0);
    var pv=card.querySelector('.sprev'),nx=card.querySelector('.snext');
    if(pv)pv.addEventListener('click',function(){go(i-1)});
    if(nx)nx.addEventListener('click',function(){go(i+1)});
    var x0=null;ph.addEventListener('touchstart',function(e){x0=e.touches[0].clientX},{passive:true});
    ph.addEventListener('touchend',function(e){if(x0===null)return;var d=e.changedTouches[0].clientX-x0;if(Math.abs(d)>40)go(i+(d<0?1:-1));x0=null});
  });
})();
