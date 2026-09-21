import type { Linea } from '@/types/facturacion';

export const money = (n: number | string | null | undefined, moneda = 'COP') =>
    new Intl.NumberFormat('es-CO', {
        style: 'currency',
        currency: moneda,
        minimumFractionDigits: moneda === 'COP' ? 0 : 2,
        maximumFractionDigits: moneda === 'COP' ? 0 : 2,
    }).format(Number(n ?? 0));

export const cop = (n: number | string | null | undefined) => money(n, 'COP');

export const num = (n: number | string | null | undefined, d = 2) =>
    new Intl.NumberFormat('es-CO', { minimumFractionDigits: d, maximumFractionDigits: d }).format(Number(n ?? 0));

export const fecha = (s?: string | null) => (s ? s.slice(0, 10) : '');

const r2 = (n: number) => Math.round(n * 100) / 100;

/** Mismo cálculo que Document::totales en PHP, para previsualizar. */
export function totales(lineas: Linea[]) {
    let subtotal = 0,
        iva = 0;
    for (const l of lineas) {
        const sub = r2(Number(l.cantidad || 0) * Number(l.precio || 0));
        subtotal += sub;
        if (l.iva !== null && l.iva !== '' && l.iva !== undefined) iva += r2((sub * Number(l.iva)) / 100);
    }
    return { subtotal: r2(subtotal), iva: r2(iva), total: r2(subtotal + iva) };
}

/** POST JSON con el token CSRF de Laravel (para acciones fuera de Inertia). */
export async function postJson<T = Record<string, unknown>>(url: string, body: unknown): Promise<T & { error?: string; message?: string }> {
    const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
    const r = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(body),
    });
    return r.json();
}

export const inputClass =
    'border-input bg-background ring-offset-background placeholder:text-muted-foreground focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs focus-visible:ring-1 focus-visible:outline-none disabled:opacity-50';
