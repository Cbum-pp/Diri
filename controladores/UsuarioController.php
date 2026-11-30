<?php

declare(strict_types=1);

require_once __DIR__ . '/../modelos/Usuario.php';
require_once __DIR__ . '/../modelos/Acceso.php';

final class UsuarioController
{
    public function registro(): void
    {
        $errores = [];
        $datos = ['nombre' => '', 'apellido_paterno' => '', 'apellido_materno' => '', 'correo' => ''];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $datos['nombre'] = trim($this->campo('nombre'));
            $datos['apellido_paterno'] = trim($this->campo('apellido_paterno'));
            $datos['apellido_materno'] = trim($this->campo('apellido_materno'));
            $datos['correo'] = strtolower(trim($this->campo('correo')));
            $contrasena = $this->campo('contrasena');
            $confirmacion = $this->campo('confirmacion');

            if (!$this->csrfValido()) {
                http_response_code(403);
                $errores[] = 'La sesión del formulario venció. Vuelve a enviarlo.';
            } else {
                foreach (['nombre', 'apellido_paterno', 'apellido_materno', 'correo', 'contrasena', 'confirmacion'] as $campo) {
                    if (!is_string($_POST[$campo] ?? '')) {
                        $errores[] = 'Los campos del registro deben contener texto.';
                        break;
                    }
                }

                if (!$this->nombreValido($datos['nombre'], 50)) {
                    $errores[] = 'Escribe un nombre con al menos 3 letras y un máximo de 50 caracteres.';
                }

                if (!$this->nombreValido($datos['apellido_paterno'], 50)) {
                    $errores[] = 'Escribe un apellido paterno con al menos 3 letras y un máximo de 50 caracteres.';
                }

                if ($datos['apellido_materno'] !== '' && !$this->nombreValido($datos['apellido_materno'], 50)) {
                    $errores[] = 'El apellido materno debe tener al menos 3 letras y un máximo de 50 caracteres.';
                }

                if (strlen($datos['correo']) > 254 || !filter_var($datos['correo'], FILTER_VALIDATE_EMAIL)) {
                    $errores[] = 'Escribe un correo electrónico válido.';
                }

                $errores = array_merge($errores, $this->validarContrasena($contrasena, $confirmacion));

                if ($errores === []) {
                    try {
                        $modelo = new Usuario();
                        $modelo->crear(
                            $datos['nombre'],
                            $datos['apellido_paterno'],
                            $datos['apellido_materno'] === '' ? null : $datos['apellido_materno'],
                            $datos['correo'],
                            $contrasena
                        );

                        $_SESSION['mensaje'] = 'Tu cuenta fue creada. Ya puedes iniciar sesión.';
                        header('Location: index.php?pagina=login', true, 303);
                        return;
                    } catch (PDOException $error) {
                        if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
                            throw $error;
                        }

                        $errores[] = 'Ese correo ya está registrado.';
                    }
                }

                http_response_code(422);
            }
        }

        require __DIR__ . '/../vistas/registro.php';
    }

    public function login(): void
    {
        $errores = [];
        $correo = '';
        $mensaje = $_SESSION['mensaje'] ?? '';
        unset($_SESSION['mensaje']);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $correo = strtolower(trim($this->campo('correo')));
            $contrasena = $this->campo('contrasena');

            if (!$this->csrfValido()) {
                http_response_code(403);
                $errores[] = 'La sesión del formulario venció. Vuelve a enviarlo.';
            } elseif (!is_string($_POST['correo'] ?? null) || !is_string($_POST['contrasena'] ?? null)
                || strlen($correo) > 254 || !filter_var($correo, FILTER_VALIDATE_EMAIL)
                || !mb_check_encoding($contrasena, 'UTF-8') || $contrasena === ''
                || strlen($contrasena) > 72 || str_contains($contrasena, "\0")) {
                http_response_code(422);
                $errores[] = 'Revisa el correo y la contraseña.';
            } else {
                $acceso = (new Acceso())->intentarIngreso($correo, $_SERVER['REMOTE_ADDR'] ?? '', static function () use ($correo, $contrasena): ?array {
                    $usuario = (new Usuario())->buscarPorCorreo($correo);
                    $hash = $usuario['contrasena'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
                    $valido = password_verify($contrasena, $hash);
                    return $valido && $usuario !== null && $usuario['estado'] === 'activo' ? $usuario : null;
                });
                $usuario = $acceso['usuario'];

                if ($acceso['espera'] > 0) {
                    http_response_code(429);
                    header('Retry-After: ' . $acceso['espera']);
                    $errores[] = 'Alcanzaste el límite de intentos. Espera cinco minutos antes de volver a intentar.';
                } elseif ($usuario === null) {
                    http_response_code(401);
                    $errores[] = 'No se pudo iniciar sesión con esos datos. Intentos restantes: ' . $acceso['restantes'] . '.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['usuario_id'] = (int) $usuario['id'];
                    $_SESSION['version_acceso'] = hash('sha256', $usuario['contrasena']);
                    $_SESSION['csrf'] = bin2hex(random_bytes(32));

                    header('Location: index.php?pagina=panel', true, 303);
                    return;
                }
            }
        }

        require __DIR__ . '/../vistas/login.php';
    }

    public function panel(): void
    {
        $usuario = $this->usuarioActual();

        if ($usuario === null) {
            header('Location: index.php?pagina=login', true, 303);
            return;
        }

        $mensaje = $_SESSION['mensaje_panel'] ?? '';
        unset($_SESSION['mensaje_panel']);

        require __DIR__ . '/../vistas/panel.php';
    }

    public function cambiarContrasena(): void
    {
        $usuario = $this->usuarioActual();

        if ($usuario === null) {
            header('Location: index.php?pagina=login', true, 303);
            return;
        }

        $errores = [];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $actual = $this->campo('contrasena_actual');
            $nueva = $this->campo('contrasena_nueva');
            $confirmacion = $this->campo('confirmacion');

            if (!$this->csrfValido()) {
                http_response_code(403);
                $errores[] = 'La sesión del formulario venció. Vuelve a enviarlo.';
            } else {
                $modelo = new Usuario();
                $hash = $modelo->obtenerHashContrasena((int) $usuario['id']);

                if ($actual === '' || strlen($actual) > 72 || $hash === null || !password_verify($actual, $hash)) {
                    $errores[] = 'La contraseña actual no es correcta.';
                }

                $errores = array_merge($errores, $this->validarContrasena($nueva, $confirmacion));

                if ($errores === [] && $actual === $nueva) {
                    $errores[] = 'La contraseña nueva debe ser distinta de la actual.';
                }

                if ($errores === []) {
                    $modelo->cambiarContrasena((int) $usuario['id'], $nueva);
                    $_SESSION['version_acceso'] = hash('sha256', (string) $modelo->obtenerHashContrasena((int) $usuario['id']));
                    session_regenerate_id(true);
                    $_SESSION['csrf'] = bin2hex(random_bytes(32));
                    $_SESSION['mensaje_panel'] = 'Tu contraseña fue actualizada.';
                    header('Location: index.php?pagina=panel', true, 303);
                    return;
                }

                http_response_code(422);
            }
        }

        require __DIR__ . '/../vistas/cambiar_contrasena.php';
    }

    public function listarUsuarios(): void
    {
        if (!$this->exigirAdministrador()) {
            return;
        }

        $busqueda = $_GET['buscar'] ?? '';

        if (!is_string($busqueda) || !mb_check_encoding($busqueda, 'UTF-8') || mb_strlen($busqueda, 'UTF-8') > 200) {
            http_response_code(400);
            echo 'Escribe una búsqueda de hasta 200 caracteres.';
            return;
        }

        $this->mostrarUsuarios(trim($busqueda));
    }

    public function eliminarUsuario(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo 'Utiliza la confirmación del listado para eliminar un usuario.';
            return;
        }

        if (!$this->exigirAdministrador()) {
            return;
        }

        if (!$this->csrfValido()) {
            http_response_code(403);
            $this->mostrarUsuarios('', 'El formulario venció. Actualiza el listado y vuelve a intentarlo.');
            return;
        }

        $id = $this->idValido($_POST['id'] ?? null);

        if ($id === null) {
            http_response_code(400);
            $this->mostrarUsuarios('', 'El identificador del usuario es inválido.');
            return;
        }

        if (($_POST['confirmar'] ?? null) !== '1') {
            http_response_code(422);
            $this->mostrarUsuarios('', 'Debes confirmar la eliminación del usuario seleccionado.');
            return;
        }

        $modelo = new Usuario();

        if ($modelo->buscarPorId($id) === null) {
            http_response_code(404);
            $this->mostrarUsuarios('', 'El usuario seleccionado no existe.');
            return;
        }

        try {
            $cambio = $modelo->desactivar($id, $_SESSION['usuario_id']);
            $_SESSION['mensaje_usuarios'] = $cambio
                ? 'Usuario eliminado lógicamente: la cuenta quedó inactiva y conserva su historial.'
                : 'El usuario ya estaba inactivo. No se realizó otra modificación.';

            header('Location: index.php?pagina=usuarios', true, 303);
        } catch (DomainException $error) {
            http_response_code(422);
            $this->mostrarUsuarios('', $error->getMessage());
        }
    }

    private function mostrarUsuarios(string $busqueda, string $error = ''): void
    {
        $modelo = new Usuario();
        $usuarios = $modelo->listar($busqueda);
        $administradoresActivos = $modelo->administradoresActivos();
        $usuarioActualId = $_SESSION['usuario_id'];
        $seleccionado = null;

        if ($error === '' && isset($_GET['confirmar'])) {
            $id = $this->idValido($_GET['confirmar']);

            if ($id === null) {
                http_response_code(400);
                $error = 'El identificador del usuario es inválido.';
            } else {
                $seleccionado = $modelo->buscarPorId($id);

                if ($seleccionado === null) {
                    http_response_code(404);
                    $error = 'El usuario seleccionado no existe.';
                } elseif ($id === $usuarioActualId) {
                    http_response_code(422);
                    $error = 'No puedes eliminar tu propia cuenta.';
                } elseif ($seleccionado['estado'] !== 'activo') {
                    http_response_code(422);
                    $error = 'El usuario ya está inactivo.';
                } elseif ($seleccionado['rol'] === 'administrador' && $administradoresActivos <= 1) {
                    http_response_code(422);
                    $error = 'Debe quedar al menos un administrador activo.';
                }
            }
        }

        if ($error !== '') {
            $seleccionado = null;
        }

        $mensaje = $_SESSION['mensaje_usuarios'] ?? '';
        unset($_SESSION['mensaje_usuarios']);

        require __DIR__ . '/../vistas/usuarios.php';
    }

    private function idValido(mixed $valor): ?int
    {
        if (!is_string($valor) && !is_int($valor)) {
            return null;
        }

        $id = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);

        return $id === false ? null : $id;
    }

    private function nombreValido(string $valor, int $maximo): bool
    {
        return $valor !== '' && mb_check_encoding($valor, 'UTF-8')
            && mb_strlen($valor, 'UTF-8') <= $maximo
            && preg_match_all('/\p{L}/u', $valor) >= 3
            && preg_match("/\A[\p{L}\p{M}]+(?:[ '\x{2019}-][\p{L}\p{M}]+)*\z/u", $valor) === 1;
    }

    public function usuarioActual(): ?array
    {
        $usuarioId = $_SESSION['usuario_id'] ?? null;

        if (!is_int($usuarioId)) {
            return null;
        }

        $modelo = new Usuario();
        $usuario = $modelo->buscarPorId($usuarioId);


        if ($usuario === null || $usuario['estado'] !== 'activo'
            || !is_string($_SESSION['version_acceso'] ?? null)
            || !hash_equals($usuario['version_acceso'], $_SESSION['version_acceso'])) {
            unset($_SESSION['usuario_id'], $_SESSION['version_acceso']);
            session_regenerate_id(true);
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            return null;
        }

        return $usuario;
    }

    public function exigirAdministrador(): bool
    {
        $usuario = $this->usuarioActual();

        if ($usuario === null) {
            header('Location: index.php?pagina=login', true, 303);
            return false;
        }

        if ($usuario['rol'] !== 'administrador') {
            http_response_code(403);
            echo 'Esta operación requiere una cuenta de administrador.';
            return false;
        }

        return true;
    }

    public function cerrarSesion(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo 'Para cerrar sesión utiliza el botón del panel.';
            return;
        }

        if (!$this->csrfValido()) {
            http_response_code(403);
            echo 'El formulario venció. Actualiza el panel y vuelve a intentarlo.';
            return;
        }

        $_SESSION = [];
        $parametros = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => $parametros['path'],
            'domain' => $parametros['domain'],
            'secure' => $parametros['secure'],
            'httponly' => $parametros['httponly'],
            'samesite' => $parametros['samesite'],
        ]);
        session_destroy();

        header('Location: index.php', true, 303);
    }

    private function validarContrasena(string $contrasena, string $confirmacion): array
    {
        $errores = [];

        if (!mb_check_encoding($contrasena, 'UTF-8')) {
            return ['La contraseña contiene un carácter inválido.'];
        }

        if (mb_strlen($contrasena, 'UTF-8') < 8) {
            $errores[] = 'La contraseña debe tener al menos 8 caracteres.';
        }

        if (!mb_check_encoding($contrasena, 'UTF-8') || strlen($contrasena) > 72 || str_contains($contrasena, "\0")) {
            $errores[] = 'La contraseña supera el tamaño permitido o contiene un carácter inválido.';
        }

        if (preg_match('/\p{L}/u', $contrasena) !== 1 || preg_match('/\p{N}/u', $contrasena) !== 1) {
            $errores[] = 'La contraseña debe incluir al menos una letra y un número.';
        }

        if ($contrasena !== $confirmacion) {
            $errores[] = 'Las contraseñas deben coincidir.';
        }

        return $errores;
    }

    private function campo(string $nombre): string
    {
        $valor = $_POST[$nombre] ?? '';

        return is_string($valor) ? $valor : '';
    }

    public function recuperarCuenta(): void
    {
        header('Referrer-Policy: no-referrer');
        $errores = [];
        $correo = '';
        $enviado = false;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $correo = strtolower(trim($this->campo('correo')));
            if (!$this->csrfValido()) {
                http_response_code(403);
                $errores[] = 'La sesión del formulario venció. Vuelve a intentarlo.';
            } elseif (!is_string($_POST['correo'] ?? null) || strlen($correo) > 254 || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                http_response_code(422);
                $errores[] = 'Escribe un correo electrónico válido.';
            } else {
                try {
                    (new Acceso())->solicitarRecuperacion($correo, $_SERVER['REMOTE_ADDR'] ?? '');
                    $enviado = true;
                } catch (DomainException $error) {
                    http_response_code($error->getCode());
                    $errores[] = $error->getMessage();
                }
            }
        }
        require __DIR__ . '/../vistas/recuperar_cuenta.php';
    }

    public function restablecerContrasena(): void
    {
        header('Referrer-Policy: no-referrer');
        $errores = [];
        $entrada = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['token'] ?? '') : ($_GET['token'] ?? '');
        $token = is_string($entrada) ? $entrada : '';
        $modelo = new Acceso();
        $valido = $modelo->tokenValido($token);
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$this->csrfValido()) {
            http_response_code(403);
            $errores[] = 'La sesión del formulario venció. Vuelve a intentarlo.';
        } elseif (!$valido) {
            http_response_code(422);
            $errores[] = 'El enlace no es válido, ya se utilizó o venció. Solicita uno nuevo.';
        } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $nueva = $this->campo('contrasena');
            $confirmacion = $this->campo('confirmacion');
            $errores = $this->validarContrasena($nueva, $confirmacion);
            if (!is_string($_POST['contrasena'] ?? null) || !is_string($_POST['confirmacion'] ?? null)) {
                $errores[] = 'Los campos deben contener texto.';
            }
            if ($errores === []) {
                try {
                    $modelo->restablecer($token, $nueva);
                    unset($_SESSION['usuario_id'], $_SESSION['version_acceso']);
                    session_regenerate_id(true);
                    $_SESSION['csrf'] = bin2hex(random_bytes(32));
                    $_SESSION['mensaje'] = 'Tu contraseña fue restablecida. Inicia sesión con la nueva contraseña.';
                    header('Location: index.php?pagina=login', true, 303);
                    return;
                } catch (DomainException $error) {
                    $errores[] = $error->getMessage();
                }
            }
            http_response_code(422);
        }
        require __DIR__ . '/../vistas/restablecer_contrasena.php';
    }

    private function csrfValido(): bool
    {
        $token = $_POST['csrf'] ?? null;

        return is_string($token) && hash_equals($_SESSION['csrf'], $token);
    }
}
