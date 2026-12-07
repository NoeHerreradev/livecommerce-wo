# LiveCommerce Woo — E-commerce + Painel de Vendas ao Vivo (WordPress & WooCommerce)

Proyecto de demostración y plugin real para **WordPress + WooCommerce** que integra una **tienda virtual convencional** con un **panel exclusivo de gestión de ventas durante transmisiones en vivo (*lives*)**, diseñado exactamente sobre los requisitos del proyecto publicado.

---

## Funcionalidades Implementadas

1. **Tienda Virtual Integrada (`[live_sales_store]`)**
   - Catálogo con búsqueda, productos simples y con **variaciones** (talla/color/modelo).
   - Inventario sincronizado en tiempo real (`Stock físico - Reservas activas de lives = Stock disponible`).
   - Carrito de compras, opciones de **Envío** (`R$ 18,90`) y **Retiro en tienda** (`Grátis`), y pagos por **Pix (BR Code Copia e Cola + QR)** o **Tarjeta**.

2. **Panel Exclusivo de Ventas en Vivo (WP Admin -> *Vendas ao Vivo*)**
   - Registro de **eventos/transmisiones** (Instagram, TikTok, YouTube, WhatsApp) y **ofertas relámpago** de la live.
   - Identificación y alta rápida de **clientes** (Nombre, `@Instagram`, WhatsApp, Email, Dirección).
   - **Registro manual de pedidos** y **acumulación automática de artículos** en la bolsa abierta del cliente.
   - Edición en línea de **precios unitarios y cantidades** sin perder la reserva.
   - **Reserva temporal de inventario** con cuenta regresiva en vivo, extensión `+15 min` y liberación automática al expirar (`WP-Cron`).
   - Generación de **enlaces de checkout personalizados** con token criptográfico (`?lsw_checkout=<token>`), botón de **WhatsApp (`wa.me`)** con mensaje prellenado y copia rápida para **Instagram Direct**.

3. **Checkout Personalizado del Cliente (`[live_sales_checkout]` / `?lsw_checkout=...`)**
   - El cliente abre su enlace único, visualiza su bolsa reservada y el temporizador, elige envío o retiro en tienda y paga con **Pix** (EMVCo BR Code válido con CRC16) o **Tarjeta**.
   - Al confirmar, la reserva temporal se convierte en pedido pagado y se descuenta el stock físico en WooCommerce.

4. **Panel Administrativo & Reportes**
   - KPIs de **facturación total**, comparativa **Live vs Tienda**, **Pix vs Tarjeta**, pedidos centralizados, inventario sincronizado (físico vs reservado vs disponible), clientes y top productos.
   - Selector de idioma en vivo (**PT / ES / EN**) para mostrar al cliente en portugués o presentar en español/inglés.

---

## Cómo ejecutar la Demo Interactiva al instante (sin Docker ni MySQL)

El repositorio incluye un runtime ligero (`demo/wp-wc-shim.php` + SQLite) que ejecuta **las mismas clases del plugin de WordPress/WooCommerce** localmente:

```bash
php -S 127.0.0.1:8080 demo/router.php
```

Luego abre `http://127.0.0.1:8080` en tu navegador.

---

## Cómo ejecutar las pruebas automatizadas

```bash
php tests/run_tests.php
```

---

## Cómo instalar en un WordPress + WooCommerce real

1. Copia o comprime la carpeta `wp-content/plugins/live-sales-woo/` dentro de `wp-content/plugins/` de tu sitio WordPress (o levanta `docker compose up -d` usando el `docker-compose.yml` incluido).
2. Activa **WooCommerce** y luego activa **Live Sales & E-commerce Manager for WooCommerce**.
3. Configura el método de pago **Pix** en *WooCommerce -> Configurações -> Pagamentos -> Pix (Live Sales & Loja)*.
4. Inserta `[live_sales_store]` en la página de tu tienda y gestiona las transmisiones desde **WP Admin -> Vendas ao Vivo**.

---

## Cómo usar este proyecto para demostrar tu experiencia al cliente

1. **Graba un video corto (60–90 seg)** usando la demo en `http://127.0.0.1:8080` mostrando el flujo completo:
   - Crear/seleccionar un cliente en la Live -> lanzar producto con precio promocional -> ver cómo baja el stock disponible en la Tienda Virtual por la reserva temporal -> abrir el Link Personalizado -> pagar con Pix -> ver el reporte actualizado en Admin.
2. **Adjunta capturas + código fuente del plugin (`wp-content/plugins/live-sales-woo/`)** en tu propuesta explicando que ya tienes desarrollado un módulo modular para WooCommerce con tablas personalizadas (`lsw_events`, `lsw_event_offers`, `lsw_reservations`), REST API (`live-sales/v1`) y pasarela Pix.
