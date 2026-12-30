<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
$slug = (string)($_GET['s'] ?? '');
$p = find_product(tienda_products(), $slug);
if (!$p || !$p['visible'] || !$p['images']) { http_response_code(404); $nf = true; }
if ($p && !empty($p['landing']) && safe_url((string)$p['landing'])) { header('Location: ' . $p['landing'], true, 302); exit; }
$v = (string)max((int)@filemtime(__DIR__ . '/assets/js/site.js'), (int)@filemtime(__DIR__ . '/assets/css/detalle.css'), (int)@filemtime(__DIR__ . '/assets/css/site.css')); $B = base_path();
if (!empty($nf)) { ?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>No encontrado · EstrategIA Descargables</title>
<link rel="stylesheet" href="<?= h($B) ?>/assets/css/site.css?v=<?= $v ?>"><link rel="stylesheet" href="<?= h($B) ?>/assets/css/detalle.css?v=<?= $v ?>"><?php require __DIR__ . "/lib/tiktok.php"; ?></head><body class="solo">
<header class="pad solid"><a class="logo" href="<?= h($B) ?>/"><img class="mark" src="<?= h($B) ?>/assets/img/logo-emblema.png" alt="" width="34" height="34">EstrategIA<small>Descargables</small></a></header>
<main class="thanks"><div class="card"><div class="k" style="color:var(--acc)">Error 404</div><h1>No encontramos <span class="serif">ese producto.</span></h1><p class="row"><a class="btn" href="<?= h($B) ?>/">Ver el catálogo</a></p></div></main></body></html><?php exit; }
$plain = strip_tags(str_replace('*', '', (string)$p['title']));
$imgs = array_map(fn($im) => $B . '/uploads/' . rawurlencode($im), $p['images']);
$sale = product_for_sale($p);
$rel = relacionados($p, tienda_products());
$err = isset($_GET['err']) ? mb_substr((string)$_GET['err'], 0, 160) : '';
$paras = array_values(array_filter(array_map('trim', preg_split('/\R{2,}/', (string)$p['long']) ?: [])));
$ar = preg_match('~^\d+/\d+$~', (string)$p['ar']) ? $p['ar'] : '3/4';
$typeLbl = types()[$p['type']] ?? '';
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?= h($plain) ?> · EstrategIA Descargables</title>
<meta name="description" content="<?= h(mb_substr((string)$p['desc'], 0, 160)) ?>">
<meta property="og:title" content="<?= h($plain) ?>"><meta property="og:description" content="<?= h(mb_substr((string)$p['desc'], 0, 200)) ?>">
<meta property="og:image" content="<?= h(site_url('uploads/' . rawurlencode($p['images'][0]))) ?>">
<link rel="preload" href="<?= h($B) ?>/assets/fonts/bricolage-grotesque-latin-800-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= h($B) ?>/assets/css/site.css?v=<?= $v ?>"><link rel="stylesheet" href="<?= h($B) ?>/assets/css/detalle.css?v=<?= $v ?>">
<?php require __DIR__ . "/lib/tiktok.php"; ?></head>
<body class="det" style="<?= h(theme_style((string)$p['theme'])) ?>" data-page="detalle" data-base="<?= h($B) ?>" data-title="<?= h($plain) ?>" data-pid="<?= h((string)$p['id']) ?>" data-price="<?= h((string)(float)$p['price']) ?>">
<header class="pad solid" id="hdr"><a class="logo" href="<?= h($B) ?>/"><img class="mark" src="<?= h($B) ?>/assets/img/logo-emblema.png" alt="" width="34" height="34">EstrategIA<small>Descargables</small></a>
<nav class="nav"><a class="volver" href="<?= h(seccion_url(!en_agendas($p) ? 'mente-clara' : ($p['type'] === 'excel' ? 'excels' : 'agendas'))) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg><?= !en_agendas($p) ? 'Cuadernos' : ($p['type'] === 'excel' ? 'Excels' : 'Agendas') ?></a><a class="btn" href="#comprar">Comprar</a></nav></header>

