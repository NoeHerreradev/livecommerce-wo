<?php
/**
 * WordPress REST API controller for Live Sales, Storefront, Custom Checkout, and Admin Reports.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LSW_Rest_API {

	const NAMESPACE = 'live-sales/v1';

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes(): void {
		$admin_perm = array( __CLASS__, 'check_admin_permission' );

		register_rest_route(
			self::NAMESPACE,
			'/bootstrap',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_bootstrap' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/events',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'list_events' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'create_event' ),
					'permission_callback' => $admin_perm,
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/events/(?P<id>\d+)',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( __CLASS__, 'update_event' ),
				'permission_callback' => $admin_perm,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/offers',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'list_offers' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'save_offer' ),
					'permission_callback' => $admin_perm,
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/offers/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'delete_offer' ),
				'permission_callback' => $admin_perm,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/products',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'list_products' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'create_product' ),
					'permission_callback' => $admin_perm,
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/customers',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'list_customers' ),
					'permission_callback' => $admin_perm,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'create_customer' ),
					'permission_callback' => $admin_perm,
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/live-orders',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'list_live_orders' ),
					'permission_callback' => $admin_perm,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'create_or_accumulate_live_order' ),
					'permission_callback' => $admin_perm,
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/live-orders/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'PATCH',
					'callback'            => array( __CLASS__, 'update_live_order' ),
					'permission_callback' => $admin_perm,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( __CLASS__, 'cancel_live_order' ),
					'permission_callback' => $admin_perm,
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/checkout/(?P<token>[a-zA-Z0-9]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_checkout_by_token' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/checkout/(?P<token>[a-zA-Z0-9]+)/pay',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'pay_checkout_by_token' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/store/checkout',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'submit_store_checkout' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/reports',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_reports' ),
				'permission_callback' => $admin_perm,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/portal',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_customer_portal' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function check_admin_permission(): bool {
		if ( defined( 'LSW_DEMO_MODE' ) && LSW_DEMO_MODE ) {
			return true;
		}
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	public static function get_bootstrap(): WP_REST_Response {
		$events = LSW_Database::get_events();
		return new WP_REST_Response(
			array(
				'demo_mode'          => defined( 'LSW_DEMO_MODE' ) && LSW_DEMO_MODE,
				'currency_symbol'    => 'R$',
				'pix_key'            => 'loja@livecommerce.com.br',
				'shipping_flat_rate' => 18.90,
				'events'             => $events,
				'active_reservations'=> LSW_Reservations::list_active_reservations(),
			),
			200
		);
	}

	public static function list_events(): WP_REST_Response {
		return new WP_REST_Response( LSW_Database::get_events(), 200 );
	}

	public static function create_event( WP_REST_Request $request ): WP_REST_Response {
		$params = $request->get_json_params() ?: $request->get_params();
		$title  = sanitize_text_field( (string) ( $params['title'] ?? '' ) );
		if ( '' === $title ) {
			return new WP_REST_Response( array( 'error' => 'Título da live é obrigatório.' ), 400 );
		}
		$id = LSW_Database::create_event( $params );
		return new WP_REST_Response( LSW_Database::get_event( $id ), 201 );
	}

	public static function update_event( WP_REST_Request $request ): WP_REST_Response {
		$id     = (int) $request->get_param( 'id' );
		$params = $request->get_json_params() ?: $request->get_params();
		$status = sanitize_text_field( (string) ( $params['status'] ?? '' ) );
		if ( ! LSW_Database::update_event_status( $id, $status ) ) {
			return new WP_REST_Response( array( 'error' => 'Status de evento inválido.' ), 400 );
		}
		return new WP_REST_Response( LSW_Database::get_event( $id ), 200 );
	}

	public static function list_offers( WP_REST_Request $request ): WP_REST_Response {
		$event_id = (int) $request->get_param( 'event_id' );
		return new WP_REST_Response( LSW_Database::get_offers( $event_id ?: null ), 200 );
	}

	public static function save_offer( WP_REST_Request $request ): WP_REST_Response {
		$params = $request->get_json_params() ?: $request->get_params();
		if ( empty( $params['event_id'] ) || empty( $params['product_id'] ) || empty( $params['offer_price'] ) ) {
			return new WP_REST_Response( array( 'error' => 'Evento, produto e preço promocional são obrigatórios.' ), 400 );
		}
		$offer_id = LSW_Database::upsert_offer( $params );
		return new WP_REST_Response( array( 'id' => $offer_id, 'offers' => LSW_Database::get_offers( (int) $params['event_id'] ) ), 201 );
	}

	public static function delete_offer( WP_REST_Request $request ): WP_REST_Response {
		$id = (int) $request->get_param( 'id' );
		LSW_Database::delete_offer( $id );
		return new WP_REST_Response( array( 'deleted' => true ), 200 );
	}

	public static function list_products( WP_REST_Request $request ): WP_REST_Response {
		$search   = sanitize_text_field( (string) $request->get_param( 'search' ) );
		$event_id = (int) $request->get_param( 'event_id' );
		return new WP_REST_Response( LSW_WC_Adapter::list_products( $search, $event_id ?: null ), 200 );
	}

	public static function create_product( WP_REST_Request $request ): WP_REST_Response {
		$params = $request->get_json_params() ?: $request->get_params();
		$res    = LSW_WC_Adapter::create_product( $params );
		if ( empty( $res['ok'] ) ) {
			return new WP_REST_Response( array( 'error' => $res['error'] ?? 'Erro ao criar produto.' ), 400 );
		}
		return new WP_REST_Response( array( 'product_id' => $res['product_id'] ), 201 );
	}

	public static function list_customers( WP_REST_Request $request ): WP_REST_Response {
		$search = sanitize_text_field( (string) $request->get_param( 'search' ) );
		return new WP_REST_Response( LSW_WC_Adapter::list_customers( $search ), 200 );
	}

	public static function create_customer( WP_REST_Request $request ): WP_REST_Response {
		$params = $request->get_json_params() ?: $request->get_params();
		$res    = LSW_WC_Adapter::create_customer( $params );
		if ( empty( $res['ok'] ) ) {
			return new WP_REST_Response( array( 'error' => $res['error'] ?? 'Erro ao cadastrar cliente.' ), 400 );
		}
		return new WP_REST_Response( $res['customer'], 201 );
	}

	public static function list_live_orders( WP_REST_Request $request ): WP_REST_Response {
		LSW_Reservations::expire_stale_reservations();
		$event_id = (int) $request->get_param( 'event_id' );
		$orders   = LSW_WC_Adapter::list_orders(
			array(
				'source'   => 'live',
				'event_id' => $event_id ?: null,
			)
		);
		return new WP_REST_Response( $orders, 200 );
	}

	/**
	 * Creates a new live order or accumulates items into an existing open live order for the customer.
	 */
	public static function create_or_accumulate_live_order( WP_REST_Request $request ): WP_REST_Response {
		$params      = $request->get_json_params() ?: $request->get_params();
		$event_id    = (int) ( $params['event_id'] ?? 0 );
		$customer_id = (int) ( $params['customer_id'] ?? 0 );
		$new_items   = is_array( $params['items'] ?? null ) ? $params['items'] : array();
		$accumulate  = ! array_key_exists( 'accumulate', $params ) || (bool) $params['accumulate'];
		$minutes     = max( 1, (int) ( $params['reservation_minutes'] ?? 15 ) );

		if ( $event_id > 0 ) {
			$event = LSW_Database::get_event( $event_id );
			if ( $event && empty( $params['reservation_minutes'] ) ) {
				$minutes = max( 1, (int) $event['reservation_minutes'] );
			}
		}

		if ( $customer_id <= 0 ) {
			return new WP_REST_Response( array( 'error' => 'Selecione ou cadastre um cliente antes de lançar o pedido.' ), 400 );
		}
		if ( empty( $new_items ) ) {
			return new WP_REST_Response( array( 'error' => 'Adicione pelo menos um item ao pedido da live.' ), 400 );
		}

		$customers = LSW_WC_Adapter::list_customers();
		$customer  = null;
		foreach ( $customers as $c ) {
			if ( (int) $c['id'] === $customer_id ) {
				$customer = $c;
				break;
			}
		}
		if ( ! $customer ) {
			return new WP_REST_Response( array( 'error' => 'Cliente não encontrado.' ), 404 );
		}

		$existing_order = $accumulate ? LSW_WC_Adapter::find_open_live_order_for_customer( $customer_id, $event_id ) : null;
		$merged_items   = array();

		if ( $existing_order ) {
			foreach ( $existing_order->get_items() as $item ) {
				$qty        = max( 1, (int) $item->get_quantity() );
				$unit_price = round( (float) $item->get_total() / $qty, 2 );
				$merged_items[] = array(
					'product_id'   => (int) $item->get_product_id(),
					'variation_id' => (int) $item->get_variation_id(),
					'qty'          => $qty,
					'unit_price'   => $unit_price,
				);
			}
		}

		foreach ( $new_items as $incoming ) {
			$pid   = (int) ( $incoming['product_id'] ?? 0 );
			$vid   = (int) ( $incoming['variation_id'] ?? 0 );
			$qty   = max( 1, (int) ( $incoming['qty'] ?? 1 ) );
			$price = isset( $incoming['unit_price'] )
				? max( 0.0, (float) $incoming['unit_price'] )
				: LSW_WC_Adapter::get_item_base_price( $pid, $vid );

			$merged = false;
			foreach ( $merged_items as &$m ) {
				if ( $m['product_id'] === $pid && $m['variation_id'] === $vid && abs( $m['unit_price'] - $price ) < 0.001 ) {
					$m['qty'] += $qty;
					$merged    = true;
					break;
				}
			}
			unset( $m );

			if ( ! $merged ) {
				$merged_items[] = array(
					'product_id'   => $pid,
					'variation_id' => $vid,
					'qty'          => $qty,
					'unit_price'   => $price,
				);
			}
		}

		$target_order_id = $existing_order ? (int) $existing_order->get_id() : 0;

		// Validate available stock BEFORE creating/saving the order so no overselling occurs.
		$reservation_check = LSW_Reservations::sync_order_reservations( $target_order_id ?: -1, $event_id, $merged_items, $minutes );
		if ( empty( $reservation_check['ok'] ) ) {
			return new WP_REST_Response( array( 'error' => $reservation_check['error'] ), 409 );
		}

		$save_res = LSW_WC_Adapter::save_order(
			$existing_order ? $target_order_id : null,
			array(
				'source'             => 'live',
				'event_id'           => $event_id,
				'customer_id'        => $customer['id'],
				'customer_name'      => $customer['name'],
				'customer_email'     => $customer['email'],
				'customer_phone'     => $customer['phone'],
				'customer_instagram' => $customer['instagram'],
				'address'            => $customer['address'],
				'delivery_method'    => $params['delivery_method'] ?? 'delivery',
				'notes'              => $params['notes'] ?? '',
				'status'             => 'pending',
				'items'              => $merged_items,
			)
		);

		if ( empty( $save_res['ok'] ) ) {
			if ( ! $existing_order ) {
				LSW_Reservations::release_order_reservations( -1 );
			}
			return new WP_REST_Response( array( 'error' => $save_res['error'] ?? 'Erro ao salvar pedido.' ), 500 );
		}

		// Re-bind reservation rows to the real created order_id if it was a new order.
		$final_order_id = (int) $save_res['order_id'];
		LSW_Reservations::sync_order_reservations( $final_order_id, $event_id, $merged_items, $minutes );
		if ( ! $existing_order ) {
			LSW_Reservations::release_order_reservations( -1 );
		}

		$formatted = LSW_WC_Adapter::format_order( wc_get_order( $final_order_id ) );
		return new WP_REST_Response(
			array(
				'accumulated' => (bool) $existing_order,
				'order'       => $formatted,
			),
			$existing_order ? 200 : 201
		);
	}

	/**
	 * Modifies item prices, quantities, reservation duration, or regenerates checkout link.
	 */
	public static function update_live_order( WP_REST_Request $request ): WP_REST_Response {
		$order_id = (int) $request->get_param( 'id' );
		$order    = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_REST_Response( array( 'error' => 'Pedido não encontrado.' ), 404 );
		}

		$params  = $request->get_json_params() ?: $request->get_params();
		$payload = array();

		if ( ! empty( $params['extend_minutes'] ) ) {
			LSW_Reservations::extend_order_reservations( $order_id, (int) $params['extend_minutes'] );
		}

		if ( ! empty( $params['regenerate_token'] ) ) {
			$payload['checkout_token'] = bin2hex( random_bytes( 16 ) );
		}

		if ( isset( $params['delivery_method'] ) ) {
			$payload['delivery_method'] = $params['delivery_method'];
		}
		if ( isset( $params['notes'] ) ) {
			$payload['notes'] = $params['notes'];
		}

		if ( isset( $params['items'] ) && is_array( $params['items'] ) ) {
			if ( empty( $params['items'] ) ) {
				return new WP_REST_Response( array( 'error' => 'O pedido precisa ter pelo menos 1 item. Use cancelar para esvaziar.' ), 400 );
			}
			$event_id = (int) $order->get_meta( '_lsw_event_id' );
			$minutes  = max( 1, (int) ( $params['reservation_minutes'] ?? 15 ) );
			$res_sync = LSW_Reservations::sync_order_reservations( $order_id, $event_id, $params['items'], $minutes );
			if ( empty( $res_sync['ok'] ) ) {
				return new WP_REST_Response( array( 'error' => $res_sync['error'] ), 409 );
			}
			$payload['items'] = $params['items'];
		}

		if ( ! empty( $payload ) ) {
			LSW_WC_Adapter::save_order( $order_id, $payload );
		}

		return new WP_REST_Response( LSW_WC_Adapter::format_order( wc_get_order( $order_id ) ), 200 );
	}

	public static function cancel_live_order( WP_REST_Request $request ): WP_REST_Response {
		$order_id = (int) $request->get_param( 'id' );
		$order    = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_REST_Response( array( 'error' => 'Pedido não encontrado.' ), 404 );
		}

		LSW_Reservations::release_order_reservations( $order_id );
		LSW_WC_Adapter::save_order( $order_id, array( 'status' => 'cancelled' ) );

		return new WP_REST_Response( LSW_WC_Adapter::format_order( wc_get_order( $order_id ) ), 200 );
	}

	/**
	 * Public personalized checkout link lookup by secure token.
	 */
	public static function get_checkout_by_token( WP_REST_Request $request ): WP_REST_Response {
		LSW_Reservations::expire_stale_reservations();
		$token = sanitize_text_field( (string) $request->get_param( 'token' ) );
		$order = LSW_WC_Adapter::find_order_by_token( $token );
		if ( ! $order ) {
			return new WP_REST_Response( array( 'error' => 'Link de checkout inválido ou não encontrado.' ), 404 );
		}

		return new WP_REST_Response( LSW_WC_Adapter::format_order( $order ), 200 );
	}

	/**
	 * Completes a personalized live checkout link (delivery/pickup + Pix/Card).
	 */
	public static function pay_checkout_by_token( WP_REST_Request $request ): WP_REST_Response {
		LSW_Reservations::expire_stale_reservations();
		$token = sanitize_text_field( (string) $request->get_param( 'token' ) );
		$order = LSW_WC_Adapter::find_order_by_token( $token );
		if ( ! $order ) {
			return new WP_REST_Response( array( 'error' => 'Link de checkout inválido.' ), 404 );
		}

		$order_id = (int) $order->get_id();
		if ( in_array( $order->get_status(), array( 'processing', 'completed' ), true ) ) {
			return new WP_REST_Response(
				array(
					'already_paid' => true,
					'order'        => LSW_WC_Adapter::format_order( $order ),
				),
				200
			);
		}
		if ( 'cancelled' === $order->get_status() ) {
			return new WP_REST_Response( array( 'error' => 'Este pedido foi cancelado.' ), 400 );
		}

		$params          = $request->get_json_params() ?: $request->get_params();
		$delivery_method = in_array( $params['delivery_method'] ?? 'delivery', array( 'delivery', 'pickup' ), true )
			? $params['delivery_method']
			: 'delivery';
		$payment_method  = in_array( $params['payment_method'] ?? 'pix', array( 'pix', 'card' ), true )
			? $params['payment_method']
			: 'pix';
		$shipping_fee    = 'pickup' === $delivery_method ? 0.0 : 18.90;

		// Re-verify physical vs reserved stock in case the reservation expired before payment.
		$items_to_check = array();
		foreach ( $order->get_items() as $item ) {
			$items_to_check[] = array(
				'product_id'   => (int) $item->get_product_id(),
				'variation_id' => (int) $item->get_variation_id(),
				'qty'          => max( 1, (int) $item->get_quantity() ),
			);
		}

		foreach ( $items_to_check as $chk ) {
			$physical  = LSW_WC_Adapter::get_physical_stock( $chk['product_id'], $chk['variation_id'] );
			$reserved  = LSW_Reservations::get_reserved_qty( $chk['product_id'], $chk['variation_id'], $order_id );
			$available = max( 0, $physical - $reserved );
			if ( $chk['qty'] > $available ) {
				return new WP_REST_Response(
					array(
						'error' => 'A reserva expirou e não há estoque suficiente disponível no momento. Solicite ao atendente na live.',
					),
					409
				);
			}
		}

		$update_payload = array(
			'customer_name'   => $params['customer_name'] ?? $order->get_billing_first_name(),
			'customer_email'  => $params['customer_email'] ?? $order->get_billing_email(),
			'customer_phone'  => $params['customer_phone'] ?? $order->get_billing_phone(),
			'address'         => $params['address'] ?? $order->get_billing_address_1(),
			'delivery_method' => $delivery_method,
			'payment_method'  => $payment_method,
			'shipping_fee'    => $shipping_fee,
		);

		$confirm_payment = ! array_key_exists( 'confirm_payment', $params ) || (bool) $params['confirm_payment'];

		if ( 'pix' === $payment_method ) {
			$subtotal = 0.0;
			foreach ( $order->get_items() as $item ) {
				$subtotal += (float) $item->get_total();
			}
			$total_amount               = round( $subtotal + $shipping_fee, 2 );
			$update_payload['pix_code'] = LSW_Pix_Helper::generate_brcode(
				'loja@livecommerce.com.br',
				'LIVE COMMERCE STORE',
				'SAO PAULO',
				$total_amount,
				'LSW' . $order_id
			);
			$update_payload['status'] = $confirm_payment ? 'processing' : 'on-hold';
		} else {
			$update_payload['status'] = 'processing';
		}

		LSW_WC_Adapter::save_order( $order_id, $update_payload );

		if ( 'processing' === $update_payload['status'] ) {
			LSW_Reservations::convert_order_reservations( $order_id );
			foreach ( $items_to_check as $chk ) {
				LSW_WC_Adapter::deduct_stock( $chk['product_id'], $chk['variation_id'], $chk['qty'] );
			}
		}

		return new WP_REST_Response(
			array(
				'paid'  => 'processing' === $update_payload['status'],
				'order' => LSW_WC_Adapter::format_order( wc_get_order( $order_id ) ),
			),
			200
		);
	}

	/**
	 * Conventional website storefront checkout.
	 */
	public static function submit_store_checkout( WP_REST_Request $request ): WP_REST_Response {
		LSW_Reservations::expire_stale_reservations();
		$params          = $request->get_json_params() ?: $request->get_params();
		$items           = is_array( $params['items'] ?? null ) ? $params['items'] : array();
		$delivery_method = in_array( $params['delivery_method'] ?? 'delivery', array( 'delivery', 'pickup' ), true )
			? $params['delivery_method']
			: 'delivery';
		$payment_method  = in_array( $params['payment_method'] ?? 'pix', array( 'pix', 'card' ), true )
			? $params['payment_method']
			: 'pix';

		if ( empty( $items ) ) {
			return new WP_REST_Response( array( 'error' => 'Seu carrinho está vazio.' ), 400 );
		}
		if ( empty( $params['customer_name'] ) || empty( $params['customer_phone'] ) ) {
			return new WP_REST_Response( array( 'error' => 'Preencha nome e telefone/WhatsApp.' ), 400 );
		}

		$normalized_items = array();
		$subtotal         = 0.0;

		foreach ( $items as $row ) {
			$pid = (int) ( $row['product_id'] ?? 0 );
			$vid = (int) ( $row['variation_id'] ?? 0 );
			$qty = max( 1, (int) ( $row['qty'] ?? 1 ) );

			$physical  = LSW_WC_Adapter::get_physical_stock( $pid, $vid );
			$reserved  = LSW_Reservations::get_reserved_qty( $pid, $vid );
			$available = max( 0, $physical - $reserved );

			if ( $qty > $available ) {
				$name = LSW_WC_Adapter::get_item_display_name( $pid, $vid );
				return new WP_REST_Response(
					array(
						'error' => sprintf( 'Estoque disponível insuficiente para "%s" (disponível: %d).', $name, $available ),
					),
					409
				);
			}

			$unit_price         = LSW_WC_Adapter::get_item_base_price( $pid, $vid );
			$subtotal          += round( $unit_price * $qty, 2 );
			$normalized_items[] = array(
				'product_id'   => $pid,
				'variation_id' => $vid,
				'qty'          => $qty,
				'unit_price'   => $unit_price,
			);
		}

		// Register or reuse customer cleanly.
		$cust_res    = LSW_WC_Adapter::create_customer(
			array(
				'name'    => $params['customer_name'],
				'email'   => $params['customer_email'] ?? '',
				'phone'   => $params['customer_phone'],
				'address' => $params['address'] ?? '',
			)
		);
		$customer_id = ! empty( $cust_res['ok'] ) ? (int) $cust_res['customer']['id'] : 0;

		$shipping_fee = 'pickup' === $delivery_method ? 0.0 : 18.90;
		$total        = round( $subtotal + $shipping_fee, 2 );
		$pix_code     = '';
		if ( 'pix' === $payment_method ) {
			$pix_code = LSW_Pix_Helper::generate_brcode(
				'loja@livecommerce.com.br',
				'LIVE COMMERCE STORE',
				'SAO PAULO',
				$total,
				'WEB' . time()
			);
		}

		$save_res = LSW_WC_Adapter::save_order(
			null,
			array(
				'source'          => 'store',
				'customer_id'     => $customer_id,
				'customer_name'   => $params['customer_name'],
				'customer_email'  => $cust_res['customer']['email'] ?? ( $params['customer_email'] ?? '' ),
				'customer_phone'  => $params['customer_phone'],
				'address'         => $params['address'] ?? '',
				'delivery_method' => $delivery_method,
				'payment_method'  => $payment_method,
				'shipping_fee'    => $shipping_fee,
				'pix_code'        => $pix_code,
				'status'          => 'processing',
				'items'           => $normalized_items,
			)
		);

		if ( empty( $save_res['ok'] ) ) {
			return new WP_REST_Response( array( 'error' => 'Erro ao finalizar pedido.' ), 500 );
		}

		foreach ( $normalized_items as $item ) {
			LSW_WC_Adapter::deduct_stock( $item['product_id'], $item['variation_id'], $item['qty'] );
		}

		return new WP_REST_Response( $save_res['order'], 201 );
	}

	/**
	 * Centralized revenue, channel, payment, and inventory reports.
	 */
	public static function get_reports(): WP_REST_Response {
		$orders            = LSW_WC_Adapter::list_orders();
		$products          = LSW_WC_Adapter::list_products();
		$customers         = LSW_WC_Adapter::list_customers();
		$active_res        = LSW_Reservations::list_active_reservations();
		$total_revenue     = 0.0;
		$live_revenue      = 0.0;
		$store_revenue     = 0.0;
		$pix_revenue       = 0.0;
		$card_revenue      = 0.0;
		$paid_orders       = 0;
		$pending_live      = 0;
		$cancelled_orders  = 0;
		$product_sales     = array();
		$customer_spend    = array();

		foreach ( $orders as $order ) {
			if ( 'cancelled' === $order['status'] ) {
				++$cancelled_orders;
				continue;
			}
			if ( in_array( $order['status'], array( 'pending', 'on-hold' ), true ) ) {
				if ( 'live' === $order['source'] ) {
					++$pending_live;
				}
				continue;
			}

			++$paid_orders;
			$total = (float) $order['total'];
			$total_revenue += $total;

			if ( 'live' === $order['source'] ) {
				$live_revenue += $total;
			} else {
				$store_revenue += $total;
			}

			if ( 'pix' === $order['payment_method'] ) {
				$pix_revenue += $total;
			} elseif ( 'card' === $order['payment_method'] ) {
				$card_revenue += $total;
			}

			$cid = (string) ( $order['customer_id'] ?: $order['customer_name'] );
			if ( ! isset( $customer_spend[ $cid ] ) ) {
				$customer_spend[ $cid ] = array(
					'name'   => $order['customer_name'] ?: 'Cliente',
					'orders' => 0,
					'total'  => 0.0,
				);
			}
			++$customer_spend[ $cid ]['orders'];
			$customer_spend[ $cid ]['total'] += $total;

			foreach ( $order['items'] as $item ) {
				$pname = $item['name'];
				if ( ! isset( $product_sales[ $pname ] ) ) {
					$product_sales[ $pname ] = array(
						'name'    => $pname,
						'qty'     => 0,
						'revenue' => 0.0,
					);
				}
				$product_sales[ $pname ]['qty']     += (int) $item['qty'];
				$product_sales[ $pname ]['revenue'] += (float) $item['line_total'];
			}
		}

		usort( $product_sales, static fn( $a, $b ) => $b['revenue'] <=> $a['revenue'] );
		usort( $customer_spend, static fn( $a, $b ) => $b['total'] <=> $a['total'] );

		return new WP_REST_Response(
			array(
				'summary' => array(
					'total_revenue'       => round( $total_revenue, 2 ),
					'live_revenue'        => round( $live_revenue, 2 ),
					'store_revenue'       => round( $store_revenue, 2 ),
					'pix_revenue'         => round( $pix_revenue, 2 ),
					'card_revenue'        => round( $card_revenue, 2 ),
					'paid_orders'         => $paid_orders,
					'pending_live_orders' => $pending_live,
					'cancelled_orders'    => $cancelled_orders,
					'total_customers'     => count( $customers ),
					'total_products'      => count( $products ),
					'active_reservations' => count( $active_res ),
				),
				'top_products'  => array_slice( array_values( $product_sales ), 0, 8 ),
				'top_customers' => array_slice( array_values( $customer_spend ), 0, 8 ),
				'recent_orders' => array_slice( $orders, 0, 20 ),
			),
			200
		);
	}

	/**
	 * Dedicated Customer Portal endpoint: returns a customer's profile and their orders (live + store).
	 */
	public static function get_customer_portal( WP_REST_Request $request ): WP_REST_Response {
		LSW_Reservations::expire_stale_reservations();

		$customer_id = (int) $request->get_param( 'customer_id' );
		$query       = strtolower( ltrim( sanitize_text_field( (string) $request->get_param( 'query' ) ), '@' ) );

		if ( ! $customer_id && '' === $query && function_exists( 'get_current_user_id' ) && get_current_user_id() > 0 ) {
			$customer_id = (int) get_current_user_id();
		}

		$customers = LSW_WC_Adapter::list_customers();
		$matched   = null;

		foreach ( $customers as $c ) {
			if ( $customer_id > 0 && (int) $c['id'] === $customer_id ) {
				$matched = $c;
				break;
			}
			if ( '' !== $query ) {
				$ig    = strtolower( ltrim( (string) ( $c['instagram'] ?? '' ), '@' ) );
				$email = strtolower( (string) ( $c['email'] ?? '' ) );
				$phone = preg_replace( '/\D/', '', (string) ( $c['phone'] ?? '' ) );
				$qnum  = preg_replace( '/\D/', '', $query );
				if ( $ig === $query || $email === $query || ( '' !== $qnum && $phone === $qnum ) ) {
					$matched = $c;
					break;
				}
			}
		}

		if ( ! $matched ) {
			return new WP_REST_Response( array( 'error' => 'Cliente não encontrado.' ), 404 );
		}

		$orders = LSW_WC_Adapter::list_orders( array( 'customer_id' => (int) $matched['id'] ) );

		return new WP_REST_Response(
			array(
				'customer' => $matched,
				'orders'   => $orders,
			),
			200
		);
	}
}
