<?php

declare(strict_types=1);

require_once __DIR__ . '/Conexion.php';

final class Consulta
{
    public function registrarConsulta(int $tramiteId, ?int $usuarioId): void
    {
        $consulta = Conexion::obtener()->prepare(
            'INSERT INTO consultas_tramite (tramite_id, usuario_id, fecha) VALUES (?, ?, UTC_TIMESTAMP())'
        );
        $consulta->execute([$tramiteId, $usuarioId]);
    }

    public function registrarBusqueda(string $termino, int $resultados, ?int $usuarioId): void
    {
        $consulta = Conexion::obtener()->prepare(
            'INSERT INTO busquedas_tramite (termino, resultados, usuario_id, fecha) VALUES (?, ?, ?, UTC_TIMESTAMP())'
        );
        $consulta->execute([mb_substr($termino, 0, 200, 'UTF-8'), $resultados, $usuarioId]);
    }
}
