import { AmbienteBadge, EstadoBadge } from '@/components/estado-badge';
import { Tabla, Td, Th } from '@/components/tabla';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { cop, fecha, money } from '@/lib/format';
import { type BreadcrumbItem, type SharedData } from '@/types';
import type { Documento } from '@/types/facturacion';
import { Head, Link, usePage } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Panel', href: '/dashboard' }];

interface Props {
    kpis: {
        recibido_mes: number;
        facturado_mes: number;
        por_cobrar: number;
        por_cobrar_n: number;
        planilla_mes: number | null;
        documentos_mes: number;
        pendientes: number;
        rechazados: number;
    };
    recientes: Documento[];
    checklist: { clave: string; ok: boolean; detalle: string }[];
}

export default function Dashboard({ kpis, recientes, checklist }: Props) {
    const { ambiente } = usePage<SharedData>().props;
    const faltan = checklist.filter((c) => !c.ok);
    const mes = new Date().toLocaleDateString('es-CO', { month: 'long', year: 'numeric' });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Panel" />
            <div className="mx-auto w-full max-w-6xl px-4 py-8 md:px-6 md:py-10">
                <div className="grid gap-10 md:grid-cols-12 md:gap-8">
                    <section className="md:col-span-7">
                        <p className="eyebrow">Recibido en {mes} · lo que cuenta para tu planilla</p>
                        <p className="font-display mt-3 text-5xl font-semibold tracking-tight md:text-6xl">{cop(kpis.recibido_mes)}</p>
                        <dl className="divide-border mt-6 flex flex-wrap gap-y-4 divide-x">
                            <Monto valor={kpis.facturado_mes} label="facturado y aceptado por la DIAN" />
                            <Monto
                                valor={kpis.por_cobrar}
                                label={`por cobrar · ${kpis.por_cobrar_n} factura${kpis.por_cobrar_n === 1 ? '' : 's'}`}
                                alerta={kpis.por_cobrar > 0}
                            />
                            {kpis.planilla_mes !== null && <Monto valor={kpis.planilla_mes} label="planilla estimada (con presunción)" />}
                        </dl>
                        <Link href="/reportes" className="mt-3 inline-block text-sm underline-offset-4 hover:underline">
                            Ver el cálculo completo →
                        </Link>
                        <dl className="divide-border mt-8 flex flex-wrap divide-x">
                            <Cifra n={kpis.documentos_mes} label="documentos este mes" />
                            <Cifra n={kpis.pendientes} label="pendientes de la DIAN" />
                            <Cifra n={kpis.rechazados} label="rechazados" alerta />
                        </dl>
                    </section>

                    <aside className="md:col-span-5 md:border-l md:pl-8">
                        <div className="flex flex-wrap items-center gap-4">
                            <Button asChild size="lg">
                                <Link href={route('documentos.create', { tipo: '01' })}>Nueva factura</Link>
                            </Button>
                            <Link href={route('documentos.create', { tipo: '05' })} className="text-sm underline-offset-4 hover:underline">
                                Documento soporte →
                            </Link>
                        </div>

                        <div className="mt-8">
                            <div className="flex items-baseline justify-between">
                                <p className="eyebrow">Puesta en marcha</p>
                                <span className="font-mono text-xs">
                                    {checklist.length - faltan.length}/{checklist.length}
                                </span>
                            </div>
                            {faltan.length === 0 ? (
                                <p className="mt-3 text-sm">Todo configurado.</p>
                            ) : (
                                <ol className="mt-3 divide-y border-y">
                                    {checklist.map((c) => (
                                        <li key={c.clave} className="flex gap-3 py-2.5 text-sm">
                                            <span
                                                className={`shrink-0 font-mono whitespace-nowrap ${c.ok ? 'text-lime-dark dark:text-lime' : 'text-muted-foreground'}`}
                                            >
                                                {c.ok ? '[✓]' : '[ ]'}
                                            </span>
                                            <span className="min-w-0">
                                                <span className={c.ok ? 'text-muted-foreground' : 'font-medium'}>{c.clave}</span>
                                                <span className="text-muted-foreground block truncate text-xs" title={c.detalle}>
                                                    {c.detalle}
                                                </span>
                                            </span>
                                        </li>
                                    ))}
                                </ol>
                            )}
                            <div className="mt-4 flex items-center justify-between gap-3">
                                <AmbienteBadge ambiente={ambiente} />
                                {faltan.length > 0 && (
                                    <Link href="/configuracion/dian" className="text-sm underline-offset-4 hover:underline">
                                        Completar →
                                    </Link>
                                )}
                            </div>
                        </div>
                    </aside>
                </div>

                <section className="mt-14">
                    <div className="flex items-baseline justify-between">
                        <h2 className="font-display text-xl font-semibold tracking-tight">Últimos documentos</h2>
                        <Link href="/documentos" className="text-sm underline-offset-4 hover:underline">
                            Ver todos →
                        </Link>
                    </div>
                    <div className="mt-4">
                        {recientes.length === 0 ? (
                            <div className="border-y py-14 text-center">
                                <p className="font-display text-lg">Todavía no hay documentos</p>
                                <p className="text-muted-foreground mt-1 text-sm">
                                    {faltan.length > 0
                                        ? `Siguiente paso: ${faltan[0].clave.toLowerCase()} · ${faltan[0].detalle}`
                                        : 'Crea la primera factura.'}
                                </p>
                            </div>
                        ) : (
                            <Tabla>
                                <thead>
                                    <tr>
                                        <Th>Número</Th>
                                        <Th>Tipo</Th>
                                        <Th>Contacto</Th>
                                        <Th>Fecha</Th>
                                        <Th className="text-right">Total</Th>
                                        <Th>Estado</Th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {recientes.map((d) => (
                                        <tr key={d.id} className="hover:bg-muted/40">
                                            <Td>
                                                <Link href={route('documentos.show', d.id)} className="font-mono hover:underline">
                                                    {d.numero_completo}
                                                </Link>
                                            </Td>
                                            <Td>{d.tipo_nombre}</Td>
                                            <Td>{d.contact?.nombre}</Td>
                                            <Td className="font-mono text-xs">{fecha(d.fecha)}</Td>
                                            <Td className="text-right font-mono">
                                                {cop(d.total)}
                                                {d.moneda !== 'COP' && d.total_moneda != null && (
                                                    <span className="text-muted-foreground block text-xs">{money(d.total_moneda, d.moneda)}</span>
                                                )}
                                            </Td>
                                            <Td>
                                                <EstadoBadge estado={d.estado} />
                                            </Td>
                                        </tr>
                                    ))}
                                </tbody>
                            </Tabla>
                        )}
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}

function Cifra({ n, label, alerta }: { n: number; label: string; alerta?: boolean }) {
    return (
        <div className="pr-6 pl-6 first:pl-0">
            <dd className={`font-mono text-2xl ${alerta && n > 0 ? 'text-primary' : ''}`}>{n}</dd>
            <dt className="text-muted-foreground text-xs">{label}</dt>
        </div>
    );
}

function Monto({ valor, label, alerta }: { valor: number; label: string; alerta?: boolean }) {
    return (
        <div className="pr-6 pl-6 first:pl-0">
            <dd className={`font-mono text-lg ${alerta ? 'text-primary' : ''}`}>{cop(valor)}</dd>
            <dt className="text-muted-foreground text-xs">{label}</dt>
        </div>
    );
}
