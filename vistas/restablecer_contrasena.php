<?php

declare(strict_types=1);

if (!defined('DIRI_ENTRADA')) {
    http_response_code(404);
    exit;
}
$esc = static fn(string $valor): string => htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="referrer" content="no-referrer"><title>Recuperar cuenta | DIRI</title><link rel="stylesheet" href="publico/estilos.css?v=3"><link rel="stylesheet" href="publico/formularios.css?v=1"></head><body class="pagina-acceso"><header><a class="marca" href="index.php">diri</a><h1>Tu cuenta</h1></header><main id="contenido">
<h2>Elige una nueva contraseña</h2>
<?php if ($errores !== []): ?><div role="alert"><ul><?php foreach ($errores as $error): ?><li><?= $esc($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if ($valido): ?>
<form method="post" action="index.php?pagina=restablecer_contrasena" class="auth-form">
<input type="hidden" name="csrf" value="<?= $esc($_SESSION['csrf']) ?>">
<input type="hidden" name="token" value="<?= $esc($token) ?>">
<p><label for="nueva">Nueva contraseña</label><input id="nueva" name="contrasena" type="password" required minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="reglas"></p>
<p id="reglas">Usa al menos 8 caracteres, con una letra y un número. Máximo 72 bytes.</p>
<p><label for="confirmacion">Repetir contraseña</label><input id="confirmacion" name="confirmacion" type="password" required minlength="8" maxlength="72" autocomplete="new-password"></p>
<button type="submit" class="button">Guardar nueva contraseña</button>
</form>
<?php endif; ?>
<p><a href="index.php?pagina=recuperar_cuenta">Solicitar otro enlace</a></p>
<p><a href="index.php?pagina=login">Volver a iniciar sesión</a></p>
</main></body></html>
