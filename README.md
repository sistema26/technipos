# TechNiPos

> **Sistema de gestión comercial y punto de venta (POS) para kioscos y comercio minorista de alta rotación.**

**TechNiPos** unifica en una sola plataforma responsiva el **Punto de Venta (POS)**, **Catálogo e Inventario multi-presentación**, **Compras y Proveedores**, **Kardex inmutable**, **Control de Caja**, **Reportes exportables (PDF / Excel)**, **Seguridad RBAC granular** y **Configuración multi-sucursal**, operando con **Córdobas nicaragüenses (`NIO`, `C$`)** como moneda base y soporte referencial/operativo en **USD (`$`)**.

---

## Módulos Principales

| Módulo | Ruta Web | Funcionalidad clave |
| :--- | :--- | :--- |
| **Dashboard** | `/dashboard` | KPIs comerciales por período, comparativa diaria, Top 5 productos, alertas de stock mínimo y últimos movimientos de Kardex (con ocultamiento de costos para roles con `dashboard.view_limited`). |
| **Ventas POS y Caja** | `/pos`, `/sales` | Terminal rápida con lector de códigos de barras USB/cámara, atajos (`F2`, `F4`, `F8`, `Enter`, `Esc`), presentaciones/unidades, descuentos con permiso, pago en efectivo/transferencia/tarjeta/mixto, tickets térmicos 58mm/80mm, apertura/cierre de caja, anulaciones y devoluciones parciales/totales. |
| **Productos e Inventario** | `/products`, `/inventory` | Catálogo con fotografía, SKU/código de barras, categorías jerárquicas, unidades de medida, presentaciones con factor de conversión (`Caja x 24`), control de precios (`products.edit_price`) y ajustes manuales auditados (`AJU-*`). |
| **Compras y Proveedores** | `/purchases`, `/suppliers` | Directorio de proveedores, órdenes de compra en estado `pending` (sin afectar existencias) y confirmación atómica de recepción (`purchases.receive`) que convierte presentaciones a unidad base, actualiza existencias y recalcula el costo promedio ponderado. |
| **Kardex Inmutable** | `/kardex` | Registro cronológico *append-only* de todas las entradas, salidas, ajustes, anulaciones y devoluciones con saldo anterior, saldo posterior y costo unitario histórico (sin edición ni eliminación). |
| **Reportes y Exportación** | `/reports` | 9 reportes comerciales (`daily_sales`, `period_sales`, `sales_by_product`, `top_products`, `purchases`, `inventory_current`, `inventory_low`, `kardex`, `estimated_profit` protegido por `reports.profit`) con exportación a **PDF** y **Excel/CSV**. |
| **Seguridad y Configuración** | `/settings` | Identidad del negocio, moneda y tasa de cambio, sucursales (`POST /branch/switch`), usuarios, matriz dinámica de roles/permisos, preferencias de apariencia (paletas, tema claro/oscuro, densidad) y bitácora de auditoría (`audit_logs`). |

---

## Arquitectura y Stack Tecnológico

- **Backend:** Laravel 13 (PHP 8.3+), Laravel Sanctum (API con tokens Bearer y soporte stateful), Spatie Laravel Permission (RBAC dinámico por permisos), DomPDF (`barryvdh/laravel-dompdf`), Pest 4.
- **Frontend:** Inertia.js v3, React 19, TypeScript, Tailwind CSS v4, Lucide React, Recharts, Zod.
- **Diseño:** Filosofía *Retail Utility — Modern Commercial Software* (paleta principal *Mercado*: Marfil `#FAF8F4`, Bosque `#193B32`, Terracota `#D17B57`; tipografías `Manrope`, `Inter` e `IBM Plex Mono`).
- **Integridad Financiera y de Stock:**
  - Cero aritmética de punto flotante (`float`): todos los cálculos monetarios (`DECIMAL(14,2)`) y de cantidades/costos (`DECIMAL(14,4)`) usan `bcmath` mediante `App\Support\Money` y `BigInt` en frontend.
  - Transacciones atómicas `DB::transaction()` con bloqueo pesimista (`lockForUpdate()`) ordenado por `product_id ASC` para prevenir condiciones de carrera y *deadlocks*.
  - Idempotencia (`idempotency_key`) en creación de ventas y compras para evitar duplicados ante reintentos o mala conectividad.
  - Aislamiento por negocio/sucursal (`business_id`, `branch_id`) respaldado por Policies (`BusinessPolicy`, `ProductPolicy`, `PurchasePolicy`, `SalePolicy`, `UserPolicy`) y bitácora inmutable (`AuditLogger`).

