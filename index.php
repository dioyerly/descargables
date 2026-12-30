<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
gratis_ready(); // agrega la tabla de códigos y la marca «gratis» si faltan (no borra nada)
$allProducts = tienda_products();
$products = array_values(array_filter($allProducts, fn($p) => !empty($p['visible']) && !empty($p['images']) && empty($p['gratis']) && !in_array($p['type'] ?? '', ['excel', 'app'], true)));
$lector = lector_producto($allProducts); // la app para abrir agendas: va en Apps web y se ofrece en Agendas y en Cuadernos
// Pestaña Excels: los gratis (se entregan con código) y los de pago (tipo Excel), mezclados por orden
$excelList = array_merge(
  array_map(fn($g) => $g + ['_free' => true], gratis_products()),
  array_values(array_filter($allProducts, fn($p) => !empty($p['visible']) && !empty($p['images']) && empty($p['gratis']) && ($p['type'] ?? '') === 'excel'))
);
usort($excelList, fn($a, $b) => ((int)($a['order'] ?? 0) <=> (int)($b['order'] ?? 0)));
$themes = themes();
$totalPages = array_sum(array_map(fn($p) => (int)($p['pages'] ?? 0), $products));
$heroImgs = [];
foreach ($products as $p) foreach ($p['images'] as $im) $heroImgs[] = 'uploads/' . rawurlencode($im);
$v = (string)max((int)@filemtime(__DIR__ . '/assets/js/site.js'), (int)@filemtime(__DIR__ . '/assets/css/site.css'));
$apps = showcase_load('apps', true); $landings = showcase_load('landings', true);
if ($lector) array_unshift($apps, ['id' => $lector['id'], 'title' => titulo_plano($lector), 'desc' => $lector['desc'], 'link' => site_url('lector/?comprar=1'), 'tags' => $lector['meta'], 'images' => $lector['images'], 'html' => 'lector-yoyir-demo.html', 'price' => '', 'pr' => (float)$lector['price']]);
 $micro = showcase_load('micro', true); $soon = showcase_load('soon', true);
/* imágenes del inicio: una de cada producto primero (no falta ninguno), después segundas fotos hasta el tope */
$pick = function (array $items, int $cap): array {
    $o = []; $max = 0; foreach ($items as $it) $max = max($max, count($it['images'] ?? []));
    for ($k = 0; $k < min($max, 3) && count($o) < $cap; $k++) foreach ($items as $it) {
        if (count($o) >= $cap) break; $im = $it['images'][$k] ?? null; if ($im === null) continue;
        $o[] = ['u' => 'uploads/' . rawurlencode($im), 'g' => (string)($it['id'] ?? $it['slug'] ?? md5(json_encode($it)))];
    }
    return $o;
};
$heroSets = ['agendas' => $pick($products, max(8, count($products))), 'apps' => $pick($apps, max(6, count($apps))), 'landings' => $pick($landings, max(3, count($landings))), 'micro' => $pick($micro, max(3, count($micro)))];
/* inicio: portadas que orbitan el núcleo (una por producto, primero agendas, después apps, landings y micro apps) */
$agendas = array_values(array_filter($products, 'en_agendas')); $mente = array_values(array_filter($products, fn($p) => !en_agendas($p)));
$ordT = array_flip(array_keys(temas())); usort($mente, fn($a, $b) => ($ordT[$a['tema']] ?? 99) <=> ($ordT[$b['tema']] ?? 99)); // juntos los del mismo tema
$uniCards = [];
$uniAdd = function (array $items, string $k, string $l, int $max) use (&$uniCards): void {
    $n = 0; foreach ($items as $it) { if ($n >= $max || count($uniCards) >= 10) break; $im = $it['images'][0] ?? null; if (!$im) continue;
        $uniCards[] = ['u' => 'uploads/' . rawurlencode($im), 't' => trim(str_replace('*', '', (string)($it['title'] ?? ''))), 'k' => $k, 'l' => $k === 'cuaderno' ? (temas()[$it['tema'] ?? ''] ?? $l) : $l]; $n++; }
};
$uniAdd($agendas, 'agenda', 'Agenda', 4); $uniAdd($mente, 'cuaderno', 'Cuaderno', 2); $uniAdd($apps, 'app', 'App web', 2); $uniAdd($landings, 'landing', 'Landing', 1); $uniAdd($micro, 'micro', 'Micro app', 1);
/* tira de productos con precio en la primera pantalla del celular: una agenda, un cuaderno, una agenda… */
$tira = []; for ($i = 0; count($tira) < 10 && ($i < count($agendas) || $i < count($mente)); $i++) foreach ([$agendas, $mente] as $l) if (isset($l[$i])) $tira[] = $l[$i];
$wa = 'https://wa.me/5491126425994';
$waMsg = fn(string $t) => $wa . '?text=' . rawurlencode($t);
// Sección pedida en el link (/agendas, /cuadernos/memoria…)
$SEC = secciones(); $ver = ''; foreach ($SEC as $k => $x) if ($x[0] === (string)($_GET['ver'] ?? '')) $ver = $k;
$act = $ver ?: 'agendas'; $sub = (string)($_GET['sub'] ?? '');
$subs = ['agendas' => array_map(fn($u) => $u[0], usos()), 'mente-clara' => temas()];
if (!isset($subs[$act][$sub])) $sub = '';

