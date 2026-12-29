<?php
declare(strict_types=1);
// Productos relacionados: qué se ofrece para sumar a la misma compra y qué se muestra en «También te puede gustar».
// Sale solo del tema, el tipo y la sección: un producto nuevo entra sin tocar nada.

function titulo_plano(array $p): string { return trim(strip_tags(str_replace('*', '', (string)$p['title']))); }
/** Modelos o colores para elegir uno (salen de los archivos con 'v'). Vacío = el producto no tiene modelos. */
function modelos(array $p): array { return array_values(array_unique(array_filter(array_map(fn($f) => (string)($f['v'] ?? ''), (array)$p['files'])))); }
/** Nombre para el pedido: con el color elegido */
function titulo_compra(array $p): string { return titulo_plano($p) . (!empty($p['modelo']) ? ' (' . $p['modelo'] . ')' : ''); }
/** Deja el producto con el color elegido. null = tiene colores y no eligió uno válido. */
function con_modelo(array $p, string $m): ?array {
    if (!($l = modelos($p))) return $p;
    if (!in_array($m, $l, true)) return null;
    $p['modelo'] = $m; return $p;
}
/** «kit-nacar-2027» y «agenda-nacar-2027» son la misma familia */
function familia(array $p): string { return (string)preg_replace(['/^(agenda|kit)-/', '/-20\d\d.*$/'], '', (string)$p['id']); }
/** ¿Uno de los dos es el kit que ya trae al otro? */
function kit_incluye(array $a, array $b): bool { return familia($a) === familia($b) && ($a['type'] === 'kit') !== ($b['type'] === 'kit'); }
function de_chicos(array $p): bool { return (bool)preg_match('/niñ|hijos/iu', para_quien((string)$p['id'])); }

/** Cuánto se relaciona $o con $p. Negativo = no mostrar. */
function relacion(array $p, array $o): int {
    if ($o['id'] === $p['id'] || !$o['visible'] || !$o['images'] || !empty($o['landing']) || kit_incluye($p, $o)) return -1;
    $a = es_mc($p); $b = es_mc($o); $n = 0;
    if ($a && $b) {
        $t = [(string)$p['tema'], (string)$o['tema']]; sort($t);
        if ($t[0] === $t[1]) $n = 20;
        elseif (in_array(implode('-', $t), ['ansiedad-bienestar', 'animo-ansiedad', 'animo-bienestar', 'dislexia-tdah', 'autismo-tdah', 'autismo-dislexia', 'bienestar-tdah', 'bienestar-juegos', 'juegos-memoria'], true)) $n = 9;
        else $n = 3;
        if ($n > 3) $n += de_chicos($p) === de_chicos($o) ? 4 : -6;
        $cruza = ($p['type'] === 'digital') !== ($o['type'] === 'digital');
        return $n + (in_array('juegos', $t, true) ? ($cruza ? 0 : 2) : ($cruza ? 5 : 0));   // agenda con cuaderno
    }
    if ($a || $b) return ($p['type'] === 'digital' && $o['type'] === 'digital') ? 4 : 1;
    if (($p['type'] === 'excel') !== ($o['type'] === 'excel')) return 3;
    if ($p['type'] === 'excel') return 20;
    if (str_contains($o['id'], 'planners')) return 18;                                       // hojas para sumarle a cualquier agenda
    return $o['type'] === $p['type'] ? 13 : 11;
}

/** ['sumar' => hasta 3 para agregar a la compra, 'mas' => hasta 8 parecidos, 'kit' => el kit de esta misma agenda] */
function relacionados(array $p, array $todos): array {
    $l = []; $kit = null;
    foreach ($todos as $i => $o) {
        if ($p['type'] !== 'kit' && $o['type'] === 'kit' && $o['visible'] && kit_incluye($p, $o)) $kit = $o;
        if (($n = relacion($p, $o)) >= 0) $l[] = [$n, -$i, $o];
    }
    usort($l, fn($x, $y) => [$y[0], $y[1]] <=> [$x[0], $x[1]]);
    $sumar = []; $mas = [];
    foreach ($l as [$n, , $o]) {
        if ($n >= 10 && count($sumar) < 3 && (float)$p['price'] > 0 && product_for_sale($o)) $sumar[] = $o; elseif (count($mas) < 8) $mas[] = $o;
    }
    // la app para abrir las agendas se ofrece siempre, primera (menos en Excel y en las que ya se completan en el navegador)
    // en esas queda oculta: aparece sola si la persona ya venía con la app en la compra
    if ((float)$p['price'] > 0 && $p['id'] !== LECTOR_SLUG && ($app = lector_producto($todos))) array_unshift($sumar, ['oculta' => $p['type'] === 'excel' || ($p['type'] === 'both' && !es_mc($p))] + lector_junto($app));
    return ['sumar' => $sumar, 'mas' => $mas, 'kit' => $kit];
}

/** Junta varios productos en una sola compra: suma los precios de hoy, sin tocar el de cada uno. */
function compra_junta(array $p, array $mas): array {
    if (!$mas && empty($p['modelo'])) return $p;
    $c = $p; $it = array_merge([$p], $mas);
    $c['price'] = array_sum(array_map(fn($x) => (float)$x['price'], $it));
    $c['price_usd'] = round(array_sum(array_map('pp_usd_amount', $it)), 2);
    $c['title'] = mb_substr(implode(' + ', array_map('titulo_compra', $it)), 0, 160);
    $c['junta'] = $it;
    return $c;
}

