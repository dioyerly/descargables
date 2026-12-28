<?php
declare(strict_types=1);
// Oferta de temporada para «Agendas e imprimibles»: un precio único hasta una fecha.
// El precio normal de cada producto NO se toca: la oferta se aplica solo al mostrarlo y al cobrarlo. Se maneja en Admin → Ajustes.

/** La oferta vigente, o null si está apagada o ya venció. */
function promo(): ?array {
    static $c = false;
    if ($c !== false) return $c;
    $c = null;
    $precio = (float)setting('promo_precio', '0'); $hasta = setting('promo_hasta', '');
    if (setting('promo_on', '0') !== '1' || $precio <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) || date('Y-m-d') > $hasta) return $c;
    return $c = ['precio' => $precio, 'hasta' => $hasta, 'fecha' => promo_fecha($hasta)];
}
function promo_fecha(string $ymd): string {
    $m = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    [, $mm, $dd] = array_map('intval', explode('-', $ymd));
    return $dd . ' de ' . ($m[$mm - 1] ?? '');
}
/** ¿El producto está en la pestaña Agendas e imprimibles? (Excels, gratis y links externos quedan afuera) */
function promo_alcanza(array $p): bool {
    return ($p['type'] ?? '') !== 'excel' && empty($p['gratis']) && empty($p['landing']);
}
/** Baja el precio al de la oferta y guarda el anterior en 'antes'. Si ya costaba eso o menos, queda igual y sin precio tachado. */
function promo_apply(array $p): array {
    $o = promo();
    if (!$o || !promo_alcanza($p) || (float)$p['price'] <= $o['precio']) return $p;
    $p['antes'] = (float)$p['price']; $p['price'] = $o['precio'];
    $p['off'] = (int)floor(100 - $o['precio'] * 100 / $p['antes']);
    $p['price_usd'] = 0.0; // PayPal convierte el precio rebajado
    return $p;
}
/** Productos para la tienda (con la oferta). El admin usa load_products(), con el precio normal. */
function tienda_products(): array { return array_map('promo_apply', load_products()); }

/** Precio para mostrar: anterior tachado + rebajado + porcentaje */
function price_html(array $p): string {
    $n = h(format_price((float)$p['price']));
    if (empty($p['antes'])) return $n;
    return '<s><span class="vh">Antes </span>' . h(format_price($p['antes'])) . '</s> <span class="vh">ahora </span>' . $n . ' <em class="off">−' . (int)$p['off'] . ' %</em>';
}

/** Burbuja flotante con moño. $max = mayor descuento; $uno = descuento del producto en su página. */
function promo_bubble(string $href, int $max = 0, int $uno = 0): void {
    $o = promo(); if (!$o) return;
    $pct = $uno > 0 ? '−' . $uno . ' %' : ($max > 0 ? 'hasta −' . $max . ' %' : ''); ?>
<aside class="promo" id="promo" aria-label="Oferta de fin de año">
  <a href="<?= h($href) ?>" data-trk="click:Burbuja fin de año">
    <svg class="mono" viewBox="0 0 120 78" aria-hidden="true">
      <path d="M52 40 C44 54 34 64 24 74 L38 71 L42 78 C52 66 58 54 61 42 Z" fill="#a3152f"/><path d="M68 40 C76 54 86 64 96 74 L82 71 L78 78 C68 66 62 54 59 42 Z" fill="#b81a36"/>
      <path d="M58 34 C44 8 16 0 7 11 C-2 23 12 46 58 38 Z" fill="#d7263d"/><path d="M62 34 C76 8 104 0 113 11 C122 23 108 46 62 38 Z" fill="#d7263d"/>
      <path d="M56 35 C44 18 26 12 18 17 C13 25 28 37 56 36 Z" fill="#8f1027"/><path d="M64 35 C76 18 94 12 102 17 C107 25 92 37 64 36 Z" fill="#8f1027"/>
      <path d="M14 9 C28 4 45 14 55 30" fill="none" stroke="#ff8b98" stroke-width="2.4" stroke-linecap="round" opacity=".75"/><path d="M106 9 C92 4 75 14 65 30" fill="none" stroke="#ff8b98" stroke-width="2.4" stroke-linecap="round" opacity=".75"/>
      <rect x="50" y="25" width="20" height="21" rx="8" fill="#e8384f"/><path d="M55 29 V42" stroke="#ff9aa6" stroke-width="2.2" stroke-linecap="round"/>
    </svg>
    <span class="bola"><small>Fin de año</small><b><?= h(format_price($o['precio'])) ?></b><?php if ($pct !== ''): ?><i><?= h($pct) ?></i><?php endif; ?></span>
    <span class="vh">Agendas e imprimibles, hasta el <?= h($o['fecha']) ?></span>
  </a>
  <button type="button" aria-label="Cerrar la oferta">×</button>
</aside>
<script>(function(){var p=document.getElementById('promo');if(!p)return;try{if(sessionStorage.getItem('promo_x')){p.remove();return}}catch(e){}
p.querySelector('button').addEventListener('click',function(e){e.stopPropagation();p.remove();try{sessionStorage.setItem('promo_x','1')}catch(x){}});
/* en el teléfono: arriba mientras se ve el comienzo, para no tapar los botones; y se esconde cuando ya se ve la compra */
function f(){p.classList.toggle('arriba',scrollY<innerHeight*.35)}addEventListener('scroll',f,{passive:true});f();
var c=document.getElementById('comprar');if(c&&'IntersectionObserver' in window)new IntersectionObserver(function(e){p.classList.toggle('fuera',e[0].isIntersecting)}).observe(c)})();</script>
<?php }
