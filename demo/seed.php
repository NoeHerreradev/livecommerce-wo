<?php
/**
 * Seeds realistic sample data (products with variations, customers, live events, offers, and orders)
 * when the demo database is empty.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function lsw_seed_demo_data(): void {
	LSW_Database::create_tables();

	if ( count( LSW_Database::get_events() ) > 0 ) {
		return;
	}

	// 1. Live Events
	$live_id = LSW_Database::create_event(
		array(
			'title'               => 'Live Relâmpago — Coleção Outono/Inverno',
			'channel'             => 'Instagram',
			'status'              => 'live',
			'reservation_minutes' => 15,
		)
	);
	LSW_Database::create_event(
		array(
			'title'               => 'Sextou Acessórios VIP',
			'channel'             => 'TikTok',
			'status'              => 'scheduled',
			'reservation_minutes' => 20,
		)
	);

	// 2. Products with Variations & Simple Products
	$p1 = LSW_WC_Adapter::create_product(
		array(
			'name'        => 'Vestido Midi Canelado',
			'sku'         => 'VST-01',
			'price'       => 139.90,
			'description' => 'Malha premium com elasticidade e caimento impecável.',
			'variations'  => array(
				array( 'label' => 'Preto / P', 'price' => 139.90, 'stock_quantity' => 8, 'sku' => 'VST-01-PP' ),
				array( 'label' => 'Preto / M', 'price' => 139.90, 'stock_quantity' => 6, 'sku' => 'VST-01-PM' ),
				array( 'label' => 'Terracota / G', 'price' => 149.90, 'stock_quantity' => 5, 'sku' => 'VST-01-TG' ),
			),
		)
	);

	$p2 = LSW_WC_Adapter::create_product(
		array(
			'name'        => 'Jaqueta Cropped Jeans',
			'sku'         => 'JAQ-02',
			'price'       => 189.90,
			'description' => 'Lavagem clara exclusiva, botões metálicos.',
			'variations'  => array(
				array( 'label' => 'Azul Claro / P', 'price' => 189.90, 'stock_quantity' => 4, 'sku' => 'JAQ-02-P' ),
				array( 'label' => 'Azul Claro / M', 'price' => 189.90, 'stock_quantity' => 7, 'sku' => 'JAQ-02-M' ),
			),
		)
	);

	$p3 = LSW_WC_Adapter::create_product(
		array(
			'name'           => 'Bolsa Tiracolo Couro Eco',
			'sku'            => 'BLS-03',
			'price'          => 119.90,
			'stock_quantity' => 12,
			'description'    => 'Alça regulável dourada, acabamento matelassê.',
		)
	);

	$p4 = LSW_WC_Adapter::create_product(
		array(
			'name'           => 'Kit 3 Brincos Banhados Ouro 18k',
			'sku'            => 'BRC-04',
			'price'          => 79.90,
			'stock_quantity' => 18,
			'description'    => 'Hipoalergênico com garantia de 6 meses.',
		)
	);

	// 3. Live Offers
	LSW_Database::upsert_offer(
		array(
			'event_id'     => $live_id,
			'product_id'   => $p1['product_id'],
			'variation_id' => 0,
			'offer_price'  => 109.90,
			'badge'        => 'Preço de Live',
		)
	);
	LSW_Database::upsert_offer(
		array(
			'event_id'     => $live_id,
			'product_id'   => $p3['product_id'],
			'variation_id' => 0,
			'offer_price'  => 94.90,
			'badge'        => 'Relâmpago',
		)
	);

	// 4. Customers
	$c1 = LSW_WC_Adapter::create_customer(
		array(
			'name'      => 'Mariana Costa',
			'instagram' => 'maricosta.sp',
			'phone'     => '5511988776655',
			'email'     => 'mariana@exemplo.com',
			'address'   => 'Rua Augusta, 1200 — São Paulo/SP',
		)
	);
	$c2 = LSW_WC_Adapter::create_customer(
		array(
			'name'      => 'Juliana Mendes',
			'instagram' => 'jumendes_',
			'phone'     => '5521977665544',
			'email'     => 'juliana@exemplo.com',
			'address'   => 'Av. Atlântica, 450 — Rio de Janeiro/RJ',
		)
	);
	$c3 = LSW_WC_Adapter::create_customer(
		array(
			'name'      => 'Beatriz Oliveira',
			'instagram' => 'bia.oliveira',
			'phone'     => '5531999887766',
			'email'     => 'beatriz@exemplo.com',
			'address'   => 'Rua da Bahia, 890 — Belo Horizonte/MG',
		)
	);

	// Fetch variations for exact IDs
	$products = LSW_WC_Adapter::list_products();
	$p1_var_id = 0;
	foreach ( $products as $pr ) {
		if ( (int) $pr['id'] === (int) $p1['product_id'] && ! empty( $pr['variations'] ) ) {
			$p1_var_id = (int) $pr['variations'][0]['variation_id'];
		}
	}

	// 5. Open Live Order (with active 15-min stock reservation + personalized checkout token)
	$req = new WP_REST_Request(
		array(),
		array(
			'event_id'    => $live_id,
			'customer_id' => $c1['customer']['id'],
			'notes'       => 'Pediu na live: "Quero o vestido P e a bolsa!"',
			'items'       => array(
				array(
					'product_id'   => $p1['product_id'],
					'variation_id' => $p1_var_id,
					'qty'          => 1,
					'unit_price'   => 109.90,
				),
				array(
					'product_id'   => $p3['product_id'],
					'variation_id' => 0,
					'qty'          => 1,
					'unit_price'   => 94.90,
				),
			),
		)
	);
	LSW_Rest_API::create_or_accumulate_live_order( $req );

	// 6. Paid Live Order (for Admin Revenue Report)
	$paid_live = LSW_WC_Adapter::save_order(
		null,
		array(
			'source'             => 'live',
			'event_id'           => $live_id,
			'customer_id'        => $c2['customer']['id'],
			'customer_name'      => $c2['customer']['name'],
			'customer_email'     => $c2['customer']['email'],
			'customer_phone'     => $c2['customer']['phone'],
			'customer_instagram' => $c2['customer']['instagram'],
			'address'            => $c2['customer']['address'],
			'delivery_method'    => 'pickup',
			'payment_method'     => 'pix',
			'shipping_fee'       => 0.0,
			'pix_code'           => LSW_Pix_Helper::generate_brcode( 'loja@livecommerce.com.br', 'LIVE COMMERCE STORE', 'SAO PAULO', 159.80, 'LIVEPAID2' ),
			'status'             => 'processing',
			'items'              => array(
				array(
					'product_id'   => $p4['product_id'],
					'variation_id' => 0,
					'qty'          => 2,
					'unit_price'   => 79.90,
				),
			),
		)
	);

	// 7. Paid Conventional Store Order (for Admin Revenue Report)
	LSW_WC_Adapter::save_order(
		null,
		array(
			'source'          => 'store',
			'customer_id'     => $c3['customer']['id'],
			'customer_name'   => $c3['customer']['name'],
			'customer_email'  => $c3['customer']['email'],
			'customer_phone'  => $c3['customer']['phone'],
			'address'         => $c3['customer']['address'],
			'delivery_method' => 'delivery',
			'payment_method'  => 'card',
			'shipping_fee'    => 18.90,
			'status'          => 'completed',
			'items'           => array(
				array(
					'product_id'   => $p3['product_id'],
					'variation_id' => 0,
					'qty'          => 1,
					'unit_price'   => 119.90,
				),
			),
		)
	);
}
