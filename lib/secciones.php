<?php
declare(strict_types=1);
// Secciones de la tienda: cada una tiene su propio link (/agendas, /cuadernos/memoria…) para compartir.

/** Crea las columnas «seccion» y «tema» si faltan (solo agrega) y ubica una vez los productos de Mente Clara. */
function secciones_ready(): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    if (!extras_ready()) return $ok = false;
    try { db()->query('SELECT seccion, tema FROM products LIMIT 1'); return $ok = true; } catch (Throwable $e) {}
    try {
        db()->exec("ALTER TABLE products ADD seccion VARCHAR(20) NOT NULL DEFAULT 'agendas', ADD tema VARCHAR(20) NOT NULL DEFAULT ''");
        $mc = ['agenda-todo-memoria-2027' => 'memoria', 'todo-memoria' => 'memoria', 'esta-tarde-juntos' => 'memoria', 'un-paso-a-la-vez' => 'tdah', 'mision-foco' => 'tdah', 'leer-sin-apuro' => 'dislexia',
            'rutinas-visuales' => 'autismo', 'nuestro-plan-en-familia' => 'autismo', 'baja-la-marea' => 'ansiedad', 'refugio-de-bolsillo' => 'ansiedad', 'a-tu-lado' => 'animo',
            'agenda-con-calma-2027' => 'bienestar', 'repite-y-suelta' => 'bienestar', 'mantras-con-sentido' => 'bienestar'];
        $st = db()->prepare("UPDATE products SET seccion='mente-clara', tema=? WHERE slug=?");
        foreach ($mc as $s => $t) $st->execute([$t, $s]);
        return $ok = true;
    } catch (Throwable $e) { error_log('secciones: ' . $e->getMessage()); return $ok = false; }
}

/** Secciones con link propio: clave interna => [link, nombre en la barra, título al compartir, descripción al compartir] */
function secciones(): array {
    return [
        'agendas' => ['agendas', 'Agendas', 'Agendas e imprimibles', 'Agendas para el teléfono o la tablet, interactivas y para imprimir. Mirá las páginas por dentro.'],
        'mente-clara' => ['cuadernos', 'Cuadernos', 'Cuadernos para imprimir', 'Cuadernos para imprimir en casa: juegos y desafíos, memoria, TDAH, dislexia, autismo, ansiedad, ánimo y bienestar.'],
        'apps' => ['apps-web', 'Apps web', 'Apps web', 'Apps que resuelven tu día a día. Probá las demos desde el celular o la computadora.'],
        'landings' => ['landings', 'Landings', 'Landings a medida', 'Páginas de una sola pantalla para vender o presentar tu negocio. Mirá ejemplos funcionando.'],
        'micro' => ['micro-apps', 'Micro apps', 'Micro apps a medida', 'Calculadoras, paneles y formularios hechos para una tarea puntual de tu negocio.'],
        'excels' => ['excels', 'Planner/Excel', 'Planners y Excels', 'Planillas y planners listos para usar, gratis y de pago.'],
        'proximamente' => ['proximamente', 'Próximamente', 'Próximamente', 'Lo que estamos preparando. Dejá tu mail y te avisamos.'],
    ];
}
function usos(): array {
    return [
        'kits' => ['Kits', 'Kits: la agenda con sus extras', 'Varios archivos en una sola compra: la agenda digital con su manual, y según el kit, la versión para imprimir, stickers o portadas. En cada uno ves qué trae.'],
        'telefono' => ['Teléfono y tablet', 'Para el teléfono o la tablet', 'Un PDF con botones. Lo abrís en una app de notas y escribís con el lápiz, el dedo o el teclado.'],
        'interactivas' => ['Interactivas', 'Interactivas, en el navegador', 'Se abren en el navegador y se completan ahí. También podés imprimir las hojas que quieras.'],
        'imprimir' => ['Para imprimir', 'Para imprimir', 'Imprimís en casa las hojas que necesites, las veces que quieras.'],
        'mente-clara' => ['Memoria y bienestar', 'Agendas de Mente Clara', 'Mente Clara es nuestra línea de apoyo para la memoria, la ansiedad y el bienestar. Son agendas en PDF para el teléfono o la tablet, y no reemplazan a un profesional de la salud.'],
    ];
}
function temas(): array {
    return ['juegos' => 'Juegos y desafíos', 'memoria' => 'Memoria', 'tdah' => 'TDAH', 'dislexia' => 'Dislexia', 'autismo' => 'Autismo', 'ansiedad' => 'Ansiedad', 'animo' => 'Depresión', 'bienestar' => 'Bienestar emocional'];
}
/** Para quién es cada uno (segunda línea de la franja). Si falta, se muestra solo el tema. */
function para_quien(string $slug): string {
    return ['hotel-medianoche' => 'Adolescentes y adultos', 'kit-quedate-un-rato-mas' => 'Amigas jóvenes y adultas', 'todo-memoria' => 'Personas mayores', 'agenda-todo-memoria-2027' => 'Personas mayores', 'esta-tarde-juntos' => 'Alzheimer o demencia inicial', 'un-paso-a-la-vez' => 'Adultos',
        'agenda-que-hago-ahora' => 'Adultos', 'mision-foco' => 'Niños de 6 a 10 años', 'leer-sin-apuro' => 'Niños de 7 a 10 años', 'rutinas-visuales' => 'Niños de 3 a 7 años', 'nuestro-plan-en-familia' => 'Familias con hijos de 6 a 16 años',
        'baja-la-marea' => 'Adultos', 'refugio-de-bolsillo' => 'Ataques de pánico, adultos', 'a-tu-lado' => 'Para días de ánimo bajo', 'repite-y-suelta' => 'Para bajar el estrés', 'mantras-con-sentido' => 'Mantras para colorear, adultos', 'agenda-con-calma-2027' => 'Adultos', 'agenda-nos-entendemos' => 'Familias con niños de 3 a 10 años'][$slug] ?? '';
}
/** Franja de color con el tema (símbolo + nombre + para quién): se ve antes que nada en la tarjeta y en la ficha */
function franja_tema(array $p): void {
    $t = (string)($p['tema'] ?? ''); if (!es_mc($p) || !isset(temas()[$t])) return; $q = para_quien((string)$p['id']); ?>
<div class="franja t-<?= h($t) ?>"><img src="<?= h(base_path()) ?>/assets/img/temas/<?= h($t) ?>.webp" alt="" width="44" height="44"><span><b><?= h(temas()[$t]) ?></b><?php if ($q !== ''): ?><small><?= h($q) ?></small><?php endif; ?></span></div>
<?php }
/** Las agendas de Mente Clara van en Agendas, en su propio grupo; sus cuadernos van en Cuadernos. */
function uso_de(array $p): string { return en_agendas($p) && es_mc($p) ? 'mente-clara' : ['digital' => 'telefono', 'both' => 'interactivas', 'kit' => 'kits'][$p['type'] ?? ''] ?? 'imprimir'; }
/** ¿El kit trae versión para imprimir? Se mira en los nombres de sus archivos. */
function kit_papel(array $p): bool { foreach ($p['files'] as $f) if (empty($f['g']) && preg_match('/imprimi/iu', (string)$f['orig'])) return true; return false; }
function es_mc(array $p): bool { return ($p['seccion'] ?? '') === 'mente-clara'; }
function en_agendas(array $p): bool { return !es_mc($p) || ($p['type'] ?? '') === 'digital'; }
function seccion_url(string $k, string $sub = ''): string { return base_path() . '/' . (secciones()[$k][0] ?? 'agendas') . ($sub !== '' ? '/' . $sub : ''); }

