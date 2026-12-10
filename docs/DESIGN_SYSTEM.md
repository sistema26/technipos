# TechNiPos — UI/UX Design System

> **Sistema de Diseño:** *Retail Utility – Modern Commercial Software*  
> **Paleta Principal:** *Mercado*  
> **Enfoque:** Mobile-First, alta legibilidad comercial, densidad configurable y precisión numérica tabular

---

## 1. Filosofía y Principios de Diseño

**TechNiPos** está concebido como una herramienta profesional de trabajo intensivo para comercios reales, no como una maqueta decorativa. Su lenguaje visual **Retail Utility** combina la serenidad editorial de las superficies cálidas con la velocidad operativa del software comercial moderno.

### Qué SÍ Hacer
1. **Composición editorial y jerarquía clara:** Usar espacio en blanco intencional, tipografía bien escalonada y alineación estricta para que el cajero o propietario lea cifras críticas en milisegundos.
2. **Tablas ligeras sin cajetines:** Presentar listados de ventas, inventario y Kardex con filas respirables, divisores horizontales suaves (`1px`) y cero cuadrículas pesadas verticales.
3. **Alineación numérica monoespaciada:** Todo precio, cantidad, SKU, código de barras, saldo y porcentaje se renderiza con `IBM Plex Mono` y `tabular-nums`, alineado a la derecha en tablas.
4. **Contraste de mostrador:** Mantener contrastes altos (WCAG AA mínimo `4.5:1`, AAA `7:1` en totales POS) pensando en kioscos con luz solar directa o pantallas económicas.
5. **Confirmación inmediata y sin ruido:** Retroalimentación sutil pero inequívoca (escaneo de código, cobro confirmado, stock insuficiente) con estados claros y recuperables.

### Qué NO Hacer
1. **Cero plantillas genéricas SaaS:** Prohibido usar gradientes neón/violetas, sombras difusas exageradas (*glassmorphism* innecesario) o dashboards recargados de tarjetas vacías.
2. **Cero tarjetas dentro de tarjetas (*card-in-card*):** Evitar bordes redundantes que reduzcan el espacio útil, especialmente en móvil y tablet.
3. **Prohibición absoluta de emojis como iconos:** Jamás usar emojis (`🛒`, `📦`, `💵`, `⚠️`, `✅`) en botones, menús, estados o títulos; toda la iconografía proviene exclusivamente de **Lucide Icons**.
4. **Cero pérdida de contexto al operar:** Acciones frecuentes (editar producto, ver detalle de venta, registrar ajuste) usan Drawers laterales o paneles integrados en lugar de recargas disruptivas.

---

## 2. Sistema de Color y Temas

### 2.1 Paleta Principal: "Mercado" (Modo Claro por Defecto)

| Nombre del Token | Hex | Variable CSS | Uso Semántico |
| :--- | :---: | :--- | :--- |
| **Bosque** | `#193B32` | `--color-primary` | Identidad principal, botón CTA primario, item activo de navegación, totales principales. |
| **Bosque Hover** | `#122B24` | `--color-primary-hover` | Estado hover/pressed del botón primario y encabezados enfáticos. |
| **Salvia** | `#D9E5DA` | `--color-secondary-soft` | Fondo de elementos seleccionados, chips suaves, realce de fila activa, barra de resumen. |
| **Terracota** | `#D17B57` | `--color-accent` | Acento comercial cálido, foco de atención secundaria, alertas de reposición, series complementarias en gráficos. |
| **Marfil** | `#F4F1E9` | `--color-canvas` | Lienzo base de la aplicación; reduce fatiga ocular en turnos de 8+ horas. |
| **Carbón** | `#272D2A` | `--color-ink` | Texto principal, encabezados, cifras clave y contraste máximo. |
| **Papel Elevado** | `#FFFFFF` | `--color-surface` | Superficie de tablas, paneles POS, inputs, modales y drawers. |
| **Piedra Sutil** | `#E3DFD5` | `--color-border` | Divisores horizontales de tabla, bordes de inputs y separadores discretos. |
| **Grafito Medio** | `#5A635E` | `--color-ink-muted` | Etiquetas secundarias, metadatos, fechas y texto de ayuda. |

### 2.2 Colores Funcionales (Estados Comerciales)

