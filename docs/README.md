# TechNiPos — Documentación Maestra de Producto y Arquitectura

> **Sistema de gestión comercial para venta de productos en kioscos**  
> Versión de especificación: `1.0` · Estado: `Aprobado para implementación`

---

## 1. Visión Ejecutiva

**TechNiPos** es una plataforma web moderna, ágil y responsiva diseñada específicamente para la operación diaria de kioscos y comercios minoristas de alta rotación. Su propósito es reemplazar cuadernos manuales, hojas de cálculo fragmentadas y terminales lentas por una herramienta comercial precisa que unifica el **punto de venta (POS)**, el **control de inventario con conversiones de unidades**, la **gestión de compras**, la **trazabilidad inmutable en Kardex**, el **arqueo de caja** y los **reportes ejecutivos**.

El sistema está diseñado bajo la filosofía **"Retail Utility – Modern Commercial Software"**: interfaces limpias, densas en información útil, de respuesta inmediata y adaptadas tanto a teléfonos móviles en movimiento como a tablets en mostrador y computadoras de escritorio con lector de códigos de barras e impresora térmica.

### Objetivos Estratégicos
1. **Velocidad en mostrador:** Completar una venta estándar en menos de 10 segundos con búsqueda instantánea por nombre, SKU o código de barras.
2. **Integridad financiera y de inventario:** Cero discrepancias por errores de redondeo, ventas concurrentes o eliminaciones accidentales gracias a aritmética decimal exacta, bloqueos transaccionales y Kardex inmutable.
3. **Control delegable:** Permitir al propietario delegar la operación diaria a encargados y vendedores con permisos granulares auditados en tiempo real.
4. **Escalabilidad ordenada:** Nacer optimizado para un kiosco individual con arquitectura de datos preparada nativamente para crecer a múltiples sucursales (`businesses` y `branches`).

---

## 2. Alcance Funcional (8 Módulos)

| # | Módulo | Propósito Principal |
| :-: | :--- | :--- |
| **1** | **Dashboard** | Panel ejecutivo con KPIs comerciales, comparativas por período, tendencia de ventas, productos más vendidos, alertas de stock mínimo y estado de caja. |
| **2** | **Ventas (POS)** | Punto de venta rápido con búsqueda por nombre/SKU/código de barras, carrito multi-unidad, descuentos autorizados, pagos en efectivo/transferencia/mixto, tickets térmicos, anulaciones y devoluciones. |
| **3** | **Inventario** | Catálogo de productos con fotografías, categorías, unidades de medida y factores de conversión (ej. `Caja x 24` → `24 unidades`), stock mínimo y ajustes autorizados. |
| **4** | **Compras** | Administración de proveedores, creación de órdenes de compra pendientes y confirmación de recepción que alimenta existencias, costos y Kardex. |
| **5** | **Kardex** | Libro auxiliar inmutable (*append-only*) que registra cada entrada, salida, reverso o ajuste de inventario con saldos anteriores, posteriores y costos históricos. |
| **6** | **Reportes** | Informes operativos y financieros (ventas, utilidad bruta, inventario valorizado, cierres de caja, compras, auditoría) con exportación a **PDF** y **Excel (`.xlsx`)**. |
| **7** | **Seguridad** | Gestión de usuarios, roles configurables, permisos granulares verificados en frontend y backend, sesiones seguras y bitácora de auditoría (`audit_logs`). |
| **8** | **Configuración** | Parámetros del negocio y sucursal, moneda principal y secundaria con tasa de cambio, formato de comprobantes, paletas de diseño, modo claro/oscuro y densidad de interfaz. |

---

## 3. Criterios y Fronteras del Producto (v1)

