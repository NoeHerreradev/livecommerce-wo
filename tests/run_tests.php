<?php
/**
 * Automated end-to-end test suite for Live Sales & WooCommerce Plugin.
 * Runs directly against the real plugin classes using an isolated temporary SQLite DB.
 */

$temp_db = sys_get_temp_dir() . '/lsw_test_' . bin2hex( random_bytes( 4 ) ) . '.sqlite';
$GLOBALS['lsw_db_path'] = $temp_db;

require_once dirname( __DIR__ ) . '/demo/wp-wc-shim.php';
LSW_Database::create_tables();

$passed = 0;
$failed = 0;

function assert_true( bool $cond, string $label ): void {
	global $passed, $failed;
	if ( $cond ) {
		++$passed;
		echo "  [PASS] {$label}\n";
	} else {
		++$failed;
		echo "  [FAIL] {$label}\n";
	}
}

function assert_eq( $expected, $actual, string $label ): void {
	global $passed, $failed;
	if ( $expected === $actual ) {
		++$passed;
		echo "  [PASS] {$label}\n";
	} else {
		++$failed;
		echo "  [FAIL] {$label} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n";
	}
}

echo "Running Live Sales & WooCommerce Test Suite...\n";

// 1. Create Event & Variable Product
$ev_res = LSW_Rest_API::create_event( new WP_REST_Request( array(), array(
	'title'               => 'Live Teste QA',
	'channel'             => 'Instagram',
	'reservation_minutes' => 15,
) ) );
assert_eq( 201, $ev_res->status, 'Create live event returns 201' );
$event_id = (int) $ev_res->data['id'];

$prod_res = LSW_Rest_API::create_product( new WP_REST_Request( array(), array(
	'name'       => 'Camisa Social Slim',
	'sku'        => 'CAM-100',
	'price'      => 120.00,
	'variations' => array(
		array( 'label' => 'Branca / M', 'price' => 120.00, 'stock_quantity' => 5 ),
	),
) ) );
assert_eq( 201, $prod_res->status, 'Create variable product returns 201' );
$product_id = (int) $prod_res->data['product_id'];

$catalog = LSW_WC_Adapter::list_products( '', $event_id );
$var_id  = (int) $catalog[0]['variations'][0]['variation_id'];
assert_eq( 5, $catalog[0]['variations'][0]['available_stock'], 'Initial variation available stock is 5' );

// 2. Register Offer & Customer
$offer_res = LSW_Rest_API::save_offer( new WP_REST_Request( array(), array(
	'event_id'     => $event_id,
	'product_id'   => $product_id,
	'variation_id' => $var_id,
	'offer_price'  => 99.90,
	'badge'        => 'Oferta QA',
) ) );
assert_eq( 201, $offer_res->status, 'Create live offer returns 201' );

$cust_res = LSW_Rest_API::create_customer( new WP_REST_Request( array(), array(
	'name'      => 'Ana Paula',
	'instagram' => 'anapaula',
	'phone'     => '5511912345678',
) ) );
assert_eq( 201, $cust_res->status, 'Create customer returns 201' );
$customer_id = (int) $cust_res->data['id'];

// 3. Create Manual Live Order (qty 2) & Verify Temporary Stock Reservation
$live1 = LSW_Rest_API::create_or_accumulate_live_order( new WP_REST_Request( array(), array(
	'event_id'    => $event_id,
	'customer_id' => $customer_id,
	'items'       => array(
		array( 'product_id' => $product_id, 'variation_id' => $var_id, 'qty' => 2, 'unit_price' => 99.90 ),
	),
) ) );
assert_eq( 201, $live1->status, 'Create live order returns 201' );
$order_id = (int) $live1->data['order']['id'];
$token    = (string) $live1->data['order']['checkout_token'];
assert_true( strlen( $token ) >= 16, 'Generated cryptographic checkout token' );

$catalog = LSW_WC_Adapter::list_products( '', $event_id );
assert_eq( 2, $catalog[0]['variations'][0]['reserved_quantity'], 'Reserved quantity is 2' );
assert_eq( 3, $catalog[0]['variations'][0]['available_stock'], 'Available stock dropped to 3' );

// 4. Accumulate Additional Item into Same Customer Bag
$live2 = LSW_Rest_API::create_or_accumulate_live_order( new WP_REST_Request( array(), array(
	'event_id'    => $event_id,
	'customer_id' => $customer_id,
	'accumulate'  => true,
	'items'       => array(
		array( 'product_id' => $product_id, 'variation_id' => $var_id, 'qty' => 1, 'unit_price' => 99.90 ),
	),
) ) );
assert_eq( 200, $live2->status, 'Accumulating into existing live order returns 200' );
assert_eq( $order_id, (int) $live2->data['order']['id'], 'Accumulated into same order ID' );
assert_eq( 3, (int) $live2->data['order']['items'][0]['qty'], 'Item quantity accumulated to 3' );

// 5. Oversell Protection (physical=5, reserved=3, another buyer asks for 3 -> 409)
$cust2 = LSW_Rest_API::create_customer( new WP_REST_Request( array(), array(
	'name'  => 'Carla Dias',
	'phone' => '5511900001111',
) ) );
$oversell = LSW_Rest_API::create_or_accumulate_live_order( new WP_REST_Request( array(), array(
	'event_id'    => $event_id,
	'customer_id' => (int) $cust2->data['id'],
	'items'       => array(
		array( 'product_id' => $product_id, 'variation_id' => $var_id, 'qty' => 3, 'unit_price' => 120.00 ),
	),
) ) );
assert_eq( 409, $oversell->status, 'Oversell blocked with 409 Conflict' );

