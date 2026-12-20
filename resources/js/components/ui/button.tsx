import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

const variantes = {
    primario: 'bg-primary text-primary-foreground hover:bg-primary-hover',
    secundario: 'border border-input bg-card text-foreground hover:bg-muted',
    discreto: 'text-foreground hover:bg-muted',
    peligro: 'bg-danger-button text-danger-foreground hover:opacity-90',
};

type BotonProps = ComponentProps<'button'> & {
    variante?: keyof typeof variantes;
    icono?: boolean;
};

export function Button({ className, variante = 'primario', icono, type = 'button', ...props }: BotonProps) {
    return <button
        data-slot="button"
        type={type}
        className={cn('inline-flex min-h-10 shrink-0 items-center justify-center gap-2 rounded-control text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-50 [&_svg]:size-4 [&_svg]:shrink-0',
            icono ? 'min-w-10' : 'px-3.5 py-2', variantes[variante], className)}
        {...props}
    />;
}
