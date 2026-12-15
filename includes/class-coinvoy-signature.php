<?php
/**
 * Webhook signature verification.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Checks "X-Coinvoy-Signature: t=<unix>,v1=<base64 Ed25519>" over "{t}.{raw body}" with the
 * public key named in X-Coinvoy-Key-Id, as published at GET /v1/keys. WordPress ships
 * sodium_compat, so this works on every host.
 */
final class Coinvoy_Signature {

	/** Seconds a signature stays valid (replay protection). */
	const TOLERANCE = 300;

	/**
	 * Verify a webhook.
	 *
	 * @param string $body   Raw request body.
	 * @param string $header X-Coinvoy-Signature.
	 * @param string $kid    X-Coinvoy-Key-Id.
	 * @return true|string True, or why it failed.
	 */
	public static function verify( $body, $header, $kid ) {
		if ( '' === (string) $header || '' === (string) $kid ) {
			return 'missing signature headers';
		}

		// Split on "," and then on the FIRST "=" only: base64 contains "=" and "+".
		// (Never parse_str: it turns "+" into a space.)
		$parts = array();
		foreach ( explode( ',', (string) $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 2 === count( $pair ) ) {
				$parts[ $pair[0] ] = $pair[1];
			}
		}
		$t   = isset( $parts['t'] ) ? $parts['t'] : '';
		$sig = isset( $parts['v1'] ) ? base64_decode( $parts['v1'], true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( ! ctype_digit( $t ) || false === $sig || 64 !== strlen( $sig ) ) {
			return 'malformed signature header';
		}
		if ( abs( time() - (int) $t ) > self::TOLERANCE ) {
			return 'signature too old or from the future';
		}

		try {
			$keys = Coinvoy_Api::keys();
			if ( ! isset( $keys[ $kid ] ) ) {
				$keys = Coinvoy_Api::keys( true ); // A new key was rotated in.
			}
		} catch ( Coinvoy_Api_Exception $e ) {
			return 'could not load the gateway keys: ' . $e->detail;
		}
		$public = isset( $keys[ $kid ] ) ? base64_decode( $keys[ $kid ], true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $public || 32 !== strlen( $public ) ) {
			return 'unknown signing key';
		}

		try {
			return sodium_crypto_sign_verify_detached( $sig, $t . '.' . $body, $public ) ? true : 'bad signature';
		} catch ( Exception $e ) {
			return 'bad signature';
		}
	}
}
