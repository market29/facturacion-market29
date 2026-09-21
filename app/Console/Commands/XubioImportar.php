<?php

namespace App\Console\Commands;

use App\Dian\Catalog;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Document;
use Carbon\Carbon;
use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SimpleXMLElement;
use ZipArchive;

/** Importa el histórico de Xubio: clientes (Excel), facturas validadas (AttachedDocument XML) y el listado Excel. Idempotente. */
class XubioImportar extends Command
{
    protected $signature = 'xubio:importar {carpeta=insumos/xubio}';

    protected $description = 'Importa clientes y facturas emitidas en Xubio como histórico (no se reenvían a la DIAN)';

    const DOC = ['NIT' => '31', 'CC' => '13', 'CE' => '22', 'PAS' => '41', 'DIE' => '42', 'NOP' => '50', 'TI' => '12', 'RC' => '11', 'PEP' => '47', 'NUIP' => '91'];

    private array $paises;

    public function handle(): int
    {
        $dir = base_path($this->argument('carpeta'));
        if (! is_dir($dir)) {
            $this->error("No existe $dir");

            return 1;
        }
        $this->paises = array_flip(array_map(fn ($n) => $this->norm($n), Catalog::PAISES));

        $xmls = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir)) as $f) {
            if (strtolower($f->getExtension()) === 'xml') {
                $xmls[] = $f->getPathname();
            }
        }
        sort($xmls);

        $this->empresa($xmls);
        $this->clientes(glob("$dir/*rganizacion*.xlsx"));
        $this->facturasXml($xmls);
        $this->facturasExcel(glob("$dir/Factura*.xlsx"));

        return 0;
    }

    /** Si la empresa sigue con el NIT de relleno, la completa con el emisor del primer XML. */
    private function empresa(array $xmls): void
    {
        $c = Company::get();
        if ($c->nit !== '000000000' || ! $xmls) {
            return;
        }
        $x = $this->factura(end($xmls));
        $p = $x->xpath('/*/cac:AccountingSupplierParty/cac:Party')[0];
        $id = $p->xpath('cac:PartyTaxScheme/cbc:CompanyID')[0];
        $c->update([
            'nit' => (string) $id, 'dv' => (string) $id['schemeID'], 'tipo_documento' => '31',
            'razon_social' => (string) $p->xpath('cac:PartyTaxScheme/cbc:RegistrationName')[0],
            'nombre_comercial' => (string) ($p->xpath('cac:PartyName/cbc:Name')[0] ?? ''),
            'tipo_persona' => (string) $x->xpath('/*/cac:AccountingSupplierParty/cbc:AdditionalAccountID')[0],
            'regimen' => (string) $p->xpath('cac:PartyTaxScheme/cac:TaxScheme/cbc:ID')[0] === '01' ? '48' : '49',
            'tributo' => (string) $p->xpath('cac:PartyTaxScheme/cac:TaxScheme/cbc:ID')[0],
            'responsabilidades' => (string) $p->xpath('cac:PartyTaxScheme/cbc:TaxLevelCode')[0],
            'direccion' => (string) ($p->xpath('cac:PhysicalLocation/cac:Address/cac:AddressLine/cbc:Line')[0] ?? ''),
            'municipio' => (string) ($p->xpath('cac:PhysicalLocation/cac:Address/cbc:ID')[0] ?? '68001'),
            'telefono' => (string) ($p->xpath('cac:Contact/cbc:Telephone')[0] ?? ''),
            'email' => (string) ($p->xpath('cac:Contact/cbc:ElectronicMail')[0] ?? $c->email),
            'ciiu' => (string) ($p->xpath('cbc:IndustryClassificationCode')[0] ?? ''),
        ]);
        $this->info("Empresa completada desde el XML: {$c->razon_social} NIT {$c->nit}-{$c->dv}");
    }

    private function clientes(array $files): void
    {
        $nit = Company::get()->nit;
        $n = 0;
        foreach ($files as $f) {
            foreach ($this->xlsx($f) as $r) {
                $g = fn ($k) => $this->campo($r, $k);
                $numero = preg_replace('/[^0-9A-Za-z]/', '', $g('CUIT'));
                if ($numero === '' || $numero === $nit) {
                    continue;
                }
                $pais = $this->paises[$this->norm($g('Pais_'))] ?? 'CO';
                $tipo = self::DOC[$g('IdentificacionTributaria')] ?? ($pais === 'CO' ? '13' : '42');
                $pn = $g('TipoDeOrganizacion') === 'PN';
                $nombre = trim(preg_replace('/\s+/', ' ', $pn ? "{$g('PrimerNombre')} {$g('OtrosNombres')} {$g('PrimerApellido')} {$g('SegundoApellido')}" : ($g('RazonSocial') ?: $g('Nombre')))) ?: trim($g('Nombre'));
                $creado = Contact::firstOrCreate(['tipo_documento' => $tipo, 'numero' => $numero], [
                    'dv' => $tipo === '31' ? ($g('DigitoVerificacion') !== '' ? $g('DigitoVerificacion') : Catalog::dv($numero)) : null,
                    'nombre' => $nombre, 'tipo_persona' => $pn ? '2' : '1',
                    'regimen' => $g('CategoriaFiscal') === 'IVA' ? '48' : '49', 'responsabilidades' => 'R-99-PN',
                    'direccion' => trim($g('DireccionCalle').' '.$g('DireccionNro')) ?: null,
                    'pais' => $pais,
                    'municipio' => $pais === 'CO' ? ($this->municipio($g('Localidad_'), $g('Provincia_')) ?? '68001') : null,
                    'ciudad' => $pais === 'CO' ? null : (trim($g('Localidad_') ?: $g('Provincia_')) ?: null),
                    'telefono' => $g('Telefono') ?: null,
                    'email' => filter_var($g('Email'), FILTER_VALIDATE_EMAIL) ? $g('Email') : null,
                ]);
                $creado->wasRecentlyCreated && $n++;
            }
        }
        $this->info("Clientes nuevos: $n");
    }

    private function facturasXml(array $xmls): void
    {
        $n = 0;
        foreach ($xmls as $f) {
            $x = $this->factura($f);
            $id = (string) $x->xpath('/*/cbc:ID')[0];
            if (Document::where('numero_completo', $id)->exists()) {
                continue;
            }
            preg_match('/^([A-Za-z]*)(\d+)$/', $id, $m);
            $contacto = $this->contactoXml($x);
            $lineas = [];
            foreach ($x->xpath('/*/cac:InvoiceLine') as $l) {
                $nota = (string) ($l->xpath('cbc:Note')[0] ?? '');
                $desc = (string) ($l->xpath('cac:Item/cbc:Description')[0] ?? 'Servicio');
                $cant = (string) $l->xpath('cbc:InvoicedQuantity')[0];
                $sub = (float) $l->xpath('cbc:LineExtensionAmount')[0];
                $pct = $l->xpath('cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:Percent')[0] ?? null;
                $lineas[] = [
                    'descripcion' => $nota && $nota !== $desc ? "$desc · $nota" : $desc,
                    'codigo' => (string) ($l->xpath('cac:Item/cac:StandardItemIdentification/cbc:ID')[0] ?? ''),
                    'unidad' => (string) ($l->xpath('cbc:InvoicedQuantity')[0]['unitCode'] ?? '94'),
                    'cantidad' => (float) $cant, 'precio' => (float) ($l->xpath('cac:Price/cbc:PriceAmount')[0] ?? $sub),
                    'iva' => $pct === null ? null : (float) $pct, 'subtotal' => $sub,
                    'iva_valor' => (float) ($l->xpath('cac:TaxTotal/cbc:TaxAmount')[0] ?? 0),
                ];
            }
            $iva = 0.0;
            foreach ($x->xpath('/*/cac:TaxTotal/cbc:TaxAmount') as $t) {
                $iva += (float) $t;
            }
            $fecha = (string) $x->xpath('/*/cbc:IssueDate')[0];
            $doc = Document::create([
                'tipo' => (string) $x->xpath('/*/cbc:InvoiceTypeCode')[0], 'origen' => 'xubio',
                'ambiente' => (string) $x->xpath('/*/cbc:ProfileExecutionID')[0] === '2' ? 'habilitacion' : 'produccion',
                'prefijo' => $m[1] ?? '', 'numero' => (int) ($m[2] ?? 0), 'numero_completo' => $id,
                'fecha' => $fecha, 'hora' => (string) $x->xpath('/*/cbc:IssueTime')[0],
                'vencimiento' => (string) ($x->xpath('/*/cbc:DueDate')[0] ?? '') ?: null,
                'contact_id' => $contacto->id,
                'forma_pago' => (string) ($x->xpath('/*/cac:PaymentMeans/cbc:ID')[0] ?? '1'),
                'medio_pago' => (string) ($x->xpath('/*/cac:PaymentMeans/cbc:PaymentMeansCode')[0] ?? '10'),
                'nota' => (string) ($x->xpath('/*/cbc:Note')[0] ?? '') ?: null,
                'lineas' => $lineas,
                'subtotal' => (float) $x->xpath('/*/cac:LegalMonetaryTotal/cbc:LineExtensionAmount')[0],
                'base' => (float) ($x->xpath('/*/cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount')[0] ?? 0),
                'iva' => $iva,
                'total' => (float) $x->xpath('/*/cac:LegalMonetaryTotal/cbc:PayableAmount')[0],
                'estado' => 'aceptado', 'cufe' => (string) $x->xpath('/*/cbc:UUID')[0],
                'dian_estado' => '00', 'dian_mensaje' => 'Validada por la DIAN (emitida con Xubio, importada)',
                'created_at' => $fecha.' 12:00:00', 'updated_at' => now(),
            ]);
            file_put_contents($doc->xmlPath(), $x->asXML());
            $n++;
        }
        $this->info("Facturas importadas desde XML: $n");
    }

    /** Facturas del listado Excel que no tienen XML (sin CUFE o no descargadas). */
    private function facturasExcel(array $files): void
    {
        $n = 0;
        $sinCufe = [];
        foreach ($files as $f) {
            foreach ($this->xlsx($f) as $r) {
                $g = fn ($k) => $this->campo($r, $k);
                $id = str_replace(['-', ' '], '', $g('Comprobante'));
                if ($id === '' || Document::where('numero_completo', $id)->exists()) {
                    continue;
                }
                preg_match('/^([A-Za-z]*)(\d+)$/', $id, $m);
                $contacto = $this->contactoNombre($g('Cliente'));
                $sub = (float) $g('Subtotal');
                $imp = (float) $g('Impuestos');
                $fecha = is_numeric($g('Fecha')) ? Carbon::create(1899, 12, 30)->addDays((int) $g('Fecha'))->toDateString() : substr($g('Fecha'), 0, 10);
                $conCufe = strtolower($g('CUFE')) === 'si';
                $conCufe || $sinCufe[] = $id;
                Document::create([
                    'tipo' => str_contains(strtolower($g('Tipo')), 'cr') ? '91' : '01', 'origen' => 'xubio', 'ambiente' => 'produccion',
                    'prefijo' => $m[1] ?? '', 'numero' => (int) ($m[2] ?? 0), 'numero_completo' => $id,
                    'fecha' => $fecha, 'hora' => '00:00:00-05:00', 'contact_id' => $contacto->id,
                    'forma_pago' => '1', 'medio_pago' => '10',
                    'nota' => trim(($g('Observaciones') ?: '').' Importada del listado de Xubio; sin XML.'),
                    'lineas' => [['descripcion' => 'Servicios (importado de Xubio)', 'codigo' => null, 'unidad' => '94', 'cantidad' => 1.0, 'precio' => $sub, 'iva' => $imp > 0 ? round($imp / $sub * 100) : null, 'subtotal' => $sub, 'iva_valor' => $imp]],
                    'subtotal' => $sub, 'base' => $imp > 0 ? $sub : 0, 'iva' => $imp, 'total' => (float) ($g('Total COP') ?: $g('Total')),
                    'estado' => $conCufe ? 'aceptado' : 'historico',
                    'dian_mensaje' => $conCufe ? 'Validada por la DIAN según Xubio; XML no disponible' : 'Sin CUFE en Xubio (no validada por la DIAN)',
                    'created_at' => $fecha.' 12:00:00', 'updated_at' => now(),
                ]);
                $n++;
            }
        }
        $this->info("Facturas importadas desde Excel (sin XML): $n".($sinCufe ? ' · sin CUFE: '.implode(', ', $sinCufe) : ''));
    }

    private function contactoXml(SimpleXMLElement $x): Contact
    {
        $p = $x->xpath('/*/cac:AccountingCustomerParty/cac:Party')[0];
        $id = $p->xpath('cac:PartyTaxScheme/cbc:CompanyID')[0];
        $tipo = (string) $id['schemeName'] ?: '13';
        $numero = preg_replace('/[^0-9A-Za-z]/', '', (string) $id);
        $pais = (string) ($p->xpath('cac:PhysicalLocation/cac:Address/cac:Country/cbc:IdentificationCode')[0] ?? '') ?: (in_array($tipo, ['42', '50', '41']) ? 'ZZ' : 'CO');
        $mun = (string) ($p->xpath('cac:PhysicalLocation/cac:Address/cbc:ID')[0] ?? '');

        return Contact::firstOrCreate(['tipo_documento' => $tipo, 'numero' => $numero], [
            'dv' => $tipo === '31' ? ((string) $id['schemeID'] !== '' ? (string) $id['schemeID'] : Catalog::dv($numero)) : null,
            'nombre' => (string) ($p->xpath('cac:PartyTaxScheme/cbc:RegistrationName')[0] ?? $p->xpath('cac:PartyName/cbc:Name')[0]),
            'tipo_persona' => (string) ($x->xpath('/*/cac:AccountingCustomerParty/cbc:AdditionalAccountID')[0] ?? '1'),
            'regimen' => (string) ($p->xpath('cac:PartyTaxScheme/cac:TaxScheme/cbc:ID')[0] ?? 'ZZ') === '01' ? '48' : '49',
            'responsabilidades' => (string) ($p->xpath('cac:PartyTaxScheme/cbc:TaxLevelCode')[0] ?? 'R-99-PN') ?: 'R-99-PN',
            'direccion' => (string) ($p->xpath('cac:PhysicalLocation/cac:Address/cac:AddressLine/cbc:Line')[0] ?? '') ?: null,
            'pais' => $pais === 'CO' ? 'CO' : ($pais === 'ZZ' ? 'US' : $pais),
            'municipio' => $pais === 'CO' && isset(Catalog::municipios()[$mun]) ? $mun : ($pais === 'CO' ? '68001' : null),
            'ciudad' => $pais === 'CO' ? null : ((string) ($p->xpath('cac:PhysicalLocation/cac:Address/cbc:CityName')[0] ?? '') ?: null),
            'telefono' => (string) ($p->xpath('cac:Contact/cbc:Telephone')[0] ?? '') ?: null,
            'email' => (string) ($p->xpath('cac:Contact/cbc:ElectronicMail')[0] ?? '') ?: null,
        ]);
    }

    private function contactoNombre(string $nombre): Contact
    {
        $k = $this->norm($nombre);
        foreach (Contact::all() as $c) {
            $n = $this->norm($c->nombre);
            if ($n === $k || str_starts_with($n, $k) || str_starts_with($k, $n)) {
                return $c;
            }
        }

        return Contact::firstOrCreate(['tipo_documento' => '13', 'numero' => '222222222222'], [
            'nombre' => 'Consumidor final', 'tipo_persona' => '2', 'regimen' => '49', 'responsabilidades' => 'R-99-PN', 'pais' => 'CO', 'municipio' => Company::get()->municipio,
        ]);
    }

    /** Extrae la factura (Invoice) embebida en un AttachedDocument, o el propio XML si ya es una factura. */
    private function factura(string $path): SimpleXMLElement
    {
        $s = file_get_contents($path);
        if (preg_match('/<cbc:Description><!\[CDATA\[(.*?)\]\]><\/cbc:Description>/s', $s, $m)) {
            $s = $m[1];
        }
        $x = simplexml_load_string(trim($s)); // ojo: un SimpleXMLElement cuyos hijos llevan prefijo evalúa como false
        if ($x === false) {
            throw new \RuntimeException("XML ilegible: $path");
        }
        $x->registerXPathNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $x->registerXPathNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');

        return $x;
    }

    private function municipio(string $localidad, string $provincia): ?string
    {
        $l = $this->norm($localidad);
        $p = $this->norm($provincia);
        if ($l === '' && $p === 'BOGOTA') {
            return '11001';
        }
        if ($l === '') {
            return null;
        }
        foreach (Catalog::municipios() as $codigo => $m) {
            if ($this->norm($m['m']) === $l && ($p === '' || str_starts_with($this->norm($m['d']), substr($p, 0, 6)))) {
                return $codigo;
            }
        }

        return $p === 'BOGOTA' ? '11001' : null;
    }

    private function norm(string $s): string
    {
        $s = iconv('UTF-8', 'ASCII//TRANSLIT', $s) ?: $s;

        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $s));
    }

    /** Valor de una columna por nombre exacto o prefijo (Xubio abrevia cabeceras). */
    private function campo(array $fila, string $clave): string
    {
        if (isset($fila[$clave])) {
            return trim((string) $fila[$clave]);
        }
        foreach ($fila as $k => $v) {
            if (str_starts_with($k, $clave)) {
                return trim((string) $v);
            }
        }

        return '';
    }

    /** Primera hoja de un .xlsx como filas asociativas (cabecera = fila 1). Sin dependencias. */
    private function xlsx(string $path): array
    {
        $z = new ZipArchive;
        $z->open($path);
        $ss = [];
        if ($s = $z->getFromName('xl/sharedStrings.xml')) {
            foreach (simplexml_load_string($s)->si as $si) {
                $ss[] = implode('', array_map('strval', $si->xpath('.//*[local-name()="t"]')));
            }
        }
        $sheet = simplexml_load_string($z->getFromName('xl/worksheets/sheet1.xml'));
        $z->close();
        $rows = [];
        foreach ($sheet->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $v = (string) $c->v;
                if ((string) $c['t'] === 's') {
                    $v = $ss[(int) $v] ?? '';
                } elseif ((string) $c['t'] === 'inlineStr') {
                    $v = implode('', array_map('strval', $c->xpath('.//*[local-name()="t"]')));
                }
                $cells[$this->col((string) $c['r'])] = $v;
            }
            $cells && $rows[] = $cells;
        }
        $head = array_shift($rows) ?? [];
        $out = [];
        foreach ($rows as $r) {
            $a = [];
            foreach ($head as $i => $name) {
                $a[$name] = $r[$i] ?? '';
            }
            $out[] = $a;
        }

        return $out;
    }

    private function col(string $ref): int
    {
        $n = 0;
        foreach (str_split(preg_replace('/\d/', '', $ref)) as $ch) {
            $n = $n * 26 + ord($ch) - 64;
        }

        return $n;
    }
}
