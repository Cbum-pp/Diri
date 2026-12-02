<?php

declare(strict_types=1);

if (!defined('DIRI_ENTRADA')) {
    http_response_code(404);
    exit;
}
$esc = static fn(string $valor): string => htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
$grupos = ['usuarios' => 'Usuarios', 'tramites' => 'Trámites', 'establecimientos' => 'Establecimientos'];
$meses = ['01' => 'ene', '02' => 'feb', '03' => 'mar', '04' => 'abr', '05' => 'may', '06' => 'jun', '07' => 'jul', '08' => 'ago', '09' => 'sep', '10' => 'oct', '11' => 'nov', '12' => 'dic'];
$etiquetaPeriodo = static function (string $etiqueta, string $agrupar) use ($meses): string {
    if ($agrupar === 'mes') {
        return ($meses[substr($etiqueta, 5, 2)] ?? '') . ' ' . substr($etiqueta, 0, 4);
    }
    if ($agrupar === 'hora') {
        return substr($etiqueta, 0, 2) . ' h';
    }
    return substr($etiqueta, 8, 2) . '/' . substr($etiqueta, 5, 2);
};
$nombreAgrupacion = ['mes' => 'mes', 'dia' => 'día', 'hora' => 'hora'];
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Estadísticas | DIRI</title><link rel="stylesheet" href="publico/estilos.css?v=3"><link rel="stylesheet" href="publico/administracion.css?v=5"></head><body class="pagina-panel"><header><a class="marca" href="index.php">diri</a><h1>Estadísticas de consulta</h1></header><main id="contenido" class="estadisticas">
<nav class="navegacion-pantalla"><a href="index.php?pagina=panel" class="boton secundario">Volver a administración</a><a href="index.php?pagina=auditorias" class="boton secundario">Reportes de seguridad en Auditorías</a></nav>

