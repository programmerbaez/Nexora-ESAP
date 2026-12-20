import { router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { Monitor, Moon, Sun } from 'lucide-react';
import { Select } from '@/components/ui/field';
import { useTema, type PreferenciaTema } from '@/hooks/tema';

const opcionesTema = { automatico: Monitor, claro: Sun, oscuro: Moon };

export function SelectorTema() {
    const { preferencia, cambiarTema } = useTema();
    const { usuarioCuenta } = usePage<{ usuarioCuenta?: { verificado: boolean; tema: PreferenciaTema } | null }>().props;
    const temaCuenta = usuarioCuenta?.verificado ? usuarioCuenta.tema : undefined;
    const Icono = opcionesTema[preferencia];

    useEffect(() => {
        if (temaCuenta) cambiarTema(temaCuenta);
    }, [temaCuenta, cambiarTema]);

    function seleccionar(tema: PreferenciaTema) {
        cambiarTema(tema);
        if (temaCuenta) {
            router.patch('/cuenta/tema', { tema }, {
                preserveScroll: true,
                onError: () => cambiarTema(temaCuenta),
            });
        }
    }

    return <div className="relative shrink-0">
        <Icono className="pointer-events-none absolute top-3 left-3 size-4 text-muted-foreground" aria-hidden="true" />
        <Select
            aria-label="Tema de la interfaz"
            className="w-auto pr-2 pl-9 text-xs font-semibold"
            value={preferencia}
            onChange={evento => seleccionar(evento.target.value as PreferenciaTema)}
        >
            <option value="automatico">Automático</option>
            <option value="claro">Claro</option>
            <option value="oscuro">Oscuro</option>
        </Select>
    </div>;
}
