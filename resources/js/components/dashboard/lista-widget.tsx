import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { Estado } from '@/components/empresa/estado';
import Calendario from './calendario';
import type { RegistroDashboard } from './tipos';

const modulosPendientes = new Set(['tareas', 'aprobaciones', 'calendario', 'comunicados', 'documentos']);

export default function ListaWidget({ id, datos, zona }: { id: string; datos: RegistroDashboard[]; zona: string }) {
    if (!datos.length) return modulosPendientes.has(id)
        ? <Estado tipo="vacio" titulo="Sin registros disponibles" detalle="La fuente operativa de este widget está en desarrollo." />
        : <Estado tipo="vacio" titulo="Sin registros recientes" />;

    if (id === 'calendario') return <Calendario datos={datos} />;

    return <ul className="divide-y">
        {datos.map((registro, indice) => <li key={`${registro.titulo}-${indice}`} className="flex flex-wrap items-start justify-between gap-2 py-2.5 first:pt-0 last:pb-0">
            <div className="min-w-0 flex-1">
                {registro.href ? <Link href={registro.href} className="inline-flex items-center gap-1 text-sm font-semibold text-primary hover:underline">
                    {registro.titulo} <ArrowUpRight className="size-3.5" aria-hidden="true" />
                </Link> : <p className="wrap-anywhere text-sm font-semibold">{registro.titulo}</p>}
                {registro.detalle && <p className="mt-0.5 text-sm text-muted-foreground">{registro.detalle}</p>}
            </div>
            {registro.fecha && <time dateTime={registro.fecha} className="text-xs text-muted-foreground">
                {registro.fecha.length === 10
                    ? new Intl.DateTimeFormat('es-CO', { dateStyle: 'medium', timeZone: 'UTC' }).format(new Date(registro.fecha))
                    : new Intl.DateTimeFormat('es-CO', { dateStyle: 'medium', timeZone: zona }).format(new Date(registro.fecha))}
            </time>}
        </li>)}
    </ul>;
}
