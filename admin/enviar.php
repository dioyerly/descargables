<?php
declare(strict_types=1);
// Enviar un producto por mail a alguien que compró afuera de la tienda (Mercado Libre, WhatsApp…)
require __DIR__ . '/../lib/auth.php';
require __DIR__ . '/../lib/admin_ui.php';
require_login();
if (!db_ready()) { header('Location: setup.php'); exit; }
$plazos = [7 => '7 días', 30 => '30 días', 90 => '90 días', 365 => '1 año'];
$todos = array_values(array_filter(load_products(), fn($p) => !empty($p['pk']) && empty($p['landing'])));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = (string)($_POST['act'] ?? '');
    $avisar = function (array $o, string $ok): void {
        if (envio_mail($o)) flash($ok . ' ' . $o['buyer_email'] . ': ' . $o['product_title'] . '.');
        else flash('El enlace quedó creado, pero el servidor no pudo mandar el mail a ' . $o['buyer_email'] . '. Copiá el enlace de la lista de abajo y mandáselo vos.', 'err');
    };
    if ($act === 'enviar') {
        $nonce = (string)($_POST['nonce'] ?? '');
        if ($nonce === '' || !hash_equals((string)($_SESSION['envio_nonce'] ?? ''), $nonce)) { flash('Ese envío ya se hizo. Fijate en la lista de abajo.', 'warn'); header('Location: enviar.php'); exit; }
        $txt = (string)($_POST['email'] ?? ''); $email = envio_email($txt); $dias = (int)($_POST['dias'] ?? 30); $ids = array_map('intval', (array)($_POST['p'] ?? [])); $mod = (array)($_POST['modelo'] ?? []);
        $items = []; $err = '';
        foreach ($todos as $p) if (in_array($p['pk'], $ids, true)) {
            if (!envio_listo($p)) { $err = 'A «' . titulo_plano($p) . '» le falta el archivo. Subilo desde Productos.'; break; }
            $c = con_modelo($p, (string)($mod[$p['pk']] ?? ''));
            if (!$c) { $err = 'Elegí el color de «' . titulo_plano($p) . '».'; break; }
            $items[] = $c;
        }
        if ($email === '') $err = 'Escribí un solo mail, bien completo. Por ejemplo: ana@gmail.com';
        elseif ($err === '' && !$items) $err = 'Elegí al menos un producto.';
        if ($err !== '') { flash($err, 'err'); $_SESSION['envio_form'] = ['email' => mb_substr($txt, 0, 300), 'p' => $ids, 'modelo' => array_map('strval', array_filter($mod, 'is_scalar')), 'dias' => $dias]; header('Location: enviar.php'); exit; }
        unset($_SESSION['envio_nonce'], $_SESSION['envio_form']);
        try { $avisar(envio_crear($items, $email, isset($plazos[$dias]) ? $dias : 30), 'Enviado a'); }
        catch (Throwable $e) { error_log('envio: ' . $e->getMessage()); flash('No se pudo guardar el envío. Probá de nuevo.', 'err'); }
    } elseif ($act === 'reenviar') {
        $o = order_by_code((string)($_POST['code'] ?? '')); $email = envio_email((string)($_POST['email'] ?? ''));
        if (!$o || $o['method'] !== 'ml' || $o['status'] !== 'paid') flash('No encontramos ese envío.', 'err');
        elseif ($email === '') flash('Ese mail no es válido. No se reenvió nada.', 'err');
        else {
            // si estaba por vencer, vuelve a tener 30 días; con otro mail, el enlace viejo deja de servir
            $tok = $email === $o['buyer_email'] ? $o['token'] : bin2hex(random_bytes(24));
            db()->prepare('UPDATE orders SET buyer_email=?, token=?, downloads=0, expires_at=GREATEST(expires_at, DATE_ADD(NOW(), INTERVAL 30 DAY)) WHERE id=?')->execute([$email, $tok, $o['id']]);
            $avisar(order_by_code($o['code']) ?? $o, 'Reenviado a');
        }
    }
    header('Location: enviar.php'); exit;
}

