import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { Head, Link } from '@inertiajs/react';
import { Bell, ClipboardCheck, Gauge, Megaphone, MessageSquare, Plus, Send } from 'lucide-react';
import { useCallback, useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Entorno } from '@/components/empresa/entorno';
import { Button } from '@/components/ui/button';
import { Field, Input, Select, Textarea } from '@/components/ui/field';

type Opcion = { id: number; nombre: string };
type Persona = Opcion & { aprueba: boolean };
type Documento = { id: string; nombre: string };
type Conversacion = { id: number; tipo: string; titulo: string; miembros: number[]; no_leidos: number };
type Mensaje = { id: number; autor: string; autor_id: number; texto: string; fecha: string; adjunto: { nombre: string; href: string } | null };
type Anuncio = { id: number; titulo: string; texto: string; prioridad: string; confirmar: boolean; leido: boolean; fecha: string; destinatarios?: number; confirmaciones?: number };
type Notificacion = { id: number; titulo: string; tipo: string; href: string; leido: boolean; fecha: string };
type Plantilla = Opcion & { version: number; pasos: number[] };
type Solicitud = { id: number; titulo: string; estado: string; paso: number; vence_en: string; plantilla: string; puede_decidir: boolean; documento: { nombre: string; version: number; href: string } | null;
    historial: { paso: number; actor: string; decision: string; motivo: string; fecha: string }[] };
type Datos = { conversaciones: Conversacion[]; anuncios: Anuncio[]; notificaciones: Notificacion[]; silenciados: string[]; plantillas: Plantilla[]; solicitudes: Solicitud[] };
type Reverb = { key: string; host: string; port: number; tls: boolean };
type Props = { reverb: Reverb | null; empresa: Opcion; usuario: number; administrador: boolean; personas: Persona[]; documentos: Documento[]; sedes: Opcion[]; departamentos: Opcion[] };

const secciones = [{ id: 'mensajes', nombre: 'Mensajes', icono: MessageSquare }, { id: 'anuncios', nombre: 'Comunicados', icono: Megaphone },
    { id: 'notificaciones', nombre: 'Notificaciones', icono: Bell }, { id: 'aprobaciones', nombre: 'Aprobaciones', icono: ClipboardCheck }];
const vacio: Datos = { conversaciones: [], anuncios: [], notificaciones: [], silenciados: [], plantillas: [], solicitudes: [] };

async function api<T>(url: string, metodo = 'GET', datos?: object, signal?: AbortSignal): Promise<T> {
    const token = document.cookie.split('; ').find(item => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=');
    const respuesta = await fetch(url, { method: metodo, credentials: 'same-origin', cache: 'no-store', signal,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}) },
        body: datos === undefined ? undefined : JSON.stringify(datos) });
    if (!respuesta.ok) {
        const error = await respuesta.json().catch(() => ({})) as { message?: string; errors?: Record<string, string[]> };
        const detalle = error.errors ? Object.values(error.errors).flat().join(' ') : '';
        throw new Error(detalle || (respuesta.status === 419 ? 'La sesión expiró. Recarga la página.' : respuesta.status === 404 || respuesta.status === 403
            ? 'No tienes acceso a este recurso.' : respuesta.status === 409 ? 'El recurso cambió. Actualiza e inténtalo de nuevo.' : 'No fue posible completar la operación.'));
    }
    return (respuesta.status === 204 ? undefined : await respuesta.json()) as T;
}

