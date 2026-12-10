# TechNiPos — Product Requirements Document (PRD)

> **Documento:** Especificación de Requisitos de Producto  
> **Producto:** TechNiPos (Sistema de gestión comercial para venta de productos en kioscos)  
> **Moneda Base:** Córdobas (`NIO` / `C$`) con soporte operativo `USD` (`$`)  
> **Alcance:** Versión 1.0 (Comercial, POS, Inventario, Compras, Kardex, Reportes, Seguridad, Configuración)

---

## 1. Resumen del Producto

**TechNiPos** resuelve el control operativo diario de kioscos y puntos de venta minoristas que comercializan productos de consumo masivo, bebidas, abarrotes, snacks o artículos varios en múltiples presentaciones (unidad suelta, paquete, caja).

El sistema garantiza que cada venta en mostrador, cada recepción de mercancía y cada movimiento de caja queden registrados con exactitud matemática, trazabilidad por usuario y visibilidad inmediata para la toma de decisiones del propietario.

### Fuera de Alcance (v1)
- Contabilidad fiscal completa (catálogo de cuentas contables, asientos de partida doble, balances generales o estados de resultados fiscales).
- Facturación electrónica tributaria directa ante autoridad fiscal (DGI).
- Gestión de nómina, planillas o cuentas por cobrar a crédito complejo (créditos a plazos/intereses).
- Manufactura o recetas con explosión de materiales (BOM).

---

## 2. Perfiles de Usuario y Matriz de Permisos

TechNiPos implementa Control de Acceso Basado en Roles (**RBAC**) con permisos granulares configurables mediante Spatie Permission. Los cuatro perfiles base vienen preconfigurados y pueden personalizarse o clonarse según las necesidades del comercio.

### 2.1 Definición de Perfiles

| Perfil | Rol Técnico | Responsabilidad Principal |
| :--- | :--- | :--- |
| **Administrador** | `admin` | Propietario o gerente general. Control total sobre configuración, usuarios, roles, precios, costos, márgenes, reportes financieros, sucursales y auditoría. |
| **Encargado de Kiosco** | `kiosk_manager` | Responsable operativo diario de la sucursal. Supervisa cajas, recibe compras, autoriza ajustes menores y devoluciones, gestiona catálogo operativo y consulta reportes del kiosco. |
| **Vendedor** | `seller` | Operador de mostrador (cajero POS). Abre/cierra su propia caja, registra ventas, imprime comprobantes y consulta precios/disponibilidad sin acceso a costos ni configuración. |
| **Supervisor** | `supervisor` | Perfil de control y auditoría. Acceso amplio de lectura a ventas, Kardex, cierres de caja, reportes y auditoría, más facultad opcional de autorizar anulaciones o verificar inventarios sin alterar la configuración del sistema. |

### 2.2 Matriz Detallada de Permisos Configurables

> **Leyenda:** `Sí` = Permitido por defecto · `Parcial` = Permitido con restricción de alcance/límite · `No` = Denegado por defecto (configurable por Administrador).