$shTit = 'EstrategIA · Productos digitales'; $shDesc = 'Agendas e imprimibles, apps web, landings y micro apps a medida.'; $shImg = $heroImgs[0] ?? '';
if ($ver) {
    $shTit = $SEC[$ver][2] . ($sub ? ': ' . $subs[$act][$sub] : '') . ' · EstrategIA'; $shDesc = $SEC[$ver][3];
    $de = array_values(array_filter($ver === 'mente-clara' ? $mente : ($ver === 'agendas' ? $agendas : []), fn($p) => $sub === '' || $sub === ($ver === 'agendas' ? uso_de($p) : $p['tema'])));
    if ($de) $shImg = 'uploads/' . rawurlencode($de[0]['images'][0]);
}
$tabs = function () use ($SEC, $act) { foreach ($SEC as $k => $x) echo '<a href="' . h(seccion_url($k)) . '" data-sec="' . h($k) . '"' . ($k === $act ? ' class="on" aria-current="page"' : '') . '>' . h($x[1]) . '</a>'; };
$oferta_app = function () use ($lector) { if (!$lector) return; ?>
<div class="pad"><div class="ofapp"><img src="uploads/<?= h(rawurlencode($lector['images'][0])) ?>" alt="" width="220" height="220" loading="lazy"><span><b>¿No tenés dónde abrirla? Sumá el Lector YOYI'R</b><small>La app para abrir, escribir y decorar tus agendas en el teléfono, la tablet o la computadora. Entrás con un código que te llega al correo.</small></span><em><?php $j = lector_junto($lector); if (!empty($j['antes_app'])): ?><s><span class="vh">Antes </span><?= h(format_price((float)$j['antes_app'])) ?></s> <?= h(format_price((float)$j['price'])) ?><i>por un año, al sumarla a una agenda o cuaderno</i><?php else: ?><?= h(format_price((float)$lector['price'])) ?><i>por 12 meses</i><?php endif; ?></em><p class="ofb"><button type="button" class="btn" data-sumar-app data-trk="click:Sumar el Lector">Sumarla a mi compra</button><a class="btn o" href="<?= h(site_url('lector/?comprar=1')) ?>" data-trk="click:Lector en sección">Comprarla sola</a></p></div></div>
<?php };
$chips = function (string $sec, array $ops) use ($act, $sub) {
    echo '<nav class="filtros" aria-label="Filtrar"><a href="' . h(seccion_url($sec)) . '" data-sub=""' . ($sub === '' || $act !== $sec ? ' class="on"' : '') . '>Todo</a>';
    foreach ($ops as $k => $n) echo '<a href="' . h(seccion_url($sec, $k)) . '" data-sub="' . h($k) . '"' . ($act === $sec && $sub === $k ? ' class="on"' : '') . '>' . (isset(temas()[$k]) ? '<img src="assets/img/temas/' . h($k) . '.webp" alt="" width="28" height="28">' : '') . h($n) . '</a>';
    echo '</nav>';
};
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<base href="<?= h(base_path()) ?>/">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?= h($ver ? $shTit : 'EstrategIA · Productos digitales — agendas, apps web, landings y micro apps') ?></title>
<meta name="description" content="<?= h($ver ? $shDesc : 'Productos digitales que organizan, solucionan y venden: agendas e imprimibles, apps web, landings y micro apps a medida.') ?>">
<link rel="canonical" href="<?= h(site_url($ver ? $SEC[$ver][0] . ($sub ? '/' . $sub : '') : '')) ?>"><meta property="og:url" content="<?= h(site_url($ver ? $SEC[$ver][0] . ($sub ? '/' . $sub : '') : '')) ?>">
<meta property="og:title" content="<?= h($shTit) ?>">
<meta property="og:description" content="<?= h($shDesc) ?>">
<?php if ($shImg): ?><meta property="og:image" content="<?= h(site_url($shImg)) ?>"><?php endif; ?>
<link rel="preload" href="assets/fonts/bricolage-grotesque-latin-800-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/css/site.css?v=<?= $v ?>">
<link rel="preload" href="assets/img/nucleo.webp" as="image">
<?php require __DIR__ . "/lib/tiktok.php"; ?></head>
<body data-page="inicio" data-base="<?= h(base_path()) ?>" data-ver="<?= h($ver) ?>" data-sub="<?= h($sub) ?>">
<header class="pad" id="hdr"><a class="logo" href="#top"><img class="mark" src="assets/img/logo-emblema.png" alt="EstrategIA" width="34" height="34">EstrategIA<small>Productos digitales</small></a>
<nav class="tabs" id="tabs" aria-label="Secciones"><?php $tabs(); ?></nav><a class="btn pedi" href="<?= h($waMsg('Hola! Quiero consultar por un producto a medida.')) ?>" target="_blank" rel="noopener">Pedí el tuyo</a></header>

