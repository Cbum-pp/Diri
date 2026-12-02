<?php

declare(strict_types=1);

require_once __DIR__ . '/../modelos/Estadistica.php';
require_once __DIR__ . '/UsuarioController.php';
final class EstadisticaController
{
    public function auditorias(): void
    {
        if (!(new UsuarioController())->exigirAdministrador()) {
            return;
        }

        $pagina = $_GET['numero'] ?? '1';
        if (!is_string($pagina) || filter_var($pagina, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            http_response_code(400);
            exit('El número de página no es válido.');
        }

        [$datosFiltro, $desde, $hasta, $errores] = $this->rango();
        $modelo = new Estadistica();
        $seguridad = $errores === [] ? $modelo->seguridad($desde, $hasta) : [];

        if ($errores === [] && ($_GET['formato'] ?? '') === 'csv') {
            $this->csv('auditoria-diri.csv', ['Reporte de seguridad DIRI', $datosFiltro['desde'], $datosFiltro['hasta']], function ($archivo) use ($seguridad): void {
                fputcsv($archivo, ['Nuevos registros por día']);
                fputcsv($archivo, ['Fecha', 'Usuarios registrados']);
                foreach ($seguridad['registros'] as $fila) {
                    fputcsv($archivo, [$fila['etiqueta'], (int) $fila['cantidad']]);
                }
                fputcsv($archivo, []);
                fputcsv($archivo, ['Intentos de inicio de sesión por resultado']);
                fputcsv($archivo, ['Resultado', 'Cantidad']);
                foreach ($seguridad['accesos'] as $fila) {
                    fputcsv($archivo, [$fila['etiqueta'], (int) $fila['cantidad']]);
                }
                fputcsv($archivo, []);
                fputcsv($archivo, ['Intentos por día']);
                fputcsv($archivo, ['Fecha', 'Exitosos', 'Fallidos', 'Bloqueados']);
                foreach ($seguridad['actividad'] as $fila) {
                    fputcsv($archivo, [$fila['etiqueta'], (int) $fila['exitosos'], (int) $fila['fallidos'], (int) $fila['bloqueados']]);
                }
                fputcsv($archivo, []);
                fputcsv($archivo, ['Últimos intentos del período']);
                fputcsv($archivo, ['Fecha y hora', 'Resultado', 'Usuario autenticado']);
                foreach ($seguridad['recientes'] as $fila) {
                    fputcsv($archivo, [$fila['fecha'], $fila['resultado'], $fila['nombre']]);
                }
            });
            return;
        }

        $datos = $modelo->listarAuditorias((int) $pagina);
        require __DIR__ . '/../vistas/auditorias.php';
    }

    public function index(): void
    {
        if (!(new UsuarioController())->exigirAdministrador()) {
            return;
        }

        [$datos, $desde, $hasta, $errores] = $this->rango();
        $agrupar = $_GET['agrupar'] ?? 'dia';
        if (!is_string($agrupar) || !in_array($agrupar, ['mes', 'dia', 'hora'], true)) {
            $agrupar = 'dia';
        }
        $datos['agrupar'] = $agrupar;

        $modelo = new Estadistica();
        $estado = $modelo->estadoActual();
        $reportes = $errores === [] ? $modelo->consultas($desde, $hasta, $agrupar) : [];

        if ($errores === [] && ($_GET['formato'] ?? '') === 'csv') {
            $this->csv('estadisticas-diri.csv', ['Reporte DIRI', $datos['desde'], $datos['hasta']], function ($archivo) use ($estado, $reportes, $agrupar): void {
                fputcsv($archivo, ['Estado actual del sistema']);
                fputcsv($archivo, ['Grupo', 'Estado', 'Cantidad']);
                foreach ($estado as $grupo => $filas) {
                    foreach ($filas as $fila) {
                        fputcsv($archivo, [$grupo, $fila['etiqueta'], $fila['cantidad']]);
                    }
                }
                fputcsv($archivo, []);
                fputcsv($archivo, ['Trámites más consultados']);
                fputcsv($archivo, ['Trámite', 'Consultas', 'Porcentaje', 'Usuarios identificados', 'Última consulta']);
                foreach ($reportes['masConsultados'] as $fila) {
                    fputcsv($archivo, [$fila['nombre'], $fila['cantidad'], $fila['porcentaje'] . '%', $fila['usuarios'], $fila['ultima']]);
                }
                fputcsv($archivo, []);
                fputcsv($archivo, ['Búsquedas sin resultados', $reportes['totalSinResultado'] . ' de ' . $reportes['totalBusquedas']]);
                fputcsv($archivo, ['Búsqueda', 'Veces buscada', 'Usuarios identificados', 'Última vez', 'Prioridad', 'Acción sugerida', 'Recomendación']);
                foreach ($reportes['sinResultado'] as $fila) {
                    fputcsv($archivo, [$fila['termino'], $fila['busquedas'], $fila['usuarios'], $fila['ultima'], $fila['prioridad'], $fila['tipo'], $fila['recomendacion']]);
                }
                fputcsv($archivo, []);
                fputcsv($archivo, ['Picos de consulta por ' . ['mes' => 'mes', 'dia' => 'día', 'hora' => 'hora'][$agrupar]]);
                fputcsv($archivo, ['Período', 'Consultas de trámite', 'Búsquedas', 'Total']);
                foreach ($reportes['picos'] as $fila) {
                    fputcsv($archivo, [$fila['etiqueta'], $fila['consultas'], $fila['busquedas'], $fila['total']]);
                }
            });
            return;
        }

        require __DIR__ . '/../vistas/estadisticas.php';
    }

    private function rango(): array
    {
        $errores = [];
        $zona = new DateTimeZone('America/La_Paz');
        $hoy = new DateTimeImmutable('today', $zona);
        $datos = [
            'desde' => $_GET['desde'] ?? $hoy->modify('-89 days')->format('Y-m-d'),
            'hasta' => $_GET['hasta'] ?? $hoy->format('Y-m-d'),
        ];
        $desde = $this->fecha($datos['desde']);
        $hasta = $this->fecha($datos['hasta']);
        if ($desde === null || $hasta === null || $desde > $hasta || $hasta > $hoy || (int) $desde->diff($hasta)->days > 365) {
            http_response_code(422);
            $errores[] = 'Selecciona fechas válidas, desde la menor hasta la mayor, sin superar hoy ni un año de diferencia.';
        }
        foreach ($datos as $campo => $valor) {
            if (!is_string($valor)) {
                $datos[$campo] = '';
            }
        }

        return [$datos, $desde, $hasta, $errores];
    }

    private function csv(string $nombre, array $encabezado, callable $escribir): void
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $nombre . '"');
        $archivo = fopen('php://output', 'wb');
        fwrite($archivo, "\xEF\xBB\xBF");
        fputcsv($archivo, $encabezado);
        $escribir($archivo);
        fclose($archivo);
    }

    private function fecha(mixed $valor): ?DateTimeImmutable
    {
        if (!is_string($valor) || preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', $valor) !== 1) {
            return null;
        }
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $valor, new DateTimeZone('America/La_Paz'));
        return $fecha !== false && $fecha->format('Y-m-d') === $valor ? $fecha : null;
    }
}
