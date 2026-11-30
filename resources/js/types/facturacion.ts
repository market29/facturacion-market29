export interface Linea {
    descripcion: string;
    codigo?: string | null;
    unidad: string;
    cantidad: number | string;
    precio: number | string;
    iva: number | string | null;
    subtotal?: number;
    iva_valor?: number;
    precio_moneda?: number | null;
    subtotal_moneda?: number | null;
}

export interface Contacto {
    id: number;
    tipo_documento: string;
    numero: string;
    dv?: string | null;
    nombre: string;
    alias?: string | null;
    tipo_persona: string;
    regimen: string;
    responsabilidades: string;
    direccion?: string | null;
    pais: string;
    municipio?: string | null;
    ciudad?: string | null;
    telefono?: string | null;
    email?: string | null;
    documents_count?: number;
}

export interface Producto {
    id: number;
    codigo?: string | null;
    nombre: string;
    precio: number;
    iva: number | null;
    unidad: string;
}

export interface Resolucion {
    id: number;
    tipo: string;
    ambiente: string;
    numero?: string | null;
    prefijo: string;
    desde: number;
    hasta: number;
    fecha_desde?: string | null;
    fecha_hasta?: string | null;
    clave_tecnica?: string | null;
    consecutivo: number;
    documents_count?: number;
}

export type Estado = 'firmado' | 'enviado' | 'aceptado' | 'rechazado' | 'historico';

export interface Documento {
    id: number;
    tipo: string;
    tipo_nombre: string;
    origen?: 'propio' | 'xubio';
    ambiente: string;
    prefijo: string;
    numero: number;
    numero_completo: string;
    fecha: string;
    hora: string;
    vencimiento?: string | null;
    contact_id: number;
    contact?: Contacto;
    forma_pago: string;
    medio_pago: string;
    moneda: string;
    trm?: number | null;
    total_moneda?: number | null;
    pagado_el?: string | null;
    referencia_id?: number | null;
    referencia?: Pick<Documento, 'id' | 'numero_completo' | 'tipo' | 'cufe'> | null;
    notas?: Pick<Documento, 'id' | 'numero_completo' | 'tipo' | 'estado' | 'total'>[];
    concepto?: string | null;
    nota?: string | null;
    lineas: Linea[];
    subtotal: number;
    base: number;
    iva: number;
    total: number;
    estado: Estado;
    cufe?: string | null;
    qr?: string | null;
    track_id?: string | null;
    dian_estado?: string | null;
    dian_mensaje?: string | null;
    dian_errores?: string[] | null;
    tiene_respuesta: boolean;
    email_at?: string | null;
    created_at: string;
}

export interface Paginado<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
}

export type Catalogo = Record<string, string>;
