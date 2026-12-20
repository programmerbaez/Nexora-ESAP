import { createContext, useContext, useEffect, useState, type ReactNode } from 'react';

export type PreferenciaTema = 'claro' | 'oscuro' | 'automatico';
const clave = 'nexora.tema';
const consulta = '(prefers-color-scheme: dark)';

function esPreferencia(valor: string | null): valor is PreferenciaTema {
    return valor === 'claro' || valor === 'oscuro' || valor === 'automatico';
}

function preferenciaInicial(): PreferenciaTema {
    try {
        const guardado = localStorage.getItem(clave);
        return esPreferencia(guardado) ? guardado : 'automatico';
    } catch {
        return 'automatico';
    }
}

const TemaContexto = createContext<{ preferencia: PreferenciaTema; cambiarTema: (tema: PreferenciaTema) => void } | null>(null);

export function TemaProvider({ children }: { children: ReactNode }) {
    const [preferencia, cambiarTema] = useState(preferenciaInicial);

    useEffect(() => {
        const sistema = window.matchMedia(consulta);
        const aplicar = () => {
            document.documentElement.dataset.tema = preferencia === 'automatico' ? (sistema.matches ? 'oscuro' : 'claro') : preferencia;
        };
        aplicar();
        sistema.addEventListener('change', aplicar);
        try {
            localStorage.setItem(clave, preferencia);
        } catch {
            // El selector sigue disponible con el almacenamiento deshabilitado.
        }
        return () => sistema.removeEventListener('change', aplicar);
    }, [preferencia]);

    return <TemaContexto.Provider value={{ preferencia, cambiarTema }}>{children}</TemaContexto.Provider>;
}

export function useTema() {
    const tema = useContext(TemaContexto);
    if (!tema) throw new Error('El selector de tema requiere TemaProvider.');
    return tema;
}
