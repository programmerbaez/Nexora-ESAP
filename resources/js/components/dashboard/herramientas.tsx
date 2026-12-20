import { Link, router } from '@inertiajs/react';
import { Bell, Building2, MapPin, MessageSquare, Search } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Estado } from '@/components/empresa/estado';
import { Button } from '@/components/ui/button';
import { Ventana } from '@/components/ui/dialog';
import { Field, Input, Select } from '@/components/ui/field';
import type { RegistroDashboard } from './tipos';

type Opcion = { id: number; nombre: string };
type Destino = { titulo: string; detalle: string; href: string };

function Buscador({ empresa, desactivado }: { empresa: number; desactivado: boolean }) {
    const [texto, cambiarTexto] = useState('');
    const [resultados, cambiarResultados] = useState<Destino[] | null>(null);
    const [estado, cambiarEstado] = useState<'inicio' | 'cargando' | 'error'>('inicio');
    const peticion = useRef<AbortController | null>(null);
    useEffect(() => () => peticion.current?.abort(), []);

    async function buscar(evento: FormEvent) {
        evento.preventDefault();
        peticion.current?.abort();
        const control = new AbortController();
        peticion.current = control;
        cambiarEstado('cargando');
        cambiarResultados(null);
        try {
            const argumentos = new URLSearchParams({ q: texto.trim(), empresa_id: String(empresa) });
            const respuesta = await fetch(`/dashboard/buscar?${argumentos}`, {
                headers: { Accept: 'application/json' },
                signal: control.signal,
                cache: 'no-store',
            });
            if (!respuesta.ok) throw new Error();
            const datos: Destino[] = await respuesta.json();
            if (control.signal.aborted) return;
            cambiarResultados(datos);
            cambiarEstado('inicio');
        } catch {
            if (!control.signal.aborted) cambiarEstado('error');
        }
    }

    return <Ventana titulo="Buscar en la organización" descripcion="Consulta sedes, plantas, departamentos, centros de costos y cargos visibles."
        disparador={<Button variante="secundario" icono disabled={desactivado} aria-label="Buscar en la organización"><Search aria-hidden="true" /></Button>}>
        <form onSubmit={buscar} className="grid gap-3">
            <Field etiqueta="Nombre o código">
                {atributos => <Input {...atributos} type="search" minLength={2} maxLength={80} required value={texto}
                    onChange={evento => cambiarTexto(evento.target.value)} />}
            </Field>
            <div><Button type="submit" disabled={estado === 'cargando'}>Buscar</Button></div>
        </form>
        <div className="mt-4" aria-live="polite">
            {estado === 'cargando' && <Estado tipo="carga" titulo="Buscando resultados" />}
            {estado === 'error' && <Estado tipo="error" titulo="La búsqueda no está disponible" detalle="Comprueba el contexto de empresa y vuelve a intentarlo." />}
            {resultados?.length === 0 && <Estado tipo="vacio" titulo="Sin coincidencias" />}
            {!!resultados?.length && <ul className="divide-y">
                {resultados.map((item, indice) => <li key={`${item.titulo}-${indice}`}>
                    <Link href={item.href} className="block rounded-control px-2 py-2.5 hover:bg-muted">
                        <span className="block wrap-anywhere font-semibold text-primary">{item.titulo}</span>
                        <span className="block text-sm text-muted-foreground">{item.detalle}</span>
                    </Link>
                </li>)}
            </ul>}
        </div>
    </Ventana>;
}

