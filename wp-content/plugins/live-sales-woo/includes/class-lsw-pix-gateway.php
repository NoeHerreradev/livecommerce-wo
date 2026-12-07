<?php
/**
 * WooCommerce Pix Payment Gateway & EMVCo BR Code generator.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'WC_Payment_Gateway' ) ) {
	class WC_Gateway_LSW_Pix extends WC_Payment_Gateway {

		public string $pix_key       = '';
		public string $merchant_name = '';
		public string $merchant_city = '';

		public function __construct() {
			$this->id                 = 'lsw_pix';
			$this->icon               = '';
			$this->has_fields         = false;
			$this->method_title       = __( 'Pix (Live Sales & Loja)', 'live-sales-woo' );
			$this->method_description = __( 'Pagamento instantâneo via Pix com geração de código Copia e Cola (BR Code) e QR Code.', 'live-sales-woo' );

			$this->init_form_fields();
			$this->init_settings();

			$this->title         = $this->get_option( 'title', 'Pix Instantâneo' );
			$this->description   = $this->get_option( 'description', 'Pague instantaneamente via Pix Copia e Cola ou QR Code.' );
			$this->pix_key       = $this->get_option( 'pix_key', 'loja@livecommerce.com.br' );
			$this->merchant_name = $this->get_option( 'merchant_name', 'LIVE COMMERCE STORE' );
			$this->merchant_city = $this->get_option( 'merchant_city', 'SAO PAULO' );

			add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		}

		public function init_form_fields(): void {
			$this->form_fields = array(
				'enabled'       => array(
					'title'   => __( 'Ativar/Desativar', 'live-sales-woo' ),
					'type'    => 'checkbox',
					'label'   => __( 'Ativar pagamento via Pix', 'live-sales-woo' ),
					'default' => 'yes',
				),
				'title'         => array(
					'title'   => __( 'Título', 'live-sales-woo' ),
					'type'    => 'text',
					'default' => 'Pix Instantâneo',
				),
				'pix_key'       => array(
					'title'       => __( 'Chave Pix', 'live-sales-woo' ),
					'type'        => 'text',
					'description' => __( 'CPF, CNPJ, e-mail, telefone ou chave aleatória.', 'live-sales-woo' ),
					'default'     => 'loja@livecommerce.com.br',
				),
				'merchant_name' => array(
					'title'   => __( 'Nome do Recebedor', 'live-sales-woo' ),
					'type'    => 'text',
					'default' => 'LIVE COMMERCE STORE',
				),
				'merchant_city' => array(
					'title'   => __( 'Cidade do Recebedor', 'live-sales-woo' ),
					'type'    => 'text',
					'default' => 'SAO PAULO',
				),
			);
		}

		public function process_payment( $order_id ): array {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				return array( 'result' => 'failure' );
			}

			$brcode = LSW_Pix_Helper::generate_brcode(
				$this->pix_key,
				$this->merchant_name,
				$this->merchant_city,
				(float) $order->get_total(),
				'LSW' . $order->get_id()
			);

			$order->update_meta_data( '_lsw_pix_code', $brcode );
			$order->update_status( 'on-hold', __( 'Aguardando pagamento via Pix.', 'live-sales-woo' ) );
			$order->save();

			return array(
				'result'   => 'success',
				'redirect' => $this->get_return_url( $order ),
			);
		}
	}
}

class LSW_Pix_Helper {

	/**
	 * Generates a valid EMVCo / BACEN Pix BR Code (Copia e Cola) with CRC16-CCITT checksum.
	 */
	public static function generate_brcode(
		string $pix_key,
		string $merchant_name,
		string $merchant_city,
		float $amount,
		string $txid = 'LSW001'
	): string {
		$clean_name = substr( strtoupper( preg_replace( '/[^A-Za-z0-9 ]/', '', $merchant_name ) ?: 'LOJA' ), 0, 25 );
		$clean_city = substr( strtoupper( preg_replace( '/[^A-Za-z0-9 ]/', '', $merchant_city ) ?: 'SAO PAULO' ), 0, 15 );
		$clean_txid = substr( preg_replace( '/[^A-Za-z0-9]/', '', $txid ) ?: 'LSW001', 0, 25 );

		$merchant_account = self::tlv( '00', 'br.gov.bcb.pix' ) . self::tlv( '01', trim( $pix_key ) );
		$additional_data  = self::tlv( '05', $clean_txid );

		$payload  = self::tlv( '00', '01' ); // Payload Format Indicator
		$payload .= self::tlv( '26', $merchant_account );
		$payload .= self::tlv( '52', '0000' ); // Merchant Category Code
		$payload .= self::tlv( '53', '986' );  // BRL Currency
		if ( $amount > 0 ) {
			$payload .= self::tlv( '54', number_format( $amount, 2, '.', '' ) );
		}
		$payload .= self::tlv( '58', 'BR' );
		$payload .= self::tlv( '59', $clean_name );
		$payload .= self::tlv( '60', $clean_city );
		$payload .= self::tlv( '62', $additional_data );
		$payload .= '6304';

		return $payload . self::crc16( $payload );
	}

	private static function tlv( string $id, string $value ): string {
		$len = str_pad( (string) strlen( $value ), 2, '0', STR_PAD_LEFT );
		return $id . $len . $value;
	}

	private static function crc16( string $payload ): string {
		$crc = 0xFFFF;
		$len = strlen( $payload );
		for ( $i = 0; $i < $len; $i++ ) {
			$crc ^= ( ord( $payload[ $i ] ) << 8 );
			for ( $bit = 0; $bit < 8; $bit++ ) {
				if ( ( $crc & 0x8000 ) !== 0 ) {
					$crc = ( ( $crc << 1 ) ^ 0x1021 ) & 0xFFFF;
				} else {
					$crc = ( $crc << 1 ) & 0xFFFF;
				}
			}
		}
		return strtoupper( str_pad( dechex( $crc ), 4, '0', STR_PAD_LEFT ) );
	}
}
