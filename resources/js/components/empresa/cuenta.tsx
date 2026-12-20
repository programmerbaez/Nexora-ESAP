import { Head, Link, usePage } from '@inertiajs/react';
import { Entorno } from '@/components/empresa/entorno';
import { Estado } from '@/components/empresa/estado';
import { Field, Input } from '@/components/ui/field';
import type { ReactNode } from 'react';

const mensajes: Record<string, string> = {
    'verification-link-sent': 'Enlace de verificación enviado.',
    'password-updated': 'Contraseña actualizada.',
    'two-factor-authentication-enabled': 'Escanea el código QR y confirma la configuración.',
    'two-factor-authentication-confirmed': 'Segundo factor activado.',
    'two-factor-authentication-disabled': 'Segundo factor desactivado.',
    'recovery-codes-generated': 'Códigos de recuperación renovados.',
};

export function AvisoCuenta() {
    const { estadoCuenta } = usePage<{ estadoCuenta?: string }>().props;
    return estadoCuenta ? <div role="status"><Estado tipo="exito" titulo={mensajes[estadoCuenta] ?? estadoCuenta} /></div> : null;
}

export function CampoCuenta({ etiqueta, valor, cambiar, tipo = 'text', autocomplete, error }: {
    etiqueta: string;
    valor: string;
    cambiar: (valor: string) => void;
    tipo?: 'text' | 'email' | 'password';
    autocomplete?: string;
    error?: string;
}) {
    return <Field etiqueta={etiqueta} error={error}>
        {atributos => <Input {...atributos} type={tipo} value={valor} autoComplete={autocomplete} required
            onChange={evento => cambiar(evento.target.value)} />}
    </Field>;
}

export function MarcoCuenta({ titulo, children }: { titulo: string; children: ReactNode }) {
    return <>
        <Head title={titulo}><meta head-key="robots" name="robots" content="noindex, nofollow" /></Head>
        <Entorno ruta={[{ etiqueta: 'Dashboard', href: '/dashboard' }, { etiqueta: titulo }]}>
            <div className="max-w-4xl space-y-5">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">{titulo}</h1>
                    <nav className="mt-2 flex flex-wrap gap-4 text-sm font-semibold text-primary" aria-label="Configuración de cuenta">
                        <Link href="/cuenta" className="inline-flex min-h-10 items-center hover:underline">Perfil y preferencias</Link>
                        <Link href="/cuenta/seguridad" className="inline-flex min-h-10 items-center hover:underline">Seguridad y sesiones</Link>
                    </nav>
                </div>
                <AvisoCuenta />
                {children}
            </div>
        </Entorno>
    </>;
}
