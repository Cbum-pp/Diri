<?php

declare(strict_types=1);

if (!defined('DIRI_ENTRADA')) {
    http_response_code(404);
    exit;
}

$titulo = $id === null ? 'Crear trámite' : 'Editar trámite';
$esc = static fn(string $valor): string => htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $esc($titulo) ?> | DIRI</title>
    <link rel="stylesheet" href="publico/estilos.css?v=3">
    <link rel="stylesheet" href="publico/formularios.css?v=5">
</head>
<body class="pagina-formulario vista-formulario-tramite">
    <a class="saltar-contenido" href="#contenido">Saltar al contenido</a>
    <header>
        <a href="index.php" class="marca" aria-label="DIRI, inicio">diri</a>
        <h1><?= $esc($titulo) ?></h1>
        <a href="index.php?pagina=tramites">Volver a trámites</a>
    </header>

    <main id="contenido">
        <nav class="navegacion-pantalla" aria-label="Navegación de pantalla">
            <a class="boton secundario" href="index.php?pagina=tramites"><span aria-hidden="true">←</span> Volver a trámites</a>
            <a class="boton secundario" href="index.php">Inicio</a>
        </nav>
        <?php if ($errores !== []): ?>
            <ul role="alert">
                <?php foreach ($errores as $error): ?>
                    <li><?= $esc($error) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <div class="editor-tramite">
        <form action="index.php?pagina=guardar_tramite" method="post" novalidate data-formulario-tramite data-id="<?= $id === null ? '' : (int) $id ?>">
            <input type="hidden" name="csrf" value="<?= $esc($_SESSION['csrf']) ?>">
            <input type="hidden" name="requisitos_presentes" value="1">
            <?php if ($id !== null): ?>
                <input type="hidden" name="id" value="<?= (int) $id ?>">
            <?php endif; ?>

            <p>
                <label for="nombre">Nombre del trámite</label><br>
                <input type="text" id="nombre" name="nombre" required maxlength="200" aria-describedby="ayuda-nombre contador-nombre" value="<?= $esc($datos['nombre']) ?>">
                <small id="ayuda-nombre" class="ayuda-campo">Usa el nombre oficial, empezando por la acción. Ejemplo: «Renovación de cédula de identidad».</small>
                <small id="contador-nombre" class="contador-campo" aria-live="off">0/200</small>
                <small class="mensaje-campo" id="error-nombre" role="alert" hidden></small>
                <span class="aviso-similares" id="similares" role="status" hidden></span>
            </p>

            <p>
                <label for="descripcion">Descripción</label><br>
                <textarea id="descripcion" name="descripcion" required maxlength="5000" rows="6" cols="50" aria-describedby="ayuda-descripcion contador-descripcion"><?= $esc($datos['descripcion']) ?></textarea>
                <small id="ayuda-descripcion" class="ayuda-campo">Explica para quién es el trámite, qué se obtiene y las condiciones importantes. La persona la verá en la tarjeta del trámite (mínimo 20 caracteres).</small>
                <small id="contador-descripcion" class="contador-campo" aria-live="off">0/5000</small>
                <small class="mensaje-campo" id="error-descripcion" role="alert" hidden></small>
            </p>

            <p>
                <label for="fuente_url">Enlace de la fuente consultada (opcional)</label><br>
                <input type="url" id="fuente_url" name="fuente_url" maxlength="2048" placeholder="https://" aria-describedby="ayuda-fuente" value="<?= $esc($datos['fuente_url']) ?>">
                <small id="ayuda-fuente" class="ayuda-campo">Pega la página oficial donde confirmaste los datos. Debe empezar con http:// o https://.</small>
                <small class="mensaje-campo" id="error-fuente_url" role="alert" hidden></small>
            </p>

            <p>
                <label for="fecha_verificacion">Fecha de consulta y verificación (opcional)</label><br>
                <input type="date" id="fecha_verificacion" name="fecha_verificacion" max="<?= date('Y-m-d') ?>" aria-describedby="ayuda-fecha" value="<?= $esc($datos['fecha_verificacion']) ?>">
                <small id="ayuda-fecha" class="ayuda-campo">Día en que revisaste la fuente. No puede ser una fecha futura y requiere el enlace de la fuente.</small>
                <small class="mensaje-campo" id="error-fecha_verificacion" role="alert" hidden></small>
            </p>

            <p>
                <label for="estado">Estado</label><br>
                <select id="estado" name="estado" required aria-describedby="ayuda-estado">
                    <option value="activo" <?= $datos['estado'] === 'activo' ? 'selected' : '' ?>>Activo</option>
                    <option value="inactivo" <?= $datos['estado'] === 'inactivo' ? 'selected' : '' ?>>Inactivo</option>
                </select>
                <small id="ayuda-estado" class="ayuda-campo">Solo los trámites activos aparecen para los ciudadanos.</small>
            </p>

            <fieldset class="documentos-tramite">
                <legend>Documentos del trámite</legend>
                <p>Marca los documentos que pide el trámite. Registra su vigencia únicamente cuando esté confirmada por la fuente.</p>
                <div class="documentos-herramientas">
                    <label for="buscar-documento">Buscar documento</label>
                    <input type="search" id="buscar-documento" placeholder="Escribe parte del nombre" autocomplete="off">
                    <a class="boton secundario" href="index.php?pagina=nuevo_documento" target="_blank" rel="noopener">Crear documento nuevo ↗</a>
                    <button type="button" class="boton secundario" id="actualizar-documentos">Actualizar lista</button>
                </div>
                <small class="ayuda-campo" id="resumen-documentos" role="status">0 documentos seleccionados.</small>
                <small class="ayuda-campo" id="sin-documentos" role="status" hidden>Ningún documento coincide con la búsqueda.</small>
                <ul class="lista-documentos" id="lista-documentos">
                <?php foreach ($documentos as $documento): ?>
                    <?php
                    $documentoId = (int) $documento['id'];
                    $requisito = $requisitos[$documentoId] ?? null;
                    ?>
                    <li class="documento-item" data-id="<?= $documentoId ?>" data-nombre="<?= $esc($documento['nombre']) ?>">
                        <label class="documento-seleccion">
                            <input type="checkbox" data-seleccion name="requisitos[<?= $documentoId ?>][seleccionado]" value="1" <?= $requisito !== null ? 'checked' : '' ?>>
                            <span><?= $esc($documento['nombre']) ?><?= $documento['estado'] === 'activo' ? '' : ' (' . $esc($documento['estado']) . ')' ?></span>
                        </label>
                        <div class="documento-detalle" data-detalle>
                            <p><label>
                                <input type="checkbox" name="requisitos[<?= $documentoId ?>][obligatorio]" value="1" <?= $requisito === null || (int) $requisito['obligatorio'] === 1 ? 'checked' : '' ?>>
                                Obligatorio
                            </label></p>
                            <p>
                                <label for="vigencia-<?= $documentoId ?>">Vigencia en días (opcional)</label>
                                <input type="number" id="vigencia-<?= $documentoId ?>" name="requisitos[<?= $documentoId ?>][vigencia_dias]" min="1" max="65535" step="1" value="<?= $esc((string) ($requisito['vigencia_dias'] ?? '')) ?>">
                                <small class="mensaje-campo" id="error-vigencia-<?= $documentoId ?>" role="alert" hidden></small>
                            </p>
                            <p>
                                <label for="observaciones-<?= $documentoId ?>">Observaciones (opcional)</label><br>
                                <textarea id="observaciones-<?= $documentoId ?>" name="requisitos[<?= $documentoId ?>][observaciones]" maxlength="5000" rows="2" cols="50"><?= $esc($requisito['observaciones'] ?? '') ?></textarea>
                            </p>
                        </div>
                    </li>
                <?php endforeach; ?>
                </ul>
            </fieldset>

            <button type="submit">Guardar trámite <span aria-hidden="true">→</span></button>
        </form>

        <aside class="vista-previa" aria-labelledby="vista-previa-titulo">
            <h2 id="vista-previa-titulo">Vista previa</h2>
            <p class="vista-previa-nota">Así verá la persona la tarjeta del trámite.</p>
            <article class="tramite-tarjeta">
                <span class="numero-catalogo">TRÁMITE <span id="vista-estado">ACTIVO</span></span>
                <h3 id="vista-nombre">Nombre del trámite</h3>
                <p id="vista-descripcion">La descripción aparecerá aquí.</p>
                <div class="vista-previa-documentos">
                    <strong>Documentos</strong>
                    <ul id="vista-documentos"><li>Aún no hay documentos seleccionados.</li></ul>
                </div>
                <p class="vista-previa-fuente" id="vista-fuente">Fuente pendiente de registrar.</p>
                <p class="vista-previa-verificacion" id="vista-verificacion">Fecha de verificación pendiente.</p>
                <span class="boton" aria-hidden="true">Preparar mi recorrido →</span>
            </article>
        </aside>
        </div>
    </main>
    <footer class="pie-pagina"><span><strong>DIRI</strong> · Tu guía de trámites en La Paz.</span><a href="index.php?pagina=tramites">Explorar trámites</a></footer>
    <script src="publico/formulario_tramite.js?v=1"></script>
</body>
</html>
