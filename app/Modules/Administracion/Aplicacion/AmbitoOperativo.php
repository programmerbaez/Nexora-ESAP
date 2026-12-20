<?php

namespace App\Modules\Administracion\Aplicacion;

use App\Core\Empresas\Aplicacion\PermisosModulo;
use App\Core\Empresas\Modelos\Membresia;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class AmbitoOperativo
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

    public function permite(string $modulo, string $accion, ?int $departamento = null): bool
    {
        return (new PermisosModulo($this->miembro))->permite($modulo, $accion, $departamento ?? $this->miembro->cargo?->departamento_id);
    }

    public function acceso(): bool
    {
        return $this->permite('administracion', 'consultar') || $this->permite('compras', 'consultar') || $this->permite('inventarios', 'consultar');
    }

    public function catalogos(): bool
    {
        return $this->miembro->rol === 'administrador' && $this->permite('administracion', 'editar');
    }

    public function almacenes(): Builder
    {
        return $this->tabla('inv_almacenes')->when($this->miembro->rol !== 'administrador', fn ($consulta) => $consulta->where('departamento_id', $this->miembro->cargo?->departamento_id));
    }

    public function almacen(int $id, string $modulo, string $accion, bool $activo = true): stdClass
    {
        $fila = $this->almacenes()->where('id', $id)->firstOrFail();
        abort_unless($this->permite($modulo, $accion, (int) $fila->departamento_id), 403);
        abort_if($activo && ! $fila->activo, 422, 'El almacén está inactivo.');

        return $fila;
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