| Módulo | Permiso (`slug`) | Administrador | Encargado de Kiosco | Vendedor | Supervisor |
| :--- | :--- | :-: | :-: | :-: | :-: |
| **Dashboard** | `dashboard.view` (KPIs operativos) | Sí | Sí | Parcial (solo su caja) | Sí |
| **Dashboard** | `dashboard.view_profits` (Ver costos y utilidad) | Sí | Parcial | No | Sí |
| **Ventas POS** | `pos.access` (Usar pantalla POS y vender) | Sí | Sí | Sí | No |
| **Ventas POS** | `pos.apply_discount` (Aplicar descuentos hasta tope) | Sí (sin tope) | Sí (hasta tope %) | Parcial (configurable) | No |
| **Ventas POS** | `pos.override_price` (Cambiar precio en carrito) | Sí | No | No | No |
| **Ventas POS** | `sales.view` (Ver historial de ventas) | Sí (todas) | Sí (sucursal) | Parcial (propias) | Sí (todas) |
| **Ventas POS** | `sales.void` (Anular venta confirmada) | Sí | Sí (mismo día) | No | Sí |
| **Ventas POS** | `sales.return` (Registrar devolución parcial/total) | Sí | Sí | No | Sí |
| **Caja** | `cash.open_close` (Abrir y cerrar sesión de caja) | Sí | Sí | Sí (propia) | No |
| **Caja** | `cash.movement` (Registrar ingresos/retiros de caja) | Sí | Sí | Parcial (retiros parciales) | No |
| **Caja** | `cash.view_all` (Ver historial y arqueos de todos) | Sí | Sí | No | Sí |
| **Inventario** | `products.view` (Ver catálogo y precios de venta) | Sí | Sí | Sí | Sí |
| **Inventario** | `products.view_cost` (Ver costos de compra) | Sí | Sí | No | Sí |
| **Inventario** | `products.create_edit` (Crear/editar productos y unidades) | Sí | Sí | No | No |
| **Inventario** | `products.toggle_status` (Activar/desactivar productos) | Sí | Sí | No | No |
| **Inventario** | `inventory.adjust` (Realizar ajustes manuales de stock) | Sí | Sí (con motivo) | No | No |
| **Compras** | `purchases.view` (Consultar órdenes y recepciones) | Sí | Sí | No | Sí |
| **Compras** | `purchases.create` (Crear órdenes pendientes) | Sí | Sí | No | No |
| **Compras** | `purchases.receive` (Confirmar recepción de compra) | Sí | Sí | No | No |
| **Compras** | `purchases.cancel` (Cancelar orden pendiente) | Sí | Sí | No | No |
| **Compras** | `suppliers.manage` (Gestionar proveedores) | Sí | Sí | No | No |
| **Kardex** | `kardex.view` (Consultar historial de movimientos) | Sí | Sí | No | Sí |
| **Kardex** | `kardex.export` (Exportar Kardex a PDF/Excel) | Sí | Sí | No | Sí |
| **Reportes** | `reports.operational` (Ventas, productos, stock, caja) | Sí | Sí | No | Sí |
| **Reportes** | `reports.financial` (Utilidad bruta, valuación, márgenes) | Sí | No | No | Sí |
| **Reportes** | `reports.export` (Descargar PDF y Excel) | Sí | Sí | No | Sí |
| **Seguridad** | `users.manage` (Crear/editar/desactivar usuarios) | Sí | No | No | No |
| **Seguridad** | `roles.manage` (Configurar roles y permisos) | Sí | No | No | No |
| **Seguridad** | `audit.view` (Consultar bitácora de auditoría) | Sí | No | No | Sí |
| **Configuración** | `settings.manage` (Negocio, moneda, tickets, tema) | Sí | No | No | No |

---

## 3. Requisitos Funcionales por Módulo

### Módulo 1: Dashboard (Panel Ejecutivo)
- **RF-01.1 Indicadores Clave (KPIs):** Mostrar en tarjetas limpias de lectura inmediata:
  1. Ventas netas del período (`C$` y equivalente referencial `USD`).
  2. Cantidad de transacciones completadas y ticket promedio.
  3. Utilidad bruta estimada y margen porcentual (visible solo con `dashboard.view_profits`).
  4. Productos en alerta de stock bajo o agotados.
  5. Valor total del inventario a costo actual (restringido por permiso).
  6. Estado de la sesión de caja activa (abierta/cerrada, efectivo teórico esperado).
- **RF-01.2 Filtros Temporales:** Selector rápido con preajustes: *Hoy*, *Ayer*, *Últimos 7 días*, *Mes actual* y *Rango personalizado* (fecha inicio/fin), además de selector de sucursal cuando existan múltiples kioscos.
- **RF-01.3 Visualizaciones Analíticas:**
  - Gráfico de tendencia de ventas por hora (vista diaria) o por día (rangos mayores).
  - Desglose de ingresos por método de pago (Efectivo `C$`, Efectivo `USD`, Transferencia, Mixto).
  - Top 5 / Top 10 productos más vendidos por ingreso y por unidades.
- **RF-01.4 Panel de Alertas Accionables:** Lista directa de productos por debajo del `min_stock` con acceso rápido para generar orden de compra o revisar Kardex.

