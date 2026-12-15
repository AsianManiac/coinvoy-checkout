<?php
/**
 * WP-CLI commands for testing and support.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manage Coinvoy payments from the command line.
 *
 * ## EXAMPLES
 *
 *     wp coinvoy status 123
 *     wp coinvoy simulate 123 --pending
 *     wp coinvoy simulate 123
 *     wp coinvoy simulate 123 --amount=half
 *     wp coinvoy check 123
 *     wp coinvoy email coinvoy_customer_payment_instructions 123
 */
class Coinvoy_CLI {

	/**
	 * Show an order's Coinvoy payment.
	 *
	 * ## OPTIONS
	 *
	 * <order_id>
	 * : Order id.
	 *
	 * [--format=<format>]
	 * : table or json.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param array $args       Args.
	 * @param array $assoc_args Options.
	 */
	public function status( $args, $assoc_args ) {
		$payment = $this->payment( $args[0] );
		$view    = $payment->view();
		unset( $view['qr'], $view['qr_address'], $view['extras'] );
		$view['order_status'] = $payment->order->get_status();
		$view['transactions'] = count( $view['transactions'] );

		if ( 'json' === \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' ) ) {
			WP_CLI::line( wp_json_encode( $view, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}
		$rows = array();
		foreach ( $view as $key => $value ) {
			$rows[] = array(
				'field' => $key,
				'value' => is_scalar( $value ) ? (string) $value : wp_json_encode( $value ),
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'field', 'value' ) );
	}

	/**
	 * Simulate a Coinvoy payment without sending coins. For testing emails and flows.
	 *
	 * Reads the real payment from the gateway (so its terms pass the same address check
	 * as a webhook), pretends money arrived, and runs the normal processing. Recorded on
	 * the order as "simulation". Nothing changes at the gateway: a real "check now" later
	 * will report the true state again.
	 *
	 * ## OPTIONS
	 *
	 * <order_id>
	 * : Order id.
	 *
	 * [--amount=<amount>]
	 * : "full" (default), "half", or an exact amount in the coin.
	 *
	 * [--pending]
	 * : Report an unconfirmed transaction instead.
	 *
	 * [--txid=<txid>]
	 * : Transaction id. Random when omitted.
	 *
	 * @param array $args       Args.
	 * @param array $assoc_args Options.
	 */
	public function simulate( $args, $assoc_args ) {
		$payment = $this->payment( $args[0] );
		$quote   = $payment->quote();
		if ( ! $quote ) {
			WP_CLI::error( 'This order has no address or payment link yet.' );
		}

		$amount = \WP_CLI\Utils\get_flag_value( $assoc_args, 'amount', 'full' );
		$full   = (float) $quote['amount'];
		if ( 'full' === $amount ) {
			$value = $full;
		} elseif ( 'half' === $amount ) {
			$value = $full / 2;
		} elseif ( is_numeric( $amount ) ) {
			$value = (float) $amount;
		} else {
			WP_CLI::error( '--amount must be full, half or a number.' );
		}

		try {
			$data = Coinvoy_Api::payment( $quote['payment_id'] );
		} catch ( Coinvoy_Api_Exception $e ) {
			WP_CLI::error( 'Could not read the payment from the gateway: ' . $e->getMessage() );
		}

		$pending   = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'pending', false );
		$value     = Coinvoy_Api::decimal( $value );
		$tolerance = 1 - ( (float) Coinvoy_Settings::get( 'tolerance' ) / 100 );
		$enough    = (float) $value >= $full * $tolerance;
		$txid      = \WP_CLI\Utils\get_flag_value( $assoc_args, 'txid', '0x' . bin2hex( random_bytes( 32 ) ) );

		$data['status']           = $pending ? 'confirming' : ( $enough ? 'paid' : 'partially_paid' );
		$data['amount_received']  = $pending ? '0' : $value;
		$data['amount_pending']   = $pending ? $value : '0';
		$data['amount_remaining'] = $enough ? '0' : Coinvoy_Api::decimal( $full - (float) $value );
		$data['transactions']     = $pending ? array() : array(
			array(
				'txid'   => $txid,
				'amount' => $value,
				'asset'  => $quote['coin'],
				'from'   => '',
				'url'    => '',
			),
		);

		$outcome = Coinvoy_Processor::apply( (int) $args[0], $data, 'simulation' );

		$order = wc_get_order( (int) $args[0] );
		WP_CLI::success( sprintf( 'Outcome: %s. Order status: %s.', $outcome, $order ? $order->get_status() : '?' ) );
	}

	/**
	 * Ask Coinvoy now whether the order was paid.
	 *
	 * ## OPTIONS
	 *
	 * <order_id>
	 * : Order id.
	 *
	 * @param array $args Args.
	 */
	public function check( $args ) {
		$this->payment( $args[0] );
		$outcome = Coinvoy_Scheduler::check_payment( (int) $args[0] );
		WP_CLI::success( '' === $outcome ? 'No payment reported by Coinvoy.' : 'Outcome: ' . $outcome );
	}

	/**
	 * Send one Coinvoy email for an order now (even if switched off).
	 *
	 * ## OPTIONS
	 *
	 * <email_id>
	 * : e.g. coinvoy_customer_payment_instructions, coinvoy_admin_payment_attention.
	 *
	 * <order_id>
	 * : Order id.
	 *
	 * [--reason=<reason>]
	 * : For the attention email: underpaid, payout_mismatch, wrong_coin_unpriced...
	 *
	 * @param array $args       Args.
	 * @param array $assoc_args Options.
	 */
	public function email( $args, $assoc_args ) {
		list( $email_id, $order_id ) = $args;
		$payment = $this->payment( $order_id );
		$email   = Coinvoy_Emails::get( $email_id );
		if ( ! $email ) {
			$ids = wp_list_pluck( Coinvoy_Emails::all(), 'id' );
			WP_CLI::error( 'Unknown email. Use one of: ' . implode( ', ', $ids ) );
		}
		$context = $payment->summary();
		if ( isset( $assoc_args['reason'] ) ) {
			$context['reason'] = sanitize_key( $assoc_args['reason'] );
		}
		$context['manual'] = true;
		$sent              = $email->trigger( (int) $order_id, $payment->order, $context );
		$sent ? WP_CLI::success( 'Sent to ' . $email->get_recipient() ) : WP_CLI::error( 'Not sent.' );
	}

	/**
	 * Load a Coinvoy order or stop.
	 *
	 * @param mixed $order_id Id.
	 * @return Coinvoy_Payment
	 */
	private function payment( $order_id ) {
		$payment = Coinvoy_Payment::from( absint( $order_id ) );
		if ( ! $payment ) {
			WP_CLI::error( 'Not a Coinvoy order: ' . $order_id );
		}
		return $payment;
	}
}
