<?php
/**
 * Bitcoin: read the shop's extended public key and derive its receive addresses, so every
 * Bitcoin deposit address the gateway hands out can be checked on this server.
 *
 * Public keys only: nothing here can spend. Needs the GMP extension (most hosts have it).
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Extended public keys (xpub / ypub / zpub, tpub / upub / vpub, or a single-key output
 * descriptor), BIP32 public derivation, and the four address types:
 * p2wpkh (bc1q…), p2tr (bc1p…), p2sh-p2wpkh (3…), p2pkh (1…).
 */
final class Coinvoy_Bitcoin {

	const TYPES = array(
		'p2wpkh'      => 'Native SegWit (bc1q…)',
		'p2tr'        => 'Taproot (bc1p…)',
		'p2sh-p2wpkh' => 'Nested SegWit (3…)',
		'p2pkh'       => 'Legacy (1…)',
	);

	/** Version bytes => [main|test, implied address type]. */
	const VERSIONS = array(
		'0488b21e' => array( 'main', null ),
		'049d7cb2' => array( 'main', 'p2sh-p2wpkh' ),
		'04b24746' => array( 'main', 'p2wpkh' ),
		'043587cf' => array( 'test', null ),
		'044a5262' => array( 'test', 'p2sh-p2wpkh' ),
		'045f1c76' => array( 'test', 'p2wpkh' ),
	);

	const B58 = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
	const B32 = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';

	/**
	 * Curve constants.
	 *
	 * @var array|null
	 */
	private static $c = null;

	/**
	 * Can this server do Bitcoin? (GMP extension.)
	 *
	 * @return bool
	 */
	public static function supported() {
		return extension_loaded( 'gmp' );
	}

	/**
	 * Read a key.
	 *
	 * @param string      $input Key or descriptor.
	 * @param string|null $type  Address type for plain xpub/tpub keys.
	 * @return array{key: string, net: string, type: string, chain_code: string, public_key: string}
	 * @throws InvalidArgumentException With a message fit to show the shop owner.
	 */
	public static function parse( $input, $type = null ) {
		if ( ! self::supported() ) {
			throw new InvalidArgumentException( __( 'Bitcoin needs the PHP GMP extension, which this server does not have. Ask your host to enable it.', 'coinvoy-checkout' ) );
		}
		$input = trim( (string) preg_replace( '/\s+/', '', (string) $input ) );
		if ( '' === $input ) {
			throw new InvalidArgumentException( __( 'Paste your wallet’s extended public key (xpub, ypub or zpub).', 'coinvoy-checkout' ) );
		}
		if ( preg_match( '/\b[xyztuv]prv[1-9A-HJ-NP-Za-km-z]{20,}/', $input ) ) {
			throw new InvalidArgumentException( __( 'This is a PRIVATE key (…prv). Never share it with anyone. Paste the public key (xpub, ypub or zpub) instead.', 'coinvoy-checkout' ) );
		}

		$from_descriptor = null;
		if ( false !== strpos( $input, '(' ) ) {
			if ( ! preg_match( '/^(?<wrap>pkh|wpkh|sh\(wpkh|tr)\((?:\[[0-9a-fA-F]{8}(?:\/\d+[\'hH]?)*\])?(?<key>[1-9A-HJ-NP-Za-km-z]{100,120})(?<path>(?:\/[0-9<>;*\'hH]+)*)\)\)?(?:#[a-z0-9]{8})?$/', $input, $m ) ) {
				throw new InvalidArgumentException( __( 'This descriptor is not supported. Use a single-signature wpkh(…), tr(…), sh(wpkh(…)) or pkh(…) descriptor, or paste just the xpub.', 'coinvoy-checkout' ) );
			}
			if ( ! in_array( $m['path'], array( '', '/0/*', '/<0;1>/*' ), true ) ) {
				throw new InvalidArgumentException( __( 'Use the account key: the descriptor should end in /0/* or /<0;1>/*.', 'coinvoy-checkout' ) );
			}
			$wraps           = array(
				'pkh'     => 'p2pkh',
				'wpkh'    => 'p2wpkh',
				'sh(wpkh' => 'p2sh-p2wpkh',
				'tr'      => 'p2tr',
			);
			$from_descriptor = $wraps[ $m['wrap'] ];
			$input           = $m['key'];
		}

		try {
			$raw = self::base58check_decode( $input );
		} catch ( InvalidArgumentException $e ) {
			throw new InvalidArgumentException( __( 'This is not a valid extended public key.', 'coinvoy-checkout' ) . ' ' . $e->getMessage() );
		}
		if ( 78 !== strlen( $raw ) ) {
			throw new InvalidArgumentException( __( 'This is not an extended public key (wrong length). Look for “xpub”, “ypub” or “zpub” in your wallet’s account details.', 'coinvoy-checkout' ) );
		}
		$version = bin2hex( substr( $raw, 0, 4 ) );
		if ( ! isset( self::VERSIONS[ $version ] ) ) {
			throw new InvalidArgumentException( __( 'Unsupported key type. Use a single-signature xpub, ypub or zpub.', 'coinvoy-checkout' ) );
		}
		list( $net, $implied ) = self::VERSIONS[ $version ];

		$resolved = $from_descriptor ? $from_descriptor : ( $implied ? $implied : ( $type ? $type : 'p2wpkh' ) );
		if ( ! isset( self::TYPES[ $resolved ] ) ) {
			throw new InvalidArgumentException( __( 'Unknown address type.', 'coinvoy-checkout' ) );
		}

		$public_key = substr( $raw, 45, 33 );
		try {
			self::decompress( $public_key );
		} catch ( InvalidArgumentException $e ) {
			throw new InvalidArgumentException( __( 'This key is damaged: its public key is not valid.', 'coinvoy-checkout' ) );
		}

		return array(
			'key'        => $input,
			'net'        => $net,
			'type'       => $resolved,
			'chain_code' => substr( $raw, 13, 32 ),
			'public_key' => $public_key,
		);
	}

