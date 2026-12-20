import { Head, Link } from '@inertiajs/react';
import { Gauge, Users } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Entorno } from '@/components/empresa/entorno';
import { Button } from '@/components/ui/button';
import { Field, Input, Select } from '@/components/ui/field';

type Opcion = { id: number; nombre: string };
type Persona = Opcion & { codigo: string; cargo_id: number; user_id: number | null; alta_en: string; baja_en: string | null };
type Turno = { id: number; colaborador_id: number; inicio: string; fin: string; cancelado_en: string | null };
type Ausencia = { id: number; colaborador_id: number; solicitante_id: number; inicio: string; fin: string; estado: string; motivo_decision: string | null };
type Competencia = Opcion & { codigo: string; activa: boolean };
type Formacion = { id: number; colaborador_id: number; competencia_id: number; obtenida_en: string; vence_en: string | null; revocada_en: string | null };
type Datos = { colaboradores: Persona[]; cargos: Opcion[]; cuentas: (Opcion & { cargo_id: number })[]; asignaciones: { id: number; colaborador_id: number; cargo_id: number; inicio: string; fin: string | null }[]; turnos: Turno[]; ausencias: Ausencia[]; competencias: Competencia[]; formaciones: Formacion[]; alertas: { id: number; colaborador_id: number; competencia_id: number; vence_en: string; vencida: boolean }[]; expedientes: { id: number; colaborador_id: number; nombre: string; href: string }[]; documentos: { id: string; nombre: string }[] };
const vacio: Datos = { colaboradores: [], cargos: [], cuentas: [], asignaciones: [], turnos: [], ausencias: [], competencias: [], formaciones: [], alertas: [], expedientes: [], documentos: [] };
const texto = (f: FormData, campo: string) => String(f.get(campo) ?? '');
const numero = (f: FormData, campo: string) => Number(texto(f, campo)) || null;
const nombre = (filas: Opcion[], id: number) => filas.find(x => x.id === id)?.nombre ?? '#' + id;