<p>Información obtenida de la base de datos. Fechas y horas de La Paz.</p>
<form method="get" action="index.php" class="filtro-estadisticas">
<input type="hidden" name="pagina" value="estadisticas">
<label>Desde <input type="date" name="desde" required value="<?= $esc($datos['desde']) ?>"></label>
<label>Hasta <input type="date" name="hasta" required value="<?= $esc($datos['hasta']) ?>"></label>
<label>Ver picos por
<select name="agrupar">
<?php foreach (['mes' => 'Mes', 'dia' => 'Día', 'hora' => 'Hora del día'] as $valor => $texto): ?>
<option value="<?= $valor ?>"<?= $datos['agrupar'] === $valor ? ' selected' : '' ?>><?= $texto ?></option>
<?php endforeach; ?>
</select></label>
<button type="submit" class="button">Consultar</button>
<button type="submit" class="button" name="formato" value="csv">Descargar CSV</button>
<button type="button" class="button" onclick="window.print()">Imprimir reporte</button>
</form>
<?php if ($errores !== []): ?><div role="alert"><ul><?php foreach ($errores as $error): ?><li><?= $esc($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<h2>Estado actual del sistema</h2>
<p>Estos totales muestran el catálogo y las cuentas actuales, independientemente del período seleccionado.</p>
<div class="estadisticas-totales">
<?php foreach ($grupos as $clave => $titulo): ?>
<section class="estadistica-tarjeta"><h3><?= $esc($titulo) ?></h3>
<strong class="estadistica-numero"><?= array_sum(array_column($estado[$clave], 'cantidad')) ?></strong>
<ul><?php foreach ($estado[$clave] as $fila): ?><li><?= $esc($fila['etiqueta']) ?>: <?= (int) $fila['cantidad'] ?></li><?php endforeach; ?></ul>
</section>
<?php endforeach; ?>
</div>

<?php if ($reportes !== []): ?>
<p class="periodo-reporte">Período del reporte: <strong><?= $esc($datos['desde']) ?></strong> al <strong><?= $esc($datos['hasta']) ?></strong>.</p>

<section class="reporte" aria-labelledby="reporte-consultados">
<h2 id="reporte-consultados">Trámites más consultados</h2>
<p>Veces que las personas abrieron la preparación de un recorrido para cada trámite. Total de consultas del período: <strong><?= (int) $reportes['totalConsultas'] ?></strong>.</p>
<?php if ($reportes['totalConsultas'] === 0): ?>
<p>No se registraron consultas de trámites en este período.</p>
<?php else: ?>
<?php $maximoConsultas = max(1, ...array_column($reportes['masConsultados'], 'cantidad')); ?>
<section class="grafico-panel" aria-labelledby="grafico-consultados-titulo">
<h3 id="grafico-consultados-titulo">Top 10 de trámites por consultas</h3>
<div class="grafico-horizontal" role="list" aria-label="Gráfico de trámites más consultados">
<?php foreach ($reportes['masConsultados'] as $fila): $ancho = (int) round($fila['cantidad'] * 100 / $maximoConsultas); ?>
<div class="grafico-fila" role="listitem" title="<?= $esc($fila['nombre']) ?>: <?= $fila['cantidad'] ?> consultas">
<span class="grafico-fila-nombre"><?= $esc($fila['nombre']) ?></span>
<span class="grafico-fila-pista"><span class="grafico-fila-barra" style="width: <?= $ancho ?>%"></span></span>
<span class="grafico-fila-valor"><?= $fila['cantidad'] ?></span>
</div>
<?php endforeach; ?>
</div></section>
<div class="estadisticas-tabla"><table><thead><tr><th scope="col">#</th><th scope="col">Trámite</th><th scope="col">Consultas</th><th scope="col">Porcentaje</th><th scope="col">Usuarios identificados</th><th scope="col">Última consulta</th></tr></thead><tbody>
<?php foreach ($reportes['masConsultados'] as $posicion => $fila): ?><tr><td><?= $posicion + 1 ?></td><th scope="row"><?= $esc($fila['nombre']) ?></th><td><?= $fila['cantidad'] ?></td><td><?= number_format($fila['porcentaje'], 1, ',', '') ?>%</td><td><?= $fila['usuarios'] ?></td><td><?= $esc($fila['ultima']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</section>

<section class="reporte" aria-labelledby="reporte-sin-resultados">
<h2 id="reporte-sin-resultados">Búsquedas sin resultados</h2>
<p>Búsquedas que no encontraron ningún trámite: <strong><?= (int) $reportes['totalSinResultado'] ?></strong> de <strong><?= (int) $reportes['totalBusquedas'] ?></strong><?= $reportes['totalBusquedas'] > 0 ? ' (' . number_format($reportes['totalSinResultado'] * 100 / $reportes['totalBusquedas'], 1, ',', '') . '%)' : '' ?>.</p>
<?php if ($reportes['sinResultado'] === []): ?>
<p>No hay búsquedas sin resultados en este período.</p>
<?php else: ?>
<?php $maximoBusquedas = max(1, ...array_column($reportes['sinResultado'], 'busquedas')); ?>
<section class="grafico-panel" aria-labelledby="grafico-sin-resultados-titulo">
<h3 id="grafico-sin-resultados-titulo">Búsquedas sin resultados más frecuentes</h3>
<div class="grafico-horizontal grafico-horizontal-alerta" role="list" aria-label="Gráfico de búsquedas sin resultados">
<?php foreach ($reportes['sinResultado'] as $fila): $ancho = (int) round($fila['busquedas'] * 100 / $maximoBusquedas); ?>
<div class="grafico-fila" role="listitem" title="<?= $esc($fila['termino']) ?>: <?= $fila['busquedas'] ?> búsquedas">
<span class="grafico-fila-nombre"><?= $esc($fila['termino']) ?></span>
<span class="grafico-fila-pista"><span class="grafico-fila-barra" style="width: <?= $ancho ?>%"></span></span>
<span class="grafico-fila-valor"><?= $fila['busquedas'] ?></span>
</div>
<?php endforeach; ?>
</div></section>
<div class="guia-recomendacion">
<h3>Guía de recomendación</h3>
<p>Cada fila indica qué hacer con la búsqueda: <strong>Nuevo trámite</strong> cuando el catálogo no tiene nada relacionado, o <strong>Mejorar búsqueda</strong> cuando ya existe un trámite parecido que las personas no logran encontrar. La prioridad se calcula según las veces que se buscó.</p>
</div>
<div class="estadisticas-tabla"><table><thead><tr><th scope="col">Búsqueda</th><th scope="col">Veces</th><th scope="col">Usuarios identificados</th><th scope="col">Última vez</th><th scope="col">Prioridad</th><th scope="col">Acción sugerida</th><th scope="col">Recomendación</th></tr></thead><tbody>
<?php foreach ($reportes['sinResultado'] as $fila): ?><tr><th scope="row"><?= $esc($fila['termino']) ?></th><td><?= $fila['busquedas'] ?></td><td><?= $fila['usuarios'] ?></td><td><?= $esc($fila['ultima']) ?></td><td><span class="prioridad prioridad-<?= $esc(strtolower($fila['prioridad'])) ?>"><?= $esc($fila['prioridad']) ?></span></td><td><?= $esc($fila['tipo']) ?></td><td><?= $esc($fila['recomendacion']) ?><?php if ($fila['tipo'] === 'Nuevo trámite'): ?> <a class="enlace-crear" href="index.php?pagina=nuevo_tramite&amp;nombre=<?= $esc(rawurlencode($fila['termino'])) ?>">Crear este trámite →</a><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</section>

<section class="reporte" aria-labelledby="reporte-picos">
<h2 id="reporte-picos">Picos de consulta por <?= $nombreAgrupacion[$datos['agrupar']] ?></h2>
<p>Flujo de actividad: consultas de trámites más búsquedas realizadas. Cambia entre mes, día y hora con el filtro superior.</p>
<?php
$totalPicos = array_sum(array_column($reportes['picos'], 'total'));
$maximoPicos = max(1, ...array_column($reportes['picos'], 'total'));
$picoFila = null;
foreach ($reportes['picos'] as $fila) {
    if ($picoFila === null || $fila['total'] > $picoFila['total']) {
        $picoFila = $fila;
    }
}
?>
<?php if ($totalPicos === 0): ?>
<p>No se registró actividad en este período.</p>
<?php else: ?>
<p>Mayor flujo: <strong><?= $esc($etiquetaPeriodo($picoFila['etiqueta'], $datos['agrupar'])) ?><?= $datos['agrupar'] === 'dia' ? ' (' . $esc(substr($picoFila['etiqueta'], 0, 4)) . ')' : '' ?></strong> con <strong><?= $picoFila['total'] ?></strong> eventos. Total del período: <strong><?= $totalPicos ?></strong>.</p>
<section class="grafico-panel" aria-labelledby="grafico-picos-titulo">
<h3 id="grafico-picos-titulo">Actividad por <?= $nombreAgrupacion[$datos['agrupar']] ?></h3>
<div class="grafico-barras grafico-barras-<?= $esc($datos['agrupar']) ?>" role="list" aria-label="Gráfico de picos de consulta por <?= $nombreAgrupacion[$datos['agrupar']] ?>">
<?php foreach ($reportes['picos'] as $fila): $altura = (int) round($fila['total'] * 100 / $maximoPicos); $esPico = $fila['total'] === $picoFila['total']; $texto = $etiquetaPeriodo($fila['etiqueta'], $datos['agrupar']); ?>
<div class="grafico-barra-grupo" role="listitem" aria-label="<?= $esc($texto) ?>: <?= $fila['total'] ?> eventos" title="<?= $esc($fila['etiqueta']) ?>: <?= $fila['consultas'] ?> consultas y <?= $fila['busquedas'] ?> búsquedas"><span class="grafico-barra-valor"><?= $fila['total'] ?></span><span class="grafico-barra-fondo"><span class="grafico-barra<?= $esPico ? ' grafico-barra-pico' : '' ?>" style="height: <?= $altura ?>%"></span></span><span class="grafico-barra-etiqueta"><?= $esc($texto) ?></span></div>
<?php endforeach; ?>
</div></section>
<div class="estadisticas-tabla"><table><thead><tr><th scope="col"><?= $datos['agrupar'] === 'hora' ? 'Hora' : ($datos['agrupar'] === 'mes' ? 'Mes' : 'Fecha') ?></th><th scope="col">Consultas de trámite</th><th scope="col">Búsquedas</th><th scope="col">Total</th><th scope="col">Gráfico</th></tr></thead><tbody>
<?php foreach ($reportes['picos'] as $fila): ?><tr><th scope="row"><?= $esc($datos['agrupar'] === 'mes' ? $etiquetaPeriodo($fila['etiqueta'], 'mes') : $fila['etiqueta']) ?></th><td><?= $fila['consultas'] ?></td><td><?= $fila['busquedas'] ?></td><td><?= $fila['total'] ?></td><td><meter min="0" max="<?= $maximoPicos ?>" value="<?= $fila['total'] ?>" aria-label="Actividad de <?= $esc($fila['etiqueta']) ?>"><?= $fila['total'] ?></meter></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</section>
<?php endif; ?>
</main></body></html>
