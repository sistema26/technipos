# TechNiPos — Arquitectura de Servidor, Base de Datos, Seguridad y API

> **Documento:** Especificación de Backend, Modelo de Datos y Contratos REST  
> **Motor de Datos:** Supabase PostgreSQL (`https://nxylkafgaiagxtbgyvqm.supabase.co`)  
> **Framework:** Laravel (PHP 8.3+) · Sanctum · Spatie Permission · `bcmath`

---

## 1. Modelo Entidad-Relación (21 Tablas Core)

El esquema relacional está normalizado para soportar operación multi-negocio y multi-kiosco (`businesses` → `branches`), precisión decimal estricta, snapshots históricos inmutables y trazabilidad total de inventario y caja.

> *Nota sobre Spatie Permission:* Las tablas `roles` y `permissions` se complementan internamente con las tablas pivote estándar de Spatie (`role_has_permissions`, `model_has_roles`, `model_has_permissions`) para vincular roles y permisos con `users`.

```mermaid
erDiagram
    businesses ||--o{ branches : "posee"
    businesses ||--o{ users : "emplea"
    branches ||--o{ users : "asigna_sucursal_default"
    users }o--o{ roles : "tiene_roles"
    roles }o--o{ permissions : "agrupa_permisos"

    businesses ||--o{ categories : "define"
    businesses ||--o{ units : "define"
    businesses ||--o{ products : "gestiona"
    categories ||--o{ products : "clasifica"
    units ||--o{ products : "unidad_base"
    products ||--o{ product_units : "tiene_presentaciones"
    units ||--o{ product_units : "presentacion_como"

    businesses ||--o{ suppliers : "registra"
    businesses ||--o{ purchases : "emite"
    branches ||--o{ purchases : "recibe_en"
    suppliers ||--o{ purchases : "provee"
    users ||--o{ purchases : "crea_o_recibe"
    purchases ||--o{ purchase_items : "contiene"
    products ||--o{ purchase_items : "referencia"
    units ||--o{ purchase_items : "unidad_compra"

    businesses ||--o{ cash_sessions : "controla"
    branches ||--o{ cash_sessions : "opera_en"
    users ||--o{ cash_sessions : "abre_cierra"
    cash_sessions ||--o{ cash_movements : "registra"
    users ||--o{ cash_movements : "ejecuta"

    businesses ||--o{ sales : "factura"
    branches ||--o{ sales : "vende_en"
    users ||--o{ sales : "atiende"
    cash_sessions ||--o{ sales : "vincula_caja"
    sales ||--o{ sale_items : "detalla"
    products ||--o{ sale_items : "producto_vendido"
    units ||--o{ sale_items : "unidad_vendida"
    sales ||--o{ sale_payments : "cobra_con"

    branches ||--o{ stock_balances : "mantiene_saldo"
    products ||--o{ stock_balances : "saldo_actual"
    branches ||--o{ stock_movements : "origina_en"
    products ||--o{ stock_movements : "afecta_producto"
    users ||--o{ stock_movements : "autoriza"
    stock_movements ||--|| kardex : "asienta_en"
    branches ||--o{ kardex : "libro_sucursal"
    products ||--o{ kardex : "historial_producto"
    users ||--o{ kardex : "responsable"

    businesses ||--o{ audit_logs : "audita"
    branches ||--o{ audit_logs : "contexto_sucursal"
    users ||--o{ audit_logs : "actor"

    businesses {
        bigint id PK
        string name
        string trade_name
        string tax_id
        string currency_code
        string secondary_currency_code
        decimal exchange_rate "DECIMAL(14,4)"
        jsonb settings
        boolean is_active
    }

    branches {
        bigint id PK
        bigint business_id FK
        string code
        string name
        string address
        string phone
        jsonb receipt_config
        boolean is_active
    }

    users {
        bigint id PK
        bigint business_id FK
        bigint default_branch_id FK
        string name
        string email
        string password
        decimal max_discount_percent "DECIMAL(5,2)"
        boolean is_active
    }

    roles {
        bigint id PK
        bigint business_id FK
        string name
        string guard_name
    }

    permissions {
        bigint id PK
        string name
        string module
        string guard_name
    }

    categories {
        bigint id PK
        bigint business_id FK
        string name
        string description
        boolean is_active
    }

    units {
        bigint id PK
        bigint business_id FK
        string name
        string symbol
        boolean allows_decimals
        boolean is_active
    }

    products {
        bigint id PK
        bigint business_id FK
        bigint category_id FK
        bigint base_unit_id FK
        string sku
        string barcode
        string name
        decimal sale_price "DECIMAL(14,2)"
        decimal avg_cost "DECIMAL(14,4)"
        decimal last_cost "DECIMAL(14,4)"
        decimal min_stock "DECIMAL(14,4)"
        string image_path
        boolean is_active
    }

    product_units {
        bigint id PK
        bigint product_id FK
        bigint unit_id FK
        decimal conversion_factor "DECIMAL(14,4)"
        string barcode
        decimal sale_price "DECIMAL(14,2)"
        decimal purchase_price "DECIMAL(14,4)"
        boolean is_active
    }

    suppliers {
        bigint id PK
        bigint business_id FK
        string name
        string tax_id
        string phone
        string email
        string contact_name
        boolean is_active
    }

    sales {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        bigint cash_session_id FK
        bigint user_id FK
        string sale_number
        string idempotency_key
        string status
        string currency_code
        decimal exchange_rate "DECIMAL(14,4)"
        decimal subtotal "DECIMAL(14,2)"
        decimal discount_total "DECIMAL(14,2)"
        decimal tax_total "DECIMAL(14,2)"
        decimal total "DECIMAL(14,2)"
        decimal paid_total "DECIMAL(14,2)"
        decimal change_total "DECIMAL(14,2)"
        string void_reason
        timestamp sold_at
    }

    sale_items {
        bigint id PK
        bigint sale_id FK
        bigint product_id FK
        bigint unit_id FK
        string product_name_snapshot
        string sku_snapshot
        string unit_name_snapshot
        decimal quantity "DECIMAL(14,4)"
        decimal conversion_factor "DECIMAL(14,4)"
        decimal base_quantity "DECIMAL(14,4)"
        decimal unit_price "DECIMAL(14,2)"
        decimal unit_cost_snapshot "DECIMAL(14,4)"
        decimal discount_amount "DECIMAL(14,2)"
        decimal line_total "DECIMAL(14,2)"
    }

    sale_payments {
        bigint id PK
        bigint sale_id FK
        string method
        string currency_code
        decimal exchange_rate "DECIMAL(14,4)"
        decimal tendered_amount "DECIMAL(14,2)"
        decimal applied_amount_base "DECIMAL(14,2)"
        string reference
    }

    purchases {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        bigint supplier_id FK
        bigint created_by FK
        bigint received_by FK
        string purchase_number
        string idempotency_key
        string supplier_invoice
        string status
        string currency_code
        decimal exchange_rate "DECIMAL(14,4)"
        decimal subtotal "DECIMAL(14,2)"
        decimal total "DECIMAL(14,2)"
        timestamp received_at
    }

    purchase_items {
        bigint id PK
        bigint purchase_id FK
        bigint product_id FK
        bigint unit_id FK
        string product_name_snapshot
        decimal quantity_ordered "DECIMAL(14,4)"
        decimal quantity_received "DECIMAL(14,4)"
        decimal conversion_factor "DECIMAL(14,4)"
        decimal base_quantity_received "DECIMAL(14,4)"
        decimal unit_cost "DECIMAL(14,4)"
        decimal line_total "DECIMAL(14,2)"
    }

    stock_balances {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        bigint product_id FK
        decimal quantity "DECIMAL(14,4)"
        timestamp updated_at
    }

    stock_movements {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        bigint product_id FK
        bigint user_id FK
        string movement_type
        string direction
        string reference_type
        bigint reference_id
        string reference_number
        string idempotency_key
        decimal quantity_base "DECIMAL(14,4)"
        decimal unit_cost "DECIMAL(14,4)"
        string reason
        timestamp occurred_at
    }

    kardex {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        bigint product_id FK
        bigint stock_movement_id FK
        bigint user_id FK
        string movement_type
        string direction
        string reference_number
        decimal quantity "DECIMAL(14,4)"
        decimal previous_balance "DECIMAL(14,4)"
        decimal new_balance "DECIMAL(14,4)"
        decimal unit_cost "DECIMAL(14,4)"
        decimal total_cost "DECIMAL(14,2)"
        string reason
        timestamp created_at
    }

    cash_sessions {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        bigint user_id FK
        string status
        decimal opening_amount "DECIMAL(14,2)"
        decimal expected_amount "DECIMAL(14,2)"
        decimal counted_amount "DECIMAL(14,2)"
        decimal difference_amount "DECIMAL(14,2)"
        timestamp opened_at
        timestamp closed_at
    }

    cash_movements {
        bigint id PK
        bigint cash_session_id FK
        bigint user_id FK
        string type
        string direction
        string reference_type
        bigint reference_id
        decimal amount "DECIMAL(14,2)"
        string reason
        timestamp created_at
    }

    audit_logs {
        bigint id PK
        bigint business_id FK
        bigint branch_id FK
        bigint user_id FK
        string action
        string auditable_type
        bigint auditable_id
        jsonb old_values
        jsonb new_values
        string reason
        string ip_address
        string user_agent
        timestamp created_at
    }
```

