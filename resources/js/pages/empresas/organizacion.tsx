import { Head, Link, router, useForm } from '@inertiajs/react';
import { Building2, Download, Pencil } from 'lucide-react';
import { useState } from 'react';
import { AvisoCuenta, CampoCuenta } from '@/components/empresa/cuenta';
import { Entorno } from '@/components/empresa/entorno';
import { Etiqueta } from '@/components/empresa/estado';
import { Tabla, type Columna } from '@/components/empresa/tabla';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Confirmacion } from '@/components/ui/dialog';
import { Field, Input, Select } from '@/components/ui/field';

type Fila = { id: number; codigo: string; nombre: string; ciudad?: string; direccion?: string } & Record<string, string | number | boolean | undefined>;
type Catalogo = { etiqueta: string; padre: string | null; campo: string | null; filas: Fila[] };
type Vinculo = { id: number; nombre: string; correo: string; rol: string; propia: boolean; cargo: string | null; roles_modulos: Record<string, string> };
type Exportacion = { id: string; estado: 'lista' | 'pendiente' | 'rechazada' | 'fallida'; created_at: string };
type Empresa = {
    id: number; nombre: string; razon_social: string; identificacion_tributaria: string; pais: string;
    moneda: string; zona_horaria: string; idioma: string; correo_institucional: string | null; logo: string | null;
    configuracion_documental: { prefijo: string; retencion_dias: number; carpetas: string[] };
};
const estadoExportacion = {
    lista: { tipo: 'exito', titulo: 'Lista' },
    pendiente: { tipo: 'info', titulo: 'Pendiente' },
    rechazada: { tipo: 'aviso', titulo: 'Rechazada' },
    fallida: { tipo: 'error', titulo: 'Fallida' },
} as const;

function ListaCatalogo({ clave, datos, padre, base, administrar }: {
    clave: string; datos: Catalogo; padre?: Catalogo; base: string; administrar: boolean;
}) {
    const [edicion, cambiarEdicion] = useState<number | null>(null);
    const campo = datos.campo;
    const vacio = { codigo: '', nombre: '', ciudad: '', direccion: '', dashboard_aprueba: '0', [campo ?? '_']: '' };
    const formulario = useForm<Record<string, string>>(vacio);
    const errores: Record<string, string | undefined> = formulario.errors;

    function editar(fila: Fila) {
        formulario.setData({
            ...vacio, codigo: fila.codigo, nombre: fila.nombre, ciudad: fila.ciudad ?? '', direccion: fila.direccion ?? '', dashboard_aprueba: fila.dashboard_aprueba ? '1' : '0',
            ...(campo ? { [campo]: String(fila[campo] ?? '') } : {}),
        });
        formulario.clearErrors();
        cambiarEdicion(fila.id);
    }

    const columnas: Columna<Fila>[] = [
        { id: 'codigo', titulo: 'Código', cabeceraFila: true, celda: fila => fila.codigo },
        { id: 'nombre', titulo: 'Nombre', celda: fila => fila.nombre },
    ];
    if (campo && padre) {
        const porId = new Map(padre.filas.map(fila => [fila.id, fila.nombre]));
        columnas.push({ id: 'padre', titulo: padre.etiqueta, celda: fila => porId.get(Number(fila[campo])) ?? 'Sin referencia' });
    } else if (clave === 'sedes') {
        columnas.push({ id: 'ciudad', titulo: 'Ciudad', celda: fila => fila.ciudad });
        columnas.push({ id: 'direccion', titulo: 'Dirección', celda: fila => fila.direccion ?? '—' });
    }
    if (administrar) columnas.push({ id: 'acciones', titulo: 'Acciones', celda: fila => <Button variante="discreto" onClick={() => editar(fila)}>
        <Pencil aria-hidden="true" /> <span className="sr-only">Editar {fila.nombre}</span>
    </Button> });

    return <details className="min-w-0 rounded-panel border bg-card" open={clave === 'sedes' ? true : undefined}>
        <summary className="min-h-11 cursor-pointer rounded-panel px-4 py-3 font-semibold">{datos.etiqueta} <span className="ml-1 text-sm text-muted-foreground">· {datos.filas.length}</span></summary>
        <Tabla titulo={datos.etiqueta} columnas={columnas} filas={datos.filas} clave={fila => String(fila.id)} />
        {administrar && <form className="grid gap-3 border-t p-4 sm:grid-cols-2" onSubmit={evento => {
            evento.preventDefault();
            const url = `${base}/catalogos/${clave}`;
            const opciones = { preserveScroll: true, onSuccess: () => { formulario.setData(vacio); cambiarEdicion(null); } };
            if (edicion) formulario.put(`${url}/${edicion}`, opciones);
            else formulario.post(url, opciones);
        }}>
            <h3 className="text-sm font-bold sm:col-span-2">{edicion ? 'Editar registro' : 'Agregar registro'}</h3>
            <CampoCuenta etiqueta="Código" valor={formulario.data.codigo} error={errores.codigo} cambiar={valor => formulario.setData('codigo', valor)} />
            <CampoCuenta etiqueta="Nombre" valor={formulario.data.nombre} error={errores.nombre} cambiar={valor => formulario.setData('nombre', valor)} />
            {campo && padre && <Field etiqueta={`Referencia en ${padre.etiqueta.toLowerCase()}`} error={errores[campo]}>
                {atributos => <Select {...atributos} required value={formulario.data[campo]} onChange={evento => formulario.setData(campo, evento.target.value)}>
                    <option value="">Seleccionar</option>
                    {padre.filas.map(fila => <option key={fila.id} value={fila.id}>{fila.codigo} · {fila.nombre}</option>)}
                </Select>}
            </Field>}
            {clave === 'sedes' && <>
                <CampoCuenta etiqueta="Ciudad" valor={formulario.data.ciudad} error={errores.ciudad} cambiar={valor => formulario.setData('ciudad', valor)} />
                <Field etiqueta="Dirección (opcional)" error={errores.direccion}>
                    {atributos => <Input {...atributos} value={formulario.data.direccion} onChange={evento => formulario.setData('direccion', evento.target.value)} />}
                </Field>
            </>}
            {clave === 'cargos' && <label className="flex min-h-10 items-center gap-2 text-sm font-semibold">
                <input className="size-4 accent-primary" type="checkbox" checked={formulario.data.dashboard_aprueba === '1'}
                    onChange={evento => formulario.setData('dashboard_aprueba', evento.target.checked ? '1' : '0')} />
                Mostrar solicitudes por aprobar para este cargo
            </label>}
            <div className="flex flex-wrap gap-2 sm:col-span-2">
                <Button type="submit" disabled={formulario.processing}>Guardar registro</Button>
                {edicion && <Button variante="secundario" onClick={() => { formulario.setData(vacio); formulario.clearErrors(); cambiarEdicion(null); }}>Cancelar edición</Button>}
            </div>
        </form>}
    </details>;
}

