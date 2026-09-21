{!! '<?xml version="1.0" encoding="UTF-8" standalone="no"?>' !!}
<AttachedDocument xmlns="urn:oasis:names:specification:ubl:schema:xsd:AttachedDocument-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2" xmlns:ext="urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2" xmlns:xades="http://uri.etsi.org/01903/v1.3.2#" xmlns:xades141="http://uri.etsi.org/01903/v1.4.1#" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:schemaLocation="urn:oasis:names:specification:ubl:schema:xsd:AttachedDocument-2 http://docs.oasis-open.org/ubl/os-UBL-2.1/xsd/maindoc/UBL-AttachedDocument-2.1.xsd">
<ext:UBLExtensions>
<ext:UBLExtension><ext:ExtensionContent/></ext:UBLExtension>
<ext:UBLExtension><ext:ExtensionContent/></ext:UBLExtension>
</ext:UBLExtensions>
<cbc:UBLVersionID>UBL 2.1</cbc:UBLVersionID>
<cbc:CustomizationID>Documentos adjuntos</cbc:CustomizationID>
<cbc:ProfileID>DIAN 2.1</cbc:ProfileID>
<cbc:ProfileExecutionID>{{ $cfg['profile'] }}</cbc:ProfileExecutionID>
<cbc:ID>{{ $d->numero_completo }}</cbc:ID>
<cbc:IssueDate>{{ $d->fecha->toDateString() }}</cbc:IssueDate>
<cbc:IssueTime>{{ $d->hora }}</cbc:IssueTime>
<cbc:DocumentType>Contenedor de Factura Electrónica</cbc:DocumentType>
<cbc:ParentDocumentID>{{ $d->numero_completo }}</cbc:ParentDocumentID>
<cac:SenderParty>
<cac:PartyTaxScheme>
<cbc:RegistrationName>{{ $emisor['nombre'] }}</cbc:RegistrationName>
<cbc:CompanyID schemeAgencyID="195" schemeAgencyName="CO, DIAN (Dirección de Impuestos y Aduanas Nacionales)"@if($emisor['tipo_documento'] === '31') schemeID="{{ $emisor['dv'] }}"@endif schemeName="{{ $emisor['tipo_documento'] }}">{{ $emisor['numero'] }}</cbc:CompanyID>
<cbc:TaxLevelCode listName="{{ $emisor['regimen'] }}">{{ $emisor['responsabilidades'] }}</cbc:TaxLevelCode>
<cac:TaxScheme><cbc:ID>{{ $emisor['tributo'] }}</cbc:ID><cbc:Name>{{ $emisor['tributo'] === '01' ? 'IVA' : 'No aplica' }}</cbc:Name></cac:TaxScheme>
</cac:PartyTaxScheme>
</cac:SenderParty>
<cac:ReceiverParty>
<cac:PartyTaxScheme>
<cbc:RegistrationName>{{ $receptor['nombre'] }}</cbc:RegistrationName>
<cbc:CompanyID schemeAgencyID="195" schemeAgencyName="CO, DIAN (Dirección de Impuestos y Aduanas Nacionales)"@if($receptor['tipo_documento'] === '31') schemeID="{{ $receptor['dv'] }}"@endif schemeName="{{ $receptor['tipo_documento'] }}">{{ $receptor['numero'] }}</cbc:CompanyID>
<cbc:TaxLevelCode listName="{{ $receptor['regimen'] }}">{{ $receptor['responsabilidades'] }}</cbc:TaxLevelCode>
<cac:TaxScheme><cbc:ID>{{ $receptor['tributo'] }}</cbc:ID><cbc:Name>{{ $receptor['tributo'] === '01' ? 'IVA' : 'No aplica' }}</cbc:Name></cac:TaxScheme>
</cac:PartyTaxScheme>
</cac:ReceiverParty>
<cac:Attachment>
<cac:ExternalReference>
<cbc:MimeCode>text/xml</cbc:MimeCode>
<cbc:EncodingCode>UTF-8</cbc:EncodingCode>
<cbc:Description><![CDATA[{!! $xmlDoc !!}]]></cbc:Description>
</cac:ExternalReference>
</cac:Attachment>
<cac:ParentDocumentLineReference>
<cbc:LineID>1</cbc:LineID>
<cac:DocumentReference>
<cbc:ID>{{ $d->numero_completo }}</cbc:ID>
<cbc:UUID schemeName="{{ $d->tipo === '01' ? 'CUFE-SHA384' : ($d->tipo === '05' ? 'CUDS-SHA384' : 'CUDE-SHA384') }}">{{ $d->cufe }}</cbc:UUID>
<cbc:IssueDate>{{ $d->fecha->toDateString() }}</cbc:IssueDate>
<cbc:DocumentType>ApplicationResponse</cbc:DocumentType>
<cac:Attachment>
<cac:ExternalReference>
<cbc:MimeCode>text/xml</cbc:MimeCode>
<cbc:EncodingCode>UTF-8</cbc:EncodingCode>
<cbc:Description><![CDATA[{!! $xmlDian !!}]]></cbc:Description>
</cac:ExternalReference>
</cac:Attachment>
<cac:ResultOfVerification>
<cbc:ValidatorID>Unidad Especial Dirección de Impuestos y Aduanas Nacionales</cbc:ValidatorID>
<cbc:ValidationResultCode>02</cbc:ValidationResultCode>
<cbc:ValidationDate>{{ $validacion['fecha'] }}</cbc:ValidationDate>
<cbc:ValidationTime>{{ $validacion['hora'] }}</cbc:ValidationTime>
</cac:ResultOfVerification>
</cac:DocumentReference>
</cac:ParentDocumentLineReference>
</AttachedDocument>