---

## 2. Diccionario de Restricciones, Índices y Precisión Decimal

### 2.1 Restricciones `UNIQUE` e Integridad Crítica

| Tabla | Restricción / Índice | Propósito |
| :--- | :--- | :--- |
| `branches` | `UNIQUE (business_id, code)` | Código de kiosco único dentro del negocio. |
| `users` | `UNIQUE (email)` | Identidad única de acceso global. |
| `products` | `UNIQUE (business_id, sku)` | SKU irrepetible por negocio. |
| `products` | `UNIQUE (business_id, barcode) WHERE barcode IS NOT NULL` | Evitar ambigüedad al escanear código de barras en POS. |
| `product_units` | `UNIQUE (product_id, unit_id)` y `CHECK (conversion_factor > 0)` | Una presentación por unidad con factor estrictamente positivo. |
| `stock_balances` | `UNIQUE (branch_id, product_id)` y `CHECK (quantity >= 0)` | Una sola fila bloqueable por producto/sucursal; prohíbe stock negativo a nivel motor de BD. |
| `sales` | `UNIQUE (business_id, branch_id, sale_number)` | Folio de venta correlativo irrepetible por sucursal. |
| `sales` | `UNIQUE (business_id, idempotency_key) WHERE idempotency_key IS NOT NULL` | Garantía dura de idempotencia ante reintentos. |
| `purchases` | `UNIQUE (business_id, branch_id, purchase_number)` y `UNIQUE (business_id, idempotency_key)` | Folio correlativo e idempotencia en recepción/creación. |
| `stock_movements` | `UNIQUE (business_id, idempotency_key) WHERE idempotency_key IS NOT NULL` | Idempotencia en ajustes manuales de inventario. |
| `cash_sessions` | `UNIQUE (branch_id, user_id) WHERE status = 'open'` | Un vendedor no puede tener dos cajas abiertas simultáneamente en la misma sucursal. |
| `kardex` | `UNIQUE (stock_movement_id)` y `CHECK (new_balance >= 0)` | Correspondencia 1:1 inmutable con `stock_movements`. |

