import { Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import { Etiqueta } from '@/components/empresa/estado';
import { Card } from '@/components/ui/card';
import { hrefPortal, usePortal } from '@/components/portal/contenido';
import { contenedorPortal, MarcoPortal } from '@/components/portal/marco';
import { SeccionPortal } from '@/components/portal/secciones';
import { cn } from '@/lib/utils';

export default function Informacion() {
    const { portal, pagina, demostracion } = usePortal();
    const actual = portal.paginas[pagina];

    return <MarcoPortal>
        <div className="border-b bg-accent/55">
            <div className={cn(contenedorPortal, 'py-9 sm:py-12')}>
                <Link href={portal.paginas.inicio.ruta} className="mb-4 inline-flex min-h-10 items-center gap-2 text-sm font-semibold text-primary hover:underline">
                    <ArrowLeft className="size-4" aria-hidden="true" />Volver a Inicio
                </Link>
                {actual.pendiente && <div className="mb-3"><Etiqueta tipo="aviso">{portal.estado_desarrollo}</Etiqueta></div>}
                <h1 className="text-3xl font-bold tracking-tight text-balance sm:text-5xl">{actual.titulo}</h1>
                <p className="mt-3 max-w-2xl text-base/7 text-muted-foreground">{actual.descripcion}</p>
            </div>
        </div>
        {(actual.bloques || actual.enlaces) && <div className={cn(contenedorPortal, 'py-10')}>
            <div className="grid max-w-4xl gap-4">
                {actual.bloques?.map(bloque => <Card key={bloque.titulo} className="gap-2 p-5">
                    <h2 className="text-lg font-bold">{bloque.titulo}</h2>
                    <p className="text-sm/6 text-muted-foreground">{bloque.texto}</p>
                </Card>)}
                {actual.enlaces?.length && <ul className="flex flex-wrap gap-3">
                    {actual.enlaces.map(enlace => <li key={enlace.etiqueta}>
                        <a href={hrefPortal(portal, enlace, pagina)} className="inline-flex min-h-10 items-center gap-2 font-semibold text-primary hover:underline">
                            {enlace.etiqueta}<ArrowRight className="size-4" aria-hidden="true" />
                        </a>
                    </li>)}
                </ul>}
                {pagina === 'documentacion' && demostracion && <Link href="/desarrollo/componentes" className="w-fit text-sm font-semibold text-primary hover:underline">Ver sistema de diseño en desarrollo</Link>}
            </div>
        </div>}
        {actual.secciones?.map(clave => <SeccionPortal key={clave} clave={clave} />)}
    </MarcoPortal>;
}
