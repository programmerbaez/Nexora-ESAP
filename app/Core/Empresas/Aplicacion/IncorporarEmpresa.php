<?php

namespace App\Core\Empresas\Aplicacion;

use App\Core\Empresas\Modelos\Empresa;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class IncorporarEmpresa
{
    public function ejecutar(array $datos, ?User $administrador): Empresa
    {
        return DB::transaction(function () use ($datos, $administrador) {
            $empresa = Empresa::create([...$datos['empresa'], 'configuracion_documental' => $datos['documentos']]);
            $plantas = [];
            foreach ($datos['sedes'] as $sedeDatos) {
                $sede = $empresa->sedes()->create(Arr::except($sedeDatos, ['plantas']));
                foreach ($sedeDatos['plantas'] ?? [] as $plantaDatos) {
                    $planta = $empresa->plantas()->create([...$plantaDatos, 'sede_id' => $sede->id]);
                    $plantas[$planta->codigo] = $planta->id;
                }
            }

            foreach ($datos['departamentos'] as $indice => $departamento) {
                $planta = $plantas[$departamento['planta_codigo']] ?? null;
                if ($planta === null) {
                    throw ValidationException::withMessages(["departamentos.{$indice}.planta_codigo" => 'Selecciona una de las plantas incorporadas.']);
                }
                $empresa->departamentos()->create([...Arr::except($departamento, ['planta_codigo']), 'planta_id' => $planta]);
            }

            $empresa->modulos()->createMany(array_map(fn (string $clave) => ['clave' => $clave], $datos['modulos']));
            if ($administrador) {
                $empresa->membresias()->create(['user_id' => $administrador->id, 'rol' => 'administrador']);
            }

            return $empresa;
        });
    }
}
