<?php
declare(strict_types=1);
// Vuelta desde Mercado Pago: confirma el pago y muestra la descarga
require __DIR__ . '/lib/bootstrap.php';
$order = db_ready() ? order_by_code((string)($_GET['o'] ?? '')) : null;
if ($order && $order['status'] !== 'paid') {
    try {
        if ($order['method'] === 'pp') { $order = pp_capture_order($order); }
        elseif (mp_configured()) {
            $pid = (string)($_GET['payment_id'] ?? $_GET['collection_id'] ?? '');
            $o2 = $pid !== '' ? mp_sync_payment_id($pid) : null;
            if (!$o2 || $o2['status'] !== 'paid') $o2 = mp_sync_by_reference($order['code']);
            if ($o2) $order = $o2;
        }
    } catch (Throwable $e) { error_log('gracias: ' . $e->getMessage()); }
}
$cod = $order && $order['status'] === 'paid' ? lector_acc_pedido($order) : ''; $solo = $cod !== '' && lector_en_pedido($order)[1];
$state = !$order ? 'none' : ($order['status'] === 'paid' ? 'paid' : ($order['status'] === 'pending' ? 'pending' : 'fail'));
$v = (string)@filemtime(__DIR__ . '/assets/js/site.js');
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Tu compra · EstrategIA Descargables</title>
<link rel="stylesheet" href="<?= h(base_path()) ?>/assets/css/site.css?v=<?= $v ?>"><link rel="stylesheet" href="<?= h(base_path()) ?>/assets/css/detalle.css?v=<?= $v ?>"><?php require __DIR__ . "/lib/tiktok.php"; ?></head>
<body class="solo">
<header class="pad solid" id="hdr"><a class="logo" href="<?= h(base_path()) ?>/"><img class="mark" src="<?= h(base_path()) ?>/assets/img/logo-emblema.png" alt="" width="34" height="34">EstrategIA<small>Descargables</small></a></header>
<main class="thanks"><div class="card">
<?php if ($state === 'paid'): ?>
  <div class="k" style="color:var(--acc)">Pago aprobado</div><h1>¡Listo! <span class="serif">Es tuyo.</span></h1>
  <p><b><?= h($order['product_title']) ?></b></p>
  <?php if ($cod !== ''): ?><div style="background:#efeaf9;color:#2e2a45;border-radius:18px;padding:20px;margin:0 0 20px;text-align:center"><p style="margin:0 0 4px">Tu código para entrar al <b>Lector YOYI'R</b> por <?= h(lector_plan_nombre(lector_plan_pedido($order))) ?> <span lang="en">(your access code)</span></p><p style="margin:0 0 14px;font-size:28px;font-weight:800;letter-spacing:2px"><?= h($cod) ?></p><a class="btn" href="<?= h(lector_link($cod)) ?>">Entrar al Lector</a><p style="margin:12px 0 0;font-size:14px">Sirve una sola vez. También te lo mandamos a <?= h($order['buyer_email']) ?>.</p></div><?php endif; ?>
  <?php if (!$solo): ?><p>Descargalo con este botón. En la página que se abre, <b>bajá primero la guía</b> y después tus archivos. También te mandamos el enlace a <b><?= h($order['buyer_email']) ?></b> (revisá la carpeta de spam si no llega).</p>
  <p class="row"><a class="btn" href="<?= h(base_path()) ?>/descargar.php?t=<?= h($order['token']) ?>">Descargar ahora</a></p>
  <small>El enlace dura <?= (int)cfg('download.days', 7) ?> días y permite hasta <?= (int)cfg('download.max', 5) ?> descargas. Guardá el archivo en un lugar seguro. Es un producto digital: no te llega nada físico.</small><?php endif; ?>
<?php elseif ($state === 'pending'): ?>
  <div class="k" style="color:var(--acc)">Pago en proceso</div><h1>Estamos <span class="serif">esperando</span> la confirmación.</h1>
  <p><?= $order['method'] === 'pp' ? 'PayPal' : 'Mercado Pago' ?> todavía no confirmó el pago (con algunos medios tarda unos minutos). Apenas se apruebe te mandamos <?= lector_en_pedido($order)[0] ? (lector_en_pedido($order)[1] ? 'tu código para entrar' : 'el enlace y tu código') : 'el enlace' ?> a <b><?= h($order['buyer_email']) ?></b>.</p>
  <p class="row"><a class="btn" href="">Actualizar</a><a class="btn o" href="<?= h(base_path()) ?>/">Volver al catálogo</a></p>
<?php elseif ($state === 'fail'): ?>
  <div class="k" style="color:var(--acc)">No se completó</div><h1>El pago <span class="serif">no se aprobó.</span></h1>
  <p>No se te cobró nada. Podés intentar de nuevo con otro medio de pago<?= $order['method'] === 'mp' && pp_configured() ? ' — si tu tarjeta es del exterior, elegí «Pagar desde el exterior (PayPal)»' : '' ?>.</p>
  <p class="row"><a class="btn" href="<?= h(base_path()) ?>/">Volver al catálogo</a></p>
<?php else: ?>
  <div class="k" style="color:var(--acc)">Compra</div><h1>No encontramos <span class="serif">ese pedido.</span></h1>
  <p class="row"><a class="btn" href="<?= h(base_path()) ?>/">Volver al catálogo</a></p>
<?php endif; ?>
</div></main>
<?php include __DIR__ . '/lib/footer.php'; ?>
<?php if ($state === 'paid'): ?><script>try{localStorage.removeItem('ei-app')}catch(e){}</script><script>(function(){var k='tt_p_<?= h((string)$order['code']) ?>';try{if(localStorage.getItem(k))return;localStorage.setItem(k,'1')}catch(e){}addEventListener('load',function(){try{if(window.ttq&&ttq.track)ttq.track('Purchase',{contents:[{content_id:<?= json_encode((string)$order['product_id']) ?>,content_type:'product',content_name:<?= json_encode((string)$order['product_title'], JSON_UNESCAPED_UNICODE) ?>}],value:<?= json_encode((float)$order['amount']) ?>,currency:<?= json_encode((string)($order['currency'] ?: 'ARS')) ?>},{event_id:'<?= h((string)$order['code']) ?>'})}catch(e){}})})()</script><?php endif; ?>
</body></html>
