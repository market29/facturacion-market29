{!! '<?xml version="1.0" encoding="UTF-8" standalone="no"?>' !!}
<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2" xmlns:ext="urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2" xmlns:sts="http://www.dian.gov.co/contratos/facturaelectronica/v1/Structures" xmlns:xades="http://uri.etsi.org/01903/v1.3.2#" xmlns:xades141="http://uri.etsi.org/01903/v1.4.1#" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2 http://docs.oasis-open.org/ubl/os-UBL-2.1/xsd/maindoc/UBL-Invoice-2.1.xsd">
<ext:UBLExtensions>
<ext:UBLExtension><ext:ExtensionContent><sts:DianExtensions>
<sts:InvoiceControl>
<sts:InvoiceAuthorization>{{ $res->numero }}</sts:InvoiceAuthorization>
<sts:AuthorizationPeriod><cbc:StartDate>{{ $res->fecha_desde?->toDateString() }}</cbc:StartDate><cbc:EndDate>{{ $res->fecha_hasta?->toDateString() }}</cbc:EndDate></sts:AuthorizationPeriod>
<sts:AuthorizedInvoices><sts:Prefix>{{ $res->prefijo }}</sts:Prefix><sts:From>{{ $res->desde }}</sts:From><sts:To>{{ $res->hasta }}</sts:To></sts:AuthorizedInvoices>
</sts:InvoiceControl>
@include('xml.software')
</sts:DianExtensions></ext:ExtensionContent></ext:UBLExtension>
<ext:UBLExtension><ext:ExtensionContent/></ext:UBLExtension>
</ext:UBLExtensions>
<cbc:UBLVersionID>UBL 2.1</cbc:UBLVersionID>
<cbc:CustomizationID>10</cbc:CustomizationID>
<cbc:ProfileID>{{ $d->tipo === '05' ? 'DIAN 2.1: documento soporte en adquisiciones efectuadas a no obligados a facturar.' : 'DIAN 2.1: Factura Electrónica de Venta' }}</cbc:ProfileID>
<cbc:ProfileExecutionID>{{ $cfg['profile'] }}</cbc:ProfileExecutionID>
<cbc:ID>{{ $d->numero_completo }}</cbc:ID>
<cbc:UUID schemeID="{{ $cfg['profile'] }}" schemeName="{{ $d->tipo === '05' ? 'CUDS-SHA384' : 'CUFE-SHA384' }}">PENDIENTE</cbc:UUID>
<cbc:IssueDate>{{ $d->fecha->toDateString() }}</cbc:IssueDate>
<cbc:IssueTime>{{ $d->hora }}</cbc:IssueTime>
@if($d->vencimiento)
<cbc:DueDate>{{ $d->vencimiento->toDateString() }}</cbc:DueDate>
@endif
<cbc:InvoiceTypeCode>{{ $d->tipo }}</cbc:InvoiceTypeCode>
@if($notaXml)
<cbc:Note>{{ $notaXml }}</cbc:Note>
@endif
<cbc:DocumentCurrencyCode listAgencyID="6" listAgencyName="United Nations Economic Commission for Europe" listID="ISO 4217 Alpha">COP</cbc:DocumentCurrencyCode>
<cbc:LineCountNumeric>{{ count($lineas) }}</cbc:LineCountNumeric>
<cac:AccountingSupplierParty>
@include('xml.party', ['p' => $emisor])
</cac:AccountingSupplierParty>
<cac:AccountingCustomerParty>
@include('xml.party', ['p' => $receptor, 'identificacion' => true])
</cac:AccountingCustomerParty>
<cac:PaymentMeans>
<cbc:ID>{{ $d->forma_pago }}</cbc:ID>
<cbc:PaymentMeansCode>{{ $d->medio_pago }}</cbc:PaymentMeansCode>
@if($d->vencimiento)
<cbc:PaymentDueDate>{{ $d->vencimiento->toDateString() }}</cbc:PaymentDueDate>
@endif
<cbc:PaymentID>1</cbc:PaymentID>
</cac:PaymentMeans>
@include('xml.impuestos', ['totales' => 'LegalMonetaryTotal'])
@include('xml.lineas', ['linea' => 'InvoiceLine', 'cantidad' => 'InvoicedQuantity'])
</Invoice>
