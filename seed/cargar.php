<?php
declare(strict_types=1);
// Carga única: trae los productos de Mente Clara (mismo hosting) como productos de la tienda. Solo por consola.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../lib/bootstrap.php'; extras_ready(); gratis_ready();
$mc = getenv('MC_DIR') ?: getenv('HOME') . '/domains/menteclara.estrategia.site';
$src = json_decode((string)file_get_contents($mc . '/exporta-tienda.json'), true) ?: [];
$n = 0;
foreach (json_decode((string)file_get_contents(__DIR__ . '/mente-clara.json'), true) as $i => $p) {
    if (find_product(load_products(), $p['id'])) { echo "ya estaba {$p['id']}\n"; continue; }
    $m = $src[$p['mc']] ?? null; if (!$m) { echo "FALTA {$p['mc']}\n"; continue; }
    $pdf = $mc . '/mc-datos/pdf/' . $m['pdf']; if (!is_file($pdf)) { echo "SIN PDF {$p['mc']}\n"; continue; }
    $files = []; $list = [[$pdf, $p['orig'] ?: $m['pdf_nombre']]];
    if ($p['type'] === 'digital') $list[] = [$mc . '/public_html/guia/como-usar-tu-agenda.pdf', 'Como usar tu agenda.pdf'];
    foreach ($list as [$de, $nom]) { $st = bin2hex(random_bytes(12)) . '.dat'; if (!copy($de, PRIVATE_DIR . '/' . $st) || md5_file($de) !== md5_file(PRIVATE_DIR . '/' . $st)) exit("ERROR copiando $nom\n"); $files[] = ['stored' => $st, 'orig' => $nom, 'size' => (int)filesize($de)]; }
    $im = []; foreach ($m['fotos'] as $k => $f) { $o = sprintf('%s-%02d-%s.webp', $p['id'], $k + 1, bin2hex(random_bytes(4))); if (!copy($mc . '/mc-datos/fotos/' . $f, UPLOAD_DIR . '/' . $o)) exit("ERROR foto $f\n"); $im[] = $o; }
    $s = getimagesize(UPLOAD_DIR . '/' . $im[0]);
    product_insert(['images' => $im, 'files' => $files, 'ar' => $s[0] . '/' . $s[1], 'visible' => true, 'gratis' => false, 'ext_url' => '', 'landing' => '', 'price_usd' => 0, 'order' => 71 + $i] + $p);
    $n++; echo "ok {$p['id']} ", count($im), ' fotos ', count($files), " archivos\n";
}
echo "cargados $n\n";
