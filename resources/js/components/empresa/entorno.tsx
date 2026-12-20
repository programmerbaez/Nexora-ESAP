import { Link, usePage } from '@inertiajs/react';
import { Blocks, ChevronRight, House, Menu, Monitor, Moon, PanelLeftClose, PanelLeftOpen, Sun, type LucideIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Ventana } from '@/components/ui/dialog';
import { Select } from '@/components/ui/field';
import { useTema, type PreferenciaTema } from '@/hooks/tema';
import { cn } from '@/lib/utils';

type Migaja = { etiqueta: string; href?: string };

export function Breadcrumbs({ ruta }: { ruta: Migaja[] }) {
    return <nav aria-label="Ruta de navegación" className="min-w-0">
        <ol className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
            {ruta.map(({ etiqueta, href }, indice) => <li key={etiqueta} className="flex items-center gap-2">
                {indice > 0 && <ChevronRight className="size-3.5 text-muted-foreground" aria-hidden="true" />}
                {href ? <Link href={href} className="rounded-sm text-muted-foreground hover:text-foreground hover:underline">{etiqueta}</Link>
                    : <span aria-current="page" className="font-semibold">{etiqueta}</span>}
            </li>)}
        </ol>
    </nav>;
}

const opcionesTema = { automatico: Monitor, claro: Sun, oscuro: Moon };

function SelectorTema() {
    const { preferencia, cambiarTema } = useTema();
    const Icono = opcionesTema[preferencia];

    return <div className="relative shrink-0">
        <Icono className="pointer-events-none absolute top-3 left-3 size-4 text-muted-foreground" aria-hidden="true" />
        <Select
            aria-label="Tema de la interfaz"
            className="w-auto pr-2 pl-9 text-xs font-semibold"
            value={preferencia}
            onChange={evento => cambiarTema(evento.target.value as PreferenciaTema)}
        >
            <option value="automatico">Automático</option>
            <option value="claro">Claro</option>
            <option value="oscuro">Oscuro</option>
        </Select>
    </div>;
}

const inicio = { href: '/', etiqueta: 'Inicio', icono: House };

function Navegacion({ compacto = false, lateral = false, alNavegar }: {
    compacto?: boolean;
    lateral?: boolean;
    alNavegar?: () => void;
}) {
    const { url, props } = usePage<{ demostracion?: boolean }>();
    const destinos: { href: string; etiqueta: string; icono: LucideIcon }[] = [inicio];
    if (props.demostracion) destinos.push({ href: '/desarrollo/componentes', etiqueta: 'Sistema de diseño', icono: Blocks });

    return <nav aria-label="Navegación principal" className="grid gap-1.5">
        {destinos.map(({ href, etiqueta, icono: Icono }) => {
            const actual = url.split(/[?#]/, 1)[0] === href;
            return <Link href={href} key={href} onClick={alNavegar} aria-current={actual ? 'page' : undefined} title={compacto ? etiqueta : undefined}
                className={cn('flex min-h-11 items-center gap-3 rounded-control px-3 text-sm font-semibold',
                    lateral ? 'hover:bg-sidebar-active focus-visible:outline-white' : 'hover:bg-muted',
                    actual && (lateral ? 'bg-sidebar-active text-white' : 'bg-accent text-accent-foreground'),
                    compacto && 'justify-center px-1')}>
                <Icono className="size-[18px] shrink-0" aria-hidden="true" />
                <span className={compacto ? 'sr-only' : undefined}>{etiqueta}</span>
            </Link>;
        })}
    </nav>;
}

export function Entorno({ ruta, children }: { ruta: Migaja[]; children: ReactNode }) {
    const [compacto, cambiarCompacto] = useState(false);
    const [movil, cambiarMovil] = useState(false);
    const IconoPanel = compacto ? PanelLeftOpen : PanelLeftClose;

    return <div className="min-h-dvh lg:flex">
        <a href="#contenido" className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] focus:rounded-control focus:bg-card focus:px-4 focus:py-3">
            Saltar al contenido
        </a>
        <aside id="barra-lateral" className={cn('sticky top-0 hidden h-dvh shrink-0 flex-col bg-sidebar px-3 text-sidebar-foreground lg:flex', compacto ? 'w-[4.5rem]' : 'w-60')}>
            <div className={cn('flex h-16 items-center gap-3 border-b border-white/15', compacto ? 'justify-center' : 'px-2.5')}>
                <div className="flex size-9 shrink-0 items-center justify-center rounded-control bg-white text-sm font-black text-slate-900" aria-hidden="true">N</div>
                {!compacto && <div className="text-base font-bold tracking-tight text-white">Nexora ERP</div>}
            </div>
            <div className="py-5"><Navegacion compacto={compacto} lateral /></div>
        </aside>

        <div className="min-w-0 flex-1">
            <header className="sticky top-0 z-20 border-b bg-card">
                <div className="mx-auto flex min-h-16 max-w-[94rem] flex-wrap items-center justify-between gap-x-3 gap-y-1 px-3 py-2 sm:px-6 lg:px-8">
                    <div className="flex min-w-0 items-center gap-2 sm:gap-4">
                        <div className="lg:hidden">
                            <Ventana
                                posicion="izquierda" abierto={movil} alCambiar={cambiarMovil}
                                titulo="Nexora ERP" descripcion="Navegación del espacio de trabajo."
                                disparador={<Button variante="discreto" icono aria-label="Abrir navegación"><Menu aria-hidden="true" /></Button>}
                            >
                                <Navegacion alNavegar={() => cambiarMovil(false)} />
                            </Ventana>
                        </div>
                        <Button variante="discreto" icono className="hidden lg:inline-flex" aria-expanded={!compacto} aria-controls="barra-lateral"
                            aria-label={compacto ? 'Expandir navegación' : 'Contraer navegación'} onClick={() => cambiarCompacto(!compacto)}>
                            <IconoPanel aria-hidden="true" />
                        </Button>
                        <Breadcrumbs ruta={ruta} />
                    </div>
                    <SelectorTema />
                </div>
            </header>
            <main id="contenido" tabIndex={-1} className="mx-auto max-w-[94rem] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                {children}
            </main>
        </div>
    </div>;
}