| Criterio | Decisión en TechNiPos v1 | Preparación Futura |
| :--- | :--- | :--- |
| **Moneda Principal** | **Córdobas nicaragüenses (`NIO`, símbolo `C$`)** como moneda base contable de inventario, reportes y caja. | Configurable por negocio desde `businesses.currency_code`. |
| **Soporte Multi-moneda** | Soporte operativo para **Dólares estadounidenses (`USD`, símbolo `$`)** en pagos POS y registro de compras mediante tasa de cambio vigente configurable, convirtiendo y registrando el equivalente en `NIO`. | Extensible a monedas adicionales y tasas históricas automáticas. |
| **Modelo Multi-kiosco** | Operación inicial optimizada para un negocio con 1 o más kioscos/sucursales (`businesses` → `branches`). Todo dato transaccional lleva `business_id` y `branch_id`. | Transferencias entre sucursales, consolidado corporativo y políticas RLS por tenant en Supabase. |
| **Contabilidad Fiscal** | **Excluida en v1.** No incluye libro mayor, partida doble, estados financieros fiscales ni facturación electrónica DGI. Emite comprobantes comerciales internos / tickets de venta. | Integración modular futura mediante webhooks/exportadores contables y facturación electrónica. |
| **Operación Offline** | Aplicación PWA instalable con carga rápida de activos e indicador de conectividad; prevención de doble envío mediante `idempotency_key`. | Cola offline local con sincronización diferida en fases posteriores. |

---

## 4. Índice Maestro de Documentación

| Documento | Descripción | Audiencia Principal |
| :--- | :--- | :--- |
| **[PRD.md](./PRD.md)** | **Product Requirements Document:** Perfiles de usuario, matriz de permisos, requisitos funcionales de los 8 módulos, las 10 reglas de negocio obligatorias y requisitos no funcionales. | Producto, Negocio, QA, Ingeniería |
| **[TRD.md](./TRD.md)** | **Technical Requirements Document:** Stack tecnológico, arquitectura de despliegue (Firebase Hosting + Cloud Run + Supabase), estructura modular backend/frontend, precisión decimal e idempotencia. | Arquitectura, Full-Stack, DevOps |
| **[APP_FLOW.md](./APP_FLOW.md)** | **Flujos de Navegación y Procesos:** Mapa de navegación responsive y diagramas de proceso para Ventas POS, Compras, Inventario/Ajustes y Apertura/Cierre de Caja. | UX/UI, Producto, Ingeniería, QA |
| **[DESIGN_SYSTEM.md](./DESIGN_SYSTEM.md)** | **UI/UX Design System:** Estética *Retail Utility*, paleta principal *Mercado*, tipografía (`Manrope`, `Inter`, `IBM Plex Mono`), iconografía Lucide, componentes editoriales y breakpoints Mobile-First. | Diseño UI/UX, Frontend |
| **[BACKEND_ARCHITECTURE.md](./BACKEND_ARCHITECTURE.md)** | **Arquitectura de Servidor, Datos y API:** Modelo ER completo de 21 tablas, diccionario de campos e índices, transacción de venta en 10 pasos (`FOR UPDATE`), seguridad y especificación REST API. | Backend, DBA, Seguridad, Frontend |
| **[IMPLEMENTATION_PLAN.md](./IMPLEMENTATION_PLAN.md)** | **Plan de Implementación:** Hoja de ruta en 9 fases (10–13 semanas), entregables verificables, criterios de aceptación y estrategia integral de pruebas. | Gestión de Proyecto, Ingeniería, QA |

---

## 5. Resumen del Stack Tecnológico

- **Backend:** Laravel (PHP 8.3+), Laravel Sanctum, Spatie Laravel Permission, `bcmath`, Pest.
- **Frontend:** Inertia.js, React + TypeScript, Tailwind CSS, Lucide React, Recharts, Zod.
- **Datos y Archivos:** Supabase PostgreSQL (`https://nxylkafgaiagxtbgyvqm.supabase.co`) y Supabase Storage.
- **Despliegue:** Firebase Hosting (CDN + rewrites) + Google Cloud Run (contenedor Laravel).

---

## 6. Convenciones de esta Documentación

- Todos los identificadores técnicos (tablas, columnas, rutas API, tipos de movimiento) se escriben en `snake_case` o `kebab-case` en inglés para alinearse 1:1 con el código fuente, mientras las especificaciones funcionales y de negocio se redactan en español neutro.
- Todo monto financiero usa precisión fija (`DECIMAL(14,2)`) y toda cantidad/costo unitario usa `DECIMAL(14,4)`.
- Cualquier cambio estructural en reglas de negocio, esquema de base de datos o contratos API debe reflejarse primero en esta suite documental antes de su paso a producción.
