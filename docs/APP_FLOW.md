# TechNiPos — Flujos de Navegación y Procesos de Negocio (APP FLOW)

> **Documento:** Arquitectura de Navegación y Diagramas Operativos  
> **Producto:** TechNiPos  
> **Cobertura:** Navegación Responsive (Móvil / Tablet / PC), Venta POS y Anulación, Compras, Inventario/Ajustes y Caja

---

## 1. Mapa de Navegación Responsive

TechNiPos adapta su estructura de navegación al ancho del dispositivo sin ocultar funcionalidades críticas, respetando en todo momento los permisos del rol autenticado.

| Viewport | Contenedor de Navegación | Estructura |
| :--- | :--- | :--- |
| **Móvil (`320px–767px`)** | **Bottom Navigation** fija (4 accesos: *Inicio*, *POS*, *Inventario*, *Menú*) + Drawer lateral deslizable | Prioriza el cobro rápido con pulgar y consulta de stock en movimiento; el resto de módulos se abre desde *Menú*. |
| **Tablet (`768px–1023px`)** | **Sidebar compacto** (`64px`, solo iconos con tooltip y expansión táctil) + barra superior contextual | Maximiza el área del mostrador POS (grilla de productos + carrito lado a lado) manteniendo acceso en 1 toque a todos los módulos. |
| **Escritorio (`1024px+`)** | **Sidebar completo** (`248px`, colapsable) con grupos semánticos + barra superior (sucursal, tasa USD, estado de caja, usuario) | Acceso directo a los 8 módulos, atajos de teclado y vistas tabulares completas. |

```mermaid
flowchart TD
    LOGIN["Inicio de Sesión (Sanctum)"] --> GUARD{"Sesión y Rol Válidos?"}
    GUARD -->|No| LOGIN
    GUARD -->|Sí| SHELL["App Shell Responsive (Filtro de Permisos RBAC)"]

    SHELL --> MOB["Móvil (320px-767px): Bottom Nav + Drawer"]
    SHELL --> TAB["Tablet (768px-1023px): Sidebar Compacto (64px)"]
    SHELL --> DESK["PC (1024px+): Sidebar Completo (248px)"]

    MOB --> MODS["Módulos Autorizados"]
    TAB --> MODS
    DESK --> MODS

    MODS --> M1["1. Dashboard (/dashboard) - KPIs, Gráficos, Alertas"]
    MODS --> M2["2. Ventas POS (/pos) y Historial (/sales)"]
    MODS --> M3["3. Caja (/cash-register) - Apertura, Movimientos, Cierre"]
    MODS --> M4["4. Inventario (/inventory) - Productos, Categorías, Unidades, Ajustes"]
    MODS --> M5["5. Compras (/purchases) - Órdenes, Recepciones, Proveedores"]
    MODS --> M6["6. Kardex (/kardex) - Historial Inmutable y Exportación"]
    MODS --> M7["7. Reportes (/reports) - Analítica y Descargas PDF/Excel"]
    MODS --> M8["8. Seguridad (/security) - Usuarios, Roles, Auditoría"]
    MODS --> M9["9. Configuración (/settings) - Negocio, Moneda, Tickets, Tema"]
```

---

## 2. Flujo de Venta POS (Cobro Atómico y Anulación / Devolución)

### 2.1 Proceso de Venta en Mostrador

1. **Verificación previa:** El cajero entra a `/pos`. El sistema verifica si existe una sesión de caja abierta (`cash_sessions.status = 'open'`) para habilitar pagos en efectivo o mixto.
2. **Selección de productos:** El cajero busca por nombre, SKU o escanea código de barras (lector USB HID o cámara). Si el producto tiene presentaciones (`product_units`, ej. *Caja x 24*), puede cambiar la unidad en el carrito; el sistema calcula la equivalencia en unidad base.
3. **Descuentos controlados:** Si aplica descuento por línea o global, el frontend y el backend validan `pos.apply_discount` y el tope porcentual del rol.
4. **Cobro y Multi-moneda:** Al pulsar *Cobrar* (`F8`), elige:
   - **Efectivo:** Ingresa monto recibido en `C$` y/o `USD` (convertido con la tasa vigente); se calcula el vuelto exacto en `C$`.
   - **Transferencia:** Selecciona canal/banco y digita la referencia.
   - **Mixto:** Combina dos o más líneas de pago hasta cubrir el 100% del total.
5. **Confirmación idempotente:** El cliente genera un `idempotency_key` (UUID v4) y envía `POST /api/sales`.
6. **Transacción atómica en servidor:** Adquiere `SELECT ... FOR UPDATE` sobre `stock_balances`, valida existencias, persiste `sales`, `sale_items` (con snapshots de precio/costo), `sale_payments`, descuenta `stock_balances`, registra `sale_out` en `stock_movements` y `kardex`, registra el efectivo en `cash_movements` y audita la operación.
7. **Comprobante:** Muestra el resumen de venta y vuelto, dispara impresión térmica (`58mm`/`80mm`) o descarga PDF, y limpia el carrito dejando el foco listo en el buscador para el siguiente cliente.

