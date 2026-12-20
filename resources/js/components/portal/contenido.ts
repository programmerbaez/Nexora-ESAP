import { usePage } from '@inertiajs/react';
import {
    Apple, Bell, Boxes, Building2, ChartNoAxesCombined, ClipboardList, Cloud,
    Database, Drumstick, Factory, Fish, GitBranch, HardHat, Leaf, MessageSquare,
    Milk, Package, ScanLine, ShieldCheck, ShoppingCart, Snowflake, Wrench, Wallet, Workflow,
} from 'lucide-react';

export const iconosPortal = {
    modulos: Boxes, plataforma: Database, trazabilidad: ScanLine, empresa: Building2,
    personas: Building2, planta: Factory, calidad: ShieldCheck, mantenimiento: Wrench,
    sst: HardHat, ambiental: Leaf, inventario: Package, compras: ShoppingCart, finanzas: Wallet,
    documentos: Cloud, mensajes: MessageSquare, avisos: Bell, auditoria: ClipboardList,
    aprobaciones: Workflow, indicadores: ChartNoAxesCombined, pescado: Fish,
    carne: Drumstick, lacteos: Milk, frutas: Apple, congelados: Snowflake, integracion: GitBranch,
};

export type Bloque = { titulo: string; texto: string; icono?: keyof typeof iconosPortal; disponible?: boolean };
type Enlace = { etiqueta: string; pagina: string; fragmento?: string };
type Pagina = {
    ruta: string;
    titulo: string;
    descripcion: string;
    secciones?: string[];
    bloques?: Bloque[];
    enlaces?: Enlace[];
    pendiente?: boolean;
};
type Portal = {
    nombre: string;
    version: string;
    estado_desarrollo: string;
    navegacion: string[];
    pie: string[];
    secciones_inicio: string[];
    paginas: Record<string, Pagina>;
    hero: { sector: string; titulo: string; descripcion: string; acciones: Enlace[]; imagen: { ruta: string; compacta: string; tamanos: string; alt: string; credito: string } };
    secciones: Record<string, { id: string; titulo: string; descripcion?: string; elementos: Bloque[] }>;
    demostracion: {
        titulo: string;
        descripcion: string;
        aviso: string;
        panel: string;
        periodo: string;
        indicadores: { titulo: string; valor: string; icono: keyof typeof iconosPortal }[];
        actividad: string;
        columnas: string[];
        filas: [string, string, string, 'exito' | 'aviso' | 'info'][];
    };
};
type Propiedades = {
    portal: Portal;
    pagina: string;
    metadatos: { titulo: string; descripcion: string; url: string; imagen: string; noindex: boolean };
    autenticado: boolean;
    demostracion?: boolean;
};

export function usePortal() {
    return usePage<Propiedades>().props;
}

export function hrefPortal(portal: Portal, enlace: Enlace, paginaActual: string) {
    if (!enlace.fragmento) return portal.paginas[enlace.pagina].ruta;
    const base = paginaActual === enlace.pagina ? '' : portal.paginas[enlace.pagina].ruta;
    return `${base}#${enlace.fragmento}`;
}