start_secure_session();
$_SESSION['envio_nonce'] = $nonce = bin2hex(random_bytes(12));
$fm = $_SESSION['envio_form'] ?? []; unset($_SESSION['envio_form']);
$frec = envios_frecuentes();
usort($todos, fn($a, $b) => [envio_listo($b), $frec[$b['pk']] ?? 0] <=> [envio_listo($a), $frec[$a['pk']] ?? 0]);
$hist = db()->query("SELECT * FROM orders WHERE method='ml' ORDER BY id DESC LIMIT 100")->fetchAll();
admin_head('Enviar'); ?>
<div class="head"><div><h1>Enviar por mail</h1><p class="muted">Para lo que vendés por Mercado Libre u otro lado. La persona recibe un mail con el botón para descargar.</p></div></div>
<?php show_flash(); ?>
<form method="post" class="card env" id="env"><?= csrf_field() ?><input type="hidden" name="act" value="enviar"><input type="hidden" name="nonce" value="<?= h($nonce) ?>">
  <label for="em">1. Mail de la persona<input type="text" inputmode="email" autocomplete="off" autocapitalize="off" spellcheck="false" id="em" name="email" maxlength="300" required placeholder="ana@gmail.com" value="<?= h((string)($fm['email'] ?? '')) ?>">
    <small>Podés pegar el mensaje entero: se toma solo el mail.</small></label>
  <p class="env-s" id="sug" hidden></p>
  <label for="bus" class="env-l">2. Qué le enviás<input type="text" id="bus" autocomplete="off" placeholder="Buscar producto"></label>
  <div class="env-p" id="lst">
  <?php foreach ($todos as $p): $ok = envio_listo($p); $m = modelos($p); $t = titulo_plano($p); ?>
    <div class="env-i<?= $ok ? '' : ' no' ?>" data-t="<?= h(mb_strtolower($t)) ?>"><label><input type="checkbox" name="p[]" value="<?= $p['pk'] ?>" data-n="<?= h($t) ?>"<?= $ok ? '' : ' disabled' ?><?= $ok && in_array($p['pk'], $fm['p'] ?? [], true) ? ' checked' : '' ?>>
      <?php if (!empty($p['images'][0])): ?><img src="../uploads/<?= h(rawurlencode($p['images'][0])) ?>" alt="" loading="lazy" width="46" height="58"><?php else: ?><i></i><?php endif; ?>
      <span><b><?= h($t) ?></b><small><?= h(types()[$p['type']] ?? '') ?><?= empty($p['visible']) ? ', oculto en la tienda' : '' ?><?= !empty($frec[$p['pk']]) ? ', enviado ' . $frec[$p['pk']] . ($frec[$p['pk']] === 1 ? ' vez' : ' veces') : '' ?></small></span></label>
      <?php if (!$ok): ?><a class="btn sm o" href="edit.php?id=<?= h(rawurlencode($p['id'])) ?>">Falta el archivo</a>
      <?php elseif ($m): ?><select name="modelo[<?= $p['pk'] ?>]" aria-label="Color de <?= h($t) ?>"><option value="">Elegí el color</option><?php foreach ($m as $x): ?><option<?= ($fm['modelo'][$p['pk']] ?? '') === $x ? ' selected' : '' ?>><?= h($x) ?></option><?php endforeach; ?></select><?php endif; ?></div>
  <?php endforeach; ?>
  </div>
  <p class="muted" id="nada" hidden>No hay productos con ese nombre.</p>
  <div class="env-f"><label for="di">El enlace dura<select id="di" name="dias"><?php foreach ($plazos as $d => $n): ?><option value="<?= $d ?>"<?= $d === (int)($fm['dias'] ?? 30) ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></label>
  <button class="btn" type="submit" id="go">Enviar</button><span class="muted" id="res" aria-live="polite"></span></div>
