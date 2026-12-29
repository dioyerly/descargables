<?php
declare(strict_types=1);
// Entrega de lo comprado (enlace privado con vencimiento y límite). Si el producto tiene varios archivos, muestra la lista.
require __DIR__ . '/lib/bootstrap.php';
function stop(string $msg, int $code = 404): void {
    http_response_code($code);
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Descarga</title><body style="font:18px system-ui;max-width:560px;margin:15vh auto;padding:0 22px;color:#1c1a17"><h1 style="font-size:28px">' . h($msg) . '</h1><p><a href="' . h(base_path()) . '/">Volver al catálogo</a></p>';
    exit;
}
if (!db_ready()) stop('Servicio no disponible.', 503);
$t = (string)($_GET['t'] ?? '');
if (!preg_match('/^[a-f0-9]{48}$/', $t)) stop('Enlace no válido.');
$st = db()->prepare("SELECT o.*, p.slug, p.file_name, p.file_orig, p.files, p.ext_url FROM orders o JOIN products p ON p.id=o.product_id WHERE o.token=? AND o.status='paid'");
$st->execute([$t]);
$o = $st->fetch();
if (!$o) stop('Enlace no válido.');
if ($o['expires_at'] && strtotime((string)$o['expires_at']) < time()) stop('Este enlace venció. Escribinos por WhatsApp y te lo renovamos.', 410);

$prods = [$o + ['t' => $o['product_title']]];   // el producto comprado y los que sumó a la misma compra
if ($jt = order_junta($o)) {
    $prods[0]['t'] = $jt[0]['t']; $prods[0]['v'] = (string)($jt[0]['v'] ?? '');
    $q = db()->prepare('SELECT file_name, file_orig, files, ext_url FROM products WHERE id=?');
    foreach (array_slice($jt, 1) as $x) { $q->execute([(int)$x['id']]); if ($r = $q->fetch()) $prods[] = $r + ['t' => $x['t'], 'v' => (string)($x['v'] ?? '')]; }
}
$cod = lector_acc_pedido($o);
$items = [];   // lo que se puede descargar: archivos + link externo
foreach ($prods as $n => $r) {
    $files = ($d = json_decode((string)$r['files'], true)) && is_array($d) ? $d : []; $pre = $n ? 's' . $n : '';
    if (!$files && $r['file_name'] !== '') $files = [['stored' => $r['file_name'], 'orig' => $r['file_orig'], 'size' => 0]];
    foreach ($files as $i => $fl) if (empty($fl['v']) || ($r['v'] ?? '') === '' || $fl['v'] === $r['v']) $items[] = ['k' => $pre . 'f' . $i, 'p' => $n, 'orig' => $fl['orig'] ?: 'descarga', 'stored' => $fl['stored'], 'size' => (int)($fl['size'] ?? 0), 'g' => (string)($fl['g'] ?? '')];
    if ($r['ext_url'] !== '' && !str_starts_with($r['ext_url'], site_url('lector/')) && safe_url($r['ext_url'])) $items[] = ['k' => $pre . 'u', 'p' => $n, 'orig' => 'Enlace de descarga', 'stored' => '', 'size' => 0, 'g' => '', 'url' => $r['ext_url']];
}
if (!$items && $cod !== '') { header('Location: ' . site_url('gracias.php?o=' . $o['code'])); exit; }
if (!$items) stop('El archivo no está disponible. Escribinos y lo resolvemos.', 500);

$limit = max(1, (int)cfg('download.max', 5)) * count($items);
$pick = (string)($_GET['f'] ?? '');

