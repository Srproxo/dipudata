<?php
use App\Datos;
/** @var array $pc @var string $camP */
$m = $pc['_meta'] ?? [];
$s = $pc[$camP] ?? [];
$esSen = $camP === 'Senadores';
$D = $pc['Diputados'] ?? []; $Sn = $pc['Senadores'] ?? [];
$bloques = $s['bloques'] ?? [];
$maxP = max(1, ...array_map(static fn($b) => (int)$b['proyectos'], $bloques ?: [['proyectos' => 1]]));
$comCam = [];
foreach ($s['comisiones'] ?? [] as [$c, $n]) { $comCam[$c] = $n; }
$baseCom = max(1, (int)($s['con_comision'] ?? 0));
?>
<p class="antetitulo">Congreso de la Nación</p>
<h1 class="titulo">Proyectos del Congreso.</h1>
<p class="bajada">Qué presentaron diputados y senadores desde el 10 de diciembre de 2025, quién lo presentó, qué bloque presenta más y sobre qué temas. Con los archivos oficiales de cada cámara.</p>

<dl class="ficha" style="max-width:36rem;margin-top:1.5rem">
  <div><dt>Proyectos presentados en Diputados</dt><dd class="num"><?= num_es($D['total'] ?? 0) ?> <span class="tenue pequeno">hasta el <?= e(fecha_es($D['hasta'] ?? '')) ?></span></dd></div>
  <div><dt>Proyectos de senadores en ejercicio</dt><dd class="num"><?= num_es($Sn['total'] ?? 0) ?> <span class="tenue pequeno">hasta el <?= e(fecha_es($Sn['hasta'] ?? '')) ?></span></dd></div>
  <div><dt>Llegaron a Diputados desde el Senado</dt><dd class="num"><?= num_es($m['revision_del_senado'] ?? 0) ?></dd></div>
  <div><dt>Dictámenes de comisión (órdenes del día) de Diputados</dt><dd class="num"><?= num_es($m['ordenes_del_dia'] ?? 0) ?></dd></div>
</dl>

<?= proyectos_subnav('/proyectos') ?>

<h2 class="seccion-titulo" style="margin-top:2rem">Qué bloque presenta más</h2>
<?= pestanas_camara('/proyectos', $camP) ?>
<p class="bajada" style="margin-top:1rem">Proyectos <?= $esSen ? 'en los que un senador en ejercicio es el primer firmante, contados una sola vez' : 'cuyo autor es un diputado en ejercicio' ?>, sumados por su bloque actual. Como los bloques tienen tamaños muy distintos, la columna <b>por legislador y mes</b> es la que permite compararlos.</p>
<div class="tabla-caja" style="margin-top:1rem"><table class="tabla tabla-cifras">
  <thead><tr><th scope="col">Bloque</th><th scope="col" class="der">Legisladores</th><th scope="col" class="der">Proyectos</th><th scope="col" class="der">Por legislador y mes</th><th scope="col" class="der">Mediana por legislador</th><th scope="col" class="der">De ley</th><th scope="col" class="der">Reconocimientos</th></tr></thead>
  <tbody>
  <?php foreach ($bloques as $b): $u = url_bloque_nombre($b['bloque'], $esSen); ?>
    <tr>
      <td class="celda-nombre-td"><span class="celda-valor"><i class="punto" style="background:<?= e(color_bloque_nombre($b['bloque'], $camP)) ?>"></i><?= $u ? '<a href="' . e($u) . '">' . e($b['bloque']) . '</a>' : e($b['bloque']) ?>
        <span class="barra-mini" aria-hidden="true"><span style="width:<?= e(number_format(100 * $b['proyectos'] / $maxP, 1, '.', '')) ?>%;background:var(--acento)"></span></span></span></td>
      <td class="der num" data-etiqueta="Legisladores"><?= (int)$b['legisladores'] ?></td>
      <td class="der num" data-etiqueta="Proyectos"><a href="/proyectos/lista?camara=<?= $esSen ? 'S' : 'D' ?>&amp;bloque=<?= e(rawurlencode($b['bloque'])) ?>"><?= num_es($b['proyectos']) ?></a></td>
      <td class="der num" data-etiqueta="Por legislador y mes"><?= num_es($b['por_legislador_mes'], 1) ?></td>
      <td class="der num" data-etiqueta="Mediana por legislador"><?= num_es($b['mediana_proyectos'], is_float($b['mediana_proyectos']) && fmod($b['mediana_proyectos'], 1.0) ? 1 : 0) ?></td>
      <td class="der num" data-etiqueta="De ley"><?= num_es($b['ley']) ?></td>
      <td class="der num" data-etiqueta="Reconocimientos"><?= e(pct_txt((int)$b['reconocimientos'], (int)$b['proyectos'], 0)) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<p class="tenue pequeno" style="margin-top:.6rem;max-width:62ch">Además hay <?= num_es($s['sin_bloque'] ?? 0) ?> proyectos <?= $esSen ? 'sin un senador en ejercicio como primer firmante (lo encabeza alguien que ya no es senador o el extracto no trae firmantes)' : 'del Poder Ejecutivo, de comisiones o de autores que ya no son diputados' ?>: no se suman a ningún bloque.</p>

