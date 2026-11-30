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
            exit('El nÃºmero de pÃ¡gina no es vÃ¡lido.');
        }

        $datos = (new Estadistica())->listarAuditorias((int) $pagina);
        require __DIR__ . '/../vistas/auditorias.php';
    }

    public function index(): void
    {
        if (!(new UsuarioController())->exigirAdministrador()) {
            return;
        }
        $errores = [];
        $zona = new DateTimeZone('America/La_Paz');
        $hoy = new DateTimeImmutable('today', $zona);
        $datos = [
            'desde' => $_GET['desde'] ?? $hoy->modify('-6 days')->format('Y-m-d'),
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
        $resumen = $errores === [] ? (new Estadistica())->resumen($desde, $hasta) : [];
        if ($errores === [] && ($_GET['formato'] ?? '') === 'csv') {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="estadisticas-diri.csv"');
            $archivo = fopen('php://output', 'wb');
            fwrite($archivo, "\xEF\xBB\xBF");
            fputcsv($archivo, ['Reporte DIRI', $datos['desde'], $datos['hasta']]);
            fputcsv($archivo, ['Grupo','Estado o fecha','Cantidad']);
            foreach (['usuarios','tramites','establecimientos','registros','accesos'] as $grupo) {
                foreach ($resumen[$grupo] as $fila) {
                    fputcsv($archivo, [$grupo, $fila['etiqueta'], (int) $fila['cantidad']]);
                }
            }
            fclose($archivo);
            return;
        }
        require __DIR__ . '/../vistas/estadisticas.php';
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