### 2.2 Índices Compuestos de Rendimiento

- **Búsqueda POS rápida:** `products (business_id, is_active, name)`, índice trigram (`pg_trgm`) en `products.name` y `products.sku`, e índice exacto en `product_units (barcode)`.
- **Kardex cronológico:** `kardex (branch_id, product_id, created_at DESC, id DESC)` y `kardex (branch_id, movement_type, created_at DESC)`.
- **Dashboard y Reportes de Ventas:** `sales (branch_id, status, sold_at DESC)` y `sale_items (sale_id, product_id)`.
- **Compras y Proveedores:** `purchases (branch_id, status, created_at DESC)` y `purchases (business_id, supplier_id)`.
- **Auditoría:** `audit_logs (business_id, created_at DESC)` y `audit_logs (auditable_type, auditable_id)`.

### 2.3 Reglas de Tipos de Datos y Borrado Lógico
- Todos los campos monetarios usan `DECIMAL(14,2)` (hasta `999,999,999,999.99`).
- Todas las cantidades, costos unitarios, tasas de cambio y factores de conversión usan `DECIMAL(14,4)`.
- Ninguna tabla comercial usa `ON DELETE CASCADE` destructivo sobre historiales; los catálogos usan `is_active` y `deleted_at` (`softDeletes`), mientras `kardex`, `stock_movements` y `audit_logs` carecen de `updated_at` y `deleted_at` por ser estrictamente inmutables (*append-only*).

