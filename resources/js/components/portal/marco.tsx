import { Head, Link } from '@inertiajs/react';
import { ArrowUpRight, Layers3, Menu } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Ventana } from '@/components/ui/dialog';
import { SelectorTema } from '@/components/ui/selector-tema';
import { cn } from '@/lib/utils';
import { usePortal } from './contenido';

export const contenedorPortal = 'mx-auto w-full max-w-[82rem] px-5 sm:px-8 lg:px-12';

export function SeoPortal() {
    const { metadatos, portal } = usePortal();
    const { titulo, descripcion, url, imagen, noindex } = metadatos;
    return <Head title={titulo}>
        <meta head-key="description" name="description" content={descripcion} />
        <meta head-key="og-title" property="og:title" content={`${titulo} · ${portal.nombre}`} />
        <meta head-key="og-description" property="og:description" content={descripcion} />
        <meta head-key="og-url" property="og:url" content={url} />
        <meta head-key="og-image" property="og:image" content={imagen} />
        {noindex ? <meta head-key="robots" name="robots" content="noindex, nofollow" /> : <link head-key="canonical" rel="canonical" href={url} />}
    </Head>;
}

function Marca({ pie = false }: { pie?: boolean }) {
    const { portal } = usePortal();
    return <Link href={portal.paginas.inicio.ruta} className={cn('inline-flex w-fit shrink-0 items-center gap-2.5 rounded-control text-lg font-bold tracking-tight', pie && 'text-white focus-visible:outline-white')}>
        <span className={cn('grid size-9 place-items-center rounded-control text-white', pie ? 'bg-white/12' : 'bg-portal-oscuro')}>
            <Layers3 className="size-5 text-portal-menta" aria-hidden="true" />
        </span>
        {portal.nombre}
    </Link>;
}

function AccesoPortal() {
    const { portal, autenticado } = usePortal();
    const acceso = portal.paginas[autenticado ? 'dashboard' : 'acceso'];
    return <Link href={acceso.ruta} className="inline-flex min-h-10 items-center justify-center gap-1.5 rounded-control bg-primary px-3.5 py-2 text-sm font-semibold whitespace-nowrap text-primary-foreground hover:bg-primary-hover">
        {autenticado ? 'Ir al dashboard' : acceso.titulo}
        <ArrowUpRight className="size-4" aria-hidden="true" />
    </Link>;
}

function CabeceraPortal() {
    const { portal, pagina, autenticado } = usePortal();
    const [menuAbierto, cambiarMenu] = useState(false);

    const enlaces = portal.navegacion.map(clave => {
        const destino = portal.paginas[clave];
        return <Link key={clave} href={destino.ruta} aria-current={pagina === clave ? 'page' : undefined} onClick={() => cambiarMenu(false)}
            className="inline-flex min-h-11 items-center rounded-control px-2.5 text-sm font-semibold whitespace-nowrap text-muted-foreground hover:bg-muted hover:text-foreground aria-[current=page]:text-primary">
            {destino.titulo}
        </Link>;
    });

    return <header className="sticky top-0 z-20 border-b bg-card">
        <div className={cn(contenedorPortal, 'flex min-h-[4.5rem] items-center justify-between gap-3')}>
            <Marca />
            <nav aria-label="Navegación principal" className="hidden items-center xl:flex">{enlaces}</nav>
            <div className="hidden items-center gap-2 xl:flex"><SelectorTema /><AccesoPortal /></div>
            <div className="flex items-center gap-2 xl:hidden">
                <div className="hidden sm:block"><SelectorTema /></div>
                {autenticado && <div className="hidden md:block"><AccesoPortal /></div>}
                <Ventana titulo="Navegación" descripcion="Secciones del portal de Nexora ERP." posicion="derecha"
                    abierto={menuAbierto} alCambiar={cambiarMenu}
                    disparador={<Button variante="secundario" icono aria-label="Abrir menú"><Menu aria-hidden="true" /></Button>}
                >
                    <nav aria-label="Navegación principal móvil" className="grid gap-1">{enlaces}</nav>
                    <div className="mt-4 flex flex-wrap gap-2 border-t pt-4">
                        <div className="sm:hidden"><SelectorTema /></div>
                        <AccesoPortal />
                    </div>
                </Ventana>
            </div>
        </div>
    </header>;
}

function PiePortal() {
    const { portal } = usePortal();
    return <footer className="bg-portal-oscuro text-portal-secundario">
        <div className={cn(contenedorPortal, 'grid gap-7 py-10 sm:grid-cols-[1fr_auto]')}>
            <div>
                <Marca pie />
                <p className="mt-3 text-sm">Versión {portal.version}</p>
            </div>
            <nav aria-label="Enlaces institucionales" className="flex max-w-xl flex-wrap items-center gap-x-5 gap-y-2">
                {portal.pie.map(clave => <Link href={portal.paginas[clave].ruta} key={clave} className="inline-flex min-h-10 items-center rounded-control text-sm font-semibold hover:text-white hover:underline focus-visible:outline-white">
                    {portal.paginas[clave].titulo}
                </Link>)}
            </nav>
        </div>
    </footer>;
}

export function MarcoPortal({ children }: { children: ReactNode }) {
    return <>
        <SeoPortal />
        <a href="#contenido-publico" className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] focus:rounded-control focus:bg-card focus:px-4 focus:py-3">
            Saltar al contenido
        </a>
        <CabeceraPortal />
        <main id="contenido-publico" tabIndex={-1}>{children}</main>
        <PiePortal />
    </>;
}
