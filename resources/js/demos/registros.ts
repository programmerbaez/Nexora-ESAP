export const estados = {
    activo: { etiqueta: 'Activo', tipo: 'exito' },
    revision: { etiqueta: 'En revisión', tipo: 'aviso' },
    borrador: { etiqueta: 'Borrador', tipo: 'info' },
} as const;

export type EstadoRegistro = keyof typeof estados;

export type Registro = {
    id: string;
    nombre: string;
    categoria: string;
    estado: EstadoRegistro;
    fecha: string;
    notas?: string;
};

export const registrosIniciales: Registro[] = [
    { id: 'NX-1048', nombre: 'Guía de operaciones', categoria: 'Documento', estado: 'activo', fecha: '2026-12-09' },
    { id: 'NX-1047', nombre: 'Control de inventario', categoria: 'Plantilla', estado: 'revision', fecha: '2026-12-08' },
    { id: 'NX-1046', nombre: 'Lista de verificación de calidad', categoria: 'Formulario', estado: 'activo', fecha: '2026-12-07' },
    { id: 'NX-1045', nombre: 'Reporte de producción', categoria: 'Plantilla', estado: 'borrador', fecha: '2026-12-05' },
    { id: 'NX-1044', nombre: 'Registro de mantenimiento', categoria: 'Formulario', estado: 'revision', fecha: '2026-12-04' },
    { id: 'NX-1043', nombre: 'Manual de recepción', categoria: 'Documento', estado: 'activo', fecha: '2026-12-03' },
    { id: 'NX-1042', nombre: 'Plan de despacho', categoria: 'Plantilla', estado: 'borrador', fecha: '2026-12-02' },
    { id: 'NX-1041', nombre: 'Seguimiento de pedidos', categoria: 'Formulario', estado: 'activo', fecha: '2026-12-01' },
];
