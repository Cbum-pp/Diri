<?php

declare(strict_types=1);

require_once __DIR__ . '/Conexion.php';
require_once __DIR__ . '/BuscadorTramites.php';

final class Tramite
{
    public function listar(string $busqueda, bool $incluirInactivos): array
    {
        $condiciones = [];
        $parametros = [];

        if (!$incluirInactivos) {
            $condiciones[] = "estado = 'activo'";
        }

        $sql = 'SELECT id, nombre, descripcion, fuente_url, fecha_verificacion, estado
                FROM tramites';

        if ($condiciones !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $condiciones);
        }

        $sql .= ' ORDER BY nombre, id';
        $consulta = Conexion::obtener()->prepare($sql);
        $consulta->execute($parametros);
        $tramites = $consulta->fetchAll();

        if ($busqueda === '') {
            return $tramites;
        }

        return (new BuscadorTramites())->buscar($tramites, $busqueda);
    }

    public function buscarPorId(int $id): ?array
    {
        $consulta = Conexion::obtener()->prepare(
            'SELECT id, nombre, descripcion, fuente_url, fecha_verificacion, estado
             FROM tramites WHERE id = :id LIMIT 1'
        );
        $consulta->execute(['id' => $id]);
        $tramite = $consulta->fetch();

        return $tramite === false ? null : $tramite;
    }

    public function existeNombre(string $nombre, ?int $excluirId): bool
    {
        $consulta = Conexion::obtener()->prepare(
            'SELECT COUNT(*) FROM tramites WHERE nombre = :nombre AND (:excluir IS NULL OR id <> :excluir_id)'
        );
        $consulta->execute(['nombre' => $nombre, 'excluir' => $excluirId, 'excluir_id' => $excluirId]);

        return (int) $consulta->fetchColumn() > 0;
    }

    public function similares(string $texto, ?int $excluirId): array
    {
        $normalizar = static function (string $valor): string {
            $valor = mb_strtolower(trim($valor), 'UTF-8');
            $valor = strtr($valor, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

            return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $valor));
        };
        $palabras = static function (string $valor): array {
            return array_values(array_unique(array_filter(
                explode(' ', $valor),
                static fn(string $palabra): bool => strlen($palabra) >= 4
            )));
        };

        $buscado = $normalizar($texto);

        if (strlen($buscado) < 4) {
            return [];
        }

        $tokensBuscados = $palabras($buscado);
        $resultados = [];
        $filas = Conexion::obtener()->query('SELECT id, nombre, estado FROM tramites')->fetchAll();

        foreach ($filas as $fila) {
            if ($excluirId !== null && (int) $fila['id'] === $excluirId) {
                continue;
            }

            $existente = $normalizar($fila['nombre']);
            $puntaje = 0.0;

            if ($existente === $buscado) {
                $puntaje = 1.0;
            } elseif (str_contains($existente, $buscado) || str_contains($buscado, $existente)) {
                $puntaje = 0.9;
            } else {
                $tokensExistentes = $palabras($existente);
                $union = count(array_unique(array_merge($tokensBuscados, $tokensExistentes)));
                $comunes = count(array_intersect($tokensBuscados, $tokensExistentes));
                $puntaje = $union > 0 ? $comunes / $union : 0.0;
            }

            if ($puntaje >= 0.5) {
                $resultados[] = ['id' => (int) $fila['id'], 'nombre' => $fila['nombre'], 'estado' => $fila['estado'], 'puntaje' => $puntaje];
            }
        }

        usort($resultados, static fn(array $a, array $b): int => $b['puntaje'] <=> $a['puntaje']);

        return array_slice($resultados, 0, 3);
    }

    public function requisitos(int $id): array
    {
        $consulta = Conexion::obtener()->prepare(
            'SELECT td.*, d.nombre, d.estado AS estado_documento
             FROM tramite_documentos td JOIN documentos d ON d.id = td.documento_id
             WHERE td.tramite_id = ? ORDER BY d.nombre, d.id'
        );
        $consulta->execute([$id]);

        return $consulta->fetchAll();
    }

    public function crear(array $datos, array $requisitos = []): int
    {
        $conexion = Conexion::obtener();
        $conexion->beginTransaction();

        try {
            $consulta = $conexion->prepare(
                'INSERT INTO tramites (nombre, descripcion, fuente_url, fecha_verificacion, estado)
                 VALUES (:nombre, :descripcion, :fuente_url, :fecha_verificacion, :estado)'
            );
            $consulta->execute($datos);
            $id = (int) $conexion->lastInsertId();
            $this->guardarRequisitos($conexion, $id, $requisitos);
            $conexion->commit();

            return $id;
        } catch (Throwable $error) {
            $conexion->rollBack();
            throw $error;
        }
    }

    public function actualizar(int $id, array $datos, ?array $requisitos = null): void
    {
        $conexion = Conexion::obtener();
        $conexion->beginTransaction();

        try {
            $datos['id'] = $id;
            $consulta = $conexion->prepare(
                'UPDATE tramites
                 SET nombre = :nombre, descripcion = :descripcion, fuente_url = :fuente_url,
                     fecha_verificacion = :fecha_verificacion, estado = :estado
                 WHERE id = :id'
            );
            $consulta->execute($datos);

            if ($requisitos !== null) {
                $this->guardarRequisitos($conexion, $id, $requisitos);
            }

            $conexion->commit();
        } catch (Throwable $error) {
            $conexion->rollBack();
            throw $error;
        }
    }

    public function desactivar(int $id): bool
    {
        $consulta = Conexion::obtener()->prepare(
            "UPDATE tramites SET estado = 'inactivo' WHERE id = :id AND estado = 'activo'"
        );
        $consulta->execute(['id' => $id]);

        return $consulta->rowCount() > 0;
    }

    private function guardarRequisitos(PDO $conexion, int $id, array $requisitos): void
    {
        $consulta = $conexion->prepare('SELECT documento_id FROM tramite_documentos WHERE tramite_id = ?');
        $consulta->execute([$id]);
        $anteriores = array_map('intval', $consulta->fetchAll(PDO::FETCH_COLUMN));
        $eliminar = $conexion->prepare('DELETE FROM tramite_documentos WHERE tramite_id = ? AND documento_id = ?');

        foreach (array_diff($anteriores, array_keys($requisitos)) as $documentoId) {
            $eliminar->execute([$id, $documentoId]);
        }

        $existe = $conexion->prepare('SELECT id FROM documentos WHERE id = ?');
        $guardar = $conexion->prepare(
            'INSERT INTO tramite_documentos (tramite_id, documento_id, obligatorio, vigencia_dias, observaciones)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE obligatorio = VALUES(obligatorio),
                 vigencia_dias = VALUES(vigencia_dias), observaciones = VALUES(observaciones)'
        );

        foreach ($requisitos as $documentoId => $requisito) {
            $existe->execute([$documentoId]);

            if ($existe->fetch() === false) {
                throw new DomainException('Uno de los documentos seleccionados ya no existe. Revisa los requisitos.');
            }

            $guardar->execute([$id, $documentoId, $requisito['obligatorio'], $requisito['vigencia_dias'], $requisito['observaciones']]);
        }
    }
}
