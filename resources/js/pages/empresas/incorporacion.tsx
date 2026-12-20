import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Plus, Trash2 } from 'lucide-react';
import { useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Entorno } from '@/components/empresa/entorno';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Field, Input, Select, Textarea } from '@/components/ui/field';

const pasos = ['Información de la empresa', 'Sedes y plantas', 'Departamentos', 'Administrador empresarial', 'Módulos habilitados', 'Configuración documental'];
const prefijos = ['empresa', 'sedes', 'departamentos', 'administrador', 'modulos', 'documentos'];
type Planta = { codigo: string; nombre: string };
type Sede = Planta & { ciudad: string; direccion: string; plantas: Planta[] };
type Departamento = Planta & { planta_codigo: string };
const plantaVacia = (): Planta => ({ codigo: '', nombre: '' });
const sedeVacia = (): Sede => ({ ...plantaVacia(), ciudad: '', direccion: '', plantas: [plantaVacia()] });

type Datos = {
    empresa: { nombre: string; razon_social: string; identificacion_tributaria: string; pais: string; moneda: string; zona_horaria: string; idioma: string; correo_institucional: string };
    logo: File | null;
    sedes: Sede[];
    departamentos: Departamento[];
    administrador: string;
    modulos: string[];
    documentos: { prefijo: string; retencion_dias: number; carpetas: string };
};