### Módulo 2: Ventas (POS) y Caja
- **RF-02.1 Búsqueda Ultrarrápida:** Campo único enfocado automáticamente para buscar por nombre parcial, SKU o escaneo de código de barras (compatible con lector USB HID y cámara del dispositivo móvil). Al detectar coincidencia exacta por código de barras, agrega el producto directo al carrito con sonido/confirmación visual sutil.
- **RF-02.2 Gestión de Carrito y Presentaciones:**
  - Mostrar ítems con unidad seleccionada (ej. `Unidad`, `Six-pack`, `Caja x 24`), cantidad editable con botones táctiles `+/-` o entrada numérica directa, precio unitario y subtotal.
  - Cambio dinámico de unidad de venta para productos con `product_units` configuradas, validando stock disponible en unidad base.
  - Indicación visual inmediata si la cantidad solicitada supera el stock disponible.
- **RF-02.3 Descuentos Controlados por Permiso:**
  - Descuento por ítem (porcentaje o monto fijo) y descuento global sobre la venta.
  - Si el usuario no posee `pos.apply_discount` o supera su porcentaje máximo permitido, el sistema bloquea la acción (o permite autorización con PIN/credencial de encargado/administrador en futuro flujo asistido).
- **RF-02.4 Métodos de Pago (Efectivo, Transferencia, Mixto y Multi-moneda):**
  - **Efectivo:** Permite recibir pago en `C$` (Córdobas), en `USD` (convirtiendo automáticamente a la tasa vigente configurada) o combinación de ambos, calculando el vuelto exacto en `C$`. Botones de denominaciones rápidas (`C$ 50`, `C$ 100`, `C$ 200`, `C$ 500`, `C$ 1000`, `Exacto`).
  - **Transferencia:** Permite registrar banco/canal y número de referencia obligatorio.
  - **Mixto:** Permite dividir el total de la venta en múltiples líneas de pago (`sale_payments`), exigiendo que la suma aplicada cubra el 100% del total antes de confirmar.
- **RF-02.5 Comprobante e Impresión:**
  - Generación inmediata de comprobante numerado secuencialmente por sucursal (ej. `VTA-001-000045`).
  - Vista de ticket optimizada para impresoras térmicas de **58mm** y **80mm** (`@media print` limpio), más descarga en PDF y opción de compartir/reimprimir desde historial.
- **RF-02.6 Anulaciones (`void`) y Devoluciones (`return`):**
  - **Anulación total:** Disponible para ventas confirmadas según permiso; exige motivo obligatorio, marca la venta como `voided`, revierte el saldo de inventario generando movimientos `sale_void_in` en Kardex y registra un egreso compensatorio en caja si fue en efectivo dentro de la sesión activa (o movimiento de reversa auditado).
  - **Devolución parcial o total:** Permite seleccionar productos y cantidades devueltas sin superar la cantidad originalmente vendida; reingresa stock mediante `sale_return_in` en Kardex y registra el reembolso correspondiente.
- **RF-02.7 Sesiones de Caja (Apertura, Movimientos y Arqueo):**
  - Apertura con monto inicial en efectivo (`opening_amount`) y nota opcional.
  - Registro de ingresos extraordinarios (`cash_in`) y retiros/gastos menores (`cash_out`) durante el turno con motivo obligatorio.
  - Cierre de caja ciego o asistido comparando efectivo esperado vs. efectivo contado, registrando sobrante o faltante (`difference_amount`) y generando resumen imprimible.

### Módulo 3: Inventario
- **RF-03.1 Catálogo de Productos:** Alta y edición con nombre, SKU único por negocio, código de barras principal (y códigos por presentación), categoría, unidad base, precio de venta base, costo referencial, indicador de impuesto aplicable, `min_stock` (stock mínimo de alerta), fotografía (subida a Supabase Storage con validación de formato/peso) y estado activo/inactivo.
- **RF-03.2 Categorías:** Gestión de categorías con nombre, descripción, estado y conteo de productos asociados.
- **RF-03.3 Unidades de Medida y Conversiones:**
  - Catálogo de unidades (`Unidad`, `Libra`, `Litro`, `Paquete`, `Docena`, `Caja`, etc.).
  - Por cada producto se define una **unidad base** (ej. `Unidad`) y cero o más **presentaciones compuestas** en `product_units` con `conversion_factor` exacto (ej. `Caja x 24` → `24.0000`, `Fardo x 12` → `12.0000`), código de barras propio opcional y precio específico de venta/compra.
  - Al vender `1 Caja x 24`, el sistema descuenta automáticamente `24.0000` unidades base de `stock_balances`.
