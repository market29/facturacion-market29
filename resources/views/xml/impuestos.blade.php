@if($tot['gravado'])
<cac:TaxTotal>
<cbc:TaxAmount currencyID="COP">{{ $tot['iva'] }}</cbc:TaxAmount>
@foreach($tot['tarifas'] as $tarifa => $t)
<cac:TaxSubtotal>
<cbc:TaxableAmount currencyID="COP">{{ $t['base'] }}</cbc:TaxableAmount>
<cbc:TaxAmount currencyID="COP">{{ $t['iva'] }}</cbc:TaxAmount>
<cac:TaxCategory><cbc:Percent>{{ $tarifa }}</cbc:Percent><cac:TaxScheme><cbc:ID>01</cbc:ID><cbc:Name>IVA</cbc:Name></cac:TaxScheme></cac:TaxCategory>
</cac:TaxSubtotal>
@endforeach
</cac:TaxTotal>
@endif
<cac:{{ $totales }}>
<cbc:LineExtensionAmount currencyID="COP">{{ $tot['subtotal'] }}</cbc:LineExtensionAmount>
<cbc:TaxExclusiveAmount currencyID="COP">{{ $tot['base'] }}</cbc:TaxExclusiveAmount>
<cbc:TaxInclusiveAmount currencyID="COP">{{ $tot['total'] }}</cbc:TaxInclusiveAmount>
<cbc:AllowanceTotalAmount currencyID="COP">0.00</cbc:AllowanceTotalAmount>
<cbc:ChargeTotalAmount currencyID="COP">0.00</cbc:ChargeTotalAmount>
<cbc:PayableAmount currencyID="COP">{{ $tot['total'] }}</cbc:PayableAmount>
</cac:{{ $totales }}>
