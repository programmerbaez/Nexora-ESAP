import { createContext, useContext, useRef, useState, type ReactNode } from 'react';
import { X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Estado } from './estado';

type Mensaje = { tipo: 'exito' | 'info' | 'error'; titulo: string; detalle?: string };
type Aviso = Mensaje & { id: number };
const NotificacionesContexto = createContext<((mensaje: Mensaje) => void) | null>(null);

export function NotificacionesProvider({ children }: { children: ReactNode }) {
    const [mensajes, cambiar] = useState<Aviso[]>([]);
    const [anuncio, anunciar] = useState<Aviso>();
    const secuencia = useRef(0);

    function notificar(mensaje: Mensaje) {
        secuencia.current += 1;
        const aviso = { ...mensaje, id: secuencia.current };
        cambiar(actuales => [...actuales.slice(-2), aviso]);
        anunciar(aviso);
    }

    return <NotificacionesContexto.Provider value={notificar}>
        {children}
        <div className="pointer-events-none fixed inset-x-3 bottom-3 z-30 ml-auto grid max-w-sm gap-2 sm:right-5">
            <div className="sr-only" role="status" aria-live="polite" aria-atomic="true">
                {anuncio && <span key={anuncio.id}>{anuncio.titulo} {anuncio.detalle}</span>}
            </div>
            {mensajes.map(({ id, ...mensaje }) => <div key={id} className="flex items-start gap-1 rounded-panel border bg-card p-1.5 shadow-lg">
                <div className="min-w-0 flex-1"><Estado {...mensaje} /></div>
                <Button variante="discreto" icono className="pointer-events-auto" aria-label={`Cerrar notificación: ${mensaje.titulo}`} onClick={() => cambiar(actuales => actuales.filter(item => item.id !== id))}>
                    <X aria-hidden="true" />
                </Button>
            </div>)}
        </div>
    </NotificacionesContexto.Provider>;
}

export function useNotificar() {
    const notificar = useContext(NotificacionesContexto);
    if (!notificar) throw new Error('Las notificaciones requieren NotificacionesProvider.');
    return notificar;
}
