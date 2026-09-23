# Guía paso a paso — dejar habilitado MARKET29 Facturación

Léela en orden. Cada paso dice **qué haces tú**, **qué obtienes** y **dónde lo pones**. Los pasos 1 y 2 son trámites externos y son los que tardan; empieza por ellos hoy.

> Cómo funciona en una frase: tu sistema genera un XML por cada factura, lo **firma** con un certificado a tu nombre, lo **envía** a la DIAN identificándose con un **Software ID + PIN** que registraste, y la DIAN lo acepta o rechaza al instante. Para que la DIAN te deje hacerlo en serio, primero debes pasar un **set de pruebas** en su ambiente de habilitación.

---

## Paso 0 · Arrancar el sistema (5 min)

1. Entra a https://factura.market29.dev (o en local: `bin/dev` → http://localhost:8000) con `deryanjmonsalve@gmail.com` y la contraseña que te entregué al desplegar.
3. Menú de usuario (abajo a la izquierda) → **Configuración de cuenta → Contraseña**: pon una contraseña larga. Cuando uses el túnel, ese login es lo único entre internet y tus facturas.

✅ Obtienes: el sistema corriendo en tu Mac.

---

## Paso 1 · Comprar el certificado de firma digital (1–2 días, ~$120.000–190.000 COP/año)

Sin esto no se puede firmar nada, ni siquiera las pruebas.

1. Entra a una entidad acreditada: **GSE** (gse.com.co), **Certicámara**, **Andes SCD**, **Camerfirma**, **FIMA Digital** o **GarKeM** (esta última entrega en 4–8 h hábiles, $190.000).
2. Pide exactamente: **"Certificado de firma digital para facturación electrónica DIAN, persona natural, formato archivo .p12/.pfx, vigencia 1 año"**. No pidas token físico ni "firma en la nube".
3. Te pedirán: cédula (foto/PDF) y RUT actualizado. Si fueras persona jurídica, además Cámara de Comercio (< 30 días).
4. Te llega por correo un archivo `.p12` (o `.pfx`) y una contraseña.

Dónde lo pones:
- El archivo → `insumos/certificado.p12` (renómbralo así).
- La contraseña → en `.env`: `DIAN_CERT_PASSWORD=la-contraseña`.
- Verifica en Terminal: `/opt/homebrew/bin/php artisan dian:cert`. Si dice "cifrado legado", el mismo comando lo convierte solo.

✅ Obtienes: en Panel/DIAN el check "Certificado de firma" en verde, con la fecha de vencimiento. Apunta esa fecha: hay que renovarlo cada año.

---

## Paso 2 · Registrar tu software propio en la DIAN (15 min)

Fuente: *Guía de Habilitación* oficial de la DIAN (láminas 7–12). Ojo: hay **dos portales** con la misma pantalla de acceso; el registro del software y el set de pruebas se hacen en el de **habilitación**, no en el de producción.

1. Entra al portal de **habilitación**: https://catalogo-vpfe-hab.dian.gov.co/User/Login
2. Acceso. Como persona natural tienes dos formas válidas; prueba en este orden:
   - **Empresa**: tipo de documento **NIT**, número **1098675163** (sin el dígito 6); representante legal: **Cédula de ciudadanía**, número **1098675163** (tú mismo).
   - Si esa te rechaza, **Persona**: Cédula de ciudadanía, 1098675163.
   El código de acceso llega al correo registrado en el RUT.
