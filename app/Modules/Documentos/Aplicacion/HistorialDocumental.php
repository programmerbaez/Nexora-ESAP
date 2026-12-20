<?php

namespace App\Modules\Documentos\Aplicacion;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class HistorialDocumental
{
    public static function consulta(int $empresa): Builder
    {
        return DB::table('documentos_versiones')->where('empresa_id', $empresa);
    }

    public static function comprobar(stdClass $nodo, ?int $version): void
    {
        if ($nodo->blob_id && $version !== (int) $nodo->version) {
            throw ValidationException::withMessages(['version' => 'El archivo cambió. Actualiza el historial antes de guardar.']);
        }
    }

    public static function guardar(stdClass $nodo, int $autor, string $cambio): void
    {
        $empresa = $nodo->empresa_id;
        $nodos = DB::table('documentos_nodos')->where('empresa_id', $empresa);
        $ruta = [];
        for ($id = $nodo->padre_id; $id; $id = $padre->padre_id) {
            abort_if(isset($ruta[$id]), 409);
            $padre = (clone $nodos)->where('id', $id)->firstOrFail();
            $ruta[$id] = $padre->nombre;
        }
        $control = json_decode($nodo->control ?? '[]', true) + [
            'estado' => config('documentos.estados.0'), 'codigo' => null, 'desde' => null, 'hasta' => null,
            'responsable' => null, 'aprobadores' => [], 'revision' => null, 'periodo' => null, 'referencias' => [],
        ];
        $numero = $nodo->version + 1;
        $fecha = $numero === 1 ? ($nodo->updated_at ?? now()) : now();
        $actualizado = $nodos->where('id', $nodo->id)->where('version', $nodo->version)->update([
            'version' => $numero, 'control' => json_encode($control, JSON_THROW_ON_ERROR), 'updated_at' => $fecha,
        ]);
        abort_unless($actualizado, 409);
        self::consulta($empresa)->insert([
            'empresa_id' => $empresa, 'nodo_id' => $nodo->id, 'numero' => $numero, 'blob_id' => $nodo->blob_id,
            'sha256' => DB::table('documentos_blobs')->where('empresa_id', $empresa)->where('id', $nodo->blob_id)->value('sha256'),
            'autor_id' => $autor, 'fecha' => $fecha, 'cambio' => $cambio,
            'datos' => json_encode([
                'nombre' => $nodo->nombre, 'descripcion' => $nodo->descripcion, 'control' => $control,
                'etiquetas' => json_decode($nodo->etiquetas ?? '[]'), 'ruta' => array_reverse($ruta, true),
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    public static function registrar(AccesoDocumental $acceso, string $id, string $cambio): void
    {
        $pendientes = [$id];
        while ($pendientes) {
            $nodo = $acceso->consulta()->where('id', array_pop($pendientes))->firstOrFail();
            if ($nodo->blob_id) {
                self::guardar($nodo, $acceso->usuario(), $cambio);
            } else {
                foreach ($acceso->consulta()->where('padre_id', $nodo->id)->pluck('id') as $hijo) {
                    $pendientes[] = $hijo;
                }
            }
        }
    }

    public static function personas(AccesoDocumental $acceso): array
    {
        return $acceso->membresia->empresa->membresias()->activa()->with('usuario:id,name,email_verified_at')
            ->get()->filter(fn ($miembro) => $miembro->usuario?->hasVerifiedEmail())
            ->map(fn ($miembro) => $miembro->usuario->only('id', 'name'))->values()->all();
    }

    public static function listar(AccesoDocumental $acceso, string $id): array
    {
        $nodo = $acceso->exigir($id);
        abort_unless($nodo->blob_id, 404);
        $versiones = self::consulta($acceso->empresa())->where('nodo_id', $id)->join('users', 'users.id', '=', 'autor_id')
            ->orderByDesc('numero')->get(['numero', 'users.name as autor', 'fecha', 'cambio', 'sha256', 'datos'])
            ->map(function ($fila) use ($acceso) {
                $datos = json_decode($fila->datos, true);
                $fila->fecha = Carbon::parse($fila->fecha)->toISOString();
                unset($fila->datos);
                $ruta = [];
                foreach ($datos['ruta'] as $padre => $nombre) {
                    $carpeta = $acceso->nodo($padre);
                    $ruta[] = $acceso->administrador() || ($carpeta && $acceso->nivel($carpeta)) ? $nombre : '…';
                }
                $datos['ruta'] = '/'.implode('/', [...$ruta, $datos['nombre']]);

                return [...(array) $fila, ...$datos];
            });

        return ['versiones' => $versiones, 'estados' => config('documentos.estados'),
            'personas' => $acceso->nivel($nodo) === 'edicion' ? self::personas($acceso) : []];
    }

    public static function avisos(AccesoDocumental $acceso): array
    {
        $avisos = [];
        $hoy = today()->toDateString();
        $proximo = today()->addDays(7)->toDateString();
        $reciente = now()->subDays(7)->toDateTimeString();
        $consulta = DB::table('documentos_nodos as n')->where('n.empresa_id', $acceso->empresa())
            ->join('documentos_versiones as v', function ($join) {
                $join->on('v.empresa_id', 'n.empresa_id')->on('v.nodo_id', 'n.id')->on('v.numero', 'n.version');
            })->whereNull('n.eliminado_en')->select('n.*', 'v.fecha')->orderByDesc('v.fecha');
        foreach ($consulta->cursor() as $nodo) {
            $control = json_decode($nodo->control, true);
            $mensajes = [];
            if ($control['hasta'] && $control['hasta'] <= $proximo) {
                $mensajes[] = ($control['hasta'] < $hoy ? 'Venció el ' : 'Vence el ').$control['hasta'];
            }
            if ($control['revision'] && $control['revision'] <= $proximo) {
                $mensajes[] = 'Revisión: '.$control['revision'];
            } elseif ($control['estado'] === 'en revisión') {
                $mensajes[] = 'En revisión';
            }
            if ($nodo->version > 1 && $nodo->fecha >= $reciente) {
                $mensajes[] = 'Actualizado a v'.$nodo->version;
            }
            if ($mensajes && ($nivel = $acceso->nivel($nodo))) {
                $avisos[] = ['id' => $nodo->id, 'nombre' => $nodo->nombre, 'mensaje' => implode(' · ', $mensajes),
                    'editable' => $nivel === 'edicion', 'fecha' => Carbon::parse($nodo->fecha)->toISOString()];
            }
        }

        return $avisos;
    }
}
