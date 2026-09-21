import { EstadoBadge } from '@/components/estado-badge';
import { Tabla, Td, Th, Vacio } from '@/components/tabla';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { cop, fecha, inputClass, money } from '@/lib/format';
import type { Catalogo, Documento, Paginado } from '@/types/facturacion';
import { Head, Link, router } from '@inertiajs/react';
import { FilePlus2 } from 'lucide-react';
import { useState } from 'react';

interface Props {
    documentos: Paginado<Documento>;
    filtros: { tipo?: string; estado?: string; q?: string };
    tipos: Catalogo;
}

export default function Index({ documentos, filtros, tipos }: Props) {
    const [f, setF] = useState({ tipo: filtros.tipo ?? '', estado: filtros.estado ?? '', q: filtros.q ?? '' });
    const buscar = (nuevo: Partial<typeof f>) => {
        const v = { ...f, ...nuevo };
        setF(v);
        router.get(route('documentos.index'), Object.fromEntries(Object.entries(v).filter(([, x]) => x)), { preserveState: true, replace: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Documentos', href: '/documentos' }]}>
            <Head title="Documentos" />
            <div className="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-8 md:px-6">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="font-display text-3xl font-semibold tracking-tight">Documentos</h1>
                    <div className="flex gap-2">
                        <Button asChild>
                            <Link href={route('documentos.create', { tipo: '01' })}>
                                <FilePlus2 /> Nueva factura
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={route('documentos.create', { tipo: '05' })}>Documento soporte</Link>
                        </Button>
                    </div>
                </div>

                <div className="flex flex-wrap gap-2">
                    <Input
                        placeholder="Buscar número o contacto…"
                        value={f.q}
                        onChange={(e) => setF({ ...f, q: e.target.value })}
                        onKeyDown={(e) => e.key === 'Enter' && buscar({})}
                        className="max-w-xs"
                    />
                    <select className={`${inputClass} w-auto`} value={f.tipo} onChange={(e) => buscar({ tipo: e.target.value })}>
                        <option value="">Todos los tipos</option>
                        {Object.entries(tipos).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </select>
                    <select className={`${inputClass} w-auto`} value={f.estado} onChange={(e) => buscar({ estado: e.target.value })}>
                        <option value="">Todos los estados</option>
                        <option value="firmado">Firmado</option>
                        <option value="enviado">En proceso DIAN</option>
                        <option value="aceptado">Aceptado</option>
                        <option value="rechazado">Rechazado</option>
                        <option value="historico">Histórico sin CUFE</option>
                    </select>
                </div>

                <Tabla>
                    <thead>
                        <tr>
                            <Th>Número</Th>
                            <Th>Tipo</Th>
                            <Th>Contacto</Th>
                            <Th>Fecha</Th>
                            <Th className="text-right">Total</Th>
                            <Th>Estado</Th>
                            <Th>Correo</Th>
                        </tr>
                    </thead>
                    <tbody>
                        {documentos.data.length === 0 && <Vacio>Sin documentos con esos filtros.</Vacio>}
                        {documentos.data.map((d) => (
                            <tr key={d.id} className="hover:bg-muted/40">
                                <Td>
                                    <Link href={route('documentos.show', d.id)} className="font-mono font-medium hover:underline">
                                        {d.numero_completo}
                                    </Link>
                                    {d.origen === 'xubio' && <span className="eyebrow ml-2">xubio</span>}
                                    {d.ambiente === 'habilitacion' && <span className="eyebrow ml-2 text-amber-500">prueba</span>}
                                </Td>
                                <Td>{d.tipo_nombre}</Td>
                                <Td>{d.contact?.nombre}</Td>
                                <Td>{fecha(d.fecha)}</Td>
                                <Td className="text-right font-mono">
                                    {cop(d.total)}
                                    {d.moneda !== 'COP' && d.total_moneda != null && (
                                        <span className="text-muted-foreground block text-xs">{money(d.total_moneda, d.moneda)}</span>
                                    )}
                                </Td>
                                <Td>
                                    <EstadoBadge estado={d.estado} />
                                </Td>
                                <Td className="text-muted-foreground text-xs">{d.email_at ? 'Enviado' : '—'}</Td>
                            </tr>
                        ))}
                    </tbody>
                </Tabla>

                {documentos.last_page > 1 && (
                    <div className="flex flex-wrap gap-1">
                        {documentos.links.map((l, i) =>
                            l.url ? (
                                <Link
                                    key={i}
                                    href={l.url}
                                    preserveState
                                    className={`border px-3 py-1 font-mono text-xs ${l.active ? 'bg-primary text-primary-foreground' : ''}`}
                                    dangerouslySetInnerHTML={{ __html: l.label }}
                                />
                            ) : (
                                <span
                                    key={i}
                                    className="text-muted-foreground px-3 py-1 font-mono text-xs"
                                    dangerouslySetInnerHTML={{ __html: l.label }}
                                />
                            ),
                        )}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
