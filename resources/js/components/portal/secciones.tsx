import { ArrowRight, Check, ChevronDown } from 'lucide-react';
import { Link } from '@inertiajs/react';
import { Etiqueta } from '@/components/empresa/estado';
import { Tabla, type Columna } from '@/components/empresa/tabla';
import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { iconosPortal, usePortal, type Bloque } from './contenido';
import { contenedorPortal } from './marco';

export function EncabezadoSeccion({ id, titulo, descripcion }: { id: string; titulo: string; descripcion?: string }) {
    return <div className="mb-7 max-w-2xl sm:mb-9">
        <h2 id={id} className="text-2xl font-bold tracking-tight text-balance sm:text-4xl">{titulo}</h2>
        {descripcion && <p className="mt-2 text-base/7 text-muted-foreground">{descripcion}</p>}
    </div>;
}

function IconoBloque({ icono }: { icono?: Bloque['icono'] }) {
    if (!icono) return null;
    const Icono = iconosPortal[icono];
    return <span className="grid size-11 shrink-0 place-items-center rounded-control bg-accent text-accent-foreground">
        <Icono className="size-5" aria-hidden="true" />
    </span>;
}

function Tarjeta({ bloque, conEstado }: { bloque: Bloque; conEstado: boolean }) {
    const { portal } = usePortal();
    return <Card className="h-full gap-3 bg-card p-5 sm:p-6">
        <IconoBloque icono={bloque.icono} />
        <div>
            <h3 className="font-bold">{bloque.titulo}</h3>
            <p className="mt-1.5 text-sm/6 text-muted-foreground">{bloque.texto}</p>
        </div>
        {conEstado && <div className="mt-auto pt-1"><Etiqueta tipo={bloque.disponible ? 'exito' : 'aviso'}>
            {bloque.disponible ? 'Disponible' : portal.estado_desarrollo}
        </Etiqueta></div>}
    </Card>;
}

export function SeccionPortal({ clave, enHome = false }: { clave: string; enHome?: boolean }) {
    const { portal } = usePortal();
    const seccion = portal.secciones[clave];
    const { id, titulo, descripcion, elementos } = seccion;
    const pregunta = clave === 'preguntas';
    const integracion = clave === 'integracion';
    const capacidades = clave === 'capacidades';
    const fondo = ['capacidades', 'industrias', 'seguridad'].includes(clave);
    const columnas = capacidades || integracion ? 'lg:grid-cols-4' : 'lg:grid-cols-3';

    return <section id={id} aria-labelledby={`titulo-${id}`} className={cn('border-b', fondo && 'bg-card')}>
        <div className={cn(contenedorPortal, 'py-12 sm:py-16')}>
            <EncabezadoSeccion id={`titulo-${id}`} titulo={titulo} descripcion={descripcion} />

            {pregunta ? <div className="grid max-w-4xl gap-3">
                {elementos.map(elemento => <details key={elemento.titulo} className="group rounded-panel border bg-card">
                    <summary className="flex min-h-12 cursor-pointer list-none items-center justify-between gap-4 rounded-panel px-5 py-4 text-sm font-bold [&::-webkit-details-marker]:hidden">
                        {elemento.titulo}<ChevronDown className="size-4 shrink-0 group-open:rotate-180" aria-hidden="true" />
                    </summary>
                    <p className="mx-5 border-t py-4 text-sm/6 text-muted-foreground">{elemento.texto}</p>
                </details>)}
            </div> : integracion ? <>
                <div className="mb-4"><Etiqueta tipo="aviso">{portal.estado_desarrollo}</Etiqueta></div>
                <ol className={cn('grid gap-4 sm:grid-cols-2', columnas)}>
                    {elementos.map((bloque, indice) => <li key={bloque.titulo} className="rounded-panel border bg-card p-5">
                        <div className="mb-3 flex items-center justify-between gap-2">
                            <IconoBloque icono={bloque.icono} />
                            {indice < elementos.length - 1 ? <ArrowRight className="size-4 text-muted-foreground" aria-hidden="true" /> : <Check className="size-4 text-muted-foreground" aria-hidden="true" />}
                        </div>
                        <h3 className="font-bold">{bloque.titulo}</h3>
                        <p className="mt-1.5 text-sm/6 text-muted-foreground">{bloque.texto}</p>
                    </li>)}
                </ol>
            </> : <ul className={cn('grid gap-4 sm:grid-cols-2', columnas)}>
                {elementos.map(bloque => <li key={bloque.titulo}><Tarjeta bloque={bloque} conEstado={clave !== 'industrias'} /></li>)}
            </ul>}

            {clave === 'seguridad' && <Link href={portal.paginas.privacidad.ruta} className="mt-5 inline-flex min-h-11 items-center gap-2 font-semibold text-primary hover:underline">
                {portal.paginas.privacidad.titulo}<ArrowRight className="size-4" aria-hidden="true" />
            </Link>}
            {enHome && clave === 'capacidades' && <Link href={portal.paginas.soluciones.ruta} className="mt-5 inline-flex min-h-11 items-center gap-2 font-semibold text-primary hover:underline">
                Ver soluciones<ArrowRight className="size-4" aria-hidden="true" />
            </Link>}
        </div>
    </section>;
}

