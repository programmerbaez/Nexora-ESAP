import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { CampoCuenta, MarcoCuenta } from '@/components/empresa/cuenta';
import { Etiqueta } from '@/components/empresa/estado';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Confirmacion } from '@/components/ui/dialog';

type Sesion = { clave: string; actual: boolean; ip: string | null; agente: string; actividad: number };
type SeguridadProps = {
    dosFactores: { activa: boolean; configurada: boolean; qr: string | null };
    sesionesDisponibles: boolean;
    sesiones: Sesion[];
    formatoFecha: string;
    puedeInvitar: boolean;
};

const rutaFactor = '/user/two-factor-authentication';

export default function Seguridad({ dosFactores, sesionesDisponibles, sesiones, formatoFecha, puedeInvitar }: SeguridadProps) {
    const clave = useForm({ current_password: '', password: '', password_confirmation: '' });
    const codigo = useForm({ code: '' });
    const invitacion = useForm({ name: '', email: '' });
    const [secreto, cambiarSecreto] = useState('');
    const [errorSecreto, cambiarErrorSecreto] = useState(false);
    const [codigos, cambiarCodigos] = useState<string[]>([]);
    const [errorCodigos, cambiarErrorCodigos] = useState('');
    const [cargandoCodigos, cambiarCargandoCodigos] = useState(false);

    async function consultarCodigos() {
        cambiarCargandoCodigos(true);
        cambiarErrorCodigos('');
        try {
            const respuesta = await fetch('/user/two-factor-recovery-codes', { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!respuesta.ok) throw new Error();
            cambiarCodigos(await respuesta.json());
        } catch {
            cambiarErrorCodigos('No se pudieron consultar los códigos. Confirma tu contraseña y vuelve a intentarlo.');
        } finally {
            cambiarCargandoCodigos(false);
        }
    }

    async function consultarSecreto() {
        if (secreto) {
            cambiarSecreto('');
            return;
        }
        try {
            const respuesta = await fetch('/user/two-factor-secret-key', { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!respuesta.ok) throw new Error();
            cambiarSecreto((await respuesta.json()).secretKey);
            cambiarErrorSecreto(false);
        } catch {
            cambiarErrorSecreto(true);
        }
    }

    function fecha(segundos: number) {
        const fecha = new Date(segundos * 1000);
        return formatoFecha === 'iso' ? fecha.toISOString() : new Intl.DateTimeFormat('es-CO', { dateStyle: 'medium', timeStyle: 'short' }).format(fecha);
    }

    return <MarcoCuenta titulo="Seguridad y sesiones">
        <Card>
            <CardHeader><h2 className="text-lg font-bold">Cambiar contraseña</h2></CardHeader>
            <CardContent>
                <form className="grid max-w-lg gap-4" onSubmit={evento => {
                    evento.preventDefault();
                    clave.put('/cuenta/contrasena', { onFinish: () => clave.reset() });
                }}>
                    <CampoCuenta etiqueta="Contraseña actual" tipo="password" autocomplete="current-password"
                        valor={clave.data.current_password} cambiar={valor => clave.setData('current_password', valor)} error={clave.errors.current_password} />
                    <CampoCuenta etiqueta="Contraseña nueva" tipo="password" autocomplete="new-password"
                        valor={clave.data.password} cambiar={valor => clave.setData('password', valor)} error={clave.errors.password} />
                    <CampoCuenta etiqueta="Repite la contraseña" tipo="password" autocomplete="new-password"
                        valor={clave.data.password_confirmation} cambiar={valor => clave.setData('password_confirmation', valor)} />
                    <p className="text-sm text-muted-foreground">Usa al menos 12 caracteres. Se revocarán tus demás sesiones.</p>
                    <div><Button type="submit" disabled={clave.processing}>Actualizar contraseña</Button></div>
                </form>
            </CardContent>
        </Card>
        <Card>
            <CardHeader><h2 className="text-lg font-bold">Autenticación de dos factores</h2></CardHeader>
            <CardContent className="grid justify-items-start gap-4">
                <Etiqueta tipo={dosFactores.activa ? 'exito' : 'info'}>
                    {dosFactores.activa ? 'Activada' : dosFactores.configurada ? 'Pendiente de confirmación' : 'Desactivada'}
                </Etiqueta>
                {!dosFactores.configurada && <Button onClick={() => router.post(rutaFactor)}>Configurar segundo factor</Button>}
                {dosFactores.qr && <form className="grid max-w-md gap-3" onSubmit={evento => {
                    evento.preventDefault();
                    codigo.post('/user/confirmed-two-factor-authentication', {
                        onSuccess: () => cambiarSecreto(''), onFinish: () => codigo.reset(),
                    });
                }}>
                    <p className="text-sm text-muted-foreground">Escanea el código con tu aplicación de autenticación.</p>
                    <img src={`data:image/svg+xml;base64,${dosFactores.qr}`} alt="Código QR para configurar el segundo factor" className="size-44 rounded-control bg-white p-3" />
                    <Button variante="secundario" onClick={() => void consultarSecreto()}>
                        {secreto ? 'Ocultar clave de configuración' : 'Ver clave de configuración manual'}
                    </Button>
                    {secreto && <p className="wrap-anywhere font-mono text-sm" role="status">{secreto}</p>}
                    {errorSecreto && <p role="alert" className="text-sm text-destructive">No se pudo consultar la clave de configuración.</p>}
                    <CampoCuenta etiqueta="Código de confirmación" autocomplete="one-time-code" valor={codigo.data.code}
                        cambiar={valor => codigo.setData('code', valor)} error={codigo.errors.code} />
                    <Button type="submit" disabled={codigo.processing}>Confirmar segundo factor</Button>
                </form>}
                {dosFactores.activa && <div className="grid gap-3">
                    <Button variante="secundario" disabled={cargandoCodigos} onClick={() => codigos.length ? cambiarCodigos([]) : void consultarCodigos()}>
                        {codigos.length ? 'Ocultar códigos de recuperación' : 'Ver códigos de recuperación'}
                    </Button>
                    {errorCodigos && <p role="alert" className="text-sm text-destructive">{errorCodigos}</p>}
                    {codigos.length > 0 && <div className="rounded-panel border p-3">
                        <p className="text-sm text-muted-foreground">Guárdalos en un lugar seguro. Cada código se usa una sola vez.</p>
                        <ul className="my-3 grid gap-2 font-mono text-sm sm:grid-cols-2">
                            {codigos.map(item => <li key={item}>{item}</li>)}
                        </ul>
                        <Confirmacion titulo="¿Renovar los códigos?" descripcion="Los códigos anteriores dejarán de funcionar." accion="Renovar códigos"
                            disparador={<Button variante="secundario">Renovar códigos</Button>}
                            alConfirmar={() => { cambiarCodigos([]); router.post('/user/two-factor-recovery-codes'); }} />
                    </div>}
                </div>}
                {dosFactores.configurada && <Confirmacion titulo="¿Desactivar el segundo factor?"
                    descripcion="Los próximos ingresos dejarán de pedir el código de autenticación." accion="Desactivar"
                    disparador={<Button variante="secundario">Desactivar segundo factor</Button>}
                    alConfirmar={() => { cambiarCodigos([]); cambiarSecreto(''); router.delete(rutaFactor); }} />}
            </CardContent>
        </Card>
        <Card>
            <CardHeader><h2 className="text-lg font-bold">Sesiones activas</h2></CardHeader>
            <CardContent>
                {!sesionesDisponibles && <p className="text-sm text-muted-foreground">Esta instalación necesita sesiones en base de datos para listar y revocar dispositivos.</p>}
                {sesionesDisponibles && !sesiones.length && <p className="text-sm text-muted-foreground">Todavía no hay sesiones activas registradas.</p>}
                <ul className="divide-y">
                    {sesiones.map(sesion => <li key={sesion.clave} className="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div className="min-w-0">
                            <p className="text-sm font-semibold">{sesion.actual ? 'Sesión actual' : 'Otro dispositivo'}</p>
                            <p className="wrap-anywhere text-sm text-muted-foreground">{sesion.ip ?? 'IP sin registrar'} · {fecha(sesion.actividad)}</p>
                            {sesion.agente && <p className="wrap-anywhere text-xs text-muted-foreground">{sesion.agente}</p>}
                        </div>
                        {!sesion.actual && <Confirmacion titulo="¿Revocar esta sesión?" descripcion="El otro dispositivo deberá iniciar sesión otra vez."
                            accion="Revocar sesión" disparador={<Button variante="secundario">Revocar sesión</Button>}
                            alConfirmar={() => router.delete(`/cuenta/sesiones/${sesion.clave}`)} />}
                    </li>)}
                </ul>
            </CardContent>
        </Card>
        {puedeInvitar && <Card>
            <CardHeader><h2 className="text-lg font-bold">Invitar a una persona</h2></CardHeader>
            <CardContent>
                <form className="grid max-w-lg gap-4" onSubmit={evento => {
                    evento.preventDefault();
                    invitacion.post('/cuenta/invitaciones', { onSuccess: () => invitacion.reset() });
                }}>
                    <CampoCuenta etiqueta="Nombre de la persona" valor={invitacion.data.name} cambiar={valor => invitacion.setData('name', valor)} error={invitacion.errors.name} />
                    <CampoCuenta etiqueta="Correo de la persona" tipo="email" valor={invitacion.data.email} cambiar={valor => invitacion.setData('email', valor)} error={invitacion.errors.email} />
                    <p className="text-sm text-muted-foreground">Se enviará un enlace para que la persona elija su contraseña. La cuenta se crea sin permisos de administración.</p>
                    <div><Button type="submit" disabled={invitacion.processing}>Enviar invitación</Button></div>
                </form>
            </CardContent>
        </Card>}
    </MarcoCuenta>;
}
