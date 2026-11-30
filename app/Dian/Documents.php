<?php

namespace App\Dian;

use App\Mail\DocumentoMail;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Document;
use App\Models\Resolution;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;
use ZipArchive;

/** Ciclo de vida de un documento: numerar → XML → firmar → enviar → PDF/correo. */
class Documents
{
    const MENSAJES = [
        'vencimiento.required_if' => 'Una factura a crédito necesita fecha de vencimiento (la DIAN la exige).',
        'vencimiento.after_or_equal' => 'El vencimiento no puede ser anterior a hoy.',
    ];

    /** Reglas de validación de un documento: las usan el panel web y el bot de Telegram (con MENSAJES). */
    public static function reglas(): array
    {
        return [
            'tipo' => 'required|in:01,91,92,05,95',
            'contact_id' => 'required|exists:contacts,id',
            'forma_pago' => 'required|in:1,2',
            'medio_pago' => 'required|string|max:3',
            'moneda' => ['required', Rule::in(array_keys(Catalog::MONEDAS))],
            'trm' => 'required_unless:moneda,COP|nullable|numeric|min:0.0001',
            'vencimiento' => 'required_if:forma_pago,2|nullable|date|after_or_equal:today', // a crédito la DIAN exige PaymentDueDate
            'nota' => 'nullable|string|max:5000',
            'referencia_id' => 'required_if:tipo,91,92,95|nullable|exists:documents,id',
            'concepto' => 'required_if:tipo,91,92,95|nullable|string|max:1',
            'lineas' => 'required|array|min:1',
            'lineas.*.descripcion' => 'required|string|max:300',
            'lineas.*.cantidad' => 'required|numeric|min:0.01',
            'lineas.*.precio' => 'required|numeric|min:0',
            'lineas.*.iva' => 'nullable|numeric|in:0,5,19',
            'lineas.*.unidad' => ['nullable', Rule::in(array_keys(Catalog::UNIDADES))], // solo códigos de la lista 13.3.6 de la DIAN (FAV05)
            'lineas.*.codigo' => 'nullable|string|max:50',
        ];
    }

    public static function crear(array $d): Document
    {
        $amb = Dian::ambiente();
        $res = Resolution::where('tipo', $d['tipo'])->where('ambiente', $amb)->first()
            ?? throw new RuntimeException('No hay prefijo/resolución para '.Catalog::TIPOS[$d['tipo']]." en $amb. Configúrala en Resoluciones.");
        if ($res->consecutivo > $res->hasta) {
            throw new RuntimeException("La resolución {$res->prefijo} agotó su rango ({$res->hasta}).");
        }
        if ($res->fecha_hasta && $res->fecha_hasta->isPast()) {
            throw new RuntimeException("La resolución {$res->prefijo} venció el {$res->fecha_hasta->toDateString()}.");
        }

        $ref = ! empty($d['referencia_id']) ? Document::findOrFail($d['referencia_id']) : null;
        $moneda = strtoupper($ref?->moneda ?? $d['moneda'] ?? 'COP');
        $trm = $moneda === 'COP' ? 1.0 : (float) ($ref?->trm ?? $d['trm'] ?? 0);
        if ($moneda !== 'COP' && $trm <= 0) {
            throw new RuntimeException("Indica la tasa de cambio (pesos por 1 $moneda).");
        }
        $t = Document::totales($d['lineas'], $trm);

        $doc = DB::transaction(function () use ($d, $res, $t, $ref, $amb, $moneda, $trm) {
            $res->refresh();
            $doc = Document::create([
                'tipo' => $d['tipo'], 'ambiente' => $amb, 'resolution_id' => $res->id,
                'prefijo' => $res->prefijo, 'numero' => $res->consecutivo, 'numero_completo' => $res->prefijo.$res->consecutivo,
                'fecha' => now()->toDateString(), 'hora' => now()->format('H:i:sP'),
                'vencimiento' => $d['vencimiento'] ?? null,
                'contact_id' => $ref?->contact_id ?? $d['contact_id'],
                'forma_pago' => $d['forma_pago'] ?? '1', 'medio_pago' => $d['medio_pago'] ?? '10',
                'moneda' => $moneda, 'trm' => $moneda === 'COP' ? null : $trm, 'total_moneda' => $t['total_moneda'],
                'referencia_id' => $ref?->id, 'concepto' => $d['concepto'] ?? null, 'nota' => $d['nota'] ?? null,
                // De contado se da por cobrada hoy; a crédito queda por cobrar hasta registrar el pago
                'pagado_el' => in_array($d['tipo'], ['01', '92'], true) && ($d['forma_pago'] ?? '1') === '1' ? now()->toDateString() : null,
                'lineas' => $t['lineas'], 'subtotal' => $t['subtotal'], 'base' => $t['base'], 'iva' => $t['iva'], 'total' => $t['total'],
            ]);
            $res->increment('consecutivo');
            self::firmar($doc); // si la firma falla, no queda número consumido ni documento a medias

            return $doc;
        });

        return $doc;
    }