	/**
	 * Receive address number $index (path …/0/$index).
	 *
	 * @param array  $key     From parse().
	 * @param int    $index   Index.
	 * @param string $network mainnet|testnet|signet|regtest.
	 * @return string
	 * @throws InvalidArgumentException When the key is for another network.
	 */
	public static function address( array $key, $index, $network = 'mainnet' ) {
		if ( ( 'mainnet' === $network ) !== ( 'main' === $key['net'] ) ) {
			throw new InvalidArgumentException(
				'main' === $key['net']
					? __( 'This is a mainnet key but the gateway runs a Bitcoin test network.', 'coinvoy-checkout' )
					: __( 'This is a test-network key (tpub/vpub) but the gateway runs Bitcoin mainnet.', 'coinvoy-checkout' )
			);
		}
		$receive   = self::ckd( $key['chain_code'], $key['public_key'], 0 );
		$child     = self::ckd( $receive[0], $receive[1], (int) $index );
		$p2pkh     = 'mainnet' === $network ? "\x00" : "\x6f";
		$p2sh      = 'mainnet' === $network ? "\x05" : "\xc4";
		$hrp       = 'mainnet' === $network ? 'bc' : ( 'regtest' === $network ? 'bcrt' : 'tb' );
		$publickey = $child[1];

		switch ( $key['type'] ) {
			case 'p2pkh':
				return self::base58check_encode( $p2pkh . self::hash160( $publickey ) );
			case 'p2sh-p2wpkh':
				return self::base58check_encode( $p2sh . self::hash160( "\x00\x14" . self::hash160( $publickey ) ) );
			case 'p2tr':
				return self::segwit_address( $hrp, 1, self::taproot_output_key( $publickey ) );
			default:
				return self::segwit_address( $hrp, 0, self::hash160( $publickey ) );
		}
	}

