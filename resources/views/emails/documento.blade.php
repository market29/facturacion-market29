<!DOCTYPE html>
<html lang="es">
<body style="font-family: -apple-system, Segoe UI, Roboto, sans-serif; background: #f6f6fa; padding: 24px; color: #111115">
<div style="max-width: 560px; margin: 0 auto; background: #fff; border-radius: 12px; padding: 28px; border: 1px solid #e9ebef">
    <div style="font-size: 20px; font-weight: 700">{{ $empresa->nombre_comercial ?: $empresa->razon_social }}<span style="color: #eb2258"> _</span></div>
    <p style="margin-top: 20px">Hola {{ $doc->contact->nombre }},</p>
    <p>Adjuntamos la <b>{{ strtolower($doc->tipo_nombre) }} {{ $doc->numero_completo }}</b> del {{ $doc->fecha->toDateString() }} por <b>${{ number_format($doc->total, 0, ',', '.') }} COP</b>, validada por la DIAN.</p>
    <p>El archivo ZIP contiene el XML (AttachedDocument) y la representación gráfica en PDF.</p>
    @if($doc->nota)<p style="color: #717182">{{ $doc->nota }}</p>@endif
    <p style="margin-top: 24px; font-size: 12px; color: #717182">{{ $empresa->razon_social }} · NIT {{ $empresa->nit }}-{{ $empresa->dv }} · {{ $empresa->email }} · {{ $empresa->telefono }}</p>
</div>
</body>
</html>
