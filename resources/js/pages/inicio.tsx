import { Head } from '@inertiajs/react';
import { Card, CardContent } from '@/components/ui/card';

export default function Inicio() {
    return (
        <>
            <Head title="Inicio" />
            <main className="mx-auto grid min-h-dvh max-w-4xl content-center px-6 py-16 sm:px-12">
                <div className="border-l-4 border-primary pl-5 sm:pl-8">
                    <h1 className="text-5xl font-semibold tracking-tight sm:text-7xl">Nexora ERP</h1>
                    <p className="mt-4 max-w-xl text-lg text-muted-foreground sm:text-2xl">
                        Sistema de gestión empresarial para la industria alimentaria colombiana.
                    </p>
                </div>
                <Card className="mt-10 max-w-xl">
                    <CardContent>
                        <h2 className="font-semibold">Etapa inicial del proyecto</h2>
                        <p className="mt-2 text-muted-foreground">
                            Los módulos empresariales están previstos para próximas etapas.
                        </p>
                    </CardContent>
                </Card>
            </main>
        </>
    );
}