	/**
	 * Check a Bitcoin payment from the gateway: the deposit address must be one of the shop's
	 * own receive addresses (derived here from the shop's key), and the fee within limits.
	 *
	 * @param array $payment Payment object.
	 * @param array $payout  [['xpub' => …, 'address_type' => …]] as sent.
	 * @return string '' when it matches, otherwise the reason.
	 */
	public static function problem( array $payment, array $payout ) {
		$terms = isset( $payment['terms'] ) && is_array( $payment['terms'] ) ? $payment['terms'] : array();
		$mine  = isset( $payout[0]['xpub'] ) ? $payout[0] : null;
		if ( ! $mine || 'xpub' !== ( isset( $terms['scheme'] ) ? $terms['scheme'] : '' ) ) {
			return 'no Bitcoin payout terms';
		}
		if ( ! isset( $terms['index'] ) || ! is_numeric( $terms['index'] ) || (int) $terms['index'] < 0 ) {
			return 'malformed terms (address index)';
		}
		$max_bps = (int) round( (float) apply_filters( 'coinvoy_max_fee_percent', 1.0 ) * 100 );
		if ( (int) ( isset( $terms['fee_bps'] ) ? $terms['fee_bps'] : 0 ) > $max_bps ) {
			return sprintf( 'platform fee %d bps is above your %d bps limit', (int) $terms['fee_bps'], $max_bps );
		}
		try {
			$key      = self::parse( $mine['xpub'], isset( $mine['address_type'] ) ? $mine['address_type'] : null );
			$network  = isset( $terms['network'] ) ? (string) $terms['network'] : 'mainnet';
			$expected = self::address( $key, (int) $terms['index'], $network );
		} catch ( InvalidArgumentException $e ) {
			return 'could not derive the address (' . $e->getMessage() . ')';
		}
		if ( isset( $terms['address_type'] ) && $terms['address_type'] !== $key['type'] ) {
			return 'the address type differs from your settings';
		}
		$address = isset( $payment['address'] ) ? (string) $payment['address'] : '';
		if ( '' === $address || strtolower( $expected ) !== strtolower( $address ) ) {
			return 'the deposit address is not one of your wallet’s addresses';
		}
		return '';
	}

	/**
	 * "zpub6rFR…kvF2" for display.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function masked( $key ) {
		$key = (string) $key;
		return strlen( $key ) > 20 ? substr( $key, 0, 8 ) . '…' . substr( $key, -6 ) : $key;
	}

	/**
	 * BIP32 public child derivation.
	 *
	 * @param string $chain_code Chain code.
	 * @param string $public_key Compressed public key.
	 * @param int    $index      Non-hardened index.
	 * @return array [chain code, compressed public key]
	 * @throws InvalidArgumentException On an invalid child.
	 */
	private static function ckd( $chain_code, $public_key, $index ) {
		if ( $index < 0 || $index >= 0x80000000 ) {
			throw new InvalidArgumentException( 'Index out of range.' );
		}
		$i  = hash_hmac( 'sha512', $public_key . pack( 'N', $index ), $chain_code, true );
		$il = self::int( substr( $i, 0, 32 ) );
		if ( gmp_cmp( $il, self::c()['n'] ) >= 0 ) {
			throw new InvalidArgumentException( 'Invalid child key.' );
		}
		$point = self::add( self::mul( $il ), self::decompress( $public_key ) );
		if ( null === $point ) {
			throw new InvalidArgumentException( 'Invalid child key.' );
		}
		return array( substr( $i, 32 ), self::compress( $point ) );
	}

	/**
	 * BIP86 key-path-only Taproot output key.
	 *
	 * @param string $public_key Compressed key.
	 * @return string 32 bytes.
	 */
	private static function taproot_output_key( $public_key ) {
		$internal = self::lift_x( self::int( substr( $public_key, 1 ) ) );
		$x        = self::bytes( $internal[0] );
		$tag      = hash( 'sha256', 'TapTweak', true );
		$tweak    = self::int( hash( 'sha256', $tag . $tag . $x, true ) );
		$q        = self::add( $internal, self::mul( $tweak ) );
		return self::bytes( $q[0] );
	}