<main id="top">
<section id="desk" class="uni pad" aria-label="Presentación">
  <div class="uni-in">
    <div class="uni-txt">
      <h1>Productos digitales para tu vida y tu negocio</h1>
      <?php if ($tira): ?><ul class="tira" aria-label="Algunos productos"><?php foreach ($tira as $p): $t = titulo_plano($p); ?><li><a href="<?= h(product_url((string)$p['id'])) ?>" data-trk="click:<?= h('Inicio, foto de ' . $t) ?>"><img src="uploads/<?= h(rawurlencode($p['images'][0])) ?>" alt="" width="132" height="150" loading="lazy"><b><?= h($t) ?></b><span><?php if (!empty($p['antes'])): ?><s><span class="vh">Antes </span><?= h(format_price((float)$p['antes'])) ?></s> <?php endif; ?><?= h(format_price((float)$p['price'])) ?></span></a></li><?php endforeach; ?></ul><?php endif; ?>
      <p>Agendas y cuadernos que descargás al instante. Apps, landings y micro apps hechas a medida. Todo es digital, sin envíos físicos.</p>
      <div class="row"><a class="btn" href="#agendas"><?= ($of = promo()) ? 'Ver agendas desde ' . h(format_price($of['precio'])) : 'Ver las agendas' ?></a><a class="btn o" href="<?= h($waMsg('Hola! Quiero pedir algo a medida.')) ?>" target="_blank" rel="noopener">Pedir algo a medida</a></div>
    </div>
    <div class="uni-stage" id="uni" data-cards="<?= h(json_encode($uniCards, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?>" aria-label="El universo de EstrategIA: los productos orbitan alrededor del núcleo">
      <canvas class="uni-back"></canvas>
      <div class="uni-core"><img src="assets/img/nucleo.webp" alt="" width="1400" height="933" fetchpriority="high"></div>
      <canvas class="uni-front"></canvas>
    </div>
  </div>
  <nav class="uni-ind" aria-label="Qué vas a encontrar"><?php
    foreach ([['agendas', 'Agendas', 'Digitales, interactivas y para imprimir'], ['mente-clara', 'Cuadernos', 'Juegos, memoria, TDAH, dislexia, autismo, ansiedad y más'], ['apps', 'Apps web', 'Para ordenar tu negocio'], ['landings', 'Landings', 'Tu negocio en una página'], ['micro', 'Micro apps', 'Una herramienta, una tarea'], ['excels', 'Planner/Excel', 'Planillas gratis y de pago']] as [$k, $n, $t])
      echo '<a href="' . h(seccion_url($k)) . '" data-sec="' . $k . '"><b>' . h($n) . '</b><span>' . h($t) . '</span></a>'; ?></nav>