- **RF-03.4 Monitoreo de Existencias y Alertas:** Vista tabular con stock actual en unidad base, equivalencia legible en presentación mayor (ej. `52 unid. · 2 cajas + 4`), estado visual (`Óptimo`, `Stock bajo`, `Agotado`), valorización y filtros por categoría o estado.
- **RF-03.5 Ajustes Manuales Autorizados:** Formulario controlado para ajustes positivos (`adjustment_in`) o negativos (`adjustment_out`, mermas, vencimientos, roturas, conteo físico) con selección de motivo tipificado, observación obligatoria y impacto inmediato en `stock_balances`, `stock_movements`, `kardex` y `audit_logs`.

### Módulo 4: Compras
- **RF-04.1 Gestión de Proveedores:** Registro de proveedores con nombre comercial, RUC/identificación, teléfono, correo, dirección, persona de contacto y estado activo/inactivo.
- **RF-04.2 Órdenes de Compra Pendientes (`pending`):**
  - Creación de orden asociando proveedor, fecha, moneda (`NIO` o `USD` con tasa de cambio), número de factura/referencia del proveedor y líneas de producto en cualquier unidad configurada (ej. comprar `5 Cajas x 24` a costo por caja).
  - Mientras está en estado `pending`, la orden es editable o cancelable y **no altera el inventario**.
- **RF-04.3 Recepción Confirmada (`received`):**
  - Permite confirmar la recepción total (o ajustar cantidades realmente recibidas antes de cerrar recepción) contra la orden pendiente.
  - Al confirmar recepción en una transacción atómica:
    1. Convierte las cantidades recibidas a unidad base (`qty × conversion_factor`).
    2. Incrementa `stock_balances.quantity`.
    3. Recalcula el costo promedio ponderado (`avg_cost`) y actualiza `last_cost` del producto.
    4. Genera registros `purchase_in` en `stock_movements` y `kardex`.
    5. Cambia la compra a estado `received` bloqueando ediciones posteriores.

### Módulo 5: Kardex (Trazabilidad Inmutable)
- **RF-05.1 Naturaleza Inmutable:** Vista histórica de solo lectura (*append-only*). Ningún usuario —ni siquiera el Administrador— puede editar o eliminar filas del Kardex.
- **RF-05.2 Los 7 Tipos de Movimiento Obligatorios:**

| # | Código (`movement_type`) | Nombre Funcional | Dirección | Origen |
| :-: | :--- | :--- | :-: | :--- |
| 1 | `opening_balance` | Saldo Inicial | Entrada (`+`) | Carga inicial de inventario |
| 2 | `purchase_in` | Entrada por Compra | Entrada (`+`) | Recepción confirmada de compra |
| 3 | `sale_out` | Salida por Venta | Salida (`-`) | Venta confirmada en POS |
| 4 | `sale_void_in` | Entrada por Anulación de Venta | Entrada (`+`) | Anulación total de venta |
| 5 | `sale_return_in` | Entrada por Devolución | Entrada (`+`) | Devolución parcial o total de cliente |
| 6 | `adjustment_in` | Ajuste Positivo | Entrada (`+`) | Ajuste manual autorizado (sobrante) |
| 7 | `adjustment_out` | Ajuste Negativo / Merma | Salida (`-`) | Ajuste manual autorizado (merma/daño/faltante) |

> *Nota multi-kiosco:* El catálogo de movimientos está preparado para habilitar `transfer_in` y `transfer_out` cuando se active la fase de traslados entre sucursales.

- **RF-05.3 Campos Obligatorios de Cada Fila del Kardex:**
  - Fecha y hora exacta del movimiento.
  - Sucursal (`branch_id`) y Producto (SKU + nombre).
  - Tipo de movimiento y dirección (`IN` / `OUT`).
  - Referencia documental enlazable (ej. `VTA-001-000120`, `CMP-001-000018`, `AJU-001-000004`).
  - Cantidad en unidad base (`quantity`).
  - Saldo anterior (`previous_balance`) y Saldo posterior (`new_balance`), verificando `new_balance = previous_balance ± quantity`.
  - Costo unitario histórico (`unit_cost`) y valor total del movimiento (`total_cost`).
  - Usuario responsable (`user_id`) y motivo/observación.
- **RF-05.4 Filtros y Exportación:** Filtrado por producto, rango de fechas, tipo de movimiento, usuario y sucursal, con exportación fiel a PDF y Excel.

