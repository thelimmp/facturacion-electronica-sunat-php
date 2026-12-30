# Facturación Electrónica SUNAT (UBL 2.1) — PHP 8+

[![CI](https://github.com/thelimmp/facturacion-electronica-sunat-php/actions/workflows/ci.yml/badge.svg)](https://github.com/thelimmp/facturacion-electronica-sunat-php/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=flat-square&logo=php&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?style=flat-square&logo=docker&logoColor=white)
![SUNAT](https://img.shields.io/badge/SUNAT-UBL%202.1%20XMLDSig-0EA5E9?style=flat-square)
![Licencia: MIT](https://img.shields.io/badge/Licencia-MIT-10B981?style=flat-square)

Sistema de **Facturación Electrónica para Perú (SUNAT UBL 2.1)** en **PHP 8+** sin dependencias pesadas de terceros (usa **OpenSSL, DOMDocument, ZipArchive y cURL** nativos). Genera **Facturas (`01`) y Boletas (`03`)**, aplica **firma digital XMLDSig (RSA-SHA1)** con certificado `.pfx`, envía por **SOAP `sendBill` a SUNAT Beta** (o **Simulador Local** offline), lee el **CDR** y renderiza el comprobante imprimible en **A4 / Ticket 80mm con QR oficial SUNAT**.

## Características principales

- **Validación estricta SUNAT:** RUC (11 dígitos) obligatorio en Facturas (`F001–F999`), DNI/RUC/CE en Boletas (`B001–B999`), validación de cuotas en ventas a crédito y correlativo automático por serie.
- **Cálculo exacto sin desfase de céntimos:** Gravado (`10` — IGV 18%), Exonerado (`20`), Inafecto (`30`), soporte **PEN** y **USD** (incluida moneda dinámica en cuotas `PaymentTerms`) y monto en letras.
- **Firma digital XMLDSig nativa:** genera automáticamente un certificado autofirmado RSA-2048 (`.pfx`) local si no existe uno configurado, firma `<ext:ExtensionContent>`, extrae `DigestValue` y verifica integridad (`XmlSigner::verify()`).
- **Doble modo de envío:** **Simulador Local** (demos y pruebas offline) y **SUNAT Beta en vivo** (`e-beta.sunat.gob.pe`).
- **Impresión A4 / Ticket 80mm con QR SUNAT:** formato oficial `RUC|TIPO|SERIE|CORRELATIVO|IGV|TOTAL|FECHA|TIPODOC_CLI|NRODOC_CLI|HASH|`.
- **Seguridad reforzada:** bloqueo de *path traversal* (`Validator::isValidDocumentFilename`), escape `htmlspecialchars()` contra XSS y `.env.example` sin secretos ni certificados versionados.
- **Interfaz moderna:** tema oscuro/claro, presets en 1 clic, totales en vivo, barra de progreso del pipeline e historial con KPIs y filtros.

## Arquitectura del flujo CPE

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

## Endpoints API

| Método | Ruta | Descripción |
| :--- | :--- | :--- |
| `GET` | `/api/health.php` | Estado del sistema, versión PHP y extensiones activas |
| `GET` | `/api/correlativo.php?tipo=01&serie=F001` | Siguiente correlativo disponible para la serie |
| `POST` | `/api/procesar.php` | Valida, calcula, genera UBL 2.1, firma, comprime y envía (Simulado / Beta) |
| `GET` | `/api/historial.php` | Listado de comprobantes emitidos y KPIs |
| `GET` | `/api/descargar.php?tipo=xml\|zip\|cdr_xml\|cdr_zip&archivo=...` | Descarga segura validando nombre de archivo |
| `GET` | `/comprobante.php?xml=...&formato=a4\|ticket` | Vista imprimible A4 / Ticket 80mm con QR SUNAT |

## Inicio rápido

### Opción 1 — PHP local (8.1+)

```bash
git clone https://github.com/thelimmp/facturacion-electronica-sunat-php.git
cd facturacion-electronica-sunat-php
php -S localhost:8080
```

Abre `http://localhost:8080`. *(El sistema genera automáticamente un certificado demo autofirmado en `storage/certs/certificado_demo.pfx` la primera vez que firma.)*

### Opción 2 — Docker Compose

```bash
cp .env.example .env   # opcional: personaliza RUC, razón social o modo
docker compose up --build
```

## Pruebas y CI

```bash
php tests/run_tests.php
```

Ejecuta **27 pruebas** cubriendo cálculos IGV exactos, conversión a letras, validaciones SUNAT, bloqueo de *path traversal*, XML UBL 2.1 (`PEN`/`USD`), firma XMLDSig + verificación criptográfica, detección de manipulación del XML, flujo simulador end-to-end y correlativos. GitHub Actions (`.github/workflows/ci.yml`) ejecuta toda la suite en cada push.

## Estructura del proyecto

```text
facturacion-electronica-sunat-php/
├── .github/workflows/ci.yml   # Suite de 27 pruebas PHP en CI
├── api/                       # Endpoints REST (procesar, historial, descargar, health)
├── assets/                    # Estilos claro/oscuro y lógica JS
├── src/                       # Validator, Calculator, UblXmlBuilder, XmlSigner, SunatClient
├── tests/run_tests.php        # 27 pruebas automatizadas
├── comprobante.php            # Representación impresa A4 / Ticket 80mm + QR
├── docker-compose.yml
├── Dockerfile
├── LICENSE
└── README.md
```

## Autor y Licencia

Desarrollado por **Andersson C.** ([@thelimmp](https://github.com/thelimmp)).  
Distribuido bajo la licencia [MIT](LICENSE).