</form>
<h2 style="margin-top:28px">Últimos envíos</h2>
<?php if (!$hist): ?><div class="card empty">Todavía no enviaste nada.</div><?php endif; ?>
<div class="plist">
<?php foreach ($hist as $o): $ven = strtotime((string)$o['expires_at']) < time(); ?>
<div class="pitem env-h"><div class="pinfo"><b><?= h($o['buyer_email']) ?></b><span class="muted"><?= h($o['product_title']) ?></span>
  <span class="tags"><em class="t-ok">Enviado <?= h(date('d/m H:i', strtotime((string)$o['created_at']))) ?></em><em class="<?= (int)$o['downloads'] ? 't-ok' : 't-off' ?>"><?= (int)$o['downloads'] ? 'Ya descargó' : 'Sin descargar' ?></em><em class="<?= $ven ? 't-warn' : 't-off' ?>"><?= $ven ? 'Venció' : 'Hasta' ?> <?= h(date('d/m/Y', strtotime((string)$o['expires_at']))) ?></em></span></div>
  <div class="pact"><button type="button" class="btn sm o cop" data-l="<?= h(download_link($o)) ?>">Copiar enlace</button>
  <details><summary class="btn sm o">Reenviar</summary><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="reenviar"><input type="hidden" name="code" value="<?= h($o['code']) ?>"><input type="text" inputmode="email" name="email" value="<?= h($o['buyer_email']) ?>" aria-label="Mail para reenviar"><button class="btn sm">Reenviar</button></form></details></div></div>
<?php endforeach; ?>
</div>
<script>
(function(){
 var $=function(i){return document.getElementById(i)},em=$('em'),bus=$('bus'),its=[].slice.call(document.querySelectorAll('.env-i')),
 plano=function(s){return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'')},
 mal={'gmial.com':'gmail.com','gmai.com':'gmail.com','gmail.con':'gmail.com','gmail.co':'gmail.com','gmail.cm':'gmail.com','gamil.com':'gmail.com','gnail.com':'gmail.com','gmal.com':'gmail.com','gmil.com':'gmail.com','gmail.com.ar':'gmail.com','hotmial.com':'hotmail.com','hotmal.com':'hotmail.com','hotmail.con':'hotmail.com','hormail.com':'hotmail.com','hotmai.com':'hotmail.com','outlok.com':'outlook.com','outlook.con':'outlook.com','yaho.com':'yahoo.com','yahoo.con':'yahoo.com'};
 function mail(){var m=em.value.match(/[A-Z0-9._%+\-]+@[A-Z0-9\-]+(?:\.[A-Z0-9\-]+)+/i);return m?m[0].toLowerCase():''}
 function ver(){var m=mail(),d=m.split('@')[1],s=$('sug'),n=its.map(function(i){return i.querySelector('[type=checkbox]:checked')}).filter(Boolean);
  s.hidden=!mal[d];if(mal[d]){s.textContent='¿Será '+m.replace(d,mal[d])+'? ';var b=document.createElement('button');b.type='button';b.className='btn sm';b.textContent='Corregir';b.onclick=function(){em.value=m.replace(d,mal[d]);ver()};s.appendChild(b)}
  $('res').textContent=n.length?(n.length===1?n[0].dataset.n:n.length+' productos')+(m?' para '+m:''):'';}
 em.addEventListener('input',ver);
 bus.addEventListener('input',function(){var q=plano(bus.value.trim()),k=0;its.forEach(function(i){var v=!q||plano(i.dataset.t).indexOf(q)>-1||!!i.querySelector(':checked[type=checkbox]');i.hidden=!v;if(v)k++});$('nada').hidden=k>0});
 bus.addEventListener('keydown',function(e){if(e.key==='Enter')e.preventDefault()});
 its.forEach(function(i){i.addEventListener('change',function(e){if(e.target.tagName==='SELECT'&&e.target.value)i.querySelector('[type=checkbox]').checked=true;var s=i.querySelector('select');if(s)s.required=i.querySelector('[type=checkbox]').checked;ver()})});
 $('env').addEventListener('submit',function(e){if(!document.querySelector('.env-i :checked[type=checkbox]')){e.preventDefault();$('res').textContent='Elegí al menos un producto.';return}$('go').disabled=true;$('go').textContent='Enviando…'});
 addEventListener('pageshow',function(e){if(e.persisted)location.reload()});
 document.querySelectorAll('.cop').forEach(function(b){b.onclick=function(){var ok=function(){b.textContent='Copiado';setTimeout(function(){b.textContent='Copiar enlace'},2000)};navigator.clipboard?navigator.clipboard.writeText(b.dataset.l).then(ok,function(){prompt('Copiá el enlace:',b.dataset.l)}):prompt('Copiá el enlace:',b.dataset.l)}});
 ver();
})();
</script>
<?php admin_foot();
