import { Deferred, Head, Link } from '@inertiajs/react';
import {
    Activity, ArrowUpRight, Bell, Building2, CalendarDays, ClipboardCheck, FileText,
    Gauge, LayoutGrid, ListChecks, Megaphone, MessageSquare, ShieldAlert,
} from 'lucide-react';
import { lazy, Suspense } from 'react';
import { Entorno } from '@/components/empresa/entorno';
import { Estado, Etiqueta } from '@/components/empresa/estado';
import { HerramientasDashboard } from '@/components/dashboard/herramientas';
import { PersonalizarDashboard } from '@/components/dashboard/personalizar';
import type { PreferenciasDashboard, RegistroDashboard } from '@/components/dashboard/tipos';
import { Card, CardContent, CardHeader } from '@/components/ui/card';

const ListaWidget = lazy(() => import('@/components/dashboard/lista-widget'));
const iconos = {
    indicadores: Gauge, tareas: ListChecks, aprobaciones: ClipboardCheck, actividad: Activity, calendario: CalendarDays,
    comunicados: Megaphone, documentos: FileText, modulos: LayoutGrid, alertas: ShieldAlert,
};
type Opcion = { id: number; nombre: string };
type Props = {
    empresas: Opcion[];
    empresaActiva: (Opcion & { zona_horaria: string; es_demostracion: boolean }) | null;
    sedeActiva: number | null;
    sedes: Opcion[];
    rol: string | null;
    puedeIncorporar: boolean;
    cargo: string | null;
    departamento: string | null;
    talento: string | null;
    administracion: string | null;
    organizacion: string | null;
    auditoria: string | null;
    documentos: string | null;
    widgets: Record<string, string>;
    preferencias: PreferenciasDashboard | null;
    contenido?: Record<string, RegistroDashboard[]> | null;
};

function CargaWidgets() {
    return <div role="status"><Estado tipo="carga" titulo="Cargando datos del espacio de trabajo" /></div>;
}

