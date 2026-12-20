import { Head, Link, router } from '@inertiajs/react';
import { Building2, Plus } from 'lucide-react';
import { AvisoCuenta } from '@/components/empresa/cuenta';
import { Entorno } from '@/components/empresa/entorno';
import { Estado, Etiqueta } from '@/components/empresa/estado';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';

export default function IndiceEmpresas({ empresas, activa, puedeIncorporar }: {
    empresas: { id: number; nombre: string; pais: string; rol: string }[];
    activa: number | null;
    puedeIncorporar: boolean;
}) {
    return <>
        <Head title="Empresas" />
        <Entorno ruta={[{ etiqueta: 'Dashboard', href: '/dashboard' }, { etiqueta: 'Empresas' }]}>
            <div className="mb-6 flex flex-wrap justify-between gap-4">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">Empresas</h1>
                    <p className="mt-1 text-muted-foreground">Selecciona la organización con la que quieres trabajar.</p>
                </div>
                {puedeIncorporar && <Link href="/empresas/incorporar" className="inline-flex min-h-10 items-center gap-2 self-start rounded-control bg-primary px-4 text-sm font-bold text-primary-foreground hover:bg-primary-hover">
                    <Plus className="size-4" aria-hidden="true" /> Incorporar empresa
                </Link>}
            </div>
            <div className="mb-4"><AvisoCuenta /></div>
            {empresas.length === 0 ? <Estado tipo="vacio" titulo="Sin membresías activas" detalle="El administrador de una empresa puede habilitar tu cuenta." />
                : <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {empresas.map(empresa => <li key={empresa.id}>
                        <Card className="h-full">
                            <CardContent className="grid gap-4">
                                <div className="flex items-start gap-3">
                                    <Building2 className="mt-1 size-5 shrink-0 text-primary" aria-hidden="true" />
                                    <div className="min-w-0">
                                        <h2 className="wrap-anywhere font-bold">{empresa.nombre}</h2>
                                        <p className="text-sm text-muted-foreground">{empresa.pais} · {empresa.rol === 'administrador' ? 'Administrador empresarial' : 'Integrante'}</p>
                                    </div>
                                </div>
                                <div className="flex flex-wrap items-center gap-3">
                                    <Button onClick={() => router.post('/empresas/contexto', { empresa_id: empresa.id })}>Abrir empresa</Button>
                                    {activa === empresa.id && <Etiqueta tipo="exito">Empresa activa</Etiqueta>}
                                </div>
                            </CardContent>
                        </Card>
                    </li>)}
                </ul>}
        </Entorno>
    </>;
}