export function DashboardIlustrativo({ conEncabezado = true }: { conEncabezado?: boolean }) {
    const { portal } = usePortal();
    const demo = portal.demostracion;
    const columnas: Columna<(typeof demo.filas)[number]>[] = [
        { id: 'lote', titulo: demo.columnas[0], celda: fila => fila[0], cabeceraFila: true },
        { id: 'proceso', titulo: demo.columnas[1], celda: fila => fila[1] },
        { id: 'estado', titulo: demo.columnas[2], celda: fila => <Etiqueta tipo={fila[3]}>{fila[2]}</Etiqueta> },
    ];
    return <section id="plataforma" aria-labelledby={conEncabezado ? 'titulo-plataforma' : 'titulo-vista'}
        className={cn(conEncabezado && 'border-b bg-accent/45')}>
        <div className={cn(conEncabezado && contenedorPortal, conEncabezado && 'py-12 sm:py-16')}>
            {conEncabezado && <EncabezadoSeccion id="titulo-plataforma" titulo={demo.titulo} descripcion={demo.descripcion} />}
            <div className="overflow-hidden rounded-panel border bg-card shadow-sm">
                <div className="flex flex-wrap items-center justify-between gap-3 bg-portal-oscuro px-5 py-4 text-white sm:px-6">
                    <div>
                        <h2 id="titulo-vista" className="text-lg font-bold">{demo.panel}</h2>
                        <p className="mt-1 text-sm text-portal-secundario">{demo.periodo}</p>
                    </div>
                    <span className="inline-flex rounded-control bg-portal-menta px-2.5 py-1.5 text-xs font-bold text-portal-oscuro">{demo.aviso}</span>
                </div>
                <div className="grid gap-3 p-4 sm:grid-cols-3 sm:p-6">
                    {demo.indicadores.map(({ titulo, valor, icono }) => <div key={titulo}
                        className="flex items-start justify-between gap-2 rounded-panel border bg-background p-4">
                        <div><p className="text-sm font-semibold text-muted-foreground">{titulo}</p><p className="mt-1 text-3xl font-bold tabular-nums">{valor}</p></div>
                        <IconoBloque icono={icono} />
                    </div>)}
                </div>
                <div className="px-4 pb-4 sm:px-6 sm:pb-6">
                    <h3 className="mb-2 text-sm font-bold">{demo.actividad}</h3>
                    <Tabla titulo={demo.actividad} columnas={columnas} filas={demo.filas} clave={fila => fila[0]} />
                </div>
            </div>
        </div>
    </section>;
}
