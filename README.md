# MARKET29 Facturación electrónica

Facturación electrónica propia ante la DIAN (Colombia): factura de venta, notas crédito/débito, documento soporte y nota de ajuste. Laravel 12 + Inertia + React 19, SQLite, `lopezsoft/ubl21dian` para firma XAdES y web services.

## Producción

https://factura.market29.dev en `deryan@2.25.209.150:/var/www/factura.market29.dev` (nginx + php8.3-fpm, SQLite). Actualizar: `bin/deploy` (rsync + composer + optimize). Secretos DIAN/SMTP en el `.env` del servidor; certificado en `insumos/` del servidor.

## Arrancar en local

```bash
bin/dev        # http://localhost:8000  (usuario: ADMIN_EMAIL / ADMIN_PASSWORD del .env)
bin/tunnel     # opcional: URL pública temporal vía trycloudflare
```

Desarrollo con recarga en caliente: `composer run dev` (usa `/opt/homebrew/bin/php`; el alias `php` de MAMP está roto).

## Puesta en marcha (una vez)

1. Copia el certificado a `insumos/certificado.p12` y pon `DIAN_CERT_PASSWORD` en `.env`. Si OpenSSL no lo abre: `php artisan dian:cert`.
2. En el portal DIAN *Facturando Electrónicamente → Configurar modos de operación → Software propio* obtén `DIAN_SOFTWARE_ID`, `DIAN_SOFTWARE_PIN` y `DIAN_TEST_SET_ID` → `.env`.
3. Configuración → Empresa: datos del RUT.
4. Configuración → DIAN → *Ejecutar set de pruebas*. Cuando el portal marque el software como habilitado:
5. `DIAN_ENV=produccion`, crea las resoluciones de producción (botón *Consultar rangos en DIAN*) y factura.

## Dónde está cada cosa

- `app/Dian/Dian.php` — firma y SOAP (SendTestSetAsync, SendBillSync, GetStatusZip, GetNumberingRange).
- `app/Dian/Documents.php` — numerar → XML → firmar → enviar → PDF/correo.
- `resources/views/xml/*.blade.php` — plantillas UBL 2.1 (anexo técnico 1.9).
- `storage/app/dian/{ambiente}/` — XML firmados, ZIP enviados y respuestas de la DIAN.
- `app/Console/Commands/XubioImportar.php` — `php artisan xubio:importar` (histórico de Xubio desde `insumos/xubio/`).
- `resources/views/pdf/documento.blade.php` — representación gráfica (fuentes en `resources/fonts/`).
- `tests/Feature/FacturacionTest.php` — `php artisan test`.
