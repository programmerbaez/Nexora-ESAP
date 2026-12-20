<?php

namespace App\Core\Auditoria;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final class RegistroAuditoria
{
    private const CERO = '0000000000000000000000000000000000000000000000000000000000000000';

    private const CAMPOS = [
        'empresa_id', 'secuencia', 'usuario_id', 'sede_id', 'departamento_id', 'fecha_hora',
        'retener_hasta', 'modulo', 'accion', 'entidad', 'recurso_id', 'correlacion',
        'resultado', 'motivo', 'datos', 'huella_previa',
    ];

    public function __construct(private readonly MinimizarDatosAuditoria $privacidad) {}

    public function registrar(
        ContextoAuditoria $contexto,
        string $modulo,
        AccionAuditoria $accion,
        string $entidad,
        int|string $recurso,
        ?string $motivo = null,
        array $antes = [],
        array $despues = [],
        ResultadoAuditoria $resultado = ResultadoAuditoria::Exito,
    ): int {
        $recurso = (string) $recurso;
        if (! preg_match('/^[a-z][a-z0-9-]{0,39}$/D', $modulo)
            || ! preg_match('/^[a-z][a-z0-9-]{0,39}$/D', $entidad)
            || (! preg_match('/^[1-9][0-9]{0,18}$/D', $recurso) && ! Str::isUuid($recurso))
            || ! Str::isUuid($contexto->correlacion)
            || ! in_array($contexto->origen, ['web', 'cola', 'consola'], true)
            || ($motivo !== null && ! in_array($motivo, config('auditoria.motivos'), true))) {
            throw new InvalidArgumentException('Metadatos de auditoría inválidos.');
        }

        return DB::transaction(function () use ($contexto, $modulo, $accion, $entidad, $recurso, $motivo, $antes, $despues, $resultado) {
            $this->bloquear($contexto->empresa);
            $this->comprobarAmbito($contexto);
            $cabecera = $this->cabeceras($contexto->empresa)->first();
            if ($cabecera && ! hash_equals($cabecera->sello, $this->sello('cabecera', $contexto->empresa, (int) $cabecera->secuencia, $cabecera->huella))) {
                throw new RuntimeException('La cabecera de auditoría no supera la verificación.');
            }

            $ahora = CarbonImmutable::now('UTC');
            $tecnico = ['origen' => $contexto->origen];
            if ($contexto->origen === 'web' && $contexto->ruta !== null && preg_match('/^[a-z][a-z0-9.-]{0,79}$/D', $contexto->ruta)) {
                $tecnico['ruta'] = $contexto->ruta;
            }
            $fila = [
                'empresa_id' => $contexto->empresa,
                'secuencia' => 1 + (int) ($cabecera->secuencia ?? 0),
                'usuario_id' => $contexto->usuario,
                'sede_id' => $contexto->sede,
                'departamento_id' => $contexto->departamento,
                'fecha_hora' => $this->fecha($ahora),
                'retener_hasta' => $this->fecha($ahora->addDays($this->dias($contexto->empresa))),
                'modulo' => $modulo,
                'accion' => $accion->value,
                'entidad' => $entidad,
                'recurso_id' => $recurso,
                'correlacion' => $contexto->correlacion,
                'resultado' => $resultado->value,
                'motivo' => $motivo,
                'datos' => json_encode([
                    'antes' => $this->privacidad->valores($entidad, $antes),
                    'despues' => $this->privacidad->valores($entidad, $despues),
                    'contexto' => $tecnico,
                ], JSON_THROW_ON_ERROR),
                'huella_previa' => $cabecera->huella ?? self::CERO,
            ];
            $huella = $this->huella($fila);
            $this->eventos($contexto->empresa)->insert([...$fila, 'huella' => $huella]);
            $this->cabeceras($contexto->empresa)->updateOrInsert(['empresa_id' => $contexto->empresa], [
                'secuencia' => $fila['secuencia'],
                'huella' => $huella,
                'sello' => $this->sello('cabecera', $contexto->empresa, $fila['secuencia'], $huella),
            ]);

            return $fila['secuencia'];
        });
    }

    public function verificar(int $empresa): bool
    {
        return DB::transaction(function () use ($empresa) {
            $this->bloquear($empresa);

            return $this->cadenaValida($empresa);
        });
    }

    public function aplicarRetencion(int $empresa): int
    {
        return DB::transaction(function () use ($empresa) {
            $this->bloquear($empresa);
            if (! $this->cadenaValida($empresa)) {
                throw new RuntimeException('La retención se detuvo porque la cadena no supera la verificación.');
            }

            $ahora = $this->fecha(CarbonImmutable::now('UTC'));
            $vencidos = $this->eventos($empresa)->orderBy('secuencia')->limit(1000)->get(['secuencia', 'huella', 'retener_hasta'])
                ->takeUntil(fn ($evento) => $evento->retener_hasta > $ahora);
            if ($vencidos->isEmpty()) {
                return 0;
            }

            $ultimo = $vencidos->last();
            $fecha = $ahora;
            $secuencia = (int) $ultimo->secuencia;
            $previo = $this->cortes($empresa)->orderByDesc('secuencia')->value('sello') ?? self::CERO;
            $this->cortes($empresa)->insert([
                'empresa_id' => $empresa, 'secuencia' => $secuencia, 'huella' => $ultimo->huella,
                'fecha_hora' => $fecha, 'corte_previo' => $previo,
                'sello' => $this->sello('corte', $empresa, $secuencia, $ultimo->huella, $fecha, $previo),
            ]);
            $total = $this->eventos($empresa)->where('secuencia', '<=', $secuencia)->delete();
            $this->registrar(new ContextoAuditoria($empresa, null, null, null, (string) Str::uuid(), 'consola'),
                'auditoria', AccionAuditoria::Retencion, 'libro', $secuencia, 'retencion');

            return $total;
        });
    }

