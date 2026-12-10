# TechNiPos — Plan de Implementación y Estrategia de Calidad

> **Documento:** Hoja de Ruta de Ejecución (9 Fases)  
> **Duración Estimada:** **10 – 13 semanas** (equipo base de 1–2 ingenieros Full-Stack + revisión QA continua)  
> **Criterio de Avance:** Ninguna fase se cierra sin cumplir sus criterios de aceptación y pruebas automatizadas en verde.

---

## 1. Mapa de Dependencias entre Fases

```mermaid
flowchart LR
    F1["Fase 1 (Sem 1-2): Fundaciones, Supabase y Design System"] --> F2["Fase 2 (Sem 3): Seguridad, RBAC y Configuración"]
    F2 --> F3["Fase 3 (Sem 4-5): Catálogo, Unidades y Storage"]
    F3 --> F4["Fase 4 (Sem 6): Stock Balances, Kardex y Ajustes"]
    F4 --> F5["Fase 5 (Sem 7): Compras, Proveedores y Recepción"]
    F4 --> F6["Fase 6 (Sem 8-9): Caja y Motor Transaccional POS"]
    F5 --> F7["Fase 7 (Sem 10): Anulaciones, Devoluciones e Impresión"]
    F6 --> F7
    F7 --> F8["Fase 8 (Sem 11): Dashboard, Reportes y Exportaciones"]
    F8 --> F9["Fase 9 (Sem 12-13): QA Integral, PWA y Despliegue Prod"]
```

---

## 2. Desglose Detallado en 9 Fases

### Fase 1: Fundaciones, Infraestructura, Supabase y Design System *(Semanas 1–2)*
- **Objetivos:** Inicializar el monolito modular Laravel + Inertia + React + TypeScript + Tailwind CSS, configurar conexión SSL a Supabase PostgreSQL, migraciones base de las 21 tablas, utilidades `DecimalMath` (`bcmath`) y el núcleo visual del Design System (*Mercado*, tipografía, iconos Lucide y App Shell responsive).
- **Entregables Verificables:**
  - Repositorio configurado con PHP 8.3+, Laravel, Inertia, React/TS (`strict: true`), Tailwind, Lucide, Zod y Pest.
  - Migraciones ejecutables sobre Supabase PostgreSQL con todas las restricciones `UNIQUE`, `CHECK` e índices compuestos.
  - Librería interna `app/Domain/Shared/Math/DecimalMath.php` probada con Pest.
  - Tokens CSS (*Mercado*, modo claro/oscuro, densidad) y componentes base (`Button`, `Input`, `EditorialTable`, `Drawer`, `Modal`, `Badge`, `AppShellLayout` responsive).
- **Criterios de Aceptación:**
  - `php artisan migrate:fresh --seed` ejecuta sin errores en Supabase PostgreSQL.
  - El App Shell cambia correctamente entre Bottom Nav (`320px–767px`), Sidebar compacto (`768px–1023px`) y Sidebar completo (`1024px+`).
  - Cero emojis en componentes UI; fuentes `Manrope`, `Inter` e `IBM Plex Mono` cargando correctamente.

### Fase 2: Seguridad, Autenticación, RBAC y Configuración Base *(Semana 3)*
- **Objetivos:** Implementar autenticación con Sanctum, los 4 roles base (`admin`, `kiosk_manager`, `seller`, `supervisor`) con Spatie Permission, contexto `business_id`/`branch_id`, bitácora `audit_logs` y módulo de Configuración.
- **Entregables Verificables:**
  - Login/Logout seguro, middleware `EnsureActiveBusinessBranch` y `AuditLogger`.
  - Pantallas de gestión de Usuarios, matriz editable de Roles/Permisos y visor de `audit_logs`.
  - Pantalla de Configuración: datos del negocio/kiosco, moneda `NIO` (`C$`), soporte `USD` (`$`) con tasa de cambio, configuración de ticket, paleta, modo claro/oscuro y densidad.
- **Criterios de Aceptación:**
  - Un usuario sin permiso recibe `403 Forbidden` tanto en UI (acción oculta) como en llamada directa a `/api/*`.
  - Desactivar un usuario revoca inmediatamente su acceso sin borrar físicamente el registro.
  - Todo cambio de rol, permiso o tasa de cambio genera una fila inmutable en `audit_logs` con `old_values` y `new_values`.

