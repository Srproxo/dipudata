<?php
use App\Datos;
/** @var string $c @var list<array> $lista @var array $tipos @var string $tipo @var array $bloques @var string $bloqueSel @var array $ejes @var string $ejeSel @var bool $sinRec @var string $q @var int $total @var int $pagina @var int $paginas */
$esSen = $c === 'S';
$camP = $esSen ? 'Senadores' : 'Diputados';
$legs = [];
foreach (Datos::legisladores($camP) as $l) { $legs[$l['slug']] = $l; }
$hayFiltro = $tipo || $bloqueSel || $ejeSel || $sinRec || $q !== '';
?>
<nav class="migas" aria-label="Ubicación"><a href="/proyectos">Proyectos</a> / Todos los proyectos</nav>
<p class="antetitulo">Proyectos · desde el 10 de diciembre de 2025</p>
<h1 class="titulo">Todos los proyectos presentados.</h1>
<p class="bajada"><?= $esSen ? 'Proyectos de ley, declaración, comunicación y resolución de los senadores en ejercicio, con todos sus firmantes en ejercicio.' : 'Cada proyecto que entró en la Cámara de Diputados, con su autor, su bloque actual, la comisión que lo recibió primero y su dictamen, si lo tiene.' ?></p>

<?= proyectos_subnav('/proyectos/lista') ?>

<form class="filtros" method="get" action="/proyectos/lista" style="margin-top:1.5rem">
  <label>Buscar
    <input type="search" name="q" value="<?= e($q) ?>" maxlength="80" placeholder="Tema, expediente<?= $esSen ? '' : ', autor' ?> o comisión" autocomplete="off">
  </label>
  <label>Cámara
    <select name="camara">
      <option value="D"<?= !$esSen ? ' selected' : '' ?>>Diputados</option>
      <option value="S"<?= $esSen ? ' selected' : '' ?>>Senado</option>
    </select>
  </label>
  <label>Tipo
    <select name="tipo"><option value="">Todos</option>
      <?php foreach ($tipos as $t => $n): ?><option value="<?= e($t) ?>"<?= $tipo === $t ? ' selected' : '' ?>><?= e(etiqueta_tipo($t)) ?> (<?= num_es($n) ?>)</option><?php endforeach; ?>
    </select>
  </label>
  <label>Bloque
    <select name="bloque"><option value="">Todos</option>
      <?php foreach ($bloques as $b => $n): ?><option value="<?= e($b) ?>"<?= $bloqueSel === $b ? ' selected' : '' ?>><?= e($b) ?> (<?= num_es($n) ?>)</option><?php endforeach; ?>
    </select>
  </label>
  <label>Eje temático
    <select name="eje"><option value="">Todos</option>
      <?php foreach ($ejes as $x => $n): ?><option value="<?= e($x) ?>"<?= $ejeSel === $x ? ' selected' : '' ?>><?= e($x) ?> (<?= num_es($n) ?>)</option><?php endforeach; ?>
    </select>
  </label>
  <label class="filtro-check"><input type="checkbox" name="reconocimientos" value="no"<?= $sinRec ? ' checked' : '' ?>> Sin reconocimientos ni homenajes</label>
  <button class="boton" type="submit">Filtrar</button>
  <?php if ($hayFiltro || $esSen): ?><a class="enlace-limpiar" href="/proyectos/lista">Quitar filtros</a><?php endif; ?>
</form>

<p class="conteo" aria-live="polite"><?= num_es($total) ?> <?= $total === 1 ? 'proyecto' : 'proyectos' ?></p>
<?php if (!$lista): ?>
  <p class="vacio-txt">No hay proyectos con esos filtros.</p>
