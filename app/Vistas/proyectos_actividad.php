<?php
use App\Datos;
/** @var array $pc @var string $camP */
$esSen = $camP === 'Senadores';
$s = $pc[$camP] ?? [];
$act = $s['actividad'] ?? [];
$med = $s['medianas'] ?? [];
$minM = (int)($pc['_meta']['min_meses'] ?? 3);
$bloquesCam = array_values(array_unique(array_map(static fn($l) => $l['bloque'], Datos::legisladores($camP))));
sort($bloquesCam);
$bloqueSel = is_string($_GET['bloque'] ?? null) && in_array($_GET['bloque'], $bloquesCam, true) ? (string)$_GET['bloque'] : '';
$filas = [];
foreach (Datos::legisladores($camP) as $l) {
    $a = $act[$l['slug']] ?? null;
    if (!$a || ($bloqueSel && $l['bloque'] !== $bloqueSel)) { continue; }
    $filas[] = ['l' => $l, 'a' => $a];
}
$cols = $esSen ? ['nombre', 'presentismo', 'proyectos', 'ley', 'reconocimientos', 'firmados'] : ['nombre', 'presentismo', 'proyectos', 'ley', 'reconocimientos', 'dictamen', 'comisiones'];
[$orden, $dir] = orden_tabla($cols, 'proyectos');
$filas = ordenar_filas($filas, static fn($f) => match ($orden) {
    'nombre' => Datos::normalizar(($f['l']['apellido'] ?? '') . ' ' . $f['l']['nombre']),
    'presentismo' => $f['a']['voto_pct'], 'ley' => $f['a']['ley'], 'reconocimientos' => $f['a']['reconocimientos'],
    'dictamen' => $f['a']['con_dictamen'], 'comisiones' => $f['a']['comisiones'], 'firmados' => $f['a']['firmados'],
    default => $f['a']['proyectos'],
}, $dir);
[$filasPag, $pagina, $paginas] = paginar($filas);
$base = '/proyectos/actividad';
$fmtMed = static fn($v, $dec = 0) => $v === null ? '—' : num_es($v, fmod((float)$v, 1.0) ? 1 : $dec);
?>
<nav class="migas" aria-label="Ubicación"><a href="/proyectos">Proyectos</a> / Actividad por legislador</nav>
<p class="antetitulo">Proyectos · desde el 10 de diciembre de 2025</p>
<h1 class="titulo">Actividad de cada legislador.</h1>
<p class="bajada">Cuatro cosas que los registros oficiales permiten medir: si votó en las votaciones nominales, cuántos proyectos presentó, cuántos de ellos son proyectos de ley y cuántos tuvieron dictamen de comisión. Cada indicador va por separado y al lado de la mediana de su cámara.</p>

<?= proyectos_subnav('/proyectos/actividad') ?>

<div class="aviso">
  <p style="margin:0 0 .5rem"><strong>Por qué no hay un puntaje único de «cuánto trabaja».</strong></p>
  <p style="margin:0">Buena parte del trabajo de un legislador no deja un registro abierto: las reuniones de comisión (las fuentes que usa el sitio no traen la asistencia), los discursos, la negociación de un dictamen, la atención de su provincia. Sumar los indicadores en un número le daría un peso inventado a cada uno. Por eso se muestran por separado, con su fuente, y se compara cada uno con la mediana de la cámara: la mitad de los legisladores está por encima y la otra mitad por debajo.</p>
</div>

