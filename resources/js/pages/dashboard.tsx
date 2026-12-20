import { Entorno } from '@/components/empresa/entorno';
import { usePortal } from '@/components/portal/contenido';
import { SeoPortal } from '@/components/portal/marco';
import { DashboardIlustrativo } from '@/components/portal/secciones';

export default function Dashboard() {
    const { portal } = usePortal();
    const dashboard = portal.paginas.dashboard;

    return <>
        <SeoPortal />
        <Entorno ruta={[{ etiqueta: portal.paginas.inicio.titulo, href: portal.paginas.inicio.ruta }, { etiqueta: dashboard.titulo }]}>
            <h1 className="text-3xl font-bold tracking-tight">{dashboard.titulo}</h1>
            <p className="mt-2 mb-6 max-w-2xl text-muted-foreground">{dashboard.descripcion}</p>
            <DashboardIlustrativo conEncabezado={false} />
        </Entorno>
    </>;
}
