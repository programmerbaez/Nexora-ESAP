<?php

namespace App\Modules\Documentos\Aplicacion;

use App\Core\Empresas\Modelos\Membresia;
use App\Modules\TalentoHumano\Aplicacion\AmbitoTalento;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class AccesoDocumental
{
    private array $nodos = [];

    private array $permisos;

    public function __construct(public readonly Membresia $membresia)
    {
        $this->permisos = DB::table('documentos_permisos')->where('empresa_id', $this->empresa())
            ->where('user_id', $this->usuario())->pluck('nivel', 'nodo_id')->all();
    }

    public function empresa(): int
    {
        return $this->membresia->empresa_id;
    }

    public function usuario(): int
    {
        return $this->membresia->user_id;
    }

    public function administrador(): bool
    {
        return $this->membresia->rol === 'administrador';
    }

    public function consulta(): Builder
    {
        return DB::table('documentos_nodos')->where('empresa_id', $this->empresa());
    }

    public function recientes(): Builder
    {
        $persona = DB::table('documentos_personales')->where('empresa_id', $this->empresa())
            ->where('user_id', $this->usuario())->whereNotNull('accedido_en');

        return $this->consulta()->whereNull('eliminado_en')->whereIn('id', (clone $persona)->select('nodo_id'))
            ->addSelect('documentos_nodos.*')
            ->selectSub($persona->whereColumn('nodo_id', 'documentos_nodos.id')->select('accedido_en'), 'accedido_en')
            ->orderByDesc('accedido_en')->orderBy('id');
    }

    public function nodo(string $id): ?stdClass
    {
        if (! array_key_exists($id, $this->nodos)) {
            $this->nodos[$id] = $this->consulta()->where('id', $id)->first();
        }

        return $this->nodos[$id];
    }

    public function recordar(stdClass $nodo): void
    {
        $this->nodos[$nodo->id] = $nodo;
    }

    /** @return list<stdClass> */
    public function ascendencia(stdClass $nodo): array
    {
        $ruta = [];
        $vistos = [];
        for ($actual = $nodo; $actual; $actual = $actual->padre_id ? $this->nodo($actual->padre_id) : null) {
            abort_if(isset($vistos[$actual->id]), 409, 'La jerarquía documental es inválida.');
            $vistos[$actual->id] = true;
            $ruta[] = $actual;
        }

        return $ruta;
    }

    public function nivel(stdClass $nodo, bool $papelera = false): ?string
    {
        $expediente = $this->expediente($nodo->id);
        if ($expediente !== null && ! (new AmbitoTalento($this->membresia))->puedeExpediente($expediente)) {
            return null;
        }
        $nivel = $this->administrador() ? 'edicion' : null;
        foreach ($this->ascendencia($nodo) as $parte) {
            if ($parte->eliminado_en !== null && (! $papelera || $nodo->id !== $parte->id)) {
                return null;
            }
            if ($nivel === null && isset($this->permisos[$parte->id])) {
                $nivel = $this->permisos[$parte->id];
            }
        }

        return in_array($nivel, ['lectura', 'edicion'], true) ? $nivel : null;
    }

    public function expediente(string $id): ?int
    {
        $colaborador = DB::table('th_expedientes')->where(['empresa_id' => $this->empresa(), 'documento_id' => $id])->value('colaborador_id');

        return $colaborador === null ? null : (int) $colaborador;
    }

    public function exigir(string $id, bool $editar = false, bool $papelera = false): stdClass
    {
        $nodo = $this->nodo($id);
        $nivel = $nodo ? $this->nivel($nodo, $papelera) : null;
        abort_unless($nivel !== null, 404);
        abort_if($editar && $nivel !== 'edicion', 403);

        return $nodo;
    }

    public function carpeta(?string $id, bool $editar = false): ?stdClass
    {
        if ($id === null) {
            abort_if($editar && ! $this->administrador(), 403);

            return null;
        }

        $nodo = $this->exigir($id, $editar);
        abort_if($nodo->blob_id !== null, 422, 'Selecciona una carpeta como destino.');

        return $nodo;
    }
}
