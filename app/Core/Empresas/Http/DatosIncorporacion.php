<?php

namespace App\Core\Empresas\Http;

use App\Core\Empresas\Modelos\Empresa;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

final class DatosIncorporacion extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('incorporar', Empresa::class);
    }

    public function rules(): array
    {
        return [
            'empresa' => ['required', 'array:nombre,razon_social,identificacion_tributaria,pais,moneda,zona_horaria,idioma,correo_institucional'],
            'empresa.nombre' => ['required', 'string', 'max:160'],
            'empresa.razon_social' => ['required', 'string', 'max:160'],
            'empresa.identificacion_tributaria' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9]+$/', Rule::unique('empresas', 'identificacion_tributaria')->where('pais', is_string($this->input('empresa.pais')) ? $this->input('empresa.pais') : '')],
            'empresa.pais' => ['required', Rule::in(array_keys(config('empresas.paises')))],
            'empresa.moneda' => ['required', Rule::in(array_keys(config('empresas.monedas')))],
            'empresa.zona_horaria' => ['required', 'string', 'max:64', 'timezone'],
            'empresa.idioma' => ['required', Rule::in(array_keys(config('empresas.idiomas')))],
            'empresa.correo_institucional' => ['nullable', 'email', 'max:254'],
            'sedes' => ['required', 'array', 'max:25'],
            'sedes.*' => ['required', 'array:codigo,nombre,ciudad,direccion,plantas'],
            'sedes.*.codigo' => ['required', 'distinct', 'regex:/^[A-Z0-9-]{1,24}$/'],
            'sedes.*.nombre' => ['required', 'string', 'max:120'],
            'sedes.*.ciudad' => ['required', 'string', 'max:100'],
            'sedes.*.direccion' => ['nullable', 'string', 'max:180'],
            'sedes.*.plantas' => ['required', 'array', 'max:20'],
            'sedes.*.plantas.*' => ['required', 'array:codigo,nombre'],
            'sedes.*.plantas.*.codigo' => ['required', 'distinct', 'regex:/^[A-Z0-9-]{1,24}$/'],
            'sedes.*.plantas.*.nombre' => ['required', 'string', 'max:120'],
            'departamentos' => ['required', 'array', 'max:100'],
            'departamentos.*' => ['required', 'array:codigo,nombre,planta_codigo'],
            'departamentos.*.codigo' => ['required', 'distinct', 'regex:/^[A-Z0-9-]{1,24}$/'],
            'departamentos.*.nombre' => ['required', 'string', 'max:120'],
            'departamentos.*.planta_codigo' => ['required', 'regex:/^[A-Z0-9-]{1,24}$/'],
            'logo' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048', 'dimensions:max_width=2048,max_height=2048'],
            'administrador' => ['required', 'email', 'max:254'],
            'modulos' => ['present', 'array', 'max:10'],
            'modulos.*' => ['required', 'distinct', Rule::in(array_keys(config('empresas.modulos')))],
            'documentos' => ['required', 'array:prefijo,retencion_dias,carpetas'],
            'documentos.prefijo' => ['required', 'regex:/^[A-Z0-9-]{1,16}$/'],
            'documentos.retencion_dias' => ['required', 'integer', 'between:1,36500'],
            'documentos.carpetas' => ['required', 'array', 'max:12'],
            'documentos.carpetas.*' => ['required', 'string', 'distinct:ignore_case', 'max:60', 'regex:/^[\pL\pN][\pL\pN _-]*$/u'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $datos = $this->all();

        array_walk_recursive($datos, static function (&$valor, $clave): void {
            if (is_string($valor) && in_array($clave, ['codigo', 'planta_codigo', 'prefijo'], true)) {
                $valor = strtoupper(trim($valor));
            }
            if (is_string($valor) && $clave === 'identificacion_tributaria') {
                $valor = strtoupper(preg_replace('/[ .-]/', '', $valor));
            }
        });

        if (is_string($datos['administrador'] ?? null)) {
            $datos['administrador'] = mb_strtolower(trim($datos['administrador']));
        }

        $this->mergeIfMissing(['modulos' => []]);
        $this->merge(Arr::except($datos, ['logo']));
    }
}