</section>

<div id="panels">

<section id="agendas" class="panel cat" aria-label="Agendas e imprimibles"<?= $act === 'agendas' ? '' : ' hidden' ?>>
  <div class="sechead pad"><h2>Agendas e imprimibles</h2><p>Elegí según cómo la vas a usar: en el teléfono o la tablet, en el navegador o en papel. La comprás y la descargás en el momento.</p><?php if ($of = promo()): ?><p class="pnota"><b>Oferta de las fiestas:</b> agendas a <?= h(format_price($of['precio'])) ?><?php if ($of['kit'] > 0 && array_filter($agendas, fn($p) => $p['type'] === 'kit')): ?> y kits a <?= h(format_price($of['kit'])) ?><?php endif; ?> hasta el <?= h($of['fecha']) ?>.</p><?php endif; ?>
  <p class="sinenv"><b>Todo es digital.</b> No enviamos ningún producto físico: descargás el archivo y lo usás en tu pantalla o lo imprimís. <button type="button" data-guia data-trk="click:Cómo funciona (sección)">Ver cuál me conviene</button></p>
  <?php $chips('agendas', $subs['agendas']); ?></div>
  <?php $oferta_app(); ?>
  <div class="pad"><?php if (!$agendas): ?><p class="empty">Pronto vas a encontrar acá nuestros descargables.</p><?php endif; ?>
  <?php foreach (usos() as $k => $u) grupo($k, $u[1], $u[2], array_filter($agendas, fn($p) => uso_de($p) === $k)); ?></div>
</section>

<section id="mente-clara" class="panel cat mc" aria-label="Cuadernos"<?= $act === 'mente-clara' ? '' : ' hidden' ?>>
  <div class="sechead pad"><h2>Cuadernos para imprimir</h2><p>Juegos y ejercicios para hacer en casa, solos o en familia. Los de memoria, atención y bienestar son de Mente Clara, nuestra línea de apoyo, y no reemplazan a un profesional de la salud.</p><?php if ($of): ?><p class="pnota"><b>Oferta de las fiestas:</b> todo a <?= h(format_price($of['precio'])) ?> hasta el <?= h($of['fecha']) ?>.</p><?php endif; ?>
  <p class="sinenv"><b>Todo es digital.</b> No enviamos ningún producto físico: descargás el archivo y lo usás en tu pantalla o lo imprimís. <button type="button" data-guia data-trk="click:Cómo funciona (sección)">Ver cuál me conviene</button></p>
  <?php $chips('mente-clara', temas()); ?></div>
  <?php $oferta_app(); ?>
  <div class="pad"><div class="grupo suelto" data-grupo="mc-cuadernos"><div class="tjs"><?php foreach ($mente as $p) tarjeta($p); ?></div></div>
  <p class="cruce">¿Buscás una agenda de Mente Clara? <a href="<?= h(seccion_url('agendas', 'mente-clara')) ?>">Están en Agendas</a></p></div>
</section>