### Módulo 6: Reportes
- **RF-06.1 Catálogo de Reportes:**
  1. **Ventas detalladas y resumidas:** Por período, vendedor, método de pago y moneda.
  2. **Productos más vendidos y rotación:** Ranking por unidades vendidas, ingresos y contribución.
  3. **Utilidad bruta y márgenes:** Ingresos netos menos costo histórico snapshot (`sale_items.unit_cost`), utilidad y margen % por producto/categoría.
  4. **Inventario actual y valorizado:** Existencias en unidad base, costo promedio, valor total en inventario y alertas de reposición.
  5. **Compras por proveedor y período:** Órdenes pendientes vs. recibidas y montos invertidos.
  6. **Arqueos y cierres de caja:** Historial de sesiones, efectivo esperado vs. contado y diferencias.
  7. **Control de excepciones:** Anulaciones, devoluciones, descuentos aplicados y ajustes de inventario.
- **RF-06.2 Exportaciones:** Todo reporte soporta descarga en **PDF** (encabezado de negocio, filtros aplicados, fecha de generación, totales alineados) y **Excel (`.xlsx`)** con columnas tipadas listas para análisis.

### Módulo 7: Seguridad
- **RF-07.1 Gestión de Usuarios:** Creación, edición, asignación de sucursal(es), asignación de rol, restablecimiento de contraseña y activación/desactivación inmediata (revocando sesiones activas al desactivar).
- **RF-07.2 Gestión de Roles y Permisos:** Interfaz matricial para crear/editar roles y activar/desactivar permisos por módulo, impidiendo dejar al negocio sin al menos un usuario Administrador activo.
- **RF-07.3 Bitácora de Auditoría (`audit_logs`):** Registro automático e inmutable de eventos críticos: inicio/cierre de sesión, fallos reiterados, anulación de ventas, devoluciones, ajustes de inventario, recepción de compras, cambios de precio/costo, modificación de roles/permisos y cambios en configuración de moneda o negocio. Incluye `old_values`, `new_values`, IP, User-Agent, usuario y marca temporal.

### Módulo 8: Configuración
- **RF-08.1 Perfil de Negocio y Sucursal:** Razón/nombre comercial, RUC opcional, logotipo (Supabase Storage), dirección, teléfono, prefijos de numeración documental (`VTA`, `CMP`, `AJU`), zona horaria (`America/Managua`).
- **RF-08.2 Monedas y Tasa de Cambio:** Moneda principal (`NIO` / `C$`), habilitación de moneda secundaria (`USD` / `$`), tasa de cambio oficial/comercial vigente editable con registro de auditoría.
- **RF-08.3 Configuración de POS e Impresión:** Ancho de ticket (`58mm` / `80mm`), encabezado/pie personalizado de comprobante, impresión automática tras cobrar, política de tope máximo de descuento por rol, obligatoriedad de caja abierta.
- **RF-08.4 Apariencia y Preferencias de Usuario:** Selección de paleta de diseño (*Mercado* por defecto + paletas configurables), modo claro / oscuro, y densidad de interfaz (*Cómoda* vs. *Compacta*).

---

## 4. Las 10 Reglas de Negocio Obligatorias

