import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Entorno } from '@/components/empresa/entorno';
import { Button } from '@/components/ui/button';
import { Confirmacion } from '@/components/ui/dialog';
import { Field, Input, Select } from '@/components/ui/field';

const nombres = { local: 'Local', dropbox: 'Dropbox', s3: 'Amazon S3', minio: 'MinIO' };
const acciones: Record<string, string> = {
    conectar: 'Conexión', desconectar: 'Desconexión', validar: 'Validación',
    solicitar_migracion: 'Solicitud de migración', migrar: 'Migración', cambio_externo: 'Cambio externo', sincronizar: 'Sincronización', restaurar: 'Restauración', importar: 'Importación',
};
const resultados: Record<string, string> = {
    correcto: 'Correcto', ubicacion_distinta: 'Ubicación distinta', cuenta_ya_vinculada: 'Cuenta ya vinculada', sin_conexion: 'Sin conexión',
    conflicto: 'Conflicto', temporal: 'Error temporal', autorizacion: 'Autorización vencida o revocada',
    limite_api: 'Límite de API', proveedor_principal: 'Proveedor principal', operacion_rechazada: 'Operación rechazada',
    cursor_reiniciado: 'Cursor reiniciado', principal_modificado: 'Cambió el proveedor principal',
    interrumpido: 'Interrumpido', sin_autorizacion: 'Sin autorización', contenido_ausente: 'Contenido ausente',
    ausente: 'Ausente', modificado: 'Modificado', externo: 'Archivo externo', revision_externa: 'Revisión externa', retirado: 'Retirado',
    concesion_revocada: 'Concesión revocada', tamano_invalido: 'Tamaño inválido',
    sin_endpoint: 'Endpoint de MinIO sin configurar', endpoint_invalido: 'Endpoint de MinIO inválido',
    origen_invalido: 'Origen inválido', hallazgo_invalido: 'Hallazgo inválido',
};
type Tipo = keyof typeof nombres;
type Hallazgo = { id: number; ruta: string; estado: 'ausente' | 'externo' | 'modificado' | 'restaurado' | 'revision_externa'; autor_externo: string | null };
type Props = {
    empresa: { id: number; nombre: string };
    principal: Tipo;
    conectados: Tipo[];
    dropboxDisponible: boolean;
    minioDisponible: boolean;
    hallazgos: { data: Hallazgo[]; prev_page_url: string | null; next_page_url: string | null };
    operaciones: { tipo: Tipo; operacion: string; resultado: string; usuario_id: number | null; created_at: string; ruta: string | null; autor_externo: string | null }[];
};

