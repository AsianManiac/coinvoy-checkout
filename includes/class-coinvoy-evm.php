<?php
/**
 * Deposit address verification: recompute the address from its payout terms on this server.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * keccak256, abi.encode of the payment terms, CREATE2 and EIP-55 checksums, in plain PHP.
 *
 * The gateway's deposit address is CREATE2(router, keccak256(abi.encode(terms)), vaultCodeHash).
 * The router and vault have no owner, so that address can only ever pay out on these terms.
 * verify() checks every one of them before an address is shown to a customer.
 */
final class Coinvoy_Evm {

	const ZERO = '0x0000000000000000000000000000000000000000';

	/** Audited router (same address on every chain). Override with the COINVOY_ROUTER constant. */
	const ROUTER = '0x3D29C2e32827C9B62dde20B56320C75B5A626300';

	/** Code hash of the vault clones. Override with COINVOY_VAULT_INIT_CODE_HASH. */
	const VAULT_INIT_CODE_HASH = '0xf04fb1fc9be6d495c5966668c4c833a0773588b995c89d9083342ddd8e2e28f6';

	/**
	 * Check a payment object from the gateway against what this shop asked for.
	 *
	 * @param array $payment Payment object (API response or webhook data).
	 * @param array $payees  [['address' => '0x…', 'share' => 100], …] as sent.
	 * @return string '' when everything matches, otherwise the reason.
	 */
	public static function problem( array $payment, array $payees ) {
		// Bitcoin is paid to the shop's own wallet addresses: derive and compare instead.
		// Decided by what this shop sent, never by what the gateway claims.
		if ( isset( $payees[0]['xpub'] ) ) {
			return Coinvoy_Bitcoin::problem( $payment, $payees );
		}
		$terms = isset( $payment['terms'] ) && is_array( $payment['terms'] ) ? $payment['terms'] : null;
		$asset = isset( $payment['asset'] ) && is_array( $payment['asset'] ) ? $payment['asset'] : array();
		if ( ! $terms || ( isset( $asset['family'] ) && 'evm' !== $asset['family'] ) ) {
			return 'no EVM payout terms';
		}

		// 1. Exactly our wallets and shares.
		$expected = array();
		foreach ( $payees as $p ) {
			$key              = strtolower( $p['address'] );
			$expected[ $key ] = ( isset( $expected[ $key ] ) ? $expected[ $key ] : 0 ) + (int) round( (float) $p['share'] * 100 );
		}
		$got = array();
		foreach ( array_values( (array) $terms['payees'] ) as $i => $address ) {
			$got[ strtolower( (string) $address ) ] = isset( $terms['shares'][ $i ] ) ? (int) $terms['shares'][ $i ] : -1;
		}
		ksort( $expected );
		ksort( $got );
		if ( $expected !== $got ) {
			return 'the payout wallets or shares differ from your settings';
		}

		// 2. Fees within limits.
		$max_bps = (int) round( (float) apply_filters( 'coinvoy_max_fee_percent', 1.0 ) * 100 );
		if ( (int) $terms['fee_bps'] > $max_bps ) {
			return sprintf( 'platform fee %d bps is above your %d bps limit', (int) $terms['fee_bps'], $max_bps );
		}
		$amount_atomic = isset( $payment['amount_atomic'] ) ? (float) $payment['amount_atomic'] : 0.0;
		if ( (float) $terms['network_fee'] > $amount_atomic * (float) apply_filters( 'coinvoy_max_network_fee_percent', 5.0 ) / 100 ) {
			return 'network fee too large for this amount';
		}

		// 3. Pinned contracts.
		$router = defined( 'COINVOY_ROUTER' ) ? COINVOY_ROUTER : self::ROUTER;
		$hash   = defined( 'COINVOY_VAULT_INIT_CODE_HASH' ) ? COINVOY_VAULT_INIT_CODE_HASH : self::VAULT_INIT_CODE_HASH;
		if ( ! self::same( isset( $terms['router'] ) ? $terms['router'] : '', $router ) ) {
			return 'unexpected router contract';
		}
		if ( strtolower( isset( $terms['vault_init_code_hash'] ) ? $terms['vault_init_code_hash'] : '' ) !== strtolower( $hash ) ) {
			return 'unexpected vault code';
		}

		// 4. Fee taken in the coin being paid, on the right chain.
		$token = ! empty( $asset['contract'] ) ? $asset['contract'] : self::ZERO;
		if ( ! self::same( $terms['fee_token'], $token ) ) {
			return 'fee token is not the coin being paid';
		}
		if ( isset( $asset['chain_id'], $terms['chain_id'] ) && (int) $asset['chain_id'] !== (int) $terms['chain_id'] ) {
			return 'chain mismatch';
		}

		// 5. The address really is the one these terms produce.
		try {
			$address = self::create2( $router, self::salt( $terms ), $hash );
		} catch ( Exception $e ) {
			return 'malformed terms (' . $e->getMessage() . ')';
		}
		if ( ! self::same( $address, isset( $payment['address'] ) ? $payment['address'] : '' ) ) {
			return 'the deposit address does not match its terms';
		}
		return '';
	}

