import { Campo } from '@/components/campo';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { inputClass } from '@/lib/format';
import type { Catalogo } from '@/types/facturacion';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface Empresa {
    tipo_persona: string;
    nit: string;
    dv: string;
    razon_social: string;
    nombre_comercial: string | null;
    regimen: string;
    responsabilidades: string;
    direccion: string;
    municipio: string;
    telefono: string | null;
    email: string;
    ciiu: string | null;
    matricula: string | null;
}

interface Props {
    empresa: Empresa;
    catalogo: { regimen: Catalogo; responsabilidades: Catalogo; municipios: { c: string; n: string }[] };
}

export default function EmpresaPage({ empresa, catalogo }: Props) {
    const { data, setData, put, processing, errors, recentlySuccessful } = useForm({
        tipo_persona: empresa.tipo_persona,
        nit: empresa.nit === '000000000' ? '' : empresa.nit,
        razon_social: empresa.razon_social,
        nombre_comercial: empresa.nombre_comercial ?? '',
        regimen: empresa.regimen,
        responsabilidades: empresa.responsabilidades.split(';').filter(Boolean),
        direccion: empresa.direccion,
        municipio: empresa.municipio,
        telefono: empresa.telefono ?? '',
        email: empresa.email,
        ciiu: empresa.ciiu ?? '',
        matricula: empresa.matricula ?? '',
    });
    const errs = errors as Record<string, string>;
    const toggle = (k: string) =>
        setData(
            'responsabilidades',
            data.responsabilidades.includes(k) ? data.responsabilidades.filter((x) => x !== k) : [...data.responsabilidades, k],
        );
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('empresa.update'), { preserveScroll: true });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Configuración', href: '/configuracion/empresa' },
                { title: 'Empresa', href: '/configuracion/empresa' },
            ]}
        >
            <Head title="Empresa" />
            <form onSubmit={submit} className="mx-auto flex w-full max-w-3xl flex-col gap-6 px-4 py-8 md:px-6">
                <div>
                    <h1 className="font-display text-3xl font-semibold tracking-tight">Empresa emisora</h1>
                    <p className="text-muted-foreground text-sm">
                        Todo sale del RUT. Estos datos van en cada XML; si cambian, regenera los documentos no aceptados.
                    </p>
                </div>
                <div className="grid gap-3 md:grid-cols-2">
                    <Campo label="NIT (sin dígito de verificación)" error={errs.nit}>
                        <Input value={data.nit} onChange={(e) => setData('nit', e.target.value)} required placeholder="Ej. 1098765432" />
                        {empresa.nit !== '000000000' && <span className="text-muted-foreground text-xs">DV calculado: {empresa.dv}</span>}
                    </Campo>
                    <Campo label="Tipo de persona" error={errs.tipo_persona}>
                        <select className={inputClass} value={data.tipo_persona} onChange={(e) => setData('tipo_persona', e.target.value)}>
                            <option value="2">Natural</option>
                            <option value="1">Jurídica</option>
                        </select>
                    </Campo>
                    <Campo label="Razón social / nombre completo (RUT casilla 35)" error={errs.razon_social} className="md:col-span-2">
                        <Input value={data.razon_social} onChange={(e) => setData('razon_social', e.target.value)} required />
                    </Campo>
                    <Campo label="Nombre comercial" error={errs.nombre_comercial}>
                        <Input value={data.nombre_comercial} onChange={(e) => setData('nombre_comercial', e.target.value)} />
                    </Campo>
                    <Campo label="Régimen (RUT casilla 53)" error={errs.regimen}>
                        <select className={inputClass} value={data.regimen} onChange={(e) => setData('regimen', e.target.value)}>
                            {Object.entries(catalogo.regimen).map(([k, v]) => (
                                <option key={k} value={k}>
                                    {k} · {v}
                                </option>
                            ))}
                        </select>
                    </Campo>
                    <Campo label="Responsabilidades fiscales (RUT casilla 53)" error={errs.responsabilidades} className="md:col-span-2">
                        <div className="grid gap-2 sm:grid-cols-2">
                            {Object.entries(catalogo.responsabilidades).map(([k, v]) => (
                                <label key={k} className="flex items-center gap-2 text-sm">
                                    <Checkbox checked={data.responsabilidades.includes(k)} onCheckedChange={() => toggle(k)} /> {k} · {v}
                                </label>
                            ))}
                        </div>
                    </Campo>
                    <Campo label="Dirección" error={errs.direccion}>
                        <Input value={data.direccion} onChange={(e) => setData('direccion', e.target.value)} required />
                    </Campo>
                    <Campo label="Municipio" error={errs.municipio}>
                        <select className={inputClass} value={data.municipio} onChange={(e) => setData('municipio', e.target.value)}>
                            {catalogo.municipios.map((m) => (
                                <option key={m.c} value={m.c}>
                                    {m.n}
                                </option>
                            ))}
                        </select>
                    </Campo>
                    <Campo label="Teléfono" error={errs.telefono}>
                        <Input value={data.telefono} onChange={(e) => setData('telefono', e.target.value)} />
                    </Campo>
                    <Campo label="Correo (va en la factura)" error={errs.email}>
                        <Input type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} required />
                    </Campo>
                    <Campo label="Actividad económica CIIU (opcional)" error={errs.ciiu}>
                        <Input value={data.ciiu} onChange={(e) => setData('ciiu', e.target.value)} placeholder="Ej. 6201" />
                    </Campo>
                    <Campo label="Matrícula mercantil (opcional)" error={errs.matricula}>
                        <Input value={data.matricula} onChange={(e) => setData('matricula', e.target.value)} />
                    </Campo>
                </div>
                <div className="flex items-center gap-3">
                    <Button type="submit" disabled={processing}>
                        Guardar
                    </Button>
                    {recentlySuccessful && <span className="text-muted-foreground text-sm">Guardado</span>}
                </div>
            </form>
        </AppLayout>
    );
}
