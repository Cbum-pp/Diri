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

    public function estadoActual(): array
    {
        $conexion = Conexion::obtener();
        $consulta = $conexion->query('CALL sp_diri2_resumen_catalogo()');
        $catalogos = $consulta->fetchAll();
        $consulta->closeCursor();
        $estado = ['usuarios' => [], 'tramites' => [], 'establecimientos' => []];
        foreach ($catalogos as $fila) {
            if (isset($estado[$fila['grupo']])) {
                $estado[$fila['grupo']][] = ['etiqueta' => $fila['etiqueta'], 'cantidad' => (int) $fila['cantidad']];
            }
        }

        return $estado;
    }

    public function consultas(DateTimeImmutable $desde, DateTimeImmutable $hasta, string $agrupar): array
    {
        $conexion = Conexion::obtener();
        $utc = new DateTimeZone('UTC');
        $inicio = $desde->setTimezone($utc)->format('Y-m-d H:i:s');
        $fin = $hasta->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');

        $consulta = $conexion->prepare("SELECT t.id, t.nombre, COUNT(c.id) AS cantidad, COUNT(DISTINCT c.usuario_id) AS usuarios,
                DATE_FORMAT(CONVERT_TZ(MAX(c.fecha), '+00:00', '-04:00'), '%d/%m/%Y %H:%i') AS ultima
            FROM tramites t
            LEFT JOIN consultas_tramite c ON c.tramite_id = t.id AND c.fecha >= ? AND c.fecha < ?
            WHERE t.estado = 'activo'
            GROUP BY t.id, t.nombre
            ORDER BY cantidad DESC, t.nombre
            LIMIT 10");
        $consulta->execute([$inicio, $fin]);
        $masConsultados = $consulta->fetchAll();
        $consulta = $conexion->prepare('SELECT COUNT(*) FROM consultas_tramite WHERE fecha >= ? AND fecha < ?');
        $consulta->execute([$inicio, $fin]);
        $totalConsultas = (int) $consulta->fetchColumn();
        foreach ($masConsultados as &$fila) {
            $fila['cantidad'] = (int) $fila['cantidad'];
            $fila['usuarios'] = (int) $fila['usuarios'];
            $fila['porcentaje'] = $totalConsultas > 0 ? round($fila['cantidad'] * 100 / $totalConsultas, 1) : 0.0;
            $fila['ultima'] = $fila['ultima'] ?? 'Sin consultas';
        }
        unset($fila);

        $consulta = $conexion->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(resultados = 0), 0) AS sin_resultado
            FROM busquedas_tramite WHERE fecha >= ? AND fecha < ?');
        $consulta->execute([$inicio, $fin]);
        $totales = $consulta->fetch();
        $consulta = $conexion->prepare("SELECT TRIM(termino) AS termino, COUNT(*) AS busquedas, COUNT(DISTINCT usuario_id) AS usuarios,
                DATE_FORMAT(CONVERT_TZ(MAX(fecha), '+00:00', '-04:00'), '%d/%m/%Y %H:%i') AS ultima
            FROM busquedas_tramite
            WHERE resultados = 0 AND fecha >= ? AND fecha < ?
            GROUP BY TRIM(termino)
            ORDER BY busquedas DESC, termino
            LIMIT 15");
        $consulta->execute([$inicio, $fin]);
        $sinResultado = $consulta->fetchAll();
        $nombres = $conexion->query("SELECT nombre FROM tramites WHERE estado = 'activo'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($sinResultado as &$fila) {
            $fila['busquedas'] = (int) $fila['busquedas'];
            $fila['usuarios'] = (int) $fila['usuarios'];
            $fila = array_merge($fila, $this->recomendar($fila['termino'], $fila['busquedas'], $nombres));
        }
        unset($fila);

        $expresion = [
            'mes' => "DATE_FORMAT(CONVERT_TZ(fecha, '+00:00', '-04:00'), '%Y-%m')",
            'dia' => "DATE(CONVERT_TZ(fecha, '+00:00', '-04:00'))",
            'hora' => "HOUR(CONVERT_TZ(fecha, '+00:00', '-04:00'))",
        ][$agrupar];
        $consulta = $conexion->prepare("SELECT {$expresion} AS etiqueta, SUM(tipo = 'c') AS consultas, SUM(tipo = 'b') AS busquedas
            FROM (
                SELECT fecha, 'c' AS tipo FROM consultas_tramite WHERE fecha >= :i1 AND fecha < :f1
                UNION ALL
                SELECT fecha, 'b' AS tipo FROM busquedas_tramite WHERE fecha >= :i2 AND fecha < :f2
            ) eventos
            GROUP BY etiqueta");
        $consulta->execute(['i1' => $inicio, 'f1' => $fin, 'i2' => $inicio, 'f2' => $fin]);
        $conteos = [];
        foreach ($consulta->fetchAll() as $fila) {
            $conteos[(string) $fila['etiqueta']] = ['consultas' => (int) $fila['consultas'], 'busquedas' => (int) $fila['busquedas']];
        }

        $picos = [];
        if ($agrupar === 'hora') {
            for ($hora = 0; $hora < 24; $hora++) {
                $clave = (string) $hora;
                $picos[] = ['etiqueta' => sprintf('%02d:00', $hora)] + ($conteos[$clave] ?? ['consultas' => 0, 'busquedas' => 0]);
            }
        } elseif ($agrupar === 'dia') {
            for ($dia = $desde; $dia <= $hasta; $dia = $dia->modify('+1 day')) {
                $clave = $dia->format('Y-m-d');
                $picos[] = ['etiqueta' => $clave] + ($conteos[$clave] ?? ['consultas' => 0, 'busquedas' => 0]);
            }
        } else {
            $mes = $desde->modify('first day of this month');
            $limite = $hasta->modify('first day of this month');
            for (; $mes <= $limite; $mes = $mes->modify('+1 month')) {
                $clave = $mes->format('Y-m');
                $picos[] = ['etiqueta' => $clave] + ($conteos[$clave] ?? ['consultas' => 0, 'busquedas' => 0]);
            }
        }
        foreach ($picos as &$fila) {
            $fila['total'] = $fila['consultas'] + $fila['busquedas'];
        }
        unset($fila);

        return [
            'masConsultados' => $masConsultados,
            'totalConsultas' => $totalConsultas,
            'totalBusquedas' => (int) $totales['total'],
            'totalSinResultado' => (int) $totales['sin_resultado'],
            'sinResultado' => $sinResultado,
            'picos' => $picos,
        ];
    }

    private function recomendar(string $termino, int $busquedas, array $nombresTramites): array
    {
        $normalizar = static function (string $texto): string {
            $texto = mb_strtolower($texto, 'UTF-8');
            return strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        };
        $palabrasIgnoradas = ['para', 'como', 'sacar', 'obtener', 'tramite', 'certificado'];
        $sinonimos = ['carnet' => 'cedula'];
        $palabras = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', $normalizar($termino), -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
            if (mb_strlen($palabra, 'UTF-8') >= 4 && !in_array($palabra, $palabrasIgnoradas, true)) {
                $palabras[] = $sinonimos[$palabra] ?? $palabra;
            }
        }

        $puntajes = [];
        $cubiertas = [];
        foreach ($palabras as $palabra) {
            $raiz = mb_substr($palabra, 0, 6, 'UTF-8');
            foreach ($nombresTramites as $nombre) {
                foreach (preg_split('/[^\p{L}\p{N}]+/u', $normalizar($nombre), -1, PREG_SPLIT_NO_EMPTY) as $palabraTramite) {
                    if (str_starts_with($palabraTramite, $raiz)) {
                        $puntajes[$nombre] = ($puntajes[$nombre] ?? 0) + 1;
                        $cubiertas[$palabra] = true;
                        break;
                    }
                }
            }
        }

        $relacionados = [];
        if ($palabras !== [] && count($cubiertas) * 2 > count($palabras)) {
            arsort($puntajes);
            $mejor = reset($puntajes);
            $relacionados = array_slice(array_keys(array_filter($puntajes, static fn(int $puntaje): bool => $puntaje === $mejor)), 0, 2);
        }
        $prioridad = $busquedas >= 12 ? 'Alta' : ($busquedas >= 6 ? 'Media' : 'Baja');

        if ($relacionados !== []) {
            return [
                'tipo' => 'Mejorar búsqueda',
                'prioridad' => $prioridad,
                'recomendacion' => 'Ya existe «' . implode('» y «', $relacionados) . '». Agrega «' . $termino . '» como palabra clave en el nombre o la descripción para que aparezca en los resultados.',
            ];
        }

        return [
            'tipo' => 'Nuevo trámite',
            'prioridad' => $prioridad,
            'recomendacion' => 'Crea un trámite sobre «' . $termino . '» con requisitos, costos, establecimientos, horarios y la fuente oficial verificada.',
        ];
    }

    public function seguridad(DateTimeImmutable $desde, DateTimeImmutable $hasta): array
    {
        $conexion = Conexion::obtener();
        $inicio = $desde->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $fin = $hasta->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $conexion->beginTransaction();
        try {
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
            return compact('registros','accesos','actividad','recientes');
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
