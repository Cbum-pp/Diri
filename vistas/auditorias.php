<?php

declare(strict_types=1);

if (!defined('DIRI_ENTRADA')) {
    http_response_code(404);
    exit;
}

$esc = static fn(string $valor): string => htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Auditorías | DIRI</title>
    <link rel="stylesheet" href="publico/estilos.css?v=3">
    <link rel="stylesheet" href="publico/administracion.css?v=6">
</head>
<body class="pagina-panel">
    <header>
        <a class="marca" href="index.php">diri</a>
        <h1>Auditorías</h1>
    </header>
    <main id="contenido" class="estadisticas">
        <nav class="navegacion-pantalla" aria-label="Navegación de pantalla">
            <a href="index.php?pagina=panel" class="boton secundario">Volver a administración</a>
            <a href="index.php?pagina=estadisticas" class="boton secundario">Estadísticas de consulta</a>
        </nav>

        <p>Reportes de seguridad y actividad de cuentas. Fechas y horas de La Paz.</p>
        <form method="get" action="index.php" class="filtro-estadisticas">
            <input type="hidden" name="pagina" value="auditorias">
            <label>Desde <input type="date" name="desde" required value="<?= $esc($datosFiltro['desde']) ?>"></label>
            <label>Hasta <input type="date" name="hasta" required value="<?= $esc($datosFiltro['hasta']) ?>"></label>
            <button type="submit" class="button">Consultar</button>
            <button type="submit" class="button" name="formato" value="csv">Descargar CSV</button>
            <button type="button" class="button" onclick="window.print()">Imprimir reporte</button>
        </form>
        <?php if ($errores !== []): ?><div role="alert"><ul><?php foreach ($errores as $error): ?><li><?= $esc($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <?php if ($seguridad !== []): ?>
        <p class="periodo-reporte">Período del reporte: <strong><?= $esc($datosFiltro['desde']) ?></strong> al <strong><?= $esc($datosFiltro['hasta']) ?></strong>.</p>
        <section class="reporte" aria-labelledby="reporte-registros">
        <h2 id="reporte-registros">Nuevos registros por día</h2>
        <?php $maximo = max(1, ...array_column($seguridad['registros'], 'cantidad')); ?>
        <section class="grafico-panel" aria-labelledby="grafico-registros-titulo">
        <h3 id="grafico-registros-titulo">Registros por día</h3>
        <div class="grafico-barras grafico-barras-dia" role="list" aria-label="Gráfico de registros de usuarios por día">
        <?php foreach ($seguridad['registros'] as $fila): $cantidad = (int) $fila['cantidad']; $altura = (int) round($cantidad * 100 / $maximo); ?>
            <div class="grafico-barra-grupo" role="listitem" aria-label="<?= $esc($fila['etiqueta']) ?>: <?= $cantidad ?> registros" title="<?= $esc($fila['etiqueta']) ?>: <?= $cantidad ?> registros"><span class="grafico-barra-valor"><?= $cantidad ?></span><span class="grafico-barra-fondo"><span class="grafico-barra" style="height: <?= $altura ?>%"></span></span><span class="grafico-barra-etiqueta"><?= $esc(substr($fila['etiqueta'], 8, 2) . '/' . substr($fila['etiqueta'], 5, 2)) ?></span></div>
        <?php endforeach; ?>
        </div></section>
        <div class="estadisticas-tabla"><table><thead><tr><th scope="col">Fecha</th><th scope="col">Usuarios registrados</th></tr></thead><tbody>
        <?php foreach ($seguridad['registros'] as $fila): if ((int) $fila['cantidad'] === 0) { continue; } ?><tr><th scope="row"><?= $esc($fila['etiqueta']) ?></th><td><?= (int) $fila['cantidad'] ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        </section>

        <section class="reporte" aria-labelledby="reporte-accesos">
        <h2 id="reporte-accesos">Intentos de inicio de sesión</h2>
        <?php if ($seguridad['accesos'] === []): ?><p>No se registraron intentos en este período.</p><?php else: ?>
        <?php $maximoAccesos = max(1, ...array_column($seguridad['accesos'], 'cantidad')); ?>
        <section class="grafico-panel" aria-labelledby="grafico-accesos-titulo">
        <h3 id="grafico-accesos-titulo">Intentos por resultado</h3>
        <div class="grafico-barras grafico-barras-resultados" role="list" aria-label="Gráfico de intentos de inicio de sesión por resultado">
        <?php foreach ($seguridad['accesos'] as $fila): $cantidad = (int) $fila['cantidad']; $altura = (int) round($cantidad * 100 / $maximoAccesos); ?>
            <div class="grafico-barra-grupo" role="listitem" aria-label="<?= $esc($fila['etiqueta']) ?>: <?= $cantidad ?> intentos" title="<?= $esc($fila['etiqueta']) ?>: <?= $cantidad ?> intentos"><span class="grafico-barra-valor"><?= $cantidad ?></span><span class="grafico-barra-fondo"><span class="grafico-barra" style="height: <?= $altura ?>%"></span></span><span class="grafico-barra-etiqueta"><?= $esc($fila['etiqueta']) ?></span></div>
        <?php endforeach; ?>
        </div></section>
        <div class="estadisticas-tabla"><table><caption>Intentos por día</caption><thead><tr><th scope="col">Fecha</th><th scope="col">Exitosos</th><th scope="col">Fallidos</th><th scope="col">Bloqueados</th></tr></thead><tbody>
        <?php foreach ($seguridad['actividad'] as $fila): ?><tr><td><?= $esc($fila['etiqueta']) ?></td><td><?= (int) $fila['exitosos'] ?></td><td><?= (int) $fila['fallidos'] ?></td><td><?= (int) $fila['bloqueados'] ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <h3>Últimos 20 intentos del período</h3>
        <div class="estadisticas-tabla"><table><thead><tr><th scope="col">Fecha y hora</th><th scope="col">Resultado</th><th scope="col">Usuario autenticado</th></tr></thead><tbody>
        <?php foreach ($seguridad['recientes'] as $fila): ?><tr><td><?= $esc($fila['fecha']) ?></td><td><?= $esc($fila['resultado']) ?></td><td><?= $esc($fila['nombre']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
        </section>
        <?php endif; ?>

        <h2>Cambios registrados en el sistema</h2>
        <p>Se muestran los cambios más recientes registrados en el sistema. Total: <?= (int) $datos['total'] ?>.</p>
        <?php if ($datos['registros'] === []): ?>
            <p>Todavía no hay cambios registrados.</p>
        <?php else: ?>
            <div class="estadisticas-tabla">
                <table class="tabla-auditoria">
                    <thead>
                        <tr>
                            <th scope="col">Fecha y hora</th>
                            <th scope="col">Responsable</th>
                            <th scope="col">Acción</th>
                            <th scope="col">Tabla</th>
                            <th scope="col">Registro</th>
                            <th scope="col">Cambios</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($datos['registros'] as $registro): ?>
                            <tr>
                                <td><?= $esc($registro['fecha'] ?? 'Fecha no disponible') ?></td>
                                <td><?= $esc($registro['responsable']) ?></td>
                                <td><?= $esc($registro['accion']) ?></td>
                                <td><?= $esc($registro['tabla']) ?></td>
                                <td><?= $esc($registro['registro_id']) ?></td>
                                <td>
                                    <?php if ($registro['valores_anteriores'] !== 'Sin datos'): ?>
                                        <details>
                                            <summary>Ver valores anteriores</summary>
                                            <pre><?= $esc($registro['valores_anteriores']) ?></pre>
                                        </details>
                                    <?php endif; ?>
                                    <?php if ($registro['valores_nuevos'] !== 'Sin datos'): ?>
                                        <details>
                                            <summary>Ver valores nuevos</summary>
                                            <pre><?= $esc($registro['valores_nuevos']) ?></pre>
                                        </details>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($datos['paginas'] > 1): ?>
                <nav class="navegacion-pantalla" aria-label="Páginas de auditoría">
                    <?php if ($datos['pagina'] > 1): ?>
                        <a class="boton secundario" href="index.php?pagina=auditorias&amp;numero=<?= $datos['pagina'] - 1 ?>&amp;desde=<?= $esc($datosFiltro['desde']) ?>&amp;hasta=<?= $esc($datosFiltro['hasta']) ?>">Más recientes</a>
                    <?php endif; ?>
                    <span>Página <?= (int) $datos['pagina'] ?> de <?= (int) $datos['paginas'] ?></span>
                    <?php if ($datos['pagina'] < $datos['paginas']): ?>
                        <a class="boton secundario" href="index.php?pagina=auditorias&amp;numero=<?= $datos['pagina'] + 1 ?>&amp;desde=<?= $esc($datosFiltro['desde']) ?>&amp;hasta=<?= $esc($datosFiltro['hasta']) ?>">Más antiguos</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
