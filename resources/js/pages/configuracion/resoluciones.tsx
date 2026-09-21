import { Campo } from '@/components/campo';
import { AmbienteBadge } from '@/components/estado-badge';
import { Tabla, Td, Th, Vacio } from '@/components/tabla';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { inputClass } from '@/lib/format';
import type { Catalogo, Resolucion } from '@/types/facturacion';
import { Head, router, useForm } from '@inertiajs/react';
import { CloudDownload, Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface Rango {
    numero: string;
    fecha: string;
    prefijo: string;
    desde: string;
    hasta: string;
    fecha_desde: string;
    fecha_hasta: string;
    clave_tecnica: string;
}

interface Props {
    resoluciones: Resolucion[];
    tipos: Catalogo;
    ambiente: string;
    rangos: Rango[] | null;
}

const vacio = {
    tipo: '01',
    ambiente: 'produccion',
    numero: '',
    prefijo: '',
    desde: '1',
    hasta: '999999',
    fecha_desde: '',
    fecha_hasta: '',
    clave_tecnica: '',
    consecutivo: '1',
};

export default function Resoluciones({ resoluciones, tipos, ambiente, rangos }: Props) {
    const [abierto, setAbierto] = useState(false);
    const [editando, setEditando] = useState<Resolucion | null>(null);
    const form = useForm<Record<string, string>>(vacio);

    const abrir = (r?: Resolucion, base?: Partial<typeof vacio>) => {
        form.clearErrors();
        form.setData(
            r
                ? (Object.fromEntries(Object.entries(r).map(([k, v]) => [k, v === null ? '' : String(v)])) as Record<string, string>)
                : { ...vacio, ambiente, ...base },
        );
        setEditando(r ?? null);
        setAbierto(true);
    };
    const guardar: FormEventHandler = (e) => {
        e.preventDefault();
        const o = { preserveScroll: true, onSuccess: () => setAbierto(false) };
        if (editando) {
            form.put(route('resoluciones.update', editando.id), o);
        } else {
            form.post(route('resoluciones.store'), o);
        }
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Configuración', href: '/configuracion/empresa' },
                { title: 'Resoluciones', href: '/configuracion/resoluciones' },
            ]}
        >
            <Head title="Resoluciones y numeración" />
            <div className="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-8 md:px-6">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 className="font-display text-3xl font-semibold tracking-tight">Resoluciones y numeración</h1>
                        <p className="text-muted-foreground text-sm">
                            Un prefijo + consecutivo por tipo de documento y ambiente. Las notas no necesitan resolución DIAN, solo prefijo.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button variant="outline" onClick={() => router.post(route('resoluciones.dian'), {}, { preserveScroll: true })}>
                            <CloudDownload /> Consultar rangos en DIAN
                        </Button>
                        <Button onClick={() => abrir()}>
                            <Plus /> Nueva
                        </Button>
                    </div>
                </div>

                {rangos && rangos.length > 0 && (
                    <div>
                        <h2 className="mb-2 text-sm font-semibold">Rangos que la DIAN tiene asociados a este software</h2>
                        <Tabla>
                            <thead>
                                <tr>
                                    <Th>Resolución</Th>
                                    <Th>Prefijo</Th>
                                    <Th>Rango</Th>
                                    <Th>Vigencia</Th>
                                    <Th>Clave técnica</Th>
                                    <Th />
                                </tr>
                            </thead>
                            <tbody>
                                {rangos.map((r, i) => (
                                    <tr key={i}>
                                        <Td className="font-mono">{r.numero}</Td>
                                        <Td className="font-mono">{r.prefijo}</Td>
                                        <Td className="font-mono">
                                            {r.desde} – {r.hasta}
                                        </Td>
                                        <Td>
                                            {r.fecha_desde?.slice(0, 10)} → {r.fecha_hasta?.slice(0, 10)}
                                        </Td>
                                        <Td className="font-mono text-xs">{r.clave_tecnica ? r.clave_tecnica.slice(0, 12) + '…' : '—'}</Td>
                                        <Td>
                                            <Button
                                                size="sm"
                                                variant="secondary"
                                                onClick={() =>
                                                    abrir(undefined, {
                                                        tipo: '01',
                                                        numero: r.numero,
                                                        prefijo: r.prefijo,
                                                        desde: r.desde,
                                                        hasta: r.hasta,
                                                        fecha_desde: r.fecha_desde?.slice(0, 10),
                                                        fecha_hasta: r.fecha_hasta?.slice(0, 10),
                                                        clave_tecnica: r.clave_tecnica,
                                                        consecutivo: r.desde,
                                                    })
                                                }
                                            >
                                                Usar
                                            </Button>
                                        </Td>
                                    </tr>
                                ))}
                            </tbody>
                        </Tabla>
                    </div>
                )}

                <Tabla>
                    <thead>
                        <tr>
                            <Th>Ambiente</Th>
                            <Th>Tipo</Th>
                            <Th>Prefijo</Th>
                            <Th>Resolución</Th>
                            <Th>Rango</Th>
                            <Th>Vigencia</Th>
                            <Th>Próximo</Th>
                            <Th>Docs</Th>
                            <Th />
                        </tr>
                    </thead>
                    <tbody>
                        {resoluciones.length === 0 && <Vacio>Sin resoluciones.</Vacio>}
                        {resoluciones.map((r) => (
                            <tr key={r.id} className={r.ambiente === ambiente ? '' : 'opacity-50'}>
                                <Td>
                                    <AmbienteBadge ambiente={r.ambiente} />
                                </Td>
                                <Td>{tipos[r.tipo]}</Td>
                                <Td className="font-mono font-medium">{r.prefijo}</Td>
                                <Td className="font-mono">{r.numero ?? '—'}</Td>
                                <Td className="font-mono">
                                    {r.desde} – {r.hasta}
                                </Td>
                                <Td className="text-muted-foreground text-xs">{r.fecha_hasta ? `hasta ${r.fecha_hasta.slice(0, 10)}` : '—'}</Td>
                                <Td className="font-mono">{r.consecutivo}</Td>
                                <Td>{r.documents_count}</Td>
                                <Td className="text-right whitespace-nowrap">
                                    <Button variant="ghost" size="icon" onClick={() => abrir(r)}>
                                        <Pencil className="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="text-primary"
                                        onClick={() =>
                                            confirm('¿Eliminar?') && router.delete(route('resoluciones.destroy', r.id), { preserveScroll: true })
                                        }
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </Td>
                            </tr>
                        ))}
                    </tbody>
                </Tabla>
            </div>

            <Dialog open={abierto} onOpenChange={setAbierto}>
                <DialogContent className="max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{editando ? 'Editar resolución' : 'Nueva resolución / prefijo'}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={guardar} className="grid gap-3 md:grid-cols-2">
                        <Campo label="Tipo de documento" error={form.errors.tipo}>
                            <select className={inputClass} value={form.data.tipo} onChange={(e) => form.setData('tipo', e.target.value)}>
                                {Object.entries(tipos).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </Campo>
                        <Campo label="Ambiente" error={form.errors.ambiente}>
                            <select className={inputClass} value={form.data.ambiente} onChange={(e) => form.setData('ambiente', e.target.value)}>
                                <option value="habilitacion">Habilitación (pruebas)</option>
                                <option value="produccion">Producción</option>
                            </select>
                        </Campo>
                        <Campo label="Prefijo" error={form.errors.prefijo}>
                            <Input
                                value={form.data.prefijo}
                                onChange={(e) => form.setData('prefijo', e.target.value.toUpperCase())}
                                maxLength={4}
                                required
                            />
                        </Campo>
                        <Campo label="Nº resolución DIAN (facturas y doc. soporte)" error={form.errors.numero}>
                            <Input value={form.data.numero} onChange={(e) => form.setData('numero', e.target.value)} />
                        </Campo>
                        <Campo label="Desde" error={form.errors.desde}>
                            <Input type="number" value={form.data.desde} onChange={(e) => form.setData('desde', e.target.value)} required />
                        </Campo>
                        <Campo label="Hasta" error={form.errors.hasta}>
                            <Input type="number" value={form.data.hasta} onChange={(e) => form.setData('hasta', e.target.value)} required />
                        </Campo>
                        <Campo label="Vigente desde" error={form.errors.fecha_desde}>
                            <Input type="date" value={form.data.fecha_desde} onChange={(e) => form.setData('fecha_desde', e.target.value)} />
                        </Campo>
                        <Campo label="Vigente hasta" error={form.errors.fecha_hasta}>
                            <Input type="date" value={form.data.fecha_hasta} onChange={(e) => form.setData('fecha_hasta', e.target.value)} />
                        </Campo>
                        <Campo label="Clave técnica (solo facturas; la da la DIAN)" error={form.errors.clave_tecnica}>
                            <Input
                                value={form.data.clave_tecnica}
                                onChange={(e) => form.setData('clave_tecnica', e.target.value)}
                                className="font-mono"
                            />
                        </Campo>
                        <Campo label="Próximo consecutivo" error={form.errors.consecutivo}>
                            <Input
                                type="number"
                                value={form.data.consecutivo}
                                onChange={(e) => form.setData('consecutivo', e.target.value)}
                                required
                            />
                        </Campo>
                        <div className="flex justify-end gap-2 md:col-span-2">
                            <Button type="button" variant="outline" onClick={() => setAbierto(false)}>
                                Cancelar
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                Guardar
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
