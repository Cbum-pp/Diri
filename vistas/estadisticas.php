<?php

declare(strict_types=1);

if (!defined('DIRI_ENTRADA')) {
    http_response_code(404);
    exit;
}
$esc = static fn(string $valor): string => htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
$grupos = ['usuarios' => 'Usuarios', 'tramites' => 'Trámites', 'establecimientos' => 'Establecimientos'];
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Estadísticas | DIRI</title><link rel="stylesheet" href="publico/estilos.css?v=3"><link rel="stylesheet" href="publico/administracion.css?v=3"></head><body class="pagina-panel"><header><a class="marca" href="index.php">diri</a><h1>Reportes estadísticos</h1></header><main id="contenido" class="estadisticas">
<nav class="navegacion-pantalla"><a href="index.php?pagina=panel" class="boton secundario">Volver a administración</a></nav>

<p>Información obtenida de la base de datos. Fechas y horas de La Paz.</p>
<form method="get" action="index.php" class="filtro-estadisticas">
<input type="hidden" name="pagina" value="estadisticas">
<label>Desde <input type="date" name="desde" required value="<?= $esc($datos['desde']) ?>"></label>
<label>Hasta <input type="date" name="hasta" required value="<?= $esc($datos['hasta']) ?>"></label>
<button type="submit" class="button">Consultar</button>
<button type="submit" class="button" name="formato" value="csv">Descargar CSV</button>
<button type="button" class="button" onclick="window.print()">Imprimir reporte</button>
</form>
<?php if ($errores !== []): ?><div role="alert"><ul><?php foreach ($errores as $error): ?><li><?= $esc($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if ($resumen !== []): ?>
<h2>Estado actual del sistema</h2>
<p>Estos totales muestran el catálogo y las cuentas actuales, independientemente del período seleccionado.</p>
<div class="estadisticas-totales">
<?php foreach ($grupos as $clave => $titulo): ?>
<section class="estadistica-tarjeta"><h3><?= $esc($titulo) ?></h3>
<strong class="estadistica-numero"><?= array_sum(array_column($resumen[$clave], 'cantidad')) ?></strong>
<ul><?php foreach ($resumen[$clave] as $fila): ?><li><?= $esc($fila['etiqueta']) ?>: <?= (int) $fila['cantidad'] ?></li><?php endforeach; ?></ul>
</section>
<?php endforeach; ?>
</div>
<h2>Actividad del período seleccionado</h2>
<h3>Nuevos registros por día</h3>
<?php $maximo = max(1, ...array_column($resumen['registros'], 'cantidad')); ?>
<section class="grafico-panel" aria-labelledby="grafico-registros-titulo">
<h3 id="grafico-registros-titulo">Registros por día</h3>
<div class="grafico-barras" role="list" aria-label="Gráfico de registros de usuarios por día">
<?php foreach ($resumen['registros'] as $fila): $cantidad = (int) $fila['cantidad']; $altura = (int) round($cantidad * 100 / $maximo); ?>
<div class="grafico-barra-grupo" role="listitem" aria-label="<?= $esc($fila['etiqueta']) ?>: <?= $cantidad ?> registros" title="<?= $esc($fila['etiqueta']) ?>: <?= $cantidad ?> registros"><span class="grafico-barra-valor"><?= $cantidad ?></span><span class="grafico-barra-fondo"><span class="grafico-barra" style="height: <?= $altura ?>%"></span></span><span class="grafico-barra-etiqueta"><?= $esc(substr($fila['etiqueta'], 5)) ?></span></div>
<?php endforeach; ?>
</div></section>
<div class="estadisticas-tabla"><table><thead><tr><th scope="col">Fecha</th><th scope="col">Usuarios registrados</th><th scope="col">Gráfico</th></tr></thead><tbody>
<?php foreach ($resumen['registros'] as $fila): ?><tr><th scope="row"><?= $esc($fila['etiqueta']) ?></th><td><?= (int) $fila['cantidad'] ?></td><td><meter min="0" max="<?= $maximo ?>" value="<?= (int) $fila['cantidad'] ?>" aria-label="Registros del <?= $esc($fila['etiqueta']) ?>"><?= (int) $fila['cantidad'] ?></meter></td></tr><?php endforeach; ?>
</tbody></table></div>
<h3>Intentos de inicio de sesión</h3>
<?php if ($resumen['accesos'] === []): ?><p>No se registraron intentos en este período.</p><?php else: ?>
<div class="estadisticas-tabla"><table><thead><tr><th scope="col">Resultado</th><th scope="col">Cantidad</th><th scope="col">Gráfico</th></tr></thead><tbody>
<?php $maximoAccesos = max(1, ...array_column($resumen['accesos'], 'cantidad')); ?>
<section class="grafico-panel" aria-labelledby="grafico-accesos-titulo">
<h3 id="grafico-accesos-titulo">Intentos por resultado</h3>
<div class="grafico-barras grafico-barras-resultados" role="list" aria-label="Gráfico de intentos de inicio de sesión por resultado">
<?php foreach ($resumen['accesos'] as $fila): $cantidad = (int) $fila['cantidad']; $altura = (int) round($cantidad * 100 / $maximoAccesos); ?>
<div class="grafico-barra-grupo" role="listitem" aria-label="<?= $esc($fila['etiqueta']) ?>: <?= $cantidad ?> intentos" title="<?= $esc($fila['etiqueta']) ?>: <?= $cantidad ?> intentos"><span class="grafico-barra-valor"><?= $cantidad ?></span><span class="grafico-barra-fondo"><span class="grafico-barra" style="height: <?= $altura ?>%"></span></span><span class="grafico-barra-etiqueta"><?= $esc($fila['etiqueta']) ?></span></div>
<?php endforeach; ?>
</div></section>
<?php foreach ($resumen['accesos'] as $fila): ?><tr><th scope="row"><?= $esc($fila['etiqueta']) ?></th><td><?= (int) $fila['cantidad'] ?></td><td><meter min="0" max="<?= $maximoAccesos ?>" value="<?= (int) $fila['cantidad'] ?>" aria-label="Intentos <?= $esc($fila['etiqueta']) ?>"><?= (int) $fila['cantidad'] ?></meter></td></tr><?php endforeach; ?>
</tbody></table></div>
<div class="estadisticas-tabla"><table><caption>Intentos por día</caption><thead><tr><th scope="col">Fecha</th><th scope="col">Exitosos</th><th scope="col">Fallidos</th><th scope="col">Bloqueados</th></tr></thead><tbody>
<?php foreach ($resumen['actividad'] as $fila): ?><tr><td><?= $esc($fila['etiqueta']) ?></td><td><?= (int) $fila['exitosos'] ?></td><td><?= (int) $fila['fallidos'] ?></td><td><?= (int) $fila['bloqueados'] ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<h3>Últimos 20 intentos del período</h3>
<div class="estadisticas-tabla"><table><thead><tr><th scope="col">Fecha y hora</th><th scope="col">Resultado</th><th scope="col">Usuario autenticado</th></tr></thead><tbody>
<?php foreach ($resumen['recientes'] as $fila): ?><tr><td><?= $esc($fila['fecha']) ?></td><td><?= $esc($fila['resultado']) ?></td><td><?= $esc($fila['nombre']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<?php endif; ?>
</main></body></html>
