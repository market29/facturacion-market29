<?php

namespace App\Dian;

use App\Models\Company;
use Lopezsoft\UBL21dian\Templates\SOAP\GetNumberingRange;
use Lopezsoft\UBL21dian\Templates\SOAP\GetStatus;
use Lopezsoft\UBL21dian\Templates\SOAP\GetStatusZip;
use Lopezsoft\UBL21dian\Templates\SOAP\SendBillSync;
use Lopezsoft\UBL21dian\Templates\SOAP\SendTestSetAsync;
use Lopezsoft\UBL21dian\XAdES\SignAttachedDocument;
use Lopezsoft\UBL21dian\XAdES\SignCreditNote;
use Lopezsoft\UBL21dian\XAdES\SignDebitNote;
use Lopezsoft\UBL21dian\XAdES\SignDocumentSupport;
use Lopezsoft\UBL21dian\XAdES\SignInvoice;
use RuntimeException;
use SimpleXMLElement;

/** Firma XAdES y web services de la DIAN (envuelve lopezsoft/ubl21dian). */
class Dian
{
    public static function ambiente(): string
    {
        return config('dian.env') === 'produccion' ? 'produccion' : 'habilitacion';
    }

    /** ProfileExecutionID: 1 producción, 2 habilitación. */
    public static function profile(): string
    {
        return self::ambiente() === 'produccion' ? '1' : '2';
    }

    public static function wsdl(): string
    {
        return self::ambiente() === 'produccion'
            ? 'https://vpfe.dian.gov.co/WcfDianCustomerServices.svc?wsdl'
            : 'https://vpfe-hab.dian.gov.co/WcfDianCustomerServices.svc?wsdl';
    }

    public static function certificado(): array
    {
        $path = (string) config('dian.cert_path');
        if (! is_file($path)) {
            return ['ok' => false, 'mensaje' => 'No existe '.str_replace(base_path().'/', '', $path)];
        }
        if (! openssl_pkcs12_read(file_get_contents($path), $c, (string) config('dian.cert_password'))) {
            return ['ok' => false, 'mensaje' => 'No se pudo abrir el .p12: contraseña incorrecta o cifrado legado (ejecuta: php artisan dian:cert)'];
        }
        $info = openssl_x509_parse($c['cert']);

        return ['ok' => true, 'mensaje' => $info['subject']['CN'] ?? 'Certificado', 'vence' => date('Y-m-d', $info['validTo_time_t'])];
    }

    public static function checklist(): array
    {
        $cert = self::certificado();
        $empresa = Company::query()->first();

        return [
            ['clave' => 'Certificado de firma', 'ok' => $cert['ok'], 'detalle' => $cert['mensaje'].(isset($cert['vence']) ? " · vence {$cert['vence']}" : '')],
            ['clave' => 'Software ID', 'ok' => (bool) config('dian.software_id'), 'detalle' => config('dian.software_id') ? substr(config('dian.software_id'), 0, 8).'…' : 'Falta DIAN_SOFTWARE_ID en .env'],
            ['clave' => 'PIN', 'ok' => (bool) config('dian.pin'), 'detalle' => config('dian.pin') ? '•••••' : 'Falta DIAN_SOFTWARE_PIN en .env'],
            ['clave' => 'Test Set ID', 'ok' => self::ambiente() === 'produccion' || (bool) config('dian.test_set_id'), 'detalle' => self::ambiente() === 'produccion' ? 'No aplica en producción' : (config('dian.test_set_id') ? substr(config('dian.test_set_id'), 0, 8).'…' : 'Falta DIAN_TEST_SET_ID en .env')],
            ['clave' => 'Datos de la empresa', 'ok' => $empresa && $empresa->nit !== '000000000', 'detalle' => $empresa && $empresa->nit !== '000000000' ? "{$empresa->razon_social} · NIT {$empresa->nit}-{$empresa->dv}" : 'Completa Configuración → Empresa con los datos del RUT'],
        ];
    }

    /** Firma un XML UBL. Devuelve [xml firmado, UUID (CUFE/CUDE/CUDS), texto del QR]. */
    public static function firmar(string $xml, string $tipo, ?string $claveTecnica = null): array
    {
        if ($tipo === '01' && ! $claveTecnica) {
            throw new RuntimeException('La resolución de factura no tiene clave técnica; sin ella el CUFE es inválido.');
        }
        $class = match ($tipo) {
            '01' => SignInvoice::class,
            '91' => SignCreditNote::class,
            '92' => SignDebitNote::class,
            '05', '95' => SignDocumentSupport::class,
            'AD' => SignAttachedDocument::class,
        };
        $s = new $class(config('dian.cert_path'), config('dian.cert_password'));
        $s->softwareID = config('dian.software_id');
        $s->pin = config('dian.pin');
        if ($tipo === '01') {
            $s->technicalKey = $claveTecnica;
        }
        $s->sign($xml);

        return $tipo === 'AD' ? [$s->xml, null, null] : [$s->xml, $s->getUUID(), $s->getQRData()];
    }

    private static function soap(string $class)
    {
        $t = new $class(config('dian.cert_path'), config('dian.cert_password'));
        $t->To = self::wsdl();

        return $t;
    }