<?php
function app_band(array $a, int $n, string $kind, callable $ask): void {
  $im = array_map(fn($x) => 'uploads/' . rawurlencode($x), $a['images']);
  $src = ($a['html'] !== '' && is_file(SHOWCASE_DIR . '/' . basename($a['html']))) ? 'muestras/' . rawurlencode($a['html']) : '';
  [$askUrl, $askLabel] = $ask($a);
  $label = ['micro' => 'Micro app', 'landings' => 'Landing', 'soon' => 'Próximamente', 'gratis' => 'Excel · Gratis', 'excel' => 'Excel'][$kind] ?? 'App web'; ?>
  <article class="app pad" data-app data-src="<?= h($src) ?>" data-imgs="<?= h(json_encode($im, JSON_UNESCAPED_SLASHES)) ?>" data-title="<?= h($a['title']) ?>">
    <div class="app-info"><div class="k"><?= $label ?> · <?= str_pad((string)($n + 1), 2, '0', STR_PAD_LEFT) ?></div>
      <h3><?= h($a['title']) ?></h3><p><?= h($a['desc']) ?></p>
      <?php if (($a['price'] ?? '') !== ''): $uv = usd_amount((string)$a['price']); $ars = $uv > 0 ? usd_to_ars($uv) : 0; ?><div class="aprice"><small>Desde aprox.</small><b><?= h($uv > 0 ? usd_label($uv) . ($ars > 0 ? ' - ARS ' . number_format($ars, 0, ',', '.') : '') : $a['price']) ?></b><?php if ($ars > 0): ?><span class="ars">Pesos al dólar <?= h(strtolower(explode(' (', dolar_types()[dolar_type()] ?? 'oficial')[0])) ?> de hoy</span><?php endif; ?><em>Es una aproximación: depende de qué tan a medida sea el pedido.</em></div><?php endif; ?>
      <?php if (($a['pr'] ?? 0) > 0 && $a['id'] !== LECTOR_SLUG): ?><div class="aprice"><b><?= h(format_price((float)$a['pr'])) ?></b></div><?php endif; ?>
      <?php if ($a['tags']): ?><div class="atags"><?php foreach ($a['tags'] as $t): ?><span><?= h($t) ?></span><?php endforeach; ?></div><?php endif; ?>
      <?php if ($a['id'] === LECTOR_SLUG && ($lp = lector_producto()) && (mp_configured() || pp_available($lp))): $lpr = lector_precios(); ?><form class="pagoapp" method="post" action="comprar.php">
          <input type="hidden" name="slug" value="<?= h(LECTOR_SLUG) ?>"><input type="text" name="web" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
          <fieldset><legend>Elegí por cuánto tiempo la querés</legend><?php foreach (LECTOR_PLANES as $k => $m): $u = (float)($lpr['ext']->USD[$k] ?? 0); ?><label class="pt"><input type="radio" name="plan" value="<?= $k ?>"<?= $k === 'anio' ? ' checked' : '' ?><?= $u < 1 ? ' data-nopp' : '' ?>><span><?= h(lector_plan_nombre($k)) ?></span><b><?= h(format_price(lector_precio($k))) ?></b><small><?= $k === 'anio' ? 'El más conveniente' : 'Un solo pago' ?></small><?php if ($u >= 1): ?><small>USD <?= h(number_format($u, 2, ',', '.')) ?></small><?php endif; ?></label><?php endforeach; ?></fieldset>
          <label for="pagoapp-m">Tu email: ahí te llega el código para entrar</label>
          <input type="email" id="pagoapp-m" name="email" required maxlength="190" autocomplete="email" placeholder="nombre@correo.com">
          <?php if (mp_configured()): ?><button class="btn" type="submit" name="metodo" value="mp">Pagar con Mercado Pago</button><?php endif; ?>
          <?php if (pp_available($lp)): ?><button class="btn o" type="submit" name="metodo" value="paypal">Pagar desde el exterior con PayPal</button><?php endif; ?>
        <ul><li>Pago seguro con Mercado Pago<?= pp_available($lp) ? ' o PayPal' : '' ?></li><li>Un solo pago por el tiempo que elijas: no se renueva solo</li><li>El código llega a tu mail y también lo ves al terminar de pagar</li><li>Es para una sola persona, en hasta 5 de sus equipos</li><li>La app no trae agendas: subís las tuyas o sumás una</li><li>Es digital: no se envía nada físico</li></ul>
        </form>
        <div class="conag"><b>¿También querés una agenda o un cuaderno?</b><p>Elegí el que te guste y pagás todo junto. La app ya va sumada, por 12 meses.</p><a class="btn o" href="<?= h(seccion_url('agendas')) ?>?con=app" data-trk="click:App con agenda">Elegir mi agenda</a></div><?php endif; ?>
      <?php if ($kind === 'soon'): ?><form class="aviso-form" data-aviso="<?= h($a['id']) ?>" action="aviso.php" method="post" novalidate>
          <input type="email" name="email" required maxlength="190" placeholder="Tu mail" autocomplete="email" aria-label="Tu mail">
          <input type="text" name="web" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
          <input type="hidden" name="slug" value="<?= h($a['id']) ?>">
          <button class="btn" type="submit" data-trk="aviso:<?= h($a['id']) ?>">Avisame cuando esté</button>
          <p class="msg" role="status" aria-live="polite"></p>
        </form>
      <?php endif; ?>
      <?php if ($kind === 'gratis'): ?><form class="aviso-form gform" method="post" action="gratis.php">
          <input type="text" name="web" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
          <input type="text" name="codigo" required maxlength="40" autocomplete="off" placeholder="Tu código" aria-label="Tu código">
          <input type="email" name="email" required maxlength="190" autocomplete="email" placeholder="Tu email (ahí va el enlace)" aria-label="Tu email">
          <button class="btn" type="submit">Descargar gratis</button>
        </form><?php endif; ?>
      <div class="row"><?php if ($kind === 'excel'): ?><a class="btn" href="<?= h($a['detail']) ?>"<?= !empty($a['ext']) ? ' target="_blank" rel="noopener"' : '' ?>>Ver detalle <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a><?php endif; ?><?php if ($kind !== 'soon' && $kind !== 'gratis' && $kind !== 'excel'): ?><a class="btn" href="<?= h($askUrl) ?>" target="_blank" rel="noopener"><?= h($askLabel) ?></a><?php endif; ?>
        <?php if ($src !== ''): ?><a class="btn o vopen" href="demo.php?f=<?= h(rawurlencode(basename($a['html']))) ?>" target="_blank" rel="noopener">Abrir demo completa ↗</a><?php endif; ?>
        <?php if ($kind !== 'soon' && $kind !== 'gratis' && $kind !== 'excel' && (count($im) > 1 || ($src !== '' && $im))): ?><button type="button" class="btn o" data-open="0">Ver fotos</button><?php endif; ?></div></div>
    <div class="app-demo">
      <div class="vtools"><div class="vdev"><button type="button" class="on" data-dev="d">Computadora</button><button type="button" data-dev="m">Celular</button></div></div>
      <div class="browser"><div class="bbar"><i></i><i></i><i></i><b class="vurl"><?= h(trim(preg_replace('~[^a-z0-9]+~', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $a['title']) ?: 'app')), '-')) ?>.com</b></div>
        <div class="vp"><div class="vfr"><div class="vph"<?= $im ? ' style="background-image:url(\'' . h($im[0]) . '\')"' . ($kind === 'soon' || $src !== '' ? '' : ' data-open="0"') : '' ?>></div></div></div>
        <?php if (($kind === 'soon' || $kind === 'gratis' || $kind === 'excel') && count($im) > 1): ?><button type="button" class="sarr sprev" aria-label="Foto anterior">&#8249;</button><button type="button" class="sarr snext" aria-label="Foto siguiente">&#8250;</button><div class="sdots"><?php foreach ($im as $_): ?><i></i><?php endforeach; ?></div><?php endif; ?></div>
      <?php if ($kind !== 'soon' && count($im) > 1): ?><div class="athumbs"><?php foreach (array_slice($im, 0, 6) as $i => $u): ?><button type="button" data-open="<?= $i ?>" aria-label="Ampliar foto <?= $i + 1 ?>" style="background-image:url('<?= h($u) ?>')"></button><?php endforeach; ?></div><?php endif; ?>
    </div>
  </article>
