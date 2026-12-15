<?php
/**
 * Shared settings (Coinvoy → Settings). Wallets and coins live on the payment method's own page.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitises the coinvoy_settings option.
 */
final class Coinvoy_Settings {

	const OPTION = 'coinvoy_settings';

	/**
	 * Cached values.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
	}

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Connection.
			'api_url'             => COINVOY_DEFAULT_API_URL,
			'api_key'             => '',     // Optional: own fee terms and limits from the gateway operator.
			// Payment.
			'payment_window'      => '24',   // Hours the customer has to pay (1–168).
			'cancel_unpaid'       => 'yes',  // Cancel the order when the window ends unpaid.
			'status_checks'       => 'yes',  // Also ask the gateway now and then (in case webhooks are blocked).
			'fees_paid_by'        => 'merchant', // merchant|customer.
			'tolerance'           => '0.5',  // % underpayment still accepted as paid.
			// Emails.
			'email_mode'          => 'replace', // replace|both: WooCommerce's own emails when a Coinvoy payment lands.
			'email_order_notes'   => 'yes',  // Note each Coinvoy email on the order.
			// Housekeeping.
			'debug_log'           => 'no',
			'delete_on_uninstall' => 'no',
		);
	}

	/**
	 * All values.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
			if ( defined( 'COINVOY_API_URL' ) ) {
				self::$cache['api_url'] = COINVOY_API_URL; // wp-config.php wins.
			}
			if ( defined( 'COINVOY_API_KEY' ) ) {
				self::$cache['api_key'] = COINVOY_API_KEY;
			}
		}
		return self::$cache;
	}

	/**
	 * One value.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? (string) $all[ $key ] : '';
	}

	/**
	 * Forget the cache.
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Sanitise the settings form.
	 *
	 * @param mixed $input Posted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? wp_unslash( $input ) : array();
		$out   = self::defaults();

		$out['api_url'] = self::sanitize_url( isset( $input['api_url'] ) ? $input['api_url'] : '' );
		$key            = isset( $input['api_key'] ) ? trim( sanitize_text_field( $input['api_key'] ) ) : '';
		// The field shows a mask once saved; keep the stored key unless a new one was typed.
		$out['api_key'] = ( '' !== $key && false === strpos( $key, '•' ) ) ? $key : ( isset( $input['api_key_clear'] ) ? '' : self::get( 'api_key' ) );

		$window                = isset( $input['payment_window'] ) ? absint( $input['payment_window'] ) : 24;
		$out['payment_window'] = (string) min( 168, max( 1, $window ) );

		$out['fees_paid_by'] = ( isset( $input['fees_paid_by'] ) && 'customer' === $input['fees_paid_by'] ) ? 'customer' : 'merchant';
		$tolerance           = isset( $input['tolerance'] ) ? (float) $input['tolerance'] : 0.5;
		$out['tolerance']    = (string) min( 10, max( 0, round( $tolerance, 2 ) ) );

		$out['email_mode'] = ( isset( $input['email_mode'] ) && 'both' === $input['email_mode'] ) ? 'both' : 'replace';

		foreach ( array( 'cancel_unpaid', 'status_checks', 'email_order_notes', 'debug_log', 'delete_on_uninstall' ) as $flag ) {
			$out[ $flag ] = ( isset( $input[ $flag ] ) && in_array( $input[ $flag ], array( 'yes', '1', 'on' ), true ) ) ? 'yes' : 'no';
		}

		return $out;
	}

	/**
	 * Gateway base URL: https, or http only for local development hosts.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function sanitize_url( $url ) {
		$url = trim( esc_url_raw( (string) $url, array( 'https', 'http' ) ) );
		$url = (string) preg_replace( '#/v1/?$#', '', rtrim( $url, '/' ) );
		if ( '' === $url ) {
			return COINVOY_DEFAULT_API_URL;
		}
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( 0 === strpos( $url, 'http://' ) && ! Coinvoy_Admin::is_local_host( $host ) ) {
			$url = 'https://' . substr( $url, 7 );
		}
		return $url;
	}

	/**
	 * Hours the customer has to pay.
	 *
	 * @return int
	 */
	public static function payment_window_hours() {
		return min( 168, max( 1, (int) self::get( 'payment_window' ) ) );
	}
}