| Estado | Texto / Icono | Fondo Suave | Borde | Casos de Uso |
| :--- | :---: | :---: | :---: | :--- |
| **Éxito** | `#1E6B4B` | `#E3F3EC` | `#B7DFCC` | Venta completada, compra recibida, caja cuadrada, stock óptimo. |
| **Advertencia** | `#9A5708` | `#FDF3E3` | `#F3D39E` | Stock bajo (`<= min_stock`), orden pendiente, diferencia menor en caja. |
| **Peligro** | `#B43434` | `#FBEAEA` | `#F0BDBD` | Producto agotado, venta anulada, error de stock, faltante crítico. |
| **Información** | `#215B78` | `#E7F2F8` | `#B8D7E8` | Pago por transferencia, movimiento Kardex neutro, tasa USD informativa. |

### 2.3 Modo Oscuro, Paletas Configurables y Densidad

La arquitectura de estilos se apoya en atributos de datos en `<html>` (`data-palette`, `data-theme`, `data-density`) guardados por negocio/usuario:

```css
/* Modo Claro - Paleta Mercado (Default) */
:root[data-palette="mercado"][data-theme="light"] {
  --color-canvas: #F4F1E9;
  --color-surface: #FFFFFF;
  --color-surface-subtle: #FAF8F3;
  --color-ink: #272D2A;
  --color-ink-muted: #5A635E;
  --color-primary: #193B32;
  --color-primary-fg: #F4F1E9;
  --color-secondary-soft: #D9E5DA;
  --color-accent: #D17B57;
  --color-border: #E3DFD5;
}

/* Modo Oscuro - Paleta Mercado */
:root[data-palette="mercado"][data-theme="dark"] {
  --color-canvas: #141917;
  --color-surface: #1C2320;
  --color-surface-subtle: #232C28;
  --color-ink: #F2EFE7;
  --color-ink-muted: #A3B0A9;
  --color-primary: #3B846F;
  --color-primary-fg: #FFFFFF;
  --color-secondary-soft: #22352E;
  --color-accent: #E08D6A;
  --color-border: #2E3A35;
}
```

- **Paletas Configurables:** Además de *Mercado* (predeterminada), el módulo de Configuración soporta presets adicionales (*Pizarra Comercial*, *Cacao & Arena*, *Puerto Azul*) intercambiando únicamente las variables `--color-primary`, `--color-secondary-soft`, `--color-accent` y `--color-canvas` sin alterar contrastes funcionales.
- **Densidad de Interfaz:**
  - `data-density="comfortable"` (defecto): filas de tabla `48px`, padding de tarjeta `20px`, ideal para tablet y operación general.
  - `data-density="compact"`: filas de tabla `36px`, padding `12px`, ideal para escritorios con listas extensas de inventario y Kardex.

---

## 3. Sistema Tipográfico

| Familia | Pesos | Rol Exclusivo |
| :--- | :--- | :--- |
| **Manrope** | `600`, `700` | Títulos de página, encabezados de sección, nombres de módulo y cifras KPI de alto impacto. |
| **Inter** | `400`, `500`, `600` | Texto de interfaz, etiquetas, tablas descriptivas, menús, botones, formularios y alertas. |
| **IBM Plex Mono** | `400`, `500`, `600` | **Obligatorio** para montos (`C$ 1,450.00`, `$ 39.50`), cantidades (`24.0000`), códigos SKU, códigos de barras, folios (`VTA-001-000084`) y saldos Kardex. |

### Escala Tipográfica

| Nivel | Familia | Tamaño | Line-Height | Tracking | Uso |
| :--- | :--- | :---: | :---: | :---: | :--- |
| `display-kpi` | `Manrope` / `IBM Plex Mono` (cifras) | `1.875rem` (30px) | `1.15` | `-0.02em` | KPIs principales y Total a cobrar en POS |
| `h1` | `Manrope` (700) | `1.5rem` (24px) | `1.25` | `-0.02em` | Título de pantalla principal |
| `h2` | `Manrope` (600) | `1.125rem` (18px) | `1.35` | `-0.01em` | Encabezado de sección, modal o drawer |
| `h3` | `Inter` (600) | `0.9375rem` (15px) | `1.4` | `0` | Subtítulos de bloque y grupos de formulario |
| `body` | `Inter` (400/500) | `0.875rem` (14px) | `1.5` | `0` | Texto estándar y celdas de tabla |
| `caption` | `Inter` (500) | `0.75rem` (12px) | `1.4` | `0.02em` | Etiquetas de encabezado de tabla, metadatos, badges |
| `mono-data` | `IBM Plex Mono` (500) | `0.875rem` (14px) | `1.4` | `0` | Precios, cantidades, SKU, códigos y saldos (`tabular-nums`) |

