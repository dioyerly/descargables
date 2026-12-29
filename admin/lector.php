<?php
declare(strict_types=1);
// Lector YOYI'R: precios, códigos de acceso, pedidos de Etsy y clientes
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/admin_ui.php';
require_once __DIR__ . '/../lib/lector.php';
require_login();
if (!lector_ready()) { header('Location: setup.php'); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = (string)($_POST['act'] ?? ''); $n = fn(string $k): string => (string)(int)preg_replace('/\D+/', '', (string)($_POST[$k] ?? ''));
    if ($act === 'precios') {
        setting_set('lector_anio', $n('anio')); setting_set('lector_junto', $n('junto'));
        flash('Precios guardados. Quien ya está suscripto sigue pagando el precio con el que empezó.');
    } elseif ($act === 'codigo') {
        $e = envio_email((string)($_POST['email'] ?? '')); $pl = (string)($_POST['plan'] ?? ''); if ($pl !== 'siempre' && !lector_meses($pl)) $pl = 'anio'; $cod = lector_acc_nuevo('panel', $pl, null, $e);
        flash("Código creado: $cod" . ($e !== '' ? ". Se lo mandamos a $e." : '. Copialo y mandáselo a la persona.'));
    } elseif ($act === 'anular') { lector_acc_anular('codigo', (string)($_POST['codigo'] ?? '')); flash('Listo: ese código ya no sirve y se quitó el acceso que había dado.');
    } elseif ($act === 'google') {
        $id = trim((string)($_POST['gid'] ?? '')); $sec = trim((string)($_POST['gsec'] ?? '')) ?: lector_g('secret');
        if (!preg_match('/^[\w-]+\.apps\.googleusercontent\.com$/', $id) || $sec === '') flash('Revisá las claves: el ID termina en .apps.googleusercontent.com y también hace falta el secreto.', 'err');
        elseif (($m = lector_g_probar($id, $sec)) !== '') flash($m, 'err');
        elseif (!lector_g_guardar($id, $sec)) flash('No se pudieron guardar las claves en el servidor.', 'err');
        else flash('Listo. Google aceptó las claves y el botón «Entrar con Google» ya aparece en la app.');
    } elseif ($act === 'etsy') {
        $ok = !empty($_POST['ok']); lector_etsy_marcar((string)($_POST['pedido'] ?? ''), $ok); flash($ok ? 'Pedido confirmado.' : 'Listo: ese pedido quedó rechazado y se le quitó el acceso.');
    }
    header('Location: lector.php'); exit;
}
$ac = db()->query('SELECT a.*, c.email usado_por FROM lector_accesos a LEFT JOIN lector_clientes c ON c.id=a.cliente_id ORDER BY a.created_at DESC LIMIT 200')->fetchAll();
$cl = db()->query("SELECT c.*, (SELECT GROUP_CONCAT(CONCAT(CASE p.plan WHEN 'mes' THEN 'mensual' WHEN 'anio' THEN '12 meses' WHEN 'm1' THEN '1 mes' ELSE CONCAT(SUBSTRING(p.plan,2),' meses') END,' ',p.estado) ORDER BY p.id DESC SEPARATOR ', ') FROM lector_pagos p WHERE p.cliente_id=c.id AND p.estado<>'pending') pagos FROM lector_clientes c ORDER BY (c.hasta > NOW()) DESC, c.id DESC LIMIT 200")->fetchAll();
$act = (int)db()->query('SELECT COUNT(*) FROM lector_clientes WHERE hasta > NOW()')->fetchColumn();
$v = fn(string $k): string => (float)setting($k, '0') > 0 ? rtrim(rtrim(setting($k, '0'), '0'), '.') : ''; $i = fn(string $k): string => (int)setting($k, '0') > 0 ? (string)(int)setting($k, '0') : '';
$et = db()->query("SELECT e.*, c.email FROM lector_etsy e JOIN lector_clientes c ON c.id=e.cliente_id ORDER BY (e.estado='nuevo') DESC, e.created_at DESC LIMIT 200")->fetchAll();
admin_head("Lector YOYI'R"); ?>
<div class="head"><div><h1>Lector YOYI'R</h1><p class="muted"><?= $act ?> <?= $act === 1 ? 'cliente con plan' : 'clientes con plan' ?></p></div><a class="btn" href="../lector/" target="_blank" rel="noopener">Abrir la app ↗</a></div>
<?php show_flash(); ?>
<div class="card"><h2>Precios del plan</h2>
  <p class="muted" style="margin-bottom:14px">Es lo que paga quien quiere usar la app. Poné el precio de 12 meses y los demás se calculan solos: por mes cuestan un 15 % más que el de 12 meses. El segundo es el precio de 12 meses cuando la suman a una agenda; si lo dejás vacío, se cobra el mismo.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="precios"><div class="two">
    <label>12 meses, en pesos<input name="anio" inputmode="numeric" value="<?= h($i('lector_anio')) ?>"></label>
    <label>12 meses, sumada a una agenda o cuaderno<input name="junto" inputmode="numeric" value="<?= h($i('lector_junto')) ?>"></label>
</div>
    <?php $pr = lector_precios(); ?><div style="overflow:auto;margin:4px 0 16px"><table class="tbl"><thead><tr><th>Plan</th><th>Pesos</th><th>PayPal</th></tr></thead><tbody><?php foreach (LECTOR_PLANES as $k => $_): $u = (float)($pr['ext']->USD[$k] ?? 0); ?><tr><td><?= h(lector_plan_nombre($k)) ?></td><td><?= h(format_price(lector_precio($k))) ?></td><td><?= $u >= 1 ? 'USD ' . h(number_format($u, 2, ',', '.')) : 'No disponible: es menos de USD 1' ?></td></tr><?php endforeach; ?></tbody></table></div><p class="muted" style="margin:0 0 14px">PayPal cobra en dólares, al cambio oficial de hoy. Se actualiza solo.</p>
    <button class="btn" type="submit">Guardar precios</button></form></div>