if ($pick === '') {   // varios archivos: lista de descarga
    $v = (string)max((int)@filemtime(__DIR__ . '/assets/js/site.js'), (int)@filemtime(__DIR__ . '/assets/css/detalle.css')); $B = base_path(); ?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Tus descargas · EstrategIA Descargables</title>
<link rel="stylesheet" href="<?= h($B) ?>/assets/css/site.css?v=<?= $v ?>"><link rel="stylesheet" href="<?= h($B) ?>/assets/css/detalle.css?v=<?= $v ?>"></head>
<body class="solo"><header class="pad solid"><a class="logo" href="<?= h($B) ?>/"><img class="mark" src="<?= h($B) ?>/assets/img/logo-emblema.png" alt="" width="34" height="34">EstrategIA<small>Descargables</small></a></header>
<main class="thanks"><div class="card"><div class="k" style="color:var(--acc)">Tus archivos</div><h1>Descargá <span class="serif"><?= count($items) > 1 ? 'cada uno.' : 'tu archivo.' ?></span></h1>
<a class="b-guia" href="<?= h($B) ?>/assets/guia/empeza-por-aca.pdf?v=<?= (string)@filemtime(__DIR__ . '/assets/guia/empeza-por-aca.pdf') ?>" download="Empeza por aca - Guia de uso.pdf"><img src="<?= h($B) ?>/assets/guia/empeza-por-aca.webp" alt="" width="66" height="117"><span><b>Primero descargá esta guía</b><small>Te explica cómo abrir, escribir e imprimir lo que compraste, paso a paso. Se lee en tres minutos.</small><em>Descargar la guía</em></span></a>
<?php if ($cod !== ''): ?><a class="b-guia" href="<?= h(lector_link($cod)) ?>"><span><b>Tu código para el Lector YOYI'R:<br><span style="white-space:nowrap;letter-spacing:1px"><?= h($cod) ?></span></b><small>Entrá, creá tu cuenta y subí tus agendas para escribirlas ahí. Sirve una sola vez.</small><em>Entrar al Lector</em></span></a><?php endif; ?>
<h2 class="b-t">Después, <?= count($items) > 1 ? 'tus archivos' : 'tu archivo' ?></h2>
<?php if (count($prods) === 1): ?><p><b><?= h($o['product_title']) ?></b></p><?php endif; ?>
<?php $corto = fn(string $o): string => trim((string)preg_replace('/^.* - /u', '', pathinfo($o, PATHINFO_FILENAME)));
$url = fn(array $it): string => $B . '/descargar.php?t=' . $t . '&f=' . $it['k'];
$hayGr = false; foreach ($prods as $n => $r): $gr = []; if (!array_filter($items, fn($x) => $x['p'] === $n)) continue; $suy = array_filter($items, fn($x) => $x['p'] === $n); foreach ($suy as $it) if ($it['g'] !== '') { $gr[$it['g']][] = $it; $hayGr = true; }
if (count($prods) > 1): ?><h2 class="b-t b-t2"><?= h($r['t'] . (!empty($r['v']) ? ' (' . $r['v'] . ')' : '')) ?></h2><?php endif; ?>
<ul class="bajar"><?php foreach ($suy as $it): if ($it['g'] !== '') continue; ?><li><span><b><?= h(isset($it['url']) ? $it['orig'] : $corto($it['orig'])) ?></b><small><?= h(isset($it['url']) ? 'Se abre en otra página' : file_kind($it['orig'])) ?><?= $it['size'] ? ' · ' . h(human_size($it['size'])) : '' ?></small></span><a class="btn" href="<?= h($url($it)) ?>" aria-label="Descargar <?= h($corto($it['orig'])) ?>">Descargar</a></li><?php endforeach; ?></ul>
<?php if ($gr): ?><h2 class="b-t">Imágenes sueltas</h2><p class="b-p">Tocá una imagen para descargarla. Bajá solo las que te gusten.</p>
<?php foreach ($gr as $g => $its): ?><details class="b-g"<?= $g === array_key_first($gr) ? ' open' : '' ?>><summary><?= h($g) ?> <small><?= count($its) ?></small></summary>
<div class="b-i<?= count($its) <= 12 && str_starts_with($g, 'Portada') ? ' gde' : (preg_match('/dibujos|notas vacías/u', $g) ? ' dib' : '') ?>"><?php foreach ($its as $it): $n = $corto($it['orig']); if (str_starts_with($g, 'Portada')) $n = trim((string)preg_replace('/^.*Portada \d+ /u', '', pathinfo($it['orig'], PATHINFO_FILENAME))); ?><a href="<?= h($url($it)) ?>" title="<?= h($n) ?>"><img src="<?= h($url($it)) ?>&amp;v=1" alt="<?= h($n) ?>" loading="lazy"><?php if (str_starts_with($g, 'Portada')): ?><span><?= h($n) ?></span><?php endif; ?></a><?php endforeach; ?></div>
<button type="button" class="b-all">Descargar las <?= count($its) ?></button></details><?php endforeach; endif; endforeach; if ($hayGr): ?>
<script>
document.querySelectorAll('.b-all').forEach(function(b){var t=b.textContent;b.onclick=function(){
 var a=[].slice.call(b.parentNode.querySelectorAll('.b-i a')),i=0;b.disabled=true;
 (function n(){if(i>=a.length){b.textContent='Listo. Fijate en tu carpeta de descargas';setTimeout(function(){b.disabled=false;b.textContent=t},6000);return}
  b.textContent='Descargando '+(i+1)+' de '+a.length+'…';var l=document.createElement('a');l.href=a[i++].href;l.download='';document.body.appendChild(l);l.click();l.remove();setTimeout(n,700)})()}});
</script><p class="b-p">Si el navegador pregunta si permitís varias descargas, tocá «Permitir».</p><?php endif; ?>
<small><?= count($items) > 1 ? 'Descargá cada archivo por separado y guardalos.' : 'Guardá el archivo en un lugar seguro.' ?> Los archivos grandes pueden tardar unos segundos en abrir la primera vez: es normal, esperá sin tocar. El enlace dura hasta <?= h(date('d/m/Y', strtotime((string)$o['expires_at']))) ?>.</small>
</div></main></body></html><?php exit; }

