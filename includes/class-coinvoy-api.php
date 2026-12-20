<?php
/**
 * Client for the gateway API (docs/API.md).
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * The gateway said no, or could not be reached. getMessage() is safe to show a customer.
 */
class Coinvoy_Api_Exception extends Exception {

	/**
	 * API error code (invalid_request, rate_limited, …).
	 *
	 * @var string
	 */
	public $error_code = 'error';

	/**
	 * Field errors from a 422.
	 *
	 * @var array
	 */
	public $fields = array();

	/**
	 * Technical detail for logs.
	 *
	 * @var string
	 */
	public $detail = '';

	/**
	 * How to fix it (from the gateway).
	 *
	 * @var string
	 */
	public $hint = '';

	/**
	 * Docs page that explains the code.
	 *
	 * @var string
	 */
	public $doc_url = '';

	/**
	 * Field the error is about (amount, payees.0.address…).
	 *
	 * @var string
	 */
	public $param = '';

	/**
	 * Codes that mean the store is set up wrong (wallet, key, account), not the customer.
	 *
	 * @var string[]
	 */
	const SETUP_CODES = array( 'api_key_required', 'invalid_api_key', 'merchant_suspended', 'access_blocked', 'billing_overdue', 'domain_not_allowed', 'callback_url_invalid', 'no_coins_available', 'too_many_wallets' );

	/**
	 * Constructor.
	 *
	 * @param string $message    Customer-safe message.
	 * @param string $error_code Code.
	 * @param int    $status     HTTP status.
	 * @param array  $fields     Field errors.
	 * @param string $detail     Log detail.
	 * @param array  $extra      hint, doc_url, param.
	 */
	public function __construct( $message, $error_code = 'error', $status = 0, array $fields = array(), $detail = '', array $extra = array() ) {
		parent::__construct( $message, (int) $status );
		$this->error_code = $error_code;
		$this->fields     = $fields;
		$this->detail     = $detail;
		$this->hint       = isset( $extra['hint'] ) ? (string) $extra['hint'] : '';
		$this->doc_url    = isset( $extra['doc_url'] ) ? (string) $extra['doc_url'] : '';
		$this->param      = isset( $extra['param'] ) ? (string) $extra['param'] : '';
	}

	/**
	 * Is it the store's setup (wallet, xpub, API key, account) rather than the customer's order?
	 *
	 * @param string $code Error code.
	 * @return bool
	 */
	public static function is_setup_code( $code ) {
		return in_array( $code, self::SETUP_CODES, true ) || 0 === strpos( $code, 'wallet_' ) || 0 === strpos( $code, 'xpub_' );
	}
}

/**
 * Thin wrapper over wp_remote_request.
 */
final class Coinvoy_Api {

	/**
	 * Base URL without /v1.
	 *
	 * @return string
	 */
	public static function base() {
		$url = rtrim( trim( Coinvoy_Settings::get( 'api_url' ) ), '/' );
		return '' !== $url ? $url : rtrim( COINVOY_DEFAULT_API_URL, '/' ); // Never empty: falls back to the built-in address.
	}

	/**
	 * Host, for messages.
	 *
	 * @return string
	 */
	public static function domain() {
		return (string) wp_parse_url( self::base(), PHP_URL_HOST );
	}

	/**
	 * Coins the gateway accepts (cached 10 minutes).
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array[]
	 */
	public static function assets( $fresh = false ) {
		return self::cached( 'assets', 10 * MINUTE_IN_SECONDS, $fresh, static function () {
			$res = self::request( 'GET', 'assets' );
			return isset( $res['data'] ) && is_array( $res['data'] ) ? $res['data'] : array();
		} );
	}

	/**
	 * Fiat price of one whole coin per asset id. Used for checkout estimates only, so it gives up
	 * fast and stays quiet for a minute after a failure.
	 *
	 * @param string $currency ISO code.
	 * @return array<string,string>
	 */
	public static function rates( $currency ) {
		$currency = strtoupper( $currency );
		$failed   = 'coinvoy_rates_failed_' . md5( self::base() . $currency );
		if ( get_transient( $failed ) ) {
			return array();
		}
		try {
			return self::cached( 'rates_' . $currency, MINUTE_IN_SECONDS, false, static function () use ( $currency ) {
				$res = self::request( 'GET', 'rates?currency=' . rawurlencode( $currency ), null, array(), 6 );
				return isset( $res['rates'] ) && is_array( $res['rates'] ) ? $res['rates'] : array();
			} );
		} catch ( Coinvoy_Api_Exception $e ) {
			set_transient( $failed, 1, MINUTE_IN_SECONDS );
			return array();
		}
	}