3. Menú de la izquierda: **Registro y habilitación → Documentos electrónicos**. (En la guía de 2019 esto se llamaba "Participantes → Facturador"; el portal actual lo renombró.) Se abre la lista de documentos electrónicos: pulsa **Factura electrónica**. Verás tu ficha de facturador y el botón **Configurar modos de operación**. Si en vez de la ficha te pide registrarte, pulsa **Registrar** primero (es el registro en el ambiente de pruebas; no afecta tu estado real).
4. En "Seleccione el modo de operación" elige **Software propio**. Nombre empresa proveedora: `DERYAN JOAN MONSALVE BARAJAS`; nombre del software: `MARKET29 Facturacion`; **PIN**: 5 dígitos que inventas tú y apuntas. Pulsa **Adicionar**. Tu modo actual de Xubio (proveedor tecnológico) puede seguir ahí; la DIAN dice que "podrán convivir varias opciones", aunque las pruebas se hacen "un software a la vez".
5. En la tabla **"Listado de modos de operación asociados"** aparece la fila de tu software con las columnas **Id** (el *Software ID*), **Pin** y, en *Rangos de prueba / Acciones*, el **Set de pruebas** con su **Identificador del set de pruebas** (*TestSetId*). Copia los tres.

Dónde los pones: en `insumos/dian.txt` (no va a git) con este formato, y me avisas; los instalo en el servidor:
```
DIAN_SOFTWARE_ID=
DIAN_SOFTWARE_PIN=
DIAN_TEST_SET_ID=
```
O directamente en `/var/www/factura.market29.dev/.env` y luego `php artisan optimize`.

✅ Obtienes: los checks "Software ID", "PIN" y "Test Set ID" en verde en Configuración → DIAN.

## Paso 3 · Datos de tu empresa desde el RUT (10 min)

Configuración → **Empresa**. Todo sale del RUT (descárgalo actualizado en MUISCA si tiene más de un año):

| Campo en el sistema | Casilla del RUT |
|---|---|
| NIT | 5 (sin el dígito de verificación; el sistema lo calcula) |
| Tipo de persona | Natural (tú) |
| Razón social / nombre | 31–35 (tu nombre completo tal como aparece) |
| Nombre comercial | 36 (si está vacío, pon MARKET29) |
| Régimen | 53: si aparece "48 - Impuesto sobre las ventas - IVA" eres **Responsable de IVA (48)**; si aparece "49 - No responsable de IVA" eres **No responsable (49)** |
| Responsabilidades fiscales | 53: marca las que aparezcan (O-13, O-15, O-23, O-47). Si solo dice "49" o ninguna, marca **R-99-PN** |
| Dirección, municipio, teléfono, correo | 38–44 |
| CIIU | 46 (actividad principal, ej. 6201) |

Importante: si eres **No responsable de IVA**, tus facturas van sin IVA (deja los productos como "Excluido"). Si eres responsable, ponles 19 %.

✅ Obtienes: check "Datos de la empresa" en verde. Al guardar, cualquier documento de prueba anterior se puede regenerar con el botón **Regenerar XML**.

---

## Paso 4 · Pasar el set de pruebas (30–60 min, se puede repetir)

Configuración → **DIAN**. Todos los checks deben estar en verde y el ambiente debe decir **HABILITACIÓN**.

1. La Guía de Habilitación de 2019 habla de 60/20/20, pero en la práctica (22-09-2026) la DIAN marcó el set de pruebas de este software como **Aceptado con la primera factura validada** y rechazó las siguientes con "Set de prueba … se encuentra Aceptado". Envía de a pocas; el sistema se detiene solo cuando la DIAN avisa. Si además vas a usar documento soporte, en el portal agrega ese "documento electrónico" al modo de operación y aparece su propio set.
2. Ajusta las cantidades en la tarjeta **Set de pruebas** y pulsa **Ejecutar set de pruebas**. El sistema genera documentos ficticios (cliente "Cliente de Prueba"), los firma y los envía uno a uno; verás el log en pantalla.
3. La DIAN procesa en segundo plano. Espera 1–2 minutos y pulsa **Consultar N pendiente(s)**. Los estados cambian a **Aceptado** o **Rechazado**.
4. Si hay rechazos: abre el documento, lee el mensaje (suele decir qué campo falla, casi siempre datos de la empresa), corrige en Configuración → Empresa, vuelve al documento → **Regenerar XML** → **Enviar a la DIAN**. Repite hasta que los aceptados alcancen las cantidades exigidas.
5. En el portal DIAN, sección **Set de pruebas**, verás el avance y al completarse el estado del modo de operación pasa a **Habilitado**. A veces tarda unas horas en reflejarse.