$sel = null; foreach ($items as $it) if ($it['k'] === $pick) $sel = $it;
if (!$sel) stop('Enlace no válido.');
if (isset($_GET['v']) && $sel['g'] !== '' && is_file($pv = PRIVATE_DIR . '/' . basename($sel['stored']))) {
    $th = PRIVATE_DIR . '/' . basename($sel['stored'], '.dat') . '.mini';   // versión chica, se arma una sola vez
    if (!is_file($th) && filesize($pv) > 60000 && function_exists('imagecreatefrompng') && ($im = @imagecreatefrompng($pv))) {
        $w = imagesx($im); $k = min(1, 320 / max($w, imagesy($im))); $c = imagecreatetruecolor($nw = max(1, (int)($w * $k)), $nh = max(1, (int)(imagesy($im) * $k)));
        imagealphablending($c, false); imagesavealpha($c, true); imagecopyresampled($c, $im, 0, 0, 0, 0, $nw, $nh, $w, imagesy($im)); @imagepng($c, $th, 8);
    }
    if (is_file($th)) $pv = $th;   // miniatura: no cuenta como descarga
    header('Content-Type: image/png'); header('Content-Length: ' . filesize($pv)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=86400'); readfile($pv); exit;
}
if ((int)$o['downloads'] >= $limit) stop('Llegaste al máximo de descargas. Escribinos y te ayudamos.', 410);
db()->prepare('UPDATE orders SET downloads=downloads+1 WHERE id=?')->execute([$o['id']]);
if (isset($sel['url'])) { header('Location: ' . $sel['url']); exit; }
$path = PRIVATE_DIR . '/' . basename($sel['stored']);
if (!is_file($path)) stop('El archivo no está disponible. Escribinos y lo resolvemos.', 500);
$orig = $sel['orig'];
$ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
$mime = ['pdf'=>'application/pdf','png'=>'image/png','zip'=>'application/zip','html'=>'text/html; charset=utf-8','epub'=>'application/epub+zip','xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document'][$ext] ?? 'application/octet-stream';
while (ob_get_level()) ob_end_clean();
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $orig) . '"; filename*=UTF-8\'\'' . rawurlencode($orig));
header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
set_time_limit(0); readfile($path); exit;
