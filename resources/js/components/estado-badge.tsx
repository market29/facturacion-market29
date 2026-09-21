import type { Estado } from '@/types/facturacion';

const ESTADOS: Record<Estado, { label: string; dot: string }> = {
    firmado: { label: 'Firmado', dot: 'bg-muted-foreground' },
    enviado: { label: 'En proceso', dot: 'bg-amber-400' },
    aceptado: { label: 'Aceptado', dot: 'bg-lime' },
    rechazado: { label: 'Rechazado', dot: 'bg-primary' },
    historico: { label: 'Histórico · sin CUFE', dot: 'bg-muted-foreground/50' },
};

export function EstadoBadge({ estado }: { estado: Estado }) {
    const e = ESTADOS[estado] ?? { label: estado, dot: 'bg-muted-foreground' };
    return (
        <span className="inline-flex items-center gap-2 font-mono text-[11px] tracking-wide whitespace-nowrap uppercase">
            <span className={`size-1.5 ${e.dot}`} aria-hidden />
            {e.label}
        </span>
    );
}

export function AmbienteBadge({ ambiente }: { ambiente: string }) {
    const prod = ambiente === 'produccion';
    return (
        <span
            className={`inline-flex items-center border px-2 py-0.5 font-mono text-[10px] tracking-[0.16em] uppercase ${prod ? 'border-lime/60 text-lime-dark dark:text-lime' : 'border-amber-500/50 text-amber-600 dark:text-amber-400'}`}
        >
            {prod ? 'Producción' : 'Habilitación · pruebas'}
        </span>
    );
}
