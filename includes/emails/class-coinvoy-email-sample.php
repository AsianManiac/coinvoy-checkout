<?php
/**
 * Sample Coinvoy payment for WooCommerce's email preview.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Puts a realistic Coinvoy payment on the preview's sample order.
 * Nothing is saved: the sample order only lives in memory.
 */
final class Coinvoy_Email_Sample {

	const ADDRESS = '0x06E498ff20731855a1762070aBC21855eD853181';
	const TXID    = '0x7c2d9e4f1a3b5c6d8e0f2a4b6c8d0e1f3a5b7c9d1e3f5a7b9c1d3e5f7a9b1c3d';

	/**
	 * Dress the email's sample order.
	 *
	 * @param Coinvoy_Email $email Email being previewed.
	 */
	public static function dress( Coinvoy_Email $email ) {
		$order = $email->object;
		$total = (float) $order->get_total();
		$total = $total > 0 ? $total : 49.90;

		$order->set_payment_method( Coinvoy_Payment::CRYPTO );
		$order->set_payment_method_title( __( 'Crypto', 'coinvoy-checkout' ) );

		// A coin the shop really offers, so the preview looks like the real thing.
		$coin  = self::sample_coin();
		$quote = array(
			'method'     => 'crypto',
			'coin'       => $coin['id'],
			'payment_id' => 'pay_SampleSampleSample1234',
			'ticker'     => $coin['ticker'],
			'network'    => $coin['network'],
			'logo'       => $coin['logo'],
			'contract'   => $coin['contract'],
			'chain_id'   => $coin['chain_id'],
			'decimals'   => $coin['decimals'],
			'address_in' => self::ADDRESS,
			'amount'     => Coinvoy_Api::decimal( $coin['stable'] ? round( $total, 2 ) : round( $total / 3000, 6 ) ),
			'fiat_total' => Coinvoy_Api::decimal( $total ),
			'currency'   => $order->get_currency(),
			'payees'     => array( array( 'address' => '0x976EA74026E726554dB657fA54763abd0C3a0aa9', 'share' => 100 ) ),
			'fee_bps'    => 50,
			'fees'       => array(),
			'pay_url'    => '',
			'expires'    => time() + Coinvoy_Settings::payment_window_hours() * HOUR_IN_SECONDS,
			'created'    => time(),
		);
		$coin = $coin['id'];

		$order->update_meta_data( Coinvoy_Payment::M_QUOTES, array( $quote ) );
		$order->update_meta_data( Coinvoy_Payment::M_DEADLINE, time() + Coinvoy_Settings::payment_window_hours() * HOUR_IN_SECONDS );

		$received = 0.0;
		$state    = Coinvoy_Payment::AWAITING;
		$context  = array();

		switch ( $email->id ) {
			case 'coinvoy_customer_payment_detected':
				$state   = Coinvoy_Payment::DETECTED;
				$context  = array( 'pending_amount' => Coinvoy_Coins::format( $quote['amount'], $coin ) );
				$received = (float) $quote['amount'];
				self::tx( $order, $coin, $quote['amount'], true );
				break;

			case 'coinvoy_customer_payment_received':
			case 'coinvoy_admin_payment_received':
				$state    = Coinvoy_Payment::PAID;
				$received = (float) $quote['amount'];
				self::tx( $order, $coin, $quote['amount'], false );
				$order->set_date_paid( time() );
				break;

			case 'coinvoy_customer_payment_incomplete':
				$state    = Coinvoy_Payment::UNDERPAID;
				$received = round( (float) $quote['amount'] * 0.8, 2 );
				self::tx( $order, $coin, $received, false );
				$context = array( 'reason' => 'underpaid' );
				break;

			case 'coinvoy_admin_payment_attention':
				$state    = Coinvoy_Payment::UNDERPAID;
				$received = round( (float) $quote['amount'] * 0.8, 2 );
				self::tx( $order, $coin, $received, false );
				$context = array( 'reason' => 'underpaid' );
				break;

			case 'coinvoy_customer_order_expired':
				$state = Coinvoy_Payment::EXPIRED;
				break;
		}

		$expected  = (float) $quote['amount'];
		$remaining = $received > 0 && $received < $expected ? Coinvoy_Api::decimal( $expected - $received ) : '0';
		$summary   = array(
			'status'         => '',
			'received'       => Coinvoy_Api::decimal( $received ),
			'seen'           => Coinvoy_Api::decimal( $received ),
			'expected'       => Coinvoy_Api::decimal( $expected ),
			'remaining'      => $remaining,
			'received_text'  => $received > 0 ? Coinvoy_Coins::format( $received, $coin ) : '',
			'remaining_text' => (float) $remaining > 0 ? Coinvoy_Coins::format( $remaining, $coin ) : '',
			'progress'       => $expected > 0 ? (int) min( 100, floor( $received / $expected * 100 ) ) : 0,
			'reason'         => isset( $context['reason'] ) ? $context['reason'] : '',
		);
		$context = array_merge( $summary, $context );

		// WooCommerce's sample order is "processing"; match the status each email is really sent in.
		$statuses = array(
			Coinvoy_Payment::AWAITING  => 'pending',
			Coinvoy_Payment::DETECTED  => 'pending',
			Coinvoy_Payment::PAID      => 'processing',
			Coinvoy_Payment::UNDERPAID => 'on-hold',
			Coinvoy_Payment::EXPIRED   => 'cancelled',
		);
		$order->set_status( $statuses[ $state ] );
		if ( Coinvoy_Payment::PAID !== $state ) {
			$order->set_date_paid( null );
		}

		$order->update_meta_data( Coinvoy_Payment::M_STATE, $state );
		$order->update_meta_data( Coinvoy_Payment::M_SUMMARY, $summary );

		$email->context = $context;
		$email->fill_placeholders( $order );
	}