function Panel({ titulo, children }: { titulo: string; children: ReactNode }) {
    return <section className="min-w-0 rounded-panel border bg-card p-4"><h2 className="mb-4 text-lg font-bold">{titulo}</h2>{children}</section>;
}
function Opciones({ filas, campo, etiqueta, valor, requerido = true }: { filas: { id: number | string; nombre: string }[]; campo: string; etiqueta: string; valor?: number | string; requerido?: boolean }) {
    return <Field etiqueta={etiqueta}>{a => <Select {...a} name={campo} defaultValue={valor ?? ''} required={requerido}><option value="">Seleccionar</option>{filas.map(f => <option value={f.id} key={f.id}>{f.nombre}</option>)}</Select>}</Field>;
}
function Texto({ campo, etiqueta, valor = '', max = 160, tipo = 'text', requerido = true, soloLectura = false }: { campo: string; etiqueta: string; valor?: string; max?: number; tipo?: string; requerido?: boolean; soloLectura?: boolean }) {
    return <Field etiqueta={etiqueta}>{a => <Input {...a} name={campo} type={tipo} defaultValue={valor} maxLength={max} required={requerido} readOnly={soloLectura} />}</Field>;
}
function Periodo() {
    return <><Texto campo="inicio" etiqueta="Inicio (hora de la empresa)" tipo="datetime-local" /><Texto campo="fin" etiqueta="Fin (hora de la empresa)" tipo="datetime-local" /></>;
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
export default function TalentoHumano({ empresa, usuario, gestor, administrador }: { empresa: Opcion & { zona_horaria: string }; usuario: number; gestor: boolean; administrador: boolean }) {
    const base = '/empresas/' + empresa.id + '/talento-humano';
    const [datos, setDatos] = useState<Datos>(vacio);
    const [seccion, setSeccion] = useState('personal');
    const [edicion, setEdicion] = useState<Persona | null>(null);
    const [editarCompetencia, setEditarCompetencia] = useState<Competencia | null>(null);
    const [filtro, setFiltro] = useState('');
    const [error, setError] = useState('');
    const [ocupado, setOcupado] = useState(false);
    const claves = useRef<Record<string, { firma: string; clave: string }>>({});
    const cargar = async () => setDatos(await api<Datos>(base + '/datos'));
    useEffect(() => { setDatos(vacio); void cargar().catch(e => setError(e.message)); }, [base]);
    async function operar(ruta: string, contenido: object, metodo = 'POST', idempotente = false) {
        if (ocupado) return false;
        setOcupado(true); setError('');
        const firma = JSON.stringify(contenido);
        if (idempotente && claves.current[ruta]?.firma !== firma) claves.current[ruta] = { firma, clave: crypto.randomUUID() };
        try {
            await api(base + ruta, metodo, idempotente ? { ...contenido, clave: claves.current[ruta].clave } : contenido);
            delete claves.current[ruta];
            await cargar(); return true;
        } catch (e) { setError(e instanceof Error ? e.message : 'Error de conexión'); return false; }
        finally { setOcupado(false); }
    }
    async function enviar(e: FormEvent<HTMLFormElement>, ruta: string, cuerpo: (f: FormData) => object, metodo = 'POST', idempotente = false) {
        e.preventDefault();
        const form = e.currentTarget;
        if (await operar(ruta, cuerpo(new FormData(form)), metodo, idempotente)) {
            form.reset(); setEdicion(null); setEditarCompetencia(null);
        }
    }
    const fecha = (s: string) => new Date(s.replace(' ', 'T') + 'Z').toLocaleString('es-CO', { timeZone: empresa.zona_horaria });
    const activos = datos.colaboradores.filter(p => !p.baja_en);
    const visible = (id: number) => nombre(datos.colaboradores, id).toLocaleLowerCase().includes(filtro.toLocaleLowerCase());
    const periodo = (f: FormData) => ({ colaborador_id: numero(f, 'colaborador_id'), inicio: texto(f, 'inicio'), fin: texto(f, 'fin') });
    return <>
        <Head title="Talento Humano"><meta head-key="robots" name="robots" content="noindex, nofollow" /></Head>
        <Entorno ruta={[{ etiqueta: 'Dashboard', href: '/dashboard' }, { etiqueta: 'Talento Humano' }]} destinos={[{ href: '/dashboard', etiqueta: 'Dashboard', icono: Gauge }, { href: base, etiqueta: 'Talento Humano', icono: Users }]}>
            <h1 className="text-3xl font-bold">Talento Humano</h1><p className="my-2 text-muted-foreground">{empresa.nombre} · {empresa.zona_horaria}</p>
            <div className="my-4 grid gap-3 sm:grid-cols-3"><Panel titulo="Colaboradores visibles"><p className="text-2xl font-semibold">{activos.length}</p></Panel><Panel titulo="Ausencias pendientes"><p className="text-2xl font-semibold">{datos.ausencias.filter(a => a.estado === 'pendiente').length}</p></Panel><Panel titulo="Vigencias por revisar"><p className="text-2xl font-semibold">{datos.alertas.length}</p></Panel></div>
            <nav className="my-4 flex flex-wrap gap-2" aria-label="Secciones">{Object.entries({ personal: 'Personal', turnos: 'Turnos', ausencias: 'Ausencias', formacion: 'Formación', expedientes: 'Expedientes' }).map(([id, etiqueta]) => <Button key={id} variante={seccion === id ? 'primario' : 'secundario'} aria-pressed={seccion === id} onClick={() => setSeccion(id)}>{etiqueta}</Button>)}</nav>
            {error && <p className="mb-4 rounded-control border border-destructive p-3 text-destructive" role="alert">{error}</p>}
            <div className="mb-4"><Field etiqueta="Filtrar por colaborador">{a => <Input {...a} value={filtro} onChange={e => setFiltro(e.target.value)} />}</Field></div>
            {seccion === 'personal' && <div className="grid gap-4 xl:grid-cols-2">
                <Panel titulo={gestor ? 'Colaboradores' : 'Mi registro laboral'}>
                    {datos.colaboradores.filter(x => visible(x.id)).map(p => <article className="border-b py-3" key={p.id}><b>{p.codigo} · {p.nombre}</b><p className="text-sm">{nombre(datos.cargos, p.cargo_id)} · Alta: {p.alta_en} · {p.baja_en ? 'Retirado' : 'Activo'}</p>
                        {gestor && !p.baja_en && <div className="mt-2 flex gap-2"><Button variante="secundario" onClick={() => setEdicion(p)}>Editar</Button>{(administrador || !p.user_id) && p.user_id !== usuario && <Button variante="secundario" disabled={ocupado} onClick={() => { if (window.confirm('¿Registrar la baja definitiva conservando el historial?')) void operar('/colaboradores/' + p.id + '/baja', {}, 'PATCH'); }}>Registrar baja</Button>}</div>}
                        <details className="mt-2 text-sm"><summary>Historial de asignaciones</summary>{datos.asignaciones.filter(x => x.colaborador_id === p.id).map(x => <p className="py-1" key={x.id}>{nombre(datos.cargos, x.cargo_id)} · {fecha(x.inicio)} — {x.fin ? fecha(x.fin) : 'Actual'}</p>)}</details></article>)}
                    {!datos.colaboradores.length && <p className="text-sm text-muted-foreground">No hay colaboradores en tu alcance.</p>}
                </Panel>
                {gestor && <Panel titulo={edicion ? 'Editar colaborador' : 'Alta de colaborador'}>
                    <form key={edicion?.id ?? 'nuevo'} className="grid gap-3" onSubmit={e => void enviar(e, '/colaboradores' + (edicion ? '/' + edicion.id : ''), f => ({ codigo: texto(f, 'codigo'), nombre: texto(f, 'nombre'), cargo_id: numero(f, 'cargo_id'), user_id: edicion ? edicion.user_id : numero(f, 'user_id'), alta_en: texto(f, 'alta_en') }), edicion ? 'PUT' : 'POST')}>
                        <Texto campo="codigo" etiqueta="Código laboral" valor={edicion?.codigo} max={40} /><Texto campo="nombre" etiqueta="Nombre" valor={edicion?.nombre} />
                        <Opciones campo="cargo_id" etiqueta="Cargo" filas={datos.cargos} valor={edicion?.cargo_id} />
                        {!edicion && <Opciones campo="user_id" etiqueta="Cuenta existente (opcional, mismo cargo)" filas={datos.cuentas} requerido={false} />}
                        <Texto campo="alta_en" etiqueta="Fecha de alta" tipo="date" valor={edicion?.alta_en} soloLectura={!!edicion} /><Button type="submit" disabled={ocupado}>Guardar</Button>
                        {edicion && <Button type="button" variante="secundario" onClick={() => setEdicion(null)}>Cancelar edición</Button>}
                    </form><Link href={'/empresas/' + empresa.id} className="mt-3 inline-block text-sm text-primary underline">Gestionar cargos y membresías</Link>
                </Panel>}
            </div>}
            {seccion === 'turnos' && <div className="grid gap-4 xl:grid-cols-2"><Panel titulo="Turnos asignados">
                {datos.turnos.filter(x => visible(x.colaborador_id)).map(t => <article key={t.id} className="border-b py-3"><b>{nombre(datos.colaboradores, t.colaborador_id)}</b><p className="text-sm">{fecha(t.inicio)} — {fecha(t.fin)} · {t.cancelado_en ? 'Cancelado' : 'Asignado'}</p>{gestor && !t.cancelado_en && <Button variante="secundario" disabled={ocupado} onClick={() => void operar('/turnos/' + t.id + '/cancelar', {}, 'PATCH')}>Cancelar turno</Button>}</article>)}
            </Panel>{gestor && <Panel titulo="Asignar turno"><form className="grid gap-3" onSubmit={e => void enviar(e, '/turnos', periodo)}><Opciones campo="colaborador_id" etiqueta="Colaborador" filas={activos} /><Periodo /><Button type="submit" disabled={ocupado}>Asignar</Button></form></Panel>}</div>}
            {seccion === 'ausencias' && <div className="grid gap-4 xl:grid-cols-2"><Panel titulo="Solicitudes de ausencia">
                {datos.ausencias.filter(x => visible(x.colaborador_id)).map(a => <article key={a.id} className="mb-3 rounded-control border p-3"><b>{nombre(datos.colaboradores, a.colaborador_id)}</b><p className="text-sm">{fecha(a.inicio)} — {fecha(a.fin)} · {a.estado}</p>{a.motivo_decision && <p className="text-sm">Decisión: {a.motivo_decision}</p>}
                    {gestor && a.estado === 'pendiente' && a.solicitante_id !== usuario && datos.colaboradores.find(p => p.id === a.colaborador_id)?.user_id !== usuario && <form className="mt-3 grid gap-2" onSubmit={e => void enviar(e, '/ausencias/' + a.id + '/decision', f => ({ decision: texto(f, 'decision'), motivo: texto(f, 'motivo') }))}><Field etiqueta="Decisión">{p => <Select {...p} name="decision"><option value="aprobar">Aprobar</option><option value="rechazar">Rechazar</option></Select>}</Field><Texto campo="motivo" etiqueta="Motivo administrativo (sin diagnósticos)" max={500} /><Button type="submit" disabled={ocupado}>Registrar decisión</Button></form>}</article>)}
                </Panel><Panel titulo="Solicitar ausencia"><form className="grid gap-3" onSubmit={e => void enviar(e, '/ausencias', periodo, 'POST', true)}><Opciones campo="colaborador_id" etiqueta="Colaborador" filas={activos} /><Periodo /><Button type="submit" disabled={ocupado || !activos.length}>Solicitar</Button></form><p className="mt-3 text-sm text-muted-foreground">No registres diagnósticos médicos ni datos sensibles en esta solicitud.</p></Panel></div>}
            {seccion === 'formacion' && <div className="grid gap-4 xl:grid-cols-2"><Panel titulo="Alertas de formación (30 días)">
                {datos.alertas.filter(x => visible(x.colaborador_id)).map(a => <div key={a.id} className="border-b py-2"><b>{nombre(datos.colaboradores, a.colaborador_id)} · {nombre(datos.competencias, a.competencia_id)}</b><p className="text-sm">{a.vencida ? 'Vencida' : 'Por vencer'}: {a.vence_en}</p></div>)}{!datos.alertas.length && <p className="text-sm text-muted-foreground">Sin alertas.</p>}
                <h3 className="mt-5 font-bold">Formaciones registradas</h3>{datos.formaciones.filter(x => visible(x.colaborador_id)).map(f => <article key={f.id} className="border-b py-3"><b>{nombre(datos.colaboradores, f.colaborador_id)} · {nombre(datos.competencias, f.competencia_id)}</b><p className="text-sm">Obtenida: {f.obtenida_en} · Vence: {f.vence_en ?? 'Sin vencimiento'} · {f.revocada_en ? 'Revocada' : 'Registrada'}</p>{gestor && !f.revocada_en && <Button variante="secundario" disabled={ocupado} onClick={() => void operar('/formaciones/' + f.id + '/revocar', {}, 'PATCH')}>Revocar certificado</Button>}</article>)}
            </Panel><div className="grid gap-4">
                {administrador && gestor && <Panel titulo={editarCompetencia ? 'Editar competencia' : 'Catálogo de competencias'}>
                    {datos.competencias.map(c => <div className="flex items-center justify-between border-b py-2" key={c.id}><span>{c.codigo} · {c.nombre} · {c.activa ? 'Activa' : 'Inactiva'}</span><Button variante="secundario" onClick={() => setEditarCompetencia(c)}>Editar</Button></div>)}
                    <form key={editarCompetencia?.id ?? 'nuevo'} className="mt-3 grid gap-3" onSubmit={e => void enviar(e, '/competencias' + (editarCompetencia ? '/' + editarCompetencia.id : ''), f => ({ codigo: texto(f, 'codigo'), nombre: texto(f, 'nombre'), activa: texto(f, 'activa') === '1' }), editarCompetencia ? 'PUT' : 'POST')}><Texto campo="codigo" etiqueta="Código" max={40} valor={editarCompetencia?.codigo} /><Texto campo="nombre" etiqueta="Nombre" valor={editarCompetencia?.nombre} /><Field etiqueta="Estado">{a => <Select {...a} name="activa" defaultValue={editarCompetencia?.activa === false ? '0' : '1'}><option value="1">Activa</option><option value="0">Inactiva</option></Select>}</Field><Button type="submit" disabled={ocupado}>Guardar competencia</Button></form>
                </Panel>}
                {gestor && <Panel titulo="Registrar formación o certificación"><form className="grid gap-3" onSubmit={e => void enviar(e, '/formaciones', f => ({ colaborador_id: numero(f, 'colaborador_id'), competencia_id: numero(f, 'competencia_id'), obtenida_en: texto(f, 'obtenida_en'), vence_en: texto(f, 'vence_en') || null }))}><Opciones campo="colaborador_id" etiqueta="Colaborador" filas={activos} /><Opciones campo="competencia_id" etiqueta="Competencia" filas={datos.competencias.filter(c => c.activa)} /><Texto campo="obtenida_en" etiqueta="Obtenida" tipo="date" /><Texto campo="vence_en" etiqueta="Vence (opcional)" tipo="date" requerido={false} /><Button type="submit" disabled={ocupado}>Registrar</Button></form></Panel>}
            </div></div>}
            {seccion === 'expedientes' && <div className="grid gap-4 xl:grid-cols-2"><Panel titulo="Expedientes autorizados">
                {datos.expedientes.filter(x => visible(x.colaborador_id)).map(x => <div className="border-b py-3" key={x.id}><b>{nombre(datos.colaboradores, x.colaborador_id)}</b><p><a className="text-primary underline" href={x.href}>{x.nombre}</a></p></div>)}{!datos.expedientes.length && <p className="text-sm text-muted-foreground">No hay documentos autorizados.</p>}
            </Panel>{gestor && <Panel titulo="Vincular expediente"><p className="mb-3 text-sm text-muted-foreground">Selecciona un archivo individual de la raíz documental. El enlace añade una restricción laboral; no concede permisos de descarga.</p>
                {datos.colaboradores.filter(x => visible(x.id)).map(p => <form key={p.id} className="mb-3 grid gap-2 border-b pb-3" onSubmit={e => void enviar(e, '/colaboradores/' + p.id + '/expedientes', f => ({ documento_id: texto(f, 'documento_id') }))}><b>{p.nombre}</b><Opciones campo="documento_id" etiqueta="Archivo" filas={datos.documentos} /><Button type="submit" disabled={ocupado || !datos.documentos.length}>Vincular</Button></form>)}
            </Panel>}</div>}
        </Entorno>
    </>;
}
