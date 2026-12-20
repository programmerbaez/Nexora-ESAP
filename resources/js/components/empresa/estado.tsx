import { CircleAlert, CircleCheck, Info, LoaderCircle, SearchX } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

const estados = {
    exito: { icono: CircleCheck, clase: 'bg-success-bg text-success' },
    error: { icono: CircleAlert, clase: 'bg-destructive-bg text-destructive' },
    aviso: { icono: CircleAlert, clase: 'bg-warning-bg text-warning' },
    info: { icono: Info, clase: 'bg-accent text-accent-foreground' },
    carga: { icono: LoaderCircle, clase: 'bg-muted text-foreground' },
    vacio: { icono: SearchX, clase: 'bg-muted text-foreground' },
};

export type TipoEstado = keyof typeof estados;

export function Estado({ tipo, titulo, detalle, accion }: {
    tipo: TipoEstado;
    titulo: string;
    detalle?: string;
    accion?: ReactNode;
}) {
    const { icono: Icono, clase } = estados[tipo];
    return <div className={cn('flex items-start gap-3 rounded-control p-3 text-sm', clase)}>
        <Icono aria-hidden="true" className={cn('mt-0.5 size-4 shrink-0', tipo === 'carga' && 'motion-safe:animate-spin')} />
        <div className="min-w-0 flex-1">
            <p className="font-semibold">{titulo}</p>
            {detalle && <p className="mt-0.5">{detalle}</p>}
            {accion && <div className="mt-2">{accion}</div>}
        </div>
    </div>;
}

export function Etiqueta({ tipo, children }: { tipo: TipoEstado; children: ReactNode }) {
    return <span className={cn('inline-flex items-center gap-1.5 rounded-control px-2 py-1 text-xs font-semibold', estados[tipo].clase)}>
        <span aria-hidden="true" className="size-1.5 shrink-0 rounded-full bg-current" />
        {children}
    </span>;
}
