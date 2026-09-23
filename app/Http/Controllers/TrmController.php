<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** TRM oficial (Superintendencia Financiera vía datos.gov.co), cacheada 6 h. */
class TrmController extends Controller
{
    public function __invoke()
    {
        $trm = self::actual();

        return $trm ? response()->json($trm) : response()->json(['error' => 'TRM no disponible; digítala manualmente.'], 503);
    }

    /** @return array{valor: float, vigencia: string}|null */
    public static function actual(): ?array
    {
        return Cache::remember('trm', 6 * 3600, function () {
            $r = Http::timeout(8)->get('https://www.datos.gov.co/resource/32sa-8pi3.json', ['$order' => 'vigenciadesde DESC', '$limit' => 1])->json();

            return isset($r[0]['valor']) ? ['valor' => (float) $r[0]['valor'], 'vigencia' => substr($r[0]['vigenciadesde'], 0, 10)] : null;
        });
    }
}
