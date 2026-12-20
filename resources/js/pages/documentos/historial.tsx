import { router } from '@inertiajs/react';
import { History } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Ventana } from '@/components/ui/dialog';
import { Field, Input, Select, Textarea } from '@/components/ui/field';

type Control = {
    estado: string; codigo: string | null; desde: string | null; hasta: string | null;
    responsable: number | null; aprobadores: number[]; revision: string | null; periodo: number | null; referencias: string[];
};
type Version = {
    numero: number; autor: string; fecha: string; cambio: string; ruta: string; nombre: string;
    descripcion: string | null; etiquetas: string[]; sha256: string; control: Control;
};
type Datos = { versiones: Version[]; estados: string[]; personas: { id: number; name: string }[] };
type Accion = 'Subir revisión' | 'Registrar revisión' | 'Editar control' | 'Restaurar contenido';
type Props = { url: string; nombre: string; editable: boolean };

async function consultar<T>(url: string, signal: AbortSignal): Promise<T> {
    const respuesta = await fetch(url, { signal, headers: { Accept: 'application/json' }, cache: 'no-store' });
    if (!respuesta.ok) throw new Error();
    return respuesta.json();
}

function metadatos(v: Version, personas: Datos['personas']) {
    const c = v.control;
    const persona = (id: number) => personas.find(p => p.id === id)?.name ?? `Persona ${id}`;
    return {
        Nombre: v.nombre, Ruta: v.ruta, Descripción: v.descripcion, Etiquetas: v.etiquetas.join(', '),
        Estado: c.estado, Código: c.codigo, 'Vigente desde': c.desde, 'Vigente hasta': c.hasta,
        Responsable: c.responsable === null ? null : persona(c.responsable), Aprobadores: c.aprobadores.map(persona).join(', '),
        'Próxima revisión': c.revision, 'Periodo (días)': c.periodo, Referencias: c.referencias.join('\n'), 'SHA-256': v.sha256,
    };
}

function Textos({ url, antes, despues }: { url: string; antes: number; despues: number }) {
    const [textos, guardar] = useState<(string | null)[]>([]);
    const [error, fallar] = useState(false);
    useEffect(() => {
        const solicitud = new AbortController();
        Promise.all([antes, despues].map(numero => consultar<{ texto: string | null }>(`${url}/${numero}/texto`, solicitud.signal)))
            .then(datos => guardar(datos.map(d => d.texto)))
            .catch(() => { if (!solicitud.signal.aborted) fallar(true); });
        return () => solicitud.abort();
    }, [url, antes, despues]);
    if (error) return <p role="alert">No se pudo consultar el texto de las versiones.</p>;
    if (!textos.length) return <p role="status">Consultando el texto…</p>;
    const [a, b] = textos;
    if (a === null || b === null) return <p role="status">La comparación de texto no está disponible para estas versiones.</p>;
    if (a === b) return <p role="status">El texto es idéntico.</p>;
    const lineas = [a.split('\n'), b.split('\n')];
    const [x, y] = lineas;
    let inicio = 0;
    let final = 0;
    const limite = Math.min(x.length, y.length);
    while (inicio < limite && x[inicio] === y[inicio]) inicio++;
    while (final < limite - inicio && x.at(-1 - final) === y.at(-1 - final)) final++;
    return <>
        <p role="status">Texto distinto desde la línea {inicio + 1}. Se omiten las líneas iguales al inicio y al final.</p>
        {lineas.map((lista, i) => <div key={i}>
            <h4 className="mb-1 font-semibold">Versión {i ? despues : antes}</h4>
            <pre tabIndex={0} className="max-h-48 overflow-auto rounded-control bg-muted p-3 text-xs whitespace-pre-wrap">
                {lista.length === inicio + final ? 'Sin líneas en este tramo' : lista.slice(inicio, lista.length - final).join('\n') + '\n'}
            </pre>
        </div>)}
    </>;
}

