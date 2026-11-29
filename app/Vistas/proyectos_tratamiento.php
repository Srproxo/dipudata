<?php
use App\Datos;
/** @var array $tr @var array $pc */
$m = $pc['_meta'] ?? [];
$rev = $tr['revision'] ?? [];
$ods = $tr['ordenes_del_dia'] ?? [];
$legs = [];
foreach (Datos::legisladores('Diputados') as $l) { $legs[$l['slug']] = $l; }
$ep = $m['estado_parlamentario_ley'] ?? [];
[$odsPag, $pagina, $paginas] = paginar($ods, 30);
?>
<nav class="migas" aria-label="Ubicación"><a href="/proyectos">Proyectos</a> / En tratamiento</nav>
<p class="antetitulo">Proyectos · desde el 10 de diciembre de 2025</p>
<h1 class="titulo">Proyectos en tratamiento.</h1>
<p class="bajada">Qué proyectos avanzan: los que llegaron a Diputados desde el Senado, los que tienen dictamen de comisión y pueden ir al recinto, y cuántos proyectos de ley siguen vigentes.</p>

<?= proyectos_subnav('/proyectos/en-tratamiento') ?>

<dl class="ficha" style="max-width:40rem;margin-top:1.5rem">
  <div><dt>Llegaron a Diputados desde el Senado</dt><dd class="num"><a href="#revision"><?= num_es(count($rev)) ?></a></dd></div>
  <div><dt>Órdenes del día (dictámenes de comisión) de Diputados</dt><dd class="num"><a href="#dictamenes"><?= num_es(count($ods)) ?></a></dd></div>
  <div><dt>De esas, con una votación nominal posterior</dt><dd class="num"><?= num_es($m['ordenes_del_dia_votadas'] ?? 0) ?></dd></div>
  <div><dt>Proyectos de ley de Diputados con estado parlamentario</dt><dd class="num"><a href="#vigentes"><?= num_es(($ep['2025'] ?? 0) + ($ep['2026'] ?? 0)) ?></a></dd></div>
</dl>

<h2 class="seccion-titulo" id="revision" style="margin-top:2.5rem">Llegaron a Diputados desde el Senado</h2>
<p class="bajada" style="margin-top:0">Expedientes con cámara de origen Senado que entraron a Diputados en el período (<?= num_es(count(array_filter($rev, static fn($r) => $r[2] === 'Ley'))) ?> de ellos son proyectos de ley). Un proyecto de ley pasa a la otra cámara cuando la de origen lo aprueba: Diputados, como cámara revisora, puede aprobarlo, modificarlo o rechazarlo. También figuran mensajes y comunicaciones que el Senado remite.</p>
<?php if (!$rev): ?><p class="vacio-txt">No hay proyectos venidos del Senado en el período.</p><?php else: ?>
<div class="tabla-caja"><table class="tabla tabla-docs">
  <thead><tr><th scope="col">Entró</th><th scope="col">Expediente</th><th scope="col">Proyecto</th><th scope="col">Comisión</th></tr></thead>
  <tbody>
  <?php foreach ($rev as [$id, $f, $tipo, $expD, $expS, $tit, $aut, $com]): ?>
    <tr>
      <td class="num nowrap" data-etiqueta="Entró"><?= e(date('d/m/Y', strtotime($f))) ?></td>
      <td class="num nowrap" data-etiqueta="Expediente"><?= e($expD) ?><?= $expS ? '<span class="tenue pequeno block">Senado ' . e($expS) . '</span>' : '' ?></td>
      <td><?= e(oracion($tit)) ?><span class="tenue pequeno block"><?= e(etiqueta_tipo($tipo)) ?><?= $aut ? ' · origen: ' . e($aut) : '' ?></span></td>
      <td data-etiqueta="Comisión"><?= e($com ?: '—') ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<h2 class="seccion-titulo" id="dictamenes" style="margin-top:2.5rem">Dictámenes de comisión de Diputados</h2>