	/**
	 * Webhook signing keys, kid => base64 public key (cached 1 hour).
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array<string,string>
	 */
	public static function keys( $fresh = false ) {
		return self::cached( 'keys', HOUR_IN_SECONDS, $fresh, static function () {
			$res  = self::request( 'GET', 'keys' );
			$keys = array();
			foreach ( isset( $res['data'] ) ? (array) $res['data'] : array() as $k ) {
				if ( isset( $k['kid'], $k['public_key'] ) ) {
					$keys[ (string) $k['kid'] ] = (string) $k['public_key'];
				}
			}
			return $keys;
		} );
	}

	/**
	 * Gateway health.
	 *
	 * @return array
	 */
	public static function health() {
		return self::request( 'GET', 'health', null, array(), 8 );
	}

	/**
	 * Create a payment.
	 *
	 * @param array  $input       Request body.
	 * @param string $idempotency Idempotency key.
	 * @return array Payment object.
	 */
	public static function create_payment( array $input, $idempotency ) {
		$payment = self::request( 'POST', 'payments', $input, array( 'Idempotency-Key' => $idempotency ) );
		delete_option( 'coinvoy_setup_error' ); // it works again
		return $payment;
	}

	/**
	 * Read a payment.
	 *
	 * @param string $id pay_… id.
	 * @return array
	 */
	public static function payment( $id ) {
		return self::request( 'GET', 'payments/' . rawurlencode( $id ) );
	}

	/**
	 * Ask the gateway to read the chain now (rate limited to once per 20 s per payment).
	 *
	 * @param string $id pay_… id.
	 * @return array Payment object plus "checked".
	 */
	public static function check( $id ) {
		return self::request( 'POST', 'payments/' . rawurlencode( $id ) . '/check', array() );
	}

	/**
	 * QR image URL served by the gateway.
	 *
	 * @param string $data Text.
	 * @param int    $size Pixels.
	 * @return string
	 */
	public static function qr_url( $data, $size = 280 ) {
		return self::base() . '/v1/qr?' . http_build_query( array( 'data' => $data, 'size' => (int) $size ) );
	}

	/**
	 * Decimal string for any number (no exponent).
	 *
	 * @param mixed $value Number.
	 * @return string
	 */
	public static function decimal( $value ) {
		if ( is_string( $value ) && preg_match( '/^\d+(\.\d+)?$/', $value ) ) {
			$out = $value;
		} else {
			// A float holds 15 significant digits; print no more (49.9, not 49.89999999999999857891).
			$float  = max( 0.0, (float) $value );
			$digits = $float >= 1 ? (int) floor( log10( $float ) ) + 1 : 1;
			$out    = number_format( $float, max( 0, 15 - $digits ), '.', '' );
		}
		return false !== strpos( $out, '.' ) ? rtrim( rtrim( $out, '0' ), '.' ) : $out;
	}

	/**
	 * Exact sum of two non-negative decimal amounts (no float rounding): "30" + "19.9" = "49.9".
	 *
	 * @param string|float $a Amount.
	 * @param string|float $b Amount.
	 * @return string
	 */
	public static function add( $a, $b ) {
		$parts = array();
		$scale = 0;
		foreach ( array( self::decimal( $a ), self::decimal( $b ) ) as $value ) {
			$split   = explode( '.', $value, 2 );
			$parts[] = array( $split[0], isset( $split[1] ) ? $split[1] : '' );
			$scale   = max( $scale, strlen( end( $parts )[1] ) );
		}
		$x = $parts[0][0] . str_pad( $parts[0][1], $scale, '0' );
		$y = $parts[1][0] . str_pad( $parts[1][1], $scale, '0' );
		$len = max( strlen( $x ), strlen( $y ) );
		$x   = str_pad( $x, $len, '0', STR_PAD_LEFT );
		$y   = str_pad( $y, $len, '0', STR_PAD_LEFT );

		$sum   = '';
		$carry = 0;
		for ( $i = $len - 1; $i >= 0; $i-- ) {
			$digit = (int) $x[ $i ] + (int) $y[ $i ] + $carry;
			$sum   = ( $digit % 10 ) . $sum;
			$carry = intdiv( $digit, 10 );
		}
		$sum = ( $carry ? (string) $carry : '' ) . $sum;
		$int = ltrim( substr( $sum, 0, strlen( $sum ) - $scale ), '0' );
		$out = ( '' === $int ? '0' : $int ) . ( $scale ? '.' . substr( $sum, -$scale ) : '' );
		return self::decimal( $out );
	}

