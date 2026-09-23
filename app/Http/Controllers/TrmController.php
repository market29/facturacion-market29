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

    /** TRM vigente hoy. Los viernes ya se publica la del fin de semana: por eso se filtra por vigencia y no por la más reciente. */
    public static function actual(): ?array
    {
        $hoy = now()->toDateString();

        return Cache::remember("trm:$hoy", 6 * 3600, function () use ($hoy) {
            $r = Http::timeout(8)->get('https://www.datos.gov.co/resource/32sa-8pi3.json', [
                '$where' => "vigenciadesde <= '{$hoy}T00:00:00.000' AND vigenciahasta >= '{$hoy}T00:00:00.000'",
                '$limit' => 1,
            ])->json();

            return isset($r[0]['valor']) ? ['valor' => (float) $r[0]['valor'], 'vigencia' => substr($r[0]['vigenciadesde'], 0, 10).' a '.substr($r[0]['vigenciahasta'], 0, 10)] : null;
        });
    }
}