Errores típicos y qué significan:
- *"La DIAN rechazó la llamada … certificado"* → el `.p12` no es de una CA acreditada, está vencido o la contraseña es incorrecta.
- *"Regla: FAD06 … CUFE"* → avísame; es un cálculo del sistema.
- *"Regla: FAJ… / ZA…"* sobre TaxLevelCode o responsabilidades → revisa régimen/responsabilidades de la empresa o del contacto.
- *"Documento procesado anteriormente"* → ya estaba aceptado; el sistema lo marca como aceptado.

✅ Obtienes: modo "Software propio" en estado **Habilitado** en el portal.

---

## Paso 5 · Numeración de producción (1 día)

Xubio factura con un prefijo que la DIAN ya asoció a su software; necesitas una resolución con **otro prefijo** para el tuyo.

1. MUISCA (https://muisca.dian.gov.co) → **Numeración de facturación → Solicitar autorización de numeración**. Tipo: **Factura electrónica de venta**. Prefijo sugerido: `M29`. Rango: `1` a `5000` (ajusta). Vigencia: 24 meses. Sale al día, sin costo, y te llega un PDF (guárdalo en `insumos/resolucion.pdf`).
2. Si usarás documento soporte, en la misma pantalla pide otra numeración tipo **Documento soporte en adquisiciones efectuadas a no obligados a facturar**, prefijo `DS`.
3. Vuelve al portal de **producción** (https://catalogo-vpfe.dian.gov.co) → **Configuración → Gestionar Asociación de Prefijos**: Proveedor–Software `MARKET29 Facturacion`, Prefijo `M29` → **Agregar**. La resolución puede tardar **hasta ~20 horas** en aparecer en ese desplegable (así fue el 22–23 de septiembre de 2026). **No** hay que inhabilitar ni desasociar el rango de Xubio (MK): conviven. No toques la ✖ de la fila de Xubio.
4. En el sistema, `.env`: `DIAN_ENV=produccion` y reinicia `bin/dev`. Luego Configuración → **Resoluciones → Consultar rangos en DIAN** → en la fila de tu prefijo pulsa **Usar** → guarda (queda con número, rango, vigencia y clave técnica automáticamente).
5. En Resoluciones crea también, en ambiente **Producción**: Nota crédito prefijo `NC`, Nota débito prefijo `ND`, y si aplica Documento soporte `DS` (con su resolución) y Nota de ajuste `NDS`. Las notas no necesitan resolución DIAN.

✅ Obtienes: el sistema en **PRODUCCIÓN** con numeración real. Todo lo que emitas desde ahora tiene validez fiscal.

---

## Paso 6 · Correo a clientes (ya configurado)

Los correos salen por el relé SMTP de **Brevo** como `hola@market29.dev` (credenciales en el `.env` del servidor). Además, **cada factura aceptada por la DIAN en producción llega automáticamente a hola@market29.dev** con su ZIP (XML + PDF) como archivo propio, y cuando se la envías a un cliente con *Enviar por correo*, hola@market29.dev va en copia oculta. Probado el 22-09-2026.

## Paso 7 · Uso diario

- **Contactos**: crea el cliente con NIT o cédula, régimen y correo (a ese correo va la factura).
- **Productos**: tus servicios con precio e IVA (excluido si no eres responsable).
- **Nueva factura** → elige cliente, agrega productos → **Generar y firmar** → en la vista del documento **Enviar a la DIAN** (respuesta inmediata en producción) → **Enviar por correo** → PDF/XML cuando los necesites.
- **Corregir una factura aceptada**: no se edita; se hace **Nota crédito** (anulación total o parcial) desde la misma vista y, si hace falta, una factura nueva.
- **Documento soporte**: cuando le pagas a alguien que no factura (freelancers). Crea al proveedor como contacto y emite el documento soporte igual que una factura.
- **Rechazos**: corrige, **Regenerar XML**, reenviar. Un documento rechazado no existe para la DIAN.

---

## Paso 8 · El sistema vive en tu servidor: https://factura.market29.dev

Ya no dependes del Mac ni del túnel. La app corre en tu servidor (2.25.209.150, el mismo del Club Unión) bajo nginx + PHP 8.3, con el histórico de Xubio cargado.

**DNS (una sola vez):** en el panel DNS de `market29.dev` crea un registro:

| Tipo | Nombre | Valor | Proxy |
|---|---|---|---|
| A | `factura` | `2.25.209.150` | Desactivado (nube gris) si usas Cloudflare |

En cuanto el DNS apunte, el servidor solo emite el certificado HTTPS (Let's Encrypt) y activa la redirección; no tienes que hacer nada más. Si prefieres proxy de Cloudflare (nube naranja), hazlo después de que exista el certificado y pon SSL en modo *Full (strict)*.

**Certificado y secretos en el servidor:** el `.p12` va a `/var/www/factura.market29.dev/insumos/certificado.p12` y los `DIAN_*`, `DIAN_CERT_PASSWORD` y `MAIL_*` a `/var/www/factura.market29.dev/.env` (por SSH: `ssh deryan@2.25.209.150`). Tras editar el `.env`: `cd /var/www/factura.market29.dev && php artisan optimize`.

**Actualizar la app** (cuando cambiemos código): desde el Mac, `bin/deploy`. Con `bin/deploy --datos` también sube la base de datos local (solo la primera vez; después la base que manda es la del servidor).

**Respaldo del servidor:** `database/database.sqlite` y `storage/app/dian/` dentro de `/var/www/factura.market29.dev/`.

## Paso 9 · Respaldo (importante: son tus soportes contables)

Copia periódicamente estas dos cosas (iCloud, disco externo, lo que uses):
- `database/database.sqlite` (toda la información)
- `storage/app/dian/` (los XML firmados y las respuestas de la DIAN)

La DIAN exige conservar los documentos electrónicos mientras la declaración no esté en firme (en la práctica, 5 años).

---

## Paso 10 · Renovaciones anuales

- Certificado de firma: vence el **2028-09-21** (Camerfirma, comprado por 2 años vía FirmaPass). Renovar en agosto de 2028 y volver a cargarlo con `php artisan dian:cert`.
- Resolución de numeración: vence según su vigencia o cuando se agote el rango; el sistema avisa cuando falte poco.

---

## Paso 11 · Histórico de Xubio (ya importado)

Ya están en el sistema los 34 clientes y las 41 facturas de Xubio (29 validadas con CUFE y 12 sin CUFE marcadas como *Histórico*; esas 12 son todas a clientes del exterior). Aparecen en el panel y en Documentos con la etiqueta `xubio`; se pueden ver, descargar en PDF y usar como referencia para notas crédito, pero no se reenvían a la DIAN.

Si emites algo más en Xubio antes de cancelarlo: descarga los XML/Excel nuevos a `insumos/xubio/` y ejecuta `/opt/homebrew/bin/php artisan xubio:importar` (solo agrega lo que falte).

## Paso 11b · Facturar en dólares, euros u otra moneda

La DIAN exige que el XML vaya en pesos (Res. 000042/2020, art. 73), así que el sistema hace esto: en la factura eliges la moneda (USD, EUR…) y digitas la **tasa de cambio** (pesos por 1 USD, la que pactaste o la TRM del día en banrep.gov.co); los precios los escribes en esa moneda. El sistema convierte a pesos para el XML y el CUFE, y el PDF muestra las dos columnas (USD y COP) con la tasa. Las notas crédito/débito heredan la moneda y la tasa de la factura.

## Paso 11c · Desde el celular

Abre https://factura.market29.dev, inicia sesión y "Agregar a pantalla de inicio" (Safari: compartir → Añadir a inicio; Chrome: menú → Instalar app). Queda con ícono propio y a pantalla completa.

## Paso 12 · Cancelar Xubio

Solo cuando: (a) el portal diga **Habilitado** para tu software, (b) hayas emitido al menos una factura real aceptada desde este sistema, (c) hayas descargado de Xubio todos los XML/PDF históricos, y (d) importado el histórico aquí. Luego en el portal DIAN puedes dejar o retirar el modo de operación de Xubio; no afecta lo ya facturado.

---

## Paso 13 · Bot de Telegram con Claude (facturar escribiendo)

Le escribes al bot en lenguaje natural ("factúrale a Henry 200 dólares por ajustes de gestorpro", "créame el cliente Tiendas Aura SAS, NIT 901234567, Bucaramanga, facturas@aura.co"). Claude busca o crea el cliente, consulta la TRM si es en dólares y te muestra un **resumen armado por el sistema** con dos botones. **Nada llega a la DIAN hasta que pulses "Emitir y enviar"**; entonces se firma, se envía a la DIAN, se le manda por correo al cliente (copia a hola@market29.dev) y el bot te devuelve el PDF.

Solo tu chat puede usarlo: cualquier otra persona que encuentre el bot solo recibe "Este bot es privado".

### Lo que haces tú (10 minutos)

1. **Crear el bot con BotFather.** En Telegram abre **@BotFather** (el de la palomita azul) → `/newbot` → nombre: `MARKET29 Facturación` → usuario: uno libre que termine en `bot`, p. ej. `market29_facturacion_bot`. BotFather te da un **token** (algo como `123456789:AAH…`). Ese token es la llave del bot: no lo compartas.
   - Recomendado en BotFather: `/setjoingroups` → *Disable* (que nadie lo meta en grupos) y `/setuserpic` con el logo (`public/icon-512.png` del proyecto).
2. **Crear la llave de Claude.** En https://console.anthropic.com → *Billing*: carga crédito (mínimo USD 5) → *API Keys* → *Create Key* con nombre `market29-facturacion` → copia la llave (`sk-ant-…`; solo se muestra una vez).
3. Pon ambos en `insumos/telegram.txt` (esa carpeta no va a git) y avísame:
```
TELEGRAM_BOT_TOKEN=
ANTHROPIC_API_KEY=
```

### Lo que hago yo

Instalo las llaves en el servidor con un secreto propio para el webhook, conecto el bot (`php artisan telegram:configurar`), tú le escribes `/start`, el bot te responde con tu *chat id* y lo autorizo. Desde ahí, a facturar.

### Costo

Usa Claude Opus 5. Cada factura conversada son unas pocas llamadas: del orden de **USD 0,10–0,20 por factura** (1–2 dólares al mes con 10 facturas). Lo ves en *Usage* de la consola de Anthropic.

### Comandos

- `/nuevo`: olvida la conversación y empieza de cero (útil si se confunde).
- `/ayuda`: ejemplos.
- Los borradores vencen a los 30 minutos; un borrador se emite una sola vez aunque pulses el botón dos veces.

---

### Lista corta (marca conforme avances)

- [ ] Paso 0 — sistema corriendo, contraseña cambiada
- [x] Paso 1 — certificado Camerfirma (vía FirmaPass) cargado en el servidor, vigente hasta 2028-09-21
- [x] Paso 2 — Software ID / PIN / Test Set ID instalados → checklist 5/5
- [x] Paso 3 — empresa con datos del RUT (tomados del XML validado de Xubio)
- [x] Paso 4 — set de pruebas **aceptado por la DIAN el 22-09-2026** (SETP990000000) → confirmar en el portal que "Software propio" figura habilitado
- [x] Paso 5 — resolución M29 nº 18764115989641 (1–5.000, hasta 2028-09-22) asociada al software el 23-09-2026; servidor en **producción**; NC y ND creadas
- [x] Paso 6 — correo por Brevo configurado y probado (22-09-2026)
- [ ] Paso 9 — respaldo programado
- [x] Paso 11 — histórico de Xubio importado
- [ ] Paso 13 — bot de Telegram: token de BotFather y llave de Anthropic en `insumos/telegram.txt`
