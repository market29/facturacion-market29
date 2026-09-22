<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Verifica el certificado .p12 y, si usa cifrado legado (RC2/3DES, lo habitual en las CA
 * colombianas), lo re-exporta con algoritmos que OpenSSL 3 sí abre.
 */
class DianCert extends Command
{
    protected $signature = 'dian:cert {--force : Re-exporta aunque PHP ya pueda abrirlo}';

    protected $description = 'Verifica el certificado .p12 y lo convierte si usa cifrado legado';

    public function handle(): int
    {
        $path = (string) config('dian.cert_path');
        $pass = (string) config('dian.cert_password');

        if (! is_file($path)) {
            $this->error("No existe $path");

            return 1;
        }
        if ($pass === '') {
            $this->error('Falta DIAN_CERT_PASSWORD en el .env');

            return 1;
        }

        if (openssl_pkcs12_read(file_get_contents($path), $certs, $pass) && ! $this->option('force')) {
            $this->detalle($certs);

            return 0;
        }

        // ¿Es la contraseña o el cifrado? OpenSSL con -legacy lo dice sin ambigüedad.
        if (! $this->openssl(['pkcs12', '-in', $path, '-legacy', '-noout', '-passin', 'env:P'], $pass, $error)) {
            $this->error('OpenSSL tampoco lo abre con -legacy: la contraseña no corresponde a este archivo.');
            $this->line(trim($error));

            return 1;
        }

        $this->warn('Cifrado legado (RC2/3DES): PHP no lo soporta. Re-exportando…');

        $pem = $this->temporal('pem');
        $nuevo = $this->temporal('p12');

        try {
            // Paso 1: extraer clave y cadena a un PEM sin cifrar (temporal, permisos 600).
            if (! $this->openssl(['pkcs12', '-in', $path, '-legacy', '-nodes', '-out', $pem, '-passin', 'env:P'], $pass, $error)) {
                $this->error('No se pudo extraer el contenido: '.trim($error));

                return 1;
            }

            // Paso 2: volver a empaquetar con cifrado moderno. Nunca sobre el archivo de origen.
            if (! $this->openssl(['pkcs12', '-export', '-in', $pem, '-out', $nuevo, '-passout', 'env:P'], $pass, $error)) {
                $this->error('No se pudo re-exportar: '.trim($error));

                return 1;
            }

            // Paso 3: comprobar que PHP sí lo abre ANTES de tocar el original.
            if (! openssl_pkcs12_read(file_get_contents($nuevo), $certs, $pass)) {
                $this->error('El archivo convertido sigue sin abrirse: '.openssl_error_string());

                return 1;
            }
            if (empty($certs['pkey']) || empty($certs['cert'])) {
                $this->error('El archivo convertido quedó sin clave privada o sin certificado.');

                return 1;
            }

            copy($path, $path.'.original');
            rename($nuevo, $path);
            chmod($path, 0600);

            $this->info('Convertido. Copia del original en '.basename($path).'.original');
            $this->detalle($certs);

            return 0;
        } finally {
            foreach ([$pem, $nuevo] as $f) {
                is_file($f) && unlink($f);
            }
        }
    }

    /** Ejecuta openssl sin shell (sin problemas de comillas) y con la contraseña por entorno, no por argumentos. */
    private function openssl(array $args, string $pass, ?string &$error = null): bool
    {
        $p = new Process(['openssl', ...$args], null, ['P' => $pass]);
        $p->run();
        $error = $p->getErrorOutput() ?: $p->getOutput();

        return $p->isSuccessful();
    }

    private function temporal(string $ext): string
    {
        $f = tempnam(sys_get_temp_dir(), 'dian-').'.'.$ext;
        touch($f);
        chmod($f, 0600); // contiene la clave privada sin cifrar

        return $f;
    }

    private function detalle(array $certs): void
    {
        $i = openssl_x509_parse($certs['cert']);
        $this->info('Certificado OK: '.($i['subject']['CN'] ?? '—'));
        $this->line('  NIT/serie:  '.($i['subject']['serialNumber'] ?? $i['subject']['OU'] ?? '—'));
        $this->line('  Emisor:     '.($i['issuer']['CN'] ?? '—'));
        $this->line('  Vigencia:   '.date('Y-m-d', $i['validFrom_time_t']).' → '.date('Y-m-d', $i['validTo_time_t']));
        $dias = (int) floor(($i['validTo_time_t'] - time()) / 86400);
        $this->line('  Le quedan:  '.$dias.' días');
        $this->line('  Cadena:     '.(count($certs['extracerts'] ?? []) + 1).' certificados');

        if ($dias < 0) {
            $this->error('  ¡VENCIDO! La DIAN rechazará las firmas.');
        } elseif ($dias < 30) {
            $this->warn('  Vence pronto: renuévalo antes de esa fecha.');
        }
    }
}
