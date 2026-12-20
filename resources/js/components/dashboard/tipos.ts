export type RegistroDashboard = {
    titulo: string;
    detalle?: string;
    fecha?: string | null;
    valor?: number;
    href?: string | null;
    ficticio?: boolean;
};

export type PreferenciasDashboard = { orden: string[]; ocultos: string[] };
