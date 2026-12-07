<?php
/**
 * WordPress Admin menu, shortcodes, and personalized checkout link routing.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LSW_Shortcodes {

	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend_assets' ) );
		add_shortcode( 'live_sales_store', array( __CLASS__, 'render_storefront_shortcode' ) );
		add_shortcode( 'live_sales_checkout', array( __CLASS__, 'render_checkout_shortcode' ) );
		add_shortcode( 'live_sales_portal', array( __CLASS__, 'render_portal_shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render_token_checkout' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render_customer_portal' ) );
	}

	public static function register_admin_menu(): void {
		add_menu_page(
			__( 'Vendas ao Vivo', 'live-sales-woo' ),
			__( 'Vendas ao Vivo', 'live-sales-woo' ),
			'manage_woocommerce',
			'lsw-live-panel',
			array( __CLASS__, 'render_admin_app' ),
			'dashicons-video-alt3',
			56
		);
	}

	public static function enqueue_admin_assets( string $hook ): void {
		if ( false === strpos( $hook, 'lsw-live-panel' ) ) {
			return;
		}
		self::enqueue_shared_assets( 'admin' );
	}

	public static function enqueue_frontend_assets(): void {
		self::enqueue_shared_assets( 'store' );
	}

	private static function enqueue_shared_assets( string $default_view ): void {
		wp_enqueue_style( 'lsw-app-css', LSW_PLUGIN_URL . 'assets/css/app.css', array(), LSW_VERSION );
		wp_enqueue_style( 'lsw-live-css', LSW_PLUGIN_URL . 'assets/css/live.css', array( 'lsw-app-css' ), LSW_VERSION );
		wp_enqueue_script( 'lsw-i18n-js', LSW_PLUGIN_URL . 'assets/js/i18n.js', array(), LSW_VERSION, true );
		wp_enqueue_script( 'lsw-app-js', LSW_PLUGIN_URL . 'assets/js/app.js', array( 'lsw-i18n-js' ), LSW_VERSION, true );

		wp_localize_script(
			'lsw-app-js',
			'LSW_CONFIG',
			array(
				'restBase'    => esc_url_raw( rest_url( LSW_Rest_API::NAMESPACE ) ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'defaultView' => $default_view,
				'isAdmin'     => current_user_can( 'manage_woocommerce' ),
			)
		);
	}

	public static function render_admin_app(): void {
		echo '<div class="wrap"><div id="lsw-app-root" data-initial-view="live"></div></div>';
	}

	public static function render_storefront_shortcode(): string {
		return '<div id="lsw-app-root" data-initial-view="store"></div>';
	}

	public static function render_checkout_shortcode(): string {
		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		return '<div id="lsw-app-root" data-initial-view="checkout" data-checkout-token="' . esc_attr( $token ) . '"></div>';
	}

	public static function render_portal_shortcode(): string {
		return '<div id="lsw-app-root" data-initial-view="portal" data-portal-mode="1"></div>';
	}

	/**
	 * Serves a standalone Customer Portal page when ?lsw_portal=1 is visited.
	 */
	public static function maybe_render_customer_portal(): void {
		if ( empty( $_GET['lsw_portal'] ) ) {
			return;
		}
		?><!doctype html>
		<html lang="pt-BR">
		<head>
			<meta charset="utf-8">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title><?php echo esc_html__( 'Portal do Cliente — LiveCommerce Woo', 'live-sales-woo' ); ?></title>
			<link rel="stylesheet" href="<?php echo esc_url( LSW_PLUGIN_URL . 'assets/css/app.css?ver=' . LSW_VERSION ); ?>">
			<link rel="stylesheet" href="<?php echo esc_url( LSW_PLUGIN_URL . 'assets/css/live.css?ver=' . LSW_VERSION ); ?>">
		</head>
		<body class="lsw-standalone-body">
			<div id="lsw-app-root" data-initial-view="portal" data-portal-mode="1"></div>
			<script>
				window.LSW_CONFIG = <?php echo wp_json_encode(
					array(
						'restBase'    => esc_url_raw( rest_url( LSW_Rest_API::NAMESPACE ) ),
						'nonce'       => wp_create_nonce( 'wp_rest' ),
						'defaultView' => 'portal',
						'portalMode'  => true,
						'isAdmin'     => false,
					)
				); ?>;
			</script>
			<script src="<?php echo esc_url( LSW_PLUGIN_URL . 'assets/js/i18n.js?ver=' . LSW_VERSION ); ?>"></script>
			<script src="<?php echo esc_url( LSW_PLUGIN_URL . 'assets/js/app.js?ver=' . LSW_VERSION ); ?>"></script>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Serves a clean standalone personalized checkout page when ?lsw_checkout=<token> is visited.
	 */
	public static function maybe_render_token_checkout(): void {
		if ( empty( $_GET['lsw_checkout'] ) ) {
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_GET['lsw_checkout'] ) );
		?><!doctype html>
		<html lang="pt-BR">
		<head>
			<meta charset="utf-8">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title><?php echo esc_html__( 'Checkout Personalizado — Live Commerce', 'live-sales-woo' ); ?></title>
			<link rel="stylesheet" href="<?php echo esc_url( LSW_PLUGIN_URL . 'assets/css/app.css?ver=' . LSW_VERSION ); ?>">
			<link rel="stylesheet" href="<?php echo esc_url( LSW_PLUGIN_URL . 'assets/css/live.css?ver=' . LSW_VERSION ); ?>">
		</head>
		<body class="lsw-standalone-body">
			<div id="lsw-app-root" data-initial-view="checkout" data-checkout-token="<?php echo esc_attr( $token ); ?>"></div>
			<script>
				window.LSW_CONFIG = <?php echo wp_json_encode(
					array(
						'restBase'    => esc_url_raw( rest_url( LSW_Rest_API::NAMESPACE ) ),
						'nonce'       => wp_create_nonce( 'wp_rest' ),
						'defaultView' => 'checkout',
						'token'       => $token,
						'isAdmin'     => false,
					)
				); ?>;
			</script>
			<script src="<?php echo esc_url( LSW_PLUGIN_URL . 'assets/js/i18n.js?ver=' . LSW_VERSION ); ?>"></script>
			<script src="<?php echo esc_url( LSW_PLUGIN_URL . 'assets/js/app.js?ver=' . LSW_VERSION ); ?>"></script>
		</body>
		</html>
		<?php
		exit;
	}
}
