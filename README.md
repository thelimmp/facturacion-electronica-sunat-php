# Facturación Electrónica SUNAT (UBL 2.1) — PHP 8+

Sistema moderno de **Facturación Electrónica para Perú (SUNAT UBL 2.1)** en **PHP 8+**, sin dependencias pesadas de terceros (usa **OpenSSL, DOMDocument, ZipArchive y cURL** nativos).

Genera **Facturas (`01`) y Boletas (`03`)**, calcula impuestos (**Gravado 18% / Exonerado / Inafecto**), soporta **Contado y Crédito con cuotas**, construye el **XML UBL 2.1**, aplica **firma digital XMLDSig (RSA-SHA1)** con certificado PKCS#12 (`.pfx`), empaqueta en `.ZIP`, envía por **SOAP `sendBill` a SUNAT Beta** (o **Modo Simulador local** offline), lee el **CDR**, y renderiza el comprobante imprimible en **A4 / Ticket 80mm con Código QR oficial SUNAT**.

---

## Arquitectura del Flujo CPE

```mermaid
flowchart LR
    UI["Frontend Moderno (Dark/Light)"] --> API["api/procesar.php"]
    API --> V["Validator (RUC/DNI/Series)"]
    V --> C["Calculator (IGV exacto)"]
    C --> X["UblXmlBuilder (UBL 2.1)"]
    X --> S["XmlSigner (XMLDSig RSA-SHA1)"]
    S --> Z["ZipArchive (.ZIP)"]
    Z --> M{"Modo"}
    M -->|"SUNAT Beta"| SB["SOAP sendBill (e-beta.sunat.gob.pe)"]
    M -->|"Simulador Local"| SIM["CDR Local válido"]
    SB --> CDR["CDR (R-*.XML / .ZIP)"]
    SIM --> CDR
    CDR --> P["comprobante.php (A4 / Ticket + QR SUNAT)"]
```

---

## Características Principales

- **Validación estricta SUNAT:** RUC (11 dígitos) obligatorio en Facturas (`F001–F999`), DNI (8 dígitos) / RUC / CE en Boletas (`B001–B999`), validación de suma de cuotas en ventas a crédito y correlativo automático por serie.
- **Cálculo exacto sin desfase de céntimos:** Gravado (`10` — IGV 18%), Exonerado (`20`), Inafecto (`30`), soporte **PEN** y **USD** (incluida moneda dinámica en cuotas `PaymentTerms`), y monto en letras (`AmountInWords`).
- **Firma digital XMLDSig nativa:** genera automáticamente un certificado autofirmado RSA-2048 (`.pfx`) si no existe uno configurado, firma el `<ext:ExtensionContent>`, extrae `DigestValue` y permite verificación criptográfica (`XmlSigner::verify()`).
- **Dos modos de envío:** **Simulador Local** (ideal para pruebas offline o demos) y **SUNAT Beta en vivo** (`e-beta.sunat.gob.pe`).
- **Representación impresa con QR SUNAT:** vista **A4** y **Ticket 80mm** con formato oficial `RUC|TIPO|SERIE|CORRELATIVO|IGV|TOTAL|FECHA|TIPODOC_CLI|NRODOC_CLI|HASH|`.
- **Seguridad reforzada:** cierre de *path traversal* en descargas/vista previa (`Validator::isValidDocumentFilename`), escape `htmlspecialchars()` contra XSS, `.env` sin secretos ni certificados versionados.
- **Interfaz moderna:** tema oscuro/claro, vista previa de totales en vivo, barra de progreso del pipeline UBL → Firma → ZIP → CDR, e historial con KPIs y filtros.

---

## Inicio Rápido

### Opción 1 — Con PHP (Laragon o PHP 8.1+ local)

```bash
php -S localhost:8080
```

Abre `http://localhost:8080`. *(No necesitas configurar certificados: el sistema crea uno de prueba autofirmado en `storage/certs/certificado_demo.pfx` la primera vez que firmas.)*

### Opción 2 — Con Docker Compose

```bash
cp .env.example .env   # opcional: personaliza RUC/razón social/modo
docker compose up --build
```

Abre `http://localhost:8080`.

---

## Endpoints API

| Método | Ruta | Descripción |
| --- | --- | --- |
| `GET` | `/api/health.php` | Estado del sistema, versión PHP y extensiones activas |
| `GET` | `/api/correlativo.php?tipo=01&serie=F001` | Siguiente correlativo disponible para esa serie |
| `POST` | `/api/procesar.php` | Valida, calcula, genera UBL 2.1, firma, comprime y envía (Simulado / Beta) |
| `GET` | `/api/historial.php` | Listado de comprobantes emitidos y KPIs |
| `GET` | `/api/descargar.php?tipo=xml\|zip\|cdr_xml\|cdr_zip&archivo=...` | Descarga segura (valida nombre de archivo) |
| `GET` | `/comprobante.php?xml=...&formato=a4\|ticket` | Vista imprimible A4 / Ticket 80mm con QR SUNAT |

---

## Pruebas y CI

```bash
php tests/run_tests.php
```

Verifica cálculos IGV exactos, conversión a letras, validaciones SUNAT, bloqueo de *path traversal*, XML UBL 2.1 (`PEN`/`USD`), generación de certificado PKCS#12, firma XMLDSig + verificación criptográfica y **detección de manipulación del XML**, envío end-to-end en modo simulador e incremento de correlativos.

---

## Correcciones Sobre la Versión Original (`cpe42`)

- Cerrado **Path Traversal** en `generar_pdf.php` y **XSS** al renderizar datos del XML sin `htmlspecialchars()`.
- Corregido `date('Y-m-d hh:mn')` → `date('Y-m-d H:i:s')` y manejo seguro de errores SOAP/cURL (timeouts y `libxml_use_internal_errors`).
- Corregida moneda fija `PEN` en `PaymentTerms` cuando el comprobante está en `USD`.
- Eliminados `display_errors=1` y stack traces crudos en respuestas JSON.
- Reemplazado certificado `.pfx` versionado por generación automática local + `.env.example`.
- Agregados **QR SUNAT**, **Ticket 80mm**, **Simulador Local**, **correlativo automático**, **Docker**, **tests PHP** y **CI**.

---

## Licencia

MIT License — ver [LICENSE](LICENSE).
