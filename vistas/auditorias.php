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
    <link rel="stylesheet" href="publico/administracion.css?v=2">
</head>
<body class="pagina-panel">
    <header>
        <a class="marca" href="index.php">diri</a>
        <h1>Auditorías</h1>
    </header>
    <main id="contenido" class="estadisticas">
        <nav class="navegacion-pantalla" aria-label="Navegación de pantalla">
            <a href="index.php?pagina=panel" class="boton secundario">Volver a administración</a>
        </nav>
        <p>Se muestran los cambios más recientes registrados en el sistema. Total: <?= (int) $datos['total'] ?>.</p>
        <?php if ($datos['registros'] === []): ?>
            <p>Todavía no hay cambios registrados.</p>
        <?php else: ?>
            <div class="estadisticas-tabla">
                <table>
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
                        <a class="boton secundario" href="index.php?pagina=auditorias&amp;numero=<?= $datos['pagina'] - 1 ?>">Más recientes</a>
                    <?php endif; ?>
                    <span>Página <?= (int) $datos['pagina'] ?> de <?= (int) $datos['paginas'] ?></span>
                    <?php if ($datos['pagina'] < $datos['paginas']): ?>
                        <a class="boton secundario" href="index.php?pagina=auditorias&amp;numero=<?= $datos['pagina'] + 1 ?>">Más antiguos</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
