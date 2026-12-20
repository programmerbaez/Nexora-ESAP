import { useId, type ComponentProps, type ReactNode } from 'react';
import { cn } from '@/lib/utils';

type AtributosCampo = { id: string; 'aria-describedby'?: string; 'aria-invalid'?: true };
type CampoProps = {
    etiqueta: string;
    ayuda?: string;
    error?: string;
    children: (atributos: AtributosCampo) => ReactNode;
};

export function Field({ etiqueta, ayuda, error, children }: CampoProps) {
    const id = useId();
    const descripcion = error || ayuda;

    return <div className="grid gap-1.5">
        <label htmlFor={id} className="text-sm font-semibold">{etiqueta}</label>
        {children({ id, 'aria-describedby': descripcion ? `${id}-mensaje` : undefined, 'aria-invalid': error ? true : undefined })}
        {descripcion && <p id={`${id}-mensaje`} className={cn('text-sm', error ? 'text-destructive' : 'text-muted-foreground')}>{descripcion}</p>}
    </div>;
}

const estilo = 'min-h-10 w-full rounded-control border border-input bg-card px-3 py-2 text-sm text-foreground placeholder:text-muted-foreground aria-invalid:border-destructive disabled:opacity-50';

export function Input({ className, ...props }: ComponentProps<'input'>) {
    return <input data-slot="input" className={cn(estilo, className)} {...props} />;
}

export function Select({ className, ...props }: ComponentProps<'select'>) {
    return <select data-slot="select" className={cn(estilo, 'cursor-pointer', className)} {...props} />;
}

export function Textarea({ className, ...props }: ComponentProps<'textarea'>) {
    return <textarea data-slot="textarea" className={cn(estilo, 'min-h-24 resize-y', className)} {...props} />;
}