function Bandeja({ tipo, registros, desactivada, empresa }: { empresa: number; desactivada: boolean; tipo: 'notificaciones' | 'mensajes'; registros?: RegistroDashboard[] }) {
    const notificaciones = tipo === 'notificaciones';
    const Icono = notificaciones ? Bell : MessageSquare;
    const titulo = notificaciones ? 'Centro de notificaciones' : 'Mensajes';
    return <Ventana posicion="derecha" titulo={titulo} descripcion={notificaciones ? 'Avisos recientes de tu espacio de trabajo.' : 'Consulta las conversaciones del espacio empresarial.'}
        disparador={<Button variante="secundario" icono disabled={desactivada} aria-label={titulo} className="relative"><Icono aria-hidden="true" />
            {!!registros?.length && <span aria-hidden="true" className="absolute top-1 right-1 size-2 rounded-full bg-primary" />}
        </Button>}>
        {registros === undefined ? <Estado tipo="carga" titulo="Cargando bandeja" />
            : registros.length ? <ul className="divide-y">
                {registros.map((registro, indice) => <li className="py-3" key={`${registro.titulo}-${indice}`}>
                    <p className="text-sm font-semibold">{registro.href ? <Link href={registro.href} className="text-primary hover:underline">{registro.titulo}</Link> : registro.titulo}</p>
                    {registro.ficticio && <p className="text-xs font-semibold text-muted-foreground">Datos ficticios</p>}
                    {registro.detalle && <p className="mt-1 text-sm text-muted-foreground">{registro.detalle}</p>}
                </li>)}
            </ul> : <Estado tipo="vacio" titulo={notificaciones ? 'Sin notificaciones recientes' : 'Sin mensajes recientes'}
                detalle={notificaciones ? undefined : 'Abre comunicaciones para iniciar una conversación.'} />}
        <Link className="mt-4 inline-block text-sm font-semibold text-primary hover:underline" href={'/empresas/' + empresa + '/comunicaciones?seccion=' + tipo}>Abrir {titulo.toLowerCase()}</Link>
    </Ventana>;
}

export function HerramientasDashboard({ empresas, empresa, sedes, sede, notificaciones, mensajes }: {
    empresas: Opcion[]; empresa: number | null; sedes: Opcion[]; sede: number | null;
    notificaciones?: RegistroDashboard[]; mensajes?: RegistroDashboard[];
}) {
    const [cambiando, cambiar] = useState(false);
    function seleccionar(empresaId: number, sedeId: number | null) {
        router.post('/dashboard/contexto', { empresa_id: empresaId, sede_id: sedeId }, {
            onStart: () => cambiar(true), onFinish: () => cambiar(false),
        });
    }

    return <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="flex min-w-0 flex-wrap gap-2">
            <div className="relative min-w-0 max-w-full">
                <Building2 className="pointer-events-none absolute top-3 left-3 size-4 text-muted-foreground" aria-hidden="true" />
                <Select aria-label="Empresa activa" className="max-w-full pl-9 sm:max-w-64" disabled={!empresas.length || cambiando}
                    value={empresa ?? ''} onChange={evento => seleccionar(Number(evento.target.value), null)}>
                    <option value="" disabled>{empresas.length ? 'Seleccionar empresa' : 'Sin empresas asignadas'}</option>
                    {empresas.map(item => <option key={item.id} value={item.id}>{item.nombre}</option>)}
                </Select>
            </div>
            {empresa !== null && <div className="relative min-w-0 max-w-full">
                <MapPin className="pointer-events-none absolute top-3 left-3 size-4 text-muted-foreground" aria-hidden="true" />
                <Select aria-label="Sede activa" className="max-w-full pl-9 sm:max-w-56" disabled={!sedes.length || cambiando}
                    value={sede ?? ''} onChange={evento => seleccionar(empresa, evento.target.value ? Number(evento.target.value) : null)}>
                    <option value="">{sedes.length ? 'Todas las sedes visibles' : 'Sin sedes asignadas'}</option>
                    {sedes.map(item => <option key={item.id} value={item.id}>{item.nombre}</option>)}
                </Select>
            </div>}
        </div>
        {empresa !== null && <div className="flex gap-2">
            <Buscador key={`${empresa}-${sede}`} empresa={empresa} desactivado={cambiando} />
            <Bandeja empresa={empresa} tipo="notificaciones" registros={notificaciones} desactivada={cambiando} />
            <Bandeja empresa={empresa} tipo="mensajes" registros={mensajes} desactivada={cambiando} />
        </div>}
    </div>;
}