function Panel({ titulo, children }: { titulo: string; children: ReactNode }) {
    return <section className="min-w-0 rounded-panel border bg-card p-4 sm:p-5"><h2 className="mb-4 text-lg font-bold">{titulo}</h2>{children}</section>;
}
function Fecha({ fecha }: { fecha: string }) { return <time className="text-xs text-muted-foreground">{fecha}</time>; }
function Adjuntos({ documentos }: { documentos: Documento[] }) {
    return <Field etiqueta="Documento vinculado">{a => <Select {...a} name="documento_id"><option value="">Sin adjunto</option>{documentos.map(d => <option key={d.id} value={d.id}>{d.nombre}</option>)}</Select>}</Field>;
}
function Alcance({ sedes, departamentos }: { sedes: Opcion[]; departamentos: Opcion[] }) {
    return <div className="grid gap-3 sm:grid-cols-2">
        <Field etiqueta="Sede">{a => <Select {...a} name="sede_id"><option value="">Todas las sedes</option>{sedes.map(s => <option key={s.id} value={s.id}>{s.nombre}</option>)}</Select>}</Field>
        <Field etiqueta="Departamento">{a => <Select {...a} name="departamento_id"><option value="">Todos los departamentos</option>{departamentos.map(d => <option key={d.id} value={d.id}>{d.nombre}</option>)}</Select>}</Field>
    </div>;
}
function campo(form: FormData, nombre: string) { return String(form.get(nombre) ?? ''); }
function ambito(form: FormData) { return { sede_id: Number(campo(form, 'sede_id')) || null, departamento_id: Number(campo(form, 'departamento_id')) || null }; }
function usePeticion(base: string, filtro: string, pendientes: boolean) {
    const [datos, cambiar] = useState<Datos>(vacio);
    const [error, cambiarError] = useState('');
    const cargar = useCallback(async (signal?: AbortSignal) => {
        try {
            cambiar(await api<Datos>(base + '/datos?' + new URLSearchParams({ tipo: filtro, pendientes: pendientes ? '1' : '0' }), 'GET', undefined, signal));
            cambiarError('');
        } catch (e) {
            if (!signal?.aborted) { cambiar(vacio); cambiarError(e instanceof Error ? e.message : 'No se pudo conectar'); }
        }
    }, [base, filtro, pendientes]);
    useEffect(() => {
        const abortar = new AbortController();
        void cargar(abortar.signal);
        const intervalo = window.setInterval(() => { if (!document.hidden) void cargar(abortar.signal); }, 5000);
        return () => { abortar.abort(); window.clearInterval(intervalo); };
    }, [cargar]);
    return { datos, error, cargar };
}

