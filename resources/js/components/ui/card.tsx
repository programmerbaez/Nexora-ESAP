import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

export function Card({ className, ...props }: ComponentProps<'div'>) {
    return <div data-slot="card" className={cn('flex min-w-0 flex-col rounded-panel border bg-card text-card-foreground', className)} {...props} />;
}

export function CardHeader({ className, ...props }: ComponentProps<'div'>) {
    return <div data-slot="card-header" className={cn('flex flex-col gap-1 border-b px-4 py-4 sm:px-5', className)} {...props} />;
}

export function CardContent({ className, ...props }: ComponentProps<'div'>) {
    return <div data-slot="card-content" className={cn('min-w-0 p-4 sm:p-5', className)} {...props} />;
}
