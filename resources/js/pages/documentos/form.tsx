import { Campo } from '@/components/campo';
import { Tabla, Td, Th } from '@/components/tabla';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { cop, inputClass, money, totales } from '@/lib/format';
import type { Catalogo, Contacto, Documento, Linea, Producto } from '@/types/facturacion';
import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface Props {
    tipo: string;
    referencia: Documento | null;
    contactos: Pick<Contacto, 'id' | 'nombre' | 'numero' | 'email'>[];
    productos: Producto[];
    catalogo: { medios_pago: Catalogo; unidades: Catalogo; conceptos: Catalogo; tipos: Catalogo; monedas: Catalogo };
    iva_defecto: number | null;
}

const lineaVacia = (iva: number | null): Linea => ({ descripcion: '', codigo: '', unidad: '94', cantidad: 1, precio: 0, iva });

/** Último día del mes en curso (hora de Colombia): vencimiento por defecto a crédito. */
const finDeMes = () => {
    const [y, m] = new Date().toLocaleDateString('en-CA', { timeZone: 'America/Bogota' }).split('-').map(Number);
    return new Date(Date.UTC(y, m, 0)).toISOString().slice(0, 10);
};

export default function Form({ tipo, referencia, contactos, productos, catalogo, iva_defecto }: Props) {
    const esNota = ['91', '92', '95'].includes(tipo);
    const esSoporte = ['05', '95'].includes(tipo);
    const { data, setData, post, processing, errors } = useForm({
        tipo,
        contact_id: String(referencia?.contact_id ?? contactos[0]?.id ?? ''),
        forma_pago: '1',
        medio_pago: '47',
        moneda: referencia?.moneda ?? 'COP',
        trm: referencia?.trm ? String(referencia.trm) : '',
        vencimiento: '',
        nota: '',
        referencia_id: referencia?.id ?? null,
        concepto: esNota ? Object.keys(catalogo.conceptos)[0] : null,
        lineas: referencia
            ? referencia.lineas.map((l) => ({ ...l, codigo: l.codigo ?? '', precio: l.precio_moneda ?? l.precio }))
            : [lineaVacia(esSoporte ? null : iva_defecto)],
    });
    const errs = errors as Record<string, string>;
    const t = totales(data.lineas);
    const extranjera = data.moneda !== 'COP';
    const trm = Number(data.trm) || 0;
    const [trmInfo, setTrmInfo] = useState<{ valor: number; vigencia: string } | null>(null);
    const cargarTrm = async (forzar = false) => {
        if (referencia) return;
        try {
            const r = await fetch(route('trm'), { headers: { Accept: 'application/json' } });
            if (!r.ok) return;
            const j = (await r.json()) as { valor: number; vigencia: string };
            setTrmInfo(j);
            if (forzar || !data.trm) setData('trm', String(j.valor));
        } catch {
            /* sin red: se digita a mano */
        }
    };
    useEffect(() => {
        if (data.moneda === 'USD') cargarTrm();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [data.moneda]);

    const setLinea = (i: number, campo: keyof Linea, valor: string | number | null) =>
        setData(
            'lineas',
            data.lineas.map((l, j) => (j === i ? { ...l, [campo]: valor } : l)),
        );
    const agregarProducto = (id: string) => {
        const p = productos.find((x) => x.id === Number(id));
        if (!p) return;
        const nueva: Linea = {
            descripcion: p.nombre,
            codigo: p.codigo ?? '',
            unidad: p.unidad,
            cantidad: 1,
            precio: p.precio,
            iva: esSoporte ? null : p.iva,
        };
        const vacias = data.lineas.filter((l) => l.descripcion || Number(l.precio) > 0);
        setData('lineas', [...vacias, nueva]);
    };
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('documentos.store'));
    };

    const titulo = `Nueva ${catalogo.tipos[tipo].toLowerCase()}`;
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Documentos', href: '/documentos' },
                { title: titulo, href: '#' },
            ]}
        >
            <Head title={titulo} />
            <form onSubmit={submit} className="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-8 md:px-6">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="font-display text-3xl font-semibold tracking-tight">{titulo}</h1>
                    {referencia && (
                        <div className="text-muted-foreground text-sm">
                            Afecta a{' '}
                            <Link href={route('documentos.show', referencia.id)} className="font-mono underline">
                                {referencia.numero_completo}
                            </Link>{' '}
                            · {referencia.contact?.nombre}
                        </div>
                    )}
                </div>

                {errs.general && (
                    <Alert variant="destructive">
                        <AlertDescription>{errs.general}</AlertDescription>
                    </Alert>
                )}

                <div className="grid gap-4 md:grid-cols-3">
                    <Campo label={esSoporte ? 'Vendedor (no obligado a facturar)' : 'Cliente'} error={errs.contact_id} className="md:col-span-2">
                        <div className="flex gap-2">
                            <select
                                className={inputClass}
                                value={data.contact_id}
                                onChange={(e) => setData('contact_id', e.target.value)}
                                disabled={!!referencia}
                            >
                                {contactos.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.nombre} · {c.numero}
                                    </option>
                                ))}
                            </select>
                            <Button asChild variant="outline" type="button">
                                <Link href="/contactos">Nuevo</Link>
                            </Button>
                        </div>
                    </Campo>
                    {esNota ? (
                        <Campo label="Concepto de la nota" error={errs.concepto}>
                            <select className={inputClass} value={data.concepto ?? ''} onChange={(e) => setData('concepto', e.target.value)}>
                                {Object.entries(catalogo.conceptos).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {k} · {v}
                                    </option>
                                ))}
                            </select>
                        </Campo>
                    ) : (
                        <Campo label="Forma de pago" error={errs.forma_pago}>
                            <select
                                className={inputClass}
                                value={data.forma_pago}
                                onChange={(e) => {
                                    const v = e.target.value;
                                    setData((d) => ({ ...d, forma_pago: v, vencimiento: v === '2' && !d.vencimiento ? finDeMes() : d.vencimiento }));
                                }}
                            >
                                <option value="1">Contado</option>
                                <option value="2">Crédito</option>
                            </select>
                        </Campo>
                    )}
                    <Campo label="Medio de pago" error={errs.medio_pago}>
                        <select className={inputClass} value={data.medio_pago} onChange={(e) => setData('medio_pago', e.target.value)}>
                            {Object.entries(catalogo.medios_pago).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {v}
                                </option>
                            ))}
                        </select>
                    </Campo>
                    <Campo label="Moneda" error={errs.moneda}>
                        <select
                            className={inputClass}
                            value={data.moneda}
                            onChange={(e) => setData('moneda', e.target.value)}
                            disabled={!!referencia}
                        >
                            {Object.entries(catalogo.monedas).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {k} · {v}
                                </option>
                            ))}
                        </select>
                    </Campo>
                    {extranjera && (
                        <Campo label={`Tasa de cambio (COP por 1 ${data.moneda})`} error={errs.trm}>
                            <div className="flex gap-2">
                                <Input
                                    type="number"
                                    step="0.0001"
                                    min="0"
                                    value={data.trm}
                                    onChange={(e) => setData('trm', e.target.value)}
                                    disabled={!!referencia}
                                    className="font-mono"
                                    placeholder="Ej. 3950"
                                />
                                {data.moneda === 'USD' && !referencia && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => cargarTrm(true)}
                                        title={
                                            trmInfo
                                                ? `TRM oficial ${trmInfo.valor} vigente desde ${trmInfo.vigencia}`
                                                : 'Consultar TRM oficial (Superfinanciera)'
                                        }
                                    >
                                        TRM
                                    </Button>
                                )}
                            </div>
                            {trmInfo && data.moneda === 'USD' && (
                                <span className="text-muted-foreground font-mono text-xs">
                                    oficial {trmInfo.valor.toLocaleString('es-CO')} · vigente {trmInfo.vigencia}
                                </span>
                            )}
                        </Campo>
                    )}
                    {!esNota && (
                        <Campo
                            label={data.forma_pago === '2' ? 'Fecha de vencimiento (por defecto, fin de mes)' : 'Fecha de vencimiento (opcional)'}
                            error={errs.vencimiento}
                        >
                            <Input type="date" value={data.vencimiento} onChange={(e) => setData('vencimiento', e.target.value)} />
                        </Campo>
                    )}
                    <Campo label="Observaciones (opcional)" error={errs.nota} className={esNota ? 'md:col-span-2' : ''}>
                        <Input value={data.nota} onChange={(e) => setData('nota', e.target.value)} maxLength={5000} />
                    </Campo>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="font-display text-xl font-semibold tracking-tight">Ítems</h2>
                    <div className="flex gap-2">
                        <select className={`${inputClass} w-auto`} value="" onChange={(e) => agregarProducto(e.target.value)}>
                            <option value="">Agregar producto guardado…</option>
                            {productos.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.nombre} · {cop(p.precio)}
                                </option>
                            ))}
                        </select>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setData('lineas', [...data.lineas, lineaVacia(esSoporte ? null : iva_defecto)])}
                        >
                            <Plus /> Línea
                        </Button>
                    </div>
                </div>
                {errs.lineas && <p className="text-primary text-sm">{errs.lineas}</p>}

                <Tabla>
                    <thead>
                        <tr>
                            <Th className="w-[38%]">Descripción</Th>
                            <Th className="w-[10%]">Código</Th>
                            <Th className="w-[10%]">Cant.</Th>
                            <Th className="w-[12%]">Unidad</Th>
                            <Th className="w-[14%]">Precio unit. {extranjera ? data.moneda : ''}</Th>
                            <Th className="w-[8%]">IVA</Th>
                            <Th className="text-right">Total</Th>
                            <Th />
                        </tr>
                    </thead>
                    <tbody>
                        {data.lineas.map((l, i) => (
                            <tr key={i}>
                                <Td>
                                    <Input
                                        value={l.descripcion}
                                        onChange={(e) => setLinea(i, 'descripcion', e.target.value)}
                                        placeholder="Servicio o producto"
                                    />
                                    {errs[`lineas.${i}.descripcion`] && <p className="text-primary text-xs">{errs[`lineas.${i}.descripcion`]}</p>}
                                </Td>
                                <Td>
                                    <Input value={l.codigo ?? ''} onChange={(e) => setLinea(i, 'codigo', e.target.value)} />
                                </Td>
                                <Td>
                                    <Input
                                        type="number"
                                        step="0.01"
                                        min="0.01"
                                        value={l.cantidad}
                                        onChange={(e) => setLinea(i, 'cantidad', e.target.value)}
                                    />
                                </Td>
                                <Td>
                                    <select className={inputClass} value={l.unidad} onChange={(e) => setLinea(i, 'unidad', e.target.value)}>
                                        {Object.entries(catalogo.unidades).map(([k, v]) => (
                                            <option key={k} value={k}>
                                                {v}
                                            </option>
                                        ))}
                                    </select>
                                </Td>
                                <Td>
                                    <Input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        value={l.precio}
                                        onChange={(e) => setLinea(i, 'precio', e.target.value)}
                                    />
                                    {errs[`lineas.${i}.precio`] && <p className="text-primary text-xs">{errs[`lineas.${i}.precio`]}</p>}
                                </Td>
                                <Td>
                                    <select
                                        className={inputClass}
                                        value={l.iva === null || l.iva === '' ? '' : String(l.iva)}
                                        onChange={(e) => setLinea(i, 'iva', e.target.value === '' ? null : e.target.value)}
                                    >
                                        <option value="">Excl.</option>
                                        <option value="0">0%</option>
                                        <option value="5">5%</option>
                                        <option value="19">19%</option>
                                    </select>
                                </Td>
                                <Td className="text-right font-mono whitespace-nowrap">
                                    {money(Number(l.cantidad) * Number(l.precio), data.moneda)}
                                </Td>
                                <Td>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        onClick={() =>
                                            setData(
                                                'lineas',
                                                data.lineas.filter((_, j) => j !== i),
                                            )
                                        }
                                        disabled={data.lineas.length === 1}
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </Td>
                            </tr>
                        ))}
                    </tbody>
                </Tabla>

                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="text-muted-foreground max-w-md text-xs">
                        Al guardar se asigna el consecutivo, se genera el XML UBL 2.1 y se firma. El envío a la DIAN se hace desde la vista del
                        documento.
                    </div>
                    <div className="w-full max-w-xs space-y-1 text-sm">
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">Subtotal</span>
                            <span className="font-mono">{money(t.subtotal, data.moneda)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">IVA</span>
                            <span className="font-mono">{money(t.iva, data.moneda)}</span>
                        </div>
                        <div className="flex justify-between border-t pt-1 text-lg font-semibold">
                            <span>Total {extranjera ? data.moneda : ''}</span>
                            <span className="font-mono">{money(t.total, data.moneda)}</span>
                        </div>
                        {extranjera && (
                            <div className="text-muted-foreground flex justify-between text-xs">
                                <span>En pesos (XML DIAN) a {trm ? trm.toLocaleString('es-CO') : '—'}</span>
                                <span className="font-mono">{cop(t.total * trm)}</span>
                            </div>
                        )}
                        <Button type="submit" className="mt-2 w-full" disabled={processing}>
                            Generar y firmar
                        </Button>
                    </div>
                </div>
            </form>
        </AppLayout>
    );
}
