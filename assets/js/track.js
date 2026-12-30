/* Al comprar, el formulario lleva la sesión anónima: así el pedido muestra el recorrido real de esa persona. */
(function(){document.addEventListener('submit',function(e){var f=e.target;if(!/comprar\.php/.test(f.getAttribute('action')||''))return;
  function add(n,v){var i=f.querySelector('input[name="'+n+'"]');if(!i){i=document.createElement('input');i.type='hidden';i.name=n;f.appendChild(i)}i.value=v}
  var o=false;try{o=/(^|;\s*)est_owner=1/.test(document.cookie)||localStorage.getItem('est_owner')==='1'}catch(x){}
  try{add('trk_sid',sessionStorage.getItem('est_s')||'');add('trk_vid',localStorage.getItem('est_v')||'');add('trk_src',sessionStorage.getItem('est_src')||'')}catch(x){}
  add('trk_own',o?'1':'0')},true)})();
/* Estadísticas propias y anónimas (sin cookies de terceros). El dueño queda excluido por la cookie est_owner. */
(function(){'use strict';
var B=document.body,base=B.dataset.base||'';
var own=false;try{own=/(^|;\s*)est_owner=1/.test(document.cookie)||localStorage.getItem('est_owner')==='1'}catch(e){}
if(own||navigator.webdriver){window.trk=function(){};return}
function rid(k,st){try{var v=st.getItem(k);if(!v){v=(Math.random().toString(36).slice(2)+Math.random().toString(36).slice(2)).slice(0,14);st.setItem(k,v)}return v}catch(e){return ''}}
var vid=rid('est_v',localStorage),sid=rid('est_s',sessionStorage),src='';
try{src=sessionStorage.getItem('est_src')||''}catch(e){}
if(!src){var q=new URLSearchParams(location.search),u=q.get('utm_source')||q.get('ref')||'',r='';
  try{r=document.referrer?new URL(document.referrer).hostname.replace(/^www\./,''):''}catch(e){}
  if(r===location.hostname.replace(/^www\./,''))r='';src=(u||r||'directo').toLowerCase().slice(0,60);try{sessionStorage.setItem('est_src',src)}catch(e){}}
var page=B.dataset.page||'otra',dev=matchMedia('(max-width:860px)').matches?'m':'d';
function send(t,n){var b=JSON.stringify({t:t,n:String(n||'').slice(0,140),p:page,s:src,v:vid,i:sid,d:dev});
  try{if(navigator.sendBeacon&&navigator.sendBeacon(base+'/track.php',new Blob([b],{type:'text/plain'})))return}catch(e){}
  try{fetch(base+'/track.php',{method:'POST',body:b,keepalive:true,headers:{'Content-Type':'text/plain'}})}catch(e){}}
window.trk=send;
send('pv',B.dataset.title||'');
/* cuánto se queda, hasta dónde baja y si es una persona (movió, tocó o escribió). Sale al dejar la página */
var act=0,t0=document.visibilityState==='visible'?Date.now():0,maxY=0,hum=0,ult=-1,env=0,cg=0;
function baja(){var d=document.documentElement,h=Math.max(d.scrollHeight,1);maxY=Math.max(maxY,Math.min(100,Math.round((scrollY+innerHeight)/h*100)))}
addEventListener('scroll',function(){baja();if(scrollY>40)hum=1},{passive:true});
['pointerdown','touchstart','keydown','mousemove'].forEach(function(k){addEventListener(k,function f(e){if(e.isTrusted){hum=1;removeEventListener(k,f,true)}},{passive:true,capture:true})});
addEventListener('load',function(){setTimeout(function(){baja();try{var n=performance.getEntriesByType('navigation')[0];cg=Math.round(n?n.loadEventEnd||n.domComplete:0)}catch(e){}},50)});
function fin(){var n=Date.now();if(t0){act+=n-t0;t0=document.visibilityState==='visible'?n:0}var s=Math.round(act/1000);if(env>14||s===ult)return;ult=s;env++;baja();send('fin','s='+s+';p='+maxY+';h='+hum+';w='+innerWidth+';c='+Math.max(0,cg))}
document.addEventListener('visibilitychange',function(){if(document.visibilityState==='hidden')fin();else if(!t0)t0=Date.now()});addEventListener('pagehide',fin);
/* algunos navegadores (el de Instagram, por ejemplo) no avisan al salir: por eso también se guarda en algunos momentos y al tocar un link */
[3,10,25,60,120,300,600].forEach(function(x){setTimeout(function(){if(document.visibilityState==='visible')fin()},x*1000)});
document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('a[href],button[type=submit]');if(a&&!/^#/.test(a.getAttribute('href')||''))fin()},true);
/* lo que puede molestar: toques que no hacen nada, toques repetidos y errores */
var nm=0,nr=0,ne=0,ul=[];
function donde(e){var x=e.closest('[data-title],section[aria-label],header,footer,dialog'),l=x?(x.dataset.title||x.getAttribute('aria-label')||{HEADER:'barra de arriba',FOOTER:'pie',DIALOG:'cartel'}[x.tagName]||''):'',q=(e.tagName==='IMG'?'imagen '+(e.alt||''):(e.childElementCount?'':e.textContent)||'').replace(/\s+/g,' ').trim().slice(0,50);return (q||(e.tagName==='CANVAS'?'animación':'fondo'))+(l&&l!==q?' ('+l.slice(0,50)+')':'')}
document.addEventListener('click',function(e){var x=e.target;if(!e.isTrusted||!x.closest)return;var n=Date.now();ul=ul.filter(function(p){return n-p[0]<900&&Math.abs(p[1]-e.clientX)<30&&Math.abs(p[2]-e.clientY)<30});ul.push([n,e.clientX,e.clientY]);
  if(ul.length>=4&&nr<3&&!x.closest('.lb,.thumbs,.sarr,input,textarea,select')){nr++;ul=[];send('rabia',donde(x))}
  if(nm<5&&!x.closest('a,button,input,label,select,textarea,summary,form,iframe,[role=button],[data-open],[data-zoom],.lb,.hp')&&x.tagName!=='DIALOG'&&!String(getSelection&&getSelection())&&(x.tagName==='IMG'||x.tagName==='CANVAS'||(!x.childElementCount&&x.textContent.trim()))){nm++;send('muerto',donde(x))}},true);
addEventListener('error',function(e){if(ne<3&&e.message&&!/^Script error/.test(e.message)){ne++;send('error',String(e.message).slice(0,110))}});
var ct=document.getElementById('cartel');if(ct)ct.addEventListener('close',function(){if(!ct.dataset.ok)send('click','Cerró el cartel de oferta')});if(ct)ct.addEventListener('click',function(e){if(e.target.closest('a'))ct.dataset.ok=1},true);
document.addEventListener('focusin',function g(e){var f=e.target.closest&&e.target.closest('form');if(e.target.type==='email'&&f&&/comprar\.php/.test(f.getAttribute('action')||'')){document.removeEventListener('focusin',g);send('click','Empezó a completar la compra')}});
var title=function(el){var h=el&&el.closest('[data-title]');return h?h.dataset.title:''};
document.addEventListener('click',function(e){var a=e.target.closest('a,button');if(!a)return;var h=a.getAttribute('href')||'',k=a.dataset.trk;
  if(k){var i=k.indexOf(':');send(i<0?k:k.slice(0,i),i<0?'':k.slice(i+1));return}
  if(a.dataset.sec){send('tab',a.dataset.sec);return}if(a.dataset.sub){send('tab','filtro: '+a.dataset.sub);return}
  var m=h.match(/^#(agendas|mente-clara|apps|landings|micro|proximamente)$/);if(m){send('tab',m[1]);return}
  if(/wa\.me\//.test(h)){send('wa',title(a)||page);return}
  if(/demo\.php/.test(h)||a.closest('[data-app]')&&/demo/i.test(a.textContent)){send('demo',title(a));return}
  if(a.hasAttribute('data-open')||a.hasAttribute('data-zoom')||a.closest('.pg')){send('photos',title(a)||B.dataset.title||'');return}
  if(/\/producto\//.test(h)){send('click','Ver detalle · '+title(a));return}
  if(a.type!=='submit'&&a.matches('.btn,.b')&&a.textContent.trim())send('click',a.textContent.trim().slice(0,60))},true);
document.addEventListener('submit',function(e){var f=e.target;if(/comprar\.php/.test(f.getAttribute('action')||''))send('buy',B.dataset.title||'')},true);
if('IntersectionObserver' in window){var tm=new Map(),io=new IntersectionObserver(function(es){es.forEach(function(x){var el=x.target;if(x.isIntersecting){tm.set(el,setTimeout(function(){io.unobserve(el);send('seen',el.dataset.title||el.id)},800))}else{clearTimeout(tm.get(el))}})},{rootMargin:'-45% 0px -45% 0px'});
  document.querySelectorAll('.tj[data-title],.app[data-title]').forEach(function(s){io.observe(s)})}
})();
