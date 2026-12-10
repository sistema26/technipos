# TechNiPos — Technical Requirements Document (TRD)

> **Documento:** Especificación Técnica y de Ingeniería  
> **Producto:** TechNiPos  
> **Arquitectura:** Monolito Modular (Laravel + Inertia.js + React/TS) con API REST integrada y despliegue Cloud-Native

---

## 1. Stack Tecnológico Oficial

| Capa | Tecnología | Versión / Estándar | Responsabilidad |
| :--- | :--- | :--- | :--- |
| **Lenguaje Backend** | PHP | `8.3+` (con `bcmath`, `pdo_pgsql`, `intl`, `gd`) | Lógica de dominio, reglas financieras y transacciones ACID. |
| **Framework Backend** | Laravel | `11.x / 12.x` | Enrutamiento, ORM Eloquent, colas, validación, políticas y seguridad. |
| **Puente Full-Stack** | Inertia.js | `2.x` | Navegación SPA sin duplicar estado, compartiendo props tipadas y sesiones seguras. |
| **Frontend UI** | React + TypeScript | React `18/19` · TS `5.x` (`strict: true`) | Interfaz reactiva modular, POS de alta velocidad y componentes reutilizables. |
| **Estilos** | Tailwind CSS | `3.4+ / 4.x` | Sistema de diseño basado en tokens CSS variables (*Mercado*, modo oscuro, densidad). |
| **Iconografía** | Lucide React | Última estable | Único set de iconos autorizado en toda la interfaz. |
| **Gráficos** | Recharts | Última estable | Visualización de KPIs, tendencias de ventas y métricas en Dashboard y Reportes. |
| **Validación Cliente** | Zod | `3.x` | Validación de formularios y contratos en frontend antes de envío. |
| **Autenticación** | Laravel Sanctum | Oficial Laravel | Sesiones basadas en cookie para web/Inertia y tokens personales para API `/api/*`. |
| **Autorización** | Spatie Laravel Permission | `6.x` | Gestión de roles y permisos granulares cacheados en servidor. |
| **Base de Datos** | Supabase PostgreSQL | PostgreSQL `15+` | Almacenamiento relacional transaccional (`https://nxylkafgaiagxtbgyvqm.supabase.co`). |
| **Almacenamiento Archivos** | Supabase Storage | S3-compatible / REST | Fotografías de productos, logotipos de negocio y exportación temporal. |
| **Exportaciones** | DomPDF + Maatwebsite Excel | Últimas estables | Generación server-side de reportes PDF y hojas `.xlsx`. |
| **Pruebas** | Pest PHP + Vitest | Últimas estables | Pruebas unitarias, de integración, concurrencia, permisos y componentes. |
| **Frontend Edge / CDN** | Firebase Hosting | Google Cloud | Distribución global de assets estáticos, PWA y proxy inverso hacia Cloud Run. |
| **Cómputo Backend** | Google Cloud Run | Contenedor Docker (Nginx + PHP-FPM) | Ejecución serverless escalable del backend Laravel y endpoints `/api/*`. |

---

## 2. Arquitectura de Despliegue

El tráfico de usuarios ingresa por **Firebase Hosting**, que sirve directamente los assets compilados por Vite (JS, CSS, fuentes, manifiesto PWA) desde su CDN global y reenvía las solicitudes dinámicas de Inertia y los endpoints `/api/*` hacia el servicio contenerizado en **Google Cloud Run**. Cloud Run se conecta de forma cifrada (SSL) a **Supabase PostgreSQL** y **Supabase Storage**.

```mermaid
flowchart LR
    subgraph Clients["Dispositivos Cliente (PWA / Navegador)"]
        M["Móvil (320px-767px) - Cámara Código Barras"]
        T["Tablet (768px-1023px) - Mostrador Táctil"]
        D["PC Escritorio (1024px+) - Lector USB + Térmica 58/80mm"]
    end

    subgraph Edge["Firebase Hosting (CDN + Rewrite)"]
        CDN["Assets Estáticos Vite / PWA"]
        RW["Rewrite Reglas (/api/* y Rutas App)"]
    end

    subgraph Compute["Google Cloud Run (Contenedor Docker)"]
        NGX["Nginx Reverse Proxy"]
        PHP["PHP-FPM 8.3 + Laravel App"]
        EXP["Generador PDF / Excel"]
    end

    subgraph Supabase["Supabase Cloud (nxylkafgaiagxtbgyvqm.supabase.co)"]
        PG["PostgreSQL 15+ (Pooler / Transacciones ACID)"]
        STG["Supabase Storage (Fotos Productos / Logos)"]
    end

    M --> Edge
    T --> Edge
    D --> Edge

    Edge --> CDN
    Edge --> RW
    RW -->|"HTTPS /api/* y SSR-Inertia"| NGX
    NGX --> PHP
    PHP --> EXP
    PHP -->|"TLS + PDO PgSQL (SELECT FOR UPDATE)"| PG
    PHP -->|"HTTPS REST / Service Role Key"| STG
    CDN -.->|"Imágenes Públicas / Signed URLs"| STG
```