<?php else: ?>
<div class="tabla-caja"><table class="tabla tabla-docs">
  <thead><tr><th scope="col">Fecha</th><th scope="col">Expediente</th><th scope="col">Proyecto</th><th scope="col"><?= $esSen ? 'Firmantes' : 'Autor' ?></th></tr></thead>
  <tbody>
  <?php foreach ($lista as $x): ?>
    <tr>
      <td class="num nowrap" data-etiqueta="Fecha"><?= e(date('d/m/Y', strtotime($x[1]))) ?></td>
      <td class="num nowrap" data-etiqueta="Expediente"><?php if ($esSen): ?><a href="https://www.senado.gob.ar/parlamentario/comisiones/verExp/<?= e($x[0]) ?>" rel="noopener"><?= e($x[3]) ?></a><?php else: ?><?= e($x[3] ?: '—') ?><?php endif; ?></td>
      <td><?= e(oracion($x[4])) ?>
        <span class="tenue pequeno block"><?= e(etiqueta_tipo($x[2])) ?><?= $x[8] ? ' · ' . e($x[8]) : '' ?><?= !empty($x[10]) ? '<span class="etq-rol">Reconocimiento</span>' : '' ?></span>
        <?php if (!$esSen && $x[11] !== ''): [$odN, $odF] = explode('|', $x[11]); ?><span class="pequeno block">Dictamen de comisión: orden del día <?= (int)$odN ?> del <?= e(fecha_es($odF)) ?></span><?php endif; ?>
      </td>
      <td data-etiqueta="<?= $esSen ? 'Firmantes' : 'Autor' ?>">
        <?php if ($esSen): ?>
          <?php $pf = $x[5]; $otros = array_values(array_diff($x[6], [$pf])); ?>
          <?php if ($pf && isset($legs[$pf])): ?><a href="<?= e(Datos::urlLegislador($legs[$pf])) ?>"><?= e($legs[$pf]['nombre']) ?></a><span class="tenue pequeno block">Primer firmante · <?= e($legs[$pf]['bloque']) ?></span><?php else: ?><span class="tenue">Primer firmante: no es un senador en ejercicio o no figura</span><?php endif; ?>
          <?php if ($otros): ?><span class="pequeno block">Con <?= implode(', ', array_map(static fn($s) => isset($legs[$s]) ? '<a href="' . e(Datos::urlLegislador($legs[$s])) . '">' . e($legs[$s]['nombre']) . '</a>' : '', array_slice($otros, 0, 4))) ?><?= count($otros) > 4 ? ' y ' . (count($otros) - 4) . ' más' : '' ?></span><?php endif; ?>
        <?php elseif ($x[6] && isset($legs[$x[6]])): ?>
          <a href="<?= e(Datos::urlLegislador($legs[$x[6]])) ?>"><?= e($legs[$x[6]]['nombre']) ?></a><span class="tenue pequeno block"><?= e($legs[$x[6]]['bloque']) ?></span>
        <?php else: ?>
          <?= e($x[5]) ?><span class="tenue pequeno block"><?= ['ejecutivo' => 'Poder Ejecutivo (mensaje)', 'comision' => 'Comisión o autoridad de la Cámara'][$x[12] ?? ''] ?? 'No es un diputado en ejercicio' ?></span>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?= nav_paginas($pagina, $paginas) ?>
<?php endif; ?>
<p class="aviso">En Diputados el archivo oficial registra <strong>un solo autor por proyecto</strong> y no informa cofirmantes. En el Senado la lista sale de la página de cada senador en ejercicio: un proyecto que encabeza alguien que ya no es senador aparece solo si lo firmó un senador actual. El tema es la comisión del primer giro.</p>
<p class="fuente-pie">Fuentes: proyectos parlamentarios, giro a comisiones y dictámenes de la Cámara de Diputados (datos.hcdn.gob.ar), con datos hasta el <?= e(fecha_es((string)(Datos::proyectosCamara()['_meta']['hasta']['Diputados'] ?? ''))) ?>; proyectos y giros de cada senador en senado.gob.ar, hasta el <?= e(fecha_es((string)(Datos::proyectosCamara()['_meta']['hasta']['Senadores'] ?? ''))) ?>.</p>