### Fase 3: Catálogo de Productos, Categorías, Unidades de Conversión y Storage *(Semanas 4–5)*
- **Objetivos:** Construir el módulo de catálogo con categorías, unidades base, presentaciones compuestas (`product_units`) y subida segura de fotografías hacia Supabase Storage.
- **Entregables Verificables:**
  - CRUD completo (sin borrado físico) para Categorías, Unidades y Productos con soporte multi-presentación (ej. `Unidad` + `Caja x 24`).
  - `UnitConversionService` y `ProductImageStorageService` integrado a Supabase Storage (`product-images`).
  - Endpoint optimizado `GET /api/products` para búsqueda instantánea por nombre, SKU y código de barras (tanto código base como código de presentación).
- **Criterios de Aceptación:**
  - Se puede crear un producto con unidad base `Unidad` y presentación `Caja x 24` (`conversion_factor = 24.0000`) con precios y códigos de barras independientes.
  - Las imágenes se validan (MIME/tamaño), se almacenan en Supabase Storage y se muestran en catálogo y POS.
  - La búsqueda POS responde en `< 150 ms` sobre un catálogo de prueba de 2,000+ productos.

### Fase 4: Motor de Inventario, Stock Balances, Kardex Inmutable y Ajustes *(Semana 6)*
- **Objetivos:** Implementar la fuente de verdad de inventario en unidad base, bloqueos pesimistas, libro Kardex *append-only* con los 7 tipos de movimiento y flujo de ajustes manuales autorizados.
- **Entregables Verificables:**
  - `StockLockService` (`SELECT ... FOR UPDATE` ordenado por `product_id ASC`) y `RecordKardexEntryAction`.
  - Pantalla de Inventario con existencias en unidad base, equivalencia en presentación mayor, alertas de `min_stock` y Drawer de Ajuste Manual (`adjustment_in` / `adjustment_out`) con motivo obligatorio.
  - Pantalla de Kardex filtrable por producto, fechas, tipo de movimiento y usuario.
- **Criterios de Aceptación:**
  - Ningún ajuste negativo permite dejar `stock_balances.quantity < 0`.
  - Cada fila de `kardex` cumple estrictamente `new_balance = previous_balance ± quantity` y coincide con `stock_balances`.
  - Reenviar un ajuste con la misma `idempotency_key` no duplica el movimiento.

### Fase 5: Compras, Proveedores, Órdenes Pendientes y Recepción *(Semana 7)*
- **Objetivos:** Construir gestión de proveedores, ciclo de compra en dos etapas (`pending` → `received`) y recálculo exacto del costo promedio ponderado (`avg_cost`).
- **Entregables Verificables:**
  - CRUD de Proveedores y módulo de Compras con soporte de moneda `NIO` y `USD`.
  - `CreatePurchaseOrderAction` (estado `pending` sin tocar inventario), cancelación controlada y `ReceivePurchaseAction` (transacción atómica con conversión a unidad base, `WeightedAverageCostService` y asiento `purchase_in` en Kardex).
- **Criterios de Aceptación:**
  - Crear una compra `pending` deja intactos `stock_balances` y `kardex`.
  - Confirmar la recepción de `5 Cajas x 24` suma exactamente `120.0000` unidades base, actualiza `avg_cost` y `last_cost` con `bcmath`, e inserta `purchase_in` en Kardex.
  - Una compra `received` no puede volver a editarse ni recibirse dos veces (`idempotency_key` + validación de estado).

### Fase 6: Caja y Motor Transaccional de Ventas POS *(Semanas 8–9)*
- **Objetivos:** Implementar apertura/movimientos/cierre de caja y la experiencia completa del Punto de Venta POS respaldada por la transacción atómica de 10 pasos.
- **Entregables Verificables:**
  - Módulo de Caja (`OpenCashSessionAction`, `RecordCashMovementAction`, `CloseCashSessionAction`) con cálculo exacto de efectivo esperado y diferencias.
  - Pantalla POS responsive (Desktop split-view, Tablet táctil, Móvil con Sheet de carrito), búsqueda rápida, selección de unidad, descuentos validados por rol/tope y modal de pago (`Efectivo C$/USD`, `Transferencia`, `Mixto`).
  - `CreateSaleAction` cumpliendo los 10 pasos transaccionales, snapshots de precio/costo y generación de `sale_out` en Kardex.
