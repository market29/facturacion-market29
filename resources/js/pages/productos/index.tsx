import { Campo } from '@/components/campo';
import { Tabla, Td, Th, Vacio } from '@/components/tabla';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { cop, inputClass } from '@/lib/format';
import type { Catalogo, Producto } from '@/types/facturacion';
import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

const vacio = { codigo: '', nombre: '', precio: '', iva: '', unidad: '94' };

export default function Index({ productos, unidades }: { productos: Producto[]; unidades: Catalogo }) {
    const [abierto, setAbierto] = useState(false);
    const [editando, setEditando] = useState<Producto | null>(null);
    const form = useForm<Record<string, string>>(vacio);

    const abrir = (p?: Producto) => {
        form.clearErrors();
        form.setData(
            p
                ? { codigo: p.codigo ?? '', nombre: p.nombre, precio: String(p.precio), iva: p.iva === null ? '' : String(p.iva), unidad: p.unidad }
                : vacio,
        );
        setEditando(p ?? null);
        setAbierto(true);
    };
    const guardar: FormEventHandler = (e) => {
        e.preventDefault();
        const o = { preserveScroll: true, onSuccess: () => setAbierto(false) };
        if (editando) {
            form.put(route('productos.update', editando.id), o);
        } else {
            form.post(route('productos.store'), o);
        }
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Productos', href: '/productos' }]}>
            <Head title="Productos y servicios" />
            <div className="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-8 md:px-6">
                <div className="flex items-center justify-between">
                    <h1 className="font-display text-3xl font-semibold tracking-tight">Productos y servicios</h1>
                    <Button onClick={() => abrir()}>
                        <Plus /> Nuevo
                    </Button>
                </div>
                <Tabla>
                    <thead>
                        <tr>
                            <Th>Código</Th>
                            <Th>Nombre</Th>
                            <Th>Unidad</Th>
                            <Th className="text-right">Precio</Th>
                            <Th className="text-right">IVA</Th>
                            <Th />
                        </tr>
                    </thead>
                    <tbody>
                        {productos.length === 0 && <Vacio>Sin productos.</Vacio>}
                        {productos.map((p) => (
                            <tr key={p.id} className="hover:bg-muted/40">
                                <Td className="font-mono">{p.codigo}</Td>
                                <Td className="font-medium">{p.nombre}</Td>
                                <Td className="text-muted-foreground">{unidades[p.unidad] ?? p.unidad}</Td>
                                <Td className="text-right font-mono">{cop(p.precio)}</Td>
                                <Td className="text-right">{p.iva === null ? 'Excluido' : `${p.iva}%`}</Td>
                                <Td className="text-right whitespace-nowrap">
                                    <Button variant="ghost" size="icon" onClick={() => abrir(p)}>
                                        <Pencil className="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="text-primary"
                                        onClick={() =>
                                            confirm(`¿Eliminar ${p.nombre}?`) &&
                                            router.delete(route('productos.destroy', p.id), { preserveScroll: true })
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
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{editando ? 'Editar producto' : 'Nuevo producto'}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={guardar} className="grid gap-3 md:grid-cols-2">
                        <Campo label="Nombre" error={form.errors.nombre} className="md:col-span-2">
                            <Input value={form.data.nombre} onChange={(e) => form.setData('nombre', e.target.value)} required />
                        </Campo>
                        <Campo label="Código (opcional)" error={form.errors.codigo}>
                            <Input value={form.data.codigo} onChange={(e) => form.setData('codigo', e.target.value)} />
                        </Campo>
                        <Campo label="Unidad" error={form.errors.unidad}>
                            <select className={inputClass} value={form.data.unidad} onChange={(e) => form.setData('unidad', e.target.value)}>
                                {Object.entries(unidades).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </Campo>
                        <Campo label="Precio (COP)" error={form.errors.precio}>
                            <Input
                                type="number"
                                step="0.01"
                                min="0"
                                value={form.data.precio}
                                onChange={(e) => form.setData('precio', e.target.value)}
                                required
                            />
                        </Campo>
                        <Campo label="IVA" error={form.errors.iva}>
                            <select className={inputClass} value={form.data.iva} onChange={(e) => form.setData('iva', e.target.value)}>
                                <option value="">Excluido</option>
                                <option value="0">0% (exento)</option>
                                <option value="5">5%</option>
                                <option value="19">19%</option>
                            </select>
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
