# LiveCommerce Woo

LiveCommerce Woo is a WordPress/WooCommerce plugin for selling products during live broadcasts. It combines a conventional storefront, live sales management, temporary stock reservations, customer checkout links, Pix/Card payments, customer portal and reporting.

LiveCommerce Woo es un plugin de WordPress/WooCommerce para vender productos durante transmisiones en vivo. Combina una tienda convencional, gestión de ventas en vivo, reservas temporales de inventario, enlaces personalizados de pago, pagos por Pix/Tarjeta, portal de clientes y reportes.

## Table of Contents / Índice

- [English](#english)
- [Español](#español)

---

# English

## Features

- Conventional product catalog with simple and variable products.
- Shopping cart with delivery or store pickup.
- Pix and card payment options.
- Live event and flash offer management.
- Customer registration and quick order creation.
- Temporary stock reservations with automatic expiration.
- Personalized checkout links for WhatsApp or Instagram Direct.
- Customer portal for searching orders and payment links.
- Sales reports, inventory, customers and top products.
- Interfaces available in Portuguese, Spanish and English.

## Requirements

- PHP 8.0 or newer
- WordPress 6.2 or newer
- WooCommerce 8.0 or newer
- Docker and Docker Compose for the recommended container setup

## Quick demo (without WordPress)

The repository includes a lightweight demo runtime using SQLite and the plugin code.

Requirements:

- PHP 8.0 or newer
- SQLite/PDO support

Start the demo:

```bash
php -S 127.0.0.1:8080 demo/router.php
```

Open:

- Live admin demo: `http://127.0.0.1:8080`
- Customer portal: `http://127.0.0.1:8080/portal`

Stop the server with `Ctrl+C`.

## Install with Docker

From the repository root:

```bash
docker compose up -d
```

Open:

```text
http://127.0.0.1:8085
```

Complete the WordPress installation wizard.

1. Install and activate the **WooCommerce** plugin.
2. In WordPress, open **Plugins**.
3. Confirm that **Live Sales & E-commerce Manager for WooCommerce** is active.
4. Open **WooCommerce > Settings > Payments**.
5. Enable **Pix (Live Sales & Store)** and save the settings.

To stop the containers:

```bash
docker compose down
```

To stop and remove database and WordPress volumes:

```bash
docker compose down -v
```

The `-v` option deletes demo data stored in Docker volumes.

## Manual installation

1. Copy the `wp-content/plugins/live-sales-woo` directory to:

   ```text
   wp-content/plugins/live-sales-woo
   ```

2. Log in to WordPress.
3. Activate **WooCommerce**.
4. Activate **Live Sales & E-commerce Manager for WooCommerce**.
5. Configure the Pix payment method if you intend to use it.

## WordPress shortcodes

Add these shortcodes to WordPress pages:

| Shortcode | Purpose |
|---|---|
| `[live_sales_store]` | Public storefront and shopping cart |
| `[live_sales_checkout]` | Personalized live checkout |
| `[live_sales_portal]` | Customer order portal |

Example page configuration:

1. Create a page named **Store** and add `[live_sales_store]`.
2. Create a page named **My Orders** and add `[live_sales_portal]`.
3. Open the LiveSales panel and send the generated checkout link to the customer.

Standalone routes are also available:

- Portal: `/?lsw_portal=1`
- Personalized checkout: `/?lsw_checkout=<secure-token>`

## Using the live sales panel

1. Open **WP Admin > Live Sales**.
2. Create or select a live event.
3. Add a live offer or select a product.
4. Register or select a customer.
5. Add products to the customer's reserved bag.
6. Adjust quantity or unit price when necessary.
7. Generate the personalized checkout link.
8. Send the link through WhatsApp or Instagram Direct.
9. When the customer pays, the reservation becomes an order and the physical stock is updated.

Temporary reservations expire automatically. The live panel shows the countdown and available stock.

## Customer checkout

The customer can:

- Review reserved products and quantities.
- Enter name, WhatsApp, email and address.
- Choose standard delivery or store pickup.
- Choose Pix or card.
- Confirm and complete the order.

## Customer portal

The customer can search by:

- Instagram username
- WhatsApp number
- Email address

The portal displays the customer's profile and orders.

## Automatic tests

Run:

```bash
php tests/run_tests.php
```

The test suite verifies live events, offers, reservations, checkout, stock updates, the customer portal and reports.

## Project structure

```text
demo/                   Lightweight SQLite demo runtime
tests/                  Automated PHP test suite
wp-content/plugins/live-sales-woo/
  assets/css/           Interface styles
  assets/js/            Interface and integration logic
  includes/             REST API, database, reservations and adapters
  live-sales-woo.php    WordPress plugin entry point
```

---

# Español

## Funcionalidades

- Catálogo convencional con productos simples y variables.
- Carrito de compras con envío o retiro en tienda.
- Opciones de pago por Pix y tarjeta.
- Gestión de eventos y ofertas relámpago durante lives.
- Registro de clientes y creación rápida de pedidos.
- Reservas temporales de inventario con vencimiento automático.
- Enlaces personalizados de checkout para WhatsApp o Instagram Direct.
- Portal de clientes para consultar pedidos y enlaces de pago.
- Reportes de ventas, inventario, clientes y productos principales.
- Interfaces disponibles en portugués, español e inglés.

## Requisitos

- PHP 8.0 o superior
- WordPress 6.2 o superior
- WooCommerce 8.0 o superior
- Docker y Docker Compose para la instalación con contenedores

## Demo rápida (sin WordPress)

El repositorio incluye una demo ligera basada en SQLite y el mismo código del plugin.

Requisitos:

- PHP 8.0 o superior
- Compatibilidad con SQLite/PDO

Iniciar la demo:

```bash
php -S 127.0.0.1:8080 demo/router.php
```

Abrir:

- Demo administrativa de live: `http://127.0.0.1:8080`
- Portal del cliente: `http://127.0.0.1:8080/portal`

Detener el servidor con `Ctrl+C`.

## Instalar con Docker

Desde la carpeta raíz del repositorio:

```bash
docker compose up -d
```

Abrir:

```text
http://127.0.0.1:8085
```

Completar el asistente de instalación de WordPress.

1. Instalar y activar el plugin **WooCommerce**.
2. Abrir **Plugins** en WordPress.
3. Activar **Live Sales & E-commerce Manager for WooCommerce**.
4. Abrir **WooCommerce > Ajustes > Pagos**.
5. Activar **Pix (Live Sales & Store)** y guardar los cambios.

Detener los contenedores:

```bash
docker compose down
```

Detener los contenedores y eliminar la base de datos y los volúmenes:

```bash
docker compose down -v
```

La opción `-v` elimina los datos almacenados en los volúmenes de Docker.

## Instalación manual

1. Copiar la carpeta `wp-content/plugins/live-sales-woo` dentro de:

   ```text
   wp-content/plugins/live-sales-woo
   ```

2. Iniciar sesión en WordPress.
3. Activar **WooCommerce**.
4. Activar **Live Sales & E-commerce Manager for WooCommerce**.
5. Configurar el método de pago Pix si se desea utilizar.

## Shortcodes de WordPress

Agregar estos shortcodes a las páginas de WordPress:

| Shortcode | Uso |
|---|---|
| `[live_sales_store]` | Tienda pública y carrito |
| `[live_sales_checkout]` | Checkout personalizado de la live |
| `[live_sales_portal]` | Portal de pedidos del cliente |

Ejemplo de páginas:

1. Crear una página llamada **Tienda** y agregar `[live_sales_store]`.
2. Crear una página llamada **Mis pedidos** y agregar `[live_sales_portal]`.
3. Abrir el panel LiveSales y enviar el enlace personalizado al cliente.

También están disponibles las rutas independientes:

- Portal: `/?lsw_portal=1`
- Checkout personalizado: `/?lsw_checkout=<token-seguro>`

## Uso del panel de ventas en vivo

1. Abrir **WP Admin > Live Sales**.
2. Crear o seleccionar un evento de live.
3. Agregar una oferta o seleccionar un producto.
4. Registrar o seleccionar un cliente.
5. Agregar productos a la bolsa reservada del cliente.
6. Ajustar cantidad o precio unitario si es necesario.
7. Generar el enlace personalizado de checkout.
8. Enviar el enlace por WhatsApp o Instagram Direct.
9. Cuando el cliente paga, la reserva se convierte en pedido y se actualiza el stock físico.

Las reservas temporales vencen automáticamente. El panel muestra la cuenta regresiva y el stock disponible.

## Checkout del cliente

El cliente puede:

- Revisar productos y cantidades reservadas.
- Completar nombre, WhatsApp, email y dirección.
- Elegir envío estándar o retiro en tienda.
- Elegir Pix o tarjeta.
- Confirmar y finalizar el pedido.

## Portal del cliente

El cliente puede buscar por:

- Nombre de usuario de Instagram
- Número de WhatsApp
- Dirección de email

El portal muestra el perfil y los pedidos del cliente.

## Pruebas automáticas

Ejecutar:

```bash
php tests/run_tests.php
```

La suite verifica eventos, ofertas, reservas, checkout, actualizaciones de stock, portal de clientes y reportes.

## Estructura del proyecto

```text
demo/                   Demo ligera basada en SQLite
tests/                  Pruebas automáticas en PHP
wp-content/plugins/live-sales-woo/
  assets/css/           Estilos de la interfaz
  assets/js/            Lógica e integración de la interfaz
  includes/             REST API, base de datos, reservas y adaptadores
  live-sales-woo.php    Archivo principal del plugin de WordPress
```