### Decisiones Clave de Infraestructura
1. **Conexión a Supabase PostgreSQL:**
   - En Cloud Run se utiliza conexión cifrada `sslmode=require`.
   - Para operaciones transaccionales con `SELECT ... FOR UPDATE`, se recomienda el puerto de **Session Pooler** o conexión directa IPv4/pooler compatible con transacciones largas y `PDO::ATTR_EMULATE_PREPARES => false` (o `true` exclusivamente si se usa PgBouncer en *Transaction Mode* sin prepared statements persistentes).
2. **Firebase Hosting Rewrites (`firebase.json`):**
   - Los archivos en `/build/*`, `/icons/*`, `/manifest.webmanifest` se sirven con `Cache-Control: public, max-age=31536000, immutable`.
   - Las rutas `/api/**` y todas las rutas de aplicación Laravel/Inertia se redirigen al servicio `cloud-run` (`technipos-api`) preservando cabeceras de autenticación, cookies y `Idempotency-Key`.
3. **Stateless en Cloud Run:**
   - Sesiones y caché se respaldan en base de datos PostgreSQL (o Redis gestionado si el tráfico crece), nunca en disco local efímero del contenedor.
   - Archivos subidos (imágenes de productos, logos) se persisten exclusivamente en **Supabase Storage**, jamás en `storage/app/public` local del contenedor.

---

## 3. Arquitectura Modular del Backend (`app/Domain/...`)

TechNiPos adopta un **Monolito Modular orientado a Dominio** sobre Laravel. Cada módulo encapsula sus acciones de negocio, DTOs, validaciones y servicios, manteniendo los controladores HTTP delgados y fáciles de probar.

```text
app/
├── Domain/
│   ├── Shared/
│   │   ├── Math/DecimalMath.php          # Wrapper bcmath (add, sub, mul, div, roundHalfUp)
│   │   ├── ValueObjects/Money.php        # Monto decimal inmutable + moneda (NIO/USD)
│   │   ├── Support/IdempotencyService.php
│   │   └── Support/DocumentNumberGenerator.php
│   ├── Auth/
│   │   ├── Actions/AssignRoleAction.php
│   │   ├── Policies/UserPolicy.php
│   │   └── Services/AuditLogger.php
│   ├── Catalog/
│   │   ├── Actions/CreateProductAction.php
│   │   ├── Actions/UpdateProductAction.php
│   │   ├── Services/UnitConversionService.php
│   │   └── Services/ProductImageStorageService.php
│   ├── Inventory/
│   │   ├── Actions/AdjustStockAction.php
│   │   ├── Services/StockLockService.php # SELECT ... FOR UPDATE determinista
│   │   └── Queries/LowStockQuery.php
│   ├── Sales/
│   │   ├── Actions/CreateSaleAction.php  # Transacción atómica de 10 pasos
│   │   ├── Actions/VoidSaleAction.php
│   │   ├── Actions/ReturnSaleAction.php
│   │   └── DTOs/CreateSaleData.php
│   ├── Purchases/
│   │   ├── Actions/CreatePurchaseOrderAction.php
│   │   ├── Actions/ReceivePurchaseAction.php
│   │   └── Services/WeightedAverageCostService.php
│   ├── Kardex/
│   │   ├── Actions/RecordKardexEntryAction.php
│   │   ├── Enums/KardexMovementType.php  # 7 tipos obligatorios
│   │   └── Queries/KardexFilterQuery.php
│   ├── CashRegister/
│   │   ├── Actions/OpenCashSessionAction.php
│   │   ├── Actions/RecordCashMovementAction.php
│   │   └── Actions/CloseCashSessionAction.php
│   ├── Reports/
│   │   ├── Queries/DashboardKpiQuery.php
│   │   ├── Queries/ProfitMarginQuery.php
│   │   ├── Exporters/PdfReportExporter.php
│   │   └── Exporters/ExcelReportExporter.php
│   └── Settings/
│       ├── Actions/UpdateBusinessSettingsAction.php
│       └── Services/ExchangeRateService.php
├── Http/
│   ├── Controllers/
│   │   ├── Web/                          # Controladores Inertia (páginas)
│   │   └── Api/V1/                       # Controladores REST JSON (/api/*)
│   ├── Middleware/
│   │   ├── EnsureActiveBusinessBranch.php
│   │   ├── HandleIdempotencyKey.php
│   │   └── HandleInertiaRequests.php
│   ├── Requests/                         # FormRequests de validación estricta
│   └── Resources/                        # API Resources (serialización decimal como string)
└── Models/                               # Modelos Eloquent con scopes de business_id/branch_id
```

