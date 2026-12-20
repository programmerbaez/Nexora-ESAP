<?php

namespace App\Modules\Mensajeria\Aplicacion;

use App\Core\Empresas\Modelos\Membresia;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

final class AmbitoComunicaciones
{
    public function __construct(public readonly Membresia $miembro) {}

    public function empresa(): int
    {
        return $this->miembro->empresa_id;
    }

    public function usuario(): int
    {
        return $this->miembro->user_id;
    }

    public function admin(): bool
    {
        return $this->miembro->rol === 'administrador';
    }

    public function tabla(string $tabla): Builder
    {
        return DB::table($tabla)->where('empresa_id', $this->empresa());
    }

    public function personas(): Collection
    {
        return $this->miembro->empresa->membresias()->activa()->with(['usuario:id,name,email_verified_at', 'cargo.departamento.planta'])
            ->get()->filter(fn ($persona) => $persona->usuario?->hasVerifiedEmail())->keyBy('user_id');
    }

    public function persona(int $id): Membresia
    {
        $persona = $this->personas()->get($id);
        abort_unless($persona, 404);

        return $persona;
    }

    public static function permite(Membresia $miembro, ?int $sede, ?int $departamento): bool
    {
        if ($miembro->rol === 'administrador') {
            return true;
        }
        $area = $miembro->cargo?->departamento;

        return ($sede === null || (int) $area?->planta?->sede_id === $sede)
            && ($departamento === null || (int) $area?->id === $departamento);
    }

    public function alcance(array $datos): array
    {
        abort_unless($this->admin(), 403);
        $sede = isset($datos['sede_id']) ? (int) $datos['sede_id'] : null;
        $departamento = isset($datos['departamento_id']) ? (int) $datos['departamento_id'] : null;
        if ($sede !== null) {
            $this->miembro->empresa->sedes()->findOrFail($sede);
        }
        if ($departamento !== null) {
            $area = $this->miembro->empresa->departamentos()->findOrFail($departamento);
            $sedeArea = (int) $area->planta->sede_id;
            abort_if($sede !== null && $sede !== $sedeArea, 422);
            $sede = $sedeArea;
        }

        return ['sede_id' => $sede, 'departamento_id' => $departamento];
    }

    public function conversacion(int $id): stdClass
    {
        $fila = $this->tabla('com_conversaciones')->where('id', $id)->firstOrFail();
        abort_unless($this->tabla('com_miembros')->where(['conversacion_id' => $id, 'user_id' => $this->usuario()])->exists()
            && self::permite($this->miembro, $fila->sede_id, $fila->departamento_id), 404);

        return $fila;
    }

    public function anuncio(int $id): stdClass
    {
        $fila = $this->tabla('com_anuncios')->where('id', $id)->firstOrFail();
        abort_unless($this->tabla('com_destinatarios')->where(['anuncio_id' => $id, 'user_id' => $this->usuario()])->exists()
            && self::permite($this->miembro, $fila->sede_id, $fila->departamento_id), 404);

        return $fila;
    }

    public function accesoAprobacion(stdClass $solicitud): bool
    {
        if ((int) $solicitud->autor_id === $this->usuario()) {
            return true;
        }
        $plantilla = $this->tabla('apr_plantillas')->where('id', $solicitud->plantilla_id)->first();

        return $plantilla && in_array($this->usuario(), json_decode($plantilla->pasos, true), true);
    }

    public function operar(callable $accion): mixed
    {
        return DB::transaction(function () use ($accion) {
            DB::table('empresas')->where('id', $this->empresa())->lockForUpdate()->firstOrFail();
            $actual = $this->miembro->fresh();
            abort_unless($actual && $actual->revocada_en === null && $actual->usuario?->hasVerifiedEmail(), 404);

            return $accion(new self($actual));
        });
    }
}