### Estructura Modular

```text
app/
├── Domain/
│   ├── Inventory/     # StockService, AdjustStockAction, InsufficientStockException
│   ├── Kardex/        # KardexQueryService (solo lectura / inmutable)
│   ├── Products/      # UpsertProductAction, ProductImageService, ProductSerializer
│   ├── Purchases/     # CreatePurchaseAction, ReceivePurchaseAction, CancelPurchaseAction
│   ├── Reports/       # DashboardMetricsService, ReportService, ReportExportService
│   ├── Sales/         # CreateSaleAction, VoidSaleAction, ReturnSaleAction, CashSessionAction
│   ├── Suppliers/     # Supplier CRUD & QueryService
│   └── Users/         # UserContextResolver, Business/Branch/User/RolePermission services
├── Http/Controllers/  # Controladores Web (Inertia) + API (Sanctum)
├── Policies/          # Políticas de autorización con aislamiento de tenant
└── Support/           # Money (bcmath) y AuditLogger
routes/
├── web.php            # Redirección raíz (/ -> /login, /dashboard o /pos) + módulos web
├── api.php            # GET /api/health + módulos Sanctum API
└── modules/           # Rutas organizadas por dominio (*_web.php y *_api.php)
resources/js/
├── components/        # UI editorial, formularios, navegación, CommandPalette
├── layouts/           # AppLayout (responsive móvil/tablet/desktop) y AuthLayout
├── pages/             # Auth, Dashboard, Inventory, Kardex, Products, Purchases, Reports, Sales, Settings, Suppliers
└── types/             # Contratos TypeScript compartidos
```

---

## Instalación y Desarrollo Local

### Requisitos

- PHP `8.3+` con extensiones `bcmath`, `pdo_sqlite` / `pdo_pgsql`, `mbstring`, `xml`, `zip`, `intl`, `gd`
- Composer `2+`
- Node.js `22+` y `npm`

### Configuración paso a paso

```bash
# 1. Instalar dependencias PHP y JS
composer install
npm install

# 2. Crear archivo de entorno y clave de aplicación
cp .env.example .env
php artisan key:generate

# 3. Para desarrollo local rápido con SQLite (sin configurar PostgreSQL):
# Edite .env y active:
#   DB_CONNECTION=sqlite
#   DB_DATABASE=database/database.sqlite
touch database/database.sqlite

# 4. Crear enlace simbólico público para logos e imágenes de productos
php artisan storage:link

# 5. Ejecutar migraciones y cargar el escenario demo completo
php artisan migrate:fresh --seed

# 6. Compilar activos de producción (verificación TypeScript + Vite)
npm run build
```

### Ejecutar en desarrollo

En dos terminales (o usando `composer run dev`):

```bash
php artisan serve
npm run dev
```

La aplicación estará disponible en `http://localhost:8000` (el endpoint público de salud es `GET /api/health`).

### Verificación y pruebas

```bash
# Pruebas automatizadas con Pest
./vendor/bin/pest

# Verificación de tipos TypeScript y build Vite
npm run build

# Listado completo de rutas registradas
php artisan route:list --except-vendor
```

---

## Credenciales de Demostración

El seeder `DemoKioskSeeder` crea el negocio **Kiosco TechNiPos Central** con dos sucursales (**KIO-001 Metrocentro** y **KIO-002 Galerías**), catálogo realista, compras, ventas, sesión de caja, Kardex y 4 usuarios de prueba:

| Rol | Usuario | Correo electrónico | Contraseña | Redirección inicial | Alcance principal |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Administrador** | Carlos Mendoza | `admin@technipos.ni` | `password` | `/dashboard` | Acceso total (negocio, sucursales, usuarios, roles, precios, reportes financieros y auditoría). |
| **Encargado** | María Fernanda López | `encargado@technipos.ni` | `password` | `/dashboard` | Operación diaria completa: POS, inventario, ajustes, compras/recepción, Kardex y reportes operativos. |
| **Vendedor** | José Antonio Morales | `vendedor@technipos.ni` | `password` | `/pos` | Mostrador POS, caja registradora e historial de ventas (sin costos ni edición de precios). |
| **Supervisor** | Lucía Gabriela Herrera | `supervisor@technipos.ni` | `password` | `/dashboard` | Solo lectura gerencial: Dashboard, inventario, Kardex, reportes de utilidad (`reports.profit`) y bitácora de auditoría. |