<div class="card"><h2>Compras de Etsy</h2>
  <p class="muted" style="margin-bottom:14px">El comprador escribe su número de pedido como código y crea su cuenta. Te llega un correo con un botón para confirmarlo; hasta que lo confirmes no entra. Después tiene acceso para siempre. Si no querés que espere, creale un código abajo y mandáselo por mensaje de Etsy. Enlace para el PDF: <b><?= h(site_url('lector/?etsy=1')) ?></b></p>
  <?php if (!$et): ?><p class="muted">Todavía no hay pedidos.</p><?php else: ?><div style="max-height:380px;overflow:auto"><table class="tbl"><thead><tr><th>Pedido</th><th>Correo</th><th>Fecha</th><th></th></tr></thead><tbody>
  <?php foreach ($et as $r): ?><tr><td><?= h($r['pedido']) ?></td><td><?= h($r['email']) ?></td><td><?= h(date('d/m/Y', (int)strtotime((string)$r['created_at']))) ?></td><td><form method="post" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="act" value="etsy"><input type="hidden" name="pedido" value="<?= h($r['pedido']) ?>"><?php if ($r['estado'] === 'ok'): ?><span>Confirmado</span><?php elseif ($r['estado'] === 'no'): ?><span>Rechazado</span><?php endif; ?><?php if ($r['estado'] !== 'ok'): ?><button class="btn" name="ok" value="1">Confirmar</button><?php endif; ?><?php if ($r['estado'] !== 'no'): ?><button class="btn o" name="ok" value="" onclick="return confirm('¿Quitarle el acceso a este cliente?')">Rechazar</button><?php endif; ?></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<div class="card"><h2>Entrar con Google</h2>
  <p class="muted" style="margin-bottom:14px"><?= lector_google_ok() ? 'Está activo. Tus clientes pueden entrar con Google y guardar en su propio Drive.' : 'Todavía no está activo. Pegá acá las dos claves que te da Google y se activa.' ?> Se guardan solo en tu servidor. Dirección de vuelta para Google: <b style="overflow-wrap:anywhere"><?= h(lector_google_vuelta()) ?></b></p>
  <form method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="act" value="google"><div class="two"><label>ID de cliente<input name="gid" value="<?= h(lector_g('client_id')) ?>" autocomplete="off" required></label><label>Secreto<input type="password" name="gsec" autocomplete="new-password" placeholder="<?= lector_g('secret') !== '' ? 'Guardado' : '' ?>"></label></div><button class="btn" type="submit">Probar y guardar</button></form></div>
<div class="card"><h2>Códigos de acceso</h2>
  <p class="muted" style="margin-bottom:14px">Los de las ventas se crean y se mandan solos. Acá podés crear uno para un regalo o para una venta por otro lado. Cada código sirve una vez.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="codigo"><div class="two"><label>Correo (opcional: se lo mandamos)<input name="email" inputmode="email" autocomplete="off"></label><label>Cuánto dura<select name="plan"><option value="anio">12 meses</option><option value="m6">6 meses</option><option value="m3">3 meses</option><option value="m1">1 mes</option><option value="siempre">Para siempre</option></select></label></div><button class="btn" type="submit">Crear código</button></form>
  <?php if ($ac): ?><div style="max-height:420px;overflow:auto;margin-top:18px"><table class="tbl"><thead><tr><th>Código</th><th>De dónde</th><th>Comprador</th><th>Estado</th><th></th></tr></thead><tbody>
  <?php foreach ($ac as $r): ?><tr><td><b><?= h($r['codigo']) ?></b><br><small><?= h(['mes' => 'Por mes', 'siempre' => 'Para siempre'][$r['plan']] ?? lector_plan_nombre((string)$r['plan'])) ?></small></td><td><?= h(['tienda' => 'Tienda', 'mes' => 'Suscripción', 'panel' => 'Creado acá'][$r['origen']] ?? $r['origen']) ?><br><small><?= h(date('d/m/Y', (int)strtotime((string)$r['created_at']))) ?></small></td><td><?= h($r['email']) ?></td><td><?= $r['estado'] === 'usado' ? 'Usado por ' . h((string)$r['usado_por']) : ($r['estado'] === 'anulado' ? 'Anulado' : 'Sin usar') ?></td><td><?php if ($r['estado'] !== 'anulado' && $r['plan'] !== 'mes'): ?><form method="post" onsubmit="return confirm('¿Anular este código? Si ya lo usaron, se les quita el acceso.')"><?= csrf_field() ?><input type="hidden" name="act" value="anular"><input type="hidden" name="codigo" value="<?= h($r['codigo']) ?>"><button class="btn o" type="submit">Anular</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<div class="card"><h2>Clientes</h2><?php if (!$cl): ?><p class="muted">Todavía no entró nadie con su correo.</p><?php else: ?><div style="overflow:auto"><table class="tbl"><thead><tr><th>Correo</th><th>Plan hasta</th><th>Pagos</th></tr></thead><tbody>
  <?php foreach ($cl as $c): $ok = $c['hasta'] && strtotime((string)$c['hasta']) > time(); ?><tr><td><?= h($c['email']) ?></td><td><?= (string)$c['hasta'] >= '2090' ? 'Para siempre' : ($c['hasta'] ? h(date('d/m/Y', (int)strtotime((string)$c['hasta']))) . ($ok ? '' : ' (vencido)') : 'Sin plan') ?></td><td><?= h((string)($c['pagos'] ?? '') . ($c['nota'] !== '' ? ' ' . $c['nota'] : '')) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<?php admin_foot();
