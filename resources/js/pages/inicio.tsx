import { ArrowRight } from 'lucide-react';
import { hrefPortal, usePortal } from '@/components/portal/contenido';
import { contenedorPortal, MarcoPortal } from '@/components/portal/marco';
import { DashboardIlustrativo, SeccionPortal } from '@/components/portal/secciones';
import { cn } from '@/lib/utils';

export default function Inicio() {
    const { pagina, portal } = usePortal();
    const { hero } = portal;

    return <MarcoPortal>
        <section aria-labelledby="titulo-inicio" className="bg-portal-oscuro text-white">
            <div className={cn(contenedorPortal, 'grid items-center gap-8 py-10 sm:py-14 lg:grid-cols-[1fr_1fr] lg:gap-10 lg:py-16 xl:gap-14 xl:py-20')}>
                <div className="min-w-0">
                    <p className="mb-4 flex items-center gap-3 text-xs font-bold tracking-[0.14em] text-portal-menta">
                        <span className="h-px w-6 shrink-0 bg-portal-menta" aria-hidden="true" />{hero.sector}
                    </p>
                    <h1 id="titulo-inicio" className="max-w-xl text-[clamp(2.15rem,4.25vw,3.85rem)] leading-[1.07] font-bold tracking-tight text-balance">{hero.titulo}</h1>
                    <p className="mt-5 max-w-lg text-base/7 text-portal-secundario sm:text-lg/8">{hero.descripcion}</p>
                    <div className="mt-7 flex flex-wrap gap-3">
                        {hero.acciones.map((accion, indice) => <a href={hrefPortal(portal, accion, pagina)} key={accion.etiqueta}
                            className={cn('inline-flex min-h-12 items-center gap-2 rounded-control px-4 py-2 text-sm font-bold focus-visible:outline-white',
                                indice === 0 ? 'bg-portal-menta text-portal-oscuro hover:bg-white' : 'border border-portal-secundario/70 text-white hover:bg-white/10')}>
                            {accion.etiqueta}{indice === 0 && <ArrowRight className="size-4" aria-hidden="true" />}
                        </a>)}
                    </div>
                </div>
                <figure className="relative min-w-0">
                    <img
                        className="aspect-[3/2] w-full rounded-panel object-cover"
                        src={hero.imagen.ruta}
                        srcSet={`${hero.imagen.compacta} 640w, ${hero.imagen.ruta} 1440w`}
                        sizes={hero.imagen.tamanos}
                        width={1440} height={960} fetchPriority="high" alt={hero.imagen.alt}
                    />
                    <figcaption className="mt-2 text-right text-xs text-portal-secundario">{hero.imagen.credito}</figcaption>
                </figure>
            </div>
        </section>
        {portal.secciones_inicio.map(clave => clave === 'plataforma'
            ? <DashboardIlustrativo key={clave} />
            : <SeccionPortal key={clave} clave={clave} enHome />)}
    </MarcoPortal>;
}
