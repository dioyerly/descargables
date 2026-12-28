(function(){'use strict';
const $=id=>document.getElementById(id);const imgs=window.__IMGS||[],title=window.__TITLE||'';let ci=0;const lb=$('lb');
/* el marco toma la proporción real de cada foto (si no, una foto horizontal queda chica dentro de un marco vertical) */
(function(){const im=$('gimg');function fitFrame(){if(im.naturalWidth&&im.naturalHeight)$('gmain').style.setProperty('--ar',im.naturalWidth+'/'+im.naturalHeight)}im.addEventListener('load',fitFrame);if(im.complete)fitFrame()})();
function setMain(i){ci=i;$('gimg').src=imgs[i];$('gimg').alt=title+' — página '+(i+1);document.querySelectorAll('.thumbs .th').forEach((t,k)=>{t.classList.toggle('on',k===i);if(k===i){const c=t.parentElement;c.scrollTo({left:t.offsetLeft-c.clientWidth/2+t.offsetWidth/2,top:t.offsetTop-c.clientHeight/2+t.offsetHeight/2,behavior:'smooth'})}})}
/* en el teléfono se pasan las fotos con el dedo */
(function(){let x0=null,m=$('gmain');m.addEventListener('touchstart',e=>{x0=e.touches[0].clientX},{passive:true});m.addEventListener('touchend',e=>{if(x0===null)return;const d=e.changedTouches[0].clientX-x0;x0=null;if(Math.abs(d)>40&&imgs.length>1){e.preventDefault();setMain((ci+(d<0?1:-1)+imgs.length)%imgs.length)}})})();
function show(){$('lbi').src=imgs[ci];$('lbi').alt='Página '+(ci+1)+' de '+title;$('lbc').textContent=title+' · '+(ci+1)+'/'+imgs.length}
document.querySelectorAll('.thumbs .th').forEach(t=>t.addEventListener('click',()=>setMain(+t.dataset.i)));
$('gmain').addEventListener('click',()=>{show();lb.classList.add('open');$('lbx').focus()});
$('lbx').onclick=()=>lb.classList.remove('open');lb.addEventListener('click',e=>{if(e.target===lb)lb.classList.remove('open')});
$('lbn').onclick=()=>{ci=(ci+1)%imgs.length;show();setMain(ci)};$('lbp').onclick=()=>{ci=(ci+imgs.length-1)%imgs.length;show();setMain(ci)};
document.addEventListener('keydown',e=>{if(!lb.classList.contains('open'))return;if(e.key==='Escape')lb.classList.remove('open');if(e.key==='ArrowRight')$('lbn').click();if(e.key==='ArrowLeft')$('lbp').click()});
if(imgs.length<2){$('lbn').style.display='none';$('lbp').style.display='none'}
/* lo que se suma a la misma compra: actualiza el total de los botones */
(function(){const c=[].slice.call(document.querySelectorAll('.su input'));if(!c.length)return;const mp=document.querySelector('[data-base-ars]'),pp=document.querySelector('[data-base-usd]'),pt=pp?pp.textContent:'',base=+document.body.dataset.price;
function t(){let a=base,u=pp?+pp.dataset.baseUsd:0,n=0;c.forEach(x=>{if(x.checked){a+=+x.dataset.ars;u+=+x.dataset.usd;n++}});
if(mp)mp.textContent='Comprar'+(n?' los '+(n+1):'')+' · $ '+a.toLocaleString('es-AR');if(pp)pp.textContent=pt.replace(/USD [\d.,]+/,'USD '+u.toFixed(2));document.body.dataset.price=a}
c.forEach(x=>x.addEventListener('change',t));t();
/* si suma algo que viene en varios colores, tiene que elegir uno */
document.querySelectorAll('.su select').forEach(s=>{const k=s.closest('.su').querySelector('input');s.addEventListener('change',()=>{if(s.value&&!k.checked){k.checked=true;t()}});k.addEventListener('change',()=>{s.required=k.checked});s.addEventListener('change',()=>{s.required=k.checked})})})();
})();