    /** Registra el día en que se recibió el pago (puede ser antes de la factura, p. ej. Workana) o, con null, la deja por cobrar. */
    public static function registrarPago(Document $doc, ?string $fecha): void
    {
        if (! in_array($doc->tipo, ['01', '92'], true) || $doc->estado !== 'aceptado') {
            throw new RuntimeException("{$doc->numero_completo}: solo se registra el pago de facturas o notas débito aceptadas por la DIAN.");
        }
        $fecha = Validator::make(['fecha' => $fecha], ['fecha' => 'nullable|date|before_or_equal:today'], ['before_or_equal' => 'La fecha de pago no puede ser futura.'])->validate()['fecha'];
        $doc->update(['pagado_el' => $fecha ? Carbon::parse($fecha)->toDateString() : null]);
    }

    /** Datos normalizados (montos ya formateados a 2 decimales) para las plantillas. */
    public static function datos(Document $doc): array
    {
        $n = fn ($v) => number_format((float) $v, 2, '.', '');
        $empresa = Catalog::party(Company::get(), $doc->prefijo);
        $tercero = Catalog::party($doc->contact);
        $soporte = $doc->esSoporte();
        $lineas = array_map(fn ($l) => [
            'descripcion' => $l['descripcion'], 'codigo' => $l['codigo'] ?: null, 'unidad' => $l['unidad'] ?: '94',
            'cantidad' => $n($l['cantidad']), 'precio' => $n($l['precio']), 'iva' => $l['iva'] === null ? null : $n($l['iva']),
            'subtotal' => $n($l['subtotal']), 'iva_valor' => $n($l['iva_valor']),
            'precio_moneda' => isset($l['precio_moneda']) ? $n($l['precio_moneda']) : null, 'subtotal_moneda' => isset($l['subtotal_moneda']) ? $n($l['subtotal_moneda']) : null,
        ], $doc->lineas);
        $extranjera = $doc->moneda !== 'COP' && $doc->trm;
        $notaXml = trim(($doc->nota ?? '').($extranjera ? " | Valores pactados en {$doc->moneda}: total {$doc->moneda} ".$n($doc->total_moneda).' a tasa de cambio '.number_format($doc->trm, 2, '.', '')." COP por 1 {$doc->moneda} ({$doc->fecha->toDateString()}). Factura expresada en pesos colombianos." : ''), ' |');
        $tarifas = [];
        foreach (Document::totales($doc->lineas)['tarifas'] as $rate => $v) {
            $tarifas[$rate] = ['base' => $n($v['base']), 'iva' => $n($v['iva'])];
        }

        return [
            'd' => $doc,
            'res' => $doc->resolution,
            'ref' => $doc->referencia,
            'empresa' => $empresa,
            'emisor' => $soporte ? $tercero : $empresa,
            'receptor' => $soporte ? $empresa : $tercero,
            'cfg' => ['software_id' => config('dian.software_id'), 'profile' => Dian::profile()],
            'lineas' => $lineas,
            'tot' => ['subtotal' => $n($doc->subtotal), 'base' => $n($doc->base), 'iva' => $n($doc->iva), 'total' => $n($doc->total), 'tarifas' => $tarifas, 'gravado' => count($tarifas) > 0],
            'concepto' => $doc->concepto ? (Catalog::CONCEPTOS[$doc->tipo][$doc->concepto] ?? '') : '',
            'notaXml' => $notaXml ?: null,
            'moneda' => ['codigo' => $doc->moneda, 'trm' => $doc->trm, 'extranjera' => (bool) $extranjera, 'total' => $extranjera ? $n($doc->total_moneda) : null,
                'subtotal' => $extranjera ? $n(array_sum(array_column($doc->lineas, 'subtotal_moneda'))) : null, 'iva' => $extranjera ? $n($doc->iva / $doc->trm) : null],
        ];
    }

