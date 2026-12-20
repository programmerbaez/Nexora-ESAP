import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Download, Filter, History, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { AvisoCuenta } from '@/components/empresa/cuenta';
import { Entorno } from '@/components/empresa/entorno';
import { Estado, Etiqueta } from '@/components/empresa/estado';
import { Tabla, type Columna } from '@/components/empresa/tabla';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Ventana } from '@/components/ui/dialog';
import { Field, Input, Select } from '@/components/ui/field';

const accionesNombres: Record<string, string> = {
    creacion: 'Creación', modificacion: 'Modificación', eliminacion: 'Eliminación', restauracion: 'Restauración',
    aprobacion: 'Aprobación', descarga: 'Descarga', movimiento: 'Movimiento', 'cambio-permisos': 'Cambio de permisos',
    acceso: 'Acceso', exportacion: 'Exportación', retencion: 'Retención',
};
const resultados = {
    exito: { etiqueta: 'Éxito', tipo: 'exito' },
    denegado: { etiqueta: 'Denegado', tipo: 'aviso' },
    error: { etiqueta: 'Error', tipo: 'error' },
} as const;

const campos = [
    ['usuario_id', 'Usuario'], ['departamento_id', 'Departamento'], ['desde', 'Desde'],
    ['hasta', 'Hasta'], ['entidad', 'Tipo de recurso'], ['recurso_id', 'Identificador del recurso'],
] as const;
type Filtro = typeof campos[number][0] | 'accion';
type Datos = { antes: Record<string, unknown>; despues: Record<string, unknown>; contexto: Record<string, unknown> };
type Evento = {
    secuencia: number; usuario_id: number | null; sede_id: number | null; departamento_id: number | null;
    fecha_hora: string; modulo: string; accion: string; entidad: string; recurso_id: string;
    resultado: keyof typeof resultados; correlacion: string; motivo: string | null; huella: string; datos: Datos;
};
type Props = {
    empresa: { id: number; nombre: string; zona_horaria: string };
    eventos: { data: Evento[]; prev_page_url: string | null; next_page_url: string | null };
    filtros: Partial<Record<Filtro, string | number | null>>;
    acciones: string[];
    departamentos: { id: number; nombre: string }[];
    usuarios: { id: number; name: string }[];
    dias: number;
};

function DetalleEvento({ evento }: { evento: Evento }) {
    return <Ventana titulo={`Evento ${evento.secuencia}`} descripcion={`${accionesNombres[evento.accion]} de ${evento.entidad} · ${evento.recurso_id}`}
        posicion="derecha" disparador={<Button variante="secundario">Ver detalle</Button>}>
        <dl className="grid gap-3 text-sm">
            {[
                ['Usuario', evento.usuario_id], ['Sede', evento.sede_id], ['Departamento', evento.departamento_id],
                ['Motivo', evento.motivo], ['Correlación', evento.correlacion], ['Huella', evento.huella],
            ].map(([titulo, valor]) => <div key={titulo}><dt className="font-semibold">{titulo}</dt><dd className="wrap-anywhere text-muted-foreground">{valor ?? 'Sin asignar'}</dd></div>)}
        </dl>
        {(['antes', 'despues', 'contexto'] as const).map((clave, indice) => <section key={clave} className="mt-4">
            <h3 className="text-sm font-semibold">{['Valores anteriores', 'Valores posteriores', 'Contexto técnico'][indice]}</h3>
            {Object.keys(evento.datos[clave]).length ? <pre className="mt-2 overflow-auto whitespace-pre-wrap wrap-anywhere rounded-control bg-muted p-3 text-xs">
                {JSON.stringify(evento.datos[clave], null, 2)}
            </pre> : <p className="mt-1 text-sm text-muted-foreground">Sin valores registrados.</p>}
        </section>)}
    </Ventana>;
}

