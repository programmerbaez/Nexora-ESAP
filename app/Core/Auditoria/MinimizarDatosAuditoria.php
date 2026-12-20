<?php

namespace App\Core\Auditoria;

use Illuminate\Support\Str;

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
                'uuid-lista' => is_array($valor) && array_is_list($valor) && collect($valor)->every(fn ($id) => is_string($id) && Str::isUuid($id)),
                'sha256' => is_string($valor) && preg_match('/^[a-f0-9]{64}$/D', $valor) === 1,
                'estado-documental' => is_string($valor) && in_array($valor, config('documentos.estados'), true),
                'uuid' => is_string($valor) && Str::isUuid($valor),
                'documental' => in_array($valor, ['lectura', 'edicion', 'ninguno'], true),
                'escaneo' => in_array($valor, ['limpio', 'cuarentena', 'rechazado'], true),
                'roles-modulos' => is_array($valor) && collect($valor)->every(fn ($rol, $modulo) => is_string($modulo) && array_key_exists($modulo, config('empresas.modulos')) && in_array($rol, ['lector', 'operador', 'supervisor', 'auditor'], true)),
                'rol-modulo' => in_array($valor, ['lector', 'operador', 'supervisor', 'auditor', 'ninguno'], true),
                'rol' => in_array($valor, ['administrador', 'integrante'], true),
                'estado-aprobacion' => in_array($valor, ['pendiente', 'aprobada', 'rechazada', 'vencida'], true),
                'decision-aprobacion' => in_array($valor, ['aprobar', 'rechazar'], true),
                'cantidad' => is_int($valor) && $valor >= 0,
                'estado-ausencia' => in_array($valor, ['pendiente', 'aprobada', 'rechazada', 'cancelada'], true),
                'estado-compra' => in_array($valor, ['pendiente', 'aprobada', 'rechazada', 'recibida', 'entregada', 'revertida'], true),
                'tipo-movimiento' => in_array($valor, ['entrada', 'consumo', 'reserva', 'liberacion', 'consumo-reservado', 'retorno', 'reversion'], true),
                'estado-calidad' => in_array($valor, ['abierta', 'planificada', 'ejecutada', 'ineficaz', 'verificada', 'cerrada', 'liberada', 'rechazada', 'cuarentena', 'retenido', 'disponible', 'rechazado', 'revertido'], true),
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
