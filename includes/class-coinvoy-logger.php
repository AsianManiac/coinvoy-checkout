<?php
/**
 * Logging through WooCommerce → Status → Logs (source "coinvoy-checkout").
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Thin wrapper around wc_get_logger() that never writes secrets.
 */
final class Coinvoy_Logger {

	const SOURCE = 'coinvoy-checkout';

	/**
	 * Something went wrong: always logged.
	 *
	 * @param string $message Message.
	 * @param array  $context Extra data.
	 */
	public static function error( $message, array $context = array() ) {
		self::log( 'error', $message, $context );
	}

	/**
	 * Worth knowing even without debug logging: always logged.
	 *
	 * @param string $message Message.
	 * @param array  $context Extra data.
	 */
	public static function warning( $message, array $context = array() ) {
		self::log( 'warning', $message, $context );
	}

	/**
	 * Normal events (a webhook handled, a status check): only with "Debug log" switched on.
	 *
	 * @param string $message Message.
	 * @param array  $context Extra data.
	 */
	public static function info( $message, array $context = array() ) {
		if ( Coinvoy_Settings::get( 'debug_log' ) !== 'yes' ) {
			return;
		}
		self::log( 'info', $message, $context );
	}

	/**
	 * Routine detail: only with "Debug log" switched on.
	 *
	 * @param string $message Message.
	 * @param array  $context Extra data.
	 */
	public static function debug( $message, array $context = array() ) {
		if ( Coinvoy_Settings::get( 'debug_log' ) !== 'yes' ) {
			return;
		}
		self::log( 'debug', $message, $context );
	}

	/**
	 * Write one entry.
	 *
	 * @param string $level   Log level.
	 * @param string $message Message.
	 * @param array  $context Extra data.
	 */
	private static function log( $level, $message, array $context ) {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		$context = self::redact( $context );
		wc_get_logger()->log( $level, self::redact_string( (string) $message ), array_merge( array( 'source' => self::SOURCE ), $context ) );
	}

	/**
	 * Remove callback tokens and query strings that carry them.
	 *
	 * @param mixed $value Value to clean.
	 * @return mixed
	 */
	public static function redact( $value ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				if ( in_array( (string) $key, array( 'token', 'callback', 'callback_url', 'signature_base' ), true ) ) {
					$value[ $key ] = '[redacted]';
					continue;
				}
				$value[ $key ] = self::redact( $item );
			}
			return $value;
		}
		return is_string( $value ) ? self::redact_string( $value ) : $value;
	}

	/**
	 * Hide token=... in any URL inside a string.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function redact_string( $text ) {
		return (string) preg_replace( '/([?&](?:token|callback)=)[^&\s"]+/i', '$1[redacted]', $text );
	}
}