export default function Auditoria({ empresa, eventos, filtros, acciones, departamentos, usuarios, dias }: Props) {
    const base = `/empresas/${empresa.id}/auditoria`;
    const [estado, cambiarEstado] = useState<'inicio' | 'carga' | 'exito' | 'alterada' | 'error'>('inicio');
    const plazo = useForm({ dias });
    const formulario = useForm(Object.fromEntries([...campos.map(([campo]) => campo), 'accion']
        .map(clave => [clave, String(filtros[clave as Filtro] ?? '')])) as Record<Filtro, string>);
    const errores = usePage<{ errors: Record<string, string> }>().props.errors;
    const usuarioNombre = new Map(usuarios.map(usuario => [usuario.id, usuario.name]));
    const formato = new Intl.DateTimeFormat('es-CO', { dateStyle: 'short', timeStyle: 'medium', timeZone: empresa.zona_horaria });
    const parametros = new URLSearchParams(Object.entries(filtros).filter(([, valor]) => valor != null && valor !== '')
        .map(([campo, valor]) => [campo, String(valor)])).toString();

    async function verificar() {
        cambiarEstado('carga');
        try {
            const respuesta = await fetch(`${base}/integridad`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            cambiarEstado(respuesta.status === 409 ? 'alterada' : respuesta.ok ? 'exito' : 'error');
        } catch {
            cambiarEstado('error');
        }
    }

    const columnas: Columna<Evento>[] = [
        {
            id: 'fecha', titulo: 'Fecha y hora', cabeceraFila: true,
            celda: evento => <time className="whitespace-nowrap" dateTime={evento.fecha_hora.slice(0, 23).replace(' ', 'T') + 'Z'}>
                {formato.format(new Date(evento.fecha_hora.slice(0, 23).replace(' ', 'T') + 'Z'))}
            </time>,
        },
        { id: 'usuario', titulo: 'Usuario', celda: evento => evento.usuario_id ? usuarioNombre.get(evento.usuario_id) ?? `Cuenta ${evento.usuario_id}` : 'Sistema' },
        { id: 'accion', titulo: 'Acción', celda: evento => <><p className="font-semibold">{accionesNombres[evento.accion]}</p><p className="text-xs text-muted-foreground">{evento.modulo}</p></> },
        { id: 'recurso', titulo: 'Recurso', celda: evento => <Link href={`${base}?${new URLSearchParams({ entidad: evento.entidad, recurso_id: evento.recurso_id })}`}
            aria-label={`Historial de ${evento.entidad} ${evento.recurso_id}`} className="flex items-start gap-2 rounded-control font-semibold text-primary hover:underline">
            <History className="mt-0.5 size-4 shrink-0" aria-hidden="true" /> <span className="wrap-anywhere">{evento.entidad} · {evento.recurso_id}</span>
        </Link> },
        { id: 'resultado', titulo: 'Resultado', celda: evento => <Etiqueta tipo={resultados[evento.resultado].tipo}>{resultados[evento.resultado].etiqueta}</Etiqueta> },
        { id: 'detalle', titulo: 'Detalle', celda: evento => <DetalleEvento evento={evento} /> },
    ];

    return <>
        <Head title="Auditoría empresarial" />
        <Entorno ruta={[{ etiqueta: 'Empresas', href: '/empresas' }, { etiqueta: empresa.nombre, href: `/empresas/${empresa.id}` }, { etiqueta: 'Auditoría' }]}>
            <div className="grid min-w-0 gap-5">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0">
                        <h1 className="text-3xl font-bold tracking-tight">Auditoría empresarial</h1>
                        <p className="mt-1 text-sm text-muted-foreground">Consulta el historial operativo de {empresa.nombre}.</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variante="secundario" disabled={estado === 'carga'} onClick={() => void verificar()}><ShieldCheck aria-hidden="true" /> Verificar integridad</Button>
                        <a href={`${base}/exportar?${parametros}`} className="inline-flex min-h-10 items-center gap-2 rounded-control bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-primary-hover">
                            <Download className="size-4" aria-hidden="true" /> Exportar CSV
                        </a>
                    </div>
                </div>
                <AvisoCuenta />
                {errores.exportacion && <div role="alert"><Estado tipo="aviso" titulo={errores.exportacion} /></div>}
                {estado !== 'inicio' && <div role="status">
                    <Estado tipo={estado === 'exito' ? 'exito' : estado === 'carga' ? 'carga' : 'error'}
                        titulo={{
                            carga: 'Verificando la cadena', exito: 'Cadena verificada',
                            alterada: 'Se detectó una alteración en la cadena', error: 'No se pudo verificar la cadena',
                        }[estado]} />
                </div>}
                <Card>
                    <CardHeader><h2 className="font-bold">Filtros del historial</h2></CardHeader>
                    <CardContent>
                        <form key={parametros} className="grid gap-3 md:grid-cols-3 xl:grid-cols-4" onSubmit={evento => {
                            evento.preventDefault();
                            formulario.transform(valores => Object.fromEntries(Object.entries(valores).filter(([, valor]) => valor !== '')));
                            formulario.get(base, { preserveState: false });
                        }}>
                            {campos.map(([campo, etiqueta]) => <Field key={campo} etiqueta={etiqueta}
                                ayuda={campo === 'usuario_id' || campo === 'departamento_id' ? 'Selecciona una sugerencia o escribe el identificador.' : undefined}
                                error={formulario.errors[campo]}>
                                {atributos => <Input {...atributos}
                                    type={campo === 'desde' || campo === 'hasta' ? 'date' : 'text'}
                                    inputMode={campo === 'usuario_id' || campo === 'departamento_id' ? 'numeric' : undefined}
                                    list={campo === 'usuario_id' ? 'auditoria-usuarios' : campo === 'departamento_id' ? 'auditoria-departamentos' : undefined}
                                    value={formulario.data[campo]} onChange={evento => formulario.setData(campo, evento.target.value)} />}
                            </Field>)}
                            <datalist id="auditoria-usuarios">{usuarios.map(item => <option key={item.id} value={item.id} label={item.name} />)}</datalist>
                            <datalist id="auditoria-departamentos">{departamentos.map(item => <option key={item.id} value={item.id} label={item.nombre} />)}</datalist>
                            <Field etiqueta="Acción" error={formulario.errors.accion}>
                                {atributos => <Select {...atributos} value={formulario.data.accion} onChange={evento => formulario.setData('accion', evento.target.value)}>
                                    <option value="">Todas las acciones</option>
                                    {acciones.map(accion => <option key={accion} value={accion}>{accionesNombres[accion]}</option>)}
                                </Select>}
                            </Field>
                            <div className="flex flex-wrap items-end gap-2">
                                <Button type="submit"><Filter aria-hidden="true" /> Aplicar filtros</Button>
                                {parametros && <Button variante="discreto" onClick={() => router.get(base)}>Limpiar</Button>}
                            </div>
                        </form>
                    </CardContent>
                    <Tabla titulo="Eventos de auditoría" columnas={columnas} filas={eventos.data} clave={evento => String(evento.secuencia)} />
                    <CardContent>
                        <nav aria-label="Paginación de auditoría" className="flex flex-wrap gap-4 text-sm font-semibold text-primary">
                            {eventos.prev_page_url && <Link href={eventos.prev_page_url} className="inline-flex min-h-10 items-center hover:underline">Eventos más recientes</Link>}
                            {eventos.next_page_url && <Link href={eventos.next_page_url} className="inline-flex min-h-10 items-center hover:underline">Eventos anteriores</Link>}
                        </nav>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader><h2 className="font-bold">Política de retención</h2></CardHeader>
                    <CardContent>
                        <p className="mb-3 text-sm text-muted-foreground">El nuevo plazo se aplica a futuros eventos. Los registros existentes conservan su vencimiento.</p>
                        <form className="flex flex-wrap items-end gap-3" onSubmit={evento => {
                            evento.preventDefault();
                            plazo.patch(`${base}/retencion`, { preserveScroll: true });
                        }}>
                            <Field etiqueta="Días de retención" error={plazo.errors.dias}>
                                {atributos => <Input {...atributos} type="number" required min={30} max={3650} value={plazo.data.dias} onChange={evento => plazo.setData('dias', Number(evento.target.value))} />}
                            </Field>
                            <Button type="submit" disabled={plazo.processing}>Guardar política</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </Entorno>
    </>;
}