export default function Incorporacion({ opciones }: { opciones: Record<'paises' | 'monedas' | 'idiomas' | 'modulos', Record<string, string>> }) {
    const [paso, cambiarPaso] = useState(0);
    const encabezado = useRef<HTMLHeadingElement>(null);
    const formulario = useForm<Datos>({
        empresa: { nombre: '', razon_social: '', identificacion_tributaria: '', pais: 'CO', moneda: 'COP', zona_horaria: 'America/Bogota', idioma: 'es-CO', correo_institucional: '' },
        logo: null,
        sedes: [sedeVacia()],
        departamentos: [{ ...plantaVacia(), planta_codigo: '' }],
        administrador: '', modulos: ['administracion'],
        documentos: { prefijo: 'DOC', retencion_dias: 365, carpetas: 'Políticas\nFormatos\nRegistros' },
    });
    const errores: Record<string, string | undefined> = formulario.errors;
    const { empresa, sedes, departamentos, administrador, modulos, documentos } = formulario.data;

    function ir(indice: number) {
        cambiarPaso(indice);
        requestAnimationFrame(() => encabezado.current?.focus());
    }

    function texto(etiqueta: string, ruta: string, valor: string, cambiar: (valor: string) => void, opcionesCampo?: { opcional?: boolean; tipo?: string; longitud?: number }): ReactNode {
        return <Field key={ruta} etiqueta={etiqueta} error={errores[ruta]}>
            {atributos => <Input {...atributos} type={opcionesCampo?.tipo ?? 'text'} required={!opcionesCampo?.opcional} maxLength={opcionesCampo?.longitud ?? 160}
                value={valor} onChange={evento => cambiar(evento.target.value)} />}
        </Field>;
    }

    function editarSede(indice: number, atributos: Partial<Sede>) {
        formulario.setData('sedes', sedes.map((sede, pos) => pos === indice ? { ...sede, ...atributos } : sede));
    }

    function editarDepartamento(indice: number, atributos: Partial<Departamento>) {
        formulario.setData('departamentos', departamentos.map((fila, pos) => pos === indice ? { ...fila, ...atributos } : fila));
    }

    function enviar(evento: FormEvent) {
        evento.preventDefault();
        if (paso < pasos.length - 1) {
            ir(paso + 1);
            return;
        }
        formulario.transform(datos => ({
            ...datos,
            documentos: { ...datos.documentos, carpetas: datos.documentos.carpetas.split('\n').map(item => item.trim()).filter(Boolean) },
        }));
        formulario.post('/empresas/incorporar', {
            onError: fallos => {
                const primerError = Object.keys(fallos)[0]?.split('.')[0];
                ir(Math.max(0, prefijos.indexOf(primerError)));
            },
        });
    }

    return <>
        <Head title="Incorporar empresa" />
        <Entorno ruta={[{ etiqueta: 'Empresas', href: '/empresas' }, { etiqueta: 'Incorporar empresa' }]}>
            <div className="max-w-4xl">
                <h1 className="text-3xl font-bold tracking-tight">Incorporar empresa</h1>
                <p className="mt-2 text-muted-foreground">Completa los seis pasos. La empresa se crea al finalizar.</p>
                <nav className="my-6" aria-label="Pasos de incorporación">
                    <ol className="grid gap-2 sm:grid-cols-3">
                        {pasos.map((titulo, indice) => <li key={titulo}>
                            <button type="button" aria-current={indice === paso ? 'step' : undefined} disabled={indice > paso}
                                onClick={() => ir(indice)} className="min-h-10 w-full rounded-control border bg-card px-3 py-2 text-left text-sm font-semibold aria-[current=step]:border-primary aria-[current=step]:bg-accent aria-[current=step]:text-accent-foreground disabled:text-muted-foreground">
                                {indice + 1}. {titulo}
                            </button>
                        </li>)}
                    </ol>
                </nav>
                <Card>
                    <CardHeader><h2 ref={encabezado} tabIndex={-1} className="text-xl font-bold">{pasos[paso]}</h2></CardHeader>
                    <CardContent>
                        <form className="grid gap-5" onSubmit={enviar}>
                            {!!Object.keys(errores).length && <div role="alert" className="rounded-control bg-destructive-bg p-3 text-sm text-destructive">
                                <p className="font-bold">Revisa los datos antes de continuar.</p>
                                <ul className="ml-4 list-disc">{[...new Set(Object.values(errores))].map(mensaje => <li key={mensaje}>{mensaje}</li>)}</ul>
                            </div>}
                            {paso === 0 && <div className="grid gap-4 sm:grid-cols-2">
                                {([
                                    ['nombre', 'Nombre comercial'], ['razon_social', 'Razón social'], ['identificacion_tributaria', 'NIT o identificación tributaria'],
                                    ['zona_horaria', 'Zona horaria IANA'], ['correo_institucional', 'Correo institucional (opcional)'],
                                ] as const).map(([campo, etiqueta]) => texto(etiqueta, `empresa.${campo}`, empresa[campo], valor => formulario.setData('empresa', { ...empresa, [campo]: valor }),
                                    campo === 'correo_institucional' ? { opcional: true, tipo: 'email', longitud: 254 } : undefined))}
                                {([
                                    ['pais', 'País', 'paises'], ['moneda', 'Moneda', 'monedas'], ['idioma', 'Idioma', 'idiomas'],
                                ] as const).map(([campo, etiqueta, grupo]) => <Field key={campo} etiqueta={etiqueta} error={errores[`empresa.${campo}`]}>
                                    {atributos => <Select {...atributos} value={empresa[campo]} onChange={evento => formulario.setData('empresa', { ...empresa, [campo]: evento.target.value })}>
                                        {Object.entries(opciones[grupo]).map(([clave, nombre]) => <option key={clave} value={clave}>{nombre}</option>)}
                                    </Select>}
                                </Field>)}
                                <Field etiqueta="Logotipo (opcional)" ayuda="JPEG, PNG o WebP de hasta 2 MB." error={errores.logo}>
                                    {atributos => <Input {...atributos} type="file" accept="image/jpeg,image/png,image/webp"
                                        onChange={evento => formulario.setData('logo', evento.target.files?.[0] ?? null)} />}
                                </Field>
                            </div>}
                            {paso === 1 && <>
                                {sedes.map((sede, indice) => <fieldset className="grid gap-4 rounded-panel border p-4" key={indice}>
                                    <legend className="px-2 font-bold">Sede {indice + 1}</legend>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        {(['codigo', 'nombre', 'ciudad', 'direccion'] as const).map((campo, i) => texto(
                                            ['Código de sede', 'Nombre de sede', 'Ciudad', 'Dirección (opcional)'][i], `sedes.${indice}.${campo}`, sede[campo],
                                            valor => editarSede(indice, { [campo]: valor }), { opcional: campo === 'direccion', longitud: campo === 'codigo' ? 24 : 160 },
                                        ))}
                                    </div>
                                    {sede.plantas.map((planta, pos) => <fieldset key={pos} className="grid gap-3 rounded-control border bg-background p-3 sm:grid-cols-2">
                                        <legend className="px-2 text-sm font-semibold">Planta {pos + 1}</legend>
                                        {(['codigo', 'nombre'] as const).map(campo => texto(campo === 'codigo' ? 'Código de planta' : 'Nombre de planta',
                                            `sedes.${indice}.plantas.${pos}.${campo}`, planta[campo],
                                            valor => editarSede(indice, { plantas: sede.plantas.map((item, i) => i === pos ? { ...item, [campo]: valor } : item) }),
                                            { longitud: campo === 'codigo' ? 24 : 120 }))}
                                        {sede.plantas.length > 1 && <Button variante="discreto" className="justify-self-start" onClick={() => editarSede(indice, { plantas: sede.plantas.filter((_, i) => i !== pos) })}>
                                            <Trash2 aria-hidden="true" /> Quitar planta {pos + 1}
                                        </Button>}
                                    </fieldset>)}
                                    <div className="flex flex-wrap gap-2">
                                        <Button variante="secundario" disabled={sede.plantas.length >= 20} onClick={() => editarSede(indice, { plantas: [...sede.plantas, plantaVacia()] })}>
                                            <Plus aria-hidden="true" /> Agregar planta
                                        </Button>
                                        {sedes.length > 1 && <Button variante="discreto" onClick={() => formulario.setData('sedes', sedes.filter((_, i) => i !== indice))}>
                                            <Trash2 aria-hidden="true" /> Quitar sede {indice + 1}
                                        </Button>}
                                    </div>
                                </fieldset>)}
                                <div><Button variante="secundario" disabled={sedes.length >= 25} onClick={() => formulario.setData('sedes', [...sedes, sedeVacia()])}><Plus aria-hidden="true" /> Agregar sede</Button></div>
                            </>}
                            {paso === 2 && <>
                                {departamentos.map((departamento, indice) => <fieldset key={indice} className="grid gap-3 rounded-panel border p-4 sm:grid-cols-2">
                                    <legend className="px-2 font-bold">Departamento {indice + 1}</legend>
                                    {texto('Código de departamento', `departamentos.${indice}.codigo`, departamento.codigo, valor => editarDepartamento(indice, { codigo: valor }), { longitud: 24 })}
                                    {texto('Nombre de departamento', `departamentos.${indice}.nombre`, departamento.nombre, valor => editarDepartamento(indice, { nombre: valor }), { longitud: 120 })}
                                    <Field etiqueta="Planta del departamento" error={errores[`departamentos.${indice}.planta_codigo`]}>
                                        {atributos => <Select {...atributos} required value={departamento.planta_codigo} onChange={evento => editarDepartamento(indice, { planta_codigo: evento.target.value })}>
                                            <option value="">Seleccionar planta</option>
                                            {sedes.flatMap((sede, i) => sede.plantas.filter(planta => planta.codigo).map((planta, j) => <option key={`${i}-${j}`} value={planta.codigo}>
                                                {planta.nombre} · {planta.codigo}
                                            </option>))}
                                        </Select>}
                                    </Field>
                                    {departamentos.length > 1 && <Button variante="discreto" className="self-end justify-self-start" onClick={() => formulario.setData('departamentos', departamentos.filter((_, i) => i !== indice))}>
                                        <Trash2 aria-hidden="true" /> Quitar departamento
                                    </Button>}
                                </fieldset>)}
                                <div><Button variante="secundario" disabled={departamentos.length >= 100} onClick={() => formulario.setData('departamentos', [...departamentos, { ...plantaVacia(), planta_codigo: '' }])}><Plus aria-hidden="true" /> Agregar departamento</Button></div>
                            </>}
                            {paso === 3 && <>
                                <p className="text-sm text-muted-foreground">Designa una cuenta verificada. Si la persona aún no tiene cuenta, invítala desde Mi cuenta.</p>
                                {texto('Correo del administrador', 'administrador', administrador, valor => formulario.setData('administrador', valor), { tipo: 'email', longitud: 254 })}
                            </>}
                            {paso === 4 && <fieldset className="grid gap-2 sm:grid-cols-2">
                                <legend className="mb-3 text-sm text-muted-foreground">Define qué módulos quedan habilitados en la configuración. Los módulos operativos se pondrán en servicio conforme a su hoja de ruta.</legend>
                                {Object.entries(opciones.modulos).map(([clave, nombre]) => <label key={clave} className="flex min-h-10 items-center gap-2 rounded-control border px-3 text-sm font-semibold">
                                    <input type="checkbox" checked={modulos.includes(clave)} className="size-4 accent-primary" onChange={evento => formulario.setData('modulos', evento.target.checked ? [...modulos, clave] : modulos.filter(item => item !== clave))} />{nombre}
                                </label>)}
                            </fieldset>}
                            {paso === 5 && <>
                                {texto('Prefijo documental', 'documentos.prefijo', documentos.prefijo, valor => formulario.setData('documentos', { ...documentos, prefijo: valor }), { longitud: 16 })}
                                <Field etiqueta="Retención documental (días)" error={errores['documentos.retencion_dias']}>
                                    {atributos => <Input {...atributos} required type="number" min={1} max={36500} value={documentos.retencion_dias}
                                        onChange={evento => formulario.setData('documentos', { ...documentos, retencion_dias: Number(evento.target.value) })} />}
                                </Field>
                                <Field etiqueta="Carpetas iniciales" ayuda="Escribe un nombre por línea." error={errores['documentos.carpetas']}>
                                    {atributos => <Textarea {...atributos} required value={documentos.carpetas} onChange={evento => formulario.setData('documentos', { ...documentos, carpetas: evento.target.value })} />}
                                </Field>
                            </>}
                            <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-4">
                                {paso > 0 ? <Button variante="secundario" onClick={() => ir(paso - 1)}><ArrowLeft aria-hidden="true" /> Atrás</Button>
                                    : <Link href="/empresas" className="text-sm font-semibold text-primary hover:underline">Cancelar</Link>}
                                <Button type="submit" disabled={formulario.processing}>{paso === pasos.length - 1 ? 'Crear empresa' : <>Continuar <ArrowRight aria-hidden="true" /></>}</Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </Entorno>
    </>;
}