| ID | Regla de Negocio | Mecanismo de Cumplimiento |
| :--- | :--- | :--- |
| **RN-01** | **Precisión Decimal Exacta** | Todos los montos se almacenan en `DECIMAL(14,2)` y las cantidades, costos unitarios y factores de conversión en `DECIMAL(14,4)`. El backend realiza todos los cálculos con `bcmath` (redondeo `HALF_UP` al consolidar líneas); queda prohibido usar `float` para cálculos monetarios. |
| **RN-02** | **Protección de Stock y Bloqueo Pesimista** | No se permiten saldos negativos de inventario en v1. Toda operación que descuente stock ejecuta `SELECT ... FOR UPDATE` sobre `stock_balances` ordenando por `product_id ASC` dentro de una transacción ACID para evitar condiciones de carrera y *deadlocks*. |
| **RN-03** | **Snapshots Inmutables de Precio y Costo** | `sale_items` y `purchase_items` congelan `product_name`, `sku`, `unit_name`, `conversion_factor`, `unit_price` y `unit_cost` al instante de la transacción. Cambios futuros en el catálogo nunca alteran reportes ni márgenes históricos. |
| **RN-04** | **Idempotencia en Operaciones Críticas** | El registro de ventas, anulaciones, devoluciones, recepciones de compra y ajustes exige un `idempotency_key` (UUID v4) único. Reintentos por inestabilidad de red devuelven la respuesta original sin duplicar cobros ni descontar stock dos veces. |
| **RN-05** | **Sin Borrado Físico de Entidades Comerciales** | Productos, categorías, proveedores, usuarios, ventas, compras y sesiones de caja nunca se eliminan con `DELETE` físico; se desactivan (`is_active = false` / `deleted_at`) o se anulan (`status = 'voided'`) manteniendo intacto el historial. |
| **RN-06** | **Kardex y Auditoría Inmutables (*Append-Only*)** | Las tablas `kardex`, `stock_movements` y `audit_logs` solo admiten inserciones. Cualquier error operativo se corrige mediante un nuevo movimiento compensatorio vinculado al documento original. |
| **RN-07** | **Control Único en Unidad Base** | Todo inventario físico y costo promedio se controla en la unidad base del producto. Las presentaciones compuestas (`product_units`) solo traducen la cantidad al entrar o salir (`base_qty = qty × conversion_factor`). |
| **RN-08** | **Caja Activa Obligatoria para Ventas en Efectivo** | Toda venta POS con pago en efectivo o mixto requiere una sesión de caja abierta (`cash_sessions.status = 'open'`) del usuario/sucursal correspondiente, vinculando el pago a `cash_movements` para cuadre exacto. |
| **RN-09** | **Separación Compra Pendiente vs. Recepción** | Las compras en estado `pending` no suman inventario ni escriben en Kardex. Solo la confirmación explícita de recepción (`received`) actualiza `stock_balances`, recalcula costo promedio e inserta `purchase_in` en Kardex. |
| **RN-10** | **Doble Verificación de Permisos y Motivo Obligatorio** | Todo permiso sensible (descuentos, anulaciones, devoluciones, ajustes, cambios de precio/configuración) se valida en interfaz y en servidor (`Spatie Permission` + Policies). Acciones de excepción requieren `reason` no vacío guardado en auditoría. |

---

## 5. Requisitos No Funcionales (RNF)

### 5.1 Experiencia Responsive y PWA
- Diseño **Mobile-First** completamente operativo desde `320px` hasta pantallas de escritorio `1536px+`.
- Instalable como **Progressive Web App (PWA)** con manifiesto, íconos y caché de assets estáticos.
- Indicador visible de estado de conexión (en línea / sin conexión) bloqueando envíos duplicados mientras no exista confirmación del servidor.

### 5.2 Compatibilidad de Navegadores y Periféricos
- Soporte oficial para las últimas 2 versiones estables de Google Chrome, Microsoft Edge, Mozilla Firefox y Safari (macOS/iOS).
- Compatibilidad nativa con lectores de código de barras USB/Bluetooth en modo emulación de teclado (HID), cámara web para escaneo en móvil/tablet e impresoras térmicas de 58mm/80mm mediante diálogo estándar del navegador o servicio local de impresión.

### 5.3 Rendimiento
- Búsqueda de productos en POS: `< 150 ms` (p95) en catálogos de hasta 10,000 productos.
- Registro completo de venta POS (transacción atómica): `< 400 ms` (p95).
- Carga inicial de Dashboard con KPIs del día: `< 600 ms` (p95).

### 5.4 Seguridad y Privacidad
- Transporte cifrado obligatorio mediante HTTPS/TLS 1.2+.
- Autenticación segura con Laravel Sanctum (cookies `HttpOnly`, `SameSite=Lax`, protección CSRF para SPA/Inertia y tokens revocables para API).
- Protección contra inyección SQL (ORM Eloquent + consultas parametrizadas), XSS (escape React + CSP) y fuerza bruta (`rate limiting` en login y endpoints críticos).
- Contraseñas almacenadas con `Argon2id` o `Bcrypt`.

### 5.5 Disponibilidad, Respaldo y Recuperación
- Disponibilidad objetivo del servicio: `99.5%` mensual sobre Google Cloud Run + Supabase.
- Respaldos automáticos diarios de PostgreSQL en Supabase con verificación periódica de restauración y retención mínima de 7 días (escalable a PITR en producción).
