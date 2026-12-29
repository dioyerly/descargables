/* El Lector YOYI'R queda sumado a la compra mientras se elige una agenda o un cuaderno */
(function(){'use strict';
var K='ei-app',D=document,q=function(s){return D.querySelector(s)},mem=0;
function on(){try{return +localStorage.getItem(K)>Date.now()-864e5}catch(e){return !!mem}}
function set(v){mem=v;try{v?localStorage.setItem(K,Date.now()):localStorage.removeItem(K)}catch(e){}}
var u=new URL(location.href);
if(u.searchParams.get('con')==='app'){set(1);u.searchParams.delete('con');history.replaceState(history.state,'',u.pathname+u.search+u.hash)}
/* en las listas: una barra abajo con lo que lleva */
var b=q('#barapp');
function ver(){if(!b)return;var v=on();b.hidden=!v;D.body.classList.toggle('conapp',v);D.querySelectorAll('[data-sumar-app]').forEach(function(x){x.textContent=v?'Ya está en tu compra':'Sumarla a mi compra';x.setAttribute('aria-pressed',v)})}
D.querySelectorAll('[data-sumar-app]').forEach(function(x){x.addEventListener('click',function(){set(1);ver()})});
var z=q('[data-quitar-app]');if(z)z.addEventListener('click',function(){set(0);ver()});
/* en la ficha: la casilla ya viene marcada y el total la incluye */
var c=q('.su input[value="lector-yoyir"]');
if(c){if(on()){c.closest('.su').hidden=false;c.closest('fieldset').hidden=false;c.checked=true;c.dispatchEvent(new Event('change',{bubbles:true}))}
c.addEventListener('change',function(){set(c.checked?1:0)})}
ver();addEventListener('pageshow',function(e){if(e.persisted)ver()});
})();
