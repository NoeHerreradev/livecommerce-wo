<?php
/**
 * Adapter layer over WooCommerce Products, Customers, and Orders.
 * Works natively with WooCommerce or with the local demo runtime shim.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LSW_WC_Adapter {

	/**
	 * Returns catalog products with variations, physical stock, active reservations, and available stock.
	 */
	public static function list_products( string $search = '', ?int $event_id = null ): array {
		$reserved_map = LSW_Reservations::get_all_reserved_map();
		$offers_map   = array();

		if ( $event_id ) {
			foreach ( LSW_Database::get_offers( $event_id ) as $offer ) {
				$key                = (int) $offer['product_id'] . ':' . (int) $offer['variation_id'];
				$offers_map[ $key ] = $offer;
			}
		}

		$args = array(
			'limit'  => 100,
			'status' => 'publish',
		);
		if ( '' !== $search ) {
			$args['s'] = $search;
		}

		$wc_products = wc_get_products( $args );
		$result      = array();

		foreach ( $wc_products as $product ) {
			$pid   = (int) $product->get_id();
			$type  = $product->get_type();
			$image = '';
			if ( method_exists( $product, 'get_image_url' ) ) {
				$image = (string) $product->get_image_url();
			} elseif ( function_exists( 'wp_get_attachment_image_url' ) && $product->get_image_id() ) {
				$image = (string) wp_get_attachment_image_url( $product->get_image_id(), 'medium' );
			}

			$item = array(
				'id'                => $pid,
				'name'              => $product->get_name(),
				'sku'               => $product->get_sku(),
				'type'              => $type,
				'price'             => (float) $product->get_price(),
				'regular_price'     => (float) $product->get_regular_price(),
				'description'       => wp_strip_all_tags( (string) $product->get_short_description() ),
				'image'             => $image,
				'stock_quantity'    => 0,
				'reserved_quantity' => 0,
				'available_stock'   => 0,
				'variations'        => array(),
			);

			if ( 'variable' === $type && method_exists( $product, 'get_children' ) ) {
				$total_phys = 0;
				$total_res  = 0;
				foreach ( $product->get_children() as $vid ) {
					$variation = wc_get_product( $vid );
					if ( ! $variation ) {
						continue;
					}
					$v_phys  = max( 0, (int) $variation->get_stock_quantity() );
					$v_key   = $pid . ':' . (int) $vid;
					$v_res   = (int) ( $reserved_map[ $v_key ] ?? 0 );
					$v_avail = max( 0, $v_phys - $v_res );

					$total_phys += $v_phys;
					$total_res  += $v_res;

					$offer = $offers_map[ $v_key ] ?? ( $offers_map[ $pid . ':0' ] ?? null );

					$attrs      = method_exists( $variation, 'get_attributes' ) ? $variation->get_attributes() : array();
					$attr_label = implode( ' / ', array_values( array_filter( (array) $attrs ) ) );
					if ( '' === $attr_label && method_exists( $variation, 'get_attribute_summary' ) ) {
						$attr_label = (string) $variation->get_attribute_summary();
					}

					$item['variations'][] = array(
						'variation_id'      => (int) $vid,
						'label'             => $attr_label ?: ( 'Variação #' . $vid ),
						'sku'               => $variation->get_sku(),
						'price'             => (float) $variation->get_price(),
						'offer_price'       => $offer ? (float) $offer['offer_price'] : null,
						'offer_badge'       => $offer ? (string) $offer['badge'] : '',
						'stock_quantity'    => $v_phys,
						'reserved_quantity' => $v_res,
						'available_stock'   => $v_avail,
					);
				}
				$item['stock_quantity']    = $total_phys;
				$item['reserved_quantity'] = $total_res;
				$item['available_stock']   = max( 0, $total_phys - $total_res );
			} else {
				$phys  = max( 0, (int) $product->get_stock_quantity() );
				$key   = $pid . ':0';
				$res   = (int) ( $reserved_map[ $key ] ?? 0 );
				$offer = $offers_map[ $key ] ?? null;

				$item['stock_quantity']    = $phys;
				$item['reserved_quantity'] = $res;
				$item['available_stock']   = max( 0, $phys - $res );
				$item['offer_price']       = $offer ? (float) $offer['offer_price'] : null;
				$item['offer_badge']       = $offer ? (string) $offer['badge'] : '';
			}

			$result[] = $item;
		}

		return $result;
	}

	/**
	 * Creates a simple or variable product in WooCommerce.
	 */
	public static function create_product( array $data ): array {
		$name        = sanitize_text_field( (string) ( $data['name'] ?? '' ) );
		$sku         = sanitize_text_field( (string) ( $data['sku'] ?? '' ) );
		$price       = max( 0.01, (float) ( $data['price'] ?? 0 ) );
		$stock       = max( 0, (int) ( $data['stock_quantity'] ?? 0 ) );
		$description = sanitize_text_field( (string) ( $data['description'] ?? '' ) );
		$variations  = is_array( $data['variations'] ?? null ) ? $data['variations'] : array();

		if ( '' === $name ) {
			return array( 'ok' => false, 'error' => 'Nome do produto é obrigatório.' );
		}

		if ( ! empty( $variations ) && class_exists( 'WC_Product_Variable' ) ) {
			$product = new WC_Product_Variable();
			$product->set_name( $name );
			$product->set_sku( $sku );
			$product->set_status( 'publish' );
			$product->set_short_description( $description );
			$product->set_regular_price( (string) $price );
			$product_id = (int) $product->save();

			foreach ( $variations as $idx => $var ) {
				$v_label = sanitize_text_field( (string) ( $var['label'] ?? ( 'Opção ' . ( $idx + 1 ) ) ) );
				$v_price = max( 0.01, (float) ( $var['price'] ?? $price ) );
				$v_stock = max( 0, (int) ( $var['stock_quantity'] ?? 0 ) );
				$v_sku   = sanitize_text_field( (string) ( $var['sku'] ?? ( $sku ? $sku . '-' . ( $idx + 1 ) : '' ) ) );

				$variation = new WC_Product_Variation();
				$variation->set_parent_id( $product_id );
				$variation->set_attributes( array( 'variacao' => $v_label ) );
				$variation->set_regular_price( (string) $v_price );
				$variation->set_price( (string) $v_price );
				$variation->set_manage_stock( true );
				$variation->set_stock_quantity( $v_stock );
				$variation->set_sku( $v_sku );
				$variation->set_status( 'publish' );
				$variation->save();
			}

			return array( 'ok' => true, 'product_id' => $product_id );
		}

		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_sku( $sku );
		$product->set_status( 'publish' );
		$product->set_short_description( $description );
		$product->set_regular_price( (string) $price );
		$product->set_price( (string) $price );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( $stock );
		$product_id = (int) $product->save();

		return array( 'ok' => true, 'product_id' => $product_id );
	}

	public static function get_physical_stock( int $product_id, int $variation_id = 0 ): int {
		$target_id = $variation_id > 0 ? $variation_id : $product_id;
		$product   = wc_get_product( $target_id );
		if ( ! $product ) {
			return 0;
		}
		return max( 0, (int) $product->get_stock_quantity() );
	}

	public static function get_item_display_name( int $product_id, int $variation_id = 0 ): string {
		$product = wc_get_product( $product_id );
		$base    = $product ? $product->get_name() : ( 'Produto #' . $product_id );
		if ( $variation_id > 0 ) {
			$var = wc_get_product( $variation_id );
			if ( $var ) {
				$attrs = method_exists( $var, 'get_attributes' ) ? $var->get_attributes() : array();
				$label = implode( ' / ', array_values( array_filter( (array) $attrs ) ) );
				if ( $label ) {
					return $base . ' (' . $label . ')';
				}
			}
		}
		return $base;
	}

	public static function get_item_base_price( int $product_id, int $variation_id = 0 ): float {
		$target_id = $variation_id > 0 ? $variation_id : $product_id;
		$product   = wc_get_product( $target_id );
		return $product ? (float) $product->get_price() : 0.0;
	}

	public static function deduct_stock( int $product_id, int $variation_id, int $qty ): void {
		$target_id = $variation_id > 0 ? $variation_id : $product_id;
		$product   = wc_get_product( $target_id );
		if ( ! $product ) {
			return;
		}
		if ( function_exists( 'wc_update_product_stock' ) ) {
			wc_update_product_stock( $product, $qty, 'decrease' );
		} else {
			$current = max( 0, (int) $product->get_stock_quantity() );
			$product->set_stock_quantity( max( 0, $current - $qty ) );
			$product->save();
		}
	}

	/**
	 * Lists customers registered in WordPress/WooCommerce.
	 */
	public static function list_customers( string $search = '' ): array {
		if ( defined( 'LSW_DEMO_MODE' ) && function_exists( 'lsw_demo_list_customers' ) ) {
			return lsw_demo_list_customers( $search );
		}

		$args = array(
			'role__in' => array( 'customer', 'subscriber', 'administrator' ),
			'number'   => 100,
			'orderby'  => 'ID',
			'order'    => 'DESC',
		);
		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}

		$users = get_users( $args );
		$list  = array();
		foreach ( $users as $user ) {
			$list[] = array(
				'id'        => (int) $user->ID,
				'name'      => $user->display_name ?: $user->user_login,
				'email'     => $user->user_email,
				'phone'     => (string) get_user_meta( $user->ID, 'billing_phone', true ),
				'instagram' => (string) get_user_meta( $user->ID, '_lsw_instagram', true ),
				'address'   => (string) get_user_meta( $user->ID, 'billing_address_1', true ),
			);
		}
		return $list;
	}

	/**
	 * Creates or returns an existing customer.
	 */
	public static function create_customer( array $data ): array {
		$name      = sanitize_text_field( (string) ( $data['name'] ?? '' ) );
		$email     = sanitize_email( (string) ( $data['email'] ?? '' ) );
		$phone     = sanitize_text_field( (string) ( $data['phone'] ?? '' ) );
		$instagram = ltrim( sanitize_text_field( (string) ( $data['instagram'] ?? '' ) ), '@' );
		$address   = sanitize_text_field( (string) ( $data['address'] ?? '' ) );

		if ( '' === $name ) {
			return array( 'ok' => false, 'error' => 'Nome do cliente é obrigatório.' );
		}

		if ( '' === $email ) {
			$slug  = sanitize_title( $instagram ?: $name ) ?: 'cliente';
			$email = $slug . '.' . substr( bin2hex( random_bytes( 3 ) ), 0, 6 ) . '@livecliente.local';
		}

		if ( defined( 'LSW_DEMO_MODE' ) && function_exists( 'lsw_demo_create_customer' ) ) {
			return lsw_demo_create_customer(
				array(
					'name'      => $name,
					'email'     => $email,
					'phone'     => $phone,
					'instagram' => $instagram ? '@' . $instagram : '',
					'address'   => $address,
				)
			);
		}

		$existing = get_user_by( 'email', $email );
		if ( $existing ) {
			return array(
				'ok'       => true,
				'customer' => array(
					'id'        => (int) $existing->ID,
					'name'      => $existing->display_name,
					'email'     => $existing->user_email,
					'phone'     => (string) get_user_meta( $existing->ID, 'billing_phone', true ),
					'instagram' => (string) get_user_meta( $existing->ID, '_lsw_instagram', true ),
					'address'   => (string) get_user_meta( $existing->ID, 'billing_address_1', true ),
				),
			);
		}

		$username = sanitize_user( ( $instagram ?: $name ) . '_' . wp_rand( 100, 999 ), true );
		$user_id  = wc_create_new_customer( $email, $username, wp_generate_password( 16, true ) );
		if ( is_wp_error( $user_id ) ) {
			return array( 'ok' => false, 'error' => $user_id->get_error_message() );
		}

		wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => $name,
				'first_name'   => $name,
			)
		);
		update_user_meta( $user_id, 'billing_phone', $phone );
		update_user_meta( $user_id, '_lsw_instagram', $instagram ? '@' . $instagram : '' );
		update_user_meta( $user_id, 'billing_address_1', $address );

		return array(
			'ok'       => true,
			'customer' => array(
				'id'        => (int) $user_id,
				'name'      => $name,
				'email'     => $email,
				'phone'     => $phone,
				'instagram' => $instagram ? '@' . $instagram : '',
				'address'   => $address,
			),
		);
	}

	/**
	 * Creates or updates a WooCommerce order (live or store).
	 */
	public static function save_order( ?int $order_id, array $payload ): array {
		$is_new = ! $order_id;
		$order  = $order_id ? wc_get_order( $order_id ) : wc_create_order();
		if ( ! $order ) {
			return array( 'ok' => false, 'error' => 'Pedido não encontrado.' );
		}

		if ( isset( $payload['customer_id'] ) ) {
			$order->set_customer_id( (int) $payload['customer_id'] );
		}
		if ( isset( $payload['customer_name'] ) ) {
			$order->set_billing_first_name( sanitize_text_field( (string) $payload['customer_name'] ) );
		}
		if ( isset( $payload['customer_email'] ) && '' !== $payload['customer_email'] ) {
			$order->set_billing_email( sanitize_email( (string) $payload['customer_email'] ) );
		}
		if ( isset( $payload['customer_phone'] ) ) {
			$order->set_billing_phone( sanitize_text_field( (string) $payload['customer_phone'] ) );
		}
		if ( isset( $payload['address'] ) ) {
			$order->set_billing_address_1( sanitize_text_field( (string) $payload['address'] ) );
		}

		if ( isset( $payload['items'] ) && is_array( $payload['items'] ) ) {
			foreach ( $order->get_items() as $item_id => $existing_item ) {
				$order->remove_item( $item_id );
			}

			foreach ( $payload['items'] as $row ) {
				$pid        = (int) ( $row['product_id'] ?? 0 );
				$vid        = (int) ( $row['variation_id'] ?? 0 );
				$qty        = max( 1, (int) ( $row['qty'] ?? 1 ) );
				$product    = wc_get_product( $vid > 0 ? $vid : $pid );
				$unit_price = isset( $row['unit_price'] )
					? max( 0.0, (float) $row['unit_price'] )
					: ( $product ? (float) $product->get_price() : 0.0 );

				$item = new WC_Order_Item_Product();
				if ( $product ) {
					$item->set_product( $product );
				}
				$item->set_product_id( $pid );
				$item->set_variation_id( $vid );
				$item->set_name( self::get_item_display_name( $pid, $vid ) );
				$item->set_quantity( $qty );
				$line_total = round( $unit_price * $qty, 2 );
				$item->set_subtotal( $line_total );
				$item->set_total( $line_total );
				$order->add_item( $item );
			}
		}

		$shipping_fee = isset( $payload['shipping_fee'] ) ? max( 0.0, (float) $payload['shipping_fee'] ) : (float) $order->get_shipping_total();
		if ( isset( $payload['shipping_fee'] ) ) {
			$order->set_shipping_total( $shipping_fee );
		}

		$meta_keys = array(
			'_lsw_source'          => 'source',
			'_lsw_event_id'        => 'event_id',
			'_lsw_instagram'       => 'customer_instagram',
			'_lsw_checkout_token'  => 'checkout_token',
			'_lsw_delivery_method' => 'delivery_method',
			'_lsw_payment_method'  => 'payment_method',
			'_lsw_pix_code'        => 'pix_code',
			'_lsw_notes'           => 'notes',
		);
		foreach ( $meta_keys as $meta_key => $payload_key ) {
			if ( array_key_exists( $payload_key, $payload ) ) {
				$order->update_meta_data( $meta_key, sanitize_text_field( (string) $payload[ $payload_key ] ) );
			}
		}

		if ( $is_new && ! $order->get_meta( '_lsw_checkout_token' ) && ( $payload['source'] ?? '' ) === 'live' ) {
			$order->update_meta_data( '_lsw_checkout_token', bin2hex( random_bytes( 16 ) ) );
		}

		if ( isset( $payload['status'] ) ) {
			$order->set_status( sanitize_text_field( (string) $payload['status'] ) );
		} elseif ( $is_new ) {
			$order->set_status( 'pending' );
		}

		$order->calculate_totals();
		$saved_id = (int) $order->save();

		return array(
			'ok'       => true,
			'order_id' => $saved_id,
			'order'    => self::format_order( wc_get_order( $saved_id ) ),
		);
	}

	public static function list_orders( array $filters = array() ): array {
		$args = array(
			'limit'   => 100,
			'orderby' => 'date',
			'order'   => 'DESC',
		);
		if ( ! empty( $filters['status'] ) ) {
			$args['status'] = $filters['status'];
		}

		$orders = wc_get_orders( $args );
		$out    = array();

		foreach ( $orders as $order ) {
			$formatted = self::format_order( $order );
			if ( ! empty( $filters['source'] ) && $formatted['source'] !== $filters['source'] ) {
				continue;
			}
			if ( ! empty( $filters['event_id'] ) && (int) $formatted['event_id'] !== (int) $filters['event_id'] ) {
				continue;
			}
			if ( ! empty( $filters['customer_id'] ) && (int) $formatted['customer_id'] !== (int) $filters['customer_id'] ) {
				continue;
			}
			$out[] = $formatted;
		}

		return $out;
	}

	public static function find_order_by_token( string $token ) {
		if ( '' === $token ) {
			return null;
		}
		if ( defined( 'LSW_DEMO_MODE' ) && function_exists( 'lsw_demo_find_order_by_token' ) ) {
			return lsw_demo_find_order_by_token( $token );
		}

		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'meta_key'   => '_lsw_checkout_token',
				'meta_value' => $token,
			)
		);
		return ! empty( $orders ) ? $orders[0] : null;
	}

	public static function find_open_live_order_for_customer( int $customer_id, int $event_id = 0 ) {
		if ( $customer_id <= 0 ) {
			return null;
		}
		$orders = wc_get_orders(
			array(
				'limit'       => 20,
				'customer_id' => $customer_id,
				'status'      => array( 'pending', 'on-hold' ),
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);

		foreach ( $orders as $order ) {
			if ( 'live' !== (string) $order->get_meta( '_lsw_source' ) ) {
				continue;
			}
			if ( $event_id > 0 && (int) $order->get_meta( '_lsw_event_id' ) !== $event_id ) {
				continue;
			}
			return $order;
		}

		return null;
	}

	public static function format_order( $order ): array {
		if ( ! $order ) {
			return array();
		}
		$order_id = (int) $order->get_id();
		$items    = array();
		$subtotal = 0.0;

		foreach ( $order->get_items() as $item ) {
			$qty        = max( 1, (int) $item->get_quantity() );
			$line_total = (float) $item->get_total();
			$unit_price = round( $line_total / $qty, 2 );
			$subtotal  += $line_total;
			$pid        = (int) $item->get_product_id();
			$vid        = (int) $item->get_variation_id();

			$items[] = array(
				'product_id'   => $pid,
				'variation_id' => $vid,
				'name'         => $item->get_name(),
				'qty'          => $qty,
				'unit_price'   => $unit_price,
				'line_total'   => $line_total,
			);
		}

		$token = (string) $order->get_meta( '_lsw_checkout_token' );
		$phone = (string) $order->get_billing_phone();

		return array(
			'id'                 => $order_id,
			'order_number'       => '#' . $order_id,
			'status'             => $order->get_status(),
			'source'             => (string) ( $order->get_meta( '_lsw_source' ) ?: 'store' ),
			'event_id'           => (int) $order->get_meta( '_lsw_event_id' ),
			'customer_id'        => (int) $order->get_customer_id(),
			'customer_name'      => (string) $order->get_billing_first_name(),
			'customer_email'     => (string) $order->get_billing_email(),
			'customer_phone'     => $phone,
			'customer_instagram' => (string) $order->get_meta( '_lsw_instagram' ),
			'address'            => (string) $order->get_billing_address_1(),
			'delivery_method'    => (string) ( $order->get_meta( '_lsw_delivery_method' ) ?: 'delivery' ),
			'payment_method'     => (string) ( $order->get_meta( '_lsw_payment_method' ) ?: '' ),
			'pix_code'           => (string) $order->get_meta( '_lsw_pix_code' ),
			'notes'              => (string) $order->get_meta( '_lsw_notes' ),
			'checkout_token'     => $token,
			'checkout_url'       => self::build_checkout_url( $token ),
			'subtotal'           => round( $subtotal, 2 ),
			'shipping_fee'       => (float) $order->get_shipping_total(),
			'total'              => (float) $order->get_total(),
			'items'              => $items,
			'reservation_expiry' => LSW_Reservations::get_order_expiry( $order_id ),
			'created_at'         => method_exists( $order, 'get_date_created' ) && $order->get_date_created()
				? $order->get_date_created()->format( 'Y-m-d H:i:s' )
				: gmdate( 'Y-m-d H:i:s' ),
		);
	}

	public static function build_checkout_url( string $token ): string {
		if ( '' === $token ) {
			return '';
		}
		if ( defined( 'LSW_DEMO_MODE' ) ) {
			return '?view=checkout&token=' . rawurlencode( $token );
		}
		return add_query_arg(
			array( 'lsw_checkout' => $token ),
			home_url( '/' )
		);
	}
}
