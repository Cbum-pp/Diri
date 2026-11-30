<?php

declare(strict_types=1);

require_once __DIR__ . '/Conexion.php';
final class Estadistica
{
    public function listarAuditorias(int $pagina, int $porPagina = 50): array
    {
        $conexion = Conexion::obtener();
        $total = (int) $conexion->query('SELECT COUNT(*) FROM auditorias')->fetchColumn();
        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, $pagina), $paginas);
        $inicio = ($pagina - 1) * $porPagina;
        $consulta = $conexion->prepare("SELECT a.id,
                DATE_FORMAT(CONVERT_TZ(a.fecha, '+00:00', '-04:00'), '%d/%m/%Y %H:%i:%s') AS fecha,
                a.tabla, a.registro_id, a.accion,
                COALESCE(NULLIF(TRIM(CONCAT_WS(' ', u.nombre, u.apellido_paterno, u.apellido_materno)), ''), 'Sistema o usuario eliminado') AS responsable,
                a.valores_anteriores, a.valores_nuevos
            FROM auditorias a
            LEFT JOIN usuarios u ON u.id = a.usuario_id
            ORDER BY a.id DESC
            LIMIT :limite OFFSET :inicio");
        $consulta->bindValue(':limite', $porPagina, PDO::PARAM_INT);
        $consulta->bindValue(':inicio', $inicio, PDO::PARAM_INT);
        $consulta->execute();
        $registros = $consulta->fetchAll();

        foreach ($registros as &$registro) {
            $registro['valores_anteriores'] = $this->valoresSeguros($registro['valores_anteriores']);
            $registro['valores_nuevos'] = $this->valoresSeguros($registro['valores_nuevos']);
        }
        unset($registro);

        return ['registros' => $registros, 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas];
    }

    public function resumen(DateTimeImmutable $desde, DateTimeImmutable $hasta): array
    {
        $conexion = Conexion::obtener();
        $inicio = $desde->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $fin = $hasta->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $conexion->beginTransaction();
        try {
            $consulta = $conexion->query('CALL sp_diri2_resumen_catalogo()');
            $catalogos = $consulta->fetchAll();
            $consulta->closeCursor();
            $usuarios = [];
            $tramites = [];
            $establecimientos = [];
            foreach ($catalogos as $fila) {
                if ($fila['grupo'] === 'usuarios') {
                    $usuarios[] = ['etiqueta' => $fila['etiqueta'], 'cantidad' => (int) $fila['cantidad']];
                } elseif ($fila['grupo'] === 'tramites') {
                    $tramites[] = ['etiqueta' => $fila['etiqueta'], 'cantidad' => (int) $fila['cantidad']];
                } elseif ($fila['grupo'] === 'establecimientos') {
                    $establecimientos[] = ['etiqueta' => $fila['etiqueta'], 'cantidad' => (int) $fila['cantidad']];
                }
            }
            $consulta = $conexion->prepare("SELECT DATE(CONVERT_TZ(fecha_registro,'+00:00','-04:00')) AS etiqueta, COUNT(*) AS cantidad
                FROM usuarios WHERE fecha_registro >= ? AND fecha_registro < ? GROUP BY etiqueta ORDER BY etiqueta");
            $consulta->execute([$inicio,$fin]);
            $conteos = array_column($consulta->fetchAll(), 'cantidad', 'etiqueta');
            $registros = [];
            for ($dia = $desde; $dia <= $hasta; $dia = $dia->modify('+1 day')) {
                $fecha = $dia->format('Y-m-d');
                $registros[] = ['etiqueta' => $fecha, 'cantidad' => (int) ($conteos[$fecha] ?? 0)];
            }
            $consulta = $conexion->prepare('CALL sp_diri2_intentos_login(?, ?)');
            $consulta->execute([$inicio,$fin]);
            $accesos = $consulta->fetchAll();
            $consulta->closeCursor();
            $consulta = $conexion->prepare("SELECT DATE(CONVERT_TZ(fecha,'+00:00','-04:00')) AS etiqueta,
                SUM(resultado = 'exitoso') AS exitosos, SUM(resultado = 'fallido') AS fallidos, SUM(resultado = 'bloqueado') AS bloqueados
                FROM intentos_acceso WHERE tipo = 'login' AND fecha >= ? AND fecha < ? GROUP BY etiqueta ORDER BY etiqueta");
            $consulta->execute([$inicio,$fin]);
            $actividad = $consulta->fetchAll();
            $consulta = $conexion->prepare("SELECT DATE_FORMAT(CONVERT_TZ(i.fecha,'+00:00','-04:00'),'%d/%m/%Y %H:%i:%s') AS fecha,
                i.resultado, COALESCE(u.nombre,'Sin sesión') AS nombre
                FROM intentos_acceso i LEFT JOIN usuarios u ON u.id = i.usuario_id
                WHERE i.tipo = 'login' AND i.fecha >= ? AND i.fecha < ? ORDER BY i.fecha DESC, i.id DESC LIMIT 20");
            $consulta->execute([$inicio,$fin]);
            $recientes = $consulta->fetchAll();
            $conexion->commit();
            return compact('usuarios','tramites','establecimientos','registros','accesos','actividad','recientes');
        } catch (Throwable $error) {
            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }
            throw $error;
        }
    }

    private function valoresSeguros(?string $valores): string
    {
        if ($valores === null || $valores === '') {
            return 'Sin datos';
        }

        $datos = json_decode($valores, true);

        if (!is_array($datos)) {
            return $valores;
        }

        $ocultar = static function (array $elemento) use (&$ocultar): array {
            foreach ($elemento as $clave => $valor) {
                if (preg_match('/contrasena|password|token|secreto|secret/i', (string) $clave) === 1) {
                    $elemento[$clave] = '[oculto]';
                } elseif (is_array($valor)) {
                    $elemento[$clave] = $ocultar($valor);
                }
            }

            return $elemento;
        };

        return (string) json_encode($ocultar($datos), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
