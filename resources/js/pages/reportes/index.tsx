import { Tabla, Td, Th, Vacio } from '@/components/tabla';
import AppLayout from '@/layouts/app-layout';
import { cop, fecha, money } from '@/lib/format';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Reportes', href: '/reportes' }];

interface Calculo {
    costos: number;
    neto: number;
    obligado: boolean;
    ibc: number;
    salud: number;
    pension: number;
    fsp: number;
    fsp_tasa: number;
    total: number;
    arl: number;
    caja_2: number;
    caja_06: number;
}

interface Props {
    meses: string[];
    mes: string;
    cerrado: boolean;
    ingresos: { total: number; exterior: number; colombia: number; por_moneda: Record<string, number> };
    documentos: {
        id: number;
        numero_completo: string;
        tipo: string;
        fecha: string;
        pagado_el: string | null;
        moneda: string;
        total: number;
        recibido: number;
        recibido_moneda: number | null;
        contact: { nombre: string; pais: string };
    }[];
    por_cobrar: {
        id: number;
        numero: string;
        fecha: string;
        vencimiento: string | null;
        cliente: string;
        saldo: number;
        moneda: string;
        total_moneda: number | null;
    }[];
    planilla: { error: string } | { presuncion: Calculo; sin_costos: Calculo; smmlv: number; periodo_pago: string; vence: string };
    anual: {
        anio: number;
        uvt: number;
        total: number;
        exterior: number;
        tope_iva: number;
        tope_renta: number;
        aportes: number;
        exenta_25: number;
        exenta_tope: number;
    } | null;
}

const nombreMes = (m: string) => new Date(`${m}-01T12:00:00`).toLocaleDateString('es-CO', { month: 'long', year: 'numeric' });
const diaLargo = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString('es-CO', { weekday: 'long', day: 'numeric', month: 'long' });
const pct = (a: number, b: number) => (b ? Math.round((a / b) * 100) : 0);