export default function Dashboard({ empresas, empresaActiva, sedes, sedeActiva, rol, puedeIncorporar, cargo, departamento, talento, administracion, organizacion, auditoria, documentos, widgets, preferencias, contenido }: Props) {
    const claves = Object.keys(widgets);
    const orden = [...new Set([...(preferencias?.orden ?? []), ...claves])].filter(clave => claves.includes(clave));
    const ocultos = (preferencias?.ocultos ?? []).filter(clave => claves.includes(clave));
    const visibles = orden.filter(clave => !ocultos.includes(clave));

    const destinos = [{ href: '/dashboard', etiqueta: 'Dashboard', icono: Gauge }];
    if (talento) destinos.push({ href: talento, etiqueta: 'Talento Humano', icono: ClipboardCheck });
    if (administracion) destinos.push({ href: administracion, etiqueta: 'Administración e inventario', icono: LayoutGrid });
    if (organizacion) destinos.push({ href: organizacion, etiqueta: 'Organización activa', icono: Building2 });

    if (documentos) destinos.push({ href: documentos, etiqueta: 'Documentos', icono: FileText });
    if (empresaActiva) destinos.push({ href: '/empresas/' + empresaActiva.id + '/comunicaciones', etiqueta: 'Comunicaciones', icono: MessageSquare });
    if (auditoria) destinos.push({ href: auditoria, etiqueta: 'Auditoría', icono: ShieldAlert });

    return <>
        <Head title="Dashboard"><meta head-key="robots" name="robots" content="noindex, nofollow" /></Head>
        <Entorno ruta={[{ etiqueta: 'Inicio', href: '/' }, { etiqueta: 'Dashboard' }]}
            destinos={destinos}
            herramientas={<HerramientasDashboard empresas={empresas} empresa={empresaActiva?.id ?? null} sedes={sedes} sede={sedeActiva}
                notificaciones={contenido?.notificaciones} mensajes={contenido?.mensajes} />}>
            <div className="grid min-w-0 gap-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0">
                        {empresaActiva?.es_demostracion && <div className="mb-2"><Etiqueta tipo="aviso">Demostración · Datos ficticios</Etiqueta></div>}
                        <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Dashboard</h1>
                        <p className="mt-2 wrap-anywhere text-muted-foreground">
                            {empresaActiva ? [empresaActiva.nombre, rol === 'administrador' ? 'Administrador empresarial' : 'Integrante', cargo, departamento].filter(Boolean).join(' · ') : 'Selecciona una empresa para acceder a tu espacio de trabajo.'}
                        </p>
                    </div>
                    {empresaActiva && <PersonalizarDashboard key={empresaActiva.id} empresa={empresaActiva.id} widgets={widgets} orden={orden} ocultos={ocultos} />}
                </div>
                <section aria-labelledby="accesos-rapidos" className="rounded-panel border bg-card px-4 py-3 sm:px-5">
                    <h2 id="accesos-rapidos" className="text-sm font-bold">Accesos rápidos</h2>
                    <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm font-semibold text-primary">
                        {empresaActiva && <Link href={'/empresas/' + empresaActiva.id + '/comunicaciones'} className="inline-flex min-h-10 items-center gap-1 hover:underline">Comunicaciones <ArrowUpRight className="size-4" aria-hidden="true" /></Link>}
                        {talento && <Link href={talento} className="inline-flex min-h-10 items-center gap-1 hover:underline">Talento Humano <ArrowUpRight className="size-4" aria-hidden="true" /></Link>}
                        {administracion && <Link href={administracion} className="inline-flex min-h-10 items-center gap-1 hover:underline">Administración e inventario <ArrowUpRight className="size-4" aria-hidden="true" /></Link>}
                        {documentos && <Link href={documentos} className="inline-flex min-h-10 items-center gap-1 hover:underline">Documentos <ArrowUpRight className="size-4" aria-hidden="true" /></Link>}
                        {organizacion && <Link href={organizacion} className="inline-flex min-h-10 items-center gap-1 hover:underline">
                            Abrir organización <ArrowUpRight className="size-4" aria-hidden="true" />
                        </Link>}
                        <Link href="/empresas" className="inline-flex min-h-10 items-center gap-1 hover:underline">Mis empresas <ArrowUpRight className="size-4" aria-hidden="true" /></Link>
                        <Link href="/cuenta" className="inline-flex min-h-10 items-center gap-1 hover:underline">Perfil y preferencias <ArrowUpRight className="size-4" aria-hidden="true" /></Link>
                    </div>
                </section>

                {!empresaActiva && <section className="rounded-panel border bg-card p-4">
                    <h2 className="font-bold">Configura tu espacio de trabajo</h2>
                    <p className="mt-2 text-sm text-muted-foreground">{empresas.length ? 'Selecciona una empresa para continuar.' : 'Solicita una membresía al administrador o incorpora una empresa si tienes autorización.'}</p>
                    <div className="mt-3 flex flex-wrap gap-4 text-sm font-semibold text-primary">
                        <Link href="/empresas">Mis empresas</Link>
                        {puedeIncorporar && <Link href="/empresas/incorporar">Incorporar empresa</Link>}
                    </div>
                </section>}
                {!empresaActiva ? <Estado tipo="vacio" titulo={empresas.length ? 'Sin empresa activa' : 'Sin membresías activas'}
                    detalle={empresas.length ? 'Selecciona una empresa en la barra superior.' : 'Un administrador empresarial puede asignarte una membresía.'} />
                    : visibles.length === 0 ? <Estado tipo="vacio" titulo="Configuraste todos los widgets como ocultos" detalle="Puedes mostrarlos de nuevo desde Personalizar." />
                    : <Deferred data="contenido" fallback={<CargaWidgets />}>
                        <div className="grid min-w-0 gap-4 md:grid-cols-2 xl:grid-cols-3" aria-label="Widgets empresariales">
                            {visibles.map(clave => {
                                const Icono = iconos[clave as keyof typeof iconos] ?? Bell;
                                const datos = contenido?.[clave] ?? [];
                                return <Card key={clave} className={clave === 'indicadores' ? 'md:col-span-2 xl:col-span-3' : undefined}>
                                    <CardHeader className="flex-row items-center gap-3">
                                        <div className="grid size-9 shrink-0 place-items-center rounded-control bg-accent text-accent-foreground">
                                            <Icono aria-hidden="true" className="size-5" />
                                        </div>
                                        <h2 className="font-bold">{widgets[clave]}</h2>
                                    </CardHeader>
                                    <CardContent>
                                        {clave === 'indicadores' ? <dl className="grid gap-3 sm:grid-cols-3">
                                            {datos.map(indicador => <div key={indicador.titulo} className="rounded-control border bg-background p-4">
                                                <dt className="text-sm font-medium text-muted-foreground">{indicador.titulo}</dt>
                                                <dd className="mt-1 text-3xl font-bold tabular-nums">{indicador.valor}</dd>
                                            </div>)}
                                        </dl> : <Suspense fallback={<CargaWidgets />}><ListaWidget id={clave} datos={datos} zona={empresaActiva.zona_horaria} /></Suspense>}
                                    </CardContent>
                                </Card>;
                            })}
                        </div>
                    </Deferred>}
            </div>
        </Entorno>
    </>;
}
