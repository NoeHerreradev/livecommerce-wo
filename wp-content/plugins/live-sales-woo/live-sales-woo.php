<?php
/**
 * Plugin Name:       Live Sales & E-commerce Manager for WooCommerce
 * Plugin URI:        https://github.com/example/live-sales-woo
 * Description:       E-commerce integrado a painel de vendas ao vivo (lives), reserva temporária de estoque, acúmulo de itens, links personalizados de checkout para WhatsApp/Direct, Pix e relatórios administrativos.
 * Version:           1.0.0
 * Author:            Portfolio Demo Developer
 * Text Domain:       live-sales-woo
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * WC requires at least: 8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LSW_VERSION', '1.0.0' );
define( 'LSW_PLUGIN_FILE', __FILE__ );
define( 'LSW_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LSW_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once LSW_PLUGIN_DIR . 'includes/class-lsw-database.php';
require_once LSW_PLUGIN_DIR . 'includes/class-lsw-reservations.php';
require_once LSW_PLUGIN_DIR . 'includes/class-lsw-wc-adapter.php';
require_once LSW_PLUGIN_DIR . 'includes/class-lsw-pix-gateway.php';
require_once LSW_PLUGIN_DIR . 'includes/class-lsw-rest-api.php';
require_once LSW_PLUGIN_DIR . 'includes/class-lsw-shortcodes.php';

final class LSW_Plugin {

	private static ?LSW_Plugin $instance = null;

	public static function instance(): LSW_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'before_woocommerce_init', array( $this, 'declare_hpos_compatibility' ) );
		add_action( 'plugins_loaded', array( $this, 'init' ) );
		add_action( 'lsw_expire_reservations_event', array( 'LSW_Reservations', 'expire_stale_reservations' ) );
		add_filter( 'cron_schedules', array( $this, 'register_cron_interval' ) );
	}

	public static function activate(): void {
		LSW_Database::create_tables();
		if ( ! wp_next_scheduled( 'lsw_expire_reservations_event' ) ) {
			wp_schedule_event( time(), 'lsw_every_minute', 'lsw_expire_reservations_event' );
		}
	}

	public static function deactivate(): void {
		$timestamp = wp_next_scheduled( 'lsw_expire_reservations_event' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'lsw_expire_reservations_event' );
		}
	}

	public function declare_hpos_compatibility(): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', LSW_PLUGIN_FILE, true );
		}
	}

	public function register_cron_interval( array $schedules ): array {
		$schedules['lsw_every_minute'] = array(
			'interval' => 60,
			'display'  => __( 'Every Minute (Live Sales Stock Expiry)', 'live-sales-woo' ),
		);
		return $schedules;
	}

	public function init(): void {
		if ( ! class_exists( 'WooCommerce' ) && ! defined( 'LSW_DEMO_MODE' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_woocommerce_notice' ) );
			return;
		}

		add_filter( 'woocommerce_payment_gateways', array( $this, 'register_pix_gateway' ) );
		LSW_Rest_API::register();
		LSW_Shortcodes::register();
	}

	public function register_pix_gateway( array $gateways ): array {
		$gateways[] = 'WC_Gateway_LSW_Pix';
		return $gateways;
	}

	public function missing_woocommerce_notice(): void {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'Live Sales & E-commerce Manager requires WooCommerce to be installed and active.', 'live-sales-woo' );
		echo '</p></div>';
	}
}

register_activation_hook( __FILE__, array( 'LSW_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'LSW_Plugin', 'deactivate' ) );

LSW_Plugin::instance();