<?php } ?>
<?php
$askApp = fn($a) => $a['id'] === LECTOR_SLUG ? [$a['link'], 'Conocer la app ↗'] : ($a['link'] !== '' ? [$a['link'], 'Ver app ↗'] : [$waMsg('Hola! Me interesa la app "' . $a['title'] . '".'), 'Me interesa']);
$askMicro = fn($m) => [$waMsg('Hola! Me gustó la micro app "' . $m['title'] . '". Quiero algo así para mi negocio.'), 'Quiero algo así'];
$askSoon = fn($x) => ['#', ''];
$askLand = fn($l) => [$l['link'] !== '' ? $l['link'] : $waMsg('Hola! Me gustó la landing "' . $l['title'] . '". Quiero una para mi negocio.'), 'Quiero una igual'];
?>
<section id="apps" class="panel apps" aria-label="Apps web"<?= $act === 'apps' ? '' : ' hidden' ?>>
  <div class="sechead pad"><h2>Apps web para tu día a día</h2><p>Sistemas web hechos para que un negocio se ordene: gestión, stock, turnos, cuentas. Probá la demo, se usa desde cualquier dispositivo.</p></div>
  <?php if (!$apps): ?><div class="soon pad"><b>Muy pronto</b><span>Acá vas a poder probar las demos de las apps web.</span></div><?php endif; ?>
  <?php foreach ($apps as $n => $a) app_band($a, $n, 'apps', $askApp); ?>
