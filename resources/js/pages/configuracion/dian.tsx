import { AmbienteBadge, EstadoBadge } from '@/components/estado-badge';
import { Tabla, Td, Th, Vacio } from '@/components/tabla';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { postJson } from '@/lib/format';
import type { Catalogo, Documento } from '@/types/facturacion';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    checklist: { clave: string; ok: boolean; detalle: string }[];
    ambiente: string;
    wsdl: string;
    tipos: Catalogo;
    resumen: Record<string, Record<string, number>>;
    pendientes: number;
    ultimos: Documento[];
}

const ORDEN = ['01', '91', '92', '05', '95'];

export default function DianPage({ checklist, ambiente, wsdl, tipos, resumen, pendientes, ultimos }: Props) {
    const [cant, setCant] = useState<Record<string, number>>({ '01': 5, '91': 2, '92': 2, '05': 2, '95': 2 });
    const [log, setLog] = useState<string[]>([]);
    const [corriendo, setCorriendo] = useState(false);
    const listo = checklist.every((c) => c.ok);

    const correr = async () => {
        setCorriendo(true);
        setLog([]);
        for (const tipo of ORDEN) {
            for (let i = 0; i < (cant[tipo] ?? 0); i++) {
                const r = await postJson<{ documento?: string; estado?: string; mensaje?: string; errores?: string[] }>(route('dian.prueba'), {
                    tipo,
                });
                const fallo = r.error || r.message;
                setLog((l) => [
                    ...l,
                    fallo
                        ? `✖ ${tipos[tipo]}: ${r.error ?? r.message}`
                        : `✔ ${tipos[tipo]} ${r.documento} → ${r.estado} ${r.mensaje ?? ''} ${(r.errores ?? []).join(' | ')}`,
                ]);
                if (fallo) break;
                if (/se encuentra Aceptado/i.test([r.mensaje ?? '', ...(r.errores ?? [])].join(' '))) {
                    setLog((l) => [
                        ...l,
                        '■ La DIAN informa que el set de pruebas ya está ACEPTADO: no hace falta enviar más. Confirma el estado en el portal y pasa a producción.',
                    ]);
                    setCorriendo(false);
                    router.reload({ only: ['resumen', 'pendientes', 'ultimos'] });
                    return;
                }
            }
        }
        setCorriendo(false);
        router.reload({ only: ['resumen', 'pendientes', 'ultimos'] });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Configuración', href: '/configuracion/empresa' },
                { title: 'DIAN', href: '/configuracion/dian' },
            ]}
        >
            <Head title="DIAN" />
            <div className="mx-auto w-full max-w-6xl px-4 py-8 md:px-6">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p className="eyebrow">Conexión con la DIAN</p>
                        <h1 className="font-display mt-2 text-3xl font-semibold tracking-tight">DIAN</h1>
                    </div>
                    <AmbienteBadge ambiente={ambiente} />
                </header>

                <div className="mt-10 grid gap-10 md:grid-cols-12">
                    <section className="md:col-span-5">
                        <p className="eyebrow">Requisitos</p>
                        <ol className="mt-3 divide-y border-y">
                            {checklist.map((c) => (
                                <li key={c.clave} className="flex gap-3 py-2.5 text-sm">
                                    <span
                                        className={`shrink-0 font-mono whitespace-nowrap ${c.ok ? 'text-lime-dark dark:text-lime' : 'text-muted-foreground'}`}
                                    >
                                        {c.ok ? '[✓]' : '[ ]'}
                                    </span>
                                    <span className="min-w-0">
                                        <span className={c.ok ? '' : 'font-medium'}>{c.clave}</span>
                                        <span className="text-muted-foreground block text-xs break-words">{c.detalle}</span>
                                    </span>
                                </li>
                            ))}
                        </ol>
                        <p className="text-muted-foreground mt-4 text-xs leading-relaxed">
                            Endpoint <span className="font-mono">{wsdl}</span>
                            <br />
                            Secretos en <span className="font-mono">.env</span>; certificado en{' '}
                            <span className="font-mono">insumos/certificado.p12</span>. Producción:{' '}
                            <span className="font-mono">DIAN_ENV=produccion</span> y resoluciones de producción.
                        </p>
                    </section>

                    <section className="md:col-span-7 md:border-l md:pl-8">
                        <p className="eyebrow">Set de pruebas de habilitación</p>
                        <p className="text-muted-foreground mt-3 max-w-prose text-sm">
                            Genera documentos ficticios, los firma y los envía con <span className="font-mono">SendTestSetAsync</span>. Ajusta las
                            cantidades a lo que exige el portal. Las notas necesitan una factura previa aceptada o en proceso.
                        </p>
                        <div className="mt-5 grid grid-cols-5 gap-2">
                            {ORDEN.map((t) => (
                                <label key={t} className="grid gap-1">
                                    <span className="eyebrow truncate" title={tipos[t]}>
                                        {tipos[t]}
                                    </span>
                                    <Input
                                        type="number"
                                        min={0}
                                        value={cant[t]}
                                        onChange={(e) => setCant({ ...cant, [t]: Number(e.target.value) })}
                                        className="font-mono"
                                    />
                                </label>
                            ))}
                        </div>
                        <div className="mt-4 flex flex-wrap items-center gap-4">
                            <Button onClick={correr} disabled={corriendo || !listo || ambiente !== 'habilitacion'}>
                                {corriendo ? 'Enviando…' : 'Ejecutar set de pruebas'}
                            </Button>
                            <button
                                onClick={() => router.post(route('dian.estados'), {}, { preserveScroll: true })}
                                disabled={pendientes === 0}
                                className="text-sm underline-offset-4 hover:underline disabled:opacity-40"
                            >
                                Consultar {pendientes} pendiente(s)
                            </button>
                        </div>
                        {log.length > 0 && (
                            <pre className="mt-4 max-h-64 overflow-auto border-y py-3 font-mono text-xs leading-relaxed whitespace-pre-wrap">
                                {log.join('\n')}
                            </pre>
                        )}
                    </section>
                </div>

                <section className="mt-12">
                    <p className="eyebrow">Avance por tipo · ambiente de habilitación</p>
                    <div className="mt-3">
                        <Tabla>
                            <thead>
                                <tr>
                                    <Th>Tipo</Th>
                                    <Th className="text-right">Firmados</Th>
                                    <Th className="text-right">En proceso</Th>
                                    <Th className="text-right">Aceptados</Th>
                                    <Th className="text-right">Rechazados</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {ORDEN.map((t) => (
                                    <tr key={t}>
                                        <Td>{tipos[t]}</Td>
                                        <Td className="text-right font-mono">{resumen[t]?.firmado ?? 0}</Td>
                                        <Td className="text-right font-mono">{resumen[t]?.enviado ?? 0}</Td>
                                        <Td className="text-lime-dark dark:text-lime text-right font-mono">{resumen[t]?.aceptado ?? 0}</Td>
                                        <Td className="text-primary text-right font-mono">{resumen[t]?.rechazado ?? 0}</Td>
                                    </tr>
                                ))}
                            </tbody>
                        </Tabla>
                    </div>
                </section>

                <section className="mt-12">
                    <p className="eyebrow">Últimos documentos de prueba</p>
                    <div className="mt-3">
                        <Tabla>
                            <thead>
                                <tr>
                                    <Th>Número</Th>
                                    <Th>Tipo</Th>
                                    <Th>Estado</Th>
                                    <Th>Respuesta DIAN</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {ultimos.length === 0 && <Vacio>Aún no se han enviado pruebas.</Vacio>}
                                {ultimos.map((d) => (
                                    <tr key={d.id}>
                                        <Td>
                                            <Link href={route('documentos.show', d.id)} className="font-mono underline-offset-4 hover:underline">
                                                {d.numero_completo}
                                            </Link>
                                        </Td>
                                        <Td>{d.tipo_nombre}</Td>
                                        <Td>
                                            <EstadoBadge estado={d.estado} />
                                        </Td>
                                        <Td
                                            className="text-muted-foreground max-w-md truncate font-mono text-xs"
                                            title={[d.dian_mensaje, ...(d.dian_errores ?? [])].join(' | ')}
                                        >
                                            {d.dian_mensaje} {(d.dian_errores ?? []).join(' | ')}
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
