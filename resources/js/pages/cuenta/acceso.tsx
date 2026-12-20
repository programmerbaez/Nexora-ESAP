import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Layers3 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { AvisoCuenta, CampoCuenta } from '@/components/empresa/cuenta';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { SelectorTema } from '@/components/ui/selector-tema';

const pantallas = {
    ingreso: { titulo: 'Iniciar sesión', detalle: 'Ingresa con tu cuenta de Nexora ERP.', accion: 'Iniciar sesión', ruta: '/iniciar-sesion' },
    recuperacion: { titulo: 'Recuperar contraseña', detalle: 'Solicita un enlace para restablecer el acceso a tu cuenta.', accion: 'Solicitar enlace', ruta: '/recuperar-contrasena' },
    restablecimiento: { titulo: 'Restablecer contraseña', detalle: 'Elige una contraseña de al menos 12 caracteres.', accion: 'Guardar contraseña', ruta: '/restablecer-contrasena' },
    verificacion: { titulo: 'Verificar correo', detalle: 'Solicita un enlace de verificación y ábrelo desde el correo de tu cuenta.', accion: 'Enviar enlace de verificación', ruta: '/verificar-correo/notificacion' },
    confirmacion: { titulo: 'Confirmar contraseña', detalle: 'Confirma tu identidad para acceder a esta opción de seguridad.', accion: 'Confirmar contraseña', ruta: '/confirmar-contrasena' },
    'segundo-factor': { titulo: 'Verificar segundo factor', detalle: 'Usa tu aplicación de autenticación o un código de recuperación.', accion: 'Verificar código', ruta: '/verificar-segundo-factor' },
};

export default function Acceso({ flujo, correo = '', token = '' }: { flujo: keyof typeof pantallas; correo?: string; token?: string }) {
    const pantalla = pantallas[flujo];
    const [usarRecuperacion, cambiarRecuperacion] = useState(false);
    const formulario = useForm({
        email: correo, password: '', password_confirmation: '', token, code: '', recovery_code: '',
    });
    const pedirCorreo = ['ingreso', 'recuperacion', 'restablecimiento'].includes(flujo);
    const pedirClave = ['ingreso', 'restablecimiento', 'confirmacion'].includes(flujo);
    const campoCodigo = usarRecuperacion ? 'recovery_code' : 'code';

    function enviar(evento: FormEvent) {
        evento.preventDefault();
        formulario.post(pantalla.ruta, { onFinish: () => formulario.reset('password', 'password_confirmation', 'code', 'recovery_code') });
    }

    return <>
        <Head title={pantalla.titulo}><meta head-key="robots" name="robots" content="noindex, nofollow" /></Head>
        <header className="border-b bg-card">
            <div className="mx-auto flex min-h-16 max-w-6xl items-center justify-between gap-3 px-4 sm:px-6">
                <Link href="/" className="inline-flex items-center gap-2 font-bold"><Layers3 className="size-5 text-primary" aria-hidden="true" /> Nexora ERP</Link>
                <SelectorTema />
            </div>
        </header>
        <main className="mx-auto max-w-md px-4 py-9 sm:py-16">
            <Card>
                <CardHeader>
                    <h1 className="text-2xl font-bold tracking-tight">{pantalla.titulo}</h1>
                    <p className="text-sm/6 text-muted-foreground">{pantalla.detalle}</p>
                </CardHeader>
                <CardContent>
                    <form className="grid gap-4" onSubmit={enviar}>
                        <AvisoCuenta />
                        {pedirCorreo && <CampoCuenta etiqueta="Correo electrónico" tipo="email" autocomplete="username"
                            valor={formulario.data.email} cambiar={valor => formulario.setData('email', valor)} error={formulario.errors.email} />}
                        {pedirClave && <CampoCuenta etiqueta={flujo === 'restablecimiento' ? 'Contraseña nueva' : 'Contraseña'} tipo="password"
                            autocomplete={flujo === 'restablecimiento' ? 'new-password' : 'current-password'}
                            valor={formulario.data.password} cambiar={valor => formulario.setData('password', valor)} error={formulario.errors.password} />}
                        {flujo === 'restablecimiento' && <CampoCuenta etiqueta="Repite la contraseña" tipo="password" autocomplete="new-password"
                            valor={formulario.data.password_confirmation} cambiar={valor => formulario.setData('password_confirmation', valor)} />}
                        {flujo === 'verificacion' && <>
                            <p className="text-sm font-semibold wrap-anywhere">{correo}</p>
                            {formulario.errors.email && <p role="alert" className="text-sm text-destructive">{formulario.errors.email}</p>}
                        </>}
                        {flujo === 'segundo-factor' && <>
                            <CampoCuenta etiqueta={usarRecuperacion ? 'Código de recuperación' : 'Código de autenticación'} autocomplete="one-time-code"
                                valor={formulario.data[campoCodigo]} cambiar={valor => formulario.setData(campoCodigo, valor)}
                                error={formulario.errors[campoCodigo] ?? formulario.errors.code} />
                            <Button variante="discreto" className="justify-start" onClick={() => {
                                cambiarRecuperacion(!usarRecuperacion);
                                formulario.reset('code', 'recovery_code');
                                formulario.clearErrors();
                            }}>{usarRecuperacion ? 'Usar aplicación de autenticación' : 'Usar código de recuperación'}</Button>
                        </>}
                        <Button type="submit" disabled={formulario.processing}>{pantalla.accion}</Button>
                        {flujo === 'ingreso' && <Link href="/recuperar-contrasena" className="inline-flex min-h-10 items-center justify-center text-sm font-semibold text-primary hover:underline">
                            ¿Olvidaste tu contraseña?
                        </Link>}
                        {flujo === 'verificacion' && <Link href="/cerrar-sesion" method="post" as="button" className="min-h-10 rounded-control text-sm font-semibold text-primary hover:underline">
                            Cerrar sesión
                        </Link>}
                        {flujo === 'recuperacion' && <Link href="/iniciar-sesion" className="inline-flex min-h-10 items-center justify-center text-sm font-semibold text-primary hover:underline">
                            Volver a iniciar sesión
                        </Link>}
                    </form>
                </CardContent>
            </Card>
            <Link href="/" className="mt-3 inline-flex min-h-10 items-center gap-2 text-sm font-semibold text-primary hover:underline">
                <ArrowLeft className="size-4" aria-hidden="true" /> Volver al portal
            </Link>
        </main>
    </>;
}