	/**
	 * Add a sample transaction.
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $coin    Coin id.
	 * @param float    $amount  Amount.
	 * @param bool     $pending Unconfirmed.
	 */
	private static function tx( WC_Order $order, $coin, $amount, $pending ) {
		$order->update_meta_data(
			Coinvoy_Payment::M_TXS,
			array(
				self::TXID => array(
					'txid'       => self::TXID,
					'payment_id' => 'pay_SampleSampleSample1234',
					'amount'     => Coinvoy_Api::decimal( $amount ),
					'asset'      => $coin,
					'from'       => '',
					'url'        => '',
					'pending'    => $pending,
					'at'         => time(),
				),
			)
		);
	}

	/**
	 * First coin the shop accepts, or USDT on Polygon when the gateway is unreachable.
	 *
	 * @return array
	 */
	private static function sample_coin() {
		$fallback = array(
			'id'       => 'usdt_polygon',
			'ticker'   => 'USDT',
			'network'  => 'Polygon',
			'logo'     => '',
			'contract' => '0xc2132D05D31c914a87C6611C10748AEb04B58e8F',
			'chain_id' => 137,
			'decimals' => 6,
			'stable'   => true,
		);
		$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		$gateway  = isset( $gateways[ Coinvoy_Payment::CRYPTO ] ) ? $gateways[ Coinvoy_Payment::CRYPTO ] : null;
		try {
			$coins = $gateway instanceof Coinvoy_Gateway_Crypto ? $gateway->enabled_coins() : array();
		} catch ( Exception $e ) {
			$coins = array();
		}
		foreach ( $coins as $id => $coin ) {
			if ( ! empty( $coin['stable'] ) ) {
				return array_merge( $fallback, $coin, array( 'id' => $id ) );
			}
		}
		return $coins ? array_merge( $fallback, reset( $coins ), array( 'id' => key( $coins ) ) ) : $fallback;
	}
}