---

## 4. Sistema de Iconografía

- **Biblioteca Única:** `lucide-react` exclusivamente.
- **Estilo de Trazo:** `strokeWidth={1.75}` estándar (o `1.5` en estados vacíos grandes `>= 32px`).
- **Reglas de Tamaño Estrictas:**
  - **Navegación (Sidebar, Bottom Nav, Topbar):** `18px` – `20px`.
  - **Acciones (Botones, encabezados de tabla, inputs, badges, menús contextuales):** `16px`.
  - **Indicadores micro (ordenamiento de columna, chevrones inline):** `14px`.
- **Prohibición:** Queda prohibido insertar emojis Unicode como iconos en la UI, tickets web o reportes.

### Mapeo Semántico de Iconos Lucide

| Módulo / Concepto | Icono Lucide |
| :--- | :--- |
| Dashboard | `LayoutDashboard` |
| Ventas POS | `ShoppingBag` / `ScanBarcode` |
| Historial de Ventas | `Receipt` |
| Caja / Arqueo | `Wallet` / `Banknote` |
| Inventario / Productos | `Package` |
| Categorías / Unidades | `Tags` / `Boxes` |
| Compras / Proveedores | `Truck` / `ClipboardList` |
| Kardex | `ArrowLeftRight` / `History` |
| Reportes | `BarChart3` / `FileSpreadsheet` |
| Seguridad / Auditoría | `ShieldCheck` / `Users` |
| Configuración | `Settings` / `SlidersHorizontal` |
| Impresión / Escáner | `Printer` / `Camera` |

---

## 5. Especificación de Componentes

### 5.1 Botones
- **Variantes:**
  - `primary`: Fondo Bosque `#193B32`, texto Marfil `#F4F1E9`, hover `#122B24`. Uso: *Cobrar*, *Confirmar Recepción*, *Guardar*.
  - `secondary`: Fondo Salvia `#D9E5DA`, texto Bosque `#193B32`. Uso: acciones frecuentes no destructivas (*Imprimir*, *Exportar*, *Agregar unidad*).
  - `accent`: Fondo Terracota `#D17B57`, texto blanco. Uso: llamadas destacadas secundarias (*Abrir Caja*, *Reabastecer*).
  - `outline` / `ghost`: Fondo transparente, borde `#E3DFD5` o sin borde, texto Carbón `#272D2A`.
  - `danger`: Fondo `#B43434`, texto blanco (solo en confirmación final de anulación o desactivación).
- **Tamaños y Ergonomía:** `sm` (`32px`), `md` (`40px`), `lg` (`48px` para botones de cobro POS y controles táctiles en móvil). Radio consistente `8px` (`rounded-lg`).

### 5.2 Inputs y Controles de Captura
- Fondo `#FFFFFF`, borde `1px solid #E3DFD5`, foco claro con anillo `2px` en Bosque `#193B32` (sin cambiar layout).
- **Buscador POS:** Altura `48px`, icono `Search` / `ScanBarcode` a la izquierda, indicador de atajo `F2` en PC y botón de cámara (`Camera`) en móvil/tablet.
- **Inputs Monetarios / Numéricos:** Prefijo visual fijo (`C$` o `$`) con entrada en `IBM Plex Mono`, teclado `inputMode="decimal"` en dispositivos táctiles y validación en vivo con Zod.

### 5.3 Tablas Editoriales
- Sin bordes verticales ni fondos alternados estridentes (*zebra* pesado); usa fondo `#FFFFFF`, cabecera sobre `#FAF8F3` con texto `12px` en mayúsculas suaves (`Grafito Medio`) y divisores horizontales `1px solid #E3DFD5`.
- Hover sutil en `#FAF8F3` / Salvia al 35%.
- Columnas de texto alineadas a la izquierda; columnas numéricas, precios y saldos estrictamente alineadas a la derecha en `IBM Plex Mono`.
- En móvil (`< 768px`), las tablas densas se transforman en filas editoriales apiladas con 2 líneas claras (identificador principal + cifra destacada a la derecha) evitando scroll horizontal incómodo.