function Comparacion({ url, datos }: { url: string; datos: Datos }) {
    const { versiones, personas } = datos;
    const [antes, elegirAntes] = useState(versiones[1]);
    const [despues, elegirDespues] = useState(versiones[0]);
    const a = metadatos(antes, personas);
    const b = metadatos(despues, personas);
    const cambios = (Object.keys(a) as (keyof typeof a)[]).filter(campo => a[campo] !== b[campo]);
    const opciones = versiones.map(v => <option key={v.numero} value={v.numero}>Versión {v.numero}</option>);
    return <section className="grid gap-3 text-sm" aria-label="Comparar versiones">
        <div className="grid grid-cols-2 gap-3">
            <Field etiqueta="Desde">{p => <Select {...p} value={antes.numero} onChange={e => elegirAntes(versiones[e.target.selectedIndex])}>{opciones}</Select>}</Field>
            <Field etiqueta="Hasta">{p => <Select {...p} value={despues.numero} onChange={e => elegirDespues(versiones[e.target.selectedIndex])}>{opciones}</Select>}</Field>
        </div>
        {antes.numero === despues.numero ? <p role="status">Selecciona dos versiones distintas.</p> : <>
            {cambios.length ? <table className="w-full table-fixed text-left whitespace-pre-wrap">
                <caption className="pb-2 text-left font-semibold">Metadatos modificados</caption>
                <thead><tr><th>Campo</th><th>Versión {antes.numero}</th><th>Versión {despues.numero}</th></tr></thead>
                <tbody>{cambios.map(campo => <tr key={campo} className="border-t align-top">
                    <th scope="row" className="py-2 pr-2 font-medium">{campo}</th><td className="py-2 pr-2">{a[campo] || '—'}</td><td className="py-2">{b[campo] || '—'}</td>
                </tr>)}</tbody>
            </table> : <p role="status">Los metadatos coinciden.</p>}
            <h3 className="border-t pt-3 font-semibold">Contenido</h3>
            {antes.sha256 === despues.sha256 ? <p>El contenido es idéntico.</p> :
                <Textos key={`${antes.numero}-${despues.numero}`} url={url} antes={antes.numero} despues={despues.numero} />}
        </>}
    </section>;
}

function CamposControl({ datos }: { datos: Datos }) {
    const c = datos.versiones[0].control;
    const personas = [...datos.personas];
    for (const id of [c.responsable, ...c.aprobadores]) {
        if (id !== null && !personas.some(p => p.id === id)) personas.push({ id, name: `Persona ${id} (no disponible)` });
    }
    return <>
        <Field etiqueta="Estado">{p => <Select {...p} name="estado" required defaultValue={c.estado}>
            {datos.estados.map(estado => <option key={estado}>{estado}</option>)}
        </Select>}</Field>
        <Field etiqueta="Código">{p => <Input {...p} name="codigo" defaultValue={c.codigo ?? ''} />}</Field>
        <div className="grid gap-3 sm:grid-cols-2">
            <Field etiqueta="Vigente desde">{p => <Input {...p} type="date" name="desde" defaultValue={c.desde ?? ''} />}</Field>
            <Field etiqueta="Vigente hasta">{p => <Input {...p} type="date" name="hasta" defaultValue={c.hasta ?? ''} />}</Field>
        </div>
        <Field etiqueta="Responsable">{p => <Select {...p} name="responsable" defaultValue={c.responsable ?? ''}>
            <option value="">Sin asignar</option>
            {personas.map(persona => <option key={persona.id} value={persona.id}>{persona.name}</option>)}
        </Select>}</Field>
        <fieldset><legend className="mb-1 font-semibold">Aprobadores</legend>
            <div className="max-h-36 overflow-auto rounded-control border p-2">
                {!personas.length && <p>No hay personas disponibles.</p>}
                {personas.map(persona => <label key={persona.id} className="flex min-h-9 items-center gap-2">
                    <input type="checkbox" name="aprobadores" value={persona.id} defaultChecked={c.aprobadores.includes(persona.id)} />{persona.name}
                </label>)}
            </div>
        </fieldset>
        <Field etiqueta="Próxima revisión">{p => <Input {...p} type="date" name="revision" defaultValue={c.revision ?? ''} />}</Field>
        <Field etiqueta="Periodo entre revisiones (días)">{p => <Input {...p} type="number" min={1} name="periodo" defaultValue={c.periodo ?? ''} />}</Field>
        <Field etiqueta="Referencias" ayuda="Escribe una referencia por línea.">{p => <Textarea {...p} name="referencias" defaultValue={c.referencias.join('\n')} />}</Field>
    </>;
}