// 6. Edit Price & Quantity on Open Live Order
$upd_req = new WP_REST_Request( array(), array(
	'items' => array(
		array( 'product_id' => $product_id, 'variation_id' => $var_id, 'qty' => 2, 'unit_price' => 89.90 ),
	),
) );
$upd_req->set_route_params( array( 'id' => (string) $order_id ) );
$upd_res = LSW_Rest_API::update_live_order( $upd_req );
assert_eq( 200, $upd_res->status, 'Live order price/qty edit returns 200' );
assert_eq( 179.8, (float) $upd_res->data['total'], 'Updated live order total is 179.80' );

// 7. Personalized Checkout Link Lookup + Pix Payment + Pickup
$chk_req = new WP_REST_Request();
$chk_req->set_route_params( array( 'token' => $token ) );
$chk_get = LSW_Rest_API::get_checkout_by_token( $chk_req );
assert_eq( 200, $chk_get->status, 'Personalized checkout lookup returns 200' );

$pay_req = new WP_REST_Request( array(), array(
	'delivery_method' => 'pickup',
	'payment_method'  => 'pix',
	'confirm_payment' => true,
) );
$pay_req->set_route_params( array( 'token' => $token ) );
$pay_res = LSW_Rest_API::pay_checkout_by_token( $pay_req );
assert_eq( 200, $pay_res->status, 'Checkout payment returns 200' );
assert_eq( 'processing', $pay_res->data['order']['status'], 'Paid live order moves to processing' );
assert_eq( 0.0, (float) $pay_res->data['order']['shipping_fee'], 'Pickup shipping fee is 0.00' );
assert_true( strpos( $pay_res->data['order']['pix_code'], 'br.gov.bcb.pix' ) !== false, 'Pix BR Code generated' );

$catalog_after = LSW_WC_Adapter::list_products( '', $event_id );
assert_eq( 3, $catalog_after[0]['variations'][0]['stock_quantity'], 'Physical stock deducted from 5 to 3' );
assert_eq( 0, $catalog_after[0]['variations'][0]['reserved_quantity'], 'Reservation cleared after conversion' );

// 8. Conventional Storefront Checkout
$web_res = LSW_Rest_API::submit_store_checkout( new WP_REST_Request( array(), array(
	'customer_name'   => 'Lucas Alves',
	'customer_phone'  => '5511977778888',
	'delivery_method' => 'delivery',
	'payment_method'  => 'card',
	'items'           => array(
		array( 'product_id' => $product_id, 'variation_id' => $var_id, 'qty' => 1 ),
	),
) ) );
assert_eq( 201, $web_res->status, 'Conventional store checkout returns 201' );
assert_eq( 138.9, (float) $web_res->data['total'], 'Store checkout includes 18.90 delivery fee (120 + 18.90)' );

// 9. Reservation Expiration Releases Stock Automatically
$exp_order = LSW_Rest_API::create_or_accumulate_live_order( new WP_REST_Request( array(), array(
	'event_id'    => $event_id,
	'customer_id' => (int) $cust2->data['id'],
	'items'       => array(
		array( 'product_id' => $product_id, 'variation_id' => $var_id, 'qty' => 1, 'unit_price' => 120.00 ),
	),
) ) );
assert_eq( 201, $exp_order->status, 'Created second live order reserving 1 unit' );
global $wpdb;
$res_table = LSW_Database::table_reservations();
$wpdb->update(
	$res_table,
	array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ),
	array( 'order_id' => (int) $exp_order->data['order']['id'] ),
	array( '%s' ),
	array( '%d' )
);
$expired_count = LSW_Reservations::expire_stale_reservations();
assert_eq( 1, $expired_count, 'Expired 1 overdue reservation' );
$catalog_exp = LSW_WC_Adapter::list_products( '', $event_id );
assert_eq( 2, $catalog_exp[0]['variations'][0]['available_stock'], 'Available stock restored to 2 after expiration' );

// 10. Centralized Admin Revenue Reports
$rep = LSW_Rest_API::get_reports();
assert_eq( 200, $rep->status, 'Admin reports returns 200' );
assert_eq( 318.7, (float) $rep->data['summary']['total_revenue'], 'Total paid revenue equals 179.80 + 138.90 = 318.70' );
assert_eq( 179.8, (float) $rep->data['summary']['live_revenue'], 'Live revenue equals 179.80' );
assert_eq( 138.9, (float) $rep->data['summary']['store_revenue'], 'Store revenue equals 138.90' );

// 11. Dedicated Customer Portal Lookup
$portal_res = LSW_Rest_API::get_customer_portal( new WP_REST_Request( array( 'query' => '@anapaula' ) ) );
assert_eq( 200, $portal_res->status, 'Customer portal lookup by @instagram returns 200' );
assert_eq( 'Ana Paula', $portal_res->data['customer']['name'], 'Customer portal returns matched customer profile' );
assert_true( count( $portal_res->data['orders'] ) >= 1, 'Customer portal returns customer orders' );

@unlink( $temp_db );

echo "\nResults: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
