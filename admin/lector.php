<?php
declare(strict_types=1);
// Lector YOYI'R: precios del plan, PDF que se abren gratis y clientes
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/admin_ui.php';
require __DIR__ . '/../lib/lector.php';
require_login();
if (!lector_ready()) { header('Location: setup.php'); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = (string)($_POST['act'] ?? ''); $n = fn(string $k): string => (string)(int)preg_replace('/\D+/', '', (string)($_POST[$k] ?? ''));
    if ($act === 'precios') {
        setting_set('lector_mes', $n('mes')); setting_set('lector_anio', $n('anio'));
        flash('Precios guardados. Quien ya está suscripto sigue pagando el precio con el que empezó.');
    } elseif ($act === 'pdf') {   // lo manda el navegador: solo las huellas, no el archivo
        lector_alta((string)($_POST['sha'] ?? ''), (string)($_POST['huella'] ?? ''), trim((string)($_POST['nombre'] ?? '')) ?: 'PDF'); http_response_code(204); exit;
    } elseif ($act === 'quitar') {
        db()->prepare('DELETE FROM lector_huellas WHERE id=?')->execute([(int)($_POST['id'] ?? 0)]); flash('Listo. Ese PDF ya no se abre gratis para archivos nuevos.');
    } elseif ($act === 'google') {
        $id = trim((string)($_POST['gid'] ?? '')); $sec = trim((string)($_POST['gsec'] ?? '')) ?: lector_g('secret');
        if (!preg_match('/^[\w-]+\.apps\.googleusercontent\.com$/', $id) || $sec === '') flash('Revisá las claves: el ID termina en .apps.googleusercontent.com y también hace falta el secreto.', 'err');
        elseif (($m = lector_g_probar($id, $sec)) !== '') flash($m, 'err');
        elseif (!lector_g_guardar($id, $sec)) flash('No se pudieron guardar las claves en el servidor.', 'err');
        else flash('Listo. Google aceptó las claves y el botón «Entrar con Google» ya aparece en la app.');
    } elseif ($act === 'etsy') {
        $ok = !empty($_POST['ok']); lector_etsy_marcar((string)($_POST['pedido'] ?? ''), $ok); flash($ok ? 'Pedido confirmado.' : 'Listo: ese pedido quedó rechazado y se le quitó el acceso.');
    } elseif ($act === 'regalo') {
        $e = mb_strtolower(trim((string)($_POST['email'] ?? ''))); $d = max(1, min(3650, (int)($_POST['dias'] ?? 0)));
        if (!filter_var($e, FILTER_VALIDATE_EMAIL)) flash('Escribí un correo válido.', 'err');
        else { $c = lector_cliente($e, true); db()->prepare('UPDATE lector_clientes SET hasta=DATE_ADD(GREATEST(NOW(), COALESCE(hasta, NOW())), INTERVAL ? DAY), nota=? WHERE id=?')->execute([$d, 'Cortesía', $c['id']]); flash("Listo: $e puede usar cualquier agenda $d días más. Tiene que entrar en el Lector con ese correo."); }
    }
    header('Location: lector.php'); exit;
}
$faltan = lector_sync_tienda(5); $q = trim((string)($_GET['q'] ?? ''));
$hu = db()->prepare('SELECT * FROM lector_huellas WHERE nombre LIKE ? ORDER BY usos DESC, id DESC LIMIT 300'); $hu->execute(['%' . addcslashes($q, '%_\\') . '%']); $hu = $hu->fetchAll();
$tot = (int)db()->query('SELECT COUNT(*) FROM lector_huellas')->fetchColumn();
$cl = db()->query("SELECT c.*, (SELECT GROUP_CONCAT(CONCAT(IF(p.plan='mes','mensual','anual'),' ',p.estado) ORDER BY p.id DESC SEPARATOR ', ') FROM lector_pagos p WHERE p.cliente_id=c.id AND p.estado<>'pending') pagos FROM lector_clientes c ORDER BY (c.hasta > NOW()) DESC, c.id DESC LIMIT 200")->fetchAll();
$act = (int)db()->query('SELECT COUNT(*) FROM lector_clientes WHERE hasta > NOW()')->fetchColumn();
$v = fn(string $k): string => (float)setting($k, '0') > 0 ? rtrim(rtrim(setting($k, '0'), '0'), '.') : ''; $i = fn(string $k): string => (int)setting($k, '0') > 0 ? (string)(int)setting($k, '0') : '';
$et = db()->query("SELECT e.*, c.email FROM lector_etsy e JOIN lector_clientes c ON c.id=e.cliente_id ORDER BY (e.estado='nuevo') DESC, e.created_at DESC LIMIT 200")->fetchAll();
admin_head("Lector YOYI'R"); ?>
<div class="head"><div><h1>Lector YOYI'R</h1><p class="muted"><?= $act ?> <?= $act === 1 ? 'cliente con plan' : 'clientes con plan' ?> · <?= $tot ?> PDF que se abren gratis</p></div><a class="btn" href="../lector/" target="_blank" rel="noopener">Abrir la app ↗</a></div>
<?php show_flash(); ?>
<div class="card"><h2>Precios del plan</h2>
  <p class="muted" style="margin-bottom:14px">Es lo que paga quien quiere usar agendas de otras marcas. Tus agendas y cuadernos siempre se abren gratis. Si dejás un precio vacío, esa opción no aparece.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="precios"><div class="two">
    <label>Por mes, en pesos (se renueva solo)<input name="mes" inputmode="numeric" value="<?= h($i('lector_mes')) ?>"></label>
    <label>Por año, en pesos (un solo pago)<input name="anio" inputmode="numeric" value="<?= h($i('lector_anio')) ?>"></label>
