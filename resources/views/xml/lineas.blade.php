@foreach($lineas as $i => $l)
<cac:{{ $linea }}>
<cbc:ID>{{ $i + 1 }}</cbc:ID>
<cbc:{{ $cantidad }} unitCode="{{ $l['unidad'] }}">{{ $l['cantidad'] }}</cbc:{{ $cantidad }}>
<cbc:LineExtensionAmount currencyID="COP">{{ $l['subtotal'] }}</cbc:LineExtensionAmount>
@if($d->esSoporte())
<cac:InvoicePeriod><cbc:StartDate>{{ $d->fecha->toDateString() }}</cbc:StartDate><cbc:DescriptionCode>1</cbc:DescriptionCode><cbc:Description>Por operación</cbc:Description></cac:InvoicePeriod>
@endif
@if($l['iva'] !== null)
<cac:TaxTotal>
<cbc:TaxAmount currencyID="COP">{{ $l['iva_valor'] }}</cbc:TaxAmount>
<cac:TaxSubtotal>
<cbc:TaxableAmount currencyID="COP">{{ $l['subtotal'] }}</cbc:TaxableAmount>
<cbc:TaxAmount currencyID="COP">{{ $l['iva_valor'] }}</cbc:TaxAmount>
<cac:TaxCategory><cbc:Percent>{{ $l['iva'] }}</cbc:Percent><cac:TaxScheme><cbc:ID>01</cbc:ID><cbc:Name>IVA</cbc:Name></cac:TaxScheme></cac:TaxCategory>
</cac:TaxSubtotal>
</cac:TaxTotal>
@endif
<cac:Item>
<cbc:Description>{{ $l['descripcion'] }}</cbc:Description>
<cac:SellersItemIdentification><cbc:ID>{{ $l['codigo'] ?: $i + 1 }}</cbc:ID></cac:SellersItemIdentification>
<cac:StandardItemIdentification><cbc:ID schemeID="999" schemeName="Estándar de adopción del contribuyente">{{ $l['codigo'] ?: $i + 1 }}</cbc:ID></cac:StandardItemIdentification>
</cac:Item>
<cac:Price>
<cbc:PriceAmount currencyID="COP">{{ $l['precio'] }}</cbc:PriceAmount>
<cbc:BaseQuantity unitCode="{{ $l['unidad'] }}">1.00</cbc:BaseQuantity>
</cac:Price>
</cac:{{ $linea }}>
@endforeach