    public static function xml(Document $doc): string
    {
        return trim(view($doc->esNota() ? 'xml.nota' : 'xml.documento', self::datos($doc))->render());
    }

    /** Genera el XML, lo firma y guarda CUFE/QR. Repetible (re-firmar tras corregir datos). */
    public static function firmar(Document $doc): void
    {
        // FAD09e: la fecha de emisión debe ser la de la firma, así que re-firmar otro día cambia fecha y CUFE
        if (! $doc->fecha->isToday()) {
            if ($doc->estado === 'firmado' && is_file($doc->zipPath())) {
                throw new RuntimeException("{$doc->numero_completo} ya se intentó enviar sin respuesta: reenvíala tal cual para saber si la DIAN la tiene antes de regenerarla.");
            }
            if ($doc->moneda !== 'COP') {
                throw new RuntimeException("La tasa de cambio de {$doc->numero_completo} es del {$doc->fecha->toDateString()}: descártala y emítela de nuevo con la de hoy.");
            }
            $doc->fill(['fecha' => now()->toDateString(), 'hora' => now()->format('H:i:sP')]); // se guarda con el CUFE, si la firma sale bien
        }
        [$xml, $uuid, $qr] = Dian::firmar(self::xml($doc), $doc->tipo, $doc->resolution->clave_tecnica);
        file_put_contents($doc->xmlPath(), $xml);
        $doc->update(['cufe' => $uuid, 'qr' => $qr, 'estado' => 'firmado', 'track_id' => null, 'dian_estado' => null, 'dian_mensaje' => null, 'dian_errores' => null, 'tiene_respuesta' => false]);
    }

    /** Borra un documento que la DIAN no validó (no consumió el número); si era el último emitido, libera el consecutivo. */
    public static function eliminar(Document $doc): void
    {
        if (! in_array($doc->estado, ['firmado', 'rechazado']) || $doc->origen === 'xubio') {
            throw new RuntimeException('Solo se pueden eliminar documentos que la DIAN no ha aceptado.');
        }
        if ($doc->notas()->exists()) {
            throw new RuntimeException('Tiene notas asociadas.');
        }
        DB::transaction(function () use ($doc) {
            $res = $doc->resolution;
            if ($res && $res->consecutivo - 1 == $doc->numero) {
                $res->decrement('consecutivo');
            }
            foreach ([$doc->xmlPath(), $doc->zipPath(), $doc->respuestaPath(), $doc->adjuntoPath()] as $f) {
                is_file($f) && unlink($f);
            }
            $doc->delete();
        });
    }

