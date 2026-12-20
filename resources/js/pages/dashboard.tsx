import { Link } from '@inertiajs/react';
import { Entorno } from '@/components/empresa/entorno';
import { usePortal } from '@/components/portal/contenido';
import { SeoPortal } from '@/components/portal/marco';
import { DashboardIlustrativo } from '@/components/portal/secciones';

export default function Dashboard({ empresaActiva }: { empresaActiva: { id: number; nombre: string } | null }) {
    const { portal } = usePortal();
    const dashboard = portal.paginas.dashboard;

    return <>
        <SeoPortal />
        <Entorno ruta={[{ etiqueta: portal.paginas.inicio.titulo, href: portal.paginas.inicio.ruta }, { etiqueta: dashboard.titulo }]}>
            <h1 className="text-3xl font-bold tracking-tight">{dashboard.titulo}</h1>
            <p className="mt-2 mb-6 max-w-2xl text-muted-foreground">{dashboard.descripcion}</p>
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-panel border bg-card p-4">
                <div>
                    <p className="text-sm font-semibold">Empresa activa</p>
                    <p className="mt-1 text-sm text-muted-foreground">{empresaActiva?.nombre ?? 'Selecciona una empresa de tus membresías.'}</p>
                </div>
                <div className="flex flex-wrap gap-4 text-sm font-semibold text-primary">
                    {empresaActiva && <Link href={`/empresas/${empresaActiva.id}`} className="hover:underline">Abrir organización</Link>}
                    <Link href="/empresas" className="hover:underline">Seleccionar empresa</Link>
                </div>
            </div>
            <DashboardIlustrativo conEncabezado={false} />
        </Entorno>
    </>;
}