	// ---- secp256k1 (public operations only) ------------------------------------------------

	/**
	 * Curve constants.
	 *
	 * @return array
	 */
	private static function c() {
		if ( null === self::$c ) {
			self::$c = array(
				'p' => gmp_init( 'FFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFEFFFFFC2F', 16 ),
				'n' => gmp_init( 'FFFFFFFFFFFFFFFFFFFFFFFFFFFFFFFEBAAEDCE6AF48A03BBFD25E8CD0364141', 16 ),
				'g' => array(
					gmp_init( '79BE667EF9DCBBAC55A06295CE870B07029BFCDB2DCE28D959F2815B16F81798', 16 ),
					gmp_init( '483ADA7726A3C4655DA4FBFC0E1108A8FD17B448A68554199C47D08FFB10D4B8', 16 ),
				),
			);
		}
		return self::$c;
	}

	/**
	 * Scalar times the generator.
	 *
	 * @param GMP $k Scalar.
	 * @return array|null
	 */
	private static function mul( $k ) {
		$k      = gmp_mod( $k, self::c()['n'] );
		$result = null;
		$addend = self::c()['g'];
		$bits   = gmp_strval( $k, 2 );
		for ( $i = strlen( $bits ) - 1; $i >= 0; $i-- ) {
			if ( '1' === $bits[ $i ] ) {
				$result = self::add( $result, $addend );
			}
			$addend = self::double( $addend );
		}
		return $result;
	}

	/**
	 * Point addition.
	 *
	 * @param array|null $a A.
	 * @param array|null $b B.
	 * @return array|null
	 */
	private static function add( $a, $b ) {
		if ( null === $a ) {
			return $b;
		}
		if ( null === $b ) {
			return $a;
		}
		$p = self::c()['p'];
		if ( 0 === gmp_cmp( $a[0], $b[0] ) ) {
			return 0 === gmp_cmp( gmp_mod( gmp_add( $a[1], $b[1] ), $p ), 0 ) ? null : self::double( $a );
		}
		$l = gmp_mod( gmp_mul( gmp_sub( $b[1], $a[1] ), gmp_invert( gmp_mod( gmp_sub( $b[0], $a[0] ), $p ), $p ) ), $p );
		$x = gmp_mod( gmp_sub( gmp_sub( gmp_mul( $l, $l ), $a[0] ), $b[0] ), $p );
		$y = gmp_mod( gmp_sub( gmp_mul( $l, gmp_sub( $a[0], $x ) ), $a[1] ), $p );
		return array( $x, $y );
	}

	/**
	 * Point doubling.
	 *
	 * @param array|null $a Point.
	 * @return array|null
	 */
	private static function double( $a ) {
		if ( null === $a || 0 === gmp_cmp( $a[1], 0 ) ) {
			return null;
		}
		$p = self::c()['p'];
		$l = gmp_mod( gmp_mul( gmp_mul( 3, gmp_mul( $a[0], $a[0] ) ), gmp_invert( gmp_mod( gmp_mul( 2, $a[1] ), $p ), $p ) ), $p );
		$x = gmp_mod( gmp_sub( gmp_mul( $l, $l ), gmp_mul( 2, $a[0] ) ), $p );
		$y = gmp_mod( gmp_sub( gmp_mul( $l, gmp_sub( $a[0], $x ) ), $a[1] ), $p );
		return array( $x, $y );
	}

	/**
	 * Compressed key to a point (checked to be on the curve).
	 *
	 * @param string $key 33 bytes.
	 * @return array
	 * @throws InvalidArgumentException When it is not a valid key.
	 */
	private static function decompress( $key ) {
		if ( 33 !== strlen( $key ) || ! in_array( $key[0], array( "\x02", "\x03" ), true ) ) {
			throw new InvalidArgumentException( 'Not a compressed public key.' );
		}
		$x = self::int( substr( $key, 1 ) );
		$y = self::lift_y( $x );
		if ( ( 1 === gmp_intval( gmp_mod( $y, 2 ) ) ) !== ( "\x03" === $key[0] ) ) {
			$y = gmp_sub( self::c()['p'], $y );
		}
		return array( $x, $y );
	}

