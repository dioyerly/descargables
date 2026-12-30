<?php
declare(strict_types=1);
// Informe para analizar la tienda con una IA: junta todo lo medido, lo ordena en tablas y marca lo que llama la atención.
// Sin datos personales: no incluye mails, IP ni los identificadores de los visitantes.

const INF_DIAS = ['Mon' => 'Lunes', 'Tue' => 'Martes', 'Wed' => 'Miércoles', 'Thu' => 'Jueves', 'Fri' => 'Viernes', 'Sat' => 'Sábado', 'Sun' => 'Domingo'];

/** Lee "s=34;p=62;h=1;w=390;c=1850" */
function inf_fin(string $n): array { $o = []; foreach (explode(';', $n) as $x) { $k = explode('=', $x, 2); if (count($k) === 2 && ctype_digit($k[1])) $o[$k[0]] = (int)$k[1]; } return $o; }
function inf_pct(float $a, float $b): float { return $b > 0 ? round($a / $b, 4) : 0.0; }
function inf_med(array $v): float { if (!$v) return 0.0; sort($v); $n = count($v); return $n % 2 ? (float)$v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2; }

/** Agrupa los eventos en visitas (una por sesión) */
function inf_visitas(iterable $rows): array {
    $S = [];
    foreach ($rows as $r) {
        $k = $r['sid'] !== '' ? $r['sid'] : 'e' . $r['id'];
        if (!isset($S[$k])) $S[$k] = ['ini' => $r['ts'], 'fin' => $r['ts'], 'vid' => $r['vid'], 'src' => source_label((string)$r['src']), 'dev' => $r['dev'] === 'm' ? 'Celular' : 'Computadora', 'ev' => [], 'pv' => 0, 'acc' => 0, 'entrada' => '', 'salida' => '', 'visto' => false, 'det' => false, 'form' => false, 'buy' => false, 'wa' => false, 'seg' => [], 'baja' => null, 'hum' => null, 'carga' => null, 'ancho' => null, 'cartel' => false];
        $s = &$S[$k]; $s['fin'] = $r['ts']; $t = $r['t']; $n = (string)$r['n'];
        if ($t === 'fin') {
            $f = inf_fin($n); $p = $r['page'] . '|' . ($s['pv'] ?: 1);
            $s['seg'][$p] = max($s['seg'][$p] ?? 0, min(3600, $f['s'] ?? 0));
            if ($r['page'] === 'inicio') $s['baja'] = max($s['baja'] ?? 0, min(100, $f['p'] ?? 0));
            $s['hum'] = max($s['hum'] ?? 0, $f['h'] ?? 0);
            if (!empty($f['c'])) $s['carga'] = max($s['carga'] ?? 0, $f['c']);
            if (!empty($f['w'])) $s['ancho'] = $f['w'];
        } else {
            $s['ev'][] = [$t, $n, $r['page'], $r['ts']];
            if ($t === 'pv') { $s['pv']++; $x = $r['page'] === 'detalle' ? 'Detalle: ' . $n : ucfirst((string)$r['page']); if ($s['entrada'] === '') $s['entrada'] = $x; $s['salida'] = $x; if ($r['page'] === 'detalle') $s['det'] = $s['visto'] = true; }
            else { $s['acc']++; if ($t === 'seen') $s['visto'] = true; if ($t === 'buy') $s['buy'] = $s['form'] = true; if ($t === 'wa') $s['wa'] = true; if ($n === 'Empezó a completar la compra') $s['form'] = true; if (str_starts_with($n, 'Cerró el cartel')) $s['cartel'] = true; }
        }
        unset($s);
    }
    foreach ($S as &$s) {
        // Dudosa: computadora, una sola carga y ninguna señal de persona. Suelen ser robots y vistas previas de links.
        $s['dudosa'] = $s['dev'] === 'Computadora' && $s['pv'] <= 1 && $s['acc'] === 0 && !$s['hum'];
        $s['tiempo'] = $s['seg'] ? array_sum($s['seg']) : null;
        $s['rebote'] = $s['entrada'] === 'Inicio' && $s['pv'] <= 1 && !array_filter($s['ev'], fn($e) => !in_array($e[0], ['pv', 'seen', 'muerto', 'rabia', 'error'], true) && !str_starts_with($e[1], 'Cerró'));
    }
    return $S;
}

function inf_accion(array $e): string {
    [$t, $n, $pg] = $e; $tab = ['agendas' => 'Agendas', 'mente-clara' => 'Cuadernos', 'excels' => 'Planner/Excel', 'apps' => 'Apps web', 'landings' => 'Landings', 'micro' => 'Micro apps', 'proximamente' => 'Próximamente'];
    return match ($t) {
        'pv' => $pg === 'detalle' ? "Abrió el detalle de $n" : 'Entró a ' . $pg, 'tab' => 'Sección ' . ($tab[$n] ?? $n), 'seen' => "Vio $n", 'buy' => "Tocó Comprar en $n",
        'demo' => "Abrió la demo de $n", 'photos' => "Miró fotos de $n", 'wa' => 'Tocó WhatsApp' . ($n && $n !== 'inicio' ? " ($n)" : ''), 'aviso' => "Avisame: $n",
        'muerto' => "Tocó algo que no hace nada: $n", 'rabia' => "Tocó varias veces seguidas: $n", 'error' => "Error de la página: $n", default => str_starts_with($n, 'Cerró') || str_starts_with($n, 'Empezó') ? $n : "Tocó «{$n}»",
    };
}

