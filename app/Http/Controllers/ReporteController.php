<?php

namespace App\Http\Controllers;

use App\Reportes\Reporte;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ReporteController extends Controller
{
    public function __invoke(Request $r)
    {
        $meses = Reporte::meses();
        $mes = in_array($r->query('mes'), $meses, true) ? $r->query('mes') : Reporte::ultimoCerrado();

        return Inertia::render('reportes/index', ['meses' => $meses, 'mes' => $mes, 'cerrado' => Reporte::cerrado($mes), ...Reporte::mes($mes)]);
    }
}
