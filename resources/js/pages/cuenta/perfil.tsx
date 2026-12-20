import { Link, router, useForm } from '@inertiajs/react';
import { UserRound } from 'lucide-react';
import { CampoCuenta, MarcoCuenta } from '@/components/empresa/cuenta';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Confirmacion } from '@/components/ui/dialog';
import { Field, Input, Select } from '@/components/ui/field';
import { SelectorTema } from '@/components/ui/selector-tema';

export default function Perfil({ perfil }: {
    perfil: { nombre: string; correo: string; foto: string | null; formatoFecha: string };
}) {
    const datos = useForm({ name: perfil.nombre, formato_fecha: perfil.formatoFecha });
    const foto = useForm<{ foto: File | null }>({ foto: null });

    return <MarcoCuenta titulo="Perfil y preferencias">
        <Card>
            <CardHeader><h2 className="text-lg font-bold">Información de la cuenta</h2></CardHeader>
            <CardContent className="grid gap-6 md:grid-cols-2">
                <form className="grid gap-4" onSubmit={evento => { evento.preventDefault(); datos.patch('/cuenta'); }}>
                    <CampoCuenta etiqueta="Nombre" valor={datos.data.name} cambiar={valor => datos.setData('name', valor)} error={datos.errors.name} autocomplete="name" />
                    <div><p className="text-sm font-semibold">Correo verificado</p><p className="mt-1 wrap-anywhere text-sm text-muted-foreground">{perfil.correo}</p></div>
                    <Field etiqueta="Formato de fecha para sesiones" error={datos.errors.formato_fecha}>
                        {atributos => <Select {...atributos} value={datos.data.formato_fecha} onChange={evento => datos.setData('formato_fecha', evento.target.value)}>
                            <option value="local">Colombia</option><option value="iso">ISO (UTC)</option>
                        </Select>}
                    </Field>
                    <div><Button type="submit" disabled={datos.processing}>Guardar preferencias</Button></div>
                </form>
                <div>
                    <p className="mb-1.5 text-sm font-semibold">Tema</p>
                    <SelectorTema />
                </div>
            </CardContent>
        </Card>
        <Card>
            <CardHeader><h2 className="text-lg font-bold">Fotografía de perfil</h2></CardHeader>
            <CardContent className="grid items-start gap-4 sm:grid-cols-[auto_1fr]">
                {perfil.foto ? <img src={perfil.foto} width={80} height={80} className="size-20 rounded-panel object-cover" alt="Tu fotografía de perfil" />
                    : <div className="grid size-20 place-items-center rounded-panel bg-accent text-accent-foreground"><UserRound aria-hidden="true" /></div>}
                <form className="grid max-w-lg gap-3" onSubmit={evento => {
                    evento.preventDefault();
                    const formulario = evento.currentTarget;
                    foto.post('/cuenta/foto', { onSuccess: () => { foto.reset(); formulario.reset(); } });
                }}>
                    <Field etiqueta="Seleccionar fotografía" ayuda="JPEG, PNG o WebP. Hasta 2 MB." error={foto.errors.foto}>
                        {atributos => <Input {...atributos} type="file" accept="image/jpeg,image/png,image/webp" required
                            onChange={evento => foto.setData('foto', evento.target.files?.[0] ?? null)} />}
                    </Field>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={foto.processing || !foto.data.foto}>Guardar fotografía</Button>
                        {perfil.foto && <Confirmacion titulo="¿Quitar tu fotografía?" descripcion="Se retirará la imagen de tu perfil."
                            accion="Quitar fotografía" alConfirmar={() => router.delete('/cuenta/foto')}
                            disparador={<Button variante="secundario">Quitar fotografía</Button>} />}
                    </div>
                </form>
            </CardContent>
        </Card>
        <Link href="/cerrar-sesion" method="post" as="button" className="inline-flex min-h-10 items-center rounded-control border border-input bg-card px-4 text-sm font-semibold hover:bg-muted">Cerrar sesión</Link>
    </MarcoCuenta>;
}