### Reglas de Dependencia entre Capas
- Los **Controllers** solo reciben `FormRequest`, verifican autorización (`Gate`/`Policy`), invocan una `Action` o `Query` del dominio y retornan una respuesta Inertia o `JsonResource`.
- Ningún controlador modifica `stock_balances` ni inserta en `kardex` directamente; toda mutación de inventario pasa por `StockLockService` + `RecordKardexEntryAction`.
- Las operaciones de escritura multi-tabla siempre se envuelven en `DB::transaction()` dentro de la `Action`.

---

## 4. Arquitectura Modular del Frontend (`resources/js/...`)

```text
resources/js/
├── app.tsx                               # Bootstrap Inertia + React + ThemeProvider
├── layouts/
│   ├── AppShellLayout.tsx                # Sidebar PC/Tablet + BottomNav Móvil + Topbar
│   └── PosFullscreenLayout.tsx           # Layout optimizado para mostrador POS
├── pages/
│   ├── Dashboard/Index.tsx
│   ├── Pos/Index.tsx                     # Pantalla principal POS (búsqueda + carrito + cobro)
│   ├── Sales/Index.tsx                   # Historial, detalle, ticket, anulación y devolución
│   ├── Inventory/
│   │   ├── Products/Index.tsx
│   │   ├── Categories/Index.tsx
│   │   └── Adjustments/Index.tsx
│   ├── Purchases/Index.tsx               # Órdenes pendientes, recepción y proveedores
│   ├── Kardex/Index.tsx                  # Tabla editorial filtrable + exportación
│   ├── CashRegister/Index.tsx            # Apertura, movimientos y arqueo de caja
│   ├── Reports/Index.tsx                 # Pestañas de reportes + gráficos Recharts + PDF/Excel
│   ├── Security/
│   │   ├── Users/Index.tsx
│   │   ├── Roles/Index.tsx
│   │   └── AuditLogs/Index.tsx
│   └── Settings/Index.tsx                # Negocio, moneda, impresión y tema visual
├── components/
│   ├── ui/                               # Botones, Inputs, DataTable editorial, Drawer, Modal, Badge
│   ├── pos/                              # ProductSearchBar, CartPanel, PaymentModal, ThermalReceipt
│   ├── charts/                           # SalesTrendChart, PaymentBreakdownChart (Recharts)
│   └── feedback/                         # OfflineBanner, ToastProvider, PermissionGuard
├── hooks/
│   ├── usePermission.ts                  # Evaluación reactiva de permisos de usuario
│   ├── useBarcodeScanner.ts              # Captura rápida de lector USB HID y cámara
│   ├── useMoneyFormat.ts                 # Formato C$ / USD con IBM Plex Mono
│   └── useThemePreferences.ts            # Paleta, modo claro/oscuro y densidad
├── schemas/                              # Esquemas Zod (saleSchema, productSchema, purchaseSchema)
├── services/                             # Cliente HTTP Axios/Fetch con Idempotency-Key automático
├── types/                                # Interfaces TypeScript espejadas con API Resources
└── utils/                                # Helpers de cálculo visual decimal (sin mutar verdad del server)
```

---

## 5. Convenciones de Precisión Decimal, Concurrencia e Idempotencia

### 5.1 Precisión Decimal (`DECIMAL` + `bcmath`)
- **Base de datos PostgreSQL:**
  - Montos monetarios (precios totales, subtotales, impuestos, descuentos, pagos, efectivo de caja): `NUMERIC(14,2)` / `DECIMAL(14,2)`.
  - Cantidades, existencias, factores de conversión, costos unitarios y tasas de cambio: `NUMERIC(14,4)` / `DECIMAL(14,4)`.
- **Cálculos en PHP (`DecimalMath`):**
  - Toda operación aritmética usa `bcadd`, `bcsub`, `bcmul`, `bcdiv` con escala interna de `6` decimales y redondeo explícito **Half-Up** a `2` decimales para montos finales o `4` decimales para costos/cantidades.
  - Nunca se usa `float`, `(double)` ni `round()` nativo de PHP sobre valores monetarios.
