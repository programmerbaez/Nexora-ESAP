import { useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Field, Input, Select, Textarea } from '@/components/ui/field';
import { estados, type EstadoRegistro, type Registro } from './registros';

export type DatosFormulario = Omit<Registro, 'id' | 'fecha'>;

export function FormularioRegistro({ alGuardar, alCancelar }: {
    alGuardar: (datos: DatosFormulario) => void;
    alCancelar?: () => void;
}) {
    const [error, cambiarError] = useState('');

    function enviar(evento: FormEvent<HTMLFormElement>) {
        evento.preventDefault();
        const formulario = evento.currentTarget;
        const datos = new FormData(formulario);
        const nombre = String(datos.get('nombre')).trim();
        if (!nombre) {
            cambiarError('Escribe el nombre del registro.');
            formulario.querySelector<HTMLInputElement>('[name="nombre"]')?.focus();
            return;
        }
        cambiarError('');
        alGuardar({
            nombre,
            categoria: String(datos.get('categoria')),
            estado: String(datos.get('estado')) as EstadoRegistro,
            notas: String(datos.get('notas')).trim(),
        });
        formulario.reset();
    }

    return <form className="grid gap-4" onSubmit={enviar} noValidate>
        <Field etiqueta="Nombre del registro" error={error}>
            {atributos => <Input {...atributos} name="nombre" placeholder="Ej. Guía de recepción" required maxLength={80} onChange={() => error && cambiarError('')} />}
        </Field>
        <div className="grid gap-4 sm:grid-cols-2">
            <Field etiqueta="Categoría">
                {atributos => <Select {...atributos} name="categoria">
                    <option>Documento</option><option>Formulario</option><option>Plantilla</option>
                </Select>}
            </Field>
            <Field etiqueta="Estado inicial">
                {atributos => <Select {...atributos} name="estado" defaultValue="borrador">
                    {Object.entries(estados).map(([id, { etiqueta }]) => <option key={id} value={id}>{etiqueta}</option>)}
                </Select>}
            </Field>
        </div>
        <Field etiqueta="Notas (opcional)">
            {atributos => <Textarea {...atributos} name="notas" placeholder="Agrega detalles del registro" maxLength={500} />}
        </Field>
        <div className="flex flex-wrap justify-end gap-2">
            {alCancelar && <Button variante="secundario" onClick={alCancelar}>Cancelar</Button>}
            <Button type="submit">Guardar registro</Button>
        </div>
    </form>;
}