```mermaid
flowchart TD
    START(["Inicio en Pantalla POS"]) --> CHECK_CASH{"Caja Abierta?"}
    CHECK_CASH -->|No| OPEN_PROMPT["Sugerir Apertura de Caja (Solo Transferencia o Abrir Turno)"]
    OPEN_PROMPT --> START
    CHECK_CASH -->|Sí| SEARCH["Buscar por Nombre / SKU / Escáner Código de Barras"]

    SEARCH --> ADD["Agregar al Carrito y Seleccionar Unidad (Unidad / Paquete / Caja)"]
    ADD --> STOCK_UI{"Cantidad Base <= Stock Visible?"}
    STOCK_UI -->|No| WARN_UI["Mostrar Alerta de Stock Insuficiente"]
    WARN_UI --> ADD
    STOCK_UI -->|Sí| DISC{"Aplicar Descuento?"}

    DISC -->|Sí| PERM_DISC{"Tiene Permiso pos.apply_discount y Dentro de Tope?"}
    PERM_DISC -->|No| DENY_DISC["Bloquear Descuento"]
    DENY_DISC --> PAY
    PERM_DISC -->|Sí| APPLY_DISC["Aplicar Descuento en Carrito"]
    APPLY_DISC --> PAY
    DISC -->|No| PAY["Modal de Pago: Efectivo (C$ / USD), Transferencia o Mixto"]

    PAY --> VALID_PAY{"Suma de Pagos >= Total Venta?"}
    VALID_PAY -->|No| PAY
    VALID_PAY -->|Sí| SEND["POST /api/sales con Idempotency-Key (UUID)"]

    SEND --> TX_IDEM{"Idempotency-Key Ya Procesada?"}
    TX_IDEM -->|Sí| REPLAY["Retornar Venta Existente (X-Idempotency-Replayed: true)"]
    TX_IDEM -->|No| TX_LOCK["Transacción ACID: SELECT ... FOR UPDATE en stock_balances (product_id ASC)"]

    TX_LOCK --> TX_STOCK{"Stock Real Suficiente para Todos los Ítems?"}
    TX_STOCK -->|No| ROLLBACK["ROLLBACK y Retornar 409 Conflict (Stock Insuficiente)"]
    ROLLBACK --> ADD

    TX_STOCK -->|Sí| TX_WRITE["Insertar sales + sale_items (Snapshots) + sale_payments"]
    TX_WRITE --> TX_INV["Descontar stock_balances + Insertar stock_movements y kardex (sale_out)"]
    TX_INV --> TX_CASH["Insertar cash_movements (Efectivo) + audit_logs + COMMIT"]
    TX_CASH --> RECEIPT["Mostrar Vuelto + Imprimir Ticket Térmico 58/80mm o PDF"]
    REPLAY --> RECEIPT
    RECEIPT --> DONE(["Limpiar Carrito y Enfocar Buscador"])
```

### 2.2 Flujo de Anulación (`void`) y Devolución (`return`)

```mermaid
flowchart TD
    HIST(["Historial de Ventas (/sales)"]) --> SELECT["Seleccionar Venta en Estado completed"]
    SELECT --> ACTION{"Tipo de Operación"}

    ACTION -->|Anulación Total| PERM_V{"Permiso sales.void?"}
    ACTION -->|Devolución Parcial/Total| PERM_R{"Permiso sales.return?"}

    PERM_V -->|No| DENY["403 Forbidden"]
    PERM_R -->|No| DENY

    PERM_V -->|Sí| REASON_V["Ingresar Motivo Obligatorio + Idempotency-Key"]
    PERM_R -->|Sí| ITEMS_R["Seleccionar Ítems/Cantidades <= Vendido + Motivo Obligatorio"]

    REASON_V --> TX_V["Transacción ACID: Lock stock_balances -> status = voided -> Sumar Stock -> Kardex (sale_void_in)"]
    ITEMS_R --> TX_R["Transacción ACID: Lock stock_balances -> Validar Cantidades -> Sumar Stock -> Kardex (sale_return_in)"]

    TX_V --> CASH_REV["Registrar Reverso en cash_movements (si aplica) + audit_logs + COMMIT"]
    TX_R --> CASH_REV
    CASH_REV --> END_REV(["Confirmar Reverso y Actualizar Vista"])
```

---

## 3. Flujo de Compras (Orden Pendiente -> Recepción -> Kardex)

Las compras distinguen estrictamente entre la intención de compra (`pending`) y el ingreso físico verificado al kiosco (`received`), evitando inflar el inventario con mercancía que aún no ha llegado.

