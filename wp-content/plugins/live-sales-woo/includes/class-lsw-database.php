<?php
/**
 * Database schema and repository methods for Live Sales & WooCommerce integration.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LSW_Database {

	public static function table_events(): string {
		global $wpdb;
		return $wpdb->prefix . 'lsw_events';
	}

	public static function table_offers(): string {
		global $wpdb;
		return $wpdb->prefix . 'lsw_event_offers';
	}

	public static function table_reservations(): string {
		global $wpdb;
		return $wpdb->prefix . 'lsw_reservations';
	}

	public static function create_tables(): void {
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();

		$events_table       = self::table_events();
		$offers_table       = self::table_offers();
		$reservations_table = self::table_reservations();

		$sql_events = "CREATE TABLE {$events_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			title VARCHAR(190) NOT NULL,
			channel VARCHAR(50) NOT NULL DEFAULT 'Instagram',
			status VARCHAR(20) NOT NULL DEFAULT 'live',
			reservation_minutes INT(11) NOT NULL DEFAULT 15,
			started_at DATETIME NULL,
			ended_at DATETIME NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY status_idx (status)
		) {$charset_collate};";

		$sql_offers = "CREATE TABLE {$offers_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			event_id BIGINT(20) UNSIGNED NOT NULL,
			product_id BIGINT(20) UNSIGNED NOT NULL,
			variation_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			offer_price DECIMAL(10,2) NOT NULL,
			badge VARCHAR(60) NOT NULL DEFAULT '',
			active TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY event_product_idx (event_id, product_id, variation_id)
		) {$charset_collate};";

		$sql_reservations = "CREATE TABLE {$reservations_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			order_id BIGINT(20) UNSIGNED NOT NULL,
			event_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			product_id BIGINT(20) UNSIGNED NOT NULL,
			variation_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			qty INT(11) NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			expires_at DATETIME NOT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY order_idx (order_id),
			KEY product_status_idx (product_id, variation_id, status),
			KEY expires_idx (status, expires_at)
		) {$charset_collate};";

		if ( function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( $sql_events );
			dbDelta( $sql_offers );
			dbDelta( $sql_reservations );
		} else {
			$wpdb->query( $sql_events );
			$wpdb->query( $sql_offers );
			$wpdb->query( $sql_reservations );
		}
	}

	public static function get_events(): array {
		global $wpdb;
		$table = self::table_events();
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC", ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	public static function get_event( int $event_id ): ?array {
		global $wpdb;
		$table = self::table_events();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $event_id ),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	public static function create_event( array $data ): int {
		global $wpdb;
		$now        = gmdate( 'Y-m-d H:i:s' );
		$raw_status = (string) ( $data['status'] ?? 'live' );
		$status     = in_array( $raw_status, array( 'scheduled', 'live', 'ended' ), true )
			? $raw_status
			: 'live';

		$wpdb->insert(
			self::table_events(),
			array(
				'title'               => sanitize_text_field( (string) ( $data['title'] ?? 'Live Sem Título' ) ),
				'channel'             => sanitize_text_field( (string) ( $data['channel'] ?? 'Instagram' ) ),
				'status'              => $status,
				'reservation_minutes' => max( 1, min( 1440, (int) ( $data['reservation_minutes'] ?? 15 ) ) ),
				'started_at'          => 'live' === $status ? $now : null,
				'ended_at'            => 'ended' === $status ? $now : null,
				'created_at'          => $now,
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	public static function update_event_status( int $event_id, string $status ): bool {
		global $wpdb;
		if ( ! in_array( $status, array( 'scheduled', 'live', 'ended' ), true ) ) {
			return false;
		}
		$now  = gmdate( 'Y-m-d H:i:s' );
		$data = array( 'status' => $status );
		$fmt  = array( '%s' );

		if ( 'live' === $status ) {
			$data['started_at'] = $now;
			$fmt[]              = '%s';
		} elseif ( 'ended' === $status ) {
			$data['ended_at'] = $now;
			$fmt[]            = '%s';
		}

		$updated = $wpdb->update( self::table_events(), $data, array( 'id' => $event_id ), $fmt, array( '%d' ) );
		return false !== $updated;
	}

	public static function get_offers( ?int $event_id = null ): array {
		global $wpdb;
		$table = self::table_offers();
		if ( $event_id ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND active = 1 ORDER BY id DESC", $event_id ),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results( "SELECT * FROM {$table} WHERE active = 1 ORDER BY id DESC", ARRAY_A );
		}
		return is_array( $rows ) ? $rows : array();
	}

	public static function upsert_offer( array $data ): int {
		global $wpdb;
		$table        = self::table_offers();
		$event_id     = (int) ( $data['event_id'] ?? 0 );
		$product_id   = (int) ( $data['product_id'] ?? 0 );
		$variation_id = (int) ( $data['variation_id'] ?? 0 );
		$offer_price  = max( 0.01, (float) ( $data['offer_price'] ?? 0 ) );
		$badge        = sanitize_text_field( (string) ( $data['badge'] ?? 'Oferta Live' ) );

		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE event_id = %d AND product_id = %d AND variation_id = %d",
				$event_id,
				$product_id,
				$variation_id
			),
			ARRAY_A
		);

		if ( $existing ) {
			$wpdb->update(
				$table,
				array(
					'offer_price' => $offer_price,
					'badge'       => $badge,
					'active'      => 1,
				),
				array( 'id' => (int) $existing['id'] ),
				array( '%f', '%s', '%d' ),
				array( '%d' )
			);
			return (int) $existing['id'];
		}

		$wpdb->insert(
			$table,
			array(
				'event_id'     => $event_id,
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
				'offer_price'  => $offer_price,
				'badge'        => $badge,
				'active'       => 1,
				'created_at'   => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%d', '%d', '%f', '%s', '%d', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	public static function delete_offer( int $offer_id ): bool {
		global $wpdb;
		$updated = $wpdb->update(
			self::table_offers(),
			array( 'active' => 0 ),
			array( 'id' => $offer_id ),
			array( '%d' ),
			array( '%d' )
		);
		return false !== $updated;
	}
}
