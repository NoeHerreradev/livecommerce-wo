<?php
if ( ! defined( 'ABSPATH' ) ) {
	require_once __DIR__ . '/wp-wc-shim.php';
	require_once __DIR__ . '/seed.php';
	lsw_seed_demo_data();
}
$req_path    = parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH ) ?: '/';
$is_portal   = ( '/portal' === rtrim( $req_path, '/' ) ) || ! empty( $_GET['lsw_portal'] ) || ( ( $_GET['view'] ?? '' ) === 'portal' );
$default_view = $is_portal ? 'portal' : 'live';
?><!doctype html>
<html lang="pt-BR">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo $is_portal ? 'Portal do Cliente — LiveCommerce Woo' : 'LiveCommerce Woo — Loja Virtual & Painel de Vendas ao Vivo'; ?></title>
	<link rel="stylesheet" href="/plugin-assets/css/app.css">
	<link rel="stylesheet" href="/plugin-assets/css/live.css">
</head>
<body class="lsw-standalone-body">
	<div id="lsw-app-root" data-initial-view="<?php echo esc_attr( $default_view ); ?>"<?php echo $is_portal ? ' data-portal-mode="1"' : ''; ?>></div>
	<script>
		window.LSW_CONFIG = {
			restBase: '/wp-json/live-sales/v1',
			nonce: 'demo-nonce',
			defaultView: <?php echo wp_json_encode( $default_view ); ?>,
			portalMode: <?php echo $is_portal ? 'true' : 'false'; ?>,
			isAdmin: <?php echo $is_portal ? 'false' : 'true'; ?>
		};
	</script>
	<script src="/plugin-assets/js/i18n.js"></script>
	<script src="/plugin-assets/js/app.js"></script>
</body>
</html>