---

## 3. Flujo Transaccional de 10 Pasos para Registro de Ventas (`CreateSaleAction`)

Toda venta ejecutada en `POST /api/sales` sigue obligatoriamente estos 10 pasos secuenciales:

1. **Validación y Autorización HTTP:** `StoreSaleRequest` valida estructura, cantidades `> 0`, formatos decimales, método de pago y permisos (`pos.access`, más `pos.apply_discount` si hay descuentos). Verifica que `branch_id` pertenezca al `business_id` del usuario autenticado.
2. **Verificación de Idempotencia:** Consulta `sales` por `(business_id, idempotency_key)`. Si ya existe una venta registrada con esa clave, retorna inmediatamente `200 OK` con el recurso existente y cabecera `X-Idempotency-Replayed: true` sin abrir escritura.
3. **Apertura de Transacción ACID y Validación de Caja:** Inicia `DB::transaction()`. Si alguno de los pagos utiliza método `cash`, valida que exista una `cash_sessions` en estado `open` para el usuario/sucursal (o falla con `422 CASH_SESSION_REQUIRED`).
4. **Resolución de Catálogo, Conversiones y Orden Determinista:** Carga los productos activos (`is_active = true`) y las presentaciones seleccionadas (`product_units`), calcula `base_quantity = bcmul(quantity, conversion_factor, 4)` por ítem y agrupa el total requerido por `product_id`, **ordenando los `product_id` ascendentemente** para evitar *deadlocks* entre ventas concurrentes.
5. **Bloqueo Pesimista de Inventario (`SELECT ... FOR UPDATE`):** Ejecuta:
   ```sql
   SELECT id, product_id, quantity
   FROM stock_balances
   WHERE branch_id = ? AND product_id IN (...)
   ORDER BY product_id ASC
   FOR UPDATE;
   ```
   Valida que para cada producto `bccomp(balance.quantity, required_base_qty, 4) >= 0`. Si cualquiera es insuficiente, ejecuta `ROLLBACK` y responde `409 Conflict` (`INSUFFICIENT_STOCK`) detallando producto y stock real.
6. **Cálculo Financiero Exacto (`bcmath`):** Calcula precio por línea, descuento por línea y global (verificando `<= user.max_discount_percent`), impuestos aplicables, `subtotal`, `discount_total`, `tax_total` y `total` en `NIO` (`DECIMAL(14,2)`). Convierte pagos en `USD` usando la tasa de cambio vigente del negocio (`exchange_rate`), verifica `paid_total >= total` y calcula `change_total = bcsub(paid_total, total, 2)`.
7. **Persistencia de Venta y Snapshots Inmutables:** Genera el correlativo atómico `sale_number` (bloqueando secuencia por sucursal), inserta `sales` (`status = 'completed'`), inserta `sale_items` congelando `product_name_snapshot`, `sku_snapshot`, `unit_name_snapshot`, `conversion_factor`, `unit_price` y `unit_cost_snapshot = product.avg_cost`, e inserta `sale_payments`.
8. **Deducción de Stock y Asiento Inmutable en Kardex:** Por cada ítem vendido, calcula `previous_balance` y `new_balance = bcsub(previous_balance, base_quantity, 4)`, actualiza `stock_balances.quantity`, inserta `stock_movements` (`movement_type = 'sale_out'`, `direction = 'OUT'`) e inserta el registro espejo en `kardex` con `unit_cost` y `total_cost`.
9. **Registro de Caja y Auditoría:** Por los montos netos en efectivo ingresados a caja (`applied_cash_amount`), inserta `cash_movements` (`type = 'sale_cash_in'`, `direction = 'IN'`). Inserta evento en `audit_logs` (incluyendo alerta explícita si se aplicó descuento).
10. **Confirmación (`COMMIT`) y Respuesta:** Finaliza la transacción y retorna `201 Created` con el `SaleResource` completo (ítems, pagos, vuelto y datos de ticket listos para impresión inmediata).

---

## 4. Arquitectura de Seguridad y Estrategia Supabase