<main class="dwrap">
  <section class="gal<?= count($imgs) > 1 ? '' : ' una' ?>" aria-label="Fotos del producto">
    <?php $g0 = @getimagesize(UPLOAD_DIR . '/' . $p['images'][0]) ?: [3, 4]; ?><button class="main" id="gmain" aria-label="Ampliar foto"><img id="gimg" src="<?= h($imgs[0]) ?>" width="<?= (int)$g0[0] ?>" height="<?= (int)$g0[1] ?>" alt="<?= h($plain) ?> — página 1"></button>
    <?php if (count($imgs) > 1): ?><div class="thumbs"><?php foreach ($imgs as $i => $src): ?><button type="button" class="th<?= $i === 0 ? ' on' : '' ?>" data-i="<?= $i ?>" aria-label="Ver foto <?= $i + 1 ?>"><img src="<?= h($src) ?>" alt="" loading="lazy"></button><?php endforeach; ?></div><?php endif; ?>
  </section>

  <section class="dinfo">
    <?php franja_tema($p); ?>
    <div class="k" style="color:var(--tag)"><?= h($p['kicker'] ?: $typeLbl) ?></div>
    <h1><?= title_html((string)$p['title']) ?></h1>
    <?php if ($p['price'] > 0): ?><div class="price"><?= price_html($p) ?><small>ARS · pago único<?php if (!empty($p['antes'])): ?> · Oferta de fin de año hasta el <?= h(promo()['fecha']) ?><?php endif; ?></small></div><?php endif; ?>
    <p class="lead"><?= h($p['desc']) ?></p>

    <div class="buy" id="comprar">
    <p class="sinenv"><b>Es un archivo digital.</b> No enviamos ningún producto físico. <button type="button" data-guia data-trk="click:Cómo funciona (producto)">Ver cómo funciona</button></p>
    <?php if ($sale): ?>
      <?php if ($err): ?><div class="alert"><?= h($err) ?></div><?php endif; ?>
      <form method="post" action="<?= h($B) ?>/comprar.php">
        <input type="hidden" name="slug" value="<?= h($p['id']) ?>">
        <input type="text" name="web" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">
        <label>Tu email<input type="email" name="email" required maxlength="190" placeholder="nombre@correo.com" autocomplete="email"><small>Ahí te mandamos el enlace de descarga.</small></label>
        <?php modelos_html($p); ?>
        <?php sumar_html($rel['sumar'], es_mc($p) ? 'Armá tu kit: sumalo a esta compra' : 'Sumalo a esta compra'); ?>
        <?php if (mp_configured()): ?><button class="btn big" type="submit" name="metodo" value="mp" data-base-ars="<?= h((string)(float)$p['price']) ?>">Comprar · <?= h(format_price($p['price'])) ?></button><?php endif; ?>
        <?php if (pp_available($p)): ?><button class="btn <?= mp_configured() ? 'o ' : 'big' ?>" type="submit" name="metodo" value="paypal" data-base-usd="<?= h((string)pp_usd_amount($p)) ?>" style="margin-top:10px;width:100%"><?= mp_configured() ? 'Pagar desde el exterior · USD ' . h(number_format(pp_usd_amount($p), 2)) . ' (PayPal)' : 'Comprar · USD ' . h(number_format(pp_usd_amount($p), 2)) . ' (PayPal)' ?></button><small>¿Tu tarjeta es de otro país? Pagá en dólares con PayPal: tarjeta internacional o cuenta PayPal.</small><?php endif; ?>
      </form>
      <ul class="trust"><li><?= mp_configured() ? 'Pago seguro con Mercado Pago' . (pp_available($p) ? ' o PayPal' : '') : 'Pago seguro con PayPal' ?></li><li>Descarga al instante</li><li>Producto digital: no se envía nada físico</li></ul>
    <?php else: ?>
      <button class="btn big" type="button" disabled aria-disabled="true"><?= $p['price'] > 0 ? 'Comprar · ' . h(format_price($p['price'])) : 'Comprar' ?></button>
      <p class="soon">No disponible por ahora. Si lo querés ya, escribinos y te lo pasamos.</p>
      <p class="row"><a class="btn o" href="https://wa.me/5491126425994" target="_blank" rel="noopener">Escribir por WhatsApp</a></p>
    <?php endif; ?>
    </div>

    <?php if ($rel['kit']): ?><a class="alkit" href="<?= h(product_url((string)$rel['kit']['id'])) ?>"><img src="<?= h($B) ?>/uploads/<?= h(rawurlencode($rel['kit']['images'][0])) ?>" alt="" width="60" height="60" loading="lazy"><span><b>¿La querés con todo? Mirá el <?= h(titulo_plano($rel['kit'])) ?></b><small><?= h((string)$rel['kit']['desc']) ?></small></span><em><?= h(format_price((float)$rel['kit']['price'])) ?></em></a><?php endif; ?>
    <dl class="datos"><?php foreach (ficha_uso($p) as $k => $t): if ($t === '') continue; ?><div><dt><?= h($k) ?></dt><dd><?= h($t) ?></dd></div><?php endforeach; ?></dl>
    <?php if ($p['feats']): ?><h2>Qué incluye</h2><ul class="feats"><?php foreach ($p['feats'] as $f): ?><li><?= h($f) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php if ($p['meta']): ?><div class="meta"><?php foreach ($p['meta'] as $m): ?><span><?= h($m) ?></span><?php endforeach; ?></div><?php endif; ?>
    <?php if ($paras): ?><details class="mas"><summary><span>Leer todo el detalle</span></summary><?php foreach ($paras as $para): ?><p class="body"><?= nl2br(h($para)) ?></p><?php endforeach; ?></details><?php endif; ?>
  </section>
