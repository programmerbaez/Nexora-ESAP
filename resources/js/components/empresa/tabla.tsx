import { ChevronLeft, ChevronRight, Search, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { Input } from '@/components/ui/field';
import { Button } from '@/components/ui/button';
import { Estado } from './estado';
import { cn } from '@/lib/utils';

export type Columna<Fila> = {
    id: string;
    titulo: string;
    celda: (fila: Fila) => ReactNode;
    clase?: string;
    cabeceraFila?: boolean;
};

export function Tabla<Fila>({ titulo, columnas, filas, clave, vacio }: {
    titulo: string;
    columnas: Columna<Fila>[];
    filas: Fila[];
    clave: (fila: Fila) => string;
    vacio?: ReactNode;
}) {
    return <div className="relative min-w-0 overflow-x-auto focus-visible:outline-offset-[-3px]" role="region" aria-label={`Desplazar tabla: ${titulo}`} tabIndex={0}>
        <table className="w-full text-left text-sm">
            <caption className="sr-only">{titulo}</caption>
            <thead className="border-y bg-muted text-muted-foreground">
                <tr>{columnas.map(columna => <th key={columna.id} scope="col" className={cn('whitespace-nowrap px-4 py-3 font-semibold', columna.clase)}>{columna.titulo}</th>)}</tr>
            </thead>
            <tbody className="divide-y">
                {filas.map(fila => <tr key={clave(fila)} className="hover:bg-muted/55">
                    {columnas.map(columna => {
                        const Celda = columna.cabeceraFila ? 'th' : 'td';
                        return <Celda key={columna.id} scope={columna.cabeceraFila ? 'row' : undefined} className={cn('px-4 py-3.5', columna.clase)}>
                            {columna.celda(fila)}
                        </Celda>;
                    })}
                </tr>)}
                {filas.length === 0 && <tr><td colSpan={columnas.length} className="p-4">
                    {vacio ?? <Estado tipo="vacio" titulo="Sin resultados" detalle="Ajusta los filtros para ampliar la búsqueda." />}
                </td></tr>}
            </tbody>
        </table>
    </div>;
}

export function Filtros({ busqueda, alBuscar, etiqueta = 'Buscar', limpiar, children }: {
    busqueda: string;
    alBuscar: (valor: string) => void;
    etiqueta?: string;
    limpiar?: () => void;
    children?: ReactNode;
}) {
    return <div role="group" aria-label="Filtros" className="flex flex-wrap items-center gap-2">
        <div className="relative min-w-0 flex-[1_1_14rem]">
            <Search className="pointer-events-none absolute top-3 left-3 size-4 text-muted-foreground" aria-hidden="true" />
            <Input className="pl-9" type="search" aria-label={etiqueta} placeholder={etiqueta} value={busqueda} onChange={evento => alBuscar(evento.target.value)} />
        </div>
        {children}
        {limpiar && <Button variante="discreto" onClick={limpiar}><X aria-hidden="true" /> Limpiar</Button>}
    </div>;
}

export function Paginacion({ pagina, porPagina, total, alCambiar }: {
    pagina: number;
    porPagina: number;
    total: number;
    alCambiar: (pagina: number) => void;
}) {
    const paginas = Math.max(1, Math.ceil(total / porPagina));
    const desde = total ? (pagina - 1) * porPagina + 1 : 0;
    const hasta = Math.min(pagina * porPagina, total);

    return <nav aria-label="Paginación" className="flex flex-wrap items-center justify-between gap-2">
        <p className="text-sm text-muted-foreground" role="status">{total ? `${desde}–${hasta} de ${total} registros` : '0 registros'}</p>
        <div className="flex items-center gap-2">
            <Button variante="secundario" icono aria-label="Página anterior" disabled={pagina <= 1} onClick={() => alCambiar(pagina - 1)}><ChevronLeft aria-hidden="true" /></Button>
            <span className="px-1 text-sm tabular-nums">Página {pagina} de {paginas}</span>
            <Button variante="secundario" icono aria-label="Página siguiente" disabled={pagina >= paginas} onClick={() => alCambiar(pagina + 1)}><ChevronRight aria-hidden="true" /></Button>
        </div>
    </nav>;
}
