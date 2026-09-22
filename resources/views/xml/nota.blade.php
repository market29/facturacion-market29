@php
    $credito = $d->tipo !== '92';
    $raiz = $credito ? 'CreditNote' : 'DebitNote';
    $perfil = match ($d->tipo) {
        '91' => 'DIAN 2.1: Nota Crédito de Factura Electrónica de Venta',
        '92' => 'DIAN 2.1: Nota Débito de Factura Electrónica de Venta',
        '95' => 'DIAN 2.1: Nota de ajuste al documento soporte en adquisiciones efectuadas a sujetos no obligados a expedir factura o documento equivalente.',
    };
@endphp
{!! '<?xml version="1.0" encoding="UTF-8" standalone="no"?>' !!}
<{{ $raiz }} xmlns="urn:oasis:names:specification:ubl:schema:xsd:{{ $raiz }}-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2" xmlns:ext="urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2" xmlns:sts="http://www.dian.gov.co/contratos/facturaelectronica/v1/Structures" xmlns:xades="http://uri.etsi.org/01903/v1.3.2#" xmlns:xades141="http://uri.etsi.org/01903/v1.4.1#" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="urn:oasis:names:specification:ubl:schema:xsd:{{ $raiz }}-2 http://docs.oasis-open.org/ubl/os-UBL-2.1/xsd/maindoc/UBL-{{ $raiz }}-2.1.xsd">
<ext:UBLExtensions>
<ext:UBLExtension><ext:ExtensionContent><sts:DianExtensions>
@include('xml.software')
</sts:DianExtensions></ext:ExtensionContent></ext:UBLExtension>
<ext:UBLExtension><ext:ExtensionContent/></ext:UBLExtension>
</ext:UBLExtensions>
<cbc:UBLVersionID>UBL 2.1</cbc:UBLVersionID>
<cbc:CustomizationID>{{ $credito ? '20' : '30' }}</cbc:CustomizationID>
<cbc:ProfileID>{{ $perfil }}</cbc:ProfileID>
<cbc:ProfileExecutionID>{{ $cfg['profile'] }}</cbc:ProfileExecutionID>
<cbc:ID>{{ $d->numero_completo }}</cbc:ID>
<cbc:UUID schemeID="{{ $cfg['profile'] }}" schemeName="CUDE-SHA384">PENDIENTE</cbc:UUID>
<cbc:IssueDate>{{ $d->fecha->toDateString() }}</cbc:IssueDate>
<cbc:IssueTime>{{ $d->hora }}</cbc:IssueTime>
@if($credito)
<cbc:CreditNoteTypeCode>{{ $d->tipo }}</cbc:CreditNoteTypeCode>
@endif
@if($notaXml)
<cbc:Note>{{ $notaXml }}</cbc:Note>
@endif
<cbc:DocumentCurrencyCode listAgencyID="6" listAgencyName="United Nations Economic Commission for Europe" listID="ISO 4217 Alpha">COP</cbc:DocumentCurrencyCode>
<cbc:LineCountNumeric>{{ count($lineas) }}</cbc:LineCountNumeric>
<cac:DiscrepancyResponse>
<cbc:ReferenceID>{{ $ref->numero_completo }}</cbc:ReferenceID>
<cbc:ResponseCode>{{ $d->concepto }}</cbc:ResponseCode>
<cbc:Description>{{ $concepto }}</cbc:Description>
</cac:DiscrepancyResponse>
<cac:BillingReference>
<cac:InvoiceDocumentReference>
<cbc:ID>{{ $ref->numero_completo }}</cbc:ID>
<cbc:UUID schemeName="{{ $ref->tipo === '05' ? 'CUDS-SHA384' : 'CUFE-SHA384' }}">{{ $ref->cufe }}</cbc:UUID>
<cbc:IssueDate>{{ $ref->fecha->toDateString() }}</cbc:IssueDate>
</cac:InvoiceDocumentReference>
</cac:BillingReference>
<cac:AccountingSupplierParty>
@include('xml.party', ['p' => $emisor])
</cac:AccountingSupplierParty>
<cac:AccountingCustomerParty>
@include('xml.party', ['p' => $receptor, 'identificacion' => true])
</cac:AccountingCustomerParty>
<cac:PaymentMeans>
<cbc:ID>{{ $d->forma_pago }}</cbc:ID>
<cbc:PaymentMeansCode>{{ $d->medio_pago }}</cbc:PaymentMeansCode>
<cbc:PaymentID>1</cbc:PaymentID>
</cac:PaymentMeans>
@include('xml.impuestos', ['totales' => $credito ? 'LegalMonetaryTotal' : 'RequestedMonetaryTotal'])
@include('xml.lineas', ['linea' => $credito ? 'CreditNoteLine' : 'DebitNoteLine', 'cantidad' => $credito ? 'CreditedQuantity' : 'DebitedQuantity'])
</{{ $raiz }}>