</section>

<section id="landings" class="panel lands apps"<?= $act === 'landings' ? '' : ' hidden' ?> aria-label="Landings a medida">
  <div class="sechead pad"><h2>Landings a medida</h2><p>Páginas de una sola pantalla pensadas para vender o presentar tu negocio. Mirá cómo quedan funcionando.</p></div>
  <?php if (!$landings): ?><div class="soon pad"><b>Muy pronto</b><span>Acá vas a ver ejemplos de landings funcionando.</span></div><?php endif; ?>
  <?php foreach ($landings as $n => $l) app_band($l, $n, 'landings', $askLand); ?>
  <div class="incl-wrap pad">
  <div class="incl">
    <div class="incl-main"><h3>Qué incluye tu landing</h3>
      <ul>
        <li>Diseño a medida de tu negocio: colores, textos y fotos.</li>
        <li>Se ve bien en celular y en computadora.</li>
        <li>Botones directos a tu WhatsApp e Instagram.</li>
        <li><b>Hosting y dominio incluidos el primer año</b>, con el dominio registrado a tu nombre.</li>
        <li>Una revisión y actualización por mes, sin cargo, durante los 3 primeros meses.</li>
        <li>Panel admin opcional, para que cargues y modifiques tus productos, precios y fotos vos mismo (se cotiza aparte).</li>
      </ul></div>
    <div class="incl-side">
      <div><b>Tu página es tuya.</b> Si no querés seguir trabajando conmigo, te entrego los archivos de la página ya paga y el dominio a tu nombre. Nada más.</div>
      <div><b>Después de los 3 meses</b> podés seguir con un mantenimiento mensual opcional, para modificaciones no complejas (textos, precios, fotos, horarios).</div>
      <div><b>Primero lo ves, después decidís.</b> Con tu permiso te armo una página demo con datos o imágenes de tu negocio para que veas un adelanto, antes de pagar nada.</div>
      <a class="btn" href="<?= h($waMsg('Hola! Quiero que me armen una demo de landing para mi negocio.')) ?>" target="_blank" rel="noopener">Pedí tu demo</a>
    </div>
    <p class="incl-note"><b>Dominio:</b> la dirección de tu página (ej. tunegocio.com). <b>Hosting:</b> el lugar en internet donde vive tu página para que se vea las 24 horas.</p>
  </div>
  </div>
</section>

<section id="micro" class="panel micro apps"<?= $act === 'micro' ? '' : ' hidden' ?> aria-label="Micro apps a medida">
  <div class="sechead pad"><h2>Micro apps a medida</h2><p>Calculadoras, paneles, formularios y utilidades pensadas para una tarea puntual de tu negocio. Mirá cómo funcionan.</p></div>
  <?php if (!$micro): ?><div class="soon pad"><b>Muy pronto</b><span>Acá vas a ver las micro apps que ya hicimos.</span></div><?php endif; ?>
  <?php foreach ($micro as $n => $m) app_band($m, $n, 'micro', $askMicro); ?>
</section>

<section id="excels" class="panel gratis-p apps"<?= $act === 'excels' ? '' : ' hidden' ?> aria-label="Excels">
  <div class="sechead pad"><h2>Planners y planillas de Excel</h2><p>Excels gratis y de pago. Los gratis se descargan con un código de Instagram o TikTok y tu email (cada email, una sola vez por producto); los de pago los comprás y los descargás al instante. Son archivos digitales: no enviamos nada físico.</p>
  <div class="pide"><b>¿No tenés código? Pedilo gratis:</b><?php redes_btn(); ?></div></div>
  <?php if (!$excelList): ?><div class="soon pad"><b>Muy pronto</b><span>Acá vas a encontrar nuestros Excels.</span></div><?php endif; ?>
  <?php foreach ($excelList as $n => $g):
    $plainT = strip_tags(str_replace('*', '', (string)$g['title']));
    if (!empty($g['_free'])) app_band(['id' => $g['id'], 'title' => $plainT, 'desc' => $g['desc'], 'tags' => array_slice($g['meta'] ?? [], 0, 4), 'images' => $g['images'], 'html' => '', 'price' => ''], $n, 'gratis', $askMicro);
    else { $extU = safe_url((string)($g['landing'] ?? '')); app_band(['id' => $g['id'], 'title' => $plainT, 'desc' => $g['desc'], 'tags' => array_slice($g['meta'] ?? [], 0, 4), 'images' => $g['images'], 'html' => '', 'price' => '', 'pr' => (float)$g['price'], 'detail' => $extU ?: product_url((string)$g['id']), 'ext' => (bool)$extU], $n, 'excel', $askMicro); }
  endforeach; ?>
