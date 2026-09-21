<cbc:ID>{{ $p['municipio'] }}</cbc:ID>
<cbc:CityName>{{ $p['ciudad'] }}</cbc:CityName>
<cbc:CountrySubentity>{{ $p['departamento'] }}</cbc:CountrySubentity>
<cbc:CountrySubentityCode>{{ $p['departamento_codigo'] }}</cbc:CountrySubentityCode>
<cac:AddressLine><cbc:Line>{{ $p['direccion'] }}</cbc:Line></cac:AddressLine>
<cac:Country><cbc:IdentificationCode>{{ $p['pais'] }}</cbc:IdentificationCode><cbc:Name languageID="es">{{ $p['pais_nombre'] }}</cbc:Name></cac:Country>
