import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import type { RegistroDashboard } from './tipos';

const nombreMes = new Intl.DateTimeFormat('es-CO', { month: 'long', year: 'numeric', timeZone: 'UTC' });
const fechaCompleta = new Intl.DateTimeFormat('es-CO', { dateStyle: 'full', timeZone: 'UTC' });
const diasSemana = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

export default function Calendario({ datos }: { datos: RegistroDashboard[] }) {
    const inicial = datos.find(registro => registro.fecha)?.fecha ?? new Date().toISOString().slice(0, 10);
    const [mes, cambiarMes] = useState(inicial.slice(0, 7));
    const inicio = new Date(`${mes}-01T00:00:00Z`);
    const desplazamiento = (inicio.getUTCDay() + 6) % 7;
    const total = new Date(Date.UTC(inicio.getUTCFullYear(), inicio.getUTCMonth() + 1, 0)).getUTCDate();
    const filas = Math.ceil((desplazamiento + total) / 7);
    const eventos = datos.filter(registro => registro.fecha?.startsWith(mes));

    function navegar(delta: number) {
        const destino = new Date(Date.UTC(inicio.getUTCFullYear(), inicio.getUTCMonth() + delta, 1));
        cambiarMes(destino.toISOString().slice(0, 7));
    }

    return <div className="relative grid gap-3">
        <div className="flex items-center justify-between gap-2">
            <Button variante="discreto" icono aria-label="Mes anterior" onClick={() => navegar(-1)}><ChevronLeft aria-hidden="true" /></Button>
            <p className="text-center text-sm font-semibold capitalize" aria-live="polite">{nombreMes.format(inicio)}</p>
            <Button variante="discreto" icono aria-label="Mes siguiente" onClick={() => navegar(1)}><ChevronRight aria-hidden="true" /></Button>
        </div>
        <table className="w-full table-fixed border-collapse text-center text-xs">
            <caption className="sr-only">Calendario de {nombreMes.format(inicio)}</caption>
            <thead>
                <tr>{diasSemana.map(dia => <th key={dia} scope="col" className="pb-2 text-muted-foreground">{dia}</th>)}</tr>
            </thead>
            <tbody>
                {Array.from({ length: filas }, (_, fila) => <tr key={fila}>
                    {Array.from({ length: 7 }, (_, columna) => {
                        const dia = fila * 7 + columna - desplazamiento + 1;
                        const valido = dia > 0 && dia <= total;
                        const clave = `${mes}-${String(dia).padStart(2, '0')}`;
                        const marcado = eventos.some(evento => evento.fecha === clave);
                        return <td key={columna} className="h-8">
                            {valido && <span className={marcado ? 'inline-flex size-7 items-center justify-center rounded-control bg-accent font-bold text-accent-foreground' : undefined}>
                                {dia}{marcado && <span className="sr-only">, con evento</span>}
                            </span>}
                        </td>;
                    })}
                </tr>)}
            </tbody>
        </table>
        {eventos.length ? <ul className="grid gap-2 border-t pt-3">
            {eventos.map((evento, indice) => <li key={indice} className="text-sm">
                <p className="font-semibold">{evento.titulo}</p>
                <time dateTime={evento.fecha ?? undefined} className="text-xs text-muted-foreground">{fechaCompleta.format(new Date(evento.fecha!))}</time>
            </li>)}
        </ul> : <p className="text-sm text-muted-foreground">Sin eventos en este mes.</p>}
    </div>;
}