    /** Empaqueta en ZIP y envía: set de pruebas (habilitación) o SendBillSync (producción). */
    public static function enviar(Document $doc): array
    {
        if ($doc->estado === 'aceptado') {
            throw new RuntimeException('Este documento ya fue aceptado por la DIAN.');
        }
        $zip = new ZipArchive;
        $zip->open($doc->zipPath(), ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString($doc->archivo('xml'), file_get_contents($doc->xmlPath()));
        $zip->close();
        $b64 = base64_encode(file_get_contents($doc->zipPath()));
        $nombre = $doc->archivo('zip', 'z');

        $r = $doc->ambiente === 'produccion' ? Dian::enviarSync($nombre, $b64) : Dian::enviarSet($nombre, $b64);
        // Reintento de algo que la DIAN ya recibió (p. ej. se cortó la espera de su respuesta): el veredicto y el ApplicationResponse se piden por CUFE
        $r = self::veredicto($doc, $r);
        self::aplicar($doc, $r);

        return $r;
    }

    /** Consulta el estado de un envío asíncrono por track_id. */
    public static function actualizar(Document $doc): array
    {
        if (! $doc->track_id) {
            throw new RuntimeException('El documento no tiene track_id (aún no se ha enviado).');
        }
        $r = self::veredicto($doc, Dian::estadoZip($doc->track_id));
        self::aplicar($doc, $r);

        return $r;
    }

    /** Regla 90 ("procesado anteriormente") va por número: el veredicto real se pide por CUFE; si no es válido, la DIAN tiene otra versión. */
    private static function veredicto(Document $doc, array $r): array
    {
        if (! str_contains(strtolower($r['mensaje'].' '.implode(' ', $r['errores'])), 'procesado anteriormente')) {
            return $r;
        }
        $estado = Dian::estado($doc->cufe);
        if (! $estado['valido']) {
            throw new YaProcesada("La DIAN ya procesó el número {$doc->numero_completo}, pero no con este CUFE. No la reenvíes: revisa en el portal de la DIAN cuál versión quedó.");
        }

        return $estado;
    }

    private static function aplicar(Document $doc, array $r): void
    {
        $eraAceptado = $doc->estado === 'aceptado';
        $datos = ['dian_mensaje' => $r['mensaje'] ?: null, 'dian_errores' => $r['errores'] ?: null, 'dian_estado' => $r['codigo'] ?: null];
        if ($r['track_id']) {
            $datos['track_id'] = $r['track_id'];
        }
        if ($r['respuesta']) {
            file_put_contents($doc->respuestaPath(), base64_decode($r['respuesta']));
            $datos['tiene_respuesta'] = true;
        }
        // "En proceso de validación": la DIAN aún no decide (código vacío o 0, sin errores) → sigue enviado.
        $pendiente = ! $r['valido'] && ! $r['errores'] && (in_array($r['codigo'], ['', '0'], true) || stripos($r['mensaje'], 'en proceso') !== false);
        $datos['estado'] = match (true) {
            $r['valido'] => 'aceptado',
            $pendiente && (bool) ($r['track_id'] ?: $doc->track_id) => 'enviado',
            $r['codigo'] !== '' || ($r['errores'] && ! $r['track_id']) => 'rechazado',
            (bool) ($r['track_id'] ?: $doc->track_id) => 'enviado',
            default => $doc->estado,
        };
        $doc->update($datos);

        // Toda factura aceptada en producción llega al buzón propio; un fallo de correo nunca rompe el flujo DIAN.
        if (! $eraAceptado && $datos['estado'] === 'aceptado' && $doc->ambiente === 'produccion' && config('mail.copia')) {
            try {
                self::email($doc, soloCopia: true);
            } catch (\Throwable $e) {
                Log::warning("Copia de {$doc->numero_completo} no enviada: ".$e->getMessage());
            }
        }
    }

    public static function qrSvg(Document $doc): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 0), new SvgImageBackEnd)))->writeString($doc->qr ?: $doc->numero_completo);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public static function pdf(Document $doc): string
    {
        return Pdf::loadView('pdf.documento', self::datos($doc) + ['qr' => self::qrSvg($doc)])->setPaper('letter')->setOption(['isFontSubsettingEnabled' => true, 'defaultFont' => 'DejaVu Sans'])->output();
    }

    /** ZIP para el adquiriente: AttachedDocument (XML firmado + ApplicationResponse DIAN) + PDF. */
    public static function adjunto(Document $doc): string
    {
        if (! $doc->tiene_respuesta) {
            throw new RuntimeException('Aún no hay respuesta (ApplicationResponse) de la DIAN para este documento.');
        }
        $dian = file_get_contents($doc->respuestaPath());
        preg_match('/<cbc:IssueDate>([^<]+)/', $dian, $fd);
        preg_match('/<cbc:IssueTime>([^<]+)/', $dian, $ft);
        $ad = trim(view('xml.adjunto', self::datos($doc) + [
            'xmlDoc' => file_get_contents($doc->xmlPath()), 'xmlDian' => $dian,
            'validacion' => ['fecha' => $fd[1] ?? $doc->fecha->toDateString(), 'hora' => $ft[1] ?? $doc->hora],
        ])->render());
        try {
            [$ad] = Dian::firmar($ad, 'AD');
        } catch (\Throwable) {
            // ponytail: el AttachedDocument no lo valida la DIAN; sin firma sigue siendo útil para el cliente
        }
        $zip = new ZipArchive;
        $zip->open($doc->adjuntoPath(), ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString($doc->archivo('xml', 'ad'), $ad);
        $zip->addFromString($doc->numero_completo.'.pdf', self::pdf($doc));
        $zip->close();

        return $doc->adjuntoPath();
    }

    /** Al cliente (marca email_at) o, con $soloCopia, al buzón propio como archivo: la única copia que recibe cada factura. */
    public static function email(Document $doc, bool $soloCopia = false): void
    {
        $copia = config('mail.copia');
        $zip = self::adjunto($doc);
        if ($soloCopia) {
            Mail::to($copia ?: throw new RuntimeException('Falta MAIL_COPIA en .env'))->send(new DocumentoMail($doc, $zip, archivo: true));

            return;
        }
        $to = $doc->contact->email ?: throw new RuntimeException('El contacto no tiene correo.');
        Mail::to($to)->send(new DocumentoMail($doc, $zip));
        $doc->update(['email_at' => now()]);
    }

    /** Documento con datos ficticios para el set de pruebas de habilitación. */
    public static function prueba(string $tipo): Document
    {
        $c = Company::get();
        $contacto = Contact::firstOrCreate(['tipo_documento' => '13', 'numero' => '1098765432'], [
            'nombre' => 'Cliente de Prueba', 'tipo_persona' => '2', 'regimen' => '49', 'responsabilidades' => 'R-99-PN',
            'direccion' => 'Calle 1 # 2-3', 'municipio' => $c->municipio, 'telefono' => '3000000000', 'email' => $c->email,
        ]);
        $iva = $c->regimen === '48' ? 19 : null;
        $d = [
            'tipo' => $tipo, 'contact_id' => $contacto->id, 'forma_pago' => '1', 'medio_pago' => '10',
            'nota' => 'Documento de prueba – set de habilitación DIAN',
            'lineas' => [
                ['descripcion' => 'Desarrollo web (prueba habilitación)', 'cantidad' => 1, 'precio' => 100000, 'iva' => $iva, 'unidad' => '94'],
                ['descripcion' => 'Soporte técnico (prueba)', 'cantidad' => 2, 'precio' => 50000, 'iva' => $iva, 'unidad' => 'HUR'],
            ],
        ];
        if (in_array($tipo, ['91', '92', '95'])) {
            $base = $tipo === '95' ? '05' : '01';
            // Referencia una factura aceptada que aún no tenga nota; si todas tienen, la más reciente.
            $base_q = fn () => Document::where('tipo', $base)->where('ambiente', Dian::ambiente())->where('estado', 'aceptado');
            $ref = $base_q()->whereDoesntHave('notas')->oldest('id')->first()
                ?? $base_q()->latest('id')->first()
                ?? throw new RuntimeException('Primero necesitas al menos un documento tipo '.Catalog::TIPOS[$base].' aceptado por la DIAN.');
            $d += ['referencia_id' => $ref->id, 'concepto' => $tipo === '92' ? '3' : '2'];
            $d['lineas'] = $ref->lineas;
        }

        return self::crear($d);
    }
}