    public function dias(int $empresa): int
    {
        return max(30, min(3650, (int) (DB::table('auditoria_politicas')->where('empresa_id', $empresa)->value('dias')
            ?? config('auditoria.retencion_dias'))));
    }

    public function cambiarRetencion(ContextoAuditoria $contexto, int $dias): void
    {
        if ($dias < 30 || $dias > 3650) {
            throw new InvalidArgumentException('El plazo debe estar entre 30 y 3650 días.');
        }

        DB::transaction(function () use ($contexto, $dias) {
            $this->bloquear($contexto->empresa);
            $antes = $this->dias($contexto->empresa);
            DB::table('auditoria_politicas')->updateOrInsert(['empresa_id' => $contexto->empresa], ['dias' => $dias]);
            $this->registrar($contexto, 'auditoria', AccionAuditoria::Modificacion, 'retencion', $contexto->empresa,
                'retencion', ['dias' => $antes], ['dias' => $dias]);
        });
    }

    public function eventos(int $empresa): Builder
    {
        return DB::table('auditoria_eventos')->where('empresa_id', $empresa);
    }

    private function cadenaValida(int $empresa): bool
    {
        $secuencia = 0;
        $anterior = self::CERO;

        $previo = self::CERO;
        foreach ($this->cortes($empresa)->orderBy('secuencia')->cursor() as $corte) {
            $numero = (int) $corte->secuencia;
            if ($numero <= $secuencia || ! hash_equals($previo, $corte->corte_previo)
                || ! hash_equals($corte->sello, $this->sello('corte', $empresa, $numero, $corte->huella, $corte->fecha_hora, $previo))) {
                return false;
            }
            $secuencia = $numero;
            $anterior = $corte->huella;
            $previo = $corte->sello;
        }

        foreach ($this->eventos($empresa)->orderBy('secuencia')->cursor() as $evento) {
            if ((int) $evento->secuencia !== ++$secuencia || ! hash_equals($anterior, $evento->huella_previa)
                || ! hash_equals($evento->huella, $this->huella((array) $evento))) {
                return false;
            }
            $anterior = $evento->huella;
        }

        $cabecera = $this->cabeceras($empresa)->first();
        if (! $cabecera) {
            return $secuencia === 0;
        }

        return (int) $cabecera->secuencia === $secuencia && hash_equals($anterior, $cabecera->huella)
            && hash_equals($cabecera->sello, $this->sello('cabecera', $empresa, $secuencia, $anterior));
    }

    private function comprobarAmbito(ContextoAuditoria $contexto): void
    {
        if (($contexto->sede !== null && ! DB::table('sedes')->where('empresa_id', $contexto->empresa)->where('id', $contexto->sede)->exists())
            || ($contexto->departamento !== null && ! DB::table('departamentos')->where('empresa_id', $contexto->empresa)
                ->where('id', $contexto->departamento)->exists())) {
            throw new InvalidArgumentException('La sede o departamento pertenecen a otro ámbito de auditoría.');
        }
    }

    private function bloquear(int $empresa): void
    {
        $fila = DB::table('empresas')->where('id', $empresa)->lockForUpdate()->first(['id']);
        if (! $fila) {
            throw new InvalidArgumentException('Ámbito empresarial inexistente.');
        }
    }

    private function cabeceras(int $empresa): Builder
    {
        return DB::table('auditoria_cabeceras')->where('empresa_id', $empresa);
    }

    private function cortes(int $empresa): Builder
    {
        return DB::table('auditoria_cortes')->where('empresa_id', $empresa);
    }

    private function fecha(CarbonImmutable $fecha): string
    {
        return $fecha->format('Y-m-d H:i:s.u');
    }

    private function huella(array $fila): string
    {
        $valores = array_map(fn (string $campo) => $fila[$campo] === null ? null : (string) $fila[$campo], self::CAMPOS);

        return $this->firmar(['evento-v1', ...$valores]);
    }

    private function sello(string $tipo, int $empresa, int $secuencia, string $huella, ?string $fecha = null, ?string $previo = null): string
    {
        return $this->firmar(["{$tipo}-v1", $empresa, $secuencia, $huella, $fecha, $previo]);
    }

    private function firmar(array $valores): string
    {
        $clave = config('auditoria.clave') ?: config('app.key');
        if (! is_string($clave) || strlen(trim($clave)) < 32) {
            throw new RuntimeException('La clave de auditoría debe tener al menos 32 caracteres.');
        }

        return hash_hmac('sha256', json_encode($valores, JSON_THROW_ON_ERROR), $clave);
    }
}
