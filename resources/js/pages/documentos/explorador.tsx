import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Download, Eye, FileText, Folder, FolderPlus, Gauge, Search, Star, Upload } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Entorno } from '@/components/empresa/entorno';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Confirmacion, Ventana } from '@/components/ui/dialog';
import { Field, Input, Select, Textarea } from '@/components/ui/field';
import { Historial } from './historial';

const vistas = { explorar: 'Explorar', favoritos: 'Favoritos', recientes: 'Recientes', compartidos: 'Compartidos', papelera: 'Papelera', buscar: 'Búsqueda' };
const niveles = { lectura: 'Lectura', edicion: 'Edición', ninguno: 'Sin acceso' };
type Vista = keyof typeof vistas;
type Carpeta = { id: string; nombre: string };
type Nodo = Carpeta & {
    version: number; estadoDocumental: string | null;
    carpeta: boolean; descripcion: string | null; etiquetas: string[]; editables: boolean; favorito: boolean;
    bytes: number | null; estado: 'limpio' | 'cuarentena' | 'rechazado' | null; previa: boolean; previaImagen: boolean;
};
type Permiso = { user_id: number; nivel: keyof typeof niveles };
type Integrante = { id: number; name: string };
type Props = {
    avisos: (Carpeta & { mensaje: string; editable: boolean })[];
    empresa: { id: number; nombre: string }; vista: Vista; consulta: string; pagina: number; siguiente: boolean;
    carpeta: string | null; ruta: Carpeta[]; filas: Nodo[]; puedeCrear: boolean; administrador: boolean;
    permisos: Record<string, Permiso[]>; integrantes: Integrante[]; cuota: number; ocupado: number; maximoKb: number; maximoLote: number; archivosPorLote: number;
};
const mib = 1024 * 1024;
const enlace = 'inline-flex min-h-10 items-center gap-2 rounded-control px-2 text-sm font-semibold hover:underline';
const tamano = (bytes: number) => bytes < 1024 ? bytes + ' B' : bytes < mib
    ? new Intl.NumberFormat('es', { maximumFractionDigits: 1 }).format(bytes / 1024) + ' KiB'
    : new Intl.NumberFormat('es', { maximumFractionDigits: 1 }).format(bytes / mib) + ' MiB';

function NuevaCarpeta({ base, padre }: { base: string; padre: string | null }) {
    const [abierto, abrir] = useState(false);
    const formulario = useForm({ nombre: '', padre });
    return <Ventana titulo="Nueva carpeta" descripcion="Crea una carpeta en la ubicación actual." abierto={abierto} alCambiar={abrir}
        disparador={<Button variante="secundario"><FolderPlus aria-hidden="true" />Nueva carpeta</Button>}>
        <form className="grid gap-4" onSubmit={e => {
            e.preventDefault();
            formulario.transform(datos => ({ ...datos, padre }));
            formulario.post(base + '/carpetas', { preserveScroll: true, onSuccess: () => { formulario.reset(); abrir(false); } });
        }}>
            <Field etiqueta="Nombre" error={formulario.errors.nombre}>{atributos => <Input {...atributos} required maxLength={180} value={formulario.data.nombre} onChange={e => formulario.setData('nombre', e.target.value)} />}</Field>
            <Button type="submit" disabled={formulario.processing}>Crear carpeta</Button>
        </form>
    </Ventana>;
}

type Carga = { archivo: File; ruta: string };
async function recorrer(entrada: FileSystemEntry, ruta: string, archivos: Carga[], carpetas: string[]) {
    const nombre = ruta + entrada.name;
    if (entrada.isFile) {
        const archivo = await new Promise<File>((resolver, rechazar) => (entrada as FileSystemFileEntry).file(resolver, rechazar));
        archivos.push({ archivo, ruta: nombre });
    }
    if (entrada.isDirectory) {
        carpetas.push(nombre);
        const lector = (entrada as FileSystemDirectoryEntry).createReader();
        for (;;) {
            const entradas = await new Promise<FileSystemEntry[]>((resolver, rechazar) => lector.readEntries(resolver, rechazar));
            if (!entradas.length) break;
            for (const hija of entradas) await recorrer(hija, nombre + '/', archivos, carpetas);
        }
    }
}