</main>
<?php mas_html($rel['mas']); ?>

<?php guia_burbuja($p['type'] === 'excel' ? 'excel' : (!en_agendas($p) ? 'cuadernos' : (es_mc($p) ? 'telefono' : ['telefono' => 'notas', 'interactivas' => 'interactivas', 'imprimir' => 'imprimir', 'kits' => 'kit'][uso_de($p)])), !(promo() && promo_alcanza($p) && $sale)); ?>
<?php if (promo_alcanza($p) && $sale) promo_bubble('#comprar', 0, (int)($p['off'] ?? 0), (float)$p['price']); ?>
<?php $footBack = true; include __DIR__ . '/lib/footer.php'; ?>

<div class="lb" id="lb" role="dialog" aria-modal="true" aria-label="Vista ampliada"><img id="lbi" alt=""><button class="x" id="lbx" aria-label="Cerrar">✕</button><button class="pv" id="lbp" aria-label="Anterior">‹</button><button class="nx" id="lbn" aria-label="Siguiente">›</button><div class="cap" id="lbc"></div></div>
<script>window.__IMGS=<?= json_encode($imgs, JSON_UNESCAPED_SLASHES) ?>;window.__TITLE=<?= json_encode($plain, JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="<?= h($B) ?>/assets/js/detalle.js?v=<?= $v ?>" defer></script>
<script src="<?= h($B) ?>/assets/js/carrito.js?v=<?= $v ?>" defer></script>
<script src="<?= h($B) ?>/assets/js/track.js?v=<?= $v ?>" defer></script>
<script src="<?= h($B) ?>/assets/js/tt-events.js?v=<?= $v ?>" defer></script>
<script>addEventListener("load",function(){if(window.ttEvent){var d=document.body.dataset,x={contents:[{content_id:d.pid,content_type:"product",content_name:d.title}]};if(+d.price>0){x.value=+d.price;x.currency="ARS"}ttEvent("ViewContent",x)}})</script>
</body></html>