/** Cómo se usa, en una etiqueta corta */
function uso_label(array $p): string {
    if ($p['type'] === 'app') return 'La app para abrirla, escribirla y decorarla. Por 12 meses. El código para entrar llega a tu email.';
    if (es_mc($p)) return $p['type'] === 'digital' ? 'Teléfono y tablet' : ($p['type'] === 'both' ? 'Pantalla o impreso' : 'Para imprimir');
    if ($p['type'] === 'digital' && kit_papel($p)) return 'Digital y para imprimir';
    return ['kits' => kit_papel($p) ? 'Kit: digital + para imprimir' : 'Kit digital, con extras', 'telefono' => 'Teléfono y tablet', 'interactivas' => 'Navegador o impresa', 'imprimir' => 'Para imprimir'][uso_de($p)] ?? 'Teléfono y tablet';
}
/** Datos claros para la ficha: cómo se usa y qué archivos llegan */
function ficha_uso(array $p): array {
    $k = array_values(array_unique(array_map(fn($f) => strtolower(pathinfo((string)$f['orig'], PATHINFO_EXTENSION)), $p['files'])));
    $html = in_array('html', $k, true);
    $como = match (true) {
        $p['type'] === 'kit' && !kit_papel($p) => 'En la tablet o el celular con una app de notas, o en la computadora con un lector de PDF. Está pensada para pantalla, no para imprimir.',
        $p['type'] === 'kit' => 'En la tablet o el celular con una app de notas, y en papel: la imprimís en casa o en una librería.',
        $p['type'] === 'digital' && kit_papel($p) => 'En la tablet, el teléfono o la computadora, y en papel: la imprimís en casa o en una librería.',
        $p['type'] === 'digital' => 'En el teléfono o la tablet, con una app de notas que abra PDF.',
        $p['type'] === 'both' && !es_mc($p) => 'En el navegador del celular, la tablet o la computadora. También se imprime.',
        $p['type'] === 'both' => 'En pantalla, tocando las pestañas, o en papel.',
        $html => 'Se abre en el navegador de la computadora y desde ahí se imprime.',
        default => 'En papel. Lo imprimís en casa o en una librería.',
    };
    $n = count($p['files']);
    $arch = $n ? ($n === 1 ? '1 archivo' : $n . ' archivos') . ': ' . implode(' + ', array_unique(array_map(fn($f) => file_kind((string)$f['orig']), $p['files']))) : '';
    if ($mo = function_exists('modelos') ? modelos($p) : []) {
        $su = array_filter($p['files'], fn($f) => ($f['v'] ?? '') === $mo[0]);
        $arch = 'El color que elijas, en ' . count($su) . ' PDF: ' . implode(' y ', array_map(fn($f) => trim(preg_replace('/^.*?, /u', '', pathinfo((string)$f['orig'], PATHINFO_FILENAME))), $su)) . '.';
    }
    if ($p['type'] === 'kit') {
        $su = array_filter($p['files'], fn($f) => empty($f['g'])); $im = [];
        foreach ($p['files'] as $f) if (!empty($f['g'])) { $g = mb_strtolower(explode(':', (string)$f['g'])[0]); $im[$g] = ($im[$g] ?? 0) + 1; }
        $arch = count($su) . ($im ? ' PDF: ' : ' archivos: ') . implode(', ', array_map(fn($f) => trim(preg_replace('/^.* - /u', '', pathinfo((string)$f['orig'], PATHINFO_FILENAME))), $su));
        if ($im) $arch .= '. Además, ' . implode(' y ', array_map(fn($g, $c) => $c . ' ' . $g, array_keys($im), $im)) . ' en imágenes sueltas. Cada archivo se descarga por separado, sin ZIP.';
    }
    return ['Cómo se usa' => $como, 'Qué recibís' => $arch, 'Cuándo llega' => 'Al instante, y también a tu email.', 'Envío' => 'No hay. Es un archivo digital: no te llega nada a tu casa.'];
}