```mermaid
flowchart TD
    START_P(["Módulo Compras (/purchases)"]) --> SUP["Seleccionar o Registrar Proveedor"]
    SUP --> DRAFT["Crear Orden de Compra (Moneda NIO/USD, Factura Ref., Líneas y Unidades)"]
    DRAFT --> SAVE_PEND["Guardar Orden con status = pending (NO afecta stock ni Kardex)"]

    SAVE_PEND --> DECISION{"Acción sobre Orden Pendiente"}
    DECISION -->|Editar| DRAFT
    DECISION -->|Cancelar| CANCEL_P["Cambiar status = cancelled + Registrar en audit_logs"]
    DECISION -->|Mercancía Recibida| VERIFY["Verificar Cantidades Físicas y Costos Reales"]

    VERIFY --> SEND_REC["POST /api/purchases/{id}/receive con Idempotency-Key"]
    SEND_REC --> TX_P["Transacción ACID: Lock compra (status = pending) + Lock stock_balances (product_id ASC)"]
    TX_P --> CONV["Convertir Cantidades a Unidad Base (qty x conversion_factor)"]
    CONV --> WAC["Recalcular Costo Promedio Ponderado (avg_cost) y Actualizar last_cost"]
    WAC --> ADD_STK["Incrementar stock_balances + Insertar stock_movements y kardex (purchase_in)"]
    ADD_STK --> CLOSE_P["Actualizar purchase.status = received + received_at + audit_logs + COMMIT"]
    CLOSE_P --> END_P(["Compra Recibida e Inventario Actualizado"])
```

---

## 4. Flujo de Inventario y Ajustes Autorizados

### 4.1 Gestión de Catálogo y Unidades de Conversión
1. El Administrador o Encargado crea el producto definiendo su **unidad base** (ej. `Unidad`), SKU único, código de barras, categoría, precio base, costo inicial, `min_stock` y fotografía (subida a Supabase Storage).
2. Opcionalmente configura presentaciones adicionales en `product_units` (ej. `Six-pack` con factor `6.0000`, `Caja x 24` con factor `24.0000`), cada una con precio y código de barras propios.
3. Si el producto nace con inventario inicial, se registra un movimiento único `opening_balance` en `stock_balances`, `stock_movements` y `kardex`.

### 4.2 Ajuste Manual Autorizado de Stock

```mermaid
flowchart TD
    INV(["Módulo Inventario (/inventory)"]) --> PERM{"Tiene Permiso inventory.adjust?"}
    PERM -->|No| BLOCK["Ocultar Acción / 403 en API"]
    PERM -->|Sí| FORM["Seleccionar Producto, Tipo (Entrada / Salida-Merma), Cantidad, Unidad y Motivo Obligatorio"]

    FORM --> SUBMIT["POST /api/inventory/adjustments con Idempotency-Key"]
    SUBMIT --> LOCK["Transacción ACID: SELECT ... FOR UPDATE en stock_balances"]
    LOCK --> CALC["Calcular Cantidad en Unidad Base (qty x conversion_factor)"]
    CALC --> CHECK_NEG{"Es Salida y (Saldo Actual - Cantidad Base < 0)?"}

    CHECK_NEG -->|Sí| ERR_NEG["ROLLBACK y Retornar 422/409 (No se permite stock negativo)"]
    CHECK_NEG -->|No| APPLY["Actualizar stock_balances (previous_balance -> new_balance)"]
    APPLY --> KDX["Insertar stock_movements y kardex (adjustment_in o adjustment_out)"]
    KDX --> AUD["Insertar audit_logs (Usuario, Motivo, Valores Anterior/Nuevo) + COMMIT"]
    AUD --> DONE_A(["Ajuste Aplicado y Visible en Kardex"])
```

---

## 5. Flujo de Apertura, Operación y Cierre de Caja

Cada turno de caja mantiene un ciclo de vida estricto que enlaza todas las ventas en efectivo y movimientos manuales con el arqueo final.

```mermaid
stateDiagram-v2
    [*] --> SinCaja: Inicio de Turno
    SinCaja --> CajaAbierta: Abrir Caja (opening_amount en C$, sucursal, usuario)

    state CajaAbierta {
        [*] --> Operando
        Operando --> Operando: Venta Efectivo / Mixto (+sale_cash_in)
        Operando --> Operando: Ingreso Manual (+cash_in con motivo)
        Operando --> Operando: Retiro / Gasto Menor (-cash_out con motivo)
        Operando --> Operando: Reembolso Anulación / Devolución (-sale_refund_out)
    }

    CajaAbierta --> EnArqueo: Iniciar Cierre de Caja
    EnArqueo --> CajaCerrada: Ingresar Efectivo Contado -> Calcular Diferencia (counted - expected) -> Confirmar Cierre
    CajaCerrada --> [*]: Generar Comprobante de Arqueo + Auditoría
```

### Fórmula Exacta de Arqueo (Aritmética `bcmath`)
```text
expected_amount = opening_amount
                + SUM(cash_movements WHERE direction = 'IN')
                - SUM(cash_movements WHERE direction = 'OUT')

difference_amount = counted_amount - expected_amount
```
- `difference_amount = 0.00`: Caja cuadrada.
- `difference_amount > 0.00`: Sobrante registrado en auditoría.
- `difference_amount < 0.00`: Faltante registrado en auditoría con observación obligatoria del cajero/encargado.