    /** Pruebas: responde en lugar de la DIAN (recibe la plantilla SOAP, devuelve el sobre de respuesta). */
    public static ?\Closure $falso = null;

    /** Ejecuta la llamada SOAP y convierte los faults de la DIAN en mensajes legibles. */
    private static function llamar($template): string
    {
        if (self::$falso) {
            return (self::$falso)($template);
        }
        try {
            return $template->signToSend()->getResponse();
        } catch (\Throwable $e) {
            $m = $e->getMessage();
            if (preg_match('/<s:Text[^>]*>([^<]+)<\/s:Text>|<faultstring>([^<]+)</', $m, $f)) {
                $razon = $f[1] ?: ($f[2] ?? '');
                throw new RuntimeException("La DIAN rechazó la llamada: {$razon}. Causas típicas: certificado no emitido por una CA acreditada o vencido, Software ID / Test Set ID incorrectos, o el software no está registrado en este ambiente.");
            }
            throw new RuntimeException(strip_tags(mb_substr($m, 0, 600)));
        }
    }

    public static function enviarSet(string $zip, string $contenidoB64): array
    {
        $t = self::soap(SendTestSetAsync::class);
        $t->fileName = $zip;
        $t->contentFile = $contenidoB64;
        $t->testSetId = config('dian.test_set_id') ?: throw new RuntimeException('Falta DIAN_TEST_SET_ID en .env');

        return self::parse(self::llamar($t));
    }

    public static function enviarSync(string $zip, string $contenidoB64): array
    {
        $t = self::soap(SendBillSync::class);
        $t->fileName = $zip;
        $t->contentFile = $contenidoB64;

        return self::parse(self::llamar($t));
    }

    public static function estadoZip(string $trackId): array
    {
        $t = self::soap(GetStatusZip::class);
        $t->trackId = $trackId;

        return self::parse(self::llamar($t));
    }

    /** Lo que la DIAN tiene de un documento, por su CUFE/CUDE (veredicto y ApplicationResponse). */
    public static function estado(string $clave): array
    {
        $t = self::soap(GetStatus::class);
        $t->trackId = $clave;

        return self::parse(self::llamar($t));
    }

    /** Rangos de numeración autorizados que la DIAN tiene asociados al software. */
    public static function rangos(): array
    {
        $c = Company::get();
        $t = self::soap(GetNumberingRange::class);
        $t->accountCode = $c->nit;
        $t->accountCodeT = $c->nit;
        $t->softwareCode = config('dian.software_id');
        $x = self::limpiar(self::llamar($t));
        $out = [];
        foreach ($x->xpath('//NumberRangeResponse') as $r) {
            $out[] = [
                'numero' => (string) $r->ResolutionNumber, 'fecha' => (string) $r->ResolutionDate, 'prefijo' => (string) $r->Prefix,
                'desde' => (string) $r->FromNumber, 'hasta' => (string) $r->ToNumber,
                'fecha_desde' => (string) $r->ValidDateFrom, 'fecha_hasta' => (string) $r->ValidDateTo, 'clave_tecnica' => (string) $r->TechnicalKey,
            ];
        }

        return $out;
    }

    /** SOAP sin prefijos de namespace para leerlo con SimpleXML. */
    private static function limpiar(string $soap): SimpleXMLElement
    {
        $xml = preg_replace('/(<\/?)[\w-]+:/', '$1', $soap);
        $xml = preg_replace('/\sxmlns(:[\w-]+)?="[^"]*"/', '', $xml);
        $x = @simplexml_load_string($xml);
        if ($x === false) {
            throw new RuntimeException('Respuesta DIAN ilegible: '.substr(strip_tags($soap), 0, 300));
        }
        if ($f = $x->xpath('//faultstring')[0] ?? null) {
            throw new RuntimeException('DIAN: '.$f);
        }

        return $x;
    }

    /** Normaliza SendBillSync / SendTestSetAsync / GetStatusZip a un arreglo plano. */
    public static function parse(string $soap): array
    {
        $x = self::limpiar($soap);
        $r = $x->xpath('//DianResponse')[0] ?? $x->xpath('//*[StatusCode]')[0] ?? null;
        $errores = [];
        foreach (($r ?? $x)->xpath('.//ErrorMessage/string') as $e) {
            $errores[] = (string) $e;
        }
        foreach ($x->xpath('//ProcessedMessage') as $e) {
            $errores[] = (string) $e;
        }
        $track = (string) ($x->xpath('//ZipKey')[0] ?? '');
        $codigo = $r ? (string) $r->StatusCode : '';
        $mensaje = $r ? trim((string) $r->StatusDescription.' '.(string) $r->StatusMessage) : '';

        return [
            'track_id' => $track,
            'codigo' => $codigo,
            'valido' => ($r && (string) $r->IsValid === 'true') || str_contains(strtolower($mensaje.implode(' ', $errores)), 'procesado anteriormente'),
            'mensaje' => $mensaje,
            'errores' => array_values(array_unique(array_filter($errores))),
            'cufe' => $r ? (string) $r->XmlDocumentKey : '',
            'respuesta' => $r ? (string) $r->XmlBase64Bytes : '',
            'pendiente' => $r === null && ! $errores && ! $track,
        ];
    }
}
