<?php
/**
 * Lightweight WordPress + WooCommerce + $wpdb (SQLite) compatibility runtime
 * for instant local demo and automated CLI testing of the Live Sales plugin.
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'LSW_DEMO_MODE' ) ) {
	define( 'LSW_DEMO_MODE', true );
}
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

$GLOBALS['lsw_hooks']       = array();
$GLOBALS['lsw_rest_routes'] = array();
$GLOBALS['lsw_db_path']     = $GLOBALS['lsw_db_path'] ?? ( __DIR__ . '/data/demo.sqlite' );

function lsw_shim_pdo(): PDO {
	static $pdo_map = array();
	$path = $GLOBALS['lsw_db_path'];
	if ( ! isset( $pdo_map[ $path ] ) ) {
		if ( ':memory:' !== $path ) {
			$dir = dirname( $path );
			if ( ! is_dir( $dir ) ) {
				mkdir( $dir, 0775, true );
			}
		}
		$pdo = new PDO( 'sqlite:' . $path );
		$pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
		$pdo->setAttribute( PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC );
		$pdo_map[ $path ] = $pdo;
		lsw_shim_init_core_tables( $pdo );
	}
	return $pdo_map[ $path ];
}

function lsw_shim_init_core_tables( PDO $pdo ): void {
	$pdo->exec(
		"CREATE TABLE IF NOT EXISTS wp_lsw_products (
			id INTEGER PRIMARY KEY AUTOINCREMENT,
			parent_id INTEGER NOT NULL DEFAULT 0,
			type TEXT NOT NULL DEFAULT 'simple',
			name TEXT NOT NULL,
			sku TEXT NOT NULL DEFAULT '',
			description TEXT NOT NULL DEFAULT '',
			price REAL NOT NULL DEFAULT 0,
			regular_price REAL NOT NULL DEFAULT 0,
			stock_quantity INTEGER NOT NULL DEFAULT 0,
			attributes_json TEXT NOT NULL DEFAULT '{}',
			status TEXT NOT NULL DEFAULT 'publish'
		)"
	);
	$pdo->exec(
		"CREATE TABLE IF NOT EXISTS wp_lsw_customers (
			id INTEGER PRIMARY KEY AUTOINCREMENT,
			name TEXT NOT NULL,
			email TEXT NOT NULL DEFAULT '',
			phone TEXT NOT NULL DEFAULT '',
			instagram TEXT NOT NULL DEFAULT '',
			address TEXT NOT NULL DEFAULT '',
			created_at TEXT NOT NULL
		)"
	);
	$pdo->exec(
		"CREATE TABLE IF NOT EXISTS wp_lsw_orders (
			id INTEGER PRIMARY KEY AUTOINCREMENT,
			status TEXT NOT NULL DEFAULT 'pending',
			customer_id INTEGER NOT NULL DEFAULT 0,
			billing_first_name TEXT NOT NULL DEFAULT '',
			billing_email TEXT NOT NULL DEFAULT '',
			billing_phone TEXT NOT NULL DEFAULT '',
			billing_address_1 TEXT NOT NULL DEFAULT '',
			shipping_total REAL NOT NULL DEFAULT 0,
			total REAL NOT NULL DEFAULT 0,
			items_json TEXT NOT NULL DEFAULT '[]',
			meta_json TEXT NOT NULL DEFAULT '{}',
			created_at TEXT NOT NULL
		)"
	);
}

class LSW_Shim_WPDB {
	public string $prefix = 'wp_';
	public int $insert_id = 0;

	public function get_charset_collate(): string {
		return '';
	}

	public function prepare( string $query, ...$args ): array {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		return array(
			'__prepared' => true,
			'query'      => $query,
			'args'       => $args,
		);
	}

	private function run_prepared( $sql_or_prepared ): PDOStatement {
		$pdo = lsw_shim_pdo();
		if ( is_array( $sql_or_prepared ) && ! empty( $sql_or_prepared['__prepared'] ) ) {
			$idx  = 0;
			$args = $sql_or_prepared['args'];
			$sql  = preg_replace_callback(
				'/%[dfs]/',
				static function () use ( &$idx, $args ) {
					return '?';
				},
				$sql_or_prepared['query']
			);
			$stmt = $pdo->prepare( $sql );
			$stmt->execute( array_values( $args ) );
			return $stmt;
		}
		$sql = $this->translate_ddl( (string) $sql_or_prepared );
		return $pdo->query( $sql );
	}

	private function translate_ddl( string $sql ): string {
		if ( false !== stripos( $sql, 'CREATE TABLE' ) ) {
			$sql = preg_replace( '/BIGINT\(\d+\)\s+UNSIGNED/i', 'INTEGER', $sql );
			$sql = preg_replace( '/INT\(\d+\)/i', 'INTEGER', $sql );
			$sql = preg_replace( '/TINYINT\(\d+\)/i', 'INTEGER', $sql );
			$sql = preg_replace( '/NOT NULL AUTO_INCREMENT/i', 'PRIMARY KEY AUTOINCREMENT', $sql );
			$sql = preg_replace( '/,\s*PRIMARY KEY\s*\([^)]+\)/i', '', $sql );
			$sql = preg_replace( '/,\s*KEY\s+[a-zA-Z0-9_]+\s*\([^)]+\)/i', '', $sql );
			$sql = str_ireplace( 'CREATE TABLE ', 'CREATE TABLE IF NOT EXISTS ', $sql );
		}
		return $sql;
	}

	public function query( $sql ) {
		$stmt = $this->run_prepared( $sql );
		return $stmt->rowCount();
	}

	public function insert( string $table, array $data, array $format = array() ): int {
		$pdo  = lsw_shim_pdo();
		$cols = array_keys( $data );
		$ph   = implode( ', ', array_fill( 0, count( $cols ), '?' ) );
		$sql  = 'INSERT INTO ' . $table . ' (' . implode( ', ', $cols ) . ') VALUES (' . $ph . ')';
		$stmt = $pdo->prepare( $sql );
		$stmt->execute( array_values( $data ) );
		$this->insert_id = (int) $pdo->lastInsertId();
		return 1;
	}

	public function update( string $table, array $data, array $where, array $format = array(), array $where_format = array() ): int {
		$pdo    = lsw_shim_pdo();
		$sets   = array();
		$params = array();
		foreach ( $data as $col => $val ) {
			$sets[]   = "{$col} = ?";
			$params[] = $val;
		}
		$conds = array();
		foreach ( $where as $col => $val ) {
			$conds[]  = "{$col} = ?";
			$params[] = $val;
		}
		$sql  = 'UPDATE ' . $table . ' SET ' . implode( ', ', $sets ) . ' WHERE ' . implode( ' AND ', $conds );
		$stmt = $pdo->prepare( $sql );
		$stmt->execute( $params );
		return $stmt->rowCount();
	}

	public function get_results( $sql, string $output = ARRAY_A ): array {
		$stmt = $this->run_prepared( $sql );
		return $stmt->fetchAll( PDO::FETCH_ASSOC );
	}

	public function get_row( $sql, string $output = ARRAY_A ): ?array {
		$stmt = $this->run_prepared( $sql );
		$row  = $stmt->fetch( PDO::FETCH_ASSOC );
		return is_array( $row ) ? $row : null;
	}

	public function get_var( $sql ) {
		$stmt = $this->run_prepared( $sql );
		$val  = $stmt->fetchColumn();
		return false === $val ? null : $val;
	}
}

$GLOBALS['wpdb'] = new LSW_Shim_WPDB();

// WordPress Core Helpers
function plugin_dir_path( string $file ): string { return rtrim( dirname( $file ), '/' ) . '/'; }
function plugin_dir_url( string $file ): string { return '/plugin-assets/'; }
function register_activation_hook( string $file, $cb ): void {}
function register_deactivation_hook( string $file, $cb ): void {}
function add_action( string $hook, $cb, int $priority = 10 ): void { $GLOBALS['lsw_hooks'][ $hook ][] = $cb; }
function add_filter( string $hook, $cb, int $priority = 10 ): void {}
function add_shortcode( string $tag, $cb ): void {}
function add_menu_page( ...$args ): void {}
function wp_enqueue_style( ...$args ): void {}
function wp_enqueue_script( ...$args ): void {}
function wp_localize_script( ...$args ): void {}
function wp_create_nonce( string $action = '' ): string { return 'demo-nonce'; }
function wp_next_scheduled( string $hook ) { return false; }
function wp_schedule_event( ...$args ): void {}
function wp_unschedule_event( ...$args ): void {}
function current_user_can( string $cap ): bool { return true; }
function rest_url( string $path = '' ): string { return '/wp-json/' . ltrim( $path, '/' ); }
function home_url( string $path = '/' ): string { return $path; }
function add_query_arg( array $args, string $url ): string { return $url . '?' . http_build_query( $args ); }
function sanitize_text_field( string $str ): string { return trim( strip_tags( $str ) ); }
function sanitize_email( string $email ): string { return filter_var( trim( $email ), FILTER_SANITIZE_EMAIL ) ?: ''; }
function sanitize_title( string $str ): string { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $str ) ), '-' ); }
function wp_strip_all_tags( string $str ): string { return trim( strip_tags( $str ) ); }
function esc_html( string $str ): string { return htmlspecialchars( $str, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( string $str ): string { return htmlspecialchars( $str, ENT_QUOTES, 'UTF-8' ); }
function esc_url( string $str ): string { return htmlspecialchars( $str, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( string $str ): string { return $str; }
function esc_html__( string $str, string $domain = '' ): string { return esc_html( $str ); }
function __( string $str, string $domain = '' ): string { return $str; }
function wp_json_encode( $data ): string { return json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); }

// REST API Classes & Registration
class WP_REST_Request {
	private array $params;
	private array $json;
	public function __construct( array $params = array(), array $json = array() ) {
		$this->params = $params;
		$this->json   = $json;
	}
	public function get_param( string $key ) { return $this->params[ $key ] ?? ( $this->json[ $key ] ?? null ); }
	public function get_params(): array { return $this->params; }
	public function get_json_params(): array { return $this->json; }
	public function set_route_params( array $route_params ): void {
		$this->params = array_merge( $this->params, $route_params );
	}
}

class WP_REST_Response {
	public $data;
	public int $status;
	public function __construct( $data, int $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}
}

function register_rest_route( string $ns, string $route, array $args ): void {
	$endpoints = isset( $args['methods'] ) ? array( $args ) : $args;
	foreach ( $endpoints as $ep ) {
		$GLOBALS['lsw_rest_routes'][] = array(
			'namespace' => $ns,
			'route'     => $route,
			'methods'   => strtoupper( (string) $ep['methods'] ),
			'callback'  => $ep['callback'],
		);
	}
}

// WooCommerce Shim Classes
class WC_Payment_Gateway {
	public string $id = '';
	public string $icon = '';
	public bool $has_fields = false;
	public string $method_title = '';
	public string $method_description = '';
	public string $title = '';
	public string $description = '';
	public array $form_fields = array();
	public function init_settings(): void {}
	public function get_option( string $k, string $default = '' ): string { return $default; }
	public function get_return_url( $order ): string { return '/'; }
}

class LSW_Demo_Product {
	protected array $data = array(
		'id'              => 0,
		'parent_id'       => 0,
		'type'            => 'simple',
		'name'            => '',
		'sku'             => '',
		'description'     => '',
		'price'           => 0.0,
		'regular_price'   => 0.0,
		'stock_quantity'  => 0,
		'attributes_json' => '{}',
		'status'          => 'publish',
	);
	public function __construct( array $row = array() ) {
		$this->data = array_merge( $this->data, $row );
	}
	public function get_id(): int { return (int) $this->data['id']; }
	public function get_type(): string { return (string) $this->data['type']; }
	public function get_name(): string { return (string) $this->data['name']; }
	public function get_sku(): string { return (string) $this->data['sku']; }
	public function get_short_description(): string { return (string) $this->data['description']; }
	public function get_price(): float { return (float) $this->data['price']; }
	public function get_regular_price(): float { return (float) ( $this->data['regular_price'] ?: $this->data['price'] ); }
	public function get_stock_quantity(): int { return (int) $this->data['stock_quantity']; }
	public function get_image_id(): int { return 0; }
	public function get_attributes(): array {
		return json_decode( (string) $this->data['attributes_json'], true ) ?: array();
	}
	public function get_children(): array {
		$stmt = lsw_shim_pdo()->prepare( "SELECT id FROM wp_lsw_products WHERE parent_id = ? AND type = 'variation' ORDER BY id ASC" );
		$stmt->execute( array( $this->get_id() ) );
		return array_map( 'intval', $stmt->fetchAll( PDO::FETCH_COLUMN ) );
	}
	public function set_parent_id( int $id ): void { $this->data['parent_id'] = $id; }
	public function set_name( string $n ): void { $this->data['name'] = $n; }
	public function set_sku( string $s ): void { $this->data['sku'] = $s; }
	public function set_short_description( string $d ): void { $this->data['description'] = $d; }
	public function set_price( string $p ): void { $this->data['price'] = (float) $p; }
	public function set_regular_price( string $p ): void {
		$this->data['regular_price'] = (float) $p;
		if ( ! $this->data['price'] ) $this->data['price'] = (float) $p;
	}
	public function set_manage_stock( bool $b ): void {}
	public function set_stock_quantity( int $q ): void { $this->data['stock_quantity'] = $q; }
	public function set_attributes( array $a ): void { $this->data['attributes_json'] = wp_json_encode( $a ); }
	public function set_status( string $s ): void { $this->data['status'] = $s; }
	public function save(): int {
		$pdo = lsw_shim_pdo();
		if ( $this->get_id() > 0 ) {
			$stmt = $pdo->prepare(
				'UPDATE wp_lsw_products SET parent_id=?, type=?, name=?, sku=?, description=?, price=?, regular_price=?, stock_quantity=?, attributes_json=?, status=? WHERE id=?'
			);
			$stmt->execute( array(
				$this->data['parent_id'], $this->data['type'], $this->data['name'], $this->data['sku'],
				$this->data['description'], $this->data['price'], $this->data['regular_price'],
				$this->data['stock_quantity'], $this->data['attributes_json'], $this->data['status'], $this->get_id(),
			) );
			return $this->get_id();
		}
		$stmt = $pdo->prepare(
			'INSERT INTO wp_lsw_products (parent_id, type, name, sku, description, price, regular_price, stock_quantity, attributes_json, status) VALUES (?,?,?,?,?,?,?,?,?,?)'
		);
		$stmt->execute( array(
			$this->data['parent_id'], $this->data['type'], $this->data['name'], $this->data['sku'],
			$this->data['description'], $this->data['price'], $this->data['regular_price'],
			$this->data['stock_quantity'], $this->data['attributes_json'], $this->data['status'],
		) );
		$this->data['id'] = (int) $pdo->lastInsertId();
		return $this->get_id();
	}
}

class WC_Product_Simple extends LSW_Demo_Product {
	public function __construct( array $row = array() ) {
		parent::__construct( array_merge( array( 'type' => 'simple' ), $row ) );
	}
}
class WC_Product_Variable extends LSW_Demo_Product {
	public function __construct( array $row = array() ) {
		parent::__construct( array_merge( array( 'type' => 'variable' ), $row ) );
	}
}
class WC_Product_Variation extends LSW_Demo_Product {
	public function __construct( array $row = array() ) {
		parent::__construct( array_merge( array( 'type' => 'variation' ), $row ) );
	}
}

function wc_get_products( array $args = array() ): array {
	$pdo  = lsw_shim_pdo();
	$sql  = "SELECT * FROM wp_lsw_products WHERE parent_id = 0 AND status = 'publish'";
	$bind = array();
	if ( ! empty( $args['s'] ) ) {
		$sql   .= ' AND (name LIKE ? OR sku LIKE ?)';
		$q      = '%' . $args['s'] . '%';
		$bind[] = $q;
		$bind[] = $q;
	}
	$sql .= ' ORDER BY id DESC';
	$stmt = $pdo->prepare( $sql );
	$stmt->execute( $bind );
	$out = array();
	foreach ( $stmt->fetchAll() as $row ) {
		$out[] = 'variable' === $row['type'] ? new WC_Product_Variable( $row ) : new WC_Product_Simple( $row );
	}
	return $out;
}

function wc_get_product( int $id ): ?LSW_Demo_Product {
	$stmt = lsw_shim_pdo()->prepare( 'SELECT * FROM wp_lsw_products WHERE id = ?' );
	$stmt->execute( array( $id ) );
	$row = $stmt->fetch();
	if ( ! $row ) {
		return null;
	}
	if ( 'variable' === $row['type'] ) return new WC_Product_Variable( $row );
	if ( 'variation' === $row['type'] ) return new WC_Product_Variation( $row );
	return new WC_Product_Simple( $row );
}

function wc_update_product_stock( LSW_Demo_Product $product, int $qty, string $op = 'decrease' ): int {
	$cur = $product->get_stock_quantity();
	$new = 'increase' === $op ? $cur + $qty : max( 0, $cur - $qty );
	$product->set_stock_quantity( $new );
	$product->save();
	return $new;
}

class WC_Order_Item_Product {
	private int $product_id = 0;
	private int $variation_id = 0;
	private string $name = '';
	private int $quantity = 1;
	private float $subtotal = 0.0;
	private float $total = 0.0;

	public function __construct( array $row = array() ) {
		$this->product_id   = (int) ( $row['product_id'] ?? 0 );
		$this->variation_id = (int) ( $row['variation_id'] ?? 0 );
		$this->name         = (string) ( $row['name'] ?? '' );
		$this->quantity     = max( 1, (int) ( $row['qty'] ?? 1 ) );
		$this->subtotal     = (float) ( $row['subtotal'] ?? ( $row['total'] ?? 0 ) );
		$this->total        = (float) ( $row['total'] ?? 0 );
	}
	public function set_product( $p ): void {}
	public function set_product_id( int $id ): void { $this->product_id = $id; }
	public function set_variation_id( int $id ): void { $this->variation_id = $id; }
	public function set_name( string $n ): void { $this->name = $n; }
	public function set_quantity( int $q ): void { $this->quantity = $q; }
	public function set_subtotal( float $s ): void { $this->subtotal = $s; }
	public function set_total( float $t ): void { $this->total = $t; }
	public function get_product_id(): int { return $this->product_id; }
	public function get_variation_id(): int { return $this->variation_id; }
	public function get_name(): string { return $this->name; }
	public function get_quantity(): int { return $this->quantity; }
	public function get_subtotal(): float { return $this->subtotal; }
	public function get_total(): float { return $this->total; }
	public function to_array(): array {
		return array(
			'product_id'   => $this->product_id,
			'variation_id' => $this->variation_id,
			'name'         => $this->name,
			'qty'          => $this->quantity,
			'subtotal'     => $this->subtotal,
			'total'        => $this->total,
		);
	}
}

class WC_Order {
	private array $data;
	private array $items = array();
	private array $meta  = array();

	public function __construct( array $row = array() ) {
		$this->data = array_merge(
			array(
				'id'                 => 0,
				'status'             => 'pending',
				'customer_id'        => 0,
				'billing_first_name' => '',
				'billing_email'      => '',
				'billing_phone'      => '',
				'billing_address_1'  => '',
				'shipping_total'     => 0.0,
				'total'              => 0.0,
				'created_at'         => gmdate( 'Y-m-d H:i:s' ),
			),
			$row
		);
		$raw_items = json_decode( (string) ( $row['items_json'] ?? '[]' ), true ) ?: array();
		foreach ( $raw_items as $idx => $it ) {
			$this->items[ $idx ] = new WC_Order_Item_Product( $it );
		}
		$this->meta = json_decode( (string) ( $row['meta_json'] ?? '{}' ), true ) ?: array();
	}

	public function get_id(): int { return (int) $this->data['id']; }
	public function get_status(): string { return (string) $this->data['status']; }
	public function get_customer_id(): int { return (int) $this->data['customer_id']; }
	public function get_billing_first_name(): string { return (string) $this->data['billing_first_name']; }
	public function get_billing_email(): string { return (string) $this->data['billing_email']; }
	public function get_billing_phone(): string { return (string) $this->data['billing_phone']; }
	public function get_billing_address_1(): string { return (string) $this->data['billing_address_1']; }
	public function get_shipping_total(): float { return (float) $this->data['shipping_total']; }
	public function get_total(): float { return (float) $this->data['total']; }
	public function get_items(): array { return $this->items; }
	public function get_meta( string $key ) { return $this->meta[ $key ] ?? ''; }
	public function get_date_created(): DateTimeImmutable { return new DateTimeImmutable( $this->data['created_at'] ); }

	public function set_customer_id( int $id ): void { $this->data['customer_id'] = $id; }
	public function set_billing_first_name( string $n ): void { $this->data['billing_first_name'] = $n; }
	public function set_billing_email( string $e ): void { $this->data['billing_email'] = $e; }
	public function set_billing_phone( string $p ): void { $this->data['billing_phone'] = $p; }
	public function set_billing_address_1( string $a ): void { $this->data['billing_address_1'] = $a; }
	public function set_shipping_total( float $s ): void { $this->data['shipping_total'] = $s; }
	public function set_status( string $s ): void { $this->data['status'] = $s; }
	public function update_status( string $s, string $note = '' ): void { $this->data['status'] = $s; }
	public function update_meta_data( string $k, $v ): void { $this->meta[ $k ] = $v; }
	public function add_item( WC_Order_Item_Product $item ): void { $this->items[] = $item; }
	public function remove_item( $key ): void { unset( $this->items[ $key ] ); }

	public function calculate_totals(): void {
		$sum = 0.0;
		foreach ( $this->items as $item ) {
			$sum += $item->get_total();
		}
		$this->data['total'] = round( $sum + $this->get_shipping_total(), 2 );
	}

	public function save(): int {
		$pdo        = lsw_shim_pdo();
		$items_json = wp_json_encode( array_values( array_map( static fn( $i ) => $i->to_array(), $this->items ) ) );
		$meta_json  = wp_json_encode( $this->meta );

		if ( $this->get_id() > 0 ) {
			$stmt = $pdo->prepare(
				'UPDATE wp_lsw_orders SET status=?, customer_id=?, billing_first_name=?, billing_email=?, billing_phone=?, billing_address_1=?, shipping_total=?, total=?, items_json=?, meta_json=? WHERE id=?'
			);
			$stmt->execute( array(
				$this->data['status'], $this->data['customer_id'], $this->data['billing_first_name'],
				$this->data['billing_email'], $this->data['billing_phone'], $this->data['billing_address_1'],
				$this->data['shipping_total'], $this->data['total'], $items_json, $meta_json, $this->get_id(),
			) );
			return $this->get_id();
		}

		$stmt = $pdo->prepare(
			'INSERT INTO wp_lsw_orders (status, customer_id, billing_first_name, billing_email, billing_phone, billing_address_1, shipping_total, total, items_json, meta_json, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)'
		);
		$stmt->execute( array(
			$this->data['status'], $this->data['customer_id'], $this->data['billing_first_name'],
			$this->data['billing_email'], $this->data['billing_phone'], $this->data['billing_address_1'],
			$this->data['shipping_total'], $this->data['total'], $items_json, $meta_json, $this->data['created_at'],
		) );
		$this->data['id'] = (int) $pdo->lastInsertId();
		return $this->get_id();
	}
}

function wc_create_order(): WC_Order { return new WC_Order(); }

function wc_get_order( int $id ): ?WC_Order {
	$stmt = lsw_shim_pdo()->prepare( 'SELECT * FROM wp_lsw_orders WHERE id = ?' );
	$stmt->execute( array( $id ) );
	$row = $stmt->fetch();
	return $row ? new WC_Order( $row ) : null;
}

function wc_get_orders( array $args = array() ): array {
	$pdo   = lsw_shim_pdo();
	$sql   = 'SELECT * FROM wp_lsw_orders WHERE 1=1';
	$bind  = array();
	if ( ! empty( $args['customer_id'] ) ) {
		$sql   .= ' AND customer_id = ?';
		$bind[] = (int) $args['customer_id'];
	}
	if ( ! empty( $args['status'] ) ) {
		$statuses = (array) $args['status'];
		$ph       = implode( ',', array_fill( 0, count( $statuses ), '?' ) );
		$sql     .= " AND status IN ({$ph})";
		$bind     = array_merge( $bind, $statuses );
	}
	$sql .= ' ORDER BY id DESC';
	$stmt = $pdo->prepare( $sql );
	$stmt->execute( $bind );
	$out = array();
	foreach ( $stmt->fetchAll() as $row ) {
		$out[] = new WC_Order( $row );
	}
	return $out;
}

function lsw_demo_find_order_by_token( string $token ): ?WC_Order {
	foreach ( wc_get_orders() as $order ) {
		if ( (string) $order->get_meta( '_lsw_checkout_token' ) === $token ) {
			return $order;
		}
	}
	return null;
}

function lsw_demo_list_customers( string $search = '' ): array {
	$pdo  = lsw_shim_pdo();
	$sql  = 'SELECT * FROM wp_lsw_customers WHERE 1=1';
	$bind = array();
	if ( '' !== $search ) {
		$sql   .= ' AND (name LIKE ? OR instagram LIKE ? OR phone LIKE ? OR email LIKE ?)';
		$q      = '%' . $search . '%';
		$bind   = array( $q, $q, $q, $q );
	}
	$sql .= ' ORDER BY id DESC';
	$stmt = $pdo->prepare( $sql );
	$stmt->execute( $bind );
	return $stmt->fetchAll();
}

function lsw_demo_create_customer( array $data ): array {
	$pdo = lsw_shim_pdo();
	if ( ! empty( $data['email'] ) ) {
		$stmt = $pdo->prepare( 'SELECT * FROM wp_lsw_customers WHERE email = ?' );
		$stmt->execute( array( $data['email'] ) );
		$existing = $stmt->fetch();
		if ( $existing ) {
			return array( 'ok' => true, 'customer' => $existing );
		}
	}
	$stmt = $pdo->prepare(
		'INSERT INTO wp_lsw_customers (name, email, phone, instagram, address, created_at) VALUES (?,?,?,?,?,?)'
	);
	$stmt->execute( array(
		$data['name'], $data['email'], $data['phone'], $data['instagram'], $data['address'], gmdate( 'Y-m-d H:i:s' ),
	) );
	$id = (int) $pdo->lastInsertId();
	$stmt2 = $pdo->prepare( 'SELECT * FROM wp_lsw_customers WHERE id = ?' );
	$stmt2->execute( array( $id ) );
	return array( 'ok' => true, 'customer' => $stmt2->fetch() );
}

// Load the actual WordPress/WooCommerce plugin!
require_once dirname( __DIR__ ) . '/wp-content/plugins/live-sales-woo/live-sales-woo.php';

// Trigger plugin_loaded + rest_api_init hooks in demo mode
foreach ( $GLOBALS['lsw_hooks']['plugins_loaded'] ?? array() as $cb ) {
	call_user_func( $cb );
}
foreach ( $GLOBALS['lsw_hooks']['rest_api_init'] ?? array() as $cb ) {
	call_user_func( $cb );
}