</div>
    <?php if ($ex = (array)lector_precios()['ext']): ?><p class="muted" style="margin:4px 0 14px">Desde el exterior, al cambio oficial de hoy: <?= h(implode(' · ', array_map(fn($k, $x) => ['USD' => 'USD', 'EUR' => '€', 'BRL' => 'R$'][$k] . ' ' . number_format($x['mes'], 2, ',', '.') . ' por mes y ' . number_format($x['anio'], 2, ',', '.') . ' por año', array_keys($ex), $ex))) ?>. Se actualiza solo. PayPal siempre cobra en dólares.</p><?php endif; ?>
    <button class="btn" type="submit">Guardar precios</button></form></div>
<div class="card"><h2>Compras de Etsy</h2>
  <p class="muted" style="margin-bottom:14px">Cada comprador escribe su número de pedido y entra al momento, con acceso a cualquier agenda para siempre. Un pedido sirve para una sola persona. Fijate que el número exista en Etsy: si no existe o devolviste el dinero, rechazalo y se le quita el acceso. Enlace para el PDF: <b><?= h(site_url('lector/?etsy=1')) ?></b></p>
  <?php if (!$et): ?><p class="muted">Todavía no hay pedidos.</p><?php else: ?><div style="max-height:380px;overflow:auto"><table class="tbl"><thead><tr><th>Pedido</th><th>Correo</th><th>Fecha</th><th></th></tr></thead><tbody>
  <?php foreach ($et as $r): ?><tr><td><?= h($r['pedido']) ?></td><td><?= h($r['email']) ?></td><td><?= h(date('d/m/Y', (int)strtotime((string)$r['created_at']))) ?></td><td><form method="post" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="act" value="etsy"><input type="hidden" name="pedido" value="<?= h($r['pedido']) ?>"><?php if ($r['estado'] === 'ok'): ?><span>Confirmado</span><?php elseif ($r['estado'] === 'no'): ?><span>Rechazado</span><?php endif; ?><?php if ($r['estado'] !== 'ok'): ?><button class="btn" name="ok" value="1">Confirmar</button><?php endif; ?><?php if ($r['estado'] !== 'no'): ?><button class="btn o" name="ok" value="" onclick="return confirm('¿Quitarle el acceso a este cliente?')">Rechazar</button><?php endif; ?></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<div class="card"><h2>Entrar con Google</h2>
  <p class="muted" style="margin-bottom:14px"><?= lector_google_ok() ? 'Está activo. Tus clientes pueden entrar con Google y guardar en su propio Drive.' : 'Todavía no está activo. Pegá acá las dos claves que te da Google y se activa.' ?> Se guardan solo en tu servidor. Dirección de vuelta para Google: <b style="overflow-wrap:anywhere"><?= h(lector_google_vuelta()) ?></b></p>
  <form method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="act" value="google"><div class="two"><label>ID de cliente<input name="gid" value="<?= h(lector_g('client_id')) ?>" autocomplete="off" required></label><label>Secreto<input type="password" name="gsec" autocomplete="new-password" placeholder="<?= lector_g('secret') !== '' ? 'Guardado' : '' ?>"></label></div><button class="btn" type="submit">Probar y guardar</button></form></div>