	/**
	 * keccak256(abi.encode(address[] payees, uint256[] shares, address feeRecipient, uint256 feeBps,
	 * address feeToken, uint256 networkFee, bytes32 ref)).
	 *
	 * @param array $terms Terms (snake_case keys).
	 * @return string 0x-prefixed hash.
	 */
	public static function salt( array $terms ) {
		$payees = array_values( (array) $terms['payees'] );
		$shares = array_values( (array) $terms['shares'] );
		if ( ! $payees || count( $payees ) !== count( $shares ) ) {
			throw new InvalidArgumentException( 'payees and shares do not match' );
		}
		$head        = 7 * 32;
		$payees_tail = self::word( count( $payees ) ) . implode( '', array_map( array( __CLASS__, 'address_word' ), $payees ) );
		$shares_tail = self::word( count( $shares ) ) . implode( '', array_map( array( __CLASS__, 'word' ), $shares ) );
		$encoded     = self::word( $head )
			. self::word( $head + strlen( $payees_tail ) / 2 )
			. self::address_word( $terms['fee_recipient'] )
			. self::word( $terms['fee_bps'] )
			. self::address_word( $terms['fee_token'] )
			. self::word( $terms['network_fee'] )
			. self::hex64( $terms['ref'] )
			. $payees_tail
			. $shares_tail;
		return '0x' . Coinvoy_Keccak::hash( hex2bin( $encoded ), 256 );
	}

	/**
	 * CREATE2 address.
	 *
	 * @param string $deployer  Factory.
	 * @param string $salt      Salt.
	 * @param string $init_hash Init code hash.
	 * @return string Checksummed address.
	 */
	public static function create2( $deployer, $salt, $init_hash ) {
		$data = 'ff' . self::hex40( $deployer ) . self::hex64( $salt ) . self::hex64( $init_hash );
		return self::checksum( '0x' . substr( Coinvoy_Keccak::hash( hex2bin( $data ), 256 ), 24 ) );
	}

	/**
	 * Valid EVM address (EIP-55 checksum enforced when the case is mixed).
	 *
	 * @param string $address Address.
	 * @return bool
	 */
	public static function is_address( $address ) {
		if ( ! is_string( $address ) || ! preg_match( '/^0x[0-9a-fA-F]{40}$/', $address ) ) {
			return false;
		}
		$body = substr( $address, 2 );
		if ( strtolower( $body ) === $body || strtoupper( $body ) === $body ) {
			return true;
		}
		return self::checksum( $address ) === $address;
	}

	/**
	 * EIP-55 checksum.
	 *
	 * @param string $address Address.
	 * @return string
	 */
	public static function checksum( $address ) {
		$lower = self::hex40( $address );
		$hash  = Coinvoy_Keccak::hash( $lower, 256 );
		$out   = '0x';
		for ( $i = 0; $i < 40; $i++ ) {
			$out .= hexdec( $hash[ $i ] ) >= 8 ? strtoupper( $lower[ $i ] ) : $lower[ $i ];
		}
		return $out;
	}

	/**
	 * Same address, ignoring case.
	 *
	 * @param string $a A.
	 * @param string $b B.
	 * @return bool
	 */
	public static function same( $a, $b ) {
		return is_string( $a ) && is_string( $b ) && '' !== $a && strtolower( $a ) === strtolower( $b );
	}

	/**
	 * Decimal integer string to a 32-byte word, without GMP/BCMath.
	 *
	 * @param string|int $dec Number.
	 * @return string 64 hex chars.
	 */
	public static function word( $dec ) {
		$dec = ltrim( (string) $dec, '0' );
		if ( '' === $dec ) {
			return str_repeat( '0', 64 );
		}
		if ( ! ctype_digit( $dec ) ) {
			throw new InvalidArgumentException( 'not a whole number' );
		}
		$hex = '';
		while ( '' !== $dec && '0' !== $dec ) {
			$quotient = '';
			$rem      = 0;
			foreach ( str_split( $dec ) as $digit ) {
				$rem       = $rem * 10 + (int) $digit;
				$quotient .= (string) intdiv( $rem, 16 );
				$rem       = $rem % 16;
			}
			$hex = dechex( $rem ) . $hex;
			$dec = ltrim( $quotient, '0' );
		}
		if ( strlen( $hex ) > 64 ) {
			throw new InvalidArgumentException( 'number too large' );
		}
		return str_pad( $hex, 64, '0', STR_PAD_LEFT );
	}

	/**
	 * Address as a 32-byte word.
	 *
	 * @param string $address Address.
	 * @return string
	 */
	public static function address_word( $address ) {
		return str_pad( self::hex40( $address ), 64, '0', STR_PAD_LEFT );
	}

	/**
	 * 40 lower-case hex chars of an address.
	 *
	 * @param string $address Address.
	 * @return string
	 */
	private static function hex40( $address ) {
		$hex = strtolower( (string) preg_replace( '/^0x/i', '', (string) $address ) );
		if ( ! preg_match( '/^[0-9a-f]{40}$/', $hex ) ) {
			throw new InvalidArgumentException( 'invalid address' );
		}
		return $hex;
	}

	/**
	 * 64 lower-case hex chars.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function hex64( $value ) {
		$hex = strtolower( (string) preg_replace( '/^0x/i', '', (string) $value ) );
		if ( ! preg_match( '/^[0-9a-f]{64}$/', $hex ) ) {
			throw new InvalidArgumentException( 'expected 32 bytes' );
		}
		return $hex;
	}
}
