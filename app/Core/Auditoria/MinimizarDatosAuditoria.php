<?php

namespace App\Core\Auditoria;

final class MinimizarDatosAuditoria
{
    public function valores(string $entidad, array $valores): array
    {
        $salida = [];
        foreach (config("auditoria.campos.{$entidad}", []) as $campo => $tipo) {
            if (! array_key_exists($campo, $valores)) {
                continue;
            }
            $valor = $valores[$campo];
            $permitido = $valor === null || match ($tipo) {
                'id' => is_int($valor) && $valor > 0,
                'booleano' => is_bool($valor),
                'paises', 'monedas', 'idiomas' => is_string($valor) && array_key_exists($valor, config("empresas.{$tipo}")),
                'rol' => in_array($valor, ['administrador', 'integrante'], true),
                'estado' => in_array($valor, ['pendiente', 'lista', 'rechazada', 'fallida'], true),
                default => false,
            };
            if ($permitido) {
                $salida[$campo] = $valor;
            }
        }

        return $salida;
    }
}