</section>

<section id="proximamente" class="panel soonp apps"<?= $act === 'proximamente' ? '' : ' hidden' ?> aria-label="Próximamente">
  <div class="sechead pad"><h2>Próximamente</h2><p>Productos que todavía estamos terminando. Dejá tu mail y te avisamos apenas estén disponibles, una sola vez.</p></div>
  <?php if (!$soon): ?><div class="soon pad"><b>Muy pronto</b><span>Acá vas a ver lo que estamos preparando.</span></div><?php endif; ?>
  <?php foreach ($soon as $n => $p) app_band($p, $n, 'soon', $askSoon); ?>
</section>


</div>

<section class="how pad" id="como" aria-label="Cómo funciona">
  <h2>Cómo funciona</h2>
  <ol class="steps">
    <li><h3>Elegís</h3><p>Mirás las páginas por dentro y probás las demos de las apps y las landings.</p></li>
    <li><h3>Comprás o pedís</h3><p>Pagás con Mercado Pago y descargás el archivo en el momento. No enviamos nada físico. Si es a medida, lo charlamos por WhatsApp.</p></li>
    <li><h3>Lo usás a tu manera</h3><p>En el teléfono, en la computadora o impreso. El archivo queda para vos.</p></li>
  </ol>
</section>

<section class="end pad" aria-label="Contacto">
  <div><h2>¿Necesitás algo a medida?</h2><p>Hacemos landings, apps web y micro apps para tu negocio. Contanos qué necesitás y te respondemos.</p></div>
  <div class="end-b"><a class="btn" href="<?= h($waMsg('Hola! Quiero pedir algo a medida.')) ?>" target="_blank" rel="noopener">Escribinos por WhatsApp</a><?php redes_btn('o'); ?></div>
</section>
</main>
<?php include __DIR__ . '/lib/footer.php'; ?>
<?php if ($products) promo_cartel(count(gratis_products()), (bool)array_filter($products, fn($p) => $p['type'] === 'kit'));
guia_burbuja('', !$products || !promo()); // una sola burbuja: mientras hay oferta queda la de la oferta
if ($products) promo_bubble('#agendas', max(array_map(fn($p) => (int)($p['off'] ?? 0), $products))); ?>

<div class="lb" id="lb" role="dialog" aria-modal="true" aria-label="Vista ampliada"><img id="lbi" alt=""><button class="x" id="lbx" aria-label="Cerrar">✕</button><button class="pv" id="lbp" aria-label="Anterior">‹</button><button class="nx" id="lbn" aria-label="Siguiente">›</button><div class="cap" id="lbc"></div></div>
<script src="assets/js/site.js?v=<?= $v ?>" defer></script>
<?php if ($lector): ?><div class="barapp" id="barapp" role="region" aria-label="Tu compra" hidden><p><b>En tu compra: Lector YOYI'R por 12 meses, <?= h(format_price((float)lector_junto($lector)['price'])) ?></b><span>Ahora elegí una agenda o un cuaderno: la app ya va sumada.</span></p><a class="btn" href="<?= h(site_url('lector/?comprar=1')) ?>">Pagar solo la app</a><button type="button" class="qt" data-quitar-app>Quitar</button></div><script src="assets/js/carrito.js?v=<?= (string)@filemtime(__DIR__ . '/assets/js/carrito.js') ?>" defer></script><?php endif; ?>
<script src="assets/js/universo.js?v=<?= (string)@filemtime(__DIR__ . "/assets/js/universo.js") ?>" defer></script>
<script src="assets/js/track.js?v=<?= $v ?>" defer></script>
<script src="assets/js/tt-events.js?v=<?= $v ?>" defer></script>
</body>
</html>