### 4.1 Autenticación y Autorización Doble
- **Autenticación (Laravel Sanctum):**
  - Navegador web / Inertia: cookies de sesión seguras (`HttpOnly`, `Secure`, `SameSite=Lax`) con protección CSRF automática.
  - Consumo directo API / futuras integraciones: Bearer Tokens personales revocables con fecha de expiración.
- **Autorización Granular (Spatie Permission + Policies):**
  - **Capa Frontend (UX):** `usePermission('sales.void')` y `<PermissionGuard>` ocultan acciones no autorizadas para mantener una interfaz limpia.
  - **Capa Backend (Seguridad Real):** Toda ruta API y Web exige middleware `permission:...` y autorización de `Policy` verificando pertenencia estricta a `business_id` y `branch_id` para neutralizar ataques IDOR.

### 4.2 Aislamiento por Negocio y Sucursal
- Middleware `EnsureActiveBusinessBranch` inyecta el contexto activo (`current_business_id`, `current_branch_id`) validando que el usuario esté activo y asignado a dicha sucursal.
- Todas las consultas de modelos de dominio filtran explícitamente por `business_id` (y `branch_id` en tablas operativas como `stock_balances`, `sales`, `purchases`, `kardex`, `cash_sessions`).

### 4.3 Estrategia de Seguridad en Supabase PostgreSQL
1. **Fase Actual (Conexión Privada Server-Side):**
   - El frontend **nunca** se conecta directamente a PostgreSQL ni recibe llaves privilegiadas de Supabase.
   - Todo tráfico hacia `https://nxylkafgaiagxtbgyvqm.supabase.co` fluye exclusivamente desde Cloud Run por canal cifrado (`sslmode=require`), con credenciales gestionadas en Google Secret Manager.
   - El acceso público anónimo vía PostgREST (`anon` key) permanece revocado/bloqueado sobre las 21 tablas del dominio.
2. **Evolución Multi-Kiosco / Multi-Tenant (Políticas RLS):**
   - Todas las tablas ya incluyen `business_id` (y `branch_id` donde corresponde), dejando listo el terreno para activar **Row Level Security (RLS)** en PostgreSQL mediante `SET LOCAL app.current_business_id = '...'` al inicio de cada petición en Laravel, añadiendo defensa en profundidad a nivel motor de base de datos.

---

## 5. Especificación Completa de la API REST (`/api/*`)

### 5.1 Convenciones Generales
- **Prefijo:** `/api` (versionable a `/api/v1` vía alias).
- **Cabeceras estándar:** `Accept: application/json`, `Content-Type: application/json`, `X-Branch-Id: <id>` (opcional si usa sucursal default), `Idempotency-Key: <uuid-v4>` (obligatoria en `POST /api/sales`, `POST /api/sales/{id}/void`, `POST /api/sales/{id}/returns`, `POST /api/purchases/{id}/receive`, `POST /api/inventory/adjustments`).
- **Formato de Errores Estándar:**
  ```json
  {
    "error": {
      "code": "INSUFFICIENT_STOCK",
      "message": "Stock insuficiente para completar la venta.",
      "details": [
        { "product_id": 14, "sku": "BEB-001", "requested_base": "24.0000", "available_base": "18.0000" }
      ]
    }
  }
  ```

### 5.2 Catálogo de Endpoints

