<?php
declare(strict_types=1);
// «¿Cuál me conviene?»: burbuja + ventana con cada formato explicado y la guía en PDF para descargar. Los textos están en lib/guia.json.

const SIN_ENVIO = 'Archivo digital. No enviamos ningún producto físico.';
function guia_pdf(): string { $f = 'assets/guia/guia-para-elegir.pdf'; return base_path() . '/' . $f . '?v=' . (int)@filemtime(__DIR__ . '/../' . $f); }

/** $burbuja = false deja solo la ventana (se abre con los botones data-guia). $abierta = opción que se muestra abierta (en la página de un producto, la de su formato) */
function guia_burbuja(string $abierta = '', bool $burbuja = true): void {
    $ops = json_decode((string)file_get_contents(__DIR__ . '/guia.json'), true) ?: []; if (!$ops) return;
    $dl = fn(string $c) => '<a class="btn ' . $c . '" href="' . h(guia_pdf()) . '" download="Guia para elegir - EstrategIA.pdf" data-trk="click:Descargar guía"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11M7 11l5 5 5-5M5 20h14"/></svg>Descargar la guía (PDF, gratis)</a>'; ?>
<?php if ($burbuja): ?><aside class="gb" id="gb" aria-label="Guía para elegir">
  <button type="button" class="gb-b" data-guia data-trk="click:Burbuja guía"><small>¿Cuál me conviene?</small><b>Descargá acá la guía</b></button>
  <button type="button" class="gb-x" aria-label="Cerrar la guía">×</button>
</aside><?php endif; ?>
<dialog class="guia" id="guia" aria-labelledby="guia-t">
  <div class="gu-h"><div><h2 id="guia-t">Mirá cómo funciona antes de comprar</h2><p>¿Qué te interesa? Tocá una opción.</p></div><button type="button" class="ct-x" aria-label="Cerrar">×</button></div>
  <div class="gu-c">
  <?php foreach ($ops as $o): ?>
    <details name="guia"<?= $o['k'] === $abierta ? ' open' : '' ?> data-op="<?= h($o['k']) ?>"><summary><b><?= h($o['t']) ?></b><span><?= h($o['s']) ?></span></summary>
      <div class="gu-d"><p class="gu-si"><?= h($o['si']) ?></p>
        <ol><?php foreach ($o['p'] as $x): ?><li><?= h($x) ?></li><?php endforeach; ?></ol>
        <p class="gu-o"><b>Tené en cuenta.</b> <?= h($o['o']) ?></p><p><b>Son:</b> <?= h($o['pr']) ?>.</p>
        <a class="btn" href="<?= h(seccion_url($o['sec'], $o['sub'])) ?>" data-sec="<?= h($o['sec']) ?>" data-f="<?= h($o['sub']) ?>" data-trk="click:Guía · <?= h($o['b']) ?>"><?= h($o['b']) ?></a></div></details>
  <?php endforeach; ?></div>
  <div class="gu-p"><p><b>Todo es digital.</b> No enviamos ningún producto físico.</p><?= $dl('') ?></div>
</dialog>
<script>(function(){var d=document.getElementById('guia'),b=document.getElementById('gb');if(!d||!d.showModal)return;
document.addEventListener('click',function(e){var a=e.target.closest('[data-guia]');if(!a)return;var c=document.getElementById('cartel');if(c&&c.open)c.close();d.showModal();
  d.querySelectorAll('details[open]').forEach(function(x){x.scrollIntoView({block:'nearest'})})});
d.querySelector('.ct-x').addEventListener('click',function(){d.close()});
d.addEventListener('click',function(e){if(e.target===d||e.target.closest('[data-sec]'))d.close()});
d.querySelectorAll('details').forEach(function(x){x.addEventListener('toggle',function(){if(x.open&&d.open){x.scrollIntoView({block:'nearest'});if(window.trk)trk('click','Guía: '+x.querySelector('b').textContent)}})});
if(!b)return;try{if(sessionStorage.getItem('gb_x'))b.remove()}catch(e){}
b.querySelector('.gb-x').addEventListener('click',function(){b.remove();try{sessionStorage.setItem('gb_x','1')}catch(e){}});
function f(){b.classList.toggle('arriba',scrollY<innerHeight*.35)}addEventListener('scroll',f,{passive:true});f();
var c=document.getElementById('comprar');if(c&&'IntersectionObserver' in window)new IntersectionObserver(function(e){b.classList.toggle('fuera',e[0].isIntersecting&&innerWidth<=860)}).observe(c)})();</script>
<?php }