<p class="bajada" style="margin-top:0">Cada orden del día es un dictamen de comisión listo para tratarse en el recinto. Puede reunir varios proyectos del mismo tema. Si una votación nominal posterior trae su número en el título, se enlaza.</p>
<div class="tabla-caja"><table class="tabla tabla-docs">
  <thead><tr><th scope="col">Orden del día</th><th scope="col">Comisión</th><th scope="col">Proyectos que reúne</th><th scope="col">En el recinto</th></tr></thead>
  <tbody>
  <?php foreach ($odsPag as [$num, $f, $cab, $giros, $proys, $vid]): ?>
    <tr>
      <td class="num nowrap" data-etiqueta="Orden del día">N.º <?= (int)$num ?><span class="tenue pequeno block"><?= e(date('d/m/Y', strtotime($f))) ?></span></td>
      <td data-etiqueta="Comisión"><?= e($cab ?: '—') ?><?php $otras = array_values(array_diff($giros, [$cab])); if ($otras): ?><span class="tenue pequeno block">y <?= e(implode(', ', array_slice($otras, 0, 3))) ?><?= count($otras) > 3 ? '…' : '' ?></span><?php endif; ?></td>
      <td><ul class="lista-simple pequeno" style="margin:0">
        <?php foreach (array_slice($proys, 0, 3) as [$pid, $exp, $tp, $tit, $aut, $slug]): ?>
          <li><?= e($exp) ?> (<?= e(mb_strtolower(etiqueta_tipo($tp))) ?>): <?= e(mb_substr(oracion($tit), 0, 140)) ?><?= mb_strlen($tit) > 140 ? '…' : '' ?> <span class="tenue">· <?= $slug && isset($legs[$slug]) ? '<a href="' . e(Datos::urlLegislador($legs[$slug])) . '">' . e($legs[$slug]['nombre']) . '</a>' : e($aut) ?></span></li>
        <?php endforeach; ?>
        <?php if (count($proys) > 3): ?><li class="tenue">y <?= count($proys) - 3 ?> proyectos más</li><?php endif; ?>
      </ul></td>
      <td data-etiqueta="En el recinto"><?= $vid ? '<a href="/votaciones/' . e($vid) . '">Ver votación</a>' : '<span class="tenue">Sin votación nominal registrada</span>' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?= nav_paginas($pagina, $paginas) ?>

<h2 class="seccion-titulo" id="vigentes" style="margin-top:2.5rem">Proyectos de ley con estado parlamentario</h2>
<p style="max-width:62ch">La <a href="https://www.argentina.gob.ar/normativa/nacional/ley-13640-231988/actualizacion" rel="noopener">Ley 13.640</a> (artículo 1) dice que un proyecto de ley que no obtiene sanción en una de las cámaras durante el año parlamentario en que entró o en el siguiente caduca. Por eso, hoy pueden tratarse los proyectos de ley que entraron a Diputados en el año parlamentario 2025 o en el 2026:</p>
<dl class="ficha" style="max-width:36rem">
  <div><dt>Entraron en el año parlamentario 2025 (período 143)</dt><dd class="num"><?= num_es($ep['2025'] ?? 0) ?></dd></div>
  <div><dt>Entraron en el año parlamentario 2026 (período 144)</dt><dd class="num"><?= num_es($ep['2026'] ?? 0) ?></dd></div>
</dl>
<p class="tenue pequeno" style="max-width:62ch">Son proyectos de ley presentados en Diputados según el número de período del trámite parlamentario. El archivo oficial de «resultado de proyectos» termina en 2019, así que no podemos restar los que ya se sancionaron. Si un proyecto obtuvo sanción en una cámara, su plazo se extiende un año más. <a href="/proyectos/lista?tipo=Ley">Ver los proyectos de ley del período</a>.</p>

<div class="aviso">
  <p style="margin:0 0 .5rem"><strong>Qué no dice esta página.</strong></p>
  <ul class="lista-simple">
    <li>Que un proyecto no tenga dictamen no quiere decir que se haya rechazado: la mayoría de los proyectos nunca se trata.</li>
    <li>Que un orden del día reúna un proyecto no quiere decir que se haya aprobado ese texto: la comisión puede tenerlo «a la vista» y dictaminar otro.</li>
    <li>Muchas resoluciones y declaraciones se aprueban sin votación nominal: no aparecen como «votadas».</li>
    <li>El Senado no publica dictámenes ni el estado de cada proyecto en formato abierto: por eso esta página es de Diputados.</li>
  </ul>
</div>
<p class="fuente-pie">Fuentes: proyectos parlamentarios, giro a comisiones y dictámenes de la Cámara de Diputados (datos.hcdn.gob.ar); votaciones nominales de Diputados; Ley 13.640 (texto actualizado en argentina.gob.ar).</p>
