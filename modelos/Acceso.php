<?php

declare(strict_types=1);

require_once __DIR__ . '/Conexion.php';
final class Acceso
{
    private PDO $conexion;
    private array $configuracion;

    public function __construct()
    {
        $this->conexion = Conexion::obtener();
        $archivo = __DIR__ . '/../configuracion_correo.php';
        $this->configuracion = is_file($archivo) ? require $archivo : [];
    }

    public function intentarIngreso(string $correo, string $ip, callable $verificar): array
    {
        $clave = 'diri-login-' . substr(hash('sha256', $correo), 0, 48);
        $this->bloquear($clave);
        try {
            $consulta = $this->conexion->prepare(
                "SELECT COUNT(*) AS cantidad, UNIX_TIMESTAMP(MIN(fecha)) AS primero
                 FROM intentos_acceso
                 WHERE correo_hash = ? AND tipo = 'login' AND resultado = 'fallido'
                 AND fecha > UTC_TIMESTAMP(6) - INTERVAL 5 MINUTE
                 AND fecha > COALESCE((SELECT MAX(fecha) FROM intentos_acceso
                     WHERE correo_hash = ? AND tipo = 'login' AND resultado = 'exitoso'), '1970-01-01')"
            );
            $hash = hash('sha256', $correo);
            $consulta->execute([$hash, $hash]);
            $fila = $consulta->fetch();
            $consultaIp = $this->conexion->prepare(
                "SELECT COUNT(*) FROM intentos_acceso WHERE ip = ? AND tipo = 'login'
                 AND resultado = 'fallido' AND fecha > UTC_TIMESTAMP(6) - INTERVAL 5 MINUTE"
            );
            $consultaIp->execute([$ip]);
            if ((int) $fila['cantidad'] >= 5 || (int) $consultaIp->fetchColumn() >= 30) {
                $this->registrar($correo, $ip, 'login', 'bloqueado', null);
                return ['usuario' => null, 'espera' => 300, 'restantes' => 0];
            }
            $usuario = $verificar();
            $this->registrar($correo, $ip, 'login', $usuario === null ? 'fallido' : 'exitoso', $usuario === null ? null : (int) $usuario['id']);
            return ['usuario' => $usuario, 'espera' => 0, 'restantes' => max(0, 4 - (int) $fila['cantidad'])];
        } finally {
            $this->desbloquear($clave);
        }
    }