### 5.4 Formularios, Modales y Drawers
- **Formularios:** Etiqueta visible siempre encima del campo (nunca depender únicamente de `placeholder`), texto de ayuda breve debajo y errores de validación inline en color Peligro con icono `AlertCircle` (`14px`).
- **Modales:** Reservados para flujos de enfoque total (Cobro POS, Confirmación de Anulación con motivo, Apertura/Cierre de Caja). Ancho máximo `520px` (o `680px` para cobro mixto), cierre con `Esc` salvo operación en curso.
- **Drawers Laterales:** Ancho `440px–560px` desde la derecha (pantalla completa en móvil) para crear/editar productos, inspeccionar detalle de venta o registrar ajustes sin abandonar la tabla principal.

### 5.5 Alertas, Badges y Gráficos
- **Badges:** Píldoras sutiles (`rounded-md`, `12px`, `font-medium`) usando el sistema de colores funcionales; nunca colores saturados que compitan con los CTA.
- **Alertas y Toasts:** Banners inline para avisos persistentes (ej. *Sin conexión a internet*, *Caja cerrada*, *5 productos bajo stock mínimo*) y toasts temporales (4s) en esquina superior derecha (o superior centrada en móvil) para confirmaciones.
- **Gráficos (Recharts):**
  - Serie principal en Bosque `#193B32`, serie comparativa/secundaria en Terracota `#D17B57`, rellenos de área suaves con opacidad `12%`.
  - Líneas de guía horizontales punteadas en `#E3DFD5`, sin bordes de caja, ejes en `IBM Plex Mono` (`11px`) y tooltip limpio en superficie elevada con fecha y valor exacto en `C$`.

---

## 6. Breakpoints Mobile-First y Particularidades de Uso

| Rango | Dispositivo | Layout de App | Layout de Pantalla POS |
| :--- | :--- | :--- | :--- |
| **`320px–374px`** | Móvil compacto | Bottom Nav + Drawer; 1 columna | Buscador + lista de productos; botón flotante inferior abre carrito en Sheet fullscreen. |
| **`375px–767px`** | Móvil estándar | Bottom Nav + Drawer; 1–2 columnas KPI | Buscador + cámara + catálogo compacto; barra inferior fija con total e ítems hacia vista de carrito. |
| **`768px–1023px`** | Tablet | Sidebar compacto (`64px`); KPIs 2–3 cols | Vista dividida 60% catálogo / 40% carrito interactivo; botones táctiles `>= 44px`. |
| **`1024px–1279px`** | Laptop / POS compacto | Sidebar colapsable (`220px`); KPIs 4 cols | Vista dividida 62% búsqueda-catálogo / 38% carrito + barra de atajos visible. |
| **`1280px–1535px`** | Escritorio estándar | Sidebar completo (`248px`); tablas completas | Vista dividida 65% catálogo/grid + filtros rápidos / 35% carrito con panel de cobro rápido. |
| **`1536px+`** | Escritorio amplio | Contenedor máx `1480px` centrado con respiro | POS de máxima visibilidad con accesos rápidos de categorías y resumen de turno. |

### Ergonomía de Periféricos y Operación Real
- **Atajos de Teclado (PC):**
  - `F2`: Enfocar buscador de productos / escáner.
  - `F4`: Cambiar unidad/presentación del último ítem o ítem seleccionado.
  - `F8`: Abrir modal de cobro.
  - `F9`: Enfocar descuento (si tiene permiso).
  - `Ctrl + P`: Reimprimir último comprobante.
  - `Esc`: Cancelar modal/drawer activo y devolver foco al buscador POS.
- **Lector de Código de Barras USB/Bluetooth (HID):** Hook `useBarcodeScanner` detecta entrada rápida de caracteres (`< 50ms` entre teclas terminada en `Enter`) aun si el foco no está en el input, añadiendo el producto automáticamente.
- **Cámara en Móvil/Tablet:** Modal ligero de escaneo continuo usando `BarcodeDetector` nativo con fallback compatible, vibración breve (`navigator.vibrate(40)`) al reconocer código.
- **Impresión Térmica (`58mm` y `80mm`):** Hoja de estilos `@media print` dedicada, tipografía monoespaciada de alto contraste en negro puro (`#000000`), sin fondos ni imágenes innecesarias, ancho exacto `58mm` o `80mm` según configuración de sucursal.
