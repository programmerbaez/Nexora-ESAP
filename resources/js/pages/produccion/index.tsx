import { Head } from '@inertiajs/react';
import { Factory, Gauge } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Entorno } from '@/components/empresa/entorno';
import { Button } from '@/components/ui/button';
import { Field, Input, Select } from '@/components/ui/field';

type Fila = { id: number; nombre?: string; codigo?: string; articulo_id?: number; tipo?: string; version?: number; lote_id?: number; almacen_id?: number; cantidad?: number; reservada?: number; estado_calidad?: string; estado?: string; buena?: number; merma?: number; orden_id?: number; minutos?: number; motivo?: string; inicio?: string; fin?: string };
type Datos = Record<'lineas' | 'departamentos' | 'recetas' | 'ingredientes' | 'articulos' | 'almacenes' | 'existencias' | 'lotes' | 'ordenes' | 'paradas', Fila[]>;
const vacio: Datos = { lineas: [], departamentos: [], recetas: [], ingredientes: [], articulos: [], almacenes: [], existencias: [], lotes: [], ordenes: [], paradas: [] };
type Genealogia = { lotes: Fila[]; ordenes: { orden_id: number; estado: string; entrada: number[]; salida: number }[]; truncado: boolean };
const txt = (f: FormData, k: string) => String(f.get(k) ?? '');
const num = (f: FormData, k: string) => Number(txt(f, k)) || null;
const cantidad = (n?: number) => ((n ?? 0) / 1000).toLocaleString('es-CO', { maximumFractionDigits: 3 });
function Campo({ nombre, etiqueta, tipo = 'text', opcional = false }: { nombre: string; etiqueta: string; tipo?: string; opcional?: boolean }) {
    return <Field etiqueta={etiqueta}>{a => <Input {...a} name={nombre} type={tipo} required={!opcional} />}</Field>;
}
function Lista({ nombre, etiqueta, filas }: { nombre: string; etiqueta: string; filas: Fila[] }) {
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
export default function Produccion({ empresa, permisos }: { empresa: { id: number; nombre: string; zona_horaria: string }; permisos: { receta: boolean; aprobar: boolean; crear: boolean; editar: boolean } }) {
    const base = '/empresas/' + empresa.id + '/produccion';
    const [d, setD] = useState<Datos>(vacio);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [orden, setOrden] = useState<number | null>(null);
    const [ingredientes, setIngredientes] = useState(1);
    const [consumos, setConsumos] = useState(2);
    const [gene, setGene] = useState<Genealogia | null>(null);
    const claves = useRef<Record<string, { firma: string; clave: string }>>({});
    const cargar = async () => setD(await api<Datos>(base + '/datos'));
    useEffect(() => { void cargar().catch(e => setError(e.message)); }, [base]);
    async function ejecutar(ruta: string, cuerpo: object, clave = false) {
        if (busy) return;
        setBusy(true); setError('');
        const firma = JSON.stringify(cuerpo);
        if (clave && claves.current[ruta]?.firma !== firma) claves.current[ruta] = { firma, clave: crypto.randomUUID() };
        try { await api(base + ruta, clave ? { ...cuerpo, clave: claves.current[ruta].clave } : cuerpo); await cargar(); delete claves.current[ruta]; }
        catch (e) { setError(e instanceof Error ? e.message : 'Error de conexión'); }
        finally { setBusy(false); }
    }
    function enviar(e: FormEvent<HTMLFormElement>, ruta: string, leer: (f: FormData) => object, clave = false) {
        e.preventDefault(); void ejecutar(ruta, leer(new FormData(e.currentTarget)), clave);
    }
    const elegido = d.ordenes.find(x => x.id === orden);
    const articulo = (id?: number) => d.articulos.find(x => x.id === id)?.nombre ?? '#' + id;
    const lote = (id: number) => d.lotes.find(x => x.id === id);
    const recetas = d.recetas.map(x => ({ ...x, nombre: articulo(x.articulo_id) + ' · v' + x.version + ' · tanda ' + cantidad(x.cantidad) }));
    const existencias = d.existencias.filter(x => lote(x.lote_id ?? 0)?.estado_calidad === 'disponible' && (x.cantidad ?? 0) > (x.reservada ?? 0)).map(x => ({ ...x, nombre: (lote(x.lote_id ?? 0)?.codigo ?? '') + ' · ' + articulo(lote(x.lote_id ?? 0)?.articulo_id) + ' · disponible ' + cantidad((x.cantidad ?? 0) - (x.reservada ?? 0)) }));
    const submit = (label: string) => <Button type="submit" disabled={busy}>{label}</Button>;
    return <><Head title="Producción" /><Entorno ruta={[{ etiqueta: 'Dashboard', href: '/dashboard' }, { etiqueta: 'Producción' }]} destinos={[{ href: '/dashboard', etiqueta: 'Dashboard', icono: Gauge }, { href: base, etiqueta: 'Producción', icono: Factory }]}>
        <div className="space-y-4 p-4"><h1 className="text-2xl font-bold">Producción y trazabilidad</h1><p>{empresa.nombre} · {empresa.zona_horaria}</p>
        {error && <p role="alert" className="rounded border border-red-500 p-3">{error}</p>}
        <Panel titulo="Órdenes de producción"><div className="overflow-x-auto"><table className="w-full text-sm"><thead><tr className="text-left"><th>Orden</th><th>Estado</th><th>Turno</th><th>Plan</th><th>Merma</th><th>Rendimiento</th><th>Acción</th></tr></thead><tbody>{d.ordenes.map(o => <tr key={o.id} className="border-t"><td>#{o.id}</td><td>{o.estado}</td><td>{o.inicio} – {o.fin}</td><td>{cantidad(o.cantidad)}</td><td>{o.merma == null ? '—' : cantidad(o.merma)}</td><td>{o.buena == null ? '—' : ((o.buena / (o.cantidad || 1)) * 100).toFixed(2) + '%'}</td><td><Button type="button" onClick={() => setOrden(o.id)}>Ver</Button></td></tr>)}</tbody></table></div></Panel>
        {elegido && <Panel titulo={'Orden #' + elegido.id + ' · ' + elegido.estado}>
            {permisos.editar && elegido.estado === 'planificada' && <Button disabled={busy} onClick={() => void ejecutar('/ordenes/' + orden + '/iniciar', {})}>Iniciar</Button>}
            <p>Paradas: {d.paradas.filter(p => p.orden_id === orden).reduce((s, p) => s + (p.minutos ?? 0), 0)} minutos</p>
            {permisos.editar && elegido.estado === 'en_ejecucion' && <>
                <form className="grid gap-3 md:grid-cols-3" onSubmit={e => enviar(e, '/ordenes/' + orden + '/paradas', f => ({ minutos: num(f, 'minutos'), motivo: txt(f, 'motivo') }), true)}><Campo nombre="minutos" etiqueta="Minutos de parada" tipo="number" /><Campo nombre="motivo" etiqueta="Motivo" />{submit('Registrar parada')}</form>
                <form className="space-y-3" onSubmit={e => enviar(e, '/ordenes/' + orden + '/cerrar', f => ({ lote: txt(f,'lote'), vence_en: txt(f,'vence') || null, buena: txt(f,'buena'), merma: txt(f,'merma'), consumos: Array.from({ length: consumos }, (_, i) => ({ existencia_id: num(f,'existencia'+i), cantidad: txt(f,'consumo'+i) })) }), true)}>
                    <div className="grid gap-3 md:grid-cols-4"><Campo nombre="lote" etiqueta="Código de lote terminado" /><Campo nombre="vence" etiqueta="Vencimiento" tipo="date" opcional /><Campo nombre="buena" etiqueta="Cantidad buena" /><Campo nombre="merma" etiqueta="Merma" /></div>
                    {Array.from({ length: consumos }, (_, i) => <div key={i} className="grid gap-3 md:grid-cols-2"><Lista nombre={'existencia'+i} etiqueta={'Lote de entrada '+(i+1)} filas={existencias} /><Campo nombre={'consumo'+i} etiqueta="Cantidad consumida" /></div>)}
                    <Button type="button" onClick={() => setConsumos(n => Math.min(200,n+1))}>Añadir lote</Button> <Button type="button" onClick={() => setConsumos(n => Math.max(1,n-1))}>Quitar último</Button> {submit('Cerrar y retener lote')}
                </form></>}
            {elegido.lote_id && <p>Lote terminado: {lote(elegido.lote_id)?.codigo} · {lote(elegido.lote_id)?.estado_calidad}</p>}
            {permisos.aprobar && elegido.estado === 'cerrada' && <form className="flex flex-wrap items-end gap-3" onSubmit={e => enviar(e, '/ordenes/' + orden + '/revertir', f => ({ motivo: txt(f,'motivo') }), true)}><Campo nombre="motivo" etiqueta="Motivo de reversión" />{submit('Revertir orden')}</form>}
        </Panel>}
        {permisos.crear && <Panel titulo="Planificar orden"><form className="grid gap-3 md:grid-cols-3" onSubmit={e => enviar(e, '/ordenes', f => ({ receta_id: num(f,'receta'), linea_id: num(f,'linea'), almacen_id: num(f,'almacen'), cantidad: txt(f,'cantidad'), inicio: txt(f,'inicio'), fin: txt(f,'fin'), colaborador_id: num(f,'persona'), competencia_id: num(f,'competencia') }), true)}><Lista nombre="receta" etiqueta="Receta versionada" filas={recetas} /><Lista nombre="linea" etiqueta="Línea" filas={d.lineas} /><Lista nombre="almacen" etiqueta="Almacén de salida" filas={d.almacenes} /><Campo nombre="cantidad" etiqueta="Cantidad planificada" /><Campo nombre="inicio" etiqueta="Inicio del turno" tipo="datetime-local" /><Campo nombre="fin" etiqueta="Fin del turno" tipo="datetime-local" /><Campo nombre="persona" etiqueta="ID colaborador (opcional)" tipo="number" opcional /><Campo nombre="competencia" etiqueta="ID competencia (opcional)" tipo="number" opcional />{submit('Planificar')}</form></Panel>}
        {permisos.aprobar && <Panel titulo="Líneas"><form className="grid gap-3 md:grid-cols-4" onSubmit={e => enviar(e, '/lineas', f => ({ departamento_id: num(f,'departamento'), codigo: txt(f,'codigo'), nombre: txt(f,'nombre') }))}><Lista nombre="departamento" etiqueta="Departamento" filas={d.departamentos} /><Campo nombre="codigo" etiqueta="Código" /><Campo nombre="nombre" etiqueta="Nombre" />{submit('Crear línea')}</form>{d.lineas.map(l => <p key={l.id}>{l.codigo} · {l.nombre}</p>)}</Panel>}
        <Panel titulo="Recetas / BOM">{recetas.map(r => <p key={r.id}>{r.nombre} — {d.ingredientes.filter(i => (i as Fila & { receta_id?: number }).receta_id === r.id).map(i => articulo(i.articulo_id) + ': ' + cantidad(i.cantidad)).join(', ')}</p>)}
        {permisos.receta && <form className="space-y-3" onSubmit={e => enviar(e, '/recetas', f => ({ articulo_id: num(f,'producto'), cantidad: txt(f,'cantidad'), ingredientes: Array.from({ length: ingredientes }, (_, i) => ({ articulo_id: num(f,'articulo'+i), cantidad: txt(f,'cantidad'+i) })) }))}><div className="grid gap-3 md:grid-cols-2"><Lista nombre="producto" etiqueta="Producto terminado" filas={d.articulos.filter(a => a.tipo === 'producto')} /><Campo nombre="cantidad" etiqueta="Cantidad base de receta" /></div>{Array.from({ length: ingredientes }, (_, i) => <div key={i} className="grid gap-3 md:grid-cols-2"><Lista nombre={'articulo'+i} etiqueta={'Ingrediente '+(i+1)} filas={d.articulos} /><Campo nombre={'cantidad'+i} etiqueta="Cantidad base" /></div>)}<Button type="button" onClick={() => setIngredientes(n => Math.min(100,n+1))}>Añadir ingrediente</Button> <Button type="button" onClick={() => setIngredientes(n => Math.max(1,n-1))}>Quitar último</Button> {submit('Crear nueva versión')}</form>}</Panel>
        <Panel titulo="Genealogía de lotes"><form className="flex flex-wrap items-end gap-3" onSubmit={e => { e.preventDefault(); const id = num(new FormData(e.currentTarget),'lote'); setError(''); void api<Genealogia>(base + '/genealogia/' + id).then(setGene).catch(e => setError(e.message)); }}><Lista nombre="lote" etiqueta="Lote de entrada o salida" filas={d.lotes.map(l => ({ ...l, nombre: l.codigo + ' · ' + articulo(l.articulo_id) }))} /><Button type="submit">Consultar</Button></form>{gene && <><p>{gene.truncado ? 'Resultado limitado a 200 órdenes.' : 'Genealogía consultada.'}</p>{gene.ordenes.map(o => <p key={o.orden_id}>Orden #{o.orden_id} ({o.estado}): {o.entrada.map(id => gene.lotes.find(l => l.id === id)?.codigo ?? id).join(', ')} → {gene.lotes.find(l => l.id === o.salida)?.codigo ?? o.salida}</p>)}</>}</Panel>
        </div></Entorno></>;
}
