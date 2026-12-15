<?php
/**
 * One payment method in the block checkout.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Server side of a block payment method. The client side is assets/js/blocks.js.
 */
final class Coinvoy_Blocks_Method extends AbstractPaymentMethodType {

	/**
	 * Gateway instance.
	 *
	 * @var Coinvoy_Gateway|null
	 */
	private $gateway;

	/**
	 * Constructor.
	 *
	 * @param string $id Gateway id.
	 */
	public function __construct( $id ) {
		$this->name = $id;
	}

	/**
	 * Load the gateway.
	 */
	public function initialize() {
		$gateways      = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		$this->gateway = isset( $gateways[ $this->name ] ) ? $gateways[ $this->name ] : null;
		$this->settings = $this->gateway ? $this->gateway->settings : array();
	}

	/**
	 * Offered when the gateway is.
	 *
	 * @return bool
	 */
	public function is_active() {
		return $this->gateway && $this->gateway->is_available();
	}

	/**
	 * Client script.
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		$handle = 'coinvoy-blocks';
		if ( ! wp_script_is( $handle, 'registered' ) ) {
			wp_register_script(
				$handle,
				COINVOY_URL . 'assets/js/blocks.js',
				array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities', 'wp-i18n' ),
				Coinvoy_Checkout::asset_version( 'assets/js/blocks.js' ),
				true
			);
			wp_set_script_translations( $handle, 'coinvoy-checkout', COINVOY_PATH . 'languages' );
		}
		wp_enqueue_style( 'coinvoy-frontend', COINVOY_URL . 'assets/css/frontend.css', array(), Coinvoy_Checkout::asset_version( 'assets/css/frontend.css' ) );
		return array( $handle );
	}

	/**
	 * Data handed to the client.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		$data = array(
			'title'       => $this->gateway ? $this->gateway->get_title() : '',
			'description' => $this->gateway ? $this->gateway->get_description() : '',
			'icon'        => $this->gateway ? $this->gateway->icon : '',
			'supports'    => $this->gateway ? array_values( array_filter( $this->gateway->supports, array( $this->gateway, 'supports' ) ) ) : array( 'products' ),
			'coins'       => array(),
			'i18n'        => array(
				'choose' => __( 'Choose a coin', 'coinvoy-checkout' ),
				'search' => __( 'Search coins…', 'coinvoy-checkout' ),
				'none'   => __( 'Please choose the coin you want to pay with.', 'coinvoy-checkout' ),
				'note'   => __( 'Amounts are estimates. The exact amount is fixed when you place the order.', 'coinvoy-checkout' ),
			),
		);

		if ( Coinvoy_Payment::CRYPTO === $this->name && $this->gateway instanceof Coinvoy_Gateway_Crypto ) {
			$coins = $this->gateway->enabled_coins();
			// Prices let the block show "≈ amount" that follows the cart total as it changes.
			$rates = $coins ? Coinvoy_Api::rates( get_woocommerce_currency() ) : array();
			foreach ( $coins as $id => $coin ) {
				$data['coins'][] = array(
					'id'       => $id,
					'ticker'   => strtoupper( $coin['ticker'] ),
					'network'  => Coinvoy_Coins::network_short( $id ),
					'logo'     => $coin['logo'],
					'rate'     => isset( $rates[ $id ] ) ? (float) $rates[ $id ] : 0,
					'decimals' => (int) $coin['display_decimals'],
				);
			}
		}

		return $data;
	}
}