function Revision({ url, datos, accion, restaurar, terminar }: {
    url: string; datos: Datos; accion: Accion; restaurar?: number; terminar: () => void;
}) {
    const [procesando, procesar] = useState(false);
    const [errores, indicar] = useState<Record<string, string>>({});
    const periodo = datos.versiones[0].control.periodo;
    const confirmar = accion === 'Registrar revisión' ? accion : accion === 'Restaurar contenido' ? 'Confirmar restauración' : 'Guardar nueva versión';
    function guardar(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        const campos = new FormData(e.currentTarget);
        const leer = (nombre: string) => String(campos.get(nombre) ?? '').trim();
        const control: Control | undefined = accion === 'Editar control' ? {
            estado: leer('estado'), codigo: leer('codigo') || null, desde: leer('desde') || null, hasta: leer('hasta') || null,
            responsable: Number(leer('responsable')) || null, aprobadores: campos.getAll('aprobadores').map(Number),
            revision: leer('revision') || null, periodo: Number(leer('periodo')) || null,
            referencias: leer('referencias').split('\n').map(valor => valor.trim()).filter(Boolean),
        } : undefined;
        const archivo = campos.get('archivo');
        procesar(true);
        indicar({});
        router.post(url, {
            version: datos.versiones[0].numero, cambio: leer('cambio'),
            ...(accion === 'Registrar revisión' ? { revisado: true } : control ? { control } : archivo instanceof File ? { archivo } : { restaurar }),
        }, { preserveScroll: true, onError: indicar, onSuccess: terminar, onFinish: () => procesar(false) });
    }
    return <form onSubmit={guardar} className="grid gap-4 text-sm">
        {accion === 'Registrar revisión' && <p>La próxima revisión se programará a {periodo} {periodo === 1 ? 'día' : 'días'} desde hoy.</p>}
        {accion === 'Restaurar contenido' && <p>Se creará una versión con el contenido de la versión {restaurar}. Se conservarán los metadatos y el control actuales.</p>}
        {accion === 'Subir revisión' && <Field etiqueta="Nuevo archivo">{p => <Input {...p} name="archivo" type="file" required />}</Field>}
        {accion === 'Editar control' && <CamposControl datos={datos} />}
        <Field etiqueta="Motivo del cambio">{p => <Textarea {...p} name="cambio" required aria-invalid={!!errores.cambio} />}</Field>
        {Object.keys(errores).length > 0 && <ul role="alert" className="text-destructive">{Object.entries(errores).map(([campo, mensaje]) =>
            <li key={campo}>{mensaje}</li>)}</ul>}
        <Button type="submit" disabled={procesando}>{procesando ? 'Guardando…' : confirmar}</Button>
    </form>;
}

