<cbc:AdditionalAccountID>{{ $p['tipo_persona'] }}</cbc:AdditionalAccountID>
<cac:Party>
@if(($identificacion ?? false) && $p['tipo_persona'] === '2')
<cac:PartyIdentification><cbc:ID schemeName="{{ $p['tipo_documento'] }}">{{ $p['numero'] }}</cbc:ID></cac:PartyIdentification>
@endif
<cac:PartyName><cbc:Name>{{ $p['nombre_comercial'] ?: $p['nombre'] }}</cbc:Name></cac:PartyName>
@if($p['pais'] === 'CO')
<cac:PhysicalLocation><cac:Address>
@include('xml.direccion', ['p' => $p])
</cac:Address></cac:PhysicalLocation>
@endif
<cac:PartyTaxScheme>
<cbc:RegistrationName>{{ $p['nombre'] }}</cbc:RegistrationName>
<cbc:CompanyID schemeAgencyID="195" schemeAgencyName="CO, DIAN (Dirección de Impuestos y Aduanas Nacionales)"@if($p['tipo_documento'] === '31') schemeID="{{ $p['dv'] }}"@endif schemeName="{{ $p['tipo_documento'] }}">{{ $p['numero'] }}</cbc:CompanyID>
<cbc:TaxLevelCode listName="{{ $p['regimen'] }}">{{ $p['responsabilidades'] }}</cbc:TaxLevelCode>
@if($p['pais'] === 'CO')
<cac:RegistrationAddress>
@include('xml.direccion', ['p' => $p])
</cac:RegistrationAddress>
@endif
<cac:TaxScheme><cbc:ID>{{ $p['tributo'] }}</cbc:ID><cbc:Name>{{ $p['tributo'] === '01' ? 'IVA' : 'No aplica' }}</cbc:Name></cac:TaxScheme>
</cac:PartyTaxScheme>
<cac:PartyLegalEntity>
<cbc:RegistrationName>{{ $p['nombre'] }}</cbc:RegistrationName>
<cbc:CompanyID schemeAgencyID="195" schemeAgencyName="CO, DIAN (Dirección de Impuestos y Aduanas Nacionales)"@if($p['tipo_documento'] === '31') schemeID="{{ $p['dv'] }}"@endif schemeName="{{ $p['tipo_documento'] }}">{{ $p['numero'] }}</cbc:CompanyID>
@if($p['prefijo'])
<cac:CorporateRegistrationScheme><cbc:ID>{{ $p['prefijo'] }}</cbc:ID>@if($p['matricula'])<cbc:Name>{{ $p['matricula'] }}</cbc:Name>@endif</cac:CorporateRegistrationScheme>
@endif
</cac:PartyLegalEntity>
<cac:Contact><cbc:Telephone>{{ $p['telefono'] }}</cbc:Telephone><cbc:ElectronicMail>{{ $p['email'] }}</cbc:ElectronicMail></cac:Contact>
</cac:Party>
