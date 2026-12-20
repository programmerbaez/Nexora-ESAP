import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, Blocks } from 'lucide-react';
import { Entorno } from '@/components/empresa/entorno';
import { Card, CardContent } from '@/components/ui/card';

export default function Inicio() {
    const { demostracion } = usePage<{ demostracion?: boolean }>().props;
    return <>
        <Head title="Inicio" />
        <Entorno ruta={[{ etiqueta: 'Inicio' }]}>
            <div className="max-w-3xl">
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Nexora ERP</h1>
                <p className="mt-2 text-base text-muted-foreground">Sistema de gestión empresarial para la industria alimentaria colombiana.</p>
                <Card className="mt-6">
                    <CardContent className="flex items-start gap-3">
                        <Blocks className="mt-0.5 size-5 shrink-0 text-primary" aria-hidden="true" />
                        <div>
                            <h2 className="font-semibold">Etapa inicial del proyecto</h2>
                            <p className="mt-1 text-sm text-muted-foreground">Los módulos empresariales están previstos para próximas etapas.</p>
                            {demostracion && <Link href="/desarrollo/componentes" className="mt-4 inline-flex min-h-10 items-center gap-2 font-semibold text-primary hover:underline">
                                Ver sistema de diseño <ArrowUpRight className="size-4" aria-hidden="true" />
                            </Link>}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </Entorno>
    </>;
}