- **Criterios de Aceptación:**
  - Ventas simultáneas por la última unidad disponible: exactamente una responde `201 Created` y la otra `409 Conflict` (`INSUFFICIENT_STOCK`), sin *deadlocks* ni stock negativo.
  - Pagos en `USD` y mixtos calculan el vuelto en `C$` con exactitud de centavos (`bcmath`).
  - Modificar posteriormente el precio o costo de un producto no altera los totales ni márgenes de ventas ya registradas.

### Fase 7: Anulaciones, Devoluciones, Impresión Térmica y Periféricos *(Semana 10)*
- **Objetivos:** Completar el ciclo post-venta (anulaciones y devoluciones auditadas), impresión de comprobantes térmicos `58mm`/`80mm` y soporte fluido para lector USB HID y cámara móvil.
- **Entregables Verificables:**
  - `VoidSaleAction` (`sale_void_in`) y `ReturnSaleAction` (`sale_return_in`) con motivo obligatorio, validación de cantidades devueltas y reverso en `cash_movements`.
  - Plantilla térmica `@media print` (`58mm` y `80mm`) + versión PDF descargable desde POS e historial de ventas.
  - Hooks `useBarcodeScanner` (USB HID) y escaneo por cámara en móvil/tablet + atajos de teclado (`F2`, `F4`, `F8`, `F9`, `Esc`).
- **Criterios de Aceptación:**
  - Anular una venta devuelve exactamente la cantidad base vendida al inventario y crea su asiento `sale_void_in` en Kardex.
  - No es posible devolver una cantidad superior a la vendida originalmente (incluyendo múltiples devoluciones parciales acumuladas).
  - El comprobante térmico imprime limpio, legible y sin cortes en rollo de `58mm` y `80mm`.

### Fase 8: Dashboard Ejecutivo, Reportes Analíticos y Exportaciones PDF/Excel *(Semana 11)*
- **Objetivos:** Entregar visibilidad gerencial inmediata en el Dashboard y todos los reportes operativos/financieros con descargas fieles en PDF y Excel (`.xlsx`).
- **Entregables Verificables:**
  - Dashboard con filtros temporales (*Hoy*, *Ayer*, *7 días*, *Mes*, *Personalizado*), KPIs, gráficos Recharts (tendencia de ventas y desglose por método de pago), Top productos y alertas accionables de stock bajo.
  - Reportes: Ventas, Utilidad Bruta y Márgenes (protegido por `reports.financial`), Inventario Valorizado, Compras por Proveedor, Cierres de Caja y Excepciones/Anulaciones.
  - Exportadores server-side PDF (DomPDF) y Excel (Maatwebsite Excel) para todos los reportes y Kardex.
- **Criterios de Aceptación:**
  - Los totales de reportes de ventas y utilidad coinciden al centavo con la suma de `sales` y `sale_items` del período.
  - Usuarios sin `dashboard.view_profits` ni `reports.financial` nunca reciben costos ni utilidades en las respuestas JSON del servidor.
  - Los archivos PDF y `.xlsx` descargan correctamente con encabezado del negocio, filtros aplicados y totales alineados.

### Fase 9: Endurecimiento, QA Integral, PWA y Despliegue a Producción *(Semanas 12–13)*
- **Objetivos:** Ejecutar auditoría completa de calidad, habilitar experiencia PWA, configurar CI/CD y desplegar sobre Firebase Hosting + Google Cloud Run conectados a Supabase.
- **Entregables Verificables:**
  - Manifiesto PWA, Service Worker para caché de shell/assets y banner de estado offline con protección contra envíos duplicados.
  - Dockerfile multi-stage optimizado (Nginx + PHP-FPM 8.3 + `bcmath` + OPcache), configuración `firebase.json` (rewrites `/api/**` y rutas app hacia Cloud Run) y secretos en Secret Manager.
  - Suite completa de pruebas en verde + guía de operación y prueba documentada de respaldo/restauración en Supabase.
