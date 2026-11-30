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
<h2>Recuperar cuenta</h2>
<p>Te enviaremos un enlace para elegir una contraseña nueva.</p>
<?php if ($errores !== []): ?><div role="alert"><ul><?php foreach ($errores as $error): ?><li><?= $esc($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if ($enviado): ?><p role="status">Si existe una cuenta activa con ese correo, recibirás un enlace. Revisa también la carpeta de correo no deseado.</p><?php endif; ?>
<form method="post" action="index.php?pagina=recuperar_cuenta" class="auth-form">
<input type="hidden" name="csrf" value="<?= $esc($_SESSION['csrf']) ?>">
<p><label for="correo">Correo de tu cuenta</label><input id="correo" name="correo" type="email" required maxlength="254" autocomplete="email" value="<?= $esc($correo) ?>"></p>
<button type="submit" class="button">Enviar enlace de recuperación</button>
</form>
<p><a href="index.php?pagina=login">Volver a iniciar sesión</a></p>
</main></body></html>