export default function Reportes({ meses, mes, cerrado, ingresos, documentos, planilla, anual, por_cobrar }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Reporte ${nombreMes(mes)}`} />
            <div className="mx-auto w-full max-w-6xl px-4 py-8 md:px-6 md:py-10">
                <nav className="flex flex-wrap gap-x-5 gap-y-2 border-b pb-3" aria-label="Meses">
                    {meses.map((m) => (
                        <Link
                            key={m}
                            href={route('reportes', { mes: m })}
                            preserveScroll
                            className={cn(
                                'font-mono text-sm capitalize',
                                m === mes ? 'text-foreground underline underline-offset-8' : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {nombreMes(m)}
                        </Link>
                    ))}
                </nav>

                <section className="mt-8">
                    <p className="eyebrow">
                        Ingresos recibidos en {nombreMes(mes)}
                        {!cerrado && ' · mes en curso: las cifras aún cambian'}
                    </p>
                    <p className="font-display mt-3 text-5xl font-semibold tracking-tight md:text-6xl">{cop(ingresos.total)}</p>
                    <dl className="divide-border mt-8 flex flex-wrap gap-y-4 divide-x">
                        <Cifra valor={cop(ingresos.exterior)} label={`del exterior · ${pct(ingresos.exterior, ingresos.total)} %`} />
                        <Cifra valor={cop(ingresos.colombia)} label="de Colombia" />
                        {Object.entries(ingresos.por_moneda).map(([m, v]) => (
                            <Cifra key={m} valor={money(v, m)} label={`recibido en ${m}`} />
                        ))}
                    </dl>
                    <p className="text-muted-foreground mt-4 max-w-2xl text-xs">
                        Lo efectivamente recibido: cada factura cuenta en el mes en que te la pagaron (márcalo en la factura o díselo al bot). Las
                        notas crédito restan solo si devuelven dinero ya recibido.
                    </p>
                </section>

                <section className="mt-14">
                    {'error' in planilla ? <p className="border-y py-6 text-sm">{planilla.error}</p> : <Aportes planilla={planilla} />}
                </section>

                {anual && <Anual anual={anual} hasta={mes} />}

                <section className="mt-14">
                    <div className="flex flex-wrap items-baseline justify-between gap-3">
                        <h2 className="font-display text-xl font-semibold tracking-tight">Por cobrar</h2>
                        <p className="font-mono">{cop(por_cobrar.reduce((s, p) => s + p.saldo, 0))}</p>
                    </div>
                    <p className="text-muted-foreground mt-1 text-xs">
                        Facturas aceptadas sin pago registrado: no cuentan como ingreso hasta que te paguen.
                    </p>
                    <div className="mt-4">
                        <Tabla>
                            <thead>
                                <tr>
                                    <Th>Número</Th>
                                    <Th>Emitida</Th>
                                    <Th>Vence</Th>
                                    <Th>Cliente</Th>
                                    <Th className="text-right">Saldo</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {por_cobrar.length === 0 && <Vacio>No te deben nada.</Vacio>}
                                {por_cobrar.map((p) => (
                                    <tr key={p.id} className="hover:bg-muted/40">
                                        <Td>
                                            <Link href={route('documentos.show', p.id)} className="font-mono hover:underline">
                                                {p.numero}
                                            </Link>
                                        </Td>
                                        <Td className="font-mono text-xs">{p.fecha}</Td>
                                        <Td className="font-mono text-xs">{p.vencimiento ?? '—'}</Td>
                                        <Td>{p.cliente}</Td>
                                        <Td className="text-right font-mono">
                                            {cop(p.saldo)}
                                            {p.moneda !== 'COP' && p.total_moneda != null && (
                                                <span className="text-muted-foreground block text-xs">
                                                    {money(p.total_moneda, p.moneda)} facturados
                                                </span>
                                            )}
                                        </Td>
                                    </tr>
                                ))}
                            </tbody>
                        </Tabla>
                    </div>
                </section>

                <section className="mt-14">
                    <h2 className="font-display text-xl font-semibold tracking-tight">Pagos recibidos en el mes</h2>
                    <div className="mt-4">
                        <Tabla>
                            <thead>
                                <tr>
                                    <Th>Número</Th>
                                    <Th>Pagada</Th>
                                    <Th>Emitida</Th>
                                    <Th>Cliente</Th>
                                    <Th>País</Th>
                                    <Th className="text-right">Recibido</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {documentos.length === 0 && <Vacio>No hay pagos registrados en este mes.</Vacio>}
                                {documentos.map((d) => (
                                    <tr key={d.id} className="hover:bg-muted/40">
                                        <Td>
                                            <Link href={route('documentos.show', d.id)} className="font-mono hover:underline">
                                                {d.numero_completo}
                                            </Link>
                                            {d.tipo === '91' && <span className="text-muted-foreground ml-2 text-xs">devolución</span>}
                                        </Td>
                                        <Td className="font-mono text-xs">{fecha(d.tipo === '91' ? d.fecha : d.pagado_el)}</Td>
                                        <Td className="text-muted-foreground font-mono text-xs">{fecha(d.fecha)}</Td>
                                        <Td>{d.contact.nombre}</Td>
                                        <Td className="font-mono text-xs">{d.contact.pais}</Td>
                                        <Td className="text-right font-mono">
                                            {cop(d.recibido)}
                                            {d.moneda !== 'COP' && d.recibido_moneda != null && (
                                                <span className="text-muted-foreground block text-xs">{money(d.recibido_moneda, d.moneda)}</span>
                                            )}
                                        </Td>
                                    </tr>
                                ))}
                            </tbody>
                        </Tabla>
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}

function Aportes({ planilla: p }: { planilla: Exclude<Props['planilla'], { error: string }> }) {
    const a = p.presuncion;
    const b = p.sin_costos;
    const fila = (label: string, x: number | string, y: number | string, fuerte = false) => (
        <tr className={fuerte ? 'font-semibold' : undefined}>
            <Td>{label}</Td>
            <Td className="text-right font-mono">{typeof x === 'number' ? cop(x) : x}</Td>
            <Td className="text-right font-mono">{typeof y === 'number' ? cop(y) : y}</Td>
        </tr>
    );
    const fsp = (c: Calculo) => (c.fsp_tasa ? `${(c.fsp_tasa * 100).toLocaleString('es-CO')} %` : 'no aplica');

    return (
        <>
            <div className="flex flex-wrap items-baseline justify-between gap-3">
                <h2 className="font-display text-xl font-semibold tracking-tight">Seguridad social · planilla de {nombreMes(p.periodo_pago)}</h2>
                <p className="text-sm">
                    Paga a más tardar el <strong>{diaLargo(p.vence)}</strong>
                </p>
            </div>
            <p className="text-muted-foreground mt-1 text-xs">
                Independiente por cuenta propia: se cotiza mes vencido sobre el 40 % de lo recibido, entre 1 y 25 salarios mínimos ({cop(p.smmlv)}).
            </p>
            <div className="mt-4">
                <Tabla>
                    <thead>
                        <tr>
                            <Th>Concepto</Th>
                            <Th className="text-right">Con presunción de costos</Th>
                            <Th className="text-right">Sin restar costos</Th>
                        </tr>
                    </thead>
                    <tbody>
                        {fila('Ingresos recibidos', a.neto + a.costos, b.neto)}
                        {fila('Costos presuntos UGPP (61,17 %)', -a.costos, '—')}
                        {fila('Ingreso neto', a.neto, b.neto)}
                        {fila('Base de cotización (IBC)', a.ibc, b.ibc)}
                        {fila('Salud 12,5 %', a.salud, b.salud)}
                        {fila('Pensión 16 %', a.pension, b.pension)}
                        {fila(`Fondo de solidaridad pensional`, a.fsp || fsp(a), b.fsp || fsp(b))}
                        {fila('Total a pagar', a.total, b.total, true)}
                        <tr className="text-muted-foreground">
                            <Td>Opcional · ARL riesgo I 0,522 %</Td>
                            <Td className="text-right font-mono">{cop(a.arl)}</Td>
                            <Td className="text-right font-mono">{cop(b.arl)}</Td>
                        </tr>
                        <tr className="text-muted-foreground">
                            <Td>Opcional · caja de compensación 2 % / 0,6 %</Td>
                            <Td className="text-right font-mono">
                                {cop(a.caja_2)} / {cop(a.caja_06)}
                            </Td>
                            <Td className="text-right font-mono">
                                {cop(b.caja_2)} / {cop(b.caja_06)}
                            </Td>
                        </tr>
                    </tbody>
                </Tabla>
            </div>
            {(!a.obligado || !b.obligado) && (
                <p className="mt-3 text-sm">
                    Con un ingreso neto menor a un salario mínimo no estás obligado a cotizar ese mes
                    {!a.obligado && b.obligado && ' si aplicas la presunción'}; si cotizas, la base es el mínimo.
                </p>
            )}
            <ul className="text-muted-foreground mt-4 max-w-3xl list-disc space-y-1 pl-5 text-xs">
                <li>
                    La presunción de costos (Res. UGPP 532/2024, sección J, que incluye el desarrollo de software) es opcional y legal desde mayo de
                    2026. Sin restar costos pagas más, pero la base no se puede objetar. Si la UGPP te tratara como contratista de servicios
                    personales (un solo cliente fijo), no admitiría costos.
                </li>
                <li>Aportes redondeados como en la PILA: base al peso y cada aporte a la centena superior. Planilla I, cotizante 3.</li>
                <li>Ley 2277/2022 art. 89 · Decreto 780/2016 arts. 3.2.7.1 a 3.2.7.6 (Decretos 1601/2022 y 379/2026) · Decreto 1469/2025.</li>
            </ul>
        </>
    );
}

function Anual({ anual: a, hasta }: { anual: NonNullable<Props['anual']>; hasta: string }) {
    const barra = (valor: number, tope: number) => (
        <div className="bg-muted mt-2 h-1.5 w-full" role="img" aria-label={`${pct(valor, tope)} % del tope`}>
            <div className={cn('h-full', valor >= tope ? 'bg-primary' : 'bg-foreground')} style={{ width: `${Math.min(100, pct(valor, tope))}%` }} />
        </div>
    );
    return (
        <section className="mt-14">
            <h2 className="font-display text-xl font-semibold tracking-tight">
                Acumulado de {a.anio} · enero a {nombreMes(hasta).split(' ')[0]}
            </h2>
            <p className="mt-3 font-mono text-2xl">{cop(a.total)}</p>
            <p className="text-muted-foreground text-xs">{pct(a.exterior, a.total)} % del exterior</p>

            <div className="mt-6 grid gap-8 md:grid-cols-3">
                <div>
                    <p className="eyebrow">No responsable de IVA · tope 3.500 UVT</p>
                    <p className="mt-2 font-mono">
                        {cop(a.total)} de {cop(a.tope_iva)}
                    </p>
                    {barra(a.total, a.tope_iva)}
                    <p className="text-muted-foreground mt-2 text-xs">
                        {a.total >= a.tope_iva
                            ? 'Superaste el tope: debes inscribirte como responsable de IVA.'
                            : `Te quedan ${cop(a.tope_iva - a.total)}. Vigila también que ningún contrato llegue a 3.500 UVT.`}
                    </p>
                </div>
                <div>
                    <p className="eyebrow">Declarar renta · desde 1.400 UVT</p>
                    <p className="mt-2 font-mono">
                        {cop(a.total)} de {cop(a.tope_renta)}
                    </p>
                    {barra(a.total, a.tope_renta)}
                    <p className="text-muted-foreground mt-2 text-xs">
                        {a.total >= a.tope_renta
                            ? `Deberás declarar renta por ${a.anio}.`
                            : `Faltan ${cop(a.tope_renta - a.total)} para estar obligado.`}
                    </p>
                </div>
                <div>
                    <p className="eyebrow">Renta exenta del 25 % · estimada</p>
                    <p className="mt-2 font-mono">{cop(a.exenta_25)}</p>
                    <p className="text-muted-foreground mt-2 text-xs">
                        25 % de los ingresos menos los aportes de salud y pensión calculados aquí ({cop(a.aportes)}), con tope de 790 UVT (
                        {cop(a.exenta_tope)}). Solo si no restas costos en la declaración (ET art. 206 num. 10 y art. 336).
                    </p>
                </div>
            </div>

            <div className="mt-8 max-w-3xl border-l-2 pl-4 text-sm">
                <p className="font-medium">Exportar software no tiene un descuento propio en 2026</p>
                <ul className="text-muted-foreground mt-2 list-disc space-y-1 pl-5 text-xs">
                    <li>Seguridad social: los ingresos del exterior cuentan igual; el ahorro real es la presunción de costos de arriba.</li>
                    <li>
                        Renta: la exención para software (art. 207-2) y la de economía naranja (art. 235-2) ya no existen; aplica la renta exenta
                        general del 25 %.
                    </li>
                    <li>
                        IVA: la exención por exportar servicios (art. 481 lit. c) exige ser responsable de IVA e inscribirse como exportador; como no
                        responsable no te sirve.
                    </li>
                    <li>
                        ICA: la ley saca las exportaciones de la base; confirma con Hacienda de Floridablanca que lo aplica a servicios y qué soportes
                        pide.
                    </li>
                    <li>
                        Guarda por cliente: factura, cotización aceptada o contrato (valor, país, servicio, cliente y residencia) y soporte del pago.
                    </li>
                </ul>
            </div>
            <p className="text-muted-foreground mt-3 text-xs">
                UVT {a.anio}: {cop(a.uvt)} (Res. DIAN 000238/2025).
            </p>
        </section>
    );
}

function Cifra({ valor, label }: { valor: string; label: string }) {
    return (
        <div className="pr-6 pl-6 first:pl-0">
            <dd className="font-mono text-2xl">{valor}</dd>
            <dt className="text-muted-foreground text-xs">{label}</dt>
        </div>
    );
}
