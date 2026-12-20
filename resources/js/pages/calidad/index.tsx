import { Head } from '@inertiajs/react';
import { Gauge, ClipboardCheck } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Entorno } from '@/components/empresa/entorno';
import { Button } from '@/components/ui/button';
import { Field, Input, Select } from '@/components/ui/field';

type Opcion = { id: number; nombre?: string; codigo?: string };
type Parametro = { nombre: string; unidad: string; minimo: number; maximo: number };
type Especificacion = { id: number; articulo_id: number; version: number; parametros: Parametro[] };
type Plan = { id: number; especificacion_id: number; version: number; muestras: number };
type Lote = Opcion & { articulo_id: number; estado_calidad: string };
type Inspeccion = { id: number; lote_id: number; plan_id: number; orden_id: number | null; estado: string };
type Muestra = { id: number; inspeccion_id: number; numero: number; conforme: boolean; resultados: { parametro: number; valor: number; conforme: boolean }[] };
type NC = { id: number; inspeccion_id: number; estado: string; responsable_id: number | null; causa: string | null; acciones: string | null; vence_en: string | null; verificacion: string | null };
type Decision = { id: number; inspeccion_id: number; decision: string; motivo: string; evidencia: { nombre: string; version: number; href: string } | null };
type Datos = { articulos: Opcion[]; lotes: Lote[]; especificaciones: Especificacion[]; planes: Plan[]; inspecciones: Inspeccion[]; muestras: Muestra[]; decisiones: Decision[]; conformidades: NC[]; documentos: { id: string; nombre: string; version: number }[]; personas: Opcion[] };
const vacio: Datos = { articulos: [], lotes: [], especificaciones: [], planes: [], inspecciones: [], muestras: [], decisiones: [], conformidades: [], documentos: [], personas: [] };
const txt = (f: FormData, k: string) => String(f.get(k) ?? '');
const num = (f: FormData, k: string) => Number(txt(f,k));
const decimal = (n: number) => (n / 1000).toLocaleString('es-CO', { maximumFractionDigits: 3 });
function Campo({ nombre, etiqueta, tipo = 'text', opcional = false }: { nombre: string; etiqueta: string; tipo?: string; opcional?: boolean }) {
    return <Field etiqueta={etiqueta}>{a => <Input {...a} name={nombre} type={tipo} required={!opcional} />}</Field>;
}
function Lista({ nombre, etiqueta, filas }: { nombre: string; etiqueta: string; filas: { id: number | string; nombre?: string; codigo?: string }[] }) {
    return <Field etiqueta={etiqueta}>{a => <Select {...a} name={nombre} required><option value="">Seleccionar</option>{filas.map(x => <option key={x.id} value={x.id}>{x.nombre ?? x.codigo ?? '#' + x.id}</option>)}</Select>}</Field>;
}
function Panel({ titulo, children }: { titulo: string; children: ReactNode }) {
    return <section className="rounded-panel border bg-card p-4 space-y-3"><h2 className="text-lg font-semibold">{titulo}</h2>{children}</section>;
}
async function api<T>(url: string, body?: object): Promise<T> {
    const token = document.cookie.split('; ').find(x => x.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=');
    const r = await fetch(url, { method: body ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}) }, body: body ? JSON.stringify(body) : undefined });
    if (!r.ok) {
        const e = await r.json().catch(() => ({})) as { message?: string; errors?: Record<string, string[]> };
        throw new Error(e.errors ? Object.values(e.errors).flat().join(' ') : e.message || 'Error de operación');
    }
    return (r.status === 204 ? undefined : await r.json()) as T;
}
export default function Calidad({ empresa, usuario, permisos }: { empresa: { id: number; nombre: string }; usuario: number; permisos: { catalogos: boolean; editar: boolean; aprobar: boolean } }) {
    const base = '/empresas/' + empresa.id + '/calidad';
    const [d, setD] = useState<Datos>(vacio);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [seleccion, setSeleccion] = useState(() => Number(new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search).get('inspeccion')) || null);
    const [params, setParams] = useState(1);
    const claves = useRef<Record<string, string>>({});
    const cargar = async () => setD(await api<Datos>(base + '/datos'));
    useEffect(() => { void cargar().catch(e => setError(e.message)); }, [base]);
    async function ejecutar(ruta: string, cuerpo: object, clave = false) {
        if (busy) return;
        setBusy(true); setError('');
        const firma = JSON.stringify(cuerpo);
        if (clave && !claves.current[firma]) claves.current[firma] = crypto.randomUUID();
        try { await api(base + ruta, clave ? { ...cuerpo, clave: claves.current[firma] } : cuerpo); await cargar(); delete claves.current[firma]; }
        catch (e) { setError(e instanceof Error ? e.message : 'Error de conexión'); }
        finally { setBusy(false); }
    }
    function enviar(e: FormEvent<HTMLFormElement>, ruta: string, leer: (f: FormData) => object, clave = false) {
        e.preventDefault(); void ejecutar(ruta, leer(new FormData(e.currentTarget)), clave);
    }
    const elegido = d.inspecciones.find(x => x.id === seleccion);
    const plan = d.planes.find(p => p.id === elegido?.plan_id);
    const spec = d.especificaciones.find(s => s.id === plan?.especificacion_id);
    const muestras = d.muestras.filter(m => m.inspeccion_id === seleccion);
    const nc = d.conformidades.find(n => n.inspeccion_id === seleccion);
    const decision = d.decisiones.find(x => x.inspeccion_id === seleccion);
    const articulo = (id: number) => d.articulos.find(a => a.id === id)?.nombre ?? '#' + id;
    const lote = (id: number) => d.lotes.find(a => a.id === id);
    const especificaciones = d.especificaciones.map(s => ({ id: s.id, nombre: articulo(s.articulo_id) + ' · v' + s.version }));
    const planes = d.planes.map(p => ({ id: p.id, nombre: (especificaciones.find(s => s.id === p.especificacion_id)?.nombre ?? '#' + p.especificacion_id) + ' · plan v' + p.version + ' · ' + p.muestras + ' muestras' }));
    const submit = (label: string) => <Button type="submit" disabled={busy}>{label}</Button>;
    return <><Head title="Calidad" /><Entorno ruta={[{ etiqueta: 'Dashboard', href: '/dashboard' }, { etiqueta: 'Calidad' }]} destinos={[{ href: '/dashboard', etiqueta: 'Dashboard', icono: Gauge }, { href: base, etiqueta: 'Calidad', icono: ClipboardCheck }]}>
        <div className="space-y-4 p-4"><h1 className="text-2xl font-bold">Calidad y liberación de lotes</h1><p>{empresa.nombre}</p>
        {error && <p role="alert" className="rounded border border-red-500 p-3">{error}</p>}
        <Panel titulo="Inspecciones"><div className="overflow-x-auto"><table className="w-full text-sm"><thead><tr className="text-left"><th>Inspección</th><th>Lote</th><th>Orden</th><th>Estado</th><th></th></tr></thead><tbody>{d.inspecciones.map(i => <tr key={i.id} className="border-t"><td>#{i.id}</td><td>{lote(i.lote_id)?.codigo} · {lote(i.lote_id)?.estado_calidad}</td><td>{i.orden_id ?? 'Insumo'}</td><td>{i.estado}</td><td><Button onClick={() => setSeleccion(i.id)}>Ver</Button></td></tr>)}</tbody></table></div></Panel>
        {elegido && <Panel titulo={'Inspección #' + elegido.id + ' · ' + elegido.estado}>
            <p>Plan: {planes.find(p => p.id === elegido.plan_id)?.nombre} · {muestras.length}/{plan?.muestras ?? 0} muestras</p>
            {muestras.map(m => <div className="border-t p-2" key={m.id}><strong>Muestra {m.numero}: {m.conforme ? 'Conforme' : 'Fuera de especificación'}</strong><p>{m.resultados.map(r => (spec?.parametros[r.parametro]?.nombre ?? r.parametro) + ': ' + decimal(r.valor) + ' ' + (spec?.parametros[r.parametro]?.unidad ?? '') + (r.conforme ? '' : ' (no conforme)')).join(' · ')}</p></div>)}
            {permisos.editar && elegido.estado === 'abierta' && spec && <form className="grid gap-3 md:grid-cols-3" onSubmit={e => enviar(e, '/inspecciones/' + seleccion + '/muestras', f => ({ numero: num(f,'numero'), valores: spec.parametros.map((_,i) => txt(f,'v'+i)) }))}>
                <Campo nombre="numero" etiqueta="Número de muestra" tipo="number" />{spec.parametros.map((p,i) => <Campo key={i} nombre={'v'+i} etiqueta={p.nombre + ' (' + p.unidad + ', ' + decimal(p.minimo) + '–' + decimal(p.maximo) + ')'} />)}{submit('Registrar resultados')}</form>}
            {permisos.aprobar && elegido.estado === 'abierta' && <form className="grid gap-3 md:grid-cols-3" onSubmit={e => enviar(e, '/inspecciones/' + seleccion + '/decision', f => ({ decision: txt(f,'decision'), motivo: txt(f,'motivo'), documento_id: txt(f,'documento'), documento_version: d.documentos.find(x => x.id === txt(f,'documento'))?.version }))}>
                <Lista nombre="decision" etiqueta="Disposición" filas={[{ id:'liberar', nombre:'Liberar' },{ id:'rechazar', nombre:'Rechazar' },{ id:'cuarentena', nombre:'Cuarentena' }]} /><Campo nombre="motivo" etiqueta="Motivo" /><Lista nombre="documento" etiqueta="Evidencia documental" filas={d.documentos.map(x => ({...x,nombre:x.nombre+' · v'+x.version}))} />{submit('Registrar decisión irreversible')}</form>}
            {decision && <p>Decisión: {decision.decision} · {decision.motivo} · {decision.evidencia ? <a className="underline" href={decision.evidencia.href}>{decision.evidencia.nombre} (v{decision.evidencia.version})</a> : 'Evidencia sin acceso'}</p>}
            {nc && <div className="space-y-3 border-t pt-3"><h3 className="font-semibold">No conformidad #{nc.id} · CAPA {nc.estado}</h3>{nc.causa && <p>Causa: {nc.causa} · Acciones: {nc.acciones} · Fecha límite: {nc.vence_en}</p>}{nc.verificacion && <p>Verificación: {nc.verificacion}</p>}
                {permisos.aprobar && ['abierta','ineficaz'].includes(nc.estado) && <form className="grid gap-3 md:grid-cols-3" onSubmit={e => enviar(e, '/capa/'+nc.id+'/planificar', f => ({ responsable_id: num(f,'responsable'), causa: txt(f,'causa'), acciones: txt(f,'acciones'), vence_en: txt(f,'vence') }))}><Lista nombre="responsable" etiqueta="Responsable" filas={d.personas} /><Campo nombre="causa" etiqueta="Causa" /><Campo nombre="acciones" etiqueta="Acciones correctivas y preventivas" /><Campo nombre="vence" etiqueta="Fecha límite" tipo="date" />{submit('Planificar CAPA')}</form>}
                {permisos.editar && nc.estado === 'planificada' && nc.responsable_id === usuario && <Button disabled={busy} onClick={() => void ejecutar('/capa/'+nc.id+'/ejecutar',{})}>Registrar ejecución</Button>}
                {permisos.aprobar && nc.estado === 'ejecutada' && nc.responsable_id !== usuario && <form className="grid gap-3 md:grid-cols-3" onSubmit={e => enviar(e, '/capa/'+nc.id+'/verificar', f => ({ eficaz: txt(f,'eficaz') === 'si', verificacion: txt(f,'verificacion') }))}><Lista nombre="eficaz" etiqueta="Eficacia" filas={[{id:'si',nombre:'Eficaz'},{id:'no',nombre:'Ineficaz'}]} /><Campo nombre="verificacion" etiqueta="Resultado verificable" />{submit('Verificar eficacia')}</form>}
                {permisos.aprobar && nc.estado === 'verificada' && <Button disabled={busy} onClick={() => void ejecutar('/capa/'+nc.id+'/cerrar',{})}>Cerrar CAPA</Button>}
            </div>}
        </Panel>}
        {permisos.editar && <Panel titulo="Abrir inspección"><form className="grid gap-3 md:grid-cols-3" onSubmit={e => enviar(e,'/inspecciones',f=>({ lote_id:num(f,'lote'), plan_id:num(f,'plan') }),true)}><Lista nombre="lote" etiqueta="Lote" filas={d.lotes.filter(l=>!['revertido','rechazado'].includes(l.estado_calidad)).map(l=>({...l,nombre:l.codigo+' · '+articulo(l.articulo_id)+' · '+l.estado_calidad}))} /><Lista nombre="plan" etiqueta="Plan vigente" filas={planes} />{submit('Abrir y retener')}</form></Panel>}
        <Panel titulo="Especificaciones y planes"><p>Los límites son definidos por responsables de Calidad; el sistema no presupone umbrales reglamentarios.</p>{d.especificaciones.map(s=><p key={s.id}>{articulo(s.articulo_id)} · v{s.version}: {s.parametros.map(p=>p.nombre+' '+decimal(p.minimo)+'–'+decimal(p.maximo)+' '+p.unidad).join(' · ')}</p>)}{planes.map(p=><p key={p.id}>{p.nombre}</p>)}
        {permisos.catalogos && <><form className="space-y-3" onSubmit={e=>enviar(e,'/especificaciones',f=>({ articulo_id:num(f,'articulo'), parametros:Array.from({length:params},(_,i)=>({nombre:txt(f,'n'+i),unidad:txt(f,'u'+i),minimo:txt(f,'min'+i),maximo:txt(f,'max'+i)})) }))}><Lista nombre="articulo" etiqueta="Artículo" filas={d.articulos} />{Array.from({length:params},(_,i)=><div key={i} className="grid gap-3 md:grid-cols-4"><Campo nombre={'n'+i} etiqueta="Parámetro" /><Campo nombre={'u'+i} etiqueta="Unidad" /><Campo nombre={'min'+i} etiqueta="Mínimo" /><Campo nombre={'max'+i} etiqueta="Máximo" /></div>)}<Button onClick={()=>setParams(n=>Math.min(20,n+1))}>Añadir parámetro</Button> <Button onClick={()=>setParams(n=>Math.max(1,n-1))}>Quitar último</Button> {submit('Crear versión')}</form>
        <form className="grid gap-3 md:grid-cols-3" onSubmit={e=>enviar(e,'/planes',f=>({ especificacion_id:num(f,'spec'), muestras:num(f,'muestras') }))}><Lista nombre="spec" etiqueta="Especificación" filas={especificaciones} /><Campo nombre="muestras" etiqueta="Número de muestras" tipo="number" />{submit('Crear plan versionado')}</form></>}
        </Panel></div></Entorno></>;
}
