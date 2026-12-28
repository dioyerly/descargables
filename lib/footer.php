<?php
// Pie común con legales + botón "volver arriba". Usa $B (base) si existe.
$__B = isset($B) ? (string)$B : base_path(); $__b = biz(); $__L = $__B . '/legales.php';
?>
<footer class="sfoot">
  <div class="sf-g">
    <div class="sf-m"><a class="logo" href="<?= h($__B) ?>/"><img class="mark" src="<?= h($__B) ?>/assets/img/logo-emblema.png" alt="" width="34" height="34">EstrategIA</a><p>Productos digitales hechos en Argentina. No se envía nada físico.</p></div>
    <nav aria-label="Productos"><h3>Productos</h3><?php foreach (secciones() as $__k => $__s): ?><a href="<?= h(seccion_url($__k)) ?>"><?= h($__s[1]) ?></a><?php endforeach; ?></nav>
    <nav aria-label="Ayuda"><h3>Ayuda</h3><a href="<?= h($__L) ?>#terminos">Términos y condiciones</a><a href="<?= h($__L) ?>#privacidad">Privacidad</a><a href="<?= h($__L) ?>#devoluciones">Devoluciones</a><a href="<?= h($__L) ?>#arrepentimiento">Botón de arrepentimiento</a></nav>
    <nav aria-label="Contacto"><h3>Contacto</h3><a href="https://wa.me/5491126425994" target="_blank" rel="noopener">WhatsApp</a><a href="https://www.instagram.com/estrategia.datos/" target="_blank" rel="noopener">Instagram</a><a href="https://www.tiktok.com/@estrategia.datos" target="_blank" rel="noopener">TikTok</a><a href="mailto:<?= h($__b['email']) ?>"><?= h($__b['email']) ?></a></nav>
  </div>
  <p class="sf-c">© <?= date('Y') ?> <?= h($__b['name']) ?></p>
</footer>
<button class="totop" id="totop" type="button" aria-label="Volver al inicio"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Inicio</span></button>
<script>(function(){var b=document.getElementById('totop');if(!b)return;var on=false;function f(){var v=scrollY>innerHeight*.9;if(v!==on){on=v;b.classList.toggle('on',v)}}addEventListener('scroll',f,{passive:true});f();
b.addEventListener('click',function(){try{scrollTo({top:0,behavior:'instant'})}catch(e){scrollTo(0,0)}if(window.trk)trk('click','Volver al inicio')})})();</script>