> En la pantalla `/login` también se incluye un desplegable discreto de **"Cuentas de demostración"** para rellenar rápidamente cualquiera de los 4 perfiles en entornos de prueba.

---

## Configuración con Supabase (PostgreSQL + Storage)

Para conectar TechNiPos a **Supabase PostgreSQL** y **Supabase Storage**, configure las siguientes variables en `.env`:

```env
DB_CONNECTION=pgsql
DB_HOST=db.nxylkafgaiagxtbgyvqm.supabase.co
DB_PORT=5432
DB_DATABASE=postgres
DB_USERNAME=postgres
DB_PASSWORD=<SU_CONTRASEÑA_DE_BASE_DE_DATOS>
DB_SSLMODE=require

SUPABASE_URL=https://nxylkafgaiagxtbgyvqm.supabase.co
SUPABASE_PUBLISHABLE_KEY=<SU_PUBLISHABLE_KEY>
SUPABASE_SERVICE_ROLE_KEY=<SU_SERVICE_ROLE_KEY>
SUPABASE_STORAGE_BUCKET=products
```

Luego ejecute las migraciones y seeders sobre PostgreSQL:

```bash
php artisan migrate --force
php artisan db:seed --class=RolePermissionSeeder --force
# Opcional para entorno de demostración:
php artisan db:seed --class=DemoKioskSeeder --force
```

---

## Despliegue en Producción (Google Cloud Run + Firebase Hosting)

El repositorio incluye la infraestructura lista para despliegue:

- **`docker/Dockerfile`**, **`docker/nginx.conf`** y **`docker/entrypoint.sh`**: Imagen multi-etapa (Node 22 + Composer 2 + PHP 8.3-FPM + Nginx) escuchando en el puerto `8080` para **Google Cloud Run**.
- **`firebase.json`**: Sirve los activos estáticos compilados en `public/build/**` con caché inmutable desde el CDN de **Firebase Hosting** y enruta el tráfico dinámico (`/**` y `/api/**`) hacia el servicio `technipos-api` en Cloud Run (`us-central1`).

### Flujo de despliegue

```bash
# 1. Construir y subir la imagen a Artifact Registry / Cloud Run
gcloud builds submit --tag gcr.io/<PROJECT_ID>/technipos-api -f docker/Dockerfile .

# 2. Desplegar el servicio Laravel en Cloud Run
gcloud run deploy technipos-api \
  --image gcr.io/<PROJECT_ID>/technipos-api \
  --region us-central1 \
  --platform managed \
  --allow-unauthenticated \
  --port 8080 \
  --set-env-vars "APP_ENV=production,APP_DEBUG=false,DB_CONNECTION=pgsql,DB_SSLMODE=require"

# 3. Compilar activos públicos y desplegar Firebase Hosting
npm run build
firebase deploy --only hosting
```

---

## Documentación del Proyecto

Toda la especificación funcional, técnica, de arquitectura y diseño se encuentra en [`docs/`](./docs/):

- **[docs/README.md](./docs/README.md)** — Visión ejecutiva, alcance de los 8 módulos e índice maestro.
- **[docs/PRD.md](./docs/PRD.md)** — Documento de requisitos de producto, perfiles, matriz RBAC y reglas de negocio.
- **[docs/TRD.md](./docs/TRD.md)** — Especificación técnica, stack, precisión decimal, idempotencia y despliegue.
- **[docs/APP_FLOW.md](./docs/APP_FLOW.md)** — Flujos de navegación y diagramas operativos (POS, Compras, Inventario, Caja).
- **[docs/DESIGN_SYSTEM.md](./docs/DESIGN_SYSTEM.md)** — Sistema de diseño *Retail Utility*, paletas, tipografía y componentes.
- **[docs/BACKEND_ARCHITECTURE.md](./docs/BACKEND_ARCHITECTURE.md)** — Modelo ER de 21 tablas, transacciones `FOR UPDATE` y contratos API REST.
- **[docs/IMPLEMENTATION_PLAN.md](./docs/IMPLEMENTATION_PLAN.md)** — Plan de implementación por fases y criterios de aceptación.