| Método | Ruta | Permiso | Descripción | Códigos HTTP |
| :--- | :--- | :--- | :--- | :--- |
| `POST` | `/api/auth/login` | Público | Iniciar sesión y obtener sesión/token | `200`, `401`, `422`, `429` |
| `POST` | `/api/auth/logout` | Autenticado | Cerrar sesión y revocar token | `204`, `401` |
| `GET` | `/api/auth/me` | Autenticado | Perfil, negocio, sucursal, roles y permisos | `200`, `401` |
| `GET` | `/api/dashboard` | `dashboard.view` | KPIs, tendencia, top productos y alertas (`?from=&to=&branch_id=`) | `200`, `403`, `422` |
| `GET` | `/api/products` | `products.view` | Listado/búsqueda POS (`?q=&barcode=&category_id=&active=1`) | `200` |
| `POST` | `/api/products` | `products.create_edit` | Crear producto con unidades de conversión | `201`, `403`, `422` |
| `GET` | `/api/products/{id}` | `products.view` | Detalle de producto, unidades y stock por sucursal | `200`, `404` |
| `PUT` | `/api/products/{id}` | `products.create_edit` | Editar producto y presentaciones | `200`, `403`, `404`, `422` |
| `PATCH` | `/api/products/{id}/status` | `products.toggle_status` | Activar o desactivar producto (sin borrado físico) | `200`, `403`, `404` |
| `POST` | `/api/products/{id}/image` | `products.create_edit` | Subir fotografía a Supabase Storage (`multipart/form-data`) | `200`, `413`, `422` |
| `GET/POST` | `/api/categories` | `products.view` / `create_edit` | Listar y crear categorías | `200`, `201`, `422` |
| `GET/POST` | `/api/units` | `products.view` / `create_edit` | Listar y crear unidades de medida | `200`, `201`, `422` |
| `GET` | `/api/inventory` | `products.view` | Existencias actuales, valorización y estado de stock | `200`, `403` |
| `POST` | `/api/inventory/adjustments` | `inventory.adjust` | Ajuste manual positivo/negativo con motivo obligatorio | `201`, `403`, `409`, `422` |
| `GET` | `/api/sales` | `sales.view` | Historial de ventas filtrado por fecha, estado, vendedor | `200`, `403` |
| `POST` | `/api/sales` | `pos.access` | Registrar venta POS atómica (10 pasos + idempotencia) | `201`, `200` (replay), `403`, `409`, `422` |
| `GET` | `/api/sales/{id}` | `sales.view` | Detalle completo de venta, snapshots y pagos | `200`, `403`, `404` |
| `POST` | `/api/sales/{id}/void` | `sales.void` | Anular venta confirmada y reingresar inventario | `200`, `403`, `409`, `422` |
| `POST` | `/api/sales/{id}/returns` | `sales.return` | Devolución parcial o total de ítems | `201`, `403`, `409`, `422` |
| `GET` | `/api/sales/{id}/receipt` | `sales.view` | Datos estructurados o PDF del ticket térmico 58/80mm | `200`, `404` |
| `GET` | `/api/cash-sessions/current` | `cash.open_close` | Consultar sesión de caja activa del usuario | `200`, `404` |
| `POST` | `/api/cash-sessions/open` | `cash.open_close` | Abrir nueva sesión de caja | `201`, `409`, `422` |
| `POST` | `/api/cash-sessions/{id}/movements` | `cash.movement` | Registrar ingreso (`cash_in`) o retiro (`cash_out`) | `201`, `403`, `409`, `422` |
| `POST` | `/api/cash-sessions/{id}/close` | `cash.open_close` | Cerrar caja y calcular arqueo exacto | `200`, `403`, `409`, `422` |
| `GET/POST` | `/api/suppliers` | `suppliers.manage` | Listar y registrar proveedores | `200`, `201`, `422` |
| `GET/POST` | `/api/purchases` | `purchases.view` / `create` | Listar y crear órdenes de compra (`status = pending`) | `200`, `201`, `422` |
| `POST` | `/api/purchases/{id}/receive` | `purchases.receive` | Confirmar recepción, actualizar stock, `avg_cost` y Kardex | `200`, `403`, `409`, `422` |
| `POST` | `/api/purchases/{id}/cancel` | `purchases.cancel` | Cancelar orden pendiente con motivo | `200`, `403`, `409` |
| `GET` | `/api/kardex` | `kardex.view` | Consultar libro Kardex filtrado por producto, fecha, tipo | `200`, `403` |
| `GET` | `/api/reports/sales` | `reports.operational` | Reporte agregado y detallado de ventas | `200`, `403` |
| `GET` | `/api/reports/profits` | `reports.financial` | Utilidad bruta y márgenes con costo histórico | `200`, `403` |
| `GET` | `/api/reports/inventory` | `reports.operational` | Inventario valorizado y reposición | `200`, `403` |
| `GET` | `/api/reports/cash-sessions` | `reports.operational` | Historial de cierres y diferencias de caja | `200`, `403` |
| `GET` | `/api/reports/export` | `reports.export` | Descargar reporte o Kardex (`?type=sales&format=pdf|xlsx`) | `200`, `403`, `422` |
| `GET/POST/PUT` | `/api/users`, `/api/roles` | `users.manage` / `roles.manage` | Administración de usuarios y matriz de permisos | `200`, `201`, `403`, `422` |
| `GET` | `/api/audit-logs` | `audit.view` | Bitácora inmutable filtrable | `200`, `403` |
| `GET/PUT` | `/api/settings` | `settings.manage` | Configuración de negocio, moneda, tasa, tickets y tema | `200`, `403`, `422` |

