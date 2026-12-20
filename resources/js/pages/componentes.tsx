import { Head } from '@inertiajs/react';
import { Bell, ChevronRight, FileText, ListFilter, Plus, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import { Entorno } from '@/components/empresa/entorno';
import { Estado, Etiqueta } from '@/components/empresa/estado';
import { useNotificar } from '@/components/empresa/notificaciones';
import { Filtros, Paginacion, Tabla, type Columna } from '@/components/empresa/tabla';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Confirmacion, Ventana } from '@/components/ui/dialog';
import { Select } from '@/components/ui/field';
import { FormularioRegistro, type DatosFormulario } from '@/demos/formulario-registro';
import { estados, registrosIniciales, type EstadoRegistro, type Registro } from '@/demos/registros';

const porPagina = 4;
const fechaLocal = new Intl.DateTimeFormat('es-CO', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const secciones = [
    { id: 'tablas', etiqueta: 'Tablas y filtros' },
    { id: 'formularios', etiqueta: 'Formularios' },
    { id: 'estados', etiqueta: 'Estados y avisos' },
];

function DetalleRegistro({ registro }: { registro: Registro }) {
    return <Ventana posicion="derecha" titulo={registro.nombre} descripcion={`Registro de demostración · ${registro.id}`}
        disparador={<Button variante="discreto" icono aria-label={`Ver detalle de ${registro.nombre}`}><ChevronRight aria-hidden="true" /></Button>}
    >
        <dl className="grid gap-4 text-sm">
            <div><dt className="font-semibold">Categoría</dt><dd className="mt-1 text-muted-foreground">{registro.categoria}</dd></div>
            <div><dt className="font-semibold">Estado</dt><dd className="mt-1"><Etiqueta tipo={estados[registro.estado].tipo}>{estados[registro.estado].etiqueta}</Etiqueta></dd></div>
            <div><dt className="font-semibold">Última actualización</dt><dd className="mt-1 text-muted-foreground">{fechaLocal.format(new Date(registro.fecha))}</dd></div>
            {registro.notas && <div><dt className="font-semibold">Notas</dt><dd className="mt-1 wrap-anywhere text-muted-foreground">{registro.notas}</dd></div>}
        </dl>
    </Ventana>;
}

const columnas: Columna<Registro>[] = [
    {
        id: 'nombre', titulo: 'Registro', cabeceraFila: true, clase: 'min-w-56',
        celda: registro => <div className="flex items-center gap-3">
            <span className="grid size-9 shrink-0 place-items-center rounded-control bg-accent text-accent-foreground"><FileText className="size-4" aria-hidden="true" /></span>
            <span className="min-w-0 wrap-anywhere font-semibold">{registro.nombre}
                <span className="mt-0.5 block text-xs font-normal text-muted-foreground">{registro.id}</span>
            </span>
        </div>,
    },
    { id: 'categoria', titulo: 'Categoría', celda: registro => registro.categoria },
    { id: 'estado', titulo: 'Estado', clase: 'whitespace-nowrap', celda: registro => <Etiqueta tipo={estados[registro.estado].tipo}>{estados[registro.estado].etiqueta}</Etiqueta> },
    { id: 'fecha', titulo: 'Actualización', clase: 'whitespace-nowrap', celda: registro => <time dateTime={registro.fecha}>{fechaLocal.format(new Date(registro.fecha))}</time> },
    { id: 'acciones', titulo: 'Detalle', clase: 'w-16 text-center', celda: registro => <DetalleRegistro registro={registro} /> },
];

export default function Componentes() {
    const [registros, cambiarRegistros] = useState(registrosIniciales);
    const [busqueda, cambiarBusqueda] = useState('');
    const [estado, cambiarEstado] = useState<EstadoRegistro | ''>('');
    const [pagina, cambiarPagina] = useState(1);
    const [modal, cambiarModal] = useState(false);
    const secuencia = useRef(1048);
    const notificar = useNotificar();

    const termino = busqueda.trim().toLocaleLowerCase('es');
    const filtrados = registros.filter(registro =>
        (!estado || registro.estado === estado)
        && `${registro.nombre} ${registro.id} ${registro.categoria}`.toLocaleLowerCase('es').includes(termino));
    const paginaActual = Math.min(pagina, Math.max(1, Math.ceil(filtrados.length / porPagina)));
    const visibles = filtrados.slice((paginaActual - 1) * porPagina, paginaActual * porPagina);

    function limpiar() {
        cambiarBusqueda('');
        cambiarEstado('');
        cambiarPagina(1);
    }

    function agregar(datos: DatosFormulario) {
        const id = `NX-${++secuencia.current}`;
        cambiarRegistros(actuales => [{ ...datos, id, fecha: new Date().toISOString().slice(0, 10) }, ...actuales]);
        limpiar();
        cambiarModal(false);
        notificar({ tipo: 'exito', titulo: 'Registro guardado', detalle: datos.nombre });
    }

    function eliminar() {
        if (registros.length === 0) return;
        cambiarRegistros(actuales => actuales.slice(1));
        cambiarPagina(1);
        notificar({ tipo: 'exito', titulo: 'Registro de ejemplo eliminado', detalle: registros[0].nombre });
    }

    return <>
        <Head title="Sistema de diseño" />
        <Entorno ruta={[{ etiqueta: 'Inicio', href: '/' }, { etiqueta: 'Sistema de diseño' }]}>
            <div className="mb-6">
                <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Sistema de diseño</h1>
                <p className="mt-2 max-w-2xl text-sm/6 text-muted-foreground sm:text-base">Explora los componentes de Nexora ERP con datos de ejemplo que se restablecen al recargar.</p>
            </div>
            <nav aria-label="Secciones de la demostración" className="mb-6 flex flex-wrap gap-x-5 gap-y-1 border-b sm:gap-x-7">
                {secciones.map(({ id, etiqueta }) => <a key={id} href={`#${id}`} className="inline-flex min-h-10 items-center border-b-2 border-transparent text-sm font-semibold text-muted-foreground hover:border-primary hover:text-primary">{etiqueta}</a>)}
            </nav>
            <section id="tablas" aria-labelledby="titulo-tablas">
                <Card>
                    <CardHeader className="flex-row flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 id="titulo-tablas" className="text-lg font-semibold tracking-tight">Registros de ejemplo</h2>
                            <p className="mt-1 text-sm text-muted-foreground">Busca un registro, filtra por estado o consulta su detalle.</p>
                        </div>
                        <Ventana titulo="Nuevo registro" descripcion="Agrega un registro temporal a la tabla." abierto={modal} alCambiar={cambiarModal}
                            disparador={<Button><Plus aria-hidden="true" /> Nuevo registro</Button>}
                        >
                            <FormularioRegistro alGuardar={agregar} alCancelar={() => cambiarModal(false)} />
                        </Ventana>
                    </CardHeader>
                    <CardContent className="py-3.5">
                        <Filtros etiqueta="Buscar registros" busqueda={busqueda} limpiar={busqueda || estado ? limpiar : undefined}
                            alBuscar={valor => { cambiarBusqueda(valor); cambiarPagina(1); }}>
                            <div className="relative min-w-0">
                                <ListFilter className="pointer-events-none absolute top-3 left-3 size-4 text-muted-foreground" aria-hidden="true" />
                                <Select aria-label="Filtrar por estado" className="pl-9" value={estado}
                                    onChange={evento => { cambiarEstado(evento.target.value as EstadoRegistro | ''); cambiarPagina(1); }}>
                                    <option value="">Todos los estados</option>
                                    {Object.entries(estados).map(([id, { etiqueta }]) => <option key={id} value={id}>{etiqueta}</option>)}
                                </Select>
                            </div>
                        </Filtros>
                        <p className="mt-3 text-xs text-muted-foreground sm:hidden">Desplaza la tabla para ver más columnas.</p>
                    </CardContent>
                    <Tabla titulo="Registros de ejemplo" columnas={columnas} filas={visibles} clave={registro => registro.id} />
                    <CardContent className="border-t py-3.5">
                        <Paginacion pagina={paginaActual} porPagina={porPagina} total={filtrados.length} alCambiar={cambiarPagina} />
                    </CardContent>
                </Card>
            </section>

            <div className="mt-5 grid gap-5 xl:grid-cols-2">
                <section id="formularios" aria-labelledby="titulo-formularios">
                    <Card className="h-full">
                        <CardHeader><h2 id="titulo-formularios" className="text-lg font-semibold">Formulario de registro</h2></CardHeader>
                        <CardContent><FormularioRegistro alGuardar={agregar} /></CardContent>
                    </Card>
                </section>
                <section id="estados" aria-labelledby="titulo-estados">
                    <Card className="h-full">
                        <CardHeader><h2 id="titulo-estados" className="text-lg font-semibold">Estados y avisos</h2></CardHeader>
                        <CardContent className="grid gap-3">
                            <Estado tipo="carga" titulo="Cargando resultados" detalle="Consulta en curso." />
                            <Estado tipo="error" titulo="No se pudo completar la consulta" detalle="Revisa la conexión e inténtalo de nuevo." />
                            <Estado tipo="vacio" titulo="No hay registros" detalle="Los resultados aparecerán cuando agregues un registro." />
                            <Estado tipo="exito" titulo="Cambios guardados" detalle="La información está actualizada." />
                            <div className="flex flex-wrap gap-2 pt-1">
                                <Button variante="secundario" onClick={() => notificar({ tipo: 'info', titulo: 'Notificación de ejemplo', detalle: 'Puedes descartarla con el botón Cerrar.' })}>
                                    <Bell aria-hidden="true" /> Probar notificación
                                </Button>
                                <Confirmacion titulo="¿Eliminar el primer registro?" accion="Eliminar registro" alConfirmar={eliminar}
                                    descripcion={registros.length ? `Se retirará «${registros[0].nombre}» de la tabla de ejemplo.` : 'La tabla está vacía.'}
                                    disparador={<Button variante="secundario" className="text-destructive" disabled={!registros.length}><Trash2 aria-hidden="true" /> Probar eliminación</Button>}
                                />
                            </div>
                        </CardContent>
                    </Card>
                </section>
            </div>
        </Entorno>
    </>;
}