/** Tarjeta de producto del catálogo */
function tarjeta(array $p): void {
    $plain = strip_tags(str_replace('*', '', (string)$p['title']));
    $imgs = array_map(fn($im) => 'uploads/' . rawurlencode($im), $p['images']);
    [$aw, $ah] = array_map('intval', explode('/', (string)$p['ar']) + [3, 4]);
    $hoja = $ah > 0 && $aw / $ah < 0.96;
    $ext = safe_url((string)($p['landing'] ?? '')); $det = $ext ?: product_url((string)$p['id']); $tg = $ext ? ' target="_blank" rel="noopener"' : ''; ?>
<article class="tj<?= $hoja ? ' hoja' : '' ?>" id="p-<?= h($p['id']) ?>" style="<?= h(theme_style((string)$p['theme'])) ?>;--ar:<?= $aw ?>/<?= max(1, $ah) ?>" data-uso="<?= h(uso_de($p)) ?>" data-tema="<?= h((string)($p['tema'] ?? '')) ?>" data-title="<?= h($plain) ?>" data-imgs="<?= h(json_encode($imgs, JSON_UNESCAPED_SLASHES)) ?>">
  <?php franja_tema($p); ?><div class="tj-w"><a class="tj-f" href="<?= h($det) ?>"<?= $tg ?> tabindex="-1" aria-hidden="true"><?php if ($hoja && isset($imgs[1])): ?><img class="atras" src="<?= h($imgs[1]) ?>" alt="" loading="lazy" decoding="async"><?php endif; ?><img src="<?= h($imgs[0]) ?>" alt="" loading="lazy" decoding="async"></a>
  <button type="button" class="tj-v" data-zoom="<?= h($p['id']) ?>" aria-label="Ver páginas de <?= h($plain) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5 21 21M10.5 7.8v5.4M7.8 10.5h5.4"/></svg></button></div>
  <div class="tj-t"><span class="uso"><?= h(uso_label($p)) ?></span>
    <h4><a href="<?= h($det) ?>"<?= $tg ?>><?= title_html((string)$p['title']) ?></a></h4>
    <p><?= h((string)$p['desc']) ?></p>
    <?php if ($f = array_slice(array_filter((array)($p['feats'] ?? [])), 0, 3)): ?><ul class="tj-i"><?php foreach ($f as $x): ?><li><?= h((string)$x) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <div class="tj-c"><?php if ($p['price'] > 0): ?><div class="pprice"><?= price_html($p) ?></div><?php endif; ?><small class="nf">Digital, sin envío físico</small>
    <a class="btn ver" href="<?= h($det) ?>"<?= $tg ?> aria-label="Ver detalle de <?= h($plain) ?>">Ver detalle</a></div></div>
</article>
<?php }

/** Grupo de tarjetas con título y explicación corta */
function grupo(string $id, string $titulo, string $txt, array $items): void {
    if (!$items) return; ?>
<div class="grupo" data-grupo="<?= h($id) ?>"><div class="g-h"><h3><?= h($titulo) ?></h3><p><?= h($txt) ?></p></div><div class="tjs"><?php foreach ($items as $p) tarjeta($p); ?></div></div>
<?php }