<h2 class="seccion-titulo" style="margin-top:2.5rem">En qué temas presenta cada bloque</h2>
<p class="bajada" style="margin-top:0">El tema de un proyecto es la comisión que lo recibe en primer lugar (el primer giro). Para cada bloque, sus cinco comisiones más frecuentes y, al lado, cuánto pesa esa comisión en toda la cámara: si el bloque está muy por encima, es un tema en el que se concentra.</p>
<?php $i = 0; foreach ($bloques as $b): if ((int)$b['con_comision'] < 15) continue; $i++; $top = array_slice($b['comisiones'], 0, 5); $maxC = max(1, (int)($top[0][1] ?? 1)); ?>
<details class="tema-bloque"<?= $i <= 3 ? ' open' : '' ?>>
  <summary><i class="punto" style="background:<?= e(color_bloque_nombre($b['bloque'], $camP)) ?>"></i><span class="tema-bloque-n"><?= e($b['bloque']) ?></span> <span class="tenue pequeno"><?= num_es($b['con_comision']) ?> proyectos con comisión</span></summary>
  <ul class="ejes">
    <?php foreach ($top as [$c, $n]): $pb = 100 * $n / max(1, $b['con_comision']); $pcam = 100 * ($comCam[$c] ?? 0) / $baseCom; ?>
      <li>
        <span class="ejes-nombre"><?= e($c) ?></span>
        <span class="barra ejes-barra" aria-hidden="true"><span style="width:<?= e(number_format(100 * $n / $maxC, 1, '.', '')) ?>%;background:<?= e(color_bloque_nombre($b['bloque'], $camP)) ?>"></span></span>
        <span class="ejes-num num"><?= num_es($n) ?> <span class="tenue">(<?= num_es($pb, 0) ?> %)</span></span>
        <span class="ejes-votos tenue pequeno"><?= isset($comCam[$c]) ? 'Toda la cámara: ' . num_es($pcam, 0) . ' %' : 'Fuera de las 12 comisiones más frecuentes de la cámara' ?></span>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($b['ejes']): $ej = $b['ejes']; usort($ej, static fn($x, $y) => $y[1] <=> $x[1]); ?>
    <p class="pequeno tenue" style="margin:.6rem 0 0">Por eje temático: <?= e(implode(' · ', array_map(static fn($x) => $x[0] . ' ' . $x[1], array_slice($ej, 0, 5)))) ?>. <a href="/proyectos/lista?camara=<?= $esSen ? 'S' : 'D' ?>&amp;bloque=<?= e(rawurlencode($b['bloque'])) ?>">Ver sus proyectos</a></p>
  <?php endif; ?>
</details>
<?php endforeach; ?>

<div class="aviso" style="margin-top:2rem">
  <p style="margin:0 0 .5rem"><strong>Cómo leer estas cifras.</strong></p>
  <ul class="lista-simple">
    <li><strong>Período</strong>: desde el 10 de diciembre de 2025, cuando asumió la composición actual, hasta el último proyecto de cada archivo (Diputados: <?= e(fecha_es($D['hasta'] ?? '')) ?>; Senado: <?= e(fecha_es($Sn['hasta'] ?? '')) ?>).</li>
    <li><strong>Bloque</strong>: el bloque actual de cada legislador. Si alguien cambió de bloque en el período, todos sus proyectos cuentan en el actual.</li>
    <li><strong>Autor</strong>: en Diputados el archivo oficial trae un solo autor por proyecto y no trae cofirmantes. En el Senado cada proyecto figura en la página de todos sus firmantes: acá se cuenta una vez, en el bloque de quien firma primero.</li>
    <li><strong>Por legislador y mes</strong>: proyectos del bloque dividido por la suma de los meses que cada integrante estuvo en funciones en el período (quien asumió después cuenta menos meses).</li>
    <li><strong>Reconocimientos</strong>: declaraciones y resoluciones de beneplácito, homenaje, adhesión o «de interés». Se detectan por palabras del título (la regla está en la <a href="/metodologia#proyectos-camara">metodología</a>).</li>
    <li>Los proyectos que envía el Poder Ejecutivo (<?= num_es($m['autores_diputados']['ejecutivo'] ?? 0) ?> en Diputados en el período) no cuentan para ningún bloque.</li>
    <li>Presentar más proyectos no quiere decir trabajar más ni legislar mejor. Para ver varios indicadores juntos, mirá la <a href="/proyectos/actividad">actividad por legislador</a>.</li>
  </ul>
</div>
<p class="fuente-pie">Fuentes: proyectos parlamentarios, giro a comisiones y dictámenes de la Cámara de Diputados (datos.hcdn.gob.ar); proyectos y giros de cada senador en senado.gob.ar; tabla de ejes por comisión de DipuData. Detalle en <a href="/metodologia#proyectos-camara">la metodología</a>.</p>
