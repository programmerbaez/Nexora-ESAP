import { Head, Link } from '@inertiajs/react';
import { Gauge, Package, Building2 } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Entorno } from '@/components/empresa/entorno';
import { Button } from '@/components/ui/button';
import { Field, Input, Select } from '@/components/ui/field';

type Opcion = { id: number; nombre: string };
type Catalogo = Opcion & { codigo: string; activo: boolean; identificacion?: string; decimales?: number; unidad_id?: number; tipo?: string; departamento_id?: number };
type Existencia = { id: number; almacen_id: number; lote_id: number; cantidad: number; reservada: number };
type Lote = { id: number; articulo_id: number; codigo: string; vence_en: string | null };
type Solicitud = { id: number; tipo: string; estado: string; articulo_id: number; almacen_id: number; autor_id: number; cantidad: number; motivo: string; motivo_decision: string | null; documento: { nombre: string; href: string } | null };
type Movimiento = { id: number; existencia_id: number; tipo: string; cantidad: number; saldo: number; saldo_reserva: number; actor_id: number; motivo: string; referencia_id: number | null; created_at: string };
type Grupo = 'proveedores' | 'unidades' | 'articulos' | 'almacenes';
type Datos = Record<Grupo, Catalogo[]> & { departamentos: Opcion[]; centros: (Opcion & { departamento_id: number })[]; existencias: Existencia[]; lotes: Lote[]; solicitudes: Solicitud[]; movimientos: Movimiento[]; documentos: { id: string; nombre: string }[]; personas: Opcion[] };
type Permisos = Record<'catalogos' | 'compras' | 'solicitar' | 'decidir' | 'recibir' | 'inventario' | 'mover' | 'revertir', boolean>;
const vacio: Datos = { proveedores: [], unidades: [], articulos: [], almacenes: [], departamentos: [], centros: [], existencias: [], lotes: [], solicitudes: [], movimientos: [], documentos: [], personas: [] };
const titulos: Record<Grupo, string> = { proveedores: 'Proveedores', unidades: 'Unidades', articulos: 'Artículos', almacenes: 'Almacenes' };
const cantidad = (miles: number) => (miles / 1000).toLocaleString('es-CO', { maximumFractionDigits: 3 });
const texto = (f: FormData, k: string) => String(f.get(k) ?? '');
const numero = (f: FormData, k: string) => Number(texto(f, k)) || null;
const nombre = (filas: Opcion[], id: number) => filas.find(x => x.id === id)?.nombre ?? String(id);
function Panel({ titulo, children }: { titulo: string; children: ReactNode }) {
    return <section className="min-w-0 rounded-panel border bg-card p-4"><h2 className="mb-4 text-lg font-bold">{titulo}</h2>{children}</section>;
}
function Opciones({ filas, campo, etiqueta, valor, requerido = true }: { filas: { id: number | string; nombre: string }[]; campo: string; etiqueta: string; valor?: number | string; requerido?: boolean }) {
    return <Field etiqueta={etiqueta}>{a => <Select {...a} name={campo} defaultValue={valor ?? ''} required={requerido}><option value="">Seleccionar</option>{filas.map(f => <option value={f.id} key={f.id}>{f.nombre}</option>)}</Select>}</Field>;
}
function Texto({ campo, etiqueta, valor = '', max = 160, requerido = true }: { campo: string; etiqueta: string; valor?: string; max?: number; requerido?: boolean }) {
    return <Field etiqueta={etiqueta}>{a => <Input {...a} name={campo} defaultValue={valor} maxLength={max} required={requerido} />}</Field>;
}
async function api<T>(url: string, metodo = 'GET', datos?: object): Promise<T> {
    const token = document.cookie.split('; ').find(x => x.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=');
    const r = await fetch(url, { method: metodo, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}) }, body: datos ? JSON.stringify(datos) : undefined });
    if (!r.ok) {
        const e = await r.json().catch(() => ({})) as { message?: string; errors?: Record<string, string[]> };
        throw new Error(e.errors ? Object.values(e.errors).flat().join(' ') : e.message || 'No se pudo completar la operación.');
    }
    return (r.status === 204 ? undefined : await r.json()) as T;
}
export default function Administracion({ empresa, usuario, permisos }: { empresa: Opcion; usuario: number; permisos: Permisos }) {
    const base = '/empresas/' + empresa.id + '/administracion';
    const [datos, setDatos] = useState<Datos>(vacio);
    const [seccion, setSeccion] = useState('catalogos');
    const [grupo, setGrupo] = useState<Grupo>('proveedores');
    const [edicion, setEdicion] = useState<Catalogo | null>(null);
    const [filtro, setFiltro] = useState('');
    const [tipo, setTipo] = useState('compra');
    const [error, setError] = useState('');
    const [ocupado, setOcupado] = useState(false);
    const claves = useRef<Record<string, { firma: string; clave: string }>>({});
    const uuid = (operacion: string, cuerpo: object) => {
        const firma = JSON.stringify(cuerpo);
        if (claves.current[operacion]?.firma !== firma) claves.current[operacion] = { firma, clave: crypto.randomUUID() };
        return claves.current[operacion].clave;
    };
    const cargar = async () => { setDatos(await api<Datos>(base + '/datos')); };
    useEffect(() => { setDatos(vacio); void cargar().catch(e => setError(String(e.message))); }, [base]);
    async function enviar(e: FormEvent<HTMLFormElement>, ruta: string, cuerpo: (f: FormData) => object, metodo = 'POST', idempotente = false) {
        e.preventDefault();
        if (ocupado) return;
        const form = e.currentTarget;
        const contenido = cuerpo(new FormData(form));
        setOcupado(true); setError('');
        try {
            await api(base + ruta, metodo, idempotente ? { ...contenido, clave: uuid(ruta, contenido) } : contenido);
            delete claves.current[ruta];
            form.reset(); setEdicion(null); await cargar();
        } catch (e) { setError(e instanceof Error ? e.message : 'Error de conexión'); }
        finally { setOcupado(false); }
    }
    const coincide = (s: string) => s.toLocaleLowerCase().includes(filtro.toLocaleLowerCase());
    const etiquetaSaldo = (s: Existencia) => {
        const lote = datos.lotes.find(l => l.id === s.lote_id);
        return nombre(datos.almacenes, s.almacen_id) + ' · ' + nombre(datos.articulos, lote?.articulo_id ?? 0) + ' · ' + (lote?.codigo ?? '') + ' · disponible ' + cantidad(s.cantidad - s.reservada);
    };
    return <>
        <Head title="Administración e inventario"><meta head-key="robots" name="robots" content="noindex, nofollow" /></Head>
        <Entorno ruta={[{ etiqueta: 'Dashboard', href: '/dashboard' }, { etiqueta: 'Administración e inventario' }]} destinos={[{ href: '/dashboard', etiqueta: 'Dashboard', icono: Gauge }, { href: base, etiqueta: 'Administración e inventario', icono: Package }, { href: '/empresas/' + empresa.id, etiqueta: 'Organización', icono: Building2 }]}>
            <h1 className="text-3xl font-bold">Administración e inventario</h1><p className="my-2 text-muted-foreground">{empresa.nombre}</p>
            <nav className="my-5 flex flex-wrap gap-2" aria-label="Secciones">
                {['catalogos', ...(permisos.compras ? ['compras'] : []), ...(permisos.inventario ? ['existencias', 'movimientos'] : [])].map(s => <Button key={s} variante={seccion === s ? 'primario' : 'secundario'} onClick={() => { setSeccion(s); setFiltro(''); }} aria-pressed={seccion === s}>{({ catalogos: 'Catálogos', compras: 'Solicitudes', existencias: 'Existencias', movimientos: 'Kardex' } as Record<string, string>)[s]}</Button>)}
                <Link className="self-center text-sm text-primary underline" href={'/empresas/' + empresa.id}>Estructura y centros de costos</Link>
            </nav>
            {error && <p className="mb-4 rounded-control border border-destructive p-3 text-destructive" role="alert">{error}</p>}
            <div className="mb-4"><Field etiqueta="Filtrar registros">{a => <Input {...a} value={filtro} onChange={e => setFiltro(e.target.value)} />}</Field></div>
            {seccion === 'catalogos' && <div className="grid gap-4 lg:grid-cols-2">
                <Panel titulo="Catálogos">
                    <div className="mb-3 flex flex-wrap gap-2">{(Object.keys(titulos) as Grupo[]).map(g => <Button variante={grupo === g ? 'primario' : 'secundario'} key={g} onClick={() => { setGrupo(g); setEdicion(null); }}>{titulos[g]}</Button>)}</div>
                    {datos[grupo].filter(x => coincide(x.codigo + ' ' + x.nombre)).map(x => <div key={x.id} className="flex flex-wrap items-center justify-between gap-2 border-b py-3"><div><b>{x.codigo} · {x.nombre}</b><p className="text-sm text-muted-foreground">{x.activo ? 'Activo' : 'Inactivo'}</p></div>{permisos.catalogos && <Button variante="secundario" onClick={() => setEdicion(x)}>Editar</Button>}</div>)}
                </Panel>
                {permisos.catalogos && <Panel titulo={edicion ? 'Editar registro' : 'Nuevo registro'}>
                    <form key={grupo + (edicion?.id ?? 'nuevo')} className="grid gap-3" onSubmit={e => void enviar(e, '/catalogos/' + grupo + (edicion ? '/' + edicion.id : ''), f => ({ codigo: texto(f, 'codigo'), nombre: texto(f, 'nombre'), activo: texto(f, 'activo') === '1', ...(grupo === 'proveedores' ? { identificacion: texto(f, 'identificacion') } : grupo === 'unidades' ? { decimales: Number(texto(f, 'decimales')) } : grupo === 'articulos' ? { unidad_id: numero(f, 'unidad_id'), tipo: texto(f, 'tipo') } : { departamento_id: numero(f, 'departamento_id') }) }), edicion ? 'PUT' : 'POST')}>
                        <Texto campo="codigo" etiqueta="Código" valor={edicion?.codigo} max={40} /><Texto campo="nombre" etiqueta="Nombre" valor={edicion?.nombre} />
                        {grupo === 'proveedores' && <Texto campo="identificacion" etiqueta="Identificación tributaria" valor={edicion?.identificacion} max={40} />}
                        {grupo === 'unidades' && <Field etiqueta="Decimales admitidos (inmutable)">{a => <Input {...a} type="number" min={0} max={3} name="decimales" defaultValue={edicion?.decimales ?? 0} required />}</Field>}
                        {grupo === 'articulos' && <><Opciones campo="unidad_id" etiqueta="Unidad de medida" filas={datos.unidades} valor={edicion?.unidad_id} /><Field etiqueta="Tipo">{a => <Select {...a} name="tipo" defaultValue={edicion?.tipo ?? 'insumo'}><option value="insumo">Insumo</option><option value="producto">Producto</option><option value="repuesto">Repuesto</option></Select>}</Field></>}
                        {grupo === 'almacenes' && <Opciones campo="departamento_id" etiqueta="Departamento" filas={datos.departamentos} valor={edicion?.departamento_id} />}
                        <Field etiqueta="Estado">{a => <Select {...a} name="activo" defaultValue={edicion?.activo === false ? '0' : '1'}><option value="1">Activo</option><option value="0">Inactivo</option></Select>}</Field>
                        <Button type="submit" disabled={ocupado}>Guardar</Button>{edicion && <Button variante="secundario" onClick={() => setEdicion(null)}>Cancelar</Button>}
                    </form>
                </Panel>}
            </div>}
            {seccion === 'compras' && <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                {permisos.solicitar && <Panel titulo="Nueva solicitud">
                    <form className="grid gap-3" onSubmit={e => void enviar(e, '/solicitudes', f => ({ tipo, almacen_id: numero(f, 'almacen_id'), articulo_id: numero(f, 'articulo_id'), proveedor_id: tipo === 'compra' ? numero(f, 'proveedor_id') : null, centro_costo_id: numero(f, 'centro_costo_id'), cantidad: texto(f, 'cantidad'), motivo: texto(f, 'motivo'), documento_id: texto(f, 'documento_id') || null }), 'POST', true)}>
                        <Field etiqueta="Tipo de solicitud">{a => <Select {...a} value={tipo} onChange={e => setTipo(e.target.value)}><option value="compra">Compra</option><option value="insumo">Entrega de insumo</option></Select>}</Field>
                        <Opciones campo="almacen_id" etiqueta="Almacén" filas={datos.almacenes.filter(x => x.activo)} /><Opciones campo="articulo_id" etiqueta="Artículo" filas={datos.articulos.filter(x => x.activo)} />
                        {tipo === 'compra' && <Opciones campo="proveedor_id" etiqueta="Proveedor" filas={datos.proveedores.filter(x => x.activo)} />}
                        <Opciones campo="centro_costo_id" etiqueta="Centro de costos" filas={datos.centros} requerido={false} /><Texto campo="cantidad" etiqueta="Cantidad (punto decimal)" max={13} /><Texto campo="motivo" etiqueta="Motivo" max={500} />
                        <Opciones campo="documento_id" etiqueta="Documento de soporte" filas={datos.documentos} requerido={false} /><Button type="submit" disabled={ocupado}>Solicitar</Button>
                    </form>
                </Panel>}
                <Panel titulo="Solicitudes">
                    {datos.solicitudes.filter(s => coincide(s.estado + ' ' + nombre(datos.articulos, s.articulo_id))).map(s => <article key={s.id} className="mb-3 rounded-control border p-3">
                        <p className="font-semibold">#{s.id} · {nombre(datos.articulos, s.articulo_id)} · {cantidad(s.cantidad)}</p><p className="text-sm">{s.tipo} · {s.estado} · {nombre(datos.almacenes, s.almacen_id)}</p><p className="my-2 text-sm">{s.motivo}</p>{s.motivo_decision && <p className="text-sm">Decisión: {s.motivo_decision}</p>}{s.documento && <a className="text-sm text-primary underline" href={s.documento.href}>{s.documento.nombre}</a>}
                        {s.estado === 'pendiente' && permisos.decidir && s.autor_id !== usuario && <form className="mt-3 grid gap-2" onSubmit={e => void enviar(e, '/solicitudes/' + s.id + '/decision', f => ({ decision: texto(f, 'decision'), motivo: texto(f, 'motivo') }))}><Field etiqueta="Decisión">{a => <Select {...a} name="decision"><option value="aprobar">Aprobar</option><option value="rechazar">Rechazar</option></Select>}</Field><Texto campo="motivo" etiqueta="Motivo de decisión" max={500} /><Button type="submit" disabled={ocupado}>Registrar decisión</Button></form>}
                        {s.estado === 'aprobada' && permisos.recibir && <form className="mt-3 grid gap-2" onSubmit={e => void enviar(e, '/solicitudes/' + s.id + '/cumplir', f => ({ lote: texto(f, 'lote') || null, vence_en: texto(f, 'vence_en') || null, existencia_id: numero(f, 'existencia_id'), motivo: texto(f, 'motivo') }), 'POST', true)}>
                            {s.tipo === 'compra' ? <><Texto campo="lote" etiqueta="Código de lote" max={80} /><Field etiqueta="Fecha de vencimiento (opcional)">{a => <Input {...a} type="date" name="vence_en" />}</Field></> : <Opciones campo="existencia_id" etiqueta="Lote de origen" filas={datos.existencias.filter(x => x.almacen_id === s.almacen_id && datos.lotes.find(l => l.id === x.lote_id)?.articulo_id === s.articulo_id).map(x => ({ id: x.id, nombre: etiquetaSaldo(x) }))} />}
                            <Texto campo="motivo" etiqueta="Motivo de recepción o entrega" max={500} /><Button type="submit" disabled={ocupado}>{s.tipo === 'compra' ? 'Registrar recepción completa' : 'Entregar insumo'}</Button></form>}
                        {['recibida', 'entregada'].includes(s.estado) && permisos.decidir && <form className="mt-3 grid gap-2" onSubmit={e => void enviar(e, '/solicitudes/' + s.id + '/revertir', f => ({ motivo: texto(f, 'motivo') }), 'POST', true)}><Texto campo="motivo" etiqueta="Motivo de reversión" max={500} /><Button variante="secundario" type="submit" disabled={ocupado}>Revertir operación</Button></form>}
                    </article>)}
                </Panel>
            </div>}
            {seccion === 'existencias' && <div className="grid gap-4 xl:grid-cols-2"><Panel titulo="Existencias por lote">
                {datos.existencias.filter(x => coincide(etiquetaSaldo(x))).map(x => <div key={x.id} className="border-b py-3"><b>{etiquetaSaldo(x)}</b><p className="text-sm">Total: {cantidad(x.cantidad)} · Reservado: {cantidad(x.reservada)} · Vence: {datos.lotes.find(l => l.id === x.lote_id)?.vence_en || 'No indicado'}</p></div>)}
            </Panel>{permisos.mover && <Panel titulo="Nuevo movimiento">
                <form className="grid gap-3" onSubmit={e => void enviar(e, '/movimientos', f => ({ existencia_id: numero(f, 'existencia_id'), tipo: texto(f, 'tipo'), cantidad: texto(f, 'cantidad'), referencia_id: numero(f, 'referencia_id'), motivo: texto(f, 'motivo') }), 'POST', true)}>
                    <Opciones campo="existencia_id" etiqueta="Existencia" filas={datos.existencias.map(x => ({ id: x.id, nombre: etiquetaSaldo(x) }))} />
                    <Field etiqueta="Movimiento">{a => <Select {...a} name="tipo"><option value="reserva">Reservar</option><option value="consumo">Consumir disponible</option><option value="liberacion">Liberar reserva</option><option value="consumo-reservado">Consumir reserva</option><option value="retorno">Retornar consumo</option>{permisos.revertir && <option value="reversion">Revertir movimiento</option>}</Select>}</Field>
                    <Texto campo="cantidad" etiqueta="Cantidad (punto decimal)" max={13} /><Field etiqueta="Referencia de movimiento (cuando aplique)">{a => <Input {...a} name="referencia_id" type="number" min={1} />}</Field><Texto campo="motivo" etiqueta="Motivo" max={500} /><Button type="submit" disabled={ocupado}>Registrar movimiento</Button>
                </form>
            </Panel>}</div>}
            {seccion === 'movimientos' && <Panel titulo="Kardex — últimos movimientos">
                <div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead><tr>{['ID', 'Tipo', 'Cantidad', 'Saldo', 'Reserva', 'Actor', 'Motivo', 'Referencia', 'Fecha'].map(x => <th className="border-b p-2" key={x}>{x}</th>)}</tr></thead><tbody>{datos.movimientos.filter(m => coincide(m.tipo + ' ' + m.motivo + ' ' + m.id)).map(m => <tr key={m.id}>{[m.id, m.tipo, cantidad(m.cantidad), cantidad(m.saldo), cantidad(m.saldo_reserva), nombre(datos.personas, m.actor_id), m.motivo, m.referencia_id ?? '—', m.created_at].map((v, i) => <td key={i} className="border-b p-2">{v}</td>)}</tr>)}</tbody></table></div>
                {datos.movimientos.length >= 100 && <Button variante="secundario" onClick={() => void api<Datos>(base + '/datos?antes=' + datos.movimientos[datos.movimientos.length - 1].id).then(r => setDatos(d => ({ ...d, movimientos: [...d.movimientos, ...r.movimientos] }))).catch(e => setError(e.message))}>Cargar anteriores</Button>}
            </Panel>}
        </Entorno>
    </>;
}
