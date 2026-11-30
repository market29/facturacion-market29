import { Campo } from '@/components/campo';
import { Tabla, Td, Th, Vacio } from '@/components/tabla';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { inputClass } from '@/lib/format';
import type { Catalogo, Contacto } from '@/types/facturacion';
import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface Props {
    contactos: Contacto[];
    catalogo: { identificacion: Catalogo; regimen: Catalogo; responsabilidades: Catalogo; municipios: { c: string; n: string }[]; paises: Catalogo };
}

const vacio = {
    tipo_documento: '13',
    numero: '',
    nombre: '',
    alias: '',
    tipo_persona: '2',
    regimen: '49',
    responsabilidades: 'R-99-PN',
    direccion: '',
    pais: 'CO',
    municipio: '68001',
    ciudad: '',
    telefono: '',
    email: '',
};

export default function Index({ contactos, catalogo }: Props) {
    const [abierto, setAbierto] = useState(false);
    const [editando, setEditando] = useState<Contacto | null>(null);
    const [q, setQ] = useState('');
    const form = useForm(vacio);
    const errs = form.errors as Record<string, string>;

    const abrir = (c?: Contacto) => {
        form.clearErrors();
        form.setData(c ? { ...vacio, ...Object.fromEntries(Object.entries(c).map(([k, v]) => [k, v ?? ''])) } : vacio);
        setEditando(c ?? null);
        setAbierto(true);
    };
    const guardar: FormEventHandler = (e) => {
        e.preventDefault();
        const o = { preserveScroll: true, onSuccess: () => setAbierto(false) };
        if (editando) {
            form.put(route('contactos.update', editando.id), o);
        } else {
            form.post(route('contactos.store'), o);
        }
    };
    const lista = contactos.filter((c) => !q || `${c.nombre} ${c.alias ?? ''} ${c.numero} ${c.email ?? ''}`.toLowerCase().includes(q.toLowerCase()));

    return (
        <AppLayout breadcrumbs={[{ title: 'Contactos', href: '/contactos' }]}>
            <Head title="Contactos" />
            <div className="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 py-8 md:px-6">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="font-display text-3xl font-semibold tracking-tight">Contactos</h1>
                    <div className="flex gap-2">
                        <Input placeholder="Buscar…" value={q} onChange={(e) => setQ(e.target.value)} className="max-w-xs" />
                        <Button onClick={() => abrir()}>
                            <Plus /> Nuevo
                        </Button>
                    </div>
                </div>
                <Tabla>
                    <thead>
                        <tr>
                            <Th>Nombre</Th>
                            <Th>Identificación</Th>
                            <Th>Régimen</Th>
                            <Th>Ubicación</Th>
                            <Th>Correo</Th>
                            <Th>Docs</Th>
                            <Th />
                        </tr>
                    </thead>
                    <tbody>
                        {lista.length === 0 && <Vacio>Sin contactos. Crea el primero.</Vacio>}
                        {lista.map((c) => (
                            <tr key={c.id} className="hover:bg-muted/40">
                                <Td className="font-medium">
                                    {c.nombre}
                                    {c.alias && <span className="text-muted-foreground block text-xs font-normal">{c.alias}</span>}
                                </Td>
                                <Td className="font-mono">
                                    {catalogo.identificacion[c.tipo_documento]?.slice(0, 3)} {c.numero}
                                    {c.dv ? `-${c.dv}` : ''}
                                </Td>
                                <Td className="text-muted-foreground">{catalogo.regimen[c.regimen]}</Td>
                                <Td className="text-muted-foreground">
                                    {c.pais === 'CO'
                                        ? (catalogo.municipios.find((m) => m.c === c.municipio)?.n ?? '')
                                        : `${c.ciudad ?? ''} · ${catalogo.paises[c.pais] ?? c.pais}`}
                                </Td>
                                <Td className="text-muted-foreground">{c.email}</Td>
                                <Td>{c.documents_count}</Td>
                                <Td className="text-right whitespace-nowrap">
                                    <Button variant="ghost" size="icon" onClick={() => abrir(c)}>
                                        <Pencil className="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="text-primary"
                                        onClick={() =>
                                            confirm(`¿Eliminar a ${c.nombre}?`) &&
                                            router.delete(route('contactos.destroy', c.id), { preserveScroll: true })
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
                        <DialogTitle>{editando ? 'Editar contacto' : 'Nuevo contacto'}</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={guardar} className="grid gap-3 md:grid-cols-2">
                        <Campo label="Tipo de identificación" error={errs.tipo_documento}>
                            <select
                                className={inputClass}
                                value={form.data.tipo_documento}
                                onChange={(e) => form.setData('tipo_documento', e.target.value)}
                            >
                                {Object.entries(catalogo.identificacion).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </Campo>
                        <Campo label="Número (sin DV; extranjeros: NIT otro país = 50, doc. extranjero = 42)" error={errs.numero}>
                            <Input value={form.data.numero} onChange={(e) => form.setData('numero', e.target.value)} required />
                        </Campo>
                        <Campo label="Nombre o razón social" error={errs.nombre} className="md:col-span-2">
                            <Input value={form.data.nombre} onChange={(e) => form.setData('nombre', e.target.value)} required />
                        </Campo>
                        <Campo
                            label="Alias interno (para encontrarlo rápido en el bot; no sale en la factura)"
                            error={errs.alias}
                            className="md:col-span-2"
                        >
                            <Input
                                value={form.data.alias}
                                onChange={(e) => form.setData('alias', e.target.value)}
                                placeholder="gestorpro, el de la clínica…"
                            />
                        </Campo>
                        <Campo label="Tipo de persona" error={errs.tipo_persona}>
                            <select
                                className={inputClass}
                                value={form.data.tipo_persona}
                                onChange={(e) => form.setData('tipo_persona', e.target.value)}
                            >
                                <option value="2">Natural</option>
                                <option value="1">Jurídica</option>
                            </select>
                        </Campo>
                        <Campo label="Régimen" error={errs.regimen}>
                            <select className={inputClass} value={form.data.regimen} onChange={(e) => form.setData('regimen', e.target.value)}>
                                {Object.entries(catalogo.regimen).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </Campo>
                        <Campo label="Responsabilidad fiscal (RUT casilla 53)" error={errs.responsabilidades}>
                            <select
                                className={inputClass}
                                value={form.data.responsabilidades}
                                onChange={(e) => form.setData('responsabilidades', e.target.value)}
                            >
                                {Object.entries(catalogo.responsabilidades).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {k} · {v}
                                    </option>
                                ))}
                            </select>
                        </Campo>
                        <Campo label="País" error={errs.pais}>
                            <select className={inputClass} value={form.data.pais} onChange={(e) => form.setData('pais', e.target.value)}>
                                {Object.entries(catalogo.paises).map(([k, v]) => (
                                    <option key={k} value={k}>
                                        {v}
                                    </option>
                                ))}
                            </select>
                        </Campo>
                        {form.data.pais === 'CO' ? (
                            <Campo label="Municipio" error={errs.municipio}>
                                <select
                                    className={inputClass}
                                    value={form.data.municipio ?? ''}
                                    onChange={(e) => form.setData('municipio', e.target.value)}
                                >
                                    {catalogo.municipios.map((m) => (
                                        <option key={m.c} value={m.c}>
                                            {m.n}
                                        </option>
                                    ))}
                                </select>
                            </Campo>
                        ) : (
                            <Campo label="Ciudad" error={errs.ciudad}>
                                <Input value={form.data.ciudad ?? ''} onChange={(e) => form.setData('ciudad', e.target.value)} />
                            </Campo>
                        )}
                        <Campo label="Dirección" error={errs.direccion}>
                            <Input value={form.data.direccion} onChange={(e) => form.setData('direccion', e.target.value)} />
                        </Campo>
                        <Campo label="Teléfono" error={errs.telefono}>
                            <Input value={form.data.telefono} onChange={(e) => form.setData('telefono', e.target.value)} />
                        </Campo>
                        <Campo label="Correo (recibe la factura)" error={errs.email} className="md:col-span-2">
                            <Input type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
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
