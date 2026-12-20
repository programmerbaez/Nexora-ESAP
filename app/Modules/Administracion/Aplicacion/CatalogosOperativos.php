<?php

namespace App\Modules\Administracion\Aplicacion;

use App\Core\Auditoria\AccionAuditoria;
use App\Core\Auditoria\ContextoAuditoria;
use App\Core\Auditoria\RegistroAuditoria;
use Illuminate\Support\Facades\DB;

final class CatalogosOperativos
{
    public const TABLAS = ['proveedores' => 'adm_proveedores', 'unidades' => 'adm_unidades', 'articulos' => 'adm_articulos', 'almacenes' => 'inv_almacenes'];

    public function __construct(private readonly RegistroAuditoria $auditoria) {}

    public function guardar(AmbitoOperativo $ambito, ContextoAuditoria $contexto, string $catalogo, array $datos, ?int $id = null): int
    {
        return $ambito->operar(function (AmbitoOperativo $vigente) use ($contexto, $catalogo, $datos, $id) {
            abort_unless($vigente->catalogos(), 403);
            $tabla = self::TABLAS[$catalogo];
            $consulta = $vigente->tabla($tabla);
            $previo = $id === null ? null : (clone $consulta)->where('id', $id)->firstOrFail();
            $datos['codigo'] = mb_strtoupper(trim($datos['codigo']));
            abort_if((clone $consulta)->where('codigo', $datos['codigo'])->when($id !== null, fn ($q) => $q->where('id', '!=', $id))->exists(), 422, 'El código ya existe.');
            if ($catalogo === 'proveedores') {
                abort_if((clone $consulta)->where('identificacion', $datos['identificacion'])->when($id !== null, fn ($q) => $q->where('id', '!=', $id))->exists(), 422, 'La identificación ya existe.');
            }
            if ($catalogo === 'articulos') {
                $vigente->tabla('adm_unidades')->where('id', $datos['unidad_id'])->where('activo', true)->firstOrFail();
                abort_if($previo && (int) $previo->unidad_id !== (int) $datos['unidad_id'], 422, 'La unidad de un artículo no puede cambiar.');
            }
            if ($catalogo === 'unidades') {
                abort_if($previo && (int) $previo->decimales !== (int) $datos['decimales'], 422, 'La precisión de una unidad es inmutable.');
            }
            if ($catalogo === 'almacenes') {
                $vigente->miembro->empresa->departamentos()->findOrFail($datos['departamento_id']);
                abort_if($previo && (int) $previo->departamento_id !== (int) $datos['departamento_id'], 422, 'El departamento de un almacén es inmutable.');
            }
            if ($id === null) {
                $id = DB::table($tabla)->insertGetId(['empresa_id' => $vigente->empresa(), ...$datos, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                $consulta->where('id', $id)->update([...$datos, 'updated_at' => now()]);
            }
            $this->auditoria->registrar($contexto, 'administracion', $previo ? AccionAuditoria::Modificacion : AccionAuditoria::Creacion, 'catalogo-operativo', $id, 'administracion',
                $previo ? ['activo' => (bool) $previo->activo] : [], ['activo' => (bool) $datos['activo']]);

            return $id;
        });
    }
}
