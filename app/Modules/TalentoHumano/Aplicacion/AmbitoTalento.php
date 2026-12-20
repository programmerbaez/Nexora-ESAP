<?php

namespace App\Modules\TalentoHumano\Aplicacion;

use App\Core\Empresas\Aplicacion\PermisosModulo;
use App\Core\Empresas\Modelos\Membresia;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class AmbitoTalento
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

    public function tabla(string $tabla): Builder
    {
        return DB::table($tabla)->where('empresa_id', $this->empresa());
    }

    public function gestores(): bool
    {
        return in_array((new PermisosModulo($this->miembro))->rol('talento-humano'), ['administrador', 'supervisor'], true)
            && ($this->miembro->rol === 'administrador' || $this->miembro->cargo?->departamento_id !== null);
    }

    public function activo(): bool
    {
        return $this->miembro->revocada_en === null && $this->miembro->empresa->modulos()->where('clave', 'talento-humano')->exists();
    }

    public function propio(): ?stdClass
    {
        return $this->tabla('th_colaboradores')->where('user_id', $this->usuario())->whereNull('baja_en')->first();
    }

    public function acceso(): bool
    {
        return $this->activo() && ($this->gestores() || $this->propio() !== null
            || (new PermisosModulo($this->miembro))->permite('talento-humano', 'consultar', $this->miembro->cargo?->departamento_id));
    }

    public function cargos(): Builder
    {
        return $this->tabla('cargos')->when($this->miembro->rol !== 'administrador', fn ($q) => $q->where('departamento_id', $this->miembro->cargo?->departamento_id));
    }

    public function colaboradores(): Builder
    {
        return $this->tabla('th_colaboradores')->where(function (Builder $q) {
            $q->where('user_id', $this->usuario());
            if ($this->gestores()) {
                $q->orWhereIn('cargo_id', $this->cargos()->select('id'));
            }
        });
    }

    public function colaborador(int $id, bool $gestionar = false, bool $activo = true): stdClass
    {
        abort_unless($this->activo(), 403);
        $fila = $this->colaboradores()->where('id', $id)->firstOrFail();
        if ($gestionar) {
            $cargo = $this->cargos()->where('id', $fila->cargo_id)->firstOrFail();
            abort_unless($this->gestores() && (new PermisosModulo($this->miembro))->permite('talento-humano', 'editar', (int) $cargo->departamento_id), 403);
        }
        abort_if($activo && $fila->baja_en !== null, 422, 'El colaborador está retirado.');

        return $fila;
    }

    public function puedeExpediente(int $colaborador): bool
    {
        return $this->activo() && $this->colaboradores()->where('id', $colaborador)->exists();
    }

    public function operar(callable $accion): mixed
    {
        return DB::transaction(function () use ($accion) {
            DB::table('empresas')->where('id', $this->empresa())->lockForUpdate()->firstOrFail();
            $actual = $this->miembro->fresh();
            abort_unless($actual && $actual->revocada_en === null && $actual->usuario?->hasVerifiedEmail(), 404);
            $vigente = new self($actual);
            abort_unless($vigente->acceso(), 403);

            return $accion($vigente);
        });
    }
}