<div class="card"><h2>PDF que se abren gratis</h2>
  <p class="muted" style="margin-bottom:14px">Los de tus productos se suman solos<?= $faltan ? " (faltan leer $faltan: recargá la página)" : '' ?>. Si vendés uno que no está en la tienda, agregalo acá. El archivo no se sube: solo se guarda su huella para reconocerlo.</p>
  <label class="btn o" style="display:inline-block;cursor:pointer">Agregar PDF<input type="file" id="pdfs" accept=".pdf" multiple style="position:absolute;opacity:0;width:1px;height:1px"></label> <span id="est" role="status"></span>
  <form style="margin:16px 0"><input name="q" value="<?= h($q) ?>" placeholder="Buscar por nombre" aria-label="Buscar por nombre"></form>
  <div style="max-height:380px;overflow:auto"><table class="tbl"><thead><tr><th>Nombre</th><th>Veces abierto</th><th></th></tr></thead><tbody>
  <?php foreach ($hu as $r): ?><tr><td><?= h($r['nombre']) ?></td><td><?= (int)$r['usos'] ?></td><td><form method="post" onsubmit="return confirm('¿Quitar este PDF de la lista?')"><?= csrf_field() ?><input type="hidden" name="act" value="quitar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn o" type="submit">Quitar</button></form></td></tr><?php endforeach; ?></tbody></table></div></div>
<div class="card"><h2>Regalar acceso</h2><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="regalo"><div class="two"><label>Correo del cliente<input name="email" inputmode="email" autocomplete="off" required></label><label>Días<input name="dias" inputmode="numeric" value="365" required></label></div><button class="btn" type="submit">Dar acceso</button></form></div>
<div class="card"><h2>Clientes</h2><?php if (!$cl): ?><p class="muted">Todavía no entró nadie con su correo.</p><?php else: ?><div style="overflow:auto"><table class="tbl"><thead><tr><th>Correo</th><th>Plan hasta</th><th>Pagos</th></tr></thead><tbody>
  <?php foreach ($cl as $c): $ok = $c['hasta'] && strtotime((string)$c['hasta']) > time(); ?><tr><td><?= h($c['email']) ?></td><td><?= (string)$c['hasta'] >= '2090' ? 'Para siempre' : ($c['hasta'] ? h(date('d/m/Y', (int)strtotime((string)$c['hasta']))) . ($ok ? '' : ' (vencido)') : 'Sin plan') ?></td><td><?= h((string)($c['pagos'] ?? '') . ($c['nota'] !== '' ? ' ' . $c['nota'] : '')) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<script src="../lector/libs/pdf.min.js"></script><script src="../lector/huella.js?v=<?= (int)@filemtime(__DIR__ . '/../lector/huella.js') ?>"></script>
<script>pdfjsLib.GlobalWorkerOptions.workerSrc='../lector/libs/pdf.worker.min.js';
document.getElementById('pdfs').onchange=async function(){var e=document.getElementById('est'),n=0,m=0;for(const f of this.files){e.textContent='Leyendo '+f.name+'…';try{const b=await f.arrayBuffer(),sha=await hex64(b);const p=await pdfjsLib.getDocument({data:new Uint8Array(b),isEvalSupported:false}).promise,d=new FormData();d.set('act','pdf');d.set('csrf',<?= json_encode(csrf_token()) ?>);d.set('sha',sha);d.set('huella',await huellaTexto(p));d.set('nombre',f.name.replace(/\.pdf$/i,''));const r=await fetch('lector.php',{method:'POST',body:d});if(!r.ok)throw 0;n++}catch(x){m++}}e.textContent=(m?m+' no se pudieron leer. ':'')+n+' agregados.';if(n)setTimeout(function(){location.reload()},1200)}</script>
<?php admin_foot();