/** Números principales de un grupo de visitas */
function inf_nums(array $S): array {
    $n = count($S); $c = fn(callable $f) => count(array_filter($S, $f));
    $ini = $c(fn($s) => $s['entrada'] === 'Inicio'); $t = array_values(array_filter(array_column($S, 'tiempo'), fn($x) => $x !== null)); $b = array_values(array_filter(array_column($S, 'baja'), fn($x) => $x !== null));
    return ['n' => $n, 'per' => count(array_unique(array_column($S, 'vid'))), 'ini' => $ini, 'reb' => $c(fn($s) => $s['rebote']), 'visto' => $c(fn($s) => $s['visto']), 'det' => $c(fn($s) => $s['det']), 'form' => $c(fn($s) => $s['form']), 'buy' => $c(fn($s) => $s['buy']), 'wa' => $c(fn($s) => $s['wa']), 'cartel' => $c(fn($s) => $s['cartel']), 'pv' => array_sum(array_column($S, 'pv')), 'seg' => inf_med($t), 'segn' => count($t), 'baja' => inf_med($b), 'bajan' => count($b)];
}

/** Todo el informe: ['pedido'=>texto, 'k'=>…, 'alertas'=>…, 'tablas'=>[…]] */
function informe_datos(int $d): array {
    $from = date('Y-m-d 00:00:00', strtotime('-' . ($d - 1) . ' days')); $prev = date('Y-m-d 00:00:00', strtotime('-' . (2 * $d - 1) . ' days'));
    $lee = function (string $a, string $b): array { $st = db()->prepare('SELECT id,ts,vid,sid,t,n,page,src,dev FROM events WHERE ts >= ? AND ts < ? ORDER BY id'); $st->execute([$a, $b]); return inf_visitas((function () use ($st) { while ($r = $st->fetch(PDO::FETCH_ASSOC)) yield $r; })()); };
    $T = $lee($from, date('Y-m-d 00:00:00', strtotime('+1 day'))); $P = $lee($prev, $from);
    $real = fn(array $x) => array_filter($x, fn($s) => !$s['dudosa']);
    $S = $real($T); $SP = $real($P); $k = inf_nums($S); $kp = inf_nums($SP); $dud = count($T) - count($S);
    $desde = $T ? min(array_column($T, 'ini')) : $from;
    // pedidos (sin mails). Se separan los propios, los gratis y los enviados a mano
    orders_trail_ready(); orders_junta_ready();
    $st = db()->prepare('SELECT * FROM orders WHERE created_at >= ? ORDER BY id'); $st->execute([$from]); $O = $st->fetchAll(PDO::FETCH_ASSOC);
    $tipoO = fn($o) => !empty($o['trk_own']) ? 'Prueba tuya' : (['ml' => 'Enviado a mano', 'gratis' => 'Gratis con código', 'mp' => 'Mercado Pago', 'pp' => 'PayPal'][$o['method']] ?? $o['method']);
    $deV = fn($o) => empty($o['trk_own']) && in_array($o['method'], ['mp', 'pp'], true);
    $pag = array_filter($O, fn($o) => $deV($o) && $o['status'] === 'paid'); $pend = array_filter($O, fn($o) => $deV($o) && $o['status'] !== 'paid');

    $TB = [];
    $var = fn($a, $b) => $b > 0 ? round(($a - $b) / $b, 4) : null;
    $hay = (bool)$P; // si antes no se medía, no hay con qué comparar
    $fila = fn(string $l, $a, $b, string $q) => [$l, $a, $hay ? $b : 'sin datos', $hay && is_numeric($a) && is_numeric($b) ? $var($a, $b) : null, $q];
    $TB['Resumen'] = ['nota' => 'Todo se calcula sin las visitas dudosas (posibles robots), salvo la primera fila.', 'cols' => ['Dato', 'Este período', 'Período anterior', 'Cambio', 'Qué significa'], 'fmt' => [4 => '%'], 'w' => [34, 14, 16, 11, 70], 'filas' => [
        $fila('Visitas registradas (todas)', count($T), count($P), 'Incluye posibles robots'),
        $fila('Visitas dudosas', $dud, count($P) - count($SP), 'Computadora, una sola carga y ninguna señal de persona'),
        $fila('Visitas de personas', $k['n'], $kp['n'], 'La base de todo lo que sigue'),
        $fila('Personas distintas', $k['per'], $kp['per'], 'Por aparato: la misma persona en dos aparatos cuenta dos veces'),
        $fila('Entraron por el inicio', $k['ini'], $kp['ini'], 'Las demás entraron directo a un producto'),
        $fila('Entraron al inicio y se fueron sin tocar nada', $k['reb'], $kp['reb'], 'No abrieron sección, producto, demo ni foto'),
        $fila('Vieron al menos un producto', $k['visto'], $kp['visto'], 'Tuvieron un producto en el centro de la pantalla casi 1 segundo, o abrieron su detalle'),
        $fila('Abrieron el detalle de un producto', $k['det'], $kp['det'], ''), $fila('Empezaron a completar la compra', $k['form'], $kp['form'], 'Tocaron el campo del mail (se mide desde el 30/12/2026)'),
        $fila('Tocaron Comprar', $k['buy'], $kp['buy'], ''), $fila('Tocaron WhatsApp', $k['wa'], $kp['wa'], ''),
        $fila('Ventas pagadas', count($pag), null, 'Mercado Pago y PayPal, sin gratis ni envíos a mano. Puede haber pruebas propias anteriores al 29/12/2026'), $fila('Compras empezadas y sin pagar', count($pend), null, 'Llegaron al medio de pago y no terminaron'),
        $fila('Segundos en la página (mediana)', $k['segn'] ? $k['seg'] : 'sin datos', $kp['segn'] ? $kp['seg'] : 'sin datos', 'Se mide desde el 30/12/2026. Visitas con dato: ' . $k['segn']),
        $fila('Hasta dónde bajan en el inicio, % (mediana)', $k['bajan'] ? $k['baja'] : 'sin datos', $kp['bajan'] ? $kp['baja'] : 'sin datos', 'Se mide desde el 30/12/2026. Visitas con dato: ' . $k['bajan']),
    ]];
    $paso = [['Entraron', $k['n']], ['Vieron un producto', $k['visto']], ['Abrieron un detalle', $k['det']], ['Empezaron la compra', $k['form']], ['Tocaron Comprar', $k['buy']], ['Pagaron', count($pag)]];
    $f = []; foreach ($paso as $i => [$l, $v]) $f[] = [$i + 1, $l, $v, inf_pct($v, $k['n']), $i ? inf_pct($v, $paso[$i - 1][1]) : null, $i ? max(0, $paso[$i - 1][1] - $v) : null];
    $TB['Recorrido'] = ['nota' => 'Dónde se pierde la gente, paso por paso.', 'cols' => ['Paso', 'Qué hicieron', 'Visitas', '% del total', '% del paso anterior', 'Se perdieron acá'], 'fmt' => [4 => '%', 5 => '%'], 'w' => [7, 28, 11, 13, 19, 18], 'filas' => $f];

    $grupo = function (callable $key) use ($S): array { $g = []; foreach ($S as $s) $g[$key($s)][] = $s; uasort($g, fn($a, $b) => count($b) <=> count($a)); return $g; };
    $corte = function (string $c1, array $g): array { $f = []; foreach ($g as $n => $x) { $q = inf_nums($x); $f[] = [(string)$n, $q['n'], $q['ini'], $q['reb'], inf_pct($q['reb'], $q['ini']), $q['visto'], inf_pct($q['visto'], $q['n']), $q['det'], $q['buy'], $q['segn'] ? $q['seg'] : null, $q['bajan'] ? $q['baja'] : null]; }
        return ['cols' => [$c1, 'Visitas', 'Entraron al inicio', 'Se fueron sin tocar nada', '% que se va', 'Vieron un producto', '% que ve', 'Abrieron detalle', 'Tocaron Comprar', 'Segundos (mediana)', 'Bajan % (mediana)'], 'fmt' => [5 => '%', 7 => '%'], 'w' => [32, 10, 18, 23, 13, 19, 11, 17, 17, 19, 19], 'filas' => $f]; };
    $TB['De dónde vienen'] = ['nota' => 'Cada origen con lo que hizo después de entrar. «Directo» junta WhatsApp, favoritos y links sin origen.'] + $corte('Origen', $gS = $grupo(fn($s) => $s['src']));
    $TB['Celular o computadora'] = ['nota' => ''] + $corte('Aparato', $grupo(fn($s) => $s['dev']));
    $TB['Por dónde entran'] = ['nota' => 'Primera página de cada visita.'] + $corte('Página de entrada', array_slice($grupo(fn($s) => $s['entrada'] ?: 'Otra'), 0, 40, true));

    $dias = []; for ($i = $d - 1; $i >= 0; $i--) { $x = date('Y-m-d', strtotime("-$i days")); if ($x >= substr((string)$desde, 0, 10)) $dias[$x] = []; }
    foreach ($S as $s) if (isset($dias[$x = substr($s['ini'], 0, 10)])) $dias[$x][] = $s;
    $vd = []; foreach ($pag as $o) $vd[$x = substr((string)$o['paid_at'], 0, 10)] = ($vd[$x] ?? 0) + 1;
    $dd = []; foreach ($T as $s) if ($s['dudosa']) $dd[$x = substr($s['ini'], 0, 10)] = ($dd[$x] ?? 0) + 1;
    $f = []; foreach ($dias as $x => $l) { $q = inf_nums($l); $g = array_count_values(array_column($l, 'src')); arsort($g); $f[] = [$x, INF_DIAS[date('D', strtotime($x))], $q['n'], $dd[$x] ?? 0, $q['reb'], $q['visto'], $q['det'], $q['buy'], $vd[$x] ?? 0, $g ? (string)array_key_first($g) : '']; }
    $TB['Por día'] = ['nota' => 'Compará con los días en que publicaste o cambiaste algo.', 'cols' => ['Fecha', 'Día', 'Visitas', 'Dudosas (aparte)', 'Se fueron sin tocar', 'Vieron producto', 'Abrieron detalle', 'Tocaron Comprar', 'Ventas', 'Origen principal'], 'w' => [13, 12, 10, 17, 20, 17, 17, 17, 9, 32], 'filas' => $f];
    $ds = array_fill_keys(array_values(INF_DIAS), []); $hs = array_fill(0, 24, []); $M = []; foreach (INF_DIAS as $n) $M[$n] = array_fill(0, 24, 0);
    foreach ($S as $s) { $u = strtotime($s['ini']); $n = INF_DIAS[date('D', $u)]; $h = (int)date('G', $u); $ds[$n][] = $s; $hs[$h][] = $s; $M[$n][$h]++; }
    $cd = []; foreach (array_keys($dias) as $x) { $n = INF_DIAS[date('D', strtotime($x))]; $cd[$n] = ($cd[$n] ?? 0) + 1; }
    $f = []; foreach ($ds as $n => $l) { $q = inf_nums($l); $f[] = [$n, $q['n'], $cd[$n] ?? 0, !empty($cd[$n]) ? round($q['n'] / $cd[$n], 1) : 0, $q['visto'], $q['det'], $q['buy']]; }
    $TB['Por día de la semana'] = ['nota' => 'El promedio compara mejor que el total, porque un período puede tener más lunes que martes.', 'cols' => ['Día', 'Visitas', 'Cuántos hubo', 'Promedio por día', 'Vieron producto', 'Abrieron detalle', 'Tocaron Comprar'], 'w' => [13, 10, 14, 17, 17, 17, 17], 'filas' => $f];
    $f = []; $hd = []; foreach ($hs as $h => $l) { $q = inf_nums($l); $hd[$h] = count(array_unique(array_map(fn($s) => substr($s['ini'], 0, 10), $l))); $f[] = [sprintf('%02d:00', $h), $q['n'], inf_pct($q['n'], $k['n']), $hd[$h], $q['visto'], $q['det'], $q['buy']]; }
    $TB['Por hora'] = ['nota' => 'Hora de Argentina. «Días distintos» muestra si el pico se repite o si fue un solo día (por ejemplo, por una publicación).', 'cols' => ['Hora', 'Visitas', '% del total', 'Días distintos', 'Vieron producto', 'Abrieron detalle', 'Tocaron Comprar'], 'fmt' => [3 => '%'], 'w' => [10, 10, 13, 15, 17, 17, 17], 'filas' => $f];
    $f = []; foreach ($M as $n => $r) $f[] = array_merge([$n], $r);
    $TB['Día y hora'] = ['nota' => 'Visitas por día de la semana y hora de Argentina.', 'cols' => array_merge(['Día'], array_map(fn($h) => sprintf('%02d', $h), range(0, 23))), 'w' => array_merge([13], array_fill(0, 24, 5)), 'filas' => $f];

    // Lo que tocan
    $cnt = function (array $tipos) use ($S): array { $c = []; foreach ($S as $id => $s) foreach ($s['ev'] as $e) if (in_array($e[0], $tipos, true)) { $x = inf_accion($e); $c[$x][0] = ($c[$x][0] ?? 0) + 1; $c[$x][1][$id] = 1; } uasort($c, fn($a, $b) => count($b[1]) <=> count($a[1])); return $c; };
    $f = []; foreach ($cnt(['tab', 'click', 'demo', 'photos', 'wa', 'buy', 'aviso']) as $n => $c) $f[] = [$n, $c[0], count($c[1]), inf_pct(count($c[1]), $k['n'])];
    $TB['Qué tocan'] = ['nota' => 'Botones, secciones, demos y fotos, de más a menos.', 'cols' => ['Qué tocaron', 'Toques', 'Visitas distintas', '% de las visitas'], 'fmt' => [4 => '%'], 'w' => [60, 10, 17, 17], 'filas' => $f];
    $f = []; foreach ($cnt(['muerto', 'rabia', 'error']) as $n => $c) $f[] = [$n, $c[0], count($c[1])];
    foreach ($cnt(['click']) as $n => $c) if (str_starts_with($n, 'Cerró')) $f[] = [$n, $c[0], count($c[1])];
    $lent = array_values(array_filter(array_column($S, 'carga'))); if ($lent) { $f[] = ['Tardó más de 4 segundos en cargar', count(array_filter($lent, fn($x) => $x > 4000)), count(array_filter($lent, fn($x) => $x > 4000))]; $f[] = ['Segundos que tarda en cargar (mediana)', round(inf_med($lent) / 1000, 1), count($lent)]; }
    $TB['Qué puede molestar'] = ['nota' => 'Toques que no hacen nada, toques repetidos, errores, carteles cerrados y demoras. Se mide desde el 30/12/2026: si está vacío, todavía no hay datos.', 'cols' => ['Qué pasó', 'Veces', 'Visitas distintas'], 'w' => [80, 10, 17], 'filas' => $f];

    // Productos y catálogo
    $pr = []; $add = function (string $n, string $c, $v = 1) use (&$pr) { if ($n === '') return; $pr[$n] ??= ['seen' => 0, 'det' => 0, 'photos' => 0, 'demo' => 0, 'buy' => 0, 'ven' => 0, 'pes' => 0.0]; $pr[$n][$c] += $v; };
    foreach ($S as $s) { $ya = []; foreach ($s['ev'] as [$t, $n, $pg]) { $c = $t === 'pv' && $pg === 'detalle' ? 'det' : $t; if (in_array($c, ['seen', 'det', 'photos', 'demo', 'buy'], true) && !isset($ya[$c . $n])) { $ya[$c . $n] = 1; $add($n, $c); } } }
    $plano = fn($t) => trim(str_replace('*', '', strip_tags((string)$t)));
    foreach ($pag as $o) foreach (order_junta($o) ?: [['t' => $o['product_title'], 'm' => $o['amount']]] as $x) { $add($plano($x['t']), 'ven'); if ($o['currency'] === 'ARS') $add($plano($x['t']), 'pes', (float)$x['m']); }
    $cat = []; foreach (tienda_products() as $p) $cat[$plano($p['title'])] = $p;
    $f = []; foreach ($pr as $n => $r) $f[] = [$n, isset($cat[$n]) ? (float)$cat[$n]['price'] : null, $r['seen'], $r['det'], $r['photos'], $r['demo'], $r['buy'], $r['ven'], $r['pes'], inf_pct($r['buy'], $r['det'])];
    usort($f, fn($a, $b) => [$b[3] + $b[5], $b[2]] <=> [$a[3] + $a[5], $a[2]]);
    $TB['Productos'] = ['nota' => 'Visitas distintas que hicieron cada cosa. Ordenado por interés: detalle y demo primero.', 'cols' => ['Producto', 'Precio $', 'Lo vieron', 'Abrieron detalle', 'Miraron fotos', 'Abrieron demo', 'Tocaron Comprar', 'Ventas', 'Pesos', 'Compra / detalle'], 'fmt' => [10 => '%'], 'w' => [48, 12, 11, 17, 15, 15, 17, 9, 12, 17], 'filas' => $f];
    $f = []; $sin = 0; foreach ($cat as $n => $p) { if (empty($p['visible'])) continue; $r = $pr[$n] ?? null; $nada = !$r || ($r['seen'] + $r['det'] === 0); $sin += $nada ? 1 : 0;
        $f[] = [$n, ($p['id'] ?? '') === LECTOR_SLUG ? 'Apps web' : (($p['type'] ?? '') === 'excel' || !empty($p['gratis']) ? 'Planner/Excel' : (en_agendas($p) ? 'Agendas' : 'Cuadernos')), types()[$p['type']] ?? $p['type'], (float)$p['price'], isset($p['antes']) ? (float)$p['antes'] : null, !empty($p['gratis']) ? 'Sí' : 'No', count($p['images']), mb_strlen(strip_tags((string)$p['long'])), $nada ? 'Nadie lo vio' : 'Visto', product_link($p)]; }
    $TB['Catálogo'] = ['nota' => 'Lo que está publicado hoy, en el orden de la tienda.', 'cols' => ['Producto', 'Sección', 'Tipo', 'Precio $', 'Precio sin oferta', 'Gratis', 'Fotos', 'Letras de descripción', 'En el período', 'Link'], 'w' => [48, 15, 25, 12, 18, 9, 8, 22, 15, 60], 'filas' => $f];
    $f = []; foreach ($O as $o) $f[] = [substr((string)$o['created_at'], 0, 16), $plano($o['product_title']), (float)$o['amount'], $o['currency'], $tipoO($o), ['paid' => 'Pagado', 'pending' => 'Sin terminar'][$o['status']] ?? $o['status'], ($o['trk_src'] ?? '') !== '' ? source_label((string)$o['trk_src']) : 'Sin dato', (string)$o['fail_reason'], (int)$o['downloads']];
    $TB['Pedidos'] = ['nota' => 'Sin mails ni datos de quien compra. «Prueba tuya» se marca solo desde que existe esa opción: los pedidos viejos pueden ser pruebas.', 'cols' => ['Fecha', 'Producto', 'Monto', 'Moneda', 'Cómo', 'Estado', 'Origen', 'Motivo si falló', 'Descargas'], 'w' => [17, 60, 11, 9, 20, 14, 30, 30, 11], 'filas' => $f];
    $f = []; $i = 0; foreach (array_reverse($S) as $s) { if (++$i > 400) break; $a = []; foreach ($s['ev'] as $e) { $x = inf_accion($e); if (end($a) !== $x) $a[] = $x; } $f[] = [substr($s['ini'], 0, 16), INF_DIAS[date('D', strtotime($s['ini']))], $s['dev'], $s['src'], $s['tiempo'], $s['baja'], mb_substr(implode(' > ', $a), 0, 900), $s['salida']]; }
    $TB['Visita por visita'] = ['nota' => 'Las últimas 400 visitas de personas, con lo que hicieron en orden. Sin datos que las identifiquen.', 'cols' => ['Entró', 'Día', 'Aparato', 'Origen', 'Segundos', 'Bajó %', 'Qué hizo', 'Última página'], 'w' => [17, 12, 13, 30, 10, 9, 110, 40], 'filas' => $f];

    // Lo que llama la atención
    $A = []; $al = function (string $g, string $q, string $e, string $r) use (&$A) { $A[] = [$g, $q, $e, $r]; }; $pc = fn($x) => number_format($x * 100, 0, ',', '.') . ' %';
    if ($k['n'] < 100) $al('Cuidado', 'Hay pocas visitas para sacar conclusiones firmes', "{$k['n']} visitas de personas en el período", 'Tomá todo como pista. Elegí un período más largo o juntá más visitas antes de cambiar mucho.');
    if (count($T) && $dud / count($T) > .15) $al('Cuidado', 'Una parte de las visitas parecen robots', "$dud de " . count($T) . ' visitas (' . $pc($dud / count($T)) . '): computadora, una sola carga y nada más', 'No las cuentes como gente que se fue. El informe ya las deja aparte.');
    if ($k['ini'] >= 10 && ($x = $k['reb'] / $k['ini']) > .5) $al($x > .75 ? 'Grave' : 'Importante', 'La mayoría entra al inicio y se va sin tocar nada', "{$k['reb']} de {$k['ini']} (" . $pc($x) . ')', 'Revisá qué se ve en la primera pantalla del celular, el cartel que se abre al entrar y si lo que promete la publicación aparece arriba.');
    if ($k['n'] >= 10 && ($x = $k['visto'] / $k['n']) < .4) $al('Grave', 'Pocos llegan a ver un producto', "{$k['visto']} de {$k['n']} visitas (" . $pc($x) . ')', 'Subí productos con foto y precio a la primera pantalla, o mandá los links de las redes directo a un producto o a una sección.');
    foreach ($gS as $n => $x) { $q = inf_nums($x); if ($q['ini'] >= 15 && $q['reb'] / $q['ini'] > .8) $al('Importante', "La gente de $n casi no pasa del inicio", "{$q['reb']} de {$q['ini']} (" . $pc($q['reb'] / $q['ini']) . ')', "Probá que el link de $n lleve a la página del producto que mostrás en esa publicación."); }
    if ($k['det'] >= 8 && $k['buy'] === 0) $al('Importante', 'Abren productos pero nadie toca Comprar', "{$k['det']} visitas abrieron un detalle", 'Mirá precio, fotos de adentro, qué incluye y si el botón se ve sin bajar.');
    if ($pend) $al('Importante', 'Compras que llegaron al pago y no terminaron', count($pend) . ' en el período (pueden incluir pruebas propias)', 'Revisá la hoja Pedidos: producto, medio de pago y motivo.');
    if ($sin) $al('Dato', 'Productos publicados que nadie vio', "$sin productos", 'Están en la hoja Catálogo. Mostralos en redes con su link directo o subilos en el orden.');
    $cero = count(array_filter($dias, fn($l) => !$l)); if (count($dias) > 6 && $cero / count($dias) > .3) $al('Importante', 'Muchos días sin ninguna visita', "$cero de " . count($dias) . ' días', 'La tienda recibe gente solo cuando publicás o pautás. Hace falta constancia.');
    if ($lent && ($x = count(array_filter($lent, fn($v) => $v > 4000)) / count($lent)) > .25) $al('Importante', 'La página tarda en cargar', $pc($x) . ' de las visitas esperó más de 4 segundos', 'Achicar imágenes y animación del inicio.');
    $hN = array_map('count', $hs); arsort($hN); $top = array_slice(array_filter($hN), 0, 3, true);
    if ($top) { $l = []; foreach ($top as $h => $c) $l[] = sprintf('%02d h (%d %s en %d %s)', $h, $c, $c === 1 ? 'visita' : 'visitas', $hd[$h], $hd[$h] === 1 ? 'solo día' : 'días distintos'); $al('Dato', 'Horas con más entradas', implode(', ', $l), $k['n'] >= 100 ? 'Publicá entre 30 y 60 minutos antes. Ojo: también refleja a qué hora venís publicando, así que probá otras horas para comparar.' : 'Todavía son pocas visitas para elegir una hora. Probá publicar a distintas horas y compará.'); }
    if (!$k['segn']) $al('Cuidado', 'Todavía no hay datos de tiempo, desplazamiento ni molestias', 'Se empezó a medir el 30/12/2026', 'Volvé a bajar el informe en una o dos semanas.');
    $TB = ['Llama la atención' => ['nota' => 'Señales que salen solas de los números. Son pistas para investigar, no conclusiones.', 'cols' => ['Nivel', 'Qué pasa', 'De dónde sale', 'Por dónde empezar'], 'w' => [13, 50, 60, 80], 'filas' => $A]] + $TB;
    $TB['Plan'] = ['nota' => 'Para completar con lo que proponga la IA.', 'cols' => ['Prioridad', 'Problema', 'Dato que lo muestra', 'Qué cambiar', 'Dónde (página o red)', 'Esfuerzo', 'Fecha', 'Cómo mido si funcionó', 'Resultado'], 'w' => [11, 36, 36, 44, 24, 12, 12, 36, 24], 'filas' => array_map(fn($i) => [$i, '', '', '', '', '', '', '', ''], range(1, 15))];
    return ['d' => $d, 'desde' => substr((string)max($desde, $from), 0, 10), 'hasta' => date('Y-m-d'), 'hoy' => date('d/m/Y H:i'), 'k' => $k, 'dud' => $dud, 'total' => count($T), 'ventas' => count($pag), 'pend' => count($pend), 'paso' => $paso, 'dias' => array_map('count', $dias), 'horas' => array_map('count', $hs), 'mapa' => $M, 'tablas' => $TB, 'pedido' => informe_pedido()];
}
function product_link(array $p): string { return ($p['id'] ?? '') === LECTOR_SLUG ? site_url('lector/') : site_url('producto/' . rawurlencode((string)$p['id'])); }

