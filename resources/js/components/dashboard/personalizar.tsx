import { useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, SlidersHorizontal } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Ventana } from '@/components/ui/dialog';
import type { PreferenciasDashboard } from './tipos';

export function PersonalizarDashboard({ empresa, widgets, orden, ocultos }: PreferenciasDashboard & { empresa: number; widgets: Record<string, string> }) {
    const [abierto, cambiarAbierto] = useState(false);
    const formulario = useForm({ empresa_id: empresa, orden, ocultos });
    const mover = (posicion: number, nuevo: number) => {
        const copia = [...formulario.data.orden];
        [copia[posicion], copia[nuevo]] = [copia[nuevo], copia[posicion]];
        formulario.setData('orden', copia);
    };

    return <Ventana titulo="Personalizar widgets" descripcion="Ordena y selecciona los widgets que quieres ver en esta empresa."
        abierto={abierto} alCambiar={valor => {
            if (valor) formulario.setData({ empresa_id: empresa, orden, ocultos });
            cambiarAbierto(valor);
        }} posicion="derecha"
        disparador={<Button variante="secundario"><SlidersHorizontal aria-hidden="true" /> Personalizar</Button>}>
        <form onSubmit={evento => {
            evento.preventDefault();
            formulario.patch('/dashboard/preferencias', { preserveScroll: true, onSuccess: () => cambiarAbierto(false) });
        }}>
            <ul className="divide-y">
                {formulario.data.orden.map((clave, indice) => <li key={clave} className="flex flex-wrap items-center justify-between gap-2 py-2">
                    <label className="inline-flex min-h-10 items-center gap-2 text-sm font-semibold">
                        <input type="checkbox" className="size-4 accent-primary" checked={!formulario.data.ocultos.includes(clave)}
                            onChange={evento => formulario.setData('ocultos', evento.target.checked ? formulario.data.ocultos.filter(item => item !== clave) : [...formulario.data.ocultos, clave])} />
                        {widgets[clave]}
                    </label>
                    <div className="flex gap-1">
                        <Button variante="discreto" icono disabled={indice === 0} aria-label={`Subir ${widgets[clave]}`} onClick={() => mover(indice, indice - 1)}><ArrowUp aria-hidden="true" /></Button>
                        <Button variante="discreto" icono disabled={indice === formulario.data.orden.length - 1} aria-label={`Bajar ${widgets[clave]}`} onClick={() => mover(indice, indice + 1)}><ArrowDown aria-hidden="true" /></Button>
                    </div>
                </li>)}
            </ul>
            {!!Object.keys(formulario.errors).length && <p role="alert" className="mt-3 text-sm text-destructive">Las opciones cambiaron. Cierra el panel y vuelve a abrirlo.</p>}
            <div className="mt-4 flex flex-wrap gap-2 border-t pt-4">
                <Button type="submit" disabled={formulario.processing}>Guardar disposición</Button>
                <Button variante="secundario" onClick={() => formulario.setData({ empresa_id: empresa, orden: Object.keys(widgets), ocultos: [] })}>Restablecer</Button>
            </div>
        </form>
    </Ventana>;
}