	/**
	 * Point with this x and an even y.
	 *
	 * @param GMP $x X.
	 * @return array
	 */
	private static function lift_x( $x ) {
		$y = self::lift_y( $x );
		if ( 1 === gmp_intval( gmp_mod( $y, 2 ) ) ) {
			$y = gmp_sub( self::c()['p'], $y );
		}
		return array( $x, $y );
	}

	/**
	 * A y for this x.
	 *
	 * @param GMP $x X.
	 * @return GMP
	 * @throws InvalidArgumentException When x is not on the curve.
	 */
	private static function lift_y( $x ) {
		$p = self::c()['p'];
		if ( gmp_cmp( $x, $p ) >= 0 ) {
			throw new InvalidArgumentException( 'Point is not on the curve.' );
		}
		$rhs = gmp_mod( gmp_add( gmp_powm( $x, 3, $p ), 7 ), $p );
		$y   = gmp_powm( $rhs, gmp_div_q( gmp_add( $p, 1 ), 4 ), $p );
		if ( 0 !== gmp_cmp( gmp_powm( $y, 2, $p ), $rhs ) ) {
			throw new InvalidArgumentException( 'Point is not on the curve.' );
		}
		return $y;
	}

	/**
	 * Compress a point.
	 *
	 * @param array $point Point.
	 * @return string
	 */
	private static function compress( array $point ) {
		return ( 0 === gmp_intval( gmp_mod( $point[1], 2 ) ) ? "\x02" : "\x03" ) . self::bytes( $point[0] );
	}

	/**
	 * 32-byte big-endian.
	 *
	 * @param GMP $n Number.
	 * @return string
	 */
	private static function bytes( $n ) {
		return hex2bin( str_pad( gmp_strval( $n, 16 ), 64, '0', STR_PAD_LEFT ) );
	}

	/**
	 * Bytes to a number.
	 *
	 * @param string $bytes Bytes.
	 * @return GMP
	 */
	private static function int( $bytes ) {
		return gmp_init( bin2hex( $bytes ), 16 );
	}

	// ---- Encodings ----------------------------------------------------------------------

	/**
	 * RIPEMD160(SHA256(data)).
	 *
	 * @param string $data Data.
	 * @return string
	 */
	private static function hash160( $data ) {
		return hash( 'ripemd160', hash( 'sha256', $data, true ), true );
	}

	/**
	 * Base58Check encode.
	 *
	 * @param string $payload Bytes.
	 * @return string
	 */
	private static function base58check_encode( $payload ) {
		$bytes = $payload . substr( hash( 'sha256', hash( 'sha256', $payload, true ), true ), 0, 4 );
		$n     = gmp_init( '0' . bin2hex( $bytes ), 16 );
		$out   = '';
		while ( gmp_cmp( $n, 0 ) > 0 ) {
			list( $n, $r ) = gmp_div_qr( $n, 58 );
			$out           = self::B58[ gmp_intval( $r ) ] . $out;
		}
		return str_repeat( '1', strlen( $bytes ) - strlen( ltrim( $bytes, "\0" ) ) ) . $out;
	}