    public function solicitarRecuperacion(string $correo, string $ip): void
    {
        if (strlen($correo) > 254 || !filter_var($correo, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $correo)) {
            throw new DomainException('Escribe un correo electrónico válido.', 422);
        }
        if (!$this->correoConfigurado()) {
            throw new DomainException('La recuperación por correo todavía no está configurada.', 503);
        }
        $clave = 'diri-recuperar-' . substr(hash('sha256', $correo), 0, 44);
        $this->bloquear($clave);
        try {
            $consulta = $this->conexion->prepare(
                "SELECT COUNT(*) FROM intentos_acceso WHERE tipo = 'recuperacion'
                 AND fecha > UTC_TIMESTAMP(6) - INTERVAL 15 MINUTE AND (correo_hash = ? OR ip = ?)"
            );
            $consulta->execute([hash('sha256', $correo), $ip]);
            if ((int) $consulta->fetchColumn() >= 3) {
                throw new DomainException('Espera 15 minutos antes de solicitar otro enlace.', 429);
            }
            $this->registrar($correo, $ip, 'recuperacion', 'solicitado', null);
            $this->conexion->beginTransaction();
            try {
                $consulta = $this->conexion->prepare("SELECT id FROM usuarios WHERE correo = ? AND estado = 'activo' FOR UPDATE");
                $consulta->execute([$correo]);
                $usuarioId = $consulta->fetchColumn();
                if ($usuarioId === false) {
                    $this->conexion->commit();
                    return;
                }
                $this->conexion->prepare('UPDATE recuperaciones_cuenta SET utilizado = UTC_TIMESTAMP(6) WHERE usuario_id = ? AND utilizado IS NULL')
                    ->execute([$usuarioId]);
                $token = bin2hex(random_bytes(32));
                $consulta = $this->conexion->prepare(
                    'INSERT INTO recuperaciones_cuenta (usuario_id,token_hash,solicitado,expira)
                     VALUES (?,?,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6) + INTERVAL 20 MINUTE)'
                );
                $consulta->execute([$usuarioId, hash('sha256', $token)]);
                $id = (int) $this->conexion->lastInsertId();
                $this->conexion->commit();
            } catch (Throwable $error) {
                if ($this->conexion->inTransaction()) {
                    $this->conexion->rollBack();
                }
                throw $error;
            }
            try {
                $base = $this->configuracion['url_recuperacion'];
                $enlace = $base . (str_contains($base, '?') ? '&' : '?') . 'token=' . $token;
                $this->enviarCorreo($correo, $enlace);
            } catch (Throwable $error) {
                $this->conexion->prepare('DELETE FROM recuperaciones_cuenta WHERE id = ? AND utilizado IS NULL')->execute([$id]);
                error_log('DIRI: no se pudo entregar un correo de recuperación.');
            }
        } finally {
            $this->desbloquear($clave);
        }
    }

    public function tokenValido(string $token): bool
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            return false;
        }
        $consulta = $this->conexion->prepare(
            "SELECT r.id FROM recuperaciones_cuenta r JOIN usuarios u ON u.id = r.usuario_id
             WHERE r.token_hash = ? AND r.utilizado IS NULL AND r.expira > UTC_TIMESTAMP(6) AND u.estado = 'activo'"
        );
        $consulta->execute([hash('sha256', $token)]);
        return $consulta->fetchColumn() !== false;
    }

    public function restablecer(string $token, string $contrasena): void
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            throw new DomainException('El enlace no es válido o ya venció.', 422);
        }
        if (!mb_check_encoding($contrasena, 'UTF-8') || mb_strlen($contrasena, 'UTF-8') < 8
            || strlen($contrasena) > 72 || str_contains($contrasena, "\0")
            || preg_match('/\p{L}/u', $contrasena) !== 1 || preg_match('/\p{N}/u', $contrasena) !== 1) {
            throw new DomainException('Usa al menos 8 caracteres, con una letra y un número, y un máximo de 72 bytes.', 422);
        }
        $hash = hash('sha256', $token);
        $consulta = $this->conexion->prepare('SELECT usuario_id FROM recuperaciones_cuenta WHERE token_hash = ?');
        $consulta->execute([$hash]);
        $id = $consulta->fetchColumn();
        if ($id === false) {
            throw new DomainException('El enlace no es válido o ya venció.', 422);
        }
        $this->conexion->beginTransaction();
        try {
            $consulta = $this->conexion->prepare("SELECT contrasena FROM usuarios WHERE id = ? AND estado = 'activo' FOR UPDATE");
            $consulta->execute([$id]);
            $actual = $consulta->fetchColumn();
            $consulta = $this->conexion->prepare(
                'SELECT id FROM recuperaciones_cuenta WHERE token_hash = ? AND usuario_id = ?
                 AND utilizado IS NULL AND expira > UTC_TIMESTAMP(6) FOR UPDATE'
            );
            $consulta->execute([$hash, $id]);
            if ($actual === false || $consulta->fetchColumn() === false) {
                throw new DomainException('El enlace no es válido o ya venció.', 422);
            }
            if (password_verify($contrasena, $actual)) {
                throw new DomainException('La nueva contraseña debe ser distinta de la anterior.', 422);
            }
            $this->conexion->prepare('SET @usuario_id = ?')->execute([$id]);
            $this->conexion->prepare('UPDATE usuarios SET contrasena = ? WHERE id = ?')->execute([password_hash($contrasena, PASSWORD_DEFAULT), $id]);
            $this->conexion->prepare('UPDATE recuperaciones_cuenta SET utilizado = UTC_TIMESTAMP(6) WHERE usuario_id = ? AND utilizado IS NULL')->execute([$id]);

            $this->conexion->commit();
        } catch (Throwable $error) {
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }
            throw $error;
        } finally {
            $this->conexion->prepare('SET @usuario_id = ?')->execute([$_SESSION['usuario_id'] ?? null]);
        }
    }

    private function registrar(string $correo, string $ip, string $tipo, string $resultado, ?int $usuarioId): void
    {
        $consulta = $this->conexion->prepare(
            'INSERT INTO intentos_acceso (correo_hash,ip,tipo,resultado,usuario_id,fecha) VALUES (?,?,?,?,?,UTC_TIMESTAMP(6))'
        );
        $consulta->execute([hash('sha256', $correo), $ip, $tipo, $resultado, $usuarioId]);
    }

    private function bloquear(string $clave): void
    {
        $consulta = $this->conexion->prepare('SELECT GET_LOCK(?, 10)');
        $consulta->execute([$clave]);
        if ((int) $consulta->fetchColumn() !== 1) {
            throw new DomainException('No se pudo completar la solicitud. Intenta nuevamente.', 503);
        }
    }

    private function desbloquear(string $clave): void
    {
        $this->conexion->prepare('SELECT RELEASE_LOCK(?)')->execute([$clave]);
    }

    private function correoConfigurado(): bool
    {
        $c = $this->configuracion;
        return ($c['habilitado'] ?? false) === true
            && is_string($c['host'] ?? null) && preg_match('/\A[a-zA-Z0-9.-]+\z/', $c['host']) === 1
            && is_int($c['puerto'] ?? null) && $c['puerto'] > 0 && $c['puerto'] <= 65535
            && in_array($c['seguridad'] ?? null, ['tls', 'ssl'], true)
            && is_string($c['usuario'] ?? null) && $c['usuario'] !== ''
            && is_string($c['clave'] ?? null) && $c['clave'] !== ''
            && is_string($c['remitente'] ?? null) && filter_var($c['remitente'], FILTER_VALIDATE_EMAIL) !== false
            && preg_match('/[\r\n]/', $c['remitente']) !== 1
            && is_string($c['url_recuperacion'] ?? null) && filter_var($c['url_recuperacion'], FILTER_VALIDATE_URL) !== false
            && in_array(parse_url($c['url_recuperacion'], PHP_URL_SCHEME), ['http', 'https'], true);
    }

    private function enviarCorreo(string $destino, string $enlace): void
    {
        $c = $this->configuracion;
        $contexto = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $c['host']]]);
        $servidor = ($c['seguridad'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['puerto'];
        $socket = stream_socket_client($servidor, $numero, $mensaje, 15, STREAM_CLIENT_CONNECT, $contexto);
        if ($socket === false) {
            throw new RuntimeException('No se pudo conectar al servidor de correo.');
        }
        stream_set_timeout($socket, 15);
        try {
            $this->leerRespuesta($socket, [220]);
            $this->comando($socket, 'EHLO diri.local', [250]);
            if ($c['seguridad'] === 'tls') {
                $this->comando($socket, 'STARTTLS', [220]);
                if (stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                    throw new RuntimeException('No se pudo proteger la conexión de correo.');
                }
                $this->comando($socket, 'EHLO diri.local', [250]);
            }
            $this->comando($socket, 'AUTH LOGIN', [334]);
            $this->comando($socket, base64_encode($c['usuario']), [334]);
            $this->comando($socket, base64_encode($c['clave']), [235]);
            $this->comando($socket, 'MAIL FROM:<' . $c['remitente'] . '>', [250]);
            $this->comando($socket, 'RCPT TO:<' . $destino . '>', [250, 251]);
            $this->comando($socket, 'DATA', [354]);
            $cuerpo = "Solicitaste recuperar tu cuenta de DIRI.\r\n\r\nAbre este enlace:\r\n" . $enlace
                . "\r\n\r\nVence en 20 minutos y solo puede utilizarse una vez. Si no lo solicitaste, ignora este correo.\r\n";
            $correo = 'From: DIRI <' . $c['remitente'] . ">\r\nTo: <" . $destino
                . ">\r\nSubject: Recuperar cuenta DIRI\r\nDate: " . gmdate('D, d M Y H:i:s') . " +0000"
                . "\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                . rtrim(chunk_split(base64_encode($cuerpo), 76, "\r\n")) . "\r\n.";
            $this->comando($socket, $correo, [250]);
            fwrite($socket, "QUIT\r\n");
        } finally {
            fclose($socket);
        }
    }

    private function comando($socket, string $texto, array $codigos): void
    {
        $datos = $texto . "\r\n";
        while ($datos !== '') {
            $escritos = fwrite($socket, $datos);
            if ($escritos === false || $escritos === 0) {
                throw new RuntimeException('No se pudo enviar el correo.');
            }
            $datos = substr($datos, $escritos);
        }
        $this->leerRespuesta($socket, $codigos);
    }

    private function leerRespuesta($socket, array $codigos): void
    {
        for ($i = 0; $i < 100; $i++) {
            $linea = fgets($socket, 4096);
            if ($linea === false || preg_match('/\A([0-9]{3})([ -])/', $linea, $partes) !== 1) {
                throw new RuntimeException('Respuesta de correo inválida.');
            }
            if ($partes[2] === ' ') {
                if (!in_array((int) $partes[1], $codigos, true)) {
                    throw new RuntimeException('El servidor no aceptó el envío de correo.');
                }
                return;
            }
        }
        throw new RuntimeException('Respuesta de correo demasiado larga.');
    }
}
