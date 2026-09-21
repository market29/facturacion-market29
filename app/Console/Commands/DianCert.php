<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/** Convierte un .p12 con cifrado legado (RC2/3DES, típico de las CA colombianas) a uno que OpenSSL 3 abre. */
class DianCert extends Command
{
    protected $signature = 'dian:cert';

    protected $description = 'Verifica el certificado .p12 y lo re-exporta si usa cifrado legado';

    public function handle(): int
    {
        $path = config('dian.cert_path');
        $pass = (string) config('dian.cert_password');
        if (! is_file($path)) {
            $this->error("No existe $path");

            return 1;
        }
        if (openssl_pkcs12_read(file_get_contents($path), $c, $pass)) {
            $i = openssl_x509_parse($c['cert']);
            $this->info('Certificado OK: '.($i['subject']['CN'] ?? '').' · vence '.date('Y-m-d', $i['validTo_time_t']));

            return 0;
        }
        $this->warn('OpenSSL no abre el .p12 (cifrado legado). Re-exportando…');
        copy($path, $path.'.original');
        $sh = 'openssl pkcs12 -in "$IN" -legacy -nodes -passin env:P | openssl pkcs12 -export -out "$IN" -passout env:P';
        $p = Process::fromShellCommandline($sh, null, ['IN' => $path, 'P' => $pass]);
        $p->run();
        if (! $p->isSuccessful() || ! openssl_pkcs12_read(file_get_contents($path), $c, $pass)) {
            copy($path.'.original', $path);
            $this->error('Falló la conversión: '.$p->getErrorOutput().' ¿Contraseña correcta?');

            return 1;
        }
        $this->info('Convertido. Copia original en '.$path.'.original');

        return 0;
    }
}