/** Columna con el detalle de las compras de varios productos (solo agrega) */
function orders_junta_ready(): void {
    try { db()->query('SELECT junta FROM orders LIMIT 1'); } catch (Throwable $e) { db()->exec('ALTER TABLE orders ADD junta TEXT NULL'); }
}
function order_junta_save(string $code, array $p, bool $usd = false): void {
    if (empty($p['junta'])) return;
    orders_junta_ready();
    $d = array_map(fn($x) => ['id' => (int)$x['pk'], 't' => titulo_plano($x), 'v' => (string)($x['modelo'] ?? ''), 'm' => $usd ? pp_usd_amount($x) : (float)$x['price']], $p['junta']);
    db()->prepare('UPDATE orders SET junta=? WHERE code=?')->execute([json_encode($d, JSON_UNESCAPED_UNICODE), $code]);
}
function order_junta(array $o): array { $j = json_decode((string)($o['junta'] ?? ''), true); return is_array($j) ? $j : []; }

/** Ventas cobradas por producto desde $from. Una compra de varios suma en cada uno. [título => [cantidad, monto]] */
function ventas_por_producto(string $from): array {
    orders_junta_ready(); $r = [];
    $st = db()->prepare("SELECT product_title, amount, junta FROM orders WHERE status='paid' AND method<>'ml' AND paid_at >= ?"); $st->execute([$from]);
    foreach ($st->fetchAll() as $o) foreach (order_junta($o) ?: [['t' => $o['product_title'], 'm' => $o['amount']]] as $x) {
        $t = (string)$x['t']; $r[$t] = [($r[$t][0] ?? 0) + 1, ($r[$t][1] ?? 0) + (float)$x['m']];
    }
    return $r;
}

/** Dentro del formulario de compra: elegir un color. Usa la foto uploads/<slug>-<color>.webp si existe. */
function modelos_html(array $p): void {
    if (!($l = modelos($p))) return; ?>
<fieldset class="modelos"><legend>Elegí tu color</legend><p>Comprás uno. Recibís solo el que elijas.</p><div>
<?php foreach ($l as $x): $f = $p['id'] . '-' . slugify($x) . '.webp'; ?><label><input type="radio" name="modelo" value="<?= h($x) ?>" required><?php if (is_file(UPLOAD_DIR . '/' . $f)): ?><img src="<?= h(base_path()) ?>/uploads/<?= h($f) ?>" alt="" width="130" height="190"><?php endif; ?><span><?= h($x) ?></span></label>
<?php endforeach; ?></div></fieldset>
<?php }

/** Dentro del formulario de compra: productos para sumar, con casilla */
function sumar_html(array $items, string $titulo): void {
    if (!$items) return; ?>
<fieldset class="sumar"<?= array_filter($items, fn($o) => empty($o['oculta'])) ? '' : ' hidden' ?>><legend><?= h($titulo) ?></legend>
<?php foreach ($items as $o): ?><label class="su"<?= empty($o['oculta']) ? '' : ' hidden' ?>><input type="checkbox" name="mas[]" value="<?= h($o['id']) ?>" data-ars="<?= h((string)(float)$o['price']) ?>" data-usd="<?= h((string)pp_usd_amount($o)) ?>">
<img src="<?= h(base_path()) ?>/uploads/<?= h(rawurlencode($o['images'][0])) ?>" alt="" width="60" height="60" loading="lazy"><span><b><?= h(titulo_plano($o)) ?></b><small><?= h(uso_label($o)) ?></small><?php if ($mo = modelos($o)): ?><select name="modelo_de[<?= h($o['id']) ?>]" aria-label="Color de <?= h(titulo_plano($o)) ?>"><option value="">Elegí el color</option><?php foreach ($mo as $x): ?><option><?= h($x) ?></option><?php endforeach; ?></select><?php endif; ?></span><em><?php if (!empty($o['antes_app'])): ?><s><span class="vh">Antes </span><?= h(format_price((float)$o['antes_app'])) ?></s><?php endif; ?>+ <?= h(format_price((float)$o['price'])) ?></em></label>
<?php endforeach; ?></fieldset>
<?php }

/** Fila de productos parecidos, al pie de la ficha */
function mas_html(array $items): void {
    if (!$items) return; ?>
<section class="mastb" aria-label="También te puede gustar"><h2>También te puede gustar</h2><div class="mt-l">
<?php foreach ($items as $o): $q = es_mc($o) ? (temas()[$o['tema']] ?? '') : ''; ?><a href="<?= h(product_url((string)$o['id'])) ?>"><img src="<?= h(base_path()) ?>/uploads/<?= h(rawurlencode($o['images'][0])) ?>" alt="" loading="lazy"><small><?= h(($q !== '' ? $q . ', ' : '') . ($q !== '' ? mb_strtolower(uso_label($o)) : uso_label($o))) ?></small><b><?= h(titulo_plano($o)) ?></b><span><?= (float)$o['price'] > 0 ? h(format_price((float)$o['price'])) : 'Gratis' ?></span></a>
<?php endforeach; ?></div></section>
<?php }