### 5.3 Ejemplos de Payloads JSON Clave

#### A. Registrar Venta POS (`POST /api/sales`)
**Request (`Idempotency-Key: 9b2e8e4a-4e2c-41c8-8d61-2f17c89a0011`):**
```json
{
  "branch_id": 1,
  "cash_session_id": 12,
  "discount_total": "10.00",
  "notes": "Cliente frecuente",
  "items": [
    {
      "product_id": 14,
      "unit_id": 3,
      "quantity": "1.0000",
      "discount_amount": "0.00"
    },
    {
      "product_id": 22,
      "unit_id": 1,
      "quantity": "2.0000",
      "discount_amount": "0.00"
    }
  ],
  "payments": [
    {
      "method": "cash",
      "currency_code": "USD",
      "tendered_amount": "20.00"
    }
  ]
}
```

**Response (`201 Created`):**
```json
{
  "data": {
    "id": 1045,
    "sale_number": "VTA-001-001045",
    "status": "completed",
    "currency_code": "NIO",
    "exchange_rate": "36.6243",
    "subtotal": "680.00",
    "discount_total": "10.00",
    "tax_total": "0.00",
    "total": "670.00",
    "paid_total": "732.49",
    "change_total": "62.49",
    "sold_at": "2026-04-10T15:24:11-06:00",
    "items": [
      {
        "product_id": 14,
        "product_name": "Agua Pura 500ml",
        "sku": "BEB-001",
        "unit_name": "Caja x 24",
        "quantity": "1.0000",
        "conversion_factor": "24.0000",
        "base_quantity": "24.0000",
        "unit_price": "600.00",
        "line_total": "600.00"
      },
      {
        "product_id": 22,
        "product_name": "Galleta Salada Paquete",
        "sku": "SNK-019",
        "unit_name": "Unidad",
        "quantity": "2.0000",
        "conversion_factor": "1.0000",
        "base_quantity": "2.0000",
        "unit_price": "40.00",
        "line_total": "80.00"
      }
    ],
    "payments": [
      {
        "method": "cash",
        "currency_code": "USD",
        "exchange_rate": "36.6243",
        "tendered_amount": "20.00",
        "applied_amount_base": "670.00",
        "reference": null
      }
    ]
  }
}
```

#### B. Anular Venta (`POST /api/sales/{id}/void`)
**Request:**
```json
{
  "reason": "Error en selección de presentación por parte del cajero"
}
```

**Response (`200 OK`):**
```json
{
  "data": {
    "id": 1045,
    "sale_number": "VTA-001-001045",
    "status": "voided",
    "void_reason": "Error en selección de presentación por parte del cajero",
    "restored_items_count": 2,
    "kardex_movement_type": "sale_void_in"
  }
}
```

#### C. Recibir Compra (`POST /api/purchases/{id}/receive`)
**Request:**
```json
{
  "supplier_invoice": "FAC-88912",
  "items": [
    {
      "purchase_item_id": 301,
      "quantity_received": "5.0000",
      "unit_cost": "480.0000"
    }
  ]
}
```

**Response (`200 OK`):**
```json
{
  "data": {
    "id": 88,
    "purchase_number": "CMP-001-000088",
    "status": "received",
    "received_at": "2026-04-10T16:05:00-06:00",
    "total": "2400.00",
    "kardex_entries_created": 1
  }
}
```

#### D. Consulta de Kardex (`GET /api/kardex?product_id=14&from=2026-04-01&to=2026-04-10`)
**Response (`200 OK`):**
```json
{
  "data": [
    {
      "id": 5021,
      "created_at": "2026-04-10T16:05:00-06:00",
      "movement_type": "purchase_in",
      "direction": "IN",
      "reference_number": "CMP-001-000088",
      "quantity": "120.0000",
      "previous_balance": "18.0000",
      "new_balance": "138.0000",
      "unit_cost": "20.0000",
      "total_cost": "2400.00",
      "user_name": "María López",
      "reason": "Recepción de compra CMP-001-000088"
    }
  ],
  "meta": {
    "current_page": 1,
    "per_page": 50,
    "total": 1
  }
}
```