	/**
	 * Base58Check decode.
	 *
	 * @param string $text Text.
	 * @return string Payload.
	 * @throws InvalidArgumentException When it is not valid.
	 */
	private static function base58check_decode( $text ) {
		if ( '' === $text || strspn( $text, self::B58 ) !== strlen( $text ) ) {
			throw new InvalidArgumentException( 'Not Base58.' );
		}
		$n = gmp_init( 0 );
		foreach ( str_split( $text ) as $ch ) {
			$n = gmp_add( gmp_mul( $n, 58 ), strpos( self::B58, $ch ) );
		}
		$hex = gmp_cmp( $n, 0 ) > 0 ? gmp_strval( $n, 16 ) : '';
		$hex = strlen( $hex ) % 2 ? '0' . $hex : $hex;
		$raw = str_repeat( "\0", strlen( $text ) - strlen( ltrim( $text, '1' ) ) ) . hex2bin( $hex );
		if ( strlen( $raw ) < 5 ) {
			throw new InvalidArgumentException( 'Too short.' );
		}
		$payload = substr( $raw, 0, -4 );
		if ( ! hash_equals( substr( hash( 'sha256', hash( 'sha256', $payload, true ), true ), 0, 4 ), substr( $raw, -4 ) ) ) {
			throw new InvalidArgumentException( 'Checksum does not match (a character is wrong or missing).' );
		}
		return $payload;
	}

	/**
	 * Bech32 (v0) / Bech32m (v1+) address.
	 *
	 * @param string $hrp     Prefix.
	 * @param int    $version Witness version.
	 * @param string $program Program bytes.
	 * @return string
	 */
	private static function segwit_address( $hrp, $version, $program ) {
		$data     = array_merge( array( $version ), self::convert_bits( array_values( unpack( 'C*', $program ) ), 8, 5 ) );
		$const    = 0 === $version ? 1 : 0x2BC830A3;
		$polymod  = self::polymod( array_merge( self::hrp_expand( $hrp ), $data, array( 0, 0, 0, 0, 0, 0 ) ) ) ^ $const;
		$checksum = array();
		for ( $i = 0; $i < 6; $i++ ) {
			$checksum[] = ( $polymod >> ( 5 * ( 5 - $i ) ) ) & 31;
		}
		$out = $hrp . '1';
		foreach ( array_merge( $data, $checksum ) as $v ) {
			$out .= self::B32[ $v ];
		}
		return $out;
	}

	/**
	 * Bech32 checksum.
	 *
	 * @param int[] $values Values.
	 * @return int
	 */
	private static function polymod( array $values ) {
		$gen = array( 0x3B6A57B2, 0x26508E6D, 0x1EA119FA, 0x3D4233DD, 0x2A1462B3 );
		$chk = 1;
		foreach ( $values as $v ) {
			$top = $chk >> 25;
			$chk = ( ( $chk & 0x1FFFFFF ) << 5 ) ^ $v;
			for ( $i = 0; $i < 5; $i++ ) {
				if ( ( $top >> $i ) & 1 ) {
					$chk ^= $gen[ $i ];
				}
			}
		}
		return $chk;
	}

	/**
	 * Expand the human-readable part.
	 *
	 * @param string $hrp Prefix.
	 * @return int[]
	 */
	private static function hrp_expand( $hrp ) {
		$high = array();
		$low  = array();
		foreach ( str_split( $hrp ) as $ch ) {
			$high[] = ord( $ch ) >> 5;
			$low[]  = ord( $ch ) & 31;
		}
		return array_merge( $high, array( 0 ), $low );
	}

	/**
	 * Regroup bits (8 -> 5, padded).
	 *
	 * @param int[] $data Values.
	 * @param int   $from Bits in.
	 * @param int   $to   Bits out.
	 * @return int[]
	 */
	private static function convert_bits( array $data, $from, $to ) {
		$acc     = 0;
		$bits    = 0;
		$out     = array();
		$max     = ( 1 << $to ) - 1;
		$max_acc = ( 1 << ( $from + $to - 1 ) ) - 1;
		foreach ( $data as $value ) {
			$acc   = ( ( $acc << $from ) | $value ) & $max_acc;
			$bits += $from;
			while ( $bits >= $to ) {
				$bits -= $to;
				$out[] = ( $acc >> $bits ) & $max;
			}
		}
		if ( $bits ) {
			$out[] = ( $acc << ( $to - $bits ) ) & $max;
		}
		return $out;
	}
}