export default function Almacenamiento({ empresa, principal, conectados, dropboxDisponible, minioDisponible, hallazgos, operaciones }: Props) {
    const documentos = '/empresas/' + empresa.id + '/documentos';
    const base = documentos + '/almacenamiento';
    const { errors, estadoCuenta } = usePage<{ estadoCuenta?: string }>().props;
    const [procesando, cambiarProcesando] = useState(false);
    const conexion = useForm({ tipo: 's3', contenedor: '', region: 'us-east-1', clave: '', secreto: '' });
    const disponibles: Tipo[] = ['local', ...conectados];
    const opciones = [
        's3' as const,
        ...(minioDisponible ? ['minio' as const] : []),
    ];
    const tipo = opciones.includes(conexion.data.tipo as 's3' | 'minio') ? conexion.data.tipo : opciones[0];

    function operar(operacion: string, proveedor: Tipo, datos = {}) {
        router.post(base + '/operar', { operacion, tipo: proveedor, ...datos }, {
            preserveScroll: true, onStart: () => cambiarProcesando(true), onFinish: () => cambiarProcesando(false),
        });
    }

    function conectar(evento: FormEvent<HTMLFormElement>) {
        evento.preventDefault();
        conexion.transform(datos => ({ ...datos, tipo }));
        conexion.post(base + '/conectar', { preserveScroll: true, onFinish: () => conexion.reset('clave', 'secreto') });
    }

    return <Entorno ruta={[{ etiqueta: 'Dashboard', href: '/dashboard' }, { etiqueta: 'Documentos', href: documentos }, { etiqueta: 'Almacenamiento' }]}>
        <Head title="Almacenamiento documental" />
        <div className="mx-auto grid max-w-5xl gap-6">
            <header><h1 className="text-3xl font-bold">Almacenamiento documental</h1><p className="text-muted-foreground">{empresa.nombre}</p></header>
            {estadoCuenta && <p role="status">{estadoCuenta}</p>}
            {[errors.almacenamiento, errors.nombre, errors.archivos, errors['archivos.0']].filter(Boolean).map(error => <p key={error} role="alert" className="text-destructive">{error}</p>)}
            <section className="grid gap-3 rounded-card border bg-card p-4">
                <h2 className="text-lg font-semibold">Proveedores</h2>
                {disponibles.map(proveedor => <div key={proveedor} className="flex flex-wrap items-center gap-3 border-b pb-3">
                    <strong className="mr-auto">{nombres[proveedor]} {proveedor === principal && '· Principal'}</strong>
                    <Button variante="secundario" disabled={procesando} onClick={() => operar('validar', proveedor)}>Validar</Button>
                    {proveedor === principal && proveedor !== 'local' && <Button variante="secundario" disabled={procesando}
                        onClick={() => operar('sincronizar', proveedor)}>Sincronizar</Button>}
                    {proveedor !== principal && <Confirmacion titulo={'Migrar a ' + nombres[proveedor]}
                        descripcion="El proveedor principal cambiará cuando se haya verificado la copia de todos los archivos."
                        accion="Solicitar migración" alConfirmar={() => operar('migrar', proveedor)}
                        disparador={<Button disabled={procesando}>Migrar a {nombres[proveedor]}</Button>} />}
                    {proveedor !== 'local' && proveedor !== principal && <Confirmacion titulo={'Desconectar ' + nombres[proveedor]}
                        descripcion="Se retirará la autorización del ERP. Los archivos remotos se conservarán."
                        accion="Desconectar proveedor" alConfirmar={() => operar('desconectar', proveedor)}
                        disparador={<Button variante="secundario" disabled={procesando}>Desconectar</Button>} />}
                </div>)}
                {dropboxDisponible && <Button className="w-fit" disabled={procesando}
                    onClick={() => router.post(base + '/dropbox')}>{conectados.includes('dropbox') ? 'Renovar autorización de Dropbox' : 'Conectar Dropbox corporativo'}</Button>}
            </section>
            {tipo && <section className="rounded-card border bg-card p-4">
                <h2 className="mb-3 text-lg font-semibold">Conectar o renovar almacenamiento de objetos</h2>
                <form onSubmit={conectar} className="grid gap-4 sm:grid-cols-2">
                    <Field etiqueta="Proveedor" error={conexion.errors.tipo}>{atributos => <Select {...atributos} value={tipo} onChange={e => conexion.setData('tipo', e.target.value)}>
                        {opciones.map(opcion => <option key={opcion} value={opcion}>{nombres[opcion]}</option>)}
                    </Select>}</Field>
                    <Field etiqueta="Bucket" error={conexion.errors.contenedor}>{atributos => <Input {...atributos} required value={conexion.data.contenedor} onChange={e => conexion.setData('contenedor', e.target.value)} />}</Field>
                    <Field etiqueta="Región" error={conexion.errors.region}>{atributos => <Input {...atributos} required value={conexion.data.region} onChange={e => conexion.setData('region', e.target.value)} />}</Field>
                    <Field etiqueta="Clave de acceso" error={conexion.errors.clave}>{atributos => <Input {...atributos} required autoComplete="off" type="password" value={conexion.data.clave} onChange={e => conexion.setData('clave', e.target.value)} />}</Field>
                    <Field etiqueta="Clave secreta" error={conexion.errors.secreto}>{atributos => <Input {...atributos} required autoComplete="new-password" type="password" value={conexion.data.secreto} onChange={e => conexion.setData('secreto', e.target.value)} />}</Field>
                    <Button type="submit" className="self-end" disabled={conexion.processing}>Validar y conectar</Button>
                </form>
            </section>}
            <section className="grid gap-3 rounded-card border bg-card p-4">
                <h2 className="text-lg font-semibold">Cambios externos</h2>
                {!hallazgos.data.length && <p className="text-sm text-muted-foreground">Sin cambios pendientes de revisión.</p>}
                {hallazgos.data.map(hallazgo => <div key={hallazgo.id} className="grid gap-2 border-b pb-3">
                    <p className="break-all font-medium">{hallazgo.ruta}</p>
                    <p className="break-all text-sm">{({ ausente: 'Contenido ausente', externo: 'Archivo externo', modificado: 'Conflicto de contenido', revision_externa: 'Revisión externa con contenido verificado', restaurado: 'Restaurado' })[hallazgo.estado]} · {hallazgo.autor_externo ? 'Cuenta externa de Dropbox ' + hallazgo.autor_externo : 'Identidad externa no disponible'}</p>
                    {hallazgo.estado === 'ausente' && disponibles.filter(origen => origen !== principal).map(origen => <Button key={origen}
                        className="w-fit" variante="secundario" disabled={procesando} onClick={() => operar('restaurar', principal, { origen, hallazgo: hallazgo.id })}>
                        Restaurar desde {nombres[origen]}</Button>)}
                    {(hallazgo.estado === 'externo' || hallazgo.estado === 'modificado') && <form className="flex flex-wrap items-end gap-2" onSubmit={evento => {
                        evento.preventDefault();
                        const nombre = new FormData(evento.currentTarget).get('nombre');
                        operar('importar', principal, { hallazgo: hallazgo.id, nombre });
                    }}>
                        <Field etiqueta="Nombre para importar en la raíz">{atributos => <Input {...atributos} name="nombre" defaultValue={hallazgo.estado === 'externo' ? hallazgo.ruta.split('/').at(-1) : ''} required maxLength={180} />}</Field>
                        <Button type="submit" variante="secundario" disabled={procesando}>Importar como documento nuevo</Button>
                    </form>}
                </div>)}
                <nav className="flex gap-4 text-sm" aria-label="Páginas de cambios externos">
                    {hallazgos.prev_page_url && <Link href={hallazgos.prev_page_url} className="underline">Anterior</Link>}
                    {hallazgos.next_page_url && <Link href={hallazgos.next_page_url} className="underline">Siguiente</Link>}
                </nav>
            </section>
            <section className="rounded-card border bg-card p-4">
                <h2 className="mb-3 text-lg font-semibold">Historial de operaciones</h2>
                {!operaciones.length && <p className="text-sm text-muted-foreground">Sin operaciones registradas.</p>}
                <ul className="grid gap-2 text-sm">
                    {operaciones.map((operacion, indice) => <li key={indice} className="border-b pb-2">
                        {operacion.created_at} · {nombres[operacion.tipo]} · {acciones[operacion.operacion]} · {resultados[operacion.resultado] ?? operacion.resultado}
                        {operacion.ruta && <p className="break-all">{operacion.ruta} · {operacion.autor_externo ? 'Cuenta externa de Dropbox ' + operacion.autor_externo : 'Identidad externa no disponible'}</p>}
                        {operacion.usuario_id !== null && ' · Usuario ERP ' + operacion.usuario_id}
                    </li>)}
                </ul>
            </section>
        </div>
    </Entorno>;
}