	/**
	 * Perform a request.
	 *
	 * @param string     $method  GET|POST.
	 * @param string     $path    Path under /v1/.
	 * @param array|null $body    JSON body.
	 * @param array      $headers Extra headers.
	 * @param int        $timeout Seconds.
	 * @return array
	 * @throws Coinvoy_Api_Exception On any failure.
	 */
	public static function request( $method, $path, $body = null, array $headers = array(), $timeout = 15 ) {
		$headers = array_merge(
			array(
				'Accept'     => 'application/json',
				'User-Agent' => 'coinvoy-woocommerce/' . COINVOY_VERSION . '; ' . home_url(),
			),
			$headers
		);
		$key = Coinvoy_Settings::get( 'api_key' );
		if ( '' !== $key ) {
			$headers['Authorization'] = 'Bearer ' . $key;
		}
		$args = array(
			'method'      => $method,
			'timeout'     => $timeout,
			'redirection' => 0,
			'headers'     => $headers,
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$url      = self::base() . '/v1/' . ltrim( $path, '/' );
		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			Coinvoy_Logger::error( 'API ' . $method . ' ' . $path . ' failed: ' . $response->get_error_message() );
			throw new Coinvoy_Api_Exception(
				__( 'Crypto payments are temporarily unavailable. Please try again in a minute or choose another payment method.', 'coinvoy-checkout' ),
				'connection_failed',
				0,
				array(),
				$response->get_error_message()
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$json   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $status >= 200 && $status < 300 && is_array( $json ) ) {
			return $json;
		}

		$error   = is_array( $json ) && isset( $json['error'] ) && is_array( $json['error'] ) ? $json['error'] : array();
		$code    = isset( $error['code'] ) ? (string) $error['code'] : 'http_' . $status;
		$fields  = isset( $error['fields'] ) && is_array( $error['fields'] ) ? $error['fields'] : array();
		$detail  = isset( $error['message'] ) ? (string) $error['message'] : 'HTTP ' . $status;
		$message = __( 'Crypto payments are temporarily unavailable. Please try again in a minute or choose another payment method.', 'coinvoy-checkout' );
		$extra   = array(
			'hint'    => isset( $error['hint'] ) ? (string) $error['hint'] : '',
			'doc_url' => isset( $error['doc_url'] ) ? (string) $error['doc_url'] : '',
			'param'   => isset( $error['param'] ) ? (string) $error['param'] : '',
		);
		$setup   = Coinvoy_Api_Exception::is_setup_code( $code );
		if ( $setup ) {
			// The shop owner has to fix this (wallet, key, account): customers get the neutral message,
			// wp-admin shows the details until a payment goes through again.
			update_option(
				'coinvoy_setup_error',
				array(
					'code'    => $code,
					'message' => $detail,
					'hint'    => $extra['hint'],
					'doc_url' => $extra['doc_url'],
					'param'   => $extra['param'],
					'time'    => time(),
				),
				false
			);
		} elseif ( 422 === $status && $fields ) {
			$first   = reset( $fields );
			$message = is_array( $first ) ? (string) reset( $first ) : (string) $first;
		} elseif ( 429 === $status ) {
			$message = __( 'Too many attempts. Please wait a moment and try again.', 'coinvoy-checkout' );
		}

		Coinvoy_Logger::error( 'API ' . $method . ' ' . $path . ': ' . $status . ' ' . $code . ' ' . $detail . ( $extra['hint'] ? ' Fix: ' . $extra['hint'] : '' ) . ( $extra['doc_url'] ? ' See ' . $extra['doc_url'] : '' ) );
		throw new Coinvoy_Api_Exception( $message, $code, $status, $fields, $detail, $extra );
	}

	/**
	 * Transient-backed cache, keyed by gateway URL and key.
	 *
	 * @param string   $name    Name.
	 * @param int      $ttl     Seconds.
	 * @param bool     $fresh   Skip.
	 * @param callable $load    Loader.
	 * @return mixed
	 */
	private static function cached( $name, $ttl, $fresh, $load ) {
		$key = 'coinvoy_' . $name . '_' . substr( md5( self::base() . '|' . Coinvoy_Settings::get( 'api_key' ) ), 0, 10 );
		if ( ! $fresh ) {
			$hit = get_transient( $key );
			if ( false !== $hit ) {
				return $hit;
			}
		}
		$value = $load();
		set_transient( $key, $value, $ttl );
		return $value;
	}

	/**
	 * Drop every cached list (Status → Refresh).
	 */
	public static function flush() {
		foreach ( array( 'assets', 'keys' ) as $name ) {
			delete_transient( 'coinvoy_' . $name . '_' . substr( md5( self::base() . '|' . Coinvoy_Settings::get( 'api_key' ) ), 0, 10 ) );
		}
	}
}