- **Criterios de Aceptación:**
  - Smoke tests de flujo completo (Compra → Inventario → Apertura Caja → Venta POS → Ticket → Anulación → Kardex → Reporte PDF/Excel → Cierre Caja) exitosos en entorno productivo.
  - Pruebas de carga básica y concurrencia superadas cumpliendo objetivos de latencia (`POS checkout p95 < 400 ms`).
  - Plan de respaldo y restauración verificado con éxito en base de datos de prueba.

---

## 3. Estrategia Integral de Pruebas

| Categoría | Qué se Verifica | Herramienta / Método |
| :--- | :--- | :--- |
| **1. Concurrencia e Idempotencia** | Ventas simultáneas por la última unidad (prueba paralela real contra PostgreSQL verificando `SELECT ... FOR UPDATE`), prevención de *deadlocks* con productos en orden inverso, reenvío repetido con igual `Idempotency-Key`. | Pest + procesos concurrentes contra PostgreSQL |
| **2. Integridad Financiera y de Inventario** | Cálculos `bcmath` sin deriva decimal en ventas multi-unidad (`Caja x 24`), pagos mixtos `NIO + USD`, costo promedio ponderado tras compras, snapshots inmutables tras editar catálogo, y consistencia matemática `SUM(kardex) == stock_balances`. | Pest (Unit + Feature Tests) |
| **3. Seguridad y Permisos (RBAC)** | Cada endpoint probado contra los 4 roles (`admin`, `kiosk_manager`, `seller`, `supervisor`), bloqueo de costos/utilidades a `seller`, aislamiento estricto entre negocios/sucursales (anti-IDOR), rate limiting en login y registro en `audit_logs`. | Pest Feature Tests + Matriz de Permisos |
| **4. Responsive, Accesibilidad y Temas** | Verificación visual y funcional en los 6 breakpoints (`320px`, `375px`, `768px`, `1024px`, `1280px`, `1536px`), contraste WCAG AA en modo claro/oscuro, densidad compacta/cómoda, tablas editoriales y PWA instalable. | Revisión manual multidispositivo + Playwright / Vitest |
| **5. Periféricos e Impresión** | Lectura con escáner USB HID (sin foco manual en input), lectura con cámara móvil, impresión física o emulación `@media print` en `58mm` y `80mm`, integridad de archivos PDF y `.xlsx`. | Pruebas con hardware real / emulación navegador |
| **6. Respaldo y Recuperación** | Verificación de backups automáticos en Supabase, simulación de restauración de dump en base de datos secundaria e integridad post-restauración de Kardex, ventas y cierres. | Procedimiento controlado pre-lanzamiento |

---

## 4. Riesgos Técnicos Clave y Mitigaciones

| Riesgo | Impacto | Mitigación Planificada |
| :--- | :--- | :--- |
| **Incompatibilidad de `FOR UPDATE` con pooler en modo incorrecto** | Alto | Configurar conexión PostgreSQL de Supabase validando soporte transaccional de bloqueos fila por fila desde la Fase 1 y probar concurrencia real en Fase 6. |
| **Cortes de internet en kioscos causando ventas duplicadas** | Alto | Obligar `Idempotency-Key` en cliente/servidor, bloquear botón *Cobrar* mientras la petición está en vuelo y mostrar estado claro de conectividad. |
| **Descuadre por redondeo entre JS y PHP** | Medio | Serializar montos como `string` desde la API, ejecutar toda la aritmética oficial exclusivamente con `bcmath` en Laravel y restringir cálculos en React a previsualización. |
| **Latencia en cold-start de Cloud Run durante hora pico** | Medio | Configurar `min-instances = 1` en producción para el horario comercial del kiosco y optimizar imagen Docker con OPcache precargado. |
| **Variaciones entre impresoras térmicas económicas** | Medio | Usar plantilla HTML/CSS `@media print` monocromática de ancho fijo configurable (`58mm` / `80mm`) y ofrecer descarga PDF alternativa universal. |
