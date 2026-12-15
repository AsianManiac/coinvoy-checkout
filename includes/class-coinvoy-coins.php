<?php
/**
 * The coin catalogue, as published by the gateway (GET /v1/assets).
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Coin lookups and formatting. A coin id is the gateway's asset id, e.g. "usdt_polygon".
 */
final class Coinvoy_Coins {

	/**
	 * All coins, keyed by id.
	 *
	 * @param bool $fresh Reload from the gateway.
	 * @return array<string,array>
	 */
	public static function all( $fresh = false ) {
		try {
			$assets = Coinvoy_Api::assets( $fresh );
		} catch ( Coinvoy_Api_Exception $e ) {
			return array();
		}
		$out = array();
		foreach ( $assets as $a ) {
			if ( empty( $a['id'] ) ) {
				continue;
			}
			$out[ (string) $a['id'] ] = array(
				'id'               => (string) $a['id'],
				'ticker'           => (string) $a['symbol'],
				'label'            => (string) $a['name'],
				'network'          => (string) $a['chain_name'],
				'chain'            => (string) $a['chain'],
				'chain_id'         => isset( $a['chain_id'] ) ? (int) $a['chain_id'] : 0,
				'family'           => isset( $a['family'] ) ? (string) $a['family'] : 'evm',
				'chain_network'    => isset( $a['network'] ) ? (string) $a['network'] : '',
				// "address" = paid to 0x wallets; "xpub" = Bitcoin, paid to the shop's own wallet addresses.
				'payout'           => isset( $a['payout'] ) ? (string) $a['payout'] : ( isset( $a['family'] ) && 'evm' !== $a['family'] ? 'xpub' : 'address' ),
				'requires_api_key' => ! empty( $a['requires_api_key'] ),
				'contract'         => isset( $a['contract'] ) ? (string) $a['contract'] : '',
				'decimals'         => isset( $a['decimals'] ) ? (int) $a['decimals'] : 18,
				'display_decimals' => isset( $a['display_decimals'] ) ? (int) $a['display_decimals'] : 6,
				'stable'           => ! empty( $a['stablecoin'] ),
				'minimum_usd'      => isset( $a['min_amount_usd'] ) ? (string) $a['min_amount_usd'] : '',
				'logo'             => isset( $a['logo'] ) ? (string) $a['logo'] : '',
			);
		}
		return $out;
	}