<h2 class="seccion-titulo" style="margin-top:2rem">Por bloque</h2>
<?= pestanas_camara($base, $camP) ?>
<div class="tabla-caja" style="margin-top:1rem"><table class="tabla tabla-cifras">
  <thead><tr><th scope="col">Bloque</th><th scope="col" class="der">Legisladores</th><th scope="col" class="der">Votó (mediana)</th><th scope="col" class="der">Proyectos (mediana)</th><th scope="col" class="der">Por legislador y mes</th><th scope="col" class="der">De ley</th></tr></thead>
  <tbody>
  <tr class="fila-mediana"><td class="td-bloque-ancho celda-nombre-td"><span class="celda-valor"><b>Toda la cámara (mediana)</b></span></td><td class="der num" data-etiqueta="Legisladores"><?= (int)($s['legisladores_en_medianas'] ?? 0) ?></td><td class="der num" data-etiqueta="Votó (mediana)"><?= $fmtMed($med['voto_pct'] ?? null, 1) ?> %</td><td class="der num" data-etiqueta="Proyectos por legislador"><?= $fmtMed($med['proyectos'] ?? null) ?></td><td class="der num" data-etiqueta="Por legislador y mes">—</td><td class="der num" data-etiqueta="De ley"><?= $fmtMed($med['ley'] ?? null) ?></td></tr>
  <?php foreach ($s['bloques'] ?? [] as $b): ?>
    <tr>
      <td class="td-bloque-ancho celda-nombre-td"><span class="celda-valor"><i class="punto" style="background:<?= e(color_bloque_nombre($b['bloque'], $camP)) ?>"></i><a href="<?= e(url_con(['bloque' => $b['bloque'], 'pagina' => null])) ?>#legisladores"><?= e($b['bloque']) ?></a></span></td>
      <td class="der num" data-etiqueta="Legisladores"><?= (int)$b['legisladores'] ?></td>
      <td class="der num" data-etiqueta="Votó (mediana)"><?= $b['mediana_presentismo'] === null ? '—' : num_es($b['mediana_presentismo'], 1) . ' %' ?></td>
      <td class="der num" data-etiqueta="Proyectos por legislador"><?= $fmtMed($b['mediana_proyectos']) ?></td>
      <td class="der num" data-etiqueta="Por legislador y mes"><?= num_es($b['por_legislador_mes'], 1) ?></td>
      <td class="der num" data-etiqueta="De ley"><?= num_es($b['ley']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>

<h2 class="seccion-titulo" id="legisladores" style="margin-top:2.5rem"><?= $esSen ? 'Senadores' : 'Diputados' ?><?= $bloqueSel ? ' de ' . e($bloqueSel) : '' ?></h2>
<form class="filtros" method="get" action="<?= e($base) ?>#legisladores">
  <?php if ($esSen): ?><input type="hidden" name="camara" value="senado"><?php endif; ?>
  <label>Bloque
    <select name="bloque"><option value="">Todos</option>
      <?php foreach ($bloquesCam as $b): ?><option value="<?= e($b) ?>"<?= $bloqueSel === $b ? ' selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?>
    </select>
  </label>
  <button class="boton" type="submit">Filtrar</button>
  <?php if ($bloqueSel): ?><a class="enlace-limpiar" href="<?= e($base . ($esSen ? '?camara=senado' : '')) ?>#legisladores">Quitar filtro</a><?php endif; ?>
</form>
<div class="tabla-caja" style="margin-top:1rem"><table class="tabla tabla-cifras">
  <thead><tr>
    <?= th_orden('nombre', $esSen ? 'Senador' : 'Diputado', $orden, $dir, false) ?>
    <?= th_orden('presentismo', 'Votó', $orden, $dir) ?>
    <?= th_orden('proyectos', $esSen ? 'Primer firmante' : 'Proyectos', $orden, $dir) ?>
    <?= th_orden('ley', 'De ley', $orden, $dir) ?>
    <?= th_orden('reconocimientos', 'Reconocimientos', $orden, $dir) ?>
    <?php if ($esSen): ?><?= th_orden('firmados', 'Firmó con otros', $orden, $dir) ?><?php else: ?><?= th_orden('dictamen', 'Con dictamen', $orden, $dir) ?><?= th_orden('comisiones', 'Comisiones', $orden, $dir) ?><?php endif; ?>
  </tr></thead>
  <tbody>
  <tr class="fila-mediana"><td class="celda-nombre-td"><span class="celda-valor"><b>Mediana de la cámara</b></span></td>
    <td class="der num" data-etiqueta="Votó"><?= $fmtMed($med['voto_pct'] ?? null, 1) ?> %</td>
    <td class="der num" data-etiqueta="<?= $esSen ? 'Primer firmante' : 'Proyectos' ?>"><?= $fmtMed($med['proyectos'] ?? null) ?></td>
    <td class="der num" data-etiqueta="De ley"><?= $fmtMed($med['ley'] ?? null) ?></td>
    <td class="der num" data-etiqueta="Reconocimientos"><?= $fmtMed($med['reconocimientos'] ?? null) ?></td>
    <?php if ($esSen): ?><td class="der num" data-etiqueta="Firmó con otros"><?= $fmtMed($med['firmados'] ?? null) ?></td><?php else: ?><td class="der num" data-etiqueta="Con dictamen"><?= $fmtMed($med['con_dictamen'] ?? null) ?></td><td class="der num" data-etiqueta="Comisiones"><?= $fmtMed($med['comisiones'] ?? null) ?></td><?php endif; ?>
  </tr>
  <?php foreach ($filasPag as $f): $lg = $f['l']; $a = $f['a']; $corto = $a['meses'] < $minM; ?>
    <tr>
      <td class="celda-nombre-td"><span class="celda-nombre"><?= avatar($lg, 32) ?><span><a href="<?= e(Datos::urlLegislador($lg)) ?>/proyectos"><?= e($lg['nombre']) ?></a><span class="tenue pequeno block"><?= e($lg['bloque']) ?> · <?= e($lg['provincia']) ?><?= $corto ? ' · en funciones ' . num_es($a['meses'], 1) . ' meses' : '' ?></span></span></span></td>
      <td class="der num" data-etiqueta="Votó"><span class="celda-valor"><?= $a['voto_pct'] === null ? '—' : num_es($a['voto_pct'], 1) . ' %' ?><?php if ($a['votaciones']): ?><span class="tenue pequeno block"><?= (int)$a['emitio'] ?> de <?= (int)$a['votaciones'] ?></span><?php endif; ?></span></td>
      <td class="der num" data-etiqueta="<?= $esSen ? 'Primer firmante' : 'Proyectos' ?>"><?= (int)$a['proyectos'] ?></td>
      <td class="der num" data-etiqueta="De ley"><?= (int)$a['ley'] ?></td>
      <td class="der num" data-etiqueta="Reconocimientos"><?= (int)$a['reconocimientos'] ?></td>
      <?php if ($esSen): ?>
        <td class="der num" data-etiqueta="Firmó con otros"><?= (int)$a['firmados'] ?></td>
      <?php else: ?>
        <td class="der num" data-etiqueta="Con dictamen"><?= (int)$a['con_dictamen'] ?></td>
        <td class="der num" data-etiqueta="Comisiones"><span class="celda-valor"><?= (int)$a['comisiones'] ?><?php if ($a['cargos_comision']): ?><span class="tenue pequeno block"><?= (int)$a['cargos_comision'] ?> con cargo</span><?php endif; ?></span></td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?= nav_paginas($pagina, $paginas) ?>

<div class="aviso" id="metodo">
  <p style="margin:0 0 .5rem"><strong>Qué mide cada columna.</strong></p>
  <ul class="lista-simple">
    <li><strong>Votó</strong>: en cuántas votaciones nominales válidas del período emitió un voto (afirmativo, negativo o abstención), sobre las votaciones en las que figura en el acta. Es el mismo dato del perfil. Una ausencia puede tener muchas causas (licencia, enfermedad, misión oficial): el acta no las informa.</li>
    <li><strong><?= $esSen ? 'Primer firmante' : 'Proyectos' ?></strong>: proyectos presentados desde el 10/12/2025 <?= $esSen ? 'en los que encabeza la lista de firmantes' : 'en los que figura como autor (el archivo de Diputados trae un solo autor por proyecto)' ?>, de cualquier tipo.</li>
    <li><strong>De ley</strong>: de esos, los proyectos de ley. Los demás son resoluciones, declaraciones o comunicaciones.</li>
    <li><strong>Reconocimientos</strong>: de esos, los que expresan beneplácito, homenaje, adhesión o declaran algo «de interés» (regla de palabras del título).</li>
    <?php if ($esSen): ?>
    <li><strong>Firmó con otros</strong>: proyectos del período donde figura como cofirmante y no como primer firmante.</li>
    <li>El Senado no publica dictámenes ni la integración de sus comisiones en formato abierto con identificación de cada senador: esas dos columnas faltan acá.</li>
    <?php else: ?>
    <li><strong>Con dictamen</strong>: de esos proyectos, cuántos ya tienen un dictamen de comisión en el archivo oficial. Sin dictamen no quiere decir rechazado.</li>
    <li><strong>Comisiones</strong>: cuántas comisiones integra hoy, y en cuántas ocupa la presidencia, una vicepresidencia o la secretaría (integración publicada por la Cámara).</li>
    <?php endif; ?>
    <li><strong>Mediana</strong>: el valor del medio cuando se ordena a todos los legisladores de la cámara. Se calcula con los que estuvieron al menos <?= $minM ?> meses en funciones en el período; quien asumió después figura con sus meses en funciones.</li>
    <li>Más proyectos no quiere decir que trabaje más: un proyecto de homenaje y una reforma de un código cuentan igual. Mirá el tipo y el tema de cada proyecto en su perfil.</li>
  </ul>
</div>
<p class="fuente-pie">Fuentes: votaciones nominales de Diputados (ArgentinaDatos, verificadas contra sus totales) y del Senado (senado.gob.ar); proyectos, dictámenes e integración de comisiones de la Cámara de Diputados (datos.hcdn.gob.ar); proyectos de cada senador en senado.gob.ar. Detalle en <a href="/metodologia#proyectos-camara">la metodología</a>.</p>
