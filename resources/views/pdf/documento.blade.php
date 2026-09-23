@php
    $f = fn ($v) => '$ '.number_format((float) $v, 0, ',', '.');
    $n2 = fn ($v) => number_format((float) $v, 2, ',', '.');
    $titulo = mb_strtoupper($d->tipo_nombre);
    $medios = \App\Dian\Catalog::MEDIOS_PAGO;
    $unidades = \App\Dian\Catalog::UNIDADES;
    $regimen = \App\Dian\Catalog::REGIMEN;
    $idn = \App\Dian\Catalog::IDENTIFICACION;
    $t = $d->esSoporte() ? $emisor : $receptor;
    $fonts = resource_path('fonts');
    $ext = $moneda['extranjera'];
    $m = $moneda['codigo'];
    $prueba = $d->ambiente === 'habilitacion';
    $clave = $d->tipo === '01' ? 'CUFE' : ($d->tipo === '05' ? 'CUDS' : 'CUDE');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $d->numero_completo }}</title>
<style>
@if(is_file("$fonts/Outfit-SemiBold.ttf"))
@font-face { font-family: 'Outfit'; font-weight: bold; src: url('{{ $fonts }}/Outfit-SemiBold.ttf') format('truetype'); }
@endif
@if(is_file("$fonts/SpaceGrotesk-Regular.ttf"))
@font-face { font-family: 'Space Grotesk'; font-weight: normal; src: url('{{ $fonts }}/SpaceGrotesk-Regular.ttf') format('truetype'); }
@endif
@if(is_file("$fonts/SpaceGrotesk-SemiBold.ttf"))
@font-face { font-family: 'Space Grotesk'; font-weight: bold; src: url('{{ $fonts }}/SpaceGrotesk-SemiBold.ttf') format('truetype'); }
@endif
@if(is_file("$fonts/JetBrainsMono-Regular.ttf"))
@font-face { font-family: 'JetBrains Mono'; font-weight: normal; src: url('{{ $fonts }}/JetBrainsMono-Regular.ttf') format('truetype'); }
@endif
    @page { margin: 16mm 14mm 18mm; }
    body { font-family: 'Space Grotesk', 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #111115; margin: 0; line-height: 1.35; }
    .display { font-family: 'Outfit', 'DejaVu Sans', sans-serif; font-weight: bold; letter-spacing: -0.02em; }
    .mono { font-family: 'JetBrains Mono', 'DejaVu Sans Mono', monospace; }
    .eyebrow { font-family: 'JetBrains Mono', 'DejaVu Sans Mono', monospace; font-size: 7.5px; letter-spacing: 0.14em; text-transform: uppercase; color: #717182; }
    .muted { color: #717182; }
    .pink { color: #eb2258; }
    .r { text-align: right; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; }
    .rule { border-top: 1px solid #111115; }
    .rule-light { border-top: 1px solid #e0e2e8; }
    .items th { text-align: left; padding: 6px 6px 6px 0; border-bottom: 1.5px solid #111115; font-weight: normal; }
    .items td { padding: 7px 6px 7px 0; border-bottom: 1px solid #ececf0; }
    .tot td { padding: 3px 0 3px 12px; }
    .tag { display: inline-block; border: 1px solid #eb2258; color: #eb2258; padding: 2px 6px; font-size: 7.5px; letter-spacing: 0.12em; text-transform: uppercase; }
</style>
</head>
<body>
<table>
<tr>
    <td style="width: 55%">
        <div class="display" style="font-size: 22px">{{ $empresa['nombre_comercial'] ?: $empresa['nombre'] }}<span class="pink"> _</span></div>
        <div style="margin-top: 6px"><b>{{ $empresa['nombre'] }}</b> · NIT <span class="mono">{{ $empresa['numero'] }}-{{ $empresa['dv'] }}</span></div>
        <div class="muted">{{ $regimen[$empresa['regimen']] ?? '' }} · {{ $empresa['responsabilidades'] }}@if($empresa['ciiu']) · CIIU {{ $empresa['ciiu'] }}@endif</div>
        <div class="muted">{{ $empresa['direccion'] }} · {{ $empresa['ciudad'] }}, {{ $empresa['departamento'] }}</div>
        <div class="muted">{{ $empresa['telefono'] }} · {{ $empresa['email'] }}</div>
    </td>
    <td style="width: 45%" class="r">
        <div class="eyebrow">{{ $titulo }}</div>
        <div class="display pink" style="font-size: 26px; margin-top: 2px">{{ $d->numero_completo }}</div>
        <div style="margin-top: 6px">Emitida <b>{{ $d->fecha->toDateString() }}</b> <span class="mono">{{ $d->hora }}</span></div>
        @if($d->vencimiento)<div>Vence <b>{{ $d->vencimiento->toDateString() }}</b></div>@endif
        @if($ref)<div>Afecta a <b class="mono">{{ $ref->numero_completo }}</b> · {{ $concepto }}</div>@endif
        @if($prueba)<div style="margin-top: 6px"><span class="tag">Ambiente de pruebas · sin validez fiscal</span></div>@endif
    </td>
</tr>
</table>

@if($res?->numero)
<div class="eyebrow rule-light" style="margin-top: 10px; padding-top: 6px">Resolución DIAN {{ $res->numero }} del {{ $res->fecha_desde?->toDateString() }} · prefijo {{ $res->prefijo }} del {{ $res->desde }} al {{ $res->hasta }} · vigente hasta {{ $res->fecha_hasta?->toDateString() }}</div>
@endif

<table class="rule" style="margin-top: 12px">
<tr>
    <td style="width: 55%; padding: 10px 12px 0 0">
        <div class="eyebrow">{{ $d->esSoporte() ? 'Vendedor (no obligado a facturar)' : 'Cliente' }}</div>
        <div style="font-size: 12px; margin-top: 3px"><b>{{ $t['nombre'] }}</b></div>
        <div>{{ $idn[$t['tipo_documento']] ?? $t['tipo_documento'] }} <span class="mono" style="white-space: nowrap">{{ $t['numero'] }}@if($t['dv'])-{{ $t['dv'] }}@endif</span> · {{ $regimen[$t['regimen']] ?? '' }} · <span style="white-space: nowrap">{{ $t['responsabilidades'] }}</span></div>
        <div class="muted">{{ implode(' · ', array_filter([$t['direccion'] !== 'Sin dirección' ? $t['direccion'] : null, trim($t['ciudad'].($t['departamento'] ? ', '.$t['departamento'] : '')) ?: null, $t['pais'] !== 'CO' ? $t['pais_nombre'] : null])) }}</div>
        <div class="muted">{{ $t['telefono'] }} {{ $t['email'] }}</div>
    </td>
    <td style="width: 45%; padding: 10px 0 0 12px; border-left: 1px solid #e0e2e8">
        <div class="eyebrow">Condiciones</div>
        <table class="tot" style="margin-top: 3px">
            <tr><td class="muted" style="padding-left: 0">Forma de pago</td><td class="r"><b>{{ $d->forma_pago === '2' ? 'Crédito' : 'Contado' }}</b></td></tr>
            <tr><td class="muted" style="padding-left: 0">Medio de pago</td><td class="r"><b>{{ $medios[$d->medio_pago] ?? $d->medio_pago }}</b></td></tr>
            <tr><td class="muted" style="padding-left: 0">Moneda</td><td class="r"><b>COP</b>@if($ext) · pactada en <b>{{ $m }}</b>@endif</td></tr>
            @if($ext)<tr><td class="muted" style="padding-left: 0">Tasa de cambio</td><td class="r mono">{{ $n2($moneda['trm']) }} COP por 1 {{ $m }}</td></tr>@endif
        </table>
    </td>
</tr>
</table>

<table class="items" style="margin-top: 14px">
<thead>
<tr>
    <th class="eyebrow" style="width: 4%">#</th>
    <th class="eyebrow">Descripción</th>
    <th class="eyebrow r" style="width: 8%">Cant.</th>
    <th class="eyebrow" style="width: 9%">Unidad</th>
    <th class="eyebrow r" style="width: 15%">Precio {{ $ext ? $m : 'COP' }}</th>
    <th class="eyebrow r" style="width: 7%">IVA</th>
    <th class="eyebrow r" style="width: 16%">Total {{ $ext ? $m : 'COP' }}</th>
</tr>
</thead>
<tbody>
@foreach($lineas as $i => $l)
<tr>
    <td class="mono muted">{{ $i + 1 }}</td>
    <td>{{ $l['descripcion'] }}@if($l['codigo']) <span class="muted mono" style="font-size: 8px">{{ $l['codigo'] }}</span>@endif</td>
    <td class="r mono">{{ $n2($l['cantidad']) }}</td>
    <td class="muted">{{ $unidades[$l['unidad']] ?? $l['unidad'] }}</td>
    <td class="r mono">{{ $n2($ext ? $l['precio_moneda'] : $l['precio']) }}</td>
    <td class="r mono">{{ $l['iva'] === null ? 'Excl.' : number_format((float) $l['iva'], 0).'%' }}</td>
    <td class="r mono">{{ $n2($ext ? $l['subtotal_moneda'] : $l['subtotal']) }}</td>
</tr>
@endforeach
</tbody>
</table>

<table style="margin-top: 12px">
<tr>
    <td style="width: 52%; padding-right: 16px">
        @if($d->nota)<div class="eyebrow">Observaciones</div><div style="margin-top: 3px">{{ $d->nota }}</div>@endif
        @if($ext)<div class="muted" style="margin-top: 8px; font-size: 8.5px">Factura expresada en pesos colombianos (Resolución DIAN 000042 de 2020, art. 73). Los valores en {{ $m }} son los pactados con el cliente, convertidos a la tasa indicada.</div>@endif
    </td>
    <td style="width: 48%">
        <table class="tot">
            @if($ext)<tr><td></td><td class="eyebrow r">{{ $m }}</td><td class="eyebrow r">COP</td></tr>@endif
            <tr><td class="muted">Subtotal</td>@if($ext)<td class="r mono">{{ $n2($moneda['subtotal']) }}</td>@endif<td class="r mono">{{ $f($tot['subtotal']) }}</td></tr>
            @foreach($tot['tarifas'] as $tarifa => $tt)
            <tr><td class="muted">IVA {{ number_format((float) $tarifa, 0) }}% sobre {{ $f($tt['base']) }}</td>@if($ext)<td class="r mono">{{ $n2((float) $tt['iva'] / $moneda['trm']) }}</td>@endif<td class="r mono">{{ $f($tt['iva']) }}</td></tr>
            @endforeach
            @if(! $tot['gravado'])<tr><td class="muted">IVA</td>@if($ext)<td class="r mono">0,00</td>@endif<td class="r mono">$ 0</td></tr>@endif
            <tr>
                <td class="rule display" style="font-size: 13px; padding-top: 6px">TOTAL</td>
                @if($ext)<td class="rule r mono" style="font-size: 12px; padding-top: 6px">{{ $n2($moneda['total']) }}</td>@endif
                <td class="rule r display" style="font-size: 14px; padding-top: 6px">{{ $f($tot['total']) }}</td>
            </tr>
        </table>
    </td>
</tr>
</table>

<table style="margin-top: 18px" class="rule-light">
<tr>
    <td style="width: 96px; padding-top: 10px"><img src="{{ $qr }}" style="width: 86px; height: 86px" alt="QR"></td>
    <td style="padding: 10px 0 0 6px">
        <div class="eyebrow">{{ $clave }}</div>
        <div class="mono" style="font-size: 8px; word-break: break-all; margin-top: 2px">{{ $d->cufe ?: 'Sin '.$clave.' (documento histórico no validado por la DIAN)' }}</div>
        <div class="muted" style="font-size: 8px; margin-top: 6px; word-break: break-word">Representación gráfica de {{ strtolower($d->tipo_nombre) }} · {{ $d->origen === 'xubio' ? 'emitida con Xubio' : 'software propio de '.$empresa['nombre'].' (NIT '.$empresa['numero'].'-'.$empresa['dv'].')' }}@if($d->cufe) · verifícala con el QR o en catalogo-vpfe{{ $prueba ? '-hab' : '' }}.dian.gov.co @endif</div>
        @if($d->dian_estado === '00')<div class="muted" style="font-size: 8px">Validada por la DIAN.</div>@endif
    </td>
</tr>
</table>
</body>
</html>