export default function Comunicaciones({ reverb, empresa, usuario, administrador, personas, documentos, sedes, departamentos }: Props) {
    const base = '/empresas/' + empresa.id + '/comunicaciones';
    const inicio = new URLSearchParams(window.location.search);
    const [seccion, cambiarSeccion] = useState(inicio.get('seccion') || 'mensajes');
    const [seleccion, elegir] = useState(Number(inicio.get('conversacion')) || 0);
    const [filtro, cambiarFiltro] = useState('');
    const [pendientes, cambiarPendientes] = useState(false);
    const { datos, error, cargar } = usePeticion(base, filtro, pendientes);
    const [mensajes, cambiarMensajes] = useState<Mensaje[]>([]);
    const [problema, cambiarProblema] = useState('');
    const [ocupado, cambiarOcupado] = useState(false);
    const [tipoCanal, cambiarTipo] = useState('directa');
    const [pasos, cambiarPasos] = useState<number[]>([]);
    const [claveMensaje, cambiarClave] = useState(() => crypto.randomUUID());
    const conversacion = datos.conversaciones.find(c => c.id === seleccion);
    const ultimo = useRef(0);
    const refrescarChat = useRef<() => void>(() => {});
    useEffect(() => {
        if (!reverb) return;
        const token = document.cookie.split('; ').find(item => item.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=');
        const echo = new Echo({ broadcaster: 'reverb', Pusher, key: reverb.key, wsHost: reverb.host,
            wsPort: reverb.port, wssPort: reverb.port, forceTLS: reverb.tls, enabledTransports: ['ws', 'wss'],
            authEndpoint: '/broadcasting/auth', auth: { headers: { Accept: 'application/json', ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}) } } });
        const canal = 'empresas.' + empresa.id + '.usuarios.' + usuario;
        const abortar = new AbortController();
        echo.private(canal).listen('.comunicaciones.actualizadas', () => {
            void cargar(abortar.signal);
            refrescarChat.current();
        });
        return () => { abortar.abort(); echo.leave(canal); echo.disconnect(); };
    }, [reverb, empresa.id, usuario, cargar]);
    useEffect(() => {
        cambiarMensajes([]); ultimo.current = 0;
        if (!seleccion || seccion !== 'mensajes') return;
        const abortar = new AbortController();
        async function obtener(inicial: boolean) {
            try {
                const filas = await api<Mensaje[]>(base + '/conversaciones/' + seleccion + '/mensajes' + (inicial ? '' : '?despues=' + ultimo.current), 'GET', undefined, abortar.signal);
                if (abortar.signal.aborted) return;
                if (filas.length) ultimo.current = Math.max(ultimo.current, filas[filas.length - 1].id);
                cambiarMensajes(anterior => [...new Map([...anterior, ...filas].map(fila => [fila.id, fila])).values()].sort((a, b) => a.id - b.id));
            } catch (e) {
                if (!abortar.signal.aborted) { cambiarMensajes([]); cambiarProblema(e instanceof Error ? e.message : 'Error de conexión'); }
            }
        }
        refrescarChat.current = () => { void obtener(false); };
        void obtener(true);
        const intervalo = window.setInterval(() => { if (!document.hidden) void obtener(false); }, 3000);
        return () => { refrescarChat.current = () => {}; abortar.abort(); window.clearInterval(intervalo); };
    }, [base, seleccion, seccion]);

    async function operar(accion: () => Promise<void>) {
        if (ocupado) return;
        cambiarOcupado(true); cambiarProblema('');
        try { await accion(); await cargar(); } catch (e) { cambiarProblema(e instanceof Error ? e.message : 'No fue posible completar la operación'); }
        finally { cambiarOcupado(false); }
    }
    function formulario(evento: FormEvent<HTMLFormElement>, accion: (datos: FormData) => Promise<void>, reiniciar = true) {
        evento.preventDefault();
        const elemento = evento.currentTarget;
        const datosForm = new FormData(elemento);
        void operar(async () => { await accion(datosForm); if (reiniciar) elemento.reset(); });
    }
    function seleccionar(id: number) { elegir(id); cambiarSeccion('mensajes'); cambiarProblema(''); }
    async function anteriores() {
        if (!mensajes.length) return;
        await operar(async () => {
            const filas = await api<Mensaje[]>(base + '/conversaciones/' + seleccion + '/mensajes?antes=' + mensajes[0].id);
            cambiarMensajes(previo => [...new Map([...filas, ...previo].map(m => [m.id, m])).values()].sort((a, b) => a.id - b.id));
        });
    }

    return <>
        <Head title="Comunicaciones"><meta head-key="robots" name="robots" content="noindex, nofollow" /></Head>
        <Entorno ruta={[{ etiqueta: 'Dashboard', href: '/dashboard' }, { etiqueta: 'Comunicaciones' }]} destinos={[{ href: '/dashboard', etiqueta: 'Dashboard', icono: Gauge }, { href: base, etiqueta: 'Comunicaciones', icono: MessageSquare }]}>
            <div className="mb-6 flex flex-wrap items-end justify-between gap-3"><div><p className="text-sm text-muted-foreground">{empresa.nombre}</p><h1 className="text-3xl font-bold">Comunicaciones</h1></div><span className="text-xs text-muted-foreground">Actualización automática</span></div>
            <nav aria-label="Secciones de comunicaciones" className="mb-5 flex flex-wrap gap-2 border-b pb-3">{secciones.map(({ id, nombre, icono: Icono }) =>
                <Button key={id} variante={seccion === id ? 'primario' : 'secundario'} aria-pressed={seccion === id} onClick={() => { cambiarSeccion(id); cambiarProblema(''); }}><Icono />{nombre}</Button>)}</nav>
            {(problema || error) && <p role="alert" className="mb-4 rounded-control border border-destructive p-3 text-sm text-destructive">{problema || error}</p>}
            {seccion === 'mensajes' && <div className="grid gap-4 xl:grid-cols-[19rem_minmax(0,1fr)]">
                <Panel titulo="Conversaciones">
                    <ul className="grid gap-2">{datos.conversaciones.map(c => <li key={c.id}><button type="button" onClick={() => seleccionar(c.id)} className={'flex w-full items-center justify-between rounded-control border p-3 text-left text-sm ' + (seleccion === c.id ? 'bg-accent text-accent-foreground' : 'hover:bg-muted')}><span className="break-words">{c.titulo}</span>{c.no_leidos > 0 && <span className="rounded-control bg-primary px-2 py-1 text-primary-foreground">{c.no_leidos}</span>}</button></li>)}</ul>
                    <form className="mt-4 grid gap-3 border-t pt-4" onSubmit={e => formulario(e, async f => {
                        const r = await api<{ id: number }>(base + '/conversaciones', 'POST', { tipo: tipoCanal, destinatario: Number(campo(f, 'destinatario')) || null, titulo: campo(f, 'titulo') || null, ...ambito(f) });
                        seleccionar(r.id);
                    })}>
                        <Field etiqueta="Nueva conversación">{a => <Select {...a} value={tipoCanal} onChange={e => cambiarTipo(e.target.value)}><option value="directa">Directa</option>{administrador && <option value="canal">Canal organizativo</option>}</Select>}</Field>
                        {tipoCanal === 'directa' ? <Field etiqueta="Destinatario">{a => <Select {...a} name="destinatario" required><option value="">Seleccionar</option>{personas.filter(p => p.id !== usuario).map(p => <option key={p.id} value={p.id}>{p.nombre}</option>)}</Select>}</Field> :
                            <><Field etiqueta="Nombre del canal">{a => <Input {...a} name="titulo" required maxLength={160} />}</Field><Alcance sedes={sedes} departamentos={departamentos} /></>}
                        <Button type="submit" disabled={ocupado}><Plus />Crear conversación</Button>
                    </form>
                </Panel>
                <Panel titulo={conversacion?.titulo || 'Selecciona una conversación'}>
                    {conversacion ? <>
                        <div className="mb-3 flex flex-wrap gap-2"><Button variante="secundario" disabled={!mensajes.length || ocupado} onClick={() => void anteriores()}>Cargar anteriores</Button>
                            <Button variante="secundario" disabled={!mensajes.length || ocupado} onClick={() => void operar(() => api(base + '/conversaciones/' + seleccion + '/lectura', 'PATCH', { mensaje_id: ultimo.current }))}>Marcar leídos</Button></div>
                        <div className="grid max-h-[28rem] gap-3 overflow-y-auto rounded-control bg-background p-3" aria-label="Historial de mensajes">
                            {mensajes.length === 0 && <p className="text-sm text-muted-foreground">No hay mensajes todavía.</p>}
                            {mensajes.map(m => <article key={m.id} className={'max-w-[85%] rounded-control border p-3 ' + (m.autor_id === usuario ? 'ml-auto bg-accent' : 'bg-card')}>
                                <div className="flex flex-wrap items-center gap-2"><strong className="text-xs">{m.autor}</strong><Fecha fecha={m.fecha} /></div><p className="mt-1 whitespace-pre-wrap break-words text-sm">{m.texto}</p>
                                {m.adjunto && <a className="mt-2 block text-sm font-semibold text-primary underline" href={m.adjunto.href}>{m.adjunto.nombre}</a>}
                            </article>)}
                        </div>
                        <form className="mt-4 grid gap-3" onSubmit={e => formulario(e, async f => {
                            await api(base + '/conversaciones/' + seleccion + '/mensajes', 'POST', { clave: claveMensaje, texto: campo(f, 'texto'), documento_id: campo(f, 'documento_id') || null, menciones: f.getAll('menciones').map(Number) });
                            cambiarClave(crypto.randomUUID()); const nuevos = await api<Mensaje[]>(base + '/conversaciones/' + seleccion + '/mensajes?despues=' + ultimo.current);
                            if (nuevos.length) ultimo.current = nuevos[nuevos.length - 1].id;
                            cambiarMensajes(previo => [...new Map([...previo, ...nuevos].map(m => [m.id, m])).values()].sort((a, b) => a.id - b.id));
                        })}>
                            <Field etiqueta="Mensaje">{a => <Textarea {...a} name="texto" maxLength={8000} />}</Field>
                            <Adjuntos documentos={documentos} />
                            <Field etiqueta="Mencionar integrantes (opcional)">{a => <Select {...a} name="menciones" multiple size={3}>{personas.filter(p => conversacion.miembros.includes(p.id) && p.id !== usuario).map(p => <option key={p.id} value={p.id}>{p.nombre}</option>)}</Select>}</Field>
                            <Button type="submit" disabled={ocupado}><Send />Enviar</Button>
                        </form>
                    </> : <p className="text-sm text-muted-foreground">Elige una conversación o crea una nueva.</p>}
                </Panel>
            </div>}
            {seccion === 'anuncios' && <div className="grid gap-4 lg:grid-cols-2">
                <Panel titulo="Comunicados publicados">{!datos.anuncios.length && <p className="text-sm text-muted-foreground">No hay comunicados.</p>}{datos.anuncios.map(a => <article key={a.id} className="mb-3 rounded-control border p-4"><div className="flex justify-between gap-2"><h3 className="font-semibold">{a.titulo}</h3><span className="text-sm font-medium text-muted-foreground">{a.prioridad}</span></div><Fecha fecha={a.fecha} /><p className="my-3 whitespace-pre-wrap break-words text-sm">{a.texto}</p>
                    {a.confirmar && <p className="text-xs font-semibold">{a.leido ? 'Lectura confirmada' : 'Requiere confirmación de lectura'} {a.destinatarios !== undefined && ' · ' + a.confirmaciones + '/' + a.destinatarios}</p>}
                    {!a.leido && <Button variante="secundario" className="mt-2" disabled={ocupado} onClick={() => void operar(() => api(base + '/anuncios/' + a.id + '/lectura', 'PATCH'))}>{a.confirmar ? 'Confirmar lectura' : 'Marcar leído'}</Button>}</article>)}</Panel>
                {administrador && <Panel titulo="Publicar comunicado"><form className="grid gap-3" onSubmit={e => formulario(e, async f => { await api(base + '/anuncios', 'POST', { titulo: campo(f, 'titulo'), texto: campo(f, 'texto'), prioridad: campo(f, 'prioridad'), confirmar: f.has('confirmar'), ...ambito(f) }); })}>
                    <Field etiqueta="Título">{a => <Input {...a} name="titulo" required maxLength={160} />}</Field><Field etiqueta="Contenido">{a => <Textarea {...a} name="texto" required maxLength={8000} />}</Field>
                    <Field etiqueta="Prioridad">{a => <Select {...a} name="prioridad"><option value="normal">Normal</option><option value="alta">Alta</option><option value="urgente">Urgente</option></Select>}</Field><Alcance sedes={sedes} departamentos={departamentos} />
                    <label className="flex items-center gap-2 text-sm"><input type="checkbox" name="confirmar" /> Requerir confirmación de lectura</label><Button type="submit" disabled={ocupado}>Publicar</Button>
                </form></Panel>}
            </div>}
            {seccion === 'notificaciones' && <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <Panel titulo="Centro de notificaciones"><div className="mb-4 flex flex-wrap gap-3"><Select aria-label="Tipo de notificación" value={filtro} onChange={e => cambiarFiltro(e.target.value)} className="max-w-48"><option value="">Todas</option>{['mensaje', 'mencion', 'anuncio', 'aprobacion', 'calidad'].map(t => <option key={t}>{t}</option>)}</Select><label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={pendientes} onChange={e => cambiarPendientes(e.target.checked)} /> Solo no leídas</label></div>
                    {!datos.notificaciones.length && <p className="text-sm text-muted-foreground">No hay avisos.</p>}{datos.notificaciones.map(n => <div key={n.id} className="flex flex-wrap items-center justify-between gap-3 border-b py-3"><div><Link href={n.href} className="font-semibold text-primary hover:underline">{n.titulo}</Link><div><Fecha fecha={n.fecha} /></div></div>{!n.leido && <Button variante="secundario" disabled={ocupado} onClick={() => void operar(() => api(base + '/notificaciones/' + n.id + '/lectura', 'PATCH'))}>Marcar leída</Button>}</div>)}</Panel>
                <Panel titulo="Preferencias"><p className="mb-3 text-sm text-muted-foreground">Silencia avisos no esenciales. Las aprobaciones se mantienen activas.</p><div className="grid gap-3">{['mensaje', 'mencion', 'anuncio'].map(t => <label key={t} className="flex gap-2 text-sm"><input type="checkbox" disabled={ocupado} checked={datos.silenciados.includes(t)} onChange={e => { const lista = e.target.checked ? [...datos.silenciados, t] : datos.silenciados.filter(x => x !== t); void operar(() => api(base + '/preferencias', 'PATCH', { silenciados: lista })); }} />Silenciar {t}</label>)}</div></Panel>
            </div>}
            {seccion === 'aprobaciones' && <div className="grid gap-4 lg:grid-cols-2">
                <Panel titulo="Solicitudes"><div className="grid gap-3">{datos.solicitudes.map(s => <article key={s.id} className="rounded-control border p-4"><div className="flex flex-wrap justify-between gap-2"><h3 className="font-semibold">{s.titulo}</h3><span className="rounded-control bg-muted px-2 py-1 text-xs font-semibold">{s.estado}</span></div><p className="my-1 text-sm text-muted-foreground">{s.plantilla} · Paso {s.paso} · Vence {s.vence_en}</p>
                    {s.documento && <a href={s.documento.href} className="text-sm text-primary underline">{s.documento.nombre} · v{s.documento.version}</a>}
                    {s.historial.map(h => <div key={h.paso} className="mt-2 border-l-2 pl-3 text-sm"><strong>{h.actor} · {h.decision}</strong><p className="break-words">{h.motivo}</p><Fecha fecha={h.fecha} /></div>)}
                    {s.puede_decidir && <form className="mt-3 grid gap-2" onSubmit={e => formulario(e, async f => { await api(base + '/solicitudes/' + s.id + '/decision', 'POST', { paso: s.paso, decision: campo(f, 'decision'), motivo: campo(f, 'motivo') }); })}>
                        <Field etiqueta="Decisión">{a => <Select {...a} name="decision"><option value="aprobar">Aprobar</option><option value="rechazar">Rechazar</option></Select>}</Field><Field etiqueta="Motivo">{a => <Textarea {...a} name="motivo" required maxLength={1000} />}</Field><Button type="submit" disabled={ocupado}>Registrar decisión</Button>
                    </form>}</article>)}{!datos.solicitudes.length && <p className="text-sm text-muted-foreground">No hay solicitudes visibles.</p>}</div></Panel>
                <div className="grid gap-4">
                    <Panel titulo="Nueva solicitud"><form className="grid gap-3" onSubmit={e => formulario(e, async f => { await api(base + '/solicitudes', 'POST', { titulo: campo(f, 'titulo'), plantilla_id: Number(campo(f, 'plantilla_id')), dias: Number(campo(f, 'dias')), documento_id: campo(f, 'documento_id') || null }); })}>
                        <Field etiqueta="Título">{a => <Input {...a} name="titulo" required maxLength={160} />}</Field>
                        <Field etiqueta="Plantilla">{a => <Select {...a} name="plantilla_id" required><option value="">Seleccionar</option>{datos.plantillas.map(p => <option key={p.id} value={p.id}>{p.nombre} · v{p.version}</option>)}</Select>}</Field>
                        <Field etiqueta="Plazo en días">{a => <Input {...a} name="dias" type="number" min={1} max={365} defaultValue={7} required />}</Field><Adjuntos documentos={documentos} /><Button type="submit" disabled={ocupado || !datos.plantillas.length}>Solicitar aprobación</Button>
                    </form></Panel>
                    {administrador && <Panel titulo="Crear versión de plantilla"><form className="grid gap-3" onSubmit={e => formulario(e, async f => { await api(base + '/plantillas', 'POST', { nombre: campo(f, 'nombre'), pasos }); cambiarPasos([]); })}>
                        <Field etiqueta="Nombre de plantilla">{a => <Input {...a} name="nombre" maxLength={120} required />}</Field>
                        <Field etiqueta="Añadir aprobador en orden">{a => <Select {...a} value="" onChange={e => { const id = Number(e.target.value); if (id && !pasos.includes(id) && pasos.length < 10) cambiarPasos([...pasos, id]); }}><option value="">Seleccionar siguiente paso</option>{personas.filter(p => p.aprueba && !pasos.includes(p.id)).map(p => <option key={p.id} value={p.id}>{p.nombre}</option>)}</Select>}</Field>
                        <ol className="grid gap-2">{pasos.map((p, i) => <li key={p} className="flex items-center justify-between rounded-control border px-2 text-sm">Paso {i + 1} · {personas.find(x => x.id === p)?.nombre}<Button variante="discreto" onClick={() => cambiarPasos(pasos.filter(x => x !== p))}>Quitar</Button></li>)}</ol>
                        <Button type="submit" disabled={!pasos.length || ocupado}>Guardar versión</Button>
                    </form></Panel>}
                </div>
            </div>}
        </Entorno>
    </>;
}
