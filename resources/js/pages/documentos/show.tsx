import { AmbienteBadge, EstadoBadge } from '@/components/estado-badge';
import { Tabla, Td, Th } from '@/components/tabla';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { cop, fecha, inputClass, money, num } from '@/lib/format';
import type { Catalogo, Documento } from '@/types/facturacion';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    documento: Documento;
    catalogo: { medios_pago: Catalogo; unidades: Catalogo; conceptos: Catalogo; tipos: Catalogo };
}

export default function Show({ documento: d, catalogo }: Props) {
    const accion = (ruta: string) => router.post(route(ruta, d.id), {}, { preserveScroll: true });
    const eliminar = () =>
        confirm(`¿Eliminar ${d.numero_completo}? Si es el último número emitido se libera el consecutivo.`) &&
        router.delete(route('documentos.destroy', d.id));
    const puedeEnviar = (d.estado === 'firmado' || d.estado === 'rechazado') && d.origen !== 'xubio';
    const puedeNota = d.estado === 'aceptado' && (d.tipo === '01' || d.tipo === '05');
    const soporte = ['05', '95'].includes(d.tipo);
    const clave = d.tipo === '01' ? 'CUFE' : d.tipo === '05' ? 'CUDS' : 'CUDE';
    const importado = d.origen === 'xubio';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Documentos', href: '/documentos' },
                { title: d.numero_completo, href: '#' },
            ]}
        >
            <Head title={d.numero_completo} />
            <div className="mx-auto w-full max-w-6xl px-4 py-8 md:px-6">
                <header className="grid gap-6 md:grid-cols-12">
                    <div className="md:col-span-7">
                        <p className="eyebrow">
                            {d.tipo_nombre} · {fecha(d.fecha)} {d.hora}
                            {importado && ' · emitida con Xubio'}
                        </p>
                        <h1 className="font-display mt-2 font-mono text-4xl font-semibold tracking-tight md:text-5xl">{d.numero_completo}</h1>
                        <div className="mt-4 flex flex-wrap items-center gap-4">
                            <EstadoBadge estado={d.estado} />
                            <AmbienteBadge ambiente={d.ambiente} />
                            {d.email_at && <span className="text-muted-foreground font-mono text-[11px]">correo enviado {fecha(d.email_at)}</span>}
                        </div>
                    </div>
                    <div className="md:col-span-5 md:text-right">
                        <p className="eyebrow">Total</p>
                        <p className="font-display mt-2 text-4xl font-semibold tracking-tight">{cop(d.total)}</p>
                        <p className="text-muted-foreground mt-1 font-mono text-xs">
                            subtotal {cop(d.subtotal)} · IVA {cop(d.iva)}
                        </p>
                        {d.moneda !== 'COP' && d.total_moneda != null && (
                            <p className="mt-1 font-mono text-sm">
                                {money(d.total_moneda, d.moneda)}{' '}
                                <span className="text-muted-foreground text-xs">
                                    · tasa {Number(d.trm).toLocaleString('es-CO')} COP/{d.moneda}
                                </span>
                            </p>
                        )}
                    </div>
                </header>

                <nav className="mt-8 flex flex-wrap items-center gap-x-3 gap-y-2 border-y py-3">
                    {puedeEnviar && <Button onClick={() => accion('documentos.enviar')}>Enviar a la DIAN</Button>}
                    {d.estado === 'enviado' && <Button onClick={() => accion('documentos.actualizar')}>Consultar estado</Button>}
                    {d.tiene_respuesta && (
                        <Button variant="outline" onClick={() => accion('documentos.email')} disabled={!d.contact?.email}>
                            Enviar por correo
                        </Button>
                    )}
                    <a
                        href={route('documentos.pdf', d.id)}
                        target="_blank"
                        rel="noreferrer"
                        className="px-2 text-sm underline-offset-4 hover:underline"
                    >
                        PDF
                    </a>
                    <a href={route('documentos.xml', d.id)} className="px-2 text-sm underline-offset-4 hover:underline">
                        XML
                    </a>
                    {puedeNota && d.tipo === '01' && (
                        <>
                            <Link
                                href={route('documentos.create', { tipo: '91', referencia: d.id })}
                                className="px-2 text-sm underline-offset-4 hover:underline"
                            >
                                Nota crédito
                            </Link>
                            <Link
                                href={route('documentos.create', { tipo: '92', referencia: d.id })}
                                className="px-2 text-sm underline-offset-4 hover:underline"
                            >
                                Nota débito
                            </Link>
                        </>
                    )}
                    {puedeNota && d.tipo === '05' && (
                        <Link
                            href={route('documentos.create', { tipo: '95', referencia: d.id })}
                            className="px-2 text-sm underline-offset-4 hover:underline"
                        >
                            Nota de ajuste
                        </Link>
                    )}
                    <span className="grow" />
                    {!['aceptado', 'enviado'].includes(d.estado) && !importado && (
                        <button
                            onClick={() => accion('documentos.refirmar')}
                            className="text-muted-foreground px-2 text-sm underline-offset-4 hover:underline"
                            title="Regenera el XML con los datos actuales sin cambiar el número"
                        >
                            Regenerar XML
                        </button>
                    )}
                    {puedeEnviar && !importado && (
                        <button onClick={eliminar} className="text-primary px-2 text-sm underline-offset-4 hover:underline">
                            Eliminar
                        </button>
                    )}
                </nav>

                {d.estado === 'aceptado' && ['01', '92'].includes(d.tipo) && <Pago d={d} />}

                {(d.dian_mensaje || (d.dian_errores && d.dian_errores.length > 0)) && (
                    <section className={`mt-6 border-l-2 pl-4 ${d.estado === 'rechazado' ? 'border-primary' : 'border-lime'}`}>
                        <p className="eyebrow">Respuesta DIAN {d.dian_estado ? `· código ${d.dian_estado}` : ''}</p>
                        <p className="mt-1 text-sm">{d.dian_mensaje}</p>
                        {d.dian_errores && d.dian_errores.length > 0 && (
                            <ul className="mt-2 space-y-1 font-mono text-xs">
                                {d.dian_errores.map((e, i) => (
                                    <li key={i}>› {e}</li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}

                <dl className="mt-8 grid gap-x-8 gap-y-6 border-t pt-6 md:grid-cols-3">
                    <div>
                        <dt className="eyebrow">{soporte ? 'Vendedor' : 'Cliente'}</dt>
                        <dd className="mt-2 text-sm">
                            <span className="font-medium">{d.contact?.nombre}</span>
                            <span className="text-muted-foreground block font-mono text-xs">
                                {d.contact?.numero}
                                {d.contact?.dv ? `-${d.contact.dv}` : ''}
                            </span>
                            <span className="text-muted-foreground block text-xs">{d.contact?.email}</span>
                        </dd>
                    </div>
                    <div>
                        <dt className="eyebrow">Condiciones</dt>
                        <dd className="mt-2 text-sm">
                            {d.forma_pago === '2' ? 'Crédito' : 'Contado'} · {catalogo.medios_pago[d.medio_pago] ?? d.medio_pago}
                            {d.vencimiento && <span className="text-muted-foreground block text-xs">vence {fecha(d.vencimiento)}</span>}
                            {d.referencia && (
                                <span className="block text-xs">
                                    afecta a{' '}
                                    <Link href={route('documentos.show', d.referencia.id)} className="font-mono underline underline-offset-4">
                                        {d.referencia.numero_completo}
                                    </Link>{' '}
                                    · {catalogo.conceptos[d.concepto ?? ''] ?? d.concepto}
                                </span>
                            )}
                            {d.track_id && <span className="text-muted-foreground block font-mono text-[11px] break-all">track {d.track_id}</span>}
                        </dd>
                    </div>
                    <div>
                        <dt className="eyebrow">{clave}</dt>
                        <dd className="mt-2 font-mono text-xs break-all">{d.cufe ?? '—'}</dd>
                    </div>
                </dl>

                <div className="mt-8">
                    <Tabla>
                        <thead>
                            <tr>
                                <Th>#</Th>
                                <Th>Descripción</Th>
                                <Th className="text-right">Cant.</Th>
                                <Th>Unidad</Th>
                                <Th className="text-right">Precio</Th>
                                <Th className="text-right">IVA</Th>
                                <Th className="text-right">Total</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {d.lineas.map((l, i) => (
                                <tr key={i}>
                                    <Td className="font-mono text-xs">{i + 1}</Td>
                                    <Td>
                                        {l.descripcion} {l.codigo && <span className="text-muted-foreground font-mono text-xs">{l.codigo}</span>}
                                    </Td>
                                    <Td className="text-right font-mono">{num(l.cantidad)}</Td>
                                    <Td className="text-muted-foreground">{catalogo.unidades[l.unidad] ?? l.unidad}</Td>
                                    <Td className="text-right font-mono">
                                        {cop(l.precio)}
                                        {l.precio_moneda != null && (
                                            <span className="text-muted-foreground block text-xs">{money(l.precio_moneda, d.moneda)}</span>
                                        )}
                                    </Td>
                                    <Td className="text-right font-mono">{l.iva === null ? 'Excl.' : `${Number(l.iva)}%`}</Td>
                                    <Td className="text-right font-mono">{cop(l.subtotal)}</Td>
                                </tr>
                            ))}
                        </tbody>
                    </Tabla>
                </div>

                {d.nota && <p className="text-muted-foreground mt-6 max-w-prose text-sm">{d.nota}</p>}

                {d.notas && d.notas.length > 0 && (
                    <section className="mt-10">
                        <p className="eyebrow">Notas asociadas</p>
                        <ul className="mt-3 divide-y border-y">
                            {d.notas.map((n) => (
                                <li key={n.id} className="flex flex-wrap items-center gap-4 py-2.5 text-sm">
                                    <Link href={route('documentos.show', n.id)} className="font-mono underline-offset-4 hover:underline">
                                        {n.numero_completo}
                                    </Link>
                                    <span className="text-muted-foreground">{catalogo.tipos[n.tipo]}</span>
                                    <span className="ml-auto font-mono">{cop(n.total)}</span>
                                    <EstadoBadge estado={n.estado} />
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}

/** Los reportes y la planilla cuentan el ingreso el día en que se recibió el pago (puede ser antes de la factura). */
function Pago({ d }: { d: Documento }) {
    const hoy = new Date().toLocaleDateString('en-CA', { timeZone: 'America/Bogota' });
    const [dia, setDia] = useState(d.pagado_el ? fecha(d.pagado_el) : hoy);
    const guardar = (pagado_el: string | null) => router.post(route('documentos.pago', d.id), { pagado_el }, { preserveScroll: true });

    return (
        <section className={`mt-6 flex flex-wrap items-center gap-x-4 gap-y-2 border-l-2 pl-4 ${d.pagado_el ? 'border-lime' : 'border-primary'}`}>
            <div>
                <p className="eyebrow">Pago</p>
                <p className="text-sm font-medium">{d.pagado_el ? `Recibido el ${fecha(d.pagado_el)}` : 'Por cobrar: aún no cuenta como ingreso'}</p>
            </div>
            <input
                type="date"
                value={dia}
                max={hoy}
                onChange={(e) => setDia(e.target.value)}
                className={`${inputClass} w-auto`}
                aria-label="Fecha en que recibiste el pago"
            />
            <Button size="sm" variant={d.pagado_el ? 'outline' : 'default'} disabled={!dia || dia === d.pagado_el} onClick={() => guardar(dia)}>
                {d.pagado_el ? 'Cambiar fecha' : 'Registrar pago'}
            </Button>
            {d.pagado_el && (
                <button
                    onClick={() => confirm(`¿Dejar ${d.numero_completo} por cobrar? Dejará de contar como ingreso.`) && guardar(null)}
                    className="text-muted-foreground text-sm underline-offset-4 hover:underline"
                >
                    Marcar por cobrar
                </button>
            )}
        </section>
    );
}