/** Lo que se le pide a la IA y el contexto para que no invente */
function informe_pedido(): array {
    $o = promo(); $sec = implode(', ', array_map(fn($x) => $x[1], secciones()));
    return [
        'Qué necesito' => [
            'Analizá a fondo este informe de mi tienda online y ayudame a vender más. Respondé en español, con palabras simples y sin rodeos.',
            '1. Diagnóstico: qué está mal, ordenado de lo más grave a lo menos grave. En cada punto poné el número que lo demuestra y de qué tabla sale.',
            '2. Por qué la gente no pasa del inicio: dame las causas más probables y, para cada una, cómo comprobarla.',
            '3. Qué interesa más: productos, secciones y botones. Separá lo que miran de lo que quieren comprar.',
            '4. Qué puede molestar: carteles, demoras, toques que no hacen nada, textos o pasos de más.',
            '5. Días y horas para publicar en cada red. Decime si los datos alcanzan o si conviene probar otros horarios.',
            '6. Correcciones: qué cambiar en la página, en qué lugar exacto y qué texto poner. Primero lo que lleva menos trabajo y puede dar más resultado.',
            '7. Plan de 30 días, semana por semana: cambios en la tienda, qué publicar, a qué hora, con qué link y qué número mirar. Usá las columnas de la tabla «Plan».',
            '8. Qué dato falta medir para estar seguros.',
        ],
        'Reglas para el análisis' => [
            'No inventes datos. Si la muestra es chica, decilo y tratá la conclusión como hipótesis.',
            'Las visitas dudosas (posibles robots) ya están separadas: no las sumes a la gente que se fue.',
            'Una hora con muchas visitas puede venir de una sola publicación: mirá la columna «Días distintos».',
            'El tiempo, el desplazamiento, las molestias y «Empezó a completar la compra» se miden desde el 30/12/2026.',
            'La página de presentación del Lector YOYI\'R no está incluida en estas visitas.',
        ],
        'Cómo es la tienda' => [
            'Es ' . site_url('') . ', de EstrategIA (Argentina). Vende productos digitales: no se envía nada físico.',
            'Secciones: ' . $sec . '.',
            'En el inicio se ve primero una animación con portadas que giran, un título y dos botones. Desde el 30/12/2026, en el celular también hay una tira de productos con foto y precio debajo del título (sus toques figuran como «Inicio, foto de…» y no suman en «Vieron un producto»). El resto de los productos está más abajo, por secciones.',
            $o ? 'Desde el 30/12/2026 el cartel de oferta sale a los 20 segundos, una vez por visita, y en el celular es una tarjeta chica abajo; antes salía al medio segundo y tapaba casi toda la pantalla. Compará antes y después de esa fecha. Oferta vigente: agendas y cuadernos a ' . format_price($o['precio']) . ($o['kit'] > 0 ? ' y kits a ' . format_price($o['kit']) : '') . ' hasta el ' . $o['fecha'] . '. Hay una sola burbuja, la de la oferta.' : 'No hay oferta activa ahora. Hay una burbuja con una guía para elegir.',
            'Para comprar hay que abrir el producto, dejar el mail y pagar con Mercado Pago' . (function_exists('pp_configured') && pp_configured() ? ' o PayPal' : '') . '. El archivo se descarga en el momento y también llega por mail.',
            'La gente llega sobre todo por Instagram, Facebook, TikTok y Google.',
        ],
    ];
}
function informe_pedido_txt(): string { $o = ''; foreach (informe_pedido() as $t => $l) $o .= mb_strtoupper($t) . "\n" . implode("\n", $l) . "\n\n"; return trim($o); }

