import * as Dialog from '@radix-ui/react-dialog';
import * as AlertDialog from '@radix-ui/react-alert-dialog';
import { X } from 'lucide-react';
import type { ReactElement, ReactNode } from 'react';
import { Button } from './button';
import { cn } from '@/lib/utils';

const fondo = 'fixed inset-0 z-40 bg-slate-950/55';
const panel = 'fixed z-50 flex max-h-dvh min-w-0 flex-col overflow-y-auto border bg-card text-foreground shadow-xl';
const centrado = 'inset-x-3 top-1/2 mx-auto w-auto max-w-lg -translate-y-1/2 rounded-panel';
const encabezado = 'flex items-start justify-between gap-4 border-b px-5 py-4';

type VentanaProps = {
    disparador: ReactElement;
    titulo: string;
    descripcion: string;
    children: ReactNode;
    posicion?: 'centro' | 'izquierda' | 'derecha';
    abierto?: boolean;
    alCambiar?: (abierto: boolean) => void;
};

export function Ventana({ disparador, titulo, descripcion, children, posicion = 'centro', abierto, alCambiar }: VentanaProps) {
    return <Dialog.Root open={abierto} onOpenChange={alCambiar}>
        <Dialog.Trigger asChild>{disparador}</Dialog.Trigger>
        <Dialog.Portal>
            <Dialog.Overlay className={fondo} />
            <Dialog.Content className={cn(panel, posicion === 'centro' ? centrado : [
                'inset-y-0 w-full max-w-md', posicion === 'izquierda' ? 'left-0' : 'right-0',
            ])}>
                <div className={encabezado}>
                    <div>
                        <Dialog.Title className="text-lg font-semibold">{titulo}</Dialog.Title>
                        <Dialog.Description className="mt-1 text-sm text-muted-foreground">{descripcion}</Dialog.Description>
                    </div>
                    <Dialog.Close asChild>
                        <Button variante="discreto" icono aria-label="Cerrar ventana"><X aria-hidden="true" /></Button>
                    </Dialog.Close>
                </div>
                <div className="p-5">{children}</div>
            </Dialog.Content>
        </Dialog.Portal>
    </Dialog.Root>;
}

export function Confirmacion({ disparador, titulo, descripcion, accion, alConfirmar }: {
    disparador: ReactElement;
    titulo: string;
    descripcion: string;
    accion: string;
    alConfirmar: () => void;
}) {
    return <AlertDialog.Root>
        <AlertDialog.Trigger asChild>{disparador}</AlertDialog.Trigger>
        <AlertDialog.Portal>
            <AlertDialog.Overlay className={fondo} />
            <AlertDialog.Content className={cn(panel, centrado, 'p-5')}>
                <AlertDialog.Title className="text-lg font-semibold">{titulo}</AlertDialog.Title>
                <AlertDialog.Description className="mt-2 text-sm text-muted-foreground">{descripcion}</AlertDialog.Description>
                <div className="mt-6 flex flex-wrap justify-end gap-2">
                    <AlertDialog.Cancel asChild><Button variante="secundario">Cancelar</Button></AlertDialog.Cancel>
                    <AlertDialog.Action asChild><Button variante="peligro" onClick={alConfirmar}>{accion}</Button></AlertDialog.Action>
                </div>
            </AlertDialog.Content>
        </AlertDialog.Portal>
    </AlertDialog.Root>;
}