function Panel({ url, editable, terminar }: Omit<Props, 'nombre'> & { terminar: () => void }) {
    const [datos, guardar] = useState<Datos>();
    const [error, fallar] = useState(false);
    const [modo, cambiar] = useState<{ accion: Accion | 'Comparar'; restaurar?: number }>();
    const inicio = useRef<HTMLHeadingElement>(null);
    useEffect(() => { inicio.current?.focus(); }, [modo, datos]);
    useEffect(() => {
        const solicitud = new AbortController();
        consultar<Datos>(url, solicitud.signal).then(guardar).catch(() => { if (!solicitud.signal.aborted) fallar(true); });
        return () => solicitud.abort();
    }, [url]);
    if (error) return <p role="alert">No se pudo consultar el historial. Cierra la ventana y vuelve a intentarlo.</p>;
    if (!datos) return <p role="status">Cargando historial…</p>;
    const { versiones, personas } = datos;
    if (!versiones.length) return <p role="status">No hay versiones disponibles.</p>;
    if (modo) return <div className="grid gap-3">
        <h3 tabIndex={-1} ref={inicio} className="font-semibold">{modo.accion === 'Comparar' ? 'Comparar versiones' : modo.accion}</h3>
        <Button variante="secundario" className="justify-self-start" onClick={() => cambiar(undefined)}>Volver al historial</Button>
        {modo.accion === 'Comparar' ? <Comparacion url={url} datos={datos} /> :
            <Revision url={url} datos={datos} accion={modo.accion} restaurar={modo.restaurar} terminar={terminar} />}
    </div>;
    return <>
        <h3 tabIndex={-1} ref={inicio} className="mb-3 font-semibold">Versión actual: {versiones[0].numero}</h3>
        <div className="flex flex-wrap gap-2">
            {editable && <>
                <Button onClick={() => cambiar({ accion: 'Subir revisión' })}>Subir revisión</Button>
                {versiones[0].control.periodo !== null && <Button variante="secundario" onClick={() => cambiar({ accion: 'Registrar revisión' })}>Registrar revisión</Button>}
                <Button variante="secundario" onClick={() => cambiar({ accion: 'Editar control' })}>Editar control</Button>
            </>}
            {versiones.length > 1 && <Button variante="secundario" onClick={() => cambiar({ accion: 'Comparar' })}>Comparar versiones</Button>}
        </div>
        <ol className="mt-4 grid gap-3 text-sm">{versiones.map((v, i) => {
            const anterior = versiones[i + 1];
            const fecha = new Date(v.fecha);
            return <li key={v.numero} className="grid gap-2 rounded-panel border p-4">
                <div className="flex flex-wrap items-center justify-between gap-1">
                    <h3 className="font-semibold">Versión {v.numero}{i === 0 && ' · Actual'}</h3>
                    <span className="rounded-control bg-muted px-2 py-1 text-xs">{v.control.estado}</span>
                </div>
                <p className="text-muted-foreground">{v.autor} · <time dateTime={v.fecha}>{isNaN(fecha.getTime()) ? v.fecha : fecha.toLocaleString('es')}</time></p>
                <p>{v.cambio}</p>
                <p className="text-muted-foreground">Ruta: {v.ruta}</p>
                {anterior && anterior.ruta !== v.ruta && <p>Ruta anterior: {anterior.ruta}</p>}
                <details>
                    <summary className="cursor-pointer py-1 font-semibold text-primary">Metadatos, control y SHA-256</summary>
                    <dl className="mt-2 grid gap-2 whitespace-pre-wrap">{Object.entries(metadatos(v, personas)).map(([clave, valor]) =>
                        <div key={clave}><dt className="font-semibold">{clave}</dt><dd>{valor || '—'}</dd></div>)}</dl>
                </details>
                {editable && i > 0 && <Button variante="secundario" onClick={() => cambiar({ accion: 'Restaurar contenido', restaurar: v.numero })}>
                    Restaurar contenido de la versión {v.numero}
                </Button>}
            </li>;
        })}</ol>
    </>;
}

export function Historial({ url, nombre, editable }: Props) {
    const [abierto, abrir] = useState(false);
    return <Ventana titulo="Historial de versiones" descripcion="Consulta los cambios del archivo." posicion="derecha" abierto={abierto} alCambiar={abrir}
        disparador={<Button variante="discreto" aria-label={'Historial de ' + nombre}><History aria-hidden="true" />Historial</Button>}>
        <div className="min-w-0 wrap-anywhere">
            <p className="mb-2 text-sm text-muted-foreground">{nombre}</p>
            <Panel key={url} url={url + '/versiones'} editable={editable} terminar={() => abrir(false)} />
        </div>
    </Ventana>;
}