/* ---------- Excel ---------- */
function informe_xlsx(array $D): string {
    $x = fn($s) => htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string)$s) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $col = function (int $i): string { $s = ''; for (; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; };
    $cel = function (int $c, int $r, $v, int $st) use ($x, $col): string { $ref = $col($c) . $r; if ($v === null || $v === '') return "<c r=\"$ref\" s=\"$st\"/>"; if (is_int($v) || is_float($v)) return "<c r=\"$ref\" s=\"$st\"><v>$v</v></c>"; return "<c r=\"$ref\" s=\"$st\" t=\"inlineStr\"><is><t xml:space=\"preserve\">" . $x($v) . '</t></is></c>'; };
    // estilos: 0 normal, 1 título, 2 nota, 3 encabezado, 4 texto con borde, 5 número, 6 porcentaje, 7 subtítulo
    $hojas = []; $r = 1; $o = '<row r="1" ht="30" customHeight="1">' . $cel(1, 1, 'Informe de la tienda para analizar con IA', 1) . '</row><row r="2">' . $cel(1, 2, 'Del ' . $D['desde'] . ' al ' . $D['hasta'] . '. Generado el ' . $D['hoy'] . '. No incluye mails ni datos personales.', 2) . '</row><row r="3">' . $cel(1, 3, 'Subí este archivo a la IA que uses y escribile: «Seguí las instrucciones de la hoja Leer primero».', 2) . '</row>'; $r = 4;
    foreach ($D['pedido'] as $t => $l) { $r++; $o .= "<row r=\"$r\" ht=\"24\" customHeight=\"1\">" . $cel(1, $r, $t, 7) . '</row>'; $r++; foreach ($l as $q) { $al = 16 * max(1, (int)ceil(mb_strlen($q) / 125)); $o .= "<row r=\"$r\" ht=\"$al\" customHeight=\"1\">" . $cel(1, $r, $q, 8) . '</row>'; $r++; } }
    $ws = fn(string $cols, string $rows, string $ex = '', string $view = '') => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView showGridLines="0" workbookViewId="0">' . $view . '</sheetView></sheetViews><cols>' . $cols . '</cols><sheetData>' . $rows . '</sheetData>' . $ex . '<pageSetup orientation="landscape" fitToHeight="0"/></worksheet>';
    $hojas['Leer primero'] = $ws('<col min="1" max="1" width="120" customWidth="1"/>', $o);
    foreach ($D['tablas'] as $n => $t) {
        $cols = ''; foreach ($t['cols'] as $i => $_) $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . ($t['w'][$i] ?? 16) . '" customWidth="1"/>';
        $o = '<row r="1" ht="28" customHeight="1">' . $cel(1, 1, $n, 1) . '</row><row r="2">' . $cel(1, 2, $t['nota'], 2) . '</row><row r="4" ht="32" customHeight="1">'; foreach ($t['cols'] as $i => $c) $o .= $cel($i + 1, 4, $c, 3); $o .= '</row>'; $r = 5;
        foreach ($t['filas'] as $f) { $ln = 1; $c = ''; foreach (array_values($f) as $i => $v) { $c .= $cel($i + 1, $r, $v, ($t['fmt'][$i + 1] ?? '') === '%' ? 6 : (is_float($v) && fmod($v, 1.0) != 0.0 ? 9 : (is_int($v) || is_float($v) ? 5 : 4))); if (is_string($v)) $ln = max($ln, (int)ceil(mb_strlen($v) / max(5, ($t['w'][$i] ?? 16) * 1.05))); } $o .= "<row r=\"$r\" ht=\"" . min(240, 16 * $ln) . "\" customHeight=\"1\">$c</row>"; $r++; }
        if (!$t['filas']) { $o .= "<row r=\"5\">" . $cel(1, 5, 'Todavía no hay datos en este período.', 2) . '</row>'; }
        $u = $col(count($t['cols'])); $ex = $t['filas'] ? "<autoFilter ref=\"A4:$u" . ($r - 1) . '"/>' : '';
        if ($n === 'Día y hora') $ex .= "<conditionalFormatting sqref=\"B5:Y11\"><cfRule type=\"colorScale\" priority=\"1\"><colorScale><cfvo type=\"min\"/><cfvo type=\"max\"/><color rgb=\"FFFFFFFF\"/><color rgb=\"FF8B6FD6\"/></colorScale></cfRule></conditionalFormatting>";
        $hojas[$n] = $ws($cols, $o, $ex, '<pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/>');
    }
    $f = tempnam(sys_get_temp_dir(), 'inf'); $z = new ZipArchive(); $z->open($f, ZipArchive::OVERWRITE);
    $ct = ''; $rel = ''; $sh = ''; $dn = ''; $i = 0;
    foreach ($hojas as $n => $xml) { $i++; $z->addFromString("xl/worksheets/sheet$i.xml", $xml); $ct .= "<Override PartName=\"/xl/worksheets/sheet$i.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>"; $rel .= "<Relationship Id=\"rId$i\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$i.xml\"/>"; $sh .= '<sheet name="' . $x(mb_substr($n, 0, 31)) . "\" sheetId=\"$i\" r:id=\"rId$i\"/>";
        if (preg_match('/<autoFilter ref="([A-Z]+)(\d+):([A-Z]+)(\d+)"/', $xml, $m)) $dn .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . ($i - 1) . "\" hidden=\"1\">'" . $x($n) . "'!\${$m[1]}\${$m[2]}:\${$m[3]}\${$m[4]}</definedName>"; }
    $bd = '<border><left/><right/><top/><bottom style="thin"><color rgb="FFE4DEEE"/></bottom><diagonal/></border>'; $al = '<alignment vertical="top" wrapText="1"/>';
    $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $ct . '</Types>');
    $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $sh . '</sheets>' . ($dn ? "<definedNames>$dn</definedNames>" : '') . '</workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rel . '<Relationship Id="rId' . ($i + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $z->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00"/></numFmts><fonts count="5"><font><sz val="11"/><color rgb="FF201A2B"/><name val="Calibri"/></font><font><b/><sz val="18"/><color rgb="FF4B3A8C"/><name val="Calibri"/></font><font><sz val="11"/><color rgb="FF5D5570"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="13"/><color rgb="FF4B3A8C"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF4B3A8C"/></patternFill></fill></fills><borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>' . $bd . '</borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="10"><xf/><xf fontId="1" applyFont="1"/><xf fontId="2" applyFont="1"/><xf fontId="3" fillId="2" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf><xf borderId="1" applyBorder="1" applyAlignment="1">' . $al . '</xf><xf numFmtId="3" borderId="1" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment vertical="top"/></xf><xf numFmtId="9" borderId="1" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment vertical="top"/></xf><xf fontId="4" applyFont="1"/><xf applyAlignment="1">' . $al . '</xf><xf numFmtId="164" borderId="1" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment vertical="top"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
    $z->close(); $b = (string)file_get_contents($f); @unlink($f); return $b;
}

/* ---------- PDF ---------- */
function informe_pdf(array $D): string {
    if (!defined('FPDF_FONTPATH')) define('FPDF_FONTPATH', __DIR__ . '/fpdf/font/');
    require_once __DIR__ . '/fpdf/informe_pdf.php';
    return (new InformePDF())->armar($D);
}