function Cargas({ base, padre, maximoKb, maximoLote, archivosPorLote }: { base: string; padre: string | null; maximoKb: number; maximoLote: number; archivosPorLote: number }) {
    const archivos = useRef<HTMLInputElement>(null);
    const carpetas = useRef<HTMLInputElement>(null);
    const [ocupado, ocupar] = useState(false);
    const [estado, indicar] = useState('');
    const [error, fallar] = useState('');
    async function preparar(leer: () => Promise<{ cargas: Carga[]; directorios: string[] }>) {
        if (ocupado) return;
        ocupar(true);
        fallar('');
        indicar('Preparando archivos…');
        try {
            const { cargas, directorios } = await leer();
            if (!cargas.length && !directorios.length) throw new Error('Selecciona archivos o carpetas para importar.');
            if (cargas.some(({ archivo }) => archivo.size > maximoKb * 1024)) throw new Error('Hay archivos que superan el tamaño permitido.');
            const lotes: FormData[] = [];
            for (let inicio = 0; inicio < directorios.length; inicio += 300) {
                const datos = new FormData();
                directorios.slice(inicio, inicio + 300).forEach(ruta => datos.append('directorios[]', ruta));
                lotes.push(datos);
            }
            let lote: Carga[] = [];
            let bytes = 0;
            const guardarLote = () => {
                if (!lote.length) return;
                const datos = new FormData();
                lote.forEach(({ archivo, ruta }, indice) => {
                    datos.append('archivos[]', archivo);
                    datos.append('rutas[' + indice + ']', ruta);
                });
                datos.append('cantidad', String(lote.length));
                lotes.push(datos);
                lote = [];
                bytes = 0;
            };
            for (const carga of cargas) {
                if (lote.length === archivosPorLote || bytes + carga.archivo.size > maximoLote) guardarLote();
                lote.push(carga);
                bytes += carga.archivo.size;
            }
            guardarLote();
            for (const [indice, datos] of lotes.entries()) {
                if (padre) datos.append('padre', padre);
                indicar('Guardando lote ' + (indice + 1) + ' de ' + lotes.length + '…');
                await new Promise<void>((resolver, rechazar) => router.post(base + '/cargas', datos, {
                    preserveScroll: true,
                    onSuccess: () => resolver(),
                    onError: errores => rechazar(new Error(Object.values(errores).join(' '))),
                    onCancel: () => rechazar(new Error('Se canceló la carga.')),
                }));
            }
            indicar('Importación completada.');
        } catch (problema) {
            indicar('');
            fallar((problema instanceof Error ? problema.message : 'No se pudo leer la selección.') + ' Los lotes anteriores que se hayan completado se conservaron.');
        } finally {
            ocupar(false);
        }
    }
    const seleccionar = (lista: FileList | null) => {
        const cargas = Array.from(lista ?? [], archivo => ({ archivo, ruta: archivo.webkitRelativePath || archivo.name }));
        void preparar(async () => ({ cargas, directorios: [] }));
    };
    return <section aria-label="Carga de documentos" className="grid gap-3 rounded-panel border border-dashed bg-card p-4"
        aria-busy={ocupado} onDragOver={e => e.preventDefault()} onDrop={e => {
            e.preventDefault();
            const entradas = Array.from(e.dataTransfer.items ?? [], item => item.webkitGetAsEntry?.()).filter((entrada): entrada is FileSystemEntry => !!entrada);
            const sueltos = Array.from(e.dataTransfer.files);
            void preparar(async () => {
                const cargas: Carga[] = [];
                const directorios: string[] = [];
                if (entradas.length) for (const entrada of entradas) await recorrer(entrada, '', cargas, directorios);
                else for (const archivo of sueltos) cargas.push({ archivo, ruta: archivo.name });
                return { cargas, directorios };
            });
        }}>
        <p className="text-sm text-muted-foreground">Arrastra archivos o carpetas aquí. Tamaño máximo por archivo: {tamano(maximoKb * 1024)}.</p>
        <div className="flex flex-wrap gap-2">
            <Button disabled={ocupado} onClick={() => archivos.current?.click()}><Upload aria-hidden="true" />Cargar archivos</Button>
            <Button disabled={ocupado} variante="secundario" onClick={() => carpetas.current?.click()}>Importar carpeta</Button>
        </div>
        <input hidden type="file" aria-label="Seleccionar archivos" ref={archivos} multiple onChange={e => { seleccionar(e.currentTarget.files); e.currentTarget.value = ''; }} />
        <input hidden type="file" aria-label="Seleccionar carpeta" ref={carpetas} multiple {...{ webkitdirectory: '' }}
            onChange={e => { seleccionar(e.currentTarget.files); e.currentTarget.value = ''; }} />
        {estado && <p role="status" className="text-sm">{estado}</p>}
        {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
    </section>;
}

function Metadatos({ url, nodo, terminar }: { url: string; nodo: Nodo; terminar: () => void }) {
    const formulario = useForm({ version: nodo.version, nombre: nodo.nombre, descripcion: nodo.descripcion ?? '', etiquetas: nodo.etiquetas.join(', ') });
    return <form className="grid gap-4" onSubmit={e => {
        e.preventDefault();
        formulario.transform(datos => ({ ...datos, etiquetas: datos.etiquetas.split(',').map(x => x.trim()).filter(Boolean) }));
        formulario.patch(url, { preserveScroll: true, onSuccess: terminar });
    }}>
        <Field etiqueta="Nombre" error={formulario.errors.nombre}>{a => <Input {...a} required maxLength={180} value={formulario.data.nombre} onChange={e => formulario.setData('nombre', e.target.value)} />}</Field>
        <Field etiqueta="Descripción" error={formulario.errors.descripcion}>{a => <Textarea {...a} maxLength={1000} value={formulario.data.descripcion} onChange={e => formulario.setData('descripcion', e.target.value)} />}</Field>
        <Field etiqueta="Etiquetas" ayuda="Separa hasta 12 etiquetas con comas." error={Object.entries(formulario.errors).find(([clave]) => clave.startsWith('etiquetas'))?.[1]}>{a =>
            <Input {...a} value={formulario.data.etiquetas} onChange={e => formulario.setData('etiquetas', e.target.value)} />}</Field>
        {formulario.errors.version && <p role="alert" className="text-destructive">{formulario.errors.version}</p>}
        <Button type="submit" disabled={formulario.processing}>Guardar cambios</Button>
    </form>;
}

function Traslado({ base, url, nodo, copiar, terminar }: { base: string; url: string; nodo: Nodo; copiar: boolean; terminar: () => void }) {
    const [ubicacion, ubicar] = useState<Carpeta | null>(null);
    const [lista, listar] = useState<Carpeta[]>([]);
    const [ruta, apilar] = useState<Carpeta[]>([]);
    const [carga, cargar] = useState(true);
    const [error, fallar] = useState(false);
    const punto = nodo.carpeta ? -1 : nodo.nombre.lastIndexOf('.');
    const nombre = copiar ? (punto <= 0 ? nodo.nombre + ' copia' : nodo.nombre.slice(0, punto) + ' copia' + nodo.nombre.slice(punto)) : nodo.nombre;
    const formulario = useForm({ version: nodo.version, nombre, copiar, destino: null as string | null });
    useEffect(() => {
        const solicitud = new AbortController();
        fetch(base + '/destinos' + (ubicacion ? '?padre=' + ubicacion.id : ''), { signal: solicitud.signal, headers: { Accept: 'application/json' } })
            .then(respuesta => { if (!respuesta.ok) throw new Error(); return respuesta.json(); })
            .then((datos: { carpetas: Carpeta[] }) => { listar(datos.carpetas); cargar(false); })
            .catch(() => { if (!solicitud.signal.aborted) { fallar(true); cargar(false); } });
        return () => solicitud.abort();
    }, [base, ubicacion]);
    const navegar = (destino: Carpeta | null, nuevaRuta: Carpeta[]) => { cargar(true); fallar(false); ubicar(destino); apilar(nuevaRuta); };
    return <form className="grid gap-4" onSubmit={e => {
        e.preventDefault();
        formulario.transform(datos => ({ ...datos, destino: ubicacion?.id ?? null }));
        formulario.post(url + '/traslado', { preserveScroll: true, onSuccess: terminar });
    }}>
        <Field etiqueta="Nombre en el destino" error={formulario.errors.nombre}>{a => <Input {...a} required maxLength={180} value={formulario.data.nombre} onChange={e => formulario.setData('nombre', e.target.value)} />}</Field>
        <p className="wrap-anywhere text-sm font-semibold">Destino: {ruta.length ? ruta.map(x => x.nombre).join(' / ') : 'Raíz'}</p>
        {ubicacion && <Button variante="secundario" onClick={() => navegar(ruta.at(-2) ?? null, ruta.slice(0, -1))}>Subir un nivel</Button>}
        {carga && <p role="status">Cargando carpetas…</p>}
        {error && <p role="alert">No se pudieron consultar las carpetas.</p>}
        {!carga && !error && <ul className="max-h-40 overflow-auto">{lista.filter(x => x.id !== nodo.id).map(x => <li key={x.id}>
            <Button variante="discreto" className="max-w-full whitespace-normal" onClick={() => navegar(x, [...ruta, x])}><Folder aria-hidden="true" />{x.nombre}</Button>
        </li>)}</ul>}
        {formulario.errors.destino && <p role="alert" className="text-destructive">{formulario.errors.destino}</p>}
        {formulario.errors.version && <p role="alert" className="text-destructive">{formulario.errors.version}</p>}
        <Button type="submit" disabled={carga || error || formulario.processing}>{copiar ? 'Copiar aquí' : 'Mover aquí'}</Button>
    </form>;
}

function Compartir({ url, permisos, integrantes }: { url: string; permisos: Permiso[]; integrantes: Integrante[] }) {
    const formulario = useForm({ user_id: '', nivel: '' });
    return <form className="grid gap-4" onSubmit={e => {
        e.preventDefault();
        formulario.patch(url + '/permiso', { preserveScroll: true });
    }}>
        <Field etiqueta="Integrante" error={formulario.errors.user_id}>{a => <Select {...a} required value={formulario.data.user_id} onChange={e =>
            formulario.setData({ user_id: e.target.value, nivel: permisos.find(p => p.user_id === Number(e.target.value))?.nivel ?? '' })}>
            <option value="">Seleccionar integrante</option>
            {integrantes.map(p => <option key={p.id} value={p.id}>{p.name}{permisos.some(permiso => permiso.user_id === p.id) ? ' · permiso explícito' : ''}</option>)}
        </Select>}</Field>
        <Field etiqueta="Permiso" error={formulario.errors.nivel} ayuda="Un permiso explícito sustituye al de la carpeta superior para este integrante.">{a => <Select {...a} value={formulario.data.nivel} onChange={e => formulario.setData('nivel', e.target.value)}>
            <option value="">Heredar</option>
            {Object.entries(niveles).map(([clave, valor]) => <option key={clave} value={clave}>{valor}</option>)}
        </Select>}</Field>
        <Button type="submit" disabled={!formulario.data.user_id || formulario.processing}>Guardar permiso</Button>
        {permisos.length > 0 && <ul className="list-disc space-y-1 pl-5 text-sm">{permisos.map(permiso => <li key={permiso.user_id}>
            {integrantes.find(x => x.id === permiso.user_id)?.name ?? 'Membresía no disponible'} · {niveles[permiso.nivel]}
        </li>)}</ul>}
    </form>;
}

function Acciones({ base, nodo, administrador, permisos, integrantes, papelera }: {
    base: string; nodo: Nodo; administrador: boolean; permisos: Permiso[]; integrantes: Integrante[]; papelera: boolean;
}) {
    const [abierto, abrir] = useState(false);
    const [modo, cambiar] = useState<'metadatos' | 'permisos' | 'mover' | 'copiar' | null>(null);
    const url = base + '/' + nodo.id;
    const terminar = () => { abrir(false); cambiar(null); };
    const botones = [
        { modo: 'metadatos', nombre: 'Editar nombre y metadatos', visible: nodo.editables },
        { modo: 'permisos', nombre: 'Compartir y administrar permisos', visible: administrador },
        { modo: 'mover', nombre: 'Mover', visible: administrador },
        { modo: 'copiar', nombre: 'Copiar', visible: administrador },
    ] as const;
    return <div className="flex flex-wrap items-center gap-1">
        {!papelera && <Button variante="discreto" icono aria-label={nodo.favorito ? 'Quitar de favoritos' : 'Marcar como favorito'} aria-pressed={nodo.favorito}
            onClick={() => router.patch(url + '/favorito', { favorito: !nodo.favorito }, { preserveScroll: true })}><Star fill={nodo.favorito ? 'currentColor' : 'none'} aria-hidden="true" /></Button>}
        {!papelera && nodo.previa && <Ventana titulo={nodo.nombre} descripcion="Vista previa del archivo." disparador={<Button variante="discreto" icono aria-label="Vista previa"><Eye aria-hidden="true" /></Button>}>
            {nodo.previaImagen ? <img className="mx-auto max-h-[60dvh] object-contain" src={url + '/previa'} alt={nodo.nombre} />
                : <iframe className="h-64 w-full rounded-control border bg-white" sandbox="" src={url + '/previa'} title={'Contenido de ' + nodo.nombre} />}
        </Ventana>}
        {!papelera && nodo.estado === 'limpio' && <a href={url + '/descargar'} className={enlace} aria-label="Descargar"><Download className="size-4" aria-hidden="true" /></a>}
        {papelera ? <>
            <Button variante="secundario" onClick={() => router.post(url + '/restaurar', {}, { preserveScroll: true })}>Restaurar</Button>
            {administrador && <Confirmacion titulo="Eliminar definitivamente" descripcion={'Se eliminará «' + nodo.nombre + '» y su contenido sin posibilidad de restauración.'}
                accion="Eliminar definitivamente" disparador={<Button variante="discreto">Eliminar definitivamente</Button>}
                alConfirmar={() => router.delete(url + '/purga', { preserveScroll: true })} />}
        </> : <>
            {!nodo.carpeta && <Historial url={url} nombre={nodo.nombre} editable={nodo.editables} />}
            {nodo.editables && <Ventana titulo={nodo.nombre} descripcion="Gestiona el documento y su ubicación." posicion="derecha" abierto={abierto}
                alCambiar={nuevo => { abrir(nuevo); if (!nuevo) cambiar(null); }} disparador={<Button variante="discreto">Gestionar</Button>}>
                <div className="grid gap-3">
                    {modo && <Button variante="discreto" className="justify-self-start" onClick={() => cambiar(null)}>Volver a acciones</Button>}
                    {!modo && botones.filter(x => x.visible).map(x => <Button key={x.modo} variante="secundario" onClick={() => cambiar(x.modo)}>{x.nombre}</Button>)}
                    {modo === 'metadatos' && <Metadatos url={url} nodo={nodo} terminar={terminar} />}
                    {modo === 'permisos' && <Compartir url={url} permisos={permisos} integrantes={integrantes} />}
                    {(modo === 'mover' || modo === 'copiar') && <Traslado key={modo} base={base} url={url} nodo={nodo} copiar={modo === 'copiar'} terminar={terminar} />}
                </div>
            </Ventana>}
            {nodo.editables && (administrador || !nodo.carpeta) && <Confirmacion titulo="Enviar a la papelera" descripcion={'Podrás restaurar «' + nodo.nombre + '» si la ubicación original está disponible.'}
                accion="Enviar a la papelera" disparador={<Button variante="discreto">Papelera</Button>}
                alConfirmar={() => router.delete(url, { preserveScroll: true })} />}
        </>}
    </div>;
}

function Cuota({ base, cuota, ocupado, administrador }: { base: string; cuota: number; ocupado: number; administrador: boolean }) {
    const [abierto, abrir] = useState(false);
    const formulario = useForm({ mib: Math.ceil(cuota / mib) });
    return <Card><CardContent className="flex flex-wrap items-center justify-between gap-4 p-4">
        <div className="grid gap-1">
            <p className="text-sm font-semibold">Almacenamiento utilizado</p>
            <p className="text-sm text-muted-foreground">{tamano(ocupado)} de {tamano(cuota)}</p>
            <progress className="h-2 w-44 max-w-full accent-primary" aria-label="Uso del almacenamiento" value={Math.min(cuota, ocupado)} max={cuota} />
        </div>
        {administrador && <Ventana abierto={abierto} alCambiar={abrir} titulo="Cuota de almacenamiento" descripcion="La cuota incluye el contenido de la papelera."
            disparador={<Button variante="secundario">Configurar cuota</Button>}>
            <form className="grid gap-4" onSubmit={e => {
                e.preventDefault();
                formulario.patch(base + '/cuota', { preserveScroll: true, onSuccess: () => abrir(false) });
            }}>
                <Field etiqueta="Límite en MiB" error={formulario.errors.mib}>{a => <Input {...a} required type="number" min={1} max={10485760} value={formulario.data.mib}
                    onChange={e => formulario.setData('mib', e.target.valueAsNumber)} />}</Field>
                <Button type="submit" disabled={formulario.processing}>Guardar cuota</Button>
            </form>
        </Ventana>}
    </CardContent></Card>;
}

export default function Explorador({ empresa, vista, consulta, pagina, siguiente, carpeta, ruta, filas, avisos = [], puedeCrear, administrador, permisos, integrantes, cuota, ocupado, maximoKb, maximoLote, archivosPorLote }: Props) {
    const base = '/empresas/' + empresa.id + '/documentos';
    const [buscar, cambiarBusqueda] = useState(consulta);
    const { errors, estadoCuenta } = usePage<{ errors: Record<string, string>; estadoCuenta?: string }>().props;
    const carpetaUrl = (id: string) => base + '?carpeta=' + id;
    const navegar = (valor: Vista, numero = 1, termino = consulta) => {
        const parametros = new URLSearchParams({ vista: valor });
        if (valor === 'explorar' && carpeta) parametros.set('carpeta', carpeta);
        if (valor === 'buscar' && termino) parametros.set('q', termino);
        if (numero > 1) parametros.set('pagina', String(numero));
        return base + '?' + parametros;
    };
    const buscarDocumentos = (e: FormEvent) => { e.preventDefault(); router.get(navegar('buscar', 1, buscar)); };
    return <>
        <Head title="Documentos"><meta head-key="robots" name="robots" content="noindex, nofollow" /></Head>
        <Entorno destinos={[{ href: '/dashboard', etiqueta: 'Dashboard', icono: Gauge }, { href: base, etiqueta: 'Documentos', icono: Folder }]}
            ruta={[{ etiqueta: 'Dashboard', href: '/dashboard' }, { etiqueta: 'Documentos', href: ruta.length ? base : undefined },
                ...ruta.map((x, i) => ({ etiqueta: x.nombre, href: i < ruta.length - 1 ? carpetaUrl(x.id) : undefined }))]}>
            <div className="grid min-w-0 gap-5">
                <header className="flex flex-wrap items-start justify-between gap-3">
                    <div><h1 className="text-3xl font-bold tracking-tight">Documentos</h1><p className="mt-1 text-muted-foreground">{empresa.nombre}</p></div>
                    {puedeCrear && <NuevaCarpeta base={base} padre={carpeta} />}
                </header>
                <nav aria-label="Vistas del repositorio" className="flex flex-wrap gap-1 border-b">
                    {(Object.keys(vistas) as Vista[]).filter(x => x !== 'buscar' || vista === 'buscar').map(x => <Link key={x} href={x === 'explorar' ? base : navegar(x)}
                        aria-current={x === vista ? 'page' : undefined} className={enlace + (x === vista ? ' border-b-2 border-primary text-primary' : '')}>{vistas[x]}</Link>)}
                </nav>
                {vista !== 'papelera' && avisos.length > 0 && <section aria-label="Avisos documentales" className="rounded-panel border bg-card px-4">
                    <h2 className="pt-3 font-semibold">Avisos documentales</h2>
                    <ul className="divide-y">{avisos.map(aviso => <li key={aviso.id + aviso.mensaje} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                        <p className="min-w-0 flex-auto wrap-anywhere"><strong>{aviso.nombre}</strong> · {aviso.mensaje}</p>
                        <Historial url={base + '/' + aviso.id} nombre={aviso.nombre} editable={aviso.editable} />
                    </li>)}</ul>
                </section>}
                <form className="flex flex-wrap items-end gap-2" onSubmit={buscarDocumentos}>
                    <div className="min-w-0 flex-1"><Field etiqueta="Buscar por nombre, descripción o etiqueta">{a => <Input {...a} type="search" required maxLength={100} value={buscar} onChange={e => cambiarBusqueda(e.target.value)} />}</Field></div>
                    <Button type="submit" variante="secundario"><Search aria-hidden="true" />Buscar</Button>
                </form>
                {puedeCrear && <Cargas key={carpeta ?? 'raiz'} base={base} padre={carpeta} maximoKb={maximoKb} maximoLote={maximoLote} archivosPorLote={archivosPorLote} />}
                {estadoCuenta && <p role="status" className="text-sm font-semibold">{estadoCuenta}</p>}
                {Object.keys(errors).length > 0 && <p role="alert" className="text-sm text-destructive">{Object.values(errors).join(' ')}</p>}
                <section className="min-w-0 rounded-panel border bg-card" aria-label={vistas[vista]}>
                    <h2 className="border-b px-4 py-3 text-base font-semibold">{vista === 'buscar' && consulta ? 'Resultados para «' + consulta + '»' : ruta.at(-1)?.nombre ?? vistas[vista]}</h2>
                    {!filas.length && <p className="p-4 text-sm text-muted-foreground">{vista === 'explorar' && !administrador && !carpeta
                        ? 'Los accesos que te asignen aparecerán en Compartidos.' : 'No hay elementos en esta vista.'}</p>}
                    <ul className="divide-y">{filas.map(nodo => {
                        const Icono = nodo.carpeta ? Folder : FileText;
                        return <li className="grid min-w-0 gap-3 p-4 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center" key={nodo.id}>
                            <div className="flex min-w-0 gap-3">
                                <Icono className="mt-1 size-5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <div className="min-w-0 wrap-anywhere">
                                    {nodo.carpeta && vista !== 'papelera' ? <Link href={carpetaUrl(nodo.id)} className="font-semibold hover:underline">{nodo.nombre}</Link>
                                        : <p className="font-semibold">{nodo.nombre}</p>}
                                    <p className="text-sm text-muted-foreground">{[nodo.bytes !== null ? tamano(nodo.bytes) : 'Carpeta',
                                        nodo.version ? 'Versión ' + nodo.version : null, nodo.estadoDocumental,
                                        nodo.estado === 'cuarentena' ? 'En cuarentena' : nodo.estado === 'rechazado' ? 'Archivo rechazado' : null, nodo.descripcion].filter(Boolean).join(' · ')}</p>
                                    {nodo.etiquetas.length > 0 && <ul aria-label="Etiquetas" className="mt-1 flex flex-wrap gap-1">{nodo.etiquetas.map(x => <li key={x} className="rounded-control bg-muted px-2 py-0.5 text-xs">{x}</li>)}</ul>}
                                </div>
                            </div>
                            <Acciones base={base} nodo={nodo} administrador={administrador} permisos={permisos[nodo.id] ?? []} integrantes={integrantes} papelera={vista === 'papelera'} />
                        </li>;
                    })}</ul>
                </section>
                {(pagina > 1 || siguiente) && <nav className="flex flex-wrap gap-3" aria-label="Paginación documental">
                    {pagina > 1 && <Link className={enlace} href={navegar(vista, pagina - 1)}>Anterior</Link>}
                    <span className="self-center text-sm">Página {pagina}</span>
                    {siguiente && <Link className={enlace} href={navegar(vista, pagina + 1)}>Siguiente</Link>}
                </nav>}
                {administrador && <Link href={base + '/almacenamiento'} className={enlace}>Administrar almacenamiento</Link>}
                <Cuota base={base} cuota={cuota} ocupado={ocupado} administrador={administrador} />
            </div>
        </Entorno>
    </>;
}
