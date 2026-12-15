<?php
/**
 * Cart & Checkout blocks support.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the gateway with the block checkout.
 */
final class Coinvoy_Blocks {

	/**
	 * Hook in.
	 */
	public static function init() {
		// WooCommerce may announce Blocks before this plugin boots (both run on plugins_loaded).
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::load();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'load' ) );
		}
	}

	/**
	 * Define the integration class once Blocks is available.
	 */
	public static function load() {
		if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			return;
		}
		require_once COINVOY_PATH . 'includes/blocks/class-coinvoy-blocks-method.php';

		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			static function ( $registry ) {
				$registry->register( new Coinvoy_Blocks_Method( Coinvoy_Payment::CRYPTO ) );
			}
		);
	}
}