	/**
	 * One coin, or null.
	 *
	 * @param string $id Coin id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Clean a posted coin id.
	 *
	 * @param string $id Raw.
	 * @return string
	 */
	public static function id( $id ) {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $id ) );
	}

	/**
	 * "USDT (Polygon)".
	 *
	 * @param array|string $coin Coin or id.
	 * @return string
	 */
	public static function label( $coin ) {
		$coin = is_array( $coin ) ? $coin : self::get( $coin );
		if ( ! $coin ) {
			return '';
		}
		return $coin['ticker'] . ' (' . $coin['network'] . ')';
	}

	/**
	 * Network name.
	 *
	 * @param string $id Coin id.
	 * @return string
	 */
	public static function network_of( $id ) {
		$coin = self::get( $id );
		return $coin ? $coin['network'] : '';
	}

	/**
	 * Network name for tight spaces.
	 *
	 * @param string $id Coin id.
	 * @return string
	 */
	public static function network_short( $id ) {
		return self::network_of( $id );
	}

	/**
	 * Ticker ("USDT").
	 *
	 * @param string $id Coin id.
	 * @return string
	 */
	public static function unit( $id ) {
		$coin = self::get( $id );
		return $coin ? $coin['ticker'] : strtoupper( (string) strtok( $id, '_' ) );
	}

	/**
	 * Network key ("polygon").
	 *
	 * @param string $id Coin id.
	 * @return string
	 */
	public static function chain_of( $id ) {
		$coin = self::get( $id );
		return $coin ? $coin['chain'] : '';
	}

	/**
	 * EVM coin (pays out to a 0x address)?
	 *
	 * @param string $id Coin id.
	 * @return bool
	 */
	public static function is_evm( $id ) {
		$coin = self::get( $id );
		return ! $coin || 'evm' === $coin['family'];
	}

	/**
	 * "12.5 USDT". Never uses exponent notation; trims trailing zeros.
	 *
	 * @param string|float $amount    Amount.
	 * @param string       $id        Coin id.
	 * @param bool         $with_unit Append the ticker.
	 * @return string
	 */
	public static function format( $amount, $id, $with_unit = true ) {
		$coin   = self::get( $id );
		$places = $coin ? $coin['display_decimals'] + 2 : 8;
		$value  = Coinvoy_Api::decimal( $amount );
		if ( false !== strpos( $value, '.' ) ) {
			list( $whole, $fraction ) = explode( '.', $value, 2 );
			$fraction                 = rtrim( substr( $fraction, 0, $places ), '0' );
			$value                    = '' === $fraction ? $whole : $whole . '.' . $fraction;
		}
		return $with_unit ? $value . ' ' . self::unit( $id ) : $value;
	}

	/**
	 * Why a payout wallet would be refused, or ''.
	 *
	 * @param string $id     Coin id ('' = any EVM coin).
	 * @param string $wallet Wallet text: "0x…" or "0xA… 70, 0xB… 30".
	 * @return string
	 */
	public static function wallet_problem( $id, $wallet ) {
		$wallet = trim( (string) $wallet );
		if ( '' === $wallet ) {
			return '';
		}
		$payees = self::parse_payees( $wallet );
		if ( ! $payees ) {
			return __( 'enter a wallet address.', 'coinvoy-checkout' );
		}
		if ( count( $payees ) > 10 ) {
			return __( 'at most 10 wallets.', 'coinvoy-checkout' );
		}
		$seen  = array();
		$total = 0;
		foreach ( $payees as $p ) {
			if ( ! Coinvoy_Evm::is_address( $p['address'] ) || Coinvoy_Evm::same( $p['address'], Coinvoy_Evm::ZERO ) ) {
				/* translators: %s: address */
				return sprintf( __( '%s is not a valid 0x wallet address (check the capital letters).', 'coinvoy-checkout' ), $p['address'] );
			}
			if ( isset( $seen[ strtolower( $p['address'] ) ] ) ) {
				return __( 'the same wallet appears twice.', 'coinvoy-checkout' );
			}
			$seen[ strtolower( $p['address'] ) ] = true;
			if ( null === $p['share'] || $p['share'] <= 0 ) {
				return __( 'give each wallet a share, e.g. "0xAAA… 70, 0xBBB… 30".', 'coinvoy-checkout' );
			}
			$total += (int) round( $p['share'] * 100 );
		}
		return 10000 === $total ? '' : __( 'the shares must add up to 100%.', 'coinvoy-checkout' );
	}

	/**
	 * "0xA" | "0xA 70, 0xB 30" | "0xA:70\n0xB:30" -> [['address','share'], …].
	 *
	 * @param string $text Text.
	 * @return array
	 */
	public static function parse_payees( $text ) {
		$rows = preg_split( '/[\r\n,;]+/', trim( (string) $text ), -1, PREG_SPLIT_NO_EMPTY );
		$out  = array();
		foreach ( $rows as $row ) {
			$parts = preg_split( '/[\s:=]+/', trim( $row ), -1, PREG_SPLIT_NO_EMPTY );
			if ( ! $parts ) {
				continue;
			}
			$out[] = array(
				'address' => $parts[0],
				'share'   => isset( $parts[1] ) ? (float) rtrim( $parts[1], '%' ) : null,
			);
		}
		if ( 1 === count( $out ) && null === $out[0]['share'] ) {
			$out[0]['share'] = 100;
		}
		return $out;
	}
}
