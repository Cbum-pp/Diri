<?php

declare(strict_types=1);

final class BuscadorTramites
{
    private const PALABRAS_VACIAS = [
        'de', 'del', 'la', 'las', 'el', 'los', 'un', 'una', 'unos', 'unas', 'y', 'o', 'u', 'a', 'al', 'en',
        'con', 'sin', 'por', 'para', 'mi', 'mis', 'tu', 'tus', 'su', 'sus', 'que', 'quiero', 'necesito',
        'necesitas', 'como', 'donde', 'cuando', 'cual', 'cuanto', 'hacer', 'sacar', 'tramitar', 'tramite',
        'tramites', 'obtener', 'solicitar', 'pedir', 'es', 'se', 'me', 'lo', 'le', 'hay', 'puedo', 'debo',
        'requisito', 'requisitos', 'quisiera', 'busco', 'ayuda',
    ];

    private const SUFIJOS = [
        'amientos', 'imientos', 'aciones', 'uciones', 'amiento', 'imiento', 'adores', 'adoras', 'acion',
        'ucion', 'icion', 'ccion', 'cion', 'idad', 'ador', 'adora', 'mente', 'ando', 'iendo', 'ados',
        'adas', 'idos', 'idas', 'ado', 'ada', 'ido', 'ida', 'ar', 'er', 'ir', 'es', 'as', 'os', 's', 'a', 'o', 'e',
    ];

    private const SINONIMOS = [
        ['cedula', 'carnet', 'ci', 'identidad', 'identificacion', 'segip', 'dni'],
        ['licencia', 'brevet', 'conducir', 'conduccion', 'manejar', 'manejo', 'conductor', 'chofer', 'volante'],
        ['renovar', 'renovacion', 'actualizar', 'actualizacion', 'vencido', 'vencida', 'vencimiento', 'caducado', 'caducada', 'caduco', 'vencio'],
        ['reposicion', 'reponer', 'perdi', 'perdida', 'perdido', 'perder', 'extravio', 'extravie', 'extraviado', 'extraviada', 'robo', 'robada', 'robado', 'duplicado', 'duplicar', 'copia', 'recuperar'],
        ['antecedentes', 'antecedente', 'felcc', 'rejap', 'felcn', 'policial', 'policiales', 'penal', 'penales', 'judicial', 'record'],
        ['certificado', 'certificacion', 'certificar', 'constancia'],
        ['civil', 'soltero', 'soltera', 'casado', 'casada', 'viudo', 'viuda'],
        ['violencia', 'cenvi', 'maltrato', 'agresion', 'agresor'],
        ['primera', 'primer', 'primero', 'nueva', 'nuevo', 'inicial'],
    ];

    private array $gruposPorRaiz = [];

    public function __construct()
    {
        foreach (self::SINONIMOS as $indice => $palabras) {
            foreach ($palabras as $palabra) {
                $this->gruposPorRaiz[$this->raiz($palabra)] = $indice;
            }
        }
    }

    public function buscar(array $tramites, string $consulta): array
    {
        $normalizada = $this->normalizar($consulta);

        if ($normalizada === '') {
            return [];
        }

        $raices = $this->raices($normalizada);
        $resultados = [];

        foreach ($tramites as $tramite) {
            $nombre = $this->normalizar((string) $tramite['nombre']);
            $descripcion = $this->normalizar((string) $tramite['descripcion']);
            $enNombre = str_contains($nombre, $normalizada);
            $enDescripcion = str_contains($descripcion, $normalizada);
            $puntaje = 0.0;

            if ($raices !== []) {
                $raicesNombre = $this->raices($nombre);
                $raicesDescripcion = $this->raices($descripcion);
                $suma = 0.0;

                foreach ($raices as $raiz) {
                    $enTexto = $this->afinidad($raiz, $raicesDescripcion);
                    $suma += max($this->afinidad($raiz, $raicesNombre), $enTexto === 1.0 ? 0.5 : 0.3 * $enTexto);
                }

                $cobertura = $suma / count($raices);
                $minimo = count($raices) === 1 ? 0.45 : 0.65;
                $puntaje = $cobertura >= $minimo ? $cobertura : 0.0;
            }

            if ($enNombre) {
                $puntaje += 1.0;
            } elseif ($enDescripcion) {
                $puntaje += 0.5;
            }

            if ($puntaje <= 0.0) {
                continue;
            }

            $tramite['relevancia'] = round($puntaje, 3);
            $tramite['coincidencia'] = $enNombre || $enDescripcion ? 'exacta' : 'similar';
            $resultados[] = $tramite;
        }

        usort($resultados, static function (array $a, array $b): int {
            return [$b['relevancia'], $a['nombre'], $a['id']] <=> [$a['relevancia'], $b['nombre'], $b['id']];
        });

        return $resultados;
    }

    private function afinidad(string $raiz, array $raicesDocumento): float
    {
        $mejor = 0.0;
        $grupo = $this->gruposPorRaiz[$raiz] ?? null;
        $longitud = strlen($raiz);

        foreach ($raicesDocumento as $otra) {
            if ($otra === $raiz) {
                return 1.0;
            }

            if ($grupo !== null && ($this->gruposPorRaiz[$otra] ?? null) === $grupo) {
                $mejor = max($mejor, 0.8);
                continue;
            }

            $largo = strlen($otra);

            if ($longitud >= 4 && $largo >= 4 && (str_starts_with($otra, $raiz) || str_starts_with($raiz, $otra))) {
                $mejor = max($mejor, 0.7);
                continue;
            }

            if ($longitud >= 4 && abs($longitud - $largo) <= 2) {
                $tolerancia = min($longitud, $largo) >= 8 ? 2 : 1;

                if (levenshtein($raiz, $otra) <= $tolerancia) {
                    $mejor = max($mejor, 0.6);
                }
            }
        }

        return $mejor;
    }

    private function raices(string $normalizado): array
    {
        $raices = [];

        foreach (explode(' ', $normalizado) as $palabra) {
            if (strlen($palabra) < 2 || in_array($palabra, self::PALABRAS_VACIAS, true)) {
                continue;
            }

            $raices[$this->raiz($palabra)] = true;
        }

        return array_map('strval', array_keys($raices));
    }

    private function raiz(string $palabra): string
    {
        $palabra = $this->normalizar($palabra);

        if (strlen($palabra) <= 4) {
            return $palabra;
        }

        foreach (self::SUFIJOS as $sufijo) {
            $largo = strlen($sufijo);

            if (str_ends_with($palabra, $sufijo) && strlen($palabra) - $largo >= 4) {
                return substr($palabra, 0, -$largo);
            }
        }

        return $palabra;
    }

    private function normalizar(string $texto): string
    {
        $texto = mb_strtolower(trim($texto), 'UTF-8');
        $texto = strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $texto));
    }
}