- **Transporte JSON y Frontend:**
  - La API serializa montos y cantidades como **cadenas decimales exactas** (ej. `"1250.50"`, `"24.0000"`) para evitar pérdida de precisión IEEE-754 en JavaScript.
  - El backend es la única fuente de verdad para totales, impuestos, vueltos y costos; los cálculos en el carrito React son únicamente previsualizaciones validadas nuevamente por el servidor al persistir.

### 5.2 Manejo de Concurrencia (`SELECT ... FOR UPDATE`)
- Escenario crítico: dos vendedores (o dos dispositivos del mismo kiosco) venden simultáneamente la última unidad disponible de un producto.
- Estrategia obligatoria:
  1. Antes de validar o descontar stock, los `product_id` involucrados en la transacción se **ordenan ascendentemente** (`sort($productIds)`).
  2. Se adquiere bloqueo exclusivo a nivel de fila dentro de `DB::transaction()`:
     ```sql
     SELECT id, product_id, quantity
     FROM stock_balances
     WHERE branch_id = :branch_id AND product_id IN (...)
     ORDER BY product_id ASC
     FOR UPDATE;
     ```
  3. Ordenar los IDs garantiza ausencia de *deadlocks* circulares entre transacciones simultáneas.
  4. Si cualquier producto tiene `quantity < required_base_qty`, la transacción realiza `ROLLBACK` completo y retorna `409 Conflict` (`INSUFFICIENT_STOCK`) indicando el stock real disponible.

### 5.3 Estrategia de Idempotencia
- El cliente genera un `UUID v4` al iniciar la intención de cobro/recepción/ajuste y lo envía en la cabecera `Idempotency-Key` (y/o campo `idempotency_key` del payload).
- Las tablas transaccionales críticas (`sales`, `purchases`, `stock_movements`) poseen índice único compuesto `(business_id, idempotency_key)` donde `idempotency_key IS NOT NULL`.
- Si una solicitud llega con una `idempotency_key` ya procesada exitosamente:
  - El servidor no vuelve a ejecutar el descuento de stock ni el cobro.
  - Retorna `200 OK` (o `201 Created`) con el recurso originalmente creado y cabecera `X-Idempotency-Replayed: true`.
- Si la misma clave llega mientras la primera petición aún está en vuelo, la restricción única / bloqueo evita duplicación y responde `409 Conflict` solicitando reintento breve.

---

## 6. Integración con Supabase Storage y Variables de Entorno

### 6.1 Manejo de Archivos
- Buckets en Supabase Storage:
  - `product-images` (público de solo lectura con nombres UUID, subida restringida vía backend con validación MIME `image/jpeg`, `image/png`, `image/webp` y tamaño máximo `2 MB`).
  - `business-assets` (logotipos de negocio para comprobantes y encabezados PDF).
- El frontend nunca recibe la `SUPABASE_SERVICE_ROLE_KEY`; toda subida pasa por endpoints autenticados de Laravel que validan permisos y redimensionan/optimizan la imagen antes de subirla a Storage.

### 6.2 Variables de Entorno Clave (`.env`)

```dotenv
APP_NAME=TechNiPos
APP_ENV=production
APP_TIMEZONE=America/Managua

DB_CONNECTION=pgsql
DB_HOST=aws-0-us-east-1.pooler.supabase.com
DB_PORT=5432
DB_DATABASE=postgres
DB_USERNAME=postgres.nxylkafgaiagxtbgyvqm
DB_PASSWORD=<secret-manager>
DB_SSLMODE=require

SUPABASE_URL=https://nxylkafgaiagxtbgyvqm.supabase.co
SUPABASE_SERVICE_ROLE_KEY=<secret-manager>
SUPABASE_STORAGE_BUCKET_PRODUCTS=product-images
SUPABASE_STORAGE_BUCKET_ASSETS=business-assets

SANCTUM_STATEFUL_DOMAINS=technipos.web.app,app.technipos.com
SESSION_DRIVER=database
CACHE_STORE=database
```

---

## 7. Observabilidad y Calidad Técnica

- **Logs Estructurados:** Salida a `stderr` en formato JSON para indexación automática en Google Cloud Logging (incluyendo `request_id`, `user_id`, `business_id`, `branch_id`, `idempotency_key`).
- **Análisis Estático y Formateo:** Laravel Pint + PHPStan/Larastan (nivel 6+) en backend; ESLint + TypeScript `tsc --noEmit` en frontend.
- **Pruebas Automatizadas:** Suite **Pest** ejecutada en CI cubriendo reglas decimales, bloqueos de stock concurrentes, permisos RBAC, inmutabilidad de Kardex y contratos de API.
