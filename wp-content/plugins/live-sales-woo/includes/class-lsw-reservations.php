<?php
/**
 * Temporary inventory reservation engine for live-stream orders.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LSW_Reservations {

	/**
	 * Marks all overdue active reservations as expired.
	 */
	public static function expire_stale_reservations(): int {
		global $wpdb;
		$table = LSW_Database::table_reservations();
		$now   = gmdate( 'Y-m-d H:i:s' );

		$affected = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'expired' WHERE status = 'active' AND expires_at <= %s",
				$now
			)
		);

		return is_numeric( $affected ) ? (int) $affected : 0;
	}

	/**
	 * Returns total currently reserved quantity for a product/variation.
	 */
	public static function get_reserved_qty( int $product_id, int $variation_id = 0, ?int $exclude_order_id = null ): int {
		self::expire_stale_reservations();

		global $wpdb;
		$table = LSW_Database::table_reservations();
		$now   = gmdate( 'Y-m-d H:i:s' );

		if ( $exclude_order_id ) {
			$total = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(qty), 0) FROM {$table}
					 WHERE product_id = %d AND variation_id = %d AND status = 'active' AND expires_at > %s AND order_id != %d",
					$product_id,
					$variation_id,
					$now,
					$exclude_order_id
				)
			);
		} else {
			$total = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(qty), 0) FROM {$table}
					 WHERE product_id = %d AND variation_id = %d AND status = 'active' AND expires_at > %s",
					$product_id,
					$variation_id,
					$now
				)
			);
		}

		return (int) $total;
	}

	/**
	 * Returns a map of "product_id:variation_id" => reserved_qty across all active reservations.
	 */
	public static function get_all_reserved_map(): array {
		self::expire_stale_reservations();

		global $wpdb;
		$table = LSW_Database::table_reservations();
		$now   = gmdate( 'Y-m-d H:i:s' );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT product_id, variation_id, COALESCE(SUM(qty), 0) AS total_qty
				 FROM {$table}
				 WHERE status = 'active' AND expires_at > %s
				 GROUP BY product_id, variation_id",
				$now
			),
			ARRAY_A
		);

		$map = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$key         = (int) $row['product_id'] . ':' . (int) $row['variation_id'];
				$map[ $key ] = (int) $row['total_qty'];
			}
		}

		return $map;
	}

	/**
	 * Replaces active reservations for an order after verifying available stock.
	 *
	 * @param int   $order_id Order ID.
	 * @param int   $event_id Event ID.
	 * @param array $items    Array of ['product_id' => int, 'variation_id' => int, 'qty' => int].
	 * @param int   $minutes  Reservation TTL in minutes.
	 * @return array{ok:bool, error?:string, expires_at?:string}
	 */
	public static function sync_order_reservations( int $order_id, int $event_id, array $items, int $minutes = 15 ): array {
		self::expire_stale_reservations();

		// Consolidate requested quantities per SKU/variation to validate atomically.
		$requested = array();
		foreach ( $items as $item ) {
			$pid = (int) ( $item['product_id'] ?? 0 );
			$vid = (int) ( $item['variation_id'] ?? 0 );
			$qty = max( 0, (int) ( $item['qty'] ?? 0 ) );
			if ( $pid <= 0 || $qty <= 0 ) {
				continue;
			}
			$key = $pid . ':' . $vid;
			if ( ! isset( $requested[ $key ] ) ) {
				$requested[ $key ] = array(
					'product_id'   => $pid,
					'variation_id' => $vid,
					'qty'          => 0,
				);
			}
			$requested[ $key ]['qty'] += $qty;
		}

		foreach ( $requested as $req ) {
			$physical  = LSW_WC_Adapter::get_physical_stock( $req['product_id'], $req['variation_id'] );
			$reserved  = self::get_reserved_qty( $req['product_id'], $req['variation_id'], $order_id );
			$available = max( 0, $physical - $reserved );

			if ( $req['qty'] > $available ) {
				$name = LSW_WC_Adapter::get_item_display_name( $req['product_id'], $req['variation_id'] );
				return array(
					'ok'    => false,
					'error' => sprintf(
						'Estoque insuficiente para "%s": disponível %d (físico %d, reservado em outras sacolas %d), solicitado %d.',
						$name,
						$available,
						$physical,
						$reserved,
						$req['qty']
					),
				);
			}
		}

		global $wpdb;
		$table      = LSW_Database::table_reservations();
		$now_ts     = time();
		$now        = gmdate( 'Y-m-d H:i:s', $now_ts );
		$expires_at = gmdate( 'Y-m-d H:i:s', $now_ts + ( max( 1, $minutes ) * 60 ) );

		// Release previous active reservations for this order before inserting the updated snapshot.
		$wpdb->update(
			$table,
			array( 'status' => 'released' ),
			array(
				'order_id' => $order_id,
				'status'   => 'active',
			),
			array( '%s' ),
			array( '%d', '%s' )
		);

		foreach ( $requested as $req ) {
			$wpdb->insert(
				$table,
				array(
					'order_id'     => $order_id,
					'event_id'     => $event_id,
					'product_id'   => $req['product_id'],
					'variation_id' => $req['variation_id'],
					'qty'          => $req['qty'],
					'status'       => 'active',
					'expires_at'   => $expires_at,
					'created_at'   => $now,
				),
				array( '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s' )
			);
		}

		return array(
			'ok'         => true,
			'expires_at' => $expires_at,
		);
	}

	/**
	 * Extends active reservations for an order by $minutes from now.
	 */
	public static function extend_order_reservations( int $order_id, int $minutes = 15 ): string {
		global $wpdb;
		$table      = LSW_Database::table_reservations();
		$expires_at = gmdate( 'Y-m-d H:i:s', time() + ( max( 1, $minutes ) * 60 ) );

		$wpdb->update(
			$table,
			array( 'expires_at' => $expires_at ),
			array(
				'order_id' => $order_id,
				'status'   => 'active',
			),
			array( '%s' ),
			array( '%d', '%s' )
		);

		return $expires_at;
	}

	/**
	 * Marks reservations as converted when payment is completed.
	 */
	public static function convert_order_reservations( int $order_id ): void {
		global $wpdb;
		$table = LSW_Database::table_reservations();

		$wpdb->update(
			$table,
			array( 'status' => 'converted' ),
			array(
				'order_id' => $order_id,
				'status'   => 'active',
			),
			array( '%s' ),
			array( '%d', '%s' )
		);
	}

	/**
	 * Releases active reservations when a live order is cancelled.
	 */
	public static function release_order_reservations( int $order_id ): void {
		global $wpdb;
		$table = LSW_Database::table_reservations();

		$wpdb->update(
			$table,
			array( 'status' => 'released' ),
			array(
				'order_id' => $order_id,
				'status'   => 'active',
			),
			array( '%s' ),
			array( '%d', '%s' )
		);
	}

	/**
	 * Returns active expiration timestamp for an order, or null if none active.
	 */
	public static function get_order_expiry( int $order_id ): ?string {
		self::expire_stale_reservations();

		global $wpdb;
		$table = LSW_Database::table_reservations();
		$now   = gmdate( 'Y-m-d H:i:s' );

		$expires_at = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(expires_at) FROM {$table} WHERE order_id = %d AND status = 'active' AND expires_at > %s",
				$order_id,
				$now
			)
		);

		if ($expires_at) {
			return (string) $expires_at;
		}

		// Once every hold for the order has lapsed, keep the last expiry so the
		// dashboard can show the order as expired instead of an active-looking
		// reservation with no countdown.
		$last_expired = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(expires_at) FROM {$table} WHERE order_id = %d AND status = 'expired' AND expires_at < %s",
				$order_id,
				$now
			)
		);

		return $last_expired ? (string) $last_expired : null;
	}

	/**
	 * Lists active reservations for operator inspection.
	 */
	public static function list_active_reservations(): array {
		self::expire_stale_reservations();

		global $wpdb;
		$table = LSW_Database::table_reservations();
		$now   = gmdate( 'Y-m-d H:i:s' );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status = 'active' AND expires_at > %s ORDER BY expires_at ASC",
				$now
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}
}