function PermisoModulo({ base, membresia, modulo, nombre, actual }: { base: string; membresia: number; modulo: string; nombre: string; actual: string }) {
    const formulario = useForm({ modulo, rol: actual });
    return <form className="grid gap-2 rounded-control border p-2" onSubmit={evento => {
        evento.preventDefault();
        formulario.patch(`${base}/membresias/${membresia}/permisos-modulo`, { preserveScroll: true });
    }}>
        <Field etiqueta={nombre} error={formulario.errors.rol ?? formulario.errors.modulo}>
            {atributos => <Select {...atributos} value={formulario.data.rol} onChange={evento => formulario.setData('rol', evento.target.value)}>
                <option value="ninguno">Sin acceso</option><option value="lector">Lector</option><option value="operador">Operador</option>
                <option value="supervisor">Supervisor</option><option value="auditor">Auditor</option>
            </Select>}
        </Field>
        <Button type="submit" disabled={formulario.processing || formulario.data.rol === actual}>Guardar permiso</Button>
    </form>;
}

export default function Organizacion({ empresa, modulos, modulosPermisos, catalogos, administrar, membresias, exportaciones }: {
    empresa: Empresa; modulos: string[]; modulosPermisos: Record<string, string>; catalogos: Record<string, Catalogo>; administrar: boolean; membresias: Vinculo[]; exportaciones: Exportacion[];
}) {
    const base = `/empresas/${empresa.id}`;
    const vinculo = useForm({ correo: '', rol: 'integrante', cargo_id: '' });
    const logo = useForm<{ logo: File | null }>({ logo: null });
    const configuracion = empresa.configuracion_documental;
    const formatoFecha = new Intl.DateTimeFormat('es-CO', { dateStyle: 'medium', timeStyle: 'short', timeZone: empresa.zona_horaria });

    return <>
        <Head title={empresa.nombre} />
        <Entorno ruta={[{ etiqueta: 'Empresas', href: '/empresas' }, { etiqueta: empresa.nombre }]}>
            <div className="min-w-0 space-y-5">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="flex min-w-0 items-center gap-3">
                        {empresa.logo ? <img src={empresa.logo} alt={`Logotipo de ${empresa.nombre}`} width={52} height={52} className="size-[52px] rounded-control border bg-card object-contain" />
                            : <span className="grid size-[52px] shrink-0 place-items-center rounded-control bg-accent text-accent-foreground"><Building2 aria-hidden="true" /></span>}
                        <div className="min-w-0">
                            <h1 className="wrap-anywhere text-3xl font-bold tracking-tight">{empresa.nombre}</h1>
                            <p className="wrap-anywhere text-sm text-muted-foreground">{empresa.razon_social} · {empresa.identificacion_tributaria}</p>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {administrar && <Link href={`${base}/auditoria`} className="inline-flex min-h-10 items-center rounded-control border border-input bg-card px-4 text-sm font-semibold hover:bg-muted">Abrir auditoría</Link>}
                        <Link href="/empresas" className="inline-flex min-h-10 items-center rounded-control border border-input bg-card px-4 text-sm font-semibold hover:bg-muted">Cambiar empresa</Link>
                    </div>
                </div>
                <AvisoCuenta />
                <div className="grid gap-4 xl:grid-cols-2">
                    <Card>
                        <CardHeader><h2 className="font-bold">Información institucional</h2></CardHeader>
                        <CardContent>
                            <dl className="grid gap-3 text-sm sm:grid-cols-2">
                                {[
                                    ['País', empresa.pais], ['Moneda', empresa.moneda], ['Zona horaria', empresa.zona_horaria],
                                    ['Idioma', empresa.idioma], ['Correo institucional', empresa.correo_institucional ?? 'Sin definir'],
                                ].map(([titulo, valor]) => <div key={titulo}><dt className="font-semibold">{titulo}</dt><dd className="wrap-anywhere text-muted-foreground">{valor}</dd></div>)}
                            </dl>
                            {administrar && <form className="mt-4 grid gap-2 border-t pt-4" onSubmit={evento => {
                                evento.preventDefault();
                                const formulario = evento.currentTarget;
                                logo.post(`${base}/logo`, { preserveScroll: true, onSuccess: () => { formulario.reset(); logo.reset(); } });
                            }}>
                                <Field etiqueta="Cambiar logotipo" ayuda="JPEG, PNG o WebP de hasta 2 MB." error={logo.errors.logo}>
                                    {atributos => <Input {...atributos} type="file" accept="image/jpeg,image/png,image/webp" required onChange={evento => logo.setData('logo', evento.target.files?.[0] ?? null)} />}
                                </Field>
                                <div><Button variante="secundario" type="submit" disabled={logo.processing || !logo.data.logo}>Guardar logotipo</Button></div>
                            </form>}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader><h2 className="font-bold">Configuración de la empresa</h2></CardHeader>
                        <CardContent className="grid gap-4 text-sm">
                            <div>
                                <h3 className="mb-2 font-semibold">Módulos configurados</h3>
                                {modulos.length ? <ul className="flex flex-wrap gap-2">{modulos.map(modulo => <li key={modulo}><Etiqueta tipo="info">{modulo}</Etiqueta></li>)}</ul>
                                    : <p className="text-muted-foreground">Sin módulos configurados.</p>}
                            </div>
                            <div className="border-t pt-4">
                                <h3 className="mb-1 font-semibold">Configuración documental inicial</h3>
                                <p className="text-muted-foreground">Prefijo {configuracion.prefijo} · Retención de {configuracion.retencion_dias} días.</p>
                                <ul className="mt-2 list-inside list-disc text-muted-foreground">
                                    {configuracion.carpetas.map(carpeta => <li key={carpeta}>{carpeta}</li>)}
                                </ul>
                            </div>
                        </CardContent>
                    </Card>
                </div>
                <section aria-labelledby="organizacion-empresarial" className="grid grid-cols-1 gap-3">
                    <h2 id="organizacion-empresarial" className="text-xl font-bold">Organización empresarial</h2>
                    {Object.entries(catalogos).map(([clave, catalogo]) => <ListaCatalogo key={`${empresa.id}-${clave}`} clave={clave} datos={catalogo}
                        padre={catalogo.padre ? catalogos[catalogo.padre] : undefined} base={base} administrar={administrar} />)}
                </section>
                {administrar && <Card>
                    <CardHeader><h2 className="font-bold">Membresías empresariales</h2></CardHeader>
                    <CardContent className="grid gap-4">
                        <form className="grid items-end gap-3 sm:grid-cols-2" onSubmit={evento => {
                            evento.preventDefault();
                            vinculo.post(`${base}/membresias`, { preserveScroll: true, onSuccess: () => vinculo.reset() });
                        }}>
                            <CampoCuenta etiqueta="Correo de una cuenta verificada" tipo="email" valor={vinculo.data.correo} error={vinculo.errors.correo}
                                cambiar={valor => vinculo.setData('correo', valor)} />
                            <Field etiqueta="Rol" error={vinculo.errors.rol}>
                                {atributos => <Select {...atributos} value={vinculo.data.rol} onChange={evento => vinculo.setData('rol', evento.target.value)}>
                                    <option value="integrante">Integrante</option><option value="administrador">Administrador</option>
                                </Select>}
                            </Field>
                            <Field etiqueta="Cargo y departamento" error={vinculo.errors.cargo_id}>
                                {atributos => <Select {...atributos} value={vinculo.data.cargo_id} onChange={evento => vinculo.setData('cargo_id', evento.target.value)}>
                                    <option value="">Sin asignación departamental</option>
                                    {catalogos.cargos.filas.map(cargo => <option key={cargo.id} value={cargo.id}>
                                        {cargo.nombre} · {catalogos.departamentos.filas.find(fila => fila.id === cargo.departamento_id)?.nombre}
                                    </option>)}
                                </Select>}
                            </Field>
                            <div><Button type="submit" disabled={vinculo.processing}>Asignar membresía</Button></div>
                        </form>
                        <ul className="divide-y">
                            {membresias.map(membresia => <li key={membresia.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
                                <div className="min-w-0">
                                    <p className="wrap-anywhere text-sm font-semibold">{membresia.nombre}{membresia.propia && ' (tu cuenta)'}</p>
                                    <p className="wrap-anywhere text-sm text-muted-foreground">{membresia.correo} · {membresia.rol === 'administrador' ? 'Administrador' : 'Integrante'}{membresia.cargo && ` · ${membresia.cargo}`}</p>
                                </div>
                                {membresia.rol === 'integrante' && <details className="w-full rounded-control border p-3">
                                    <summary className="cursor-pointer text-sm font-semibold">Permisos por módulo</summary>
                                    <p className="my-2 text-sm text-muted-foreground">Requieren cargo asignado y confirmación reciente de contraseña. No modifican permisos documentales.</p>
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        {Object.entries(modulosPermisos).map(([clave, nombre]) => <PermisoModulo key={`${membresia.id}-${clave}-${membresia.roles_modulos[clave] ?? 'ninguno'}`} base={base} membresia={membresia.id} modulo={clave} nombre={nombre} actual={membresia.roles_modulos[clave] ?? 'ninguno'} />)}
                                    </div>
                                </details>}
                                <Confirmacion titulo="¿Revocar esta membresía?" descripcion="La persona perderá el acceso a esta empresa."
                                    disparador={<Button variante="secundario">Revocar membresía</Button>}
                                    accion="Revocar" alConfirmar={() => router.delete(`${base}/membresias/${membresia.id}`, { preserveScroll: true, onError: errores => vinculo.setError('rol', errores.membresia) })} />
                            </li>)}
                        </ul>
                    </CardContent>
                </Card>}
                <Card>
                    <CardHeader><h2 className="font-bold">Exportaciones de la organización</h2></CardHeader>
                    <CardContent>
                        <div className="mb-3 flex flex-wrap gap-2">
                            <Button onClick={() => router.post(`${base}/exportaciones`, {}, { preserveScroll: true })}>Solicitar CSV</Button>
                            <Button variante="secundario" onClick={() => router.reload({ only: ['exportaciones'] })}>Actualizar lista</Button>
                        </div>
                        {!exportaciones.length && <p className="text-sm text-muted-foreground">Tus exportaciones de esta empresa aparecerán aquí.</p>}
                        <ul className="divide-y">
                            {exportaciones.map(exportacion => <li key={exportacion.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                                <div className="flex flex-wrap items-center gap-2 text-sm">
                                    <time dateTime={exportacion.created_at}>{formatoFecha.format(new Date(exportacion.created_at))}</time>
                                    <Etiqueta tipo={estadoExportacion[exportacion.estado].tipo}>{estadoExportacion[exportacion.estado].titulo}</Etiqueta>
                                </div>
                                {exportacion.estado === 'lista' && <a href={`${base}/exportaciones/${exportacion.id}`} className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-primary hover:underline">
                                    <Download className="size-4" aria-hidden="true" /> Descargar CSV
                                </a>}
                            </li>)}
                        </ul>
                    </CardContent>
                </Card>
            </div>
        </Entorno>
    </>;
}
