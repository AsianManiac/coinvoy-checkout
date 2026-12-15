<?php
/**
 * Applies the gateway's payment state to a WooCommerce order.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * One entry point for webhooks, status checks and the customer's "I have paid" button.
 * Every update is re-verified (address + payout terms) before anything changes.
 */
final class Coinvoy_Processor {

	const PAID         = 'paid';
	const UNDERPAID    = 'underpaid';
	const DETECTED     = 'detected';
	const EXPIRED      = 'expired';
	const REVIEW       = 'review';
	const UPDATED      = 'updated';
	const ALREADY_PAID = 'already_paid';
	const DUPLICATE    = 'duplicate';
	const IGNORED      = 'ignored';
	const REFUSED      = 'refused';
	const BUSY         = 'busy';

	/**
	 * Apply a payment object from the gateway.
	 *
	 * @param int    $order_id Order id.
	 * @param array  $data     Payment object (API read or verified webhook "data").
	 * @param string $source   webhook|status|customer|admin.
	 * @return string Result constant.
	 */
	public static function apply( $order_id, array $data, $source ) {
		$lock = self::lock( $order_id );
		if ( false === $lock ) {
			return self::BUSY; // Another request is handling this order; the sender retries.
		}
		try {
			// Re-read inside the lock so we see what a parallel request just saved.
			$order   = wc_get_order( $order_id );
			$payment = Coinvoy_Payment::from( $order );
			if ( ! $payment ) {
				return self::IGNORED;
			}
			return self::handle( $payment, $data, $source );
		} finally {
			self::unlock( $lock );
		}
	}

	/**
	 * The real work.
	 *
	 * @param Coinvoy_Payment $payment Payment.
	 * @param array           $data    Payment object.
	 * @param string          $source  Source.
	 * @return string
	 */
	private static function handle( Coinvoy_Payment $payment, array $data, $source ) {
		$order = $payment->order;
		$id    = isset( $data['id'] ) ? (string) $data['id'] : '';
		$quote = $payment->quote_by_id( $id );
		if ( ! $quote ) {
			return self::IGNORED;
		}

		// Never trust an update that would change where the money goes.
		$problem = ! Coinvoy_Evm::same( isset( $data['address'] ) ? $data['address'] : '', $quote['address_in'] )
			? 'the deposit address changed'
			: Coinvoy_Evm::problem( $data, $quote['payees'] );
		if ( '' !== $problem ) {
			Coinvoy_Logger::error( 'Order #' . $order->get_order_number() . ': update for ' . $id . ' refused: ' . $problem );
			$payment->log( 'refused', 'Update refused: ' . $problem );
			$payment->save();
			return self::REFUSED;
		}

		$current = $payment->quote() && $payment->quote()['payment_id'] === $id;
		$status  = isset( $data['status'] ) ? (string) $data['status'] : '';
		$before  = $payment->summary();
		$summary = self::summary( $data, $quote );

		self::store_transactions( $payment, $data );
		$payment->log( 'status', sprintf( '%s: %s (%s)', $id, $status, $source ), array( 'received' => $summary['received'] ) );

		if ( $order->is_paid() || Coinvoy_Payment::PAID === $payment->state() ) {
			return self::after_paid( $payment, $quote, $summary, $before, $source );
		}

		if ( 'paid' === $status ) {
			return self::paid( $payment, $data, $summary, $source );
		}

		if ( ! $current ) {
			// An older address (the customer switched coins) received money: a person should look.
			if ( (float) $summary['seen'] > 0 && empty( $before['seen_' . $id] ) ) {
				$summary[ 'seen_' . $id ] = 1;
				$payment->set_summary( array_merge( $payment->summary(), array( 'seen_' . $id => 1 ) ) );
				return self::review( $payment, 'old_address', array( 'payment_id' => $id, 'received' => $summary['received_text'] ) );
			}
			$payment->save();
			return self::UPDATED;
		}

		$payment->set_summary( $summary );

		if ( 'confirming' === $status ) {
			// Everything seen is confirmed but it is not enough: the customer should send the rest now.
			$short = (float) ( isset( $data['amount_pending'] ) ? $data['amount_pending'] : 0 ) <= 0
				&& (float) $summary['received'] > 0
				&& (float) $summary['remaining'] > 0;
			return $short
				? self::underpaid( $payment, $data, $summary, $before )
				: self::detected( $payment, $quote, $summary, $before );
		}
		if ( 'partially_paid' === $status ) {
			return self::underpaid( $payment, $data, $summary, $before );
		}
		if ( 'expired' === $status ) {
			return self::expired( $payment );
		}

		$payment->save();
		return self::UPDATED;
	}

	/**
	 * Figures for the order, emails and payment box.
	 *
	 * @param array $data  Payment object.
	 * @param array $quote Quote.
	 * @return array
	 */
	private static function summary( array $data, array $quote ) {
		$coin      = $quote['coin'];
		$received  = isset( $data['amount_received'] ) ? (string) $data['amount_received'] : '0';
		$pending   = isset( $data['amount_pending'] ) ? (string) $data['amount_pending'] : '0';
		$remaining = isset( $data['amount_remaining'] ) ? (string) $data['amount_remaining'] : $quote['amount'];
		$seen      = Coinvoy_Api::add( $received, $pending );
		$amount    = (float) $quote['amount'];

		return array(
			'status'         => isset( $data['status'] ) ? (string) $data['status'] : '',
			'late'           => ! empty( $data['late'] ),
			'coin'           => $coin,
			'received'       => $received,
			'pending'        => $pending,
			'seen'           => $seen,
			'expected'       => $quote['amount'],
			'remaining'      => $remaining,
			'forwarded'      => isset( $data['amount_forwarded'] ) ? (string) $data['amount_forwarded'] : '0',
			'received_text'  => Coinvoy_Coins::format( $seen, $coin ),
			'remaining_text' => (float) $remaining > 0 ? Coinvoy_Coins::format( $remaining, $coin ) : '',
			'progress'       => $amount > 0 ? (int) min( 100, floor( (float) $seen / $amount * 100 + 1e-9 ) ) : 0,
			'settled_at'     => isset( $data['settled_at'] ) ? (string) $data['settled_at'] : '',
			'fees'           => isset( $data['fees'] ) && is_array( $data['fees'] ) ? $data['fees'] : array(),
			'settlements'    => isset( $data['settlements'] ) && is_array( $data['settlements'] ) ? $data['settlements'] : array(),
			'checked'        => time(),
		);
	}

	/**
	 * Keep the order's transaction list in step with the gateway.
	 *
	 * @param Coinvoy_Payment $payment Payment.
	 * @param array           $data    Payment object.
	 */
	private static function store_transactions( Coinvoy_Payment $payment, array $data ) {
		$known = $payment->transactions();
		foreach ( isset( $data['transactions'] ) ? (array) $data['transactions'] : array() as $tx ) {
			if ( empty( $tx['txid'] ) ) {
				continue;
			}
			$key = (string) $tx['txid'];
			$payment->put_transaction(
				$key,
				array(
					'txid'       => $key,
					'payment_id' => (string) $data['id'],
					'amount'     => isset( $tx['amount'] ) ? (string) $tx['amount'] : '0',
					'asset'      => isset( $tx['asset'] ) ? (string) $tx['asset'] : '',
					'from'       => isset( $tx['from'] ) ? (string) $tx['from'] : '',
					'url'        => isset( $tx['url'] ) ? (string) $tx['url'] : '',
					'pending'    => false,
					'at'         => isset( $known[ $key ]['at'] ) ? $known[ $key ]['at'] : time(),
				)
			);
		}
	}

	/**
	 * Money seen, not yet enough or not yet confirmed.
	 *
	 * @param Coinvoy_Payment $payment Payment.
	 * @param array           $quote   Quote.
	 * @param array           $summary Figures.
	 * @param array           $before  Previous figures.
	 * @return string
	 */
	private static function detected( Coinvoy_Payment $payment, array $quote, array $summary, array $before ) {
		$payment->set_state( Coinvoy_Payment::DETECTED );
		$payment->save();

		$seen_before = isset( $before['seen'] ) ? (float) $before['seen'] : 0.0;
		if ( (float) $summary['seen'] <= $seen_before ) {
			return self::DUPLICATE;
		}

		$new = (float) $summary['seen'] - $seen_before;
		$payment->order->add_order_note(
			sprintf(
				/* translators: 1: amount seen, 2: total seen, 3: amount due */
				__( 'Coinvoy: %1$s seen on the blockchain (%2$s of %3$s so far), waiting for confirmations.', 'coinvoy-checkout' ),
				Coinvoy_Coins::format( $new, $quote['coin'] ),
				$summary['received_text'],
				Coinvoy_Coins::format( $quote['amount'], $quote['coin'] )
			)
		);

		$txs  = $payment->transactions();
		$last = $txs ? end( $txs ) : array();

		/**
		 * Money was seen for the order (not yet confirmed, or not yet enough).
		 *
		 * @param WC_Order        $order   Order.
		 * @param Coinvoy_Payment $payment Payment.
		 * @param array           $data    value_coin, coin, txid_in.
		 */
		do_action(
			'coinvoy_payment_detected',
			$payment->order,
			$payment,
			array(
				'value_coin' => Coinvoy_Api::decimal( $new ),
				'coin'       => $quote['coin'],
				'txid_in'    => isset( $last['txid'] ) ? $last['txid'] : '',
			)
		);
		return self::DETECTED;
	}

	/**
	 * Confirmed in full: complete the order.
	 *
	 * @param Coinvoy_Payment $payment Payment.
	 * @param array           $data    Payment object.
	 * @param array           $summary Figures.
	 * @param string          $source  Source.
	 * @return string
	 */
	private static function paid( Coinvoy_Payment $payment, array $data, array $summary, $source ) {
		$order         = $payment->order;
		$was_cancelled = $order->has_status( 'cancelled' );

		$payment->set_state( Coinvoy_Payment::PAID );
		$payment->set_summary( $summary );
		$payment->set_flag( 'paid_by_' . $data['id'] );
		Coinvoy_Emails::hold_back_core_emails( $payment, 'paid' );
		$payment->save();

		$txid = ! empty( $data['transactions'][0]['txid'] ) ? (string) $data['transactions'][0]['txid'] : (string) $data['id'];
		$order->payment_complete( $txid );

		$order->add_order_note(
			sprintf(
				/* translators: 1: amount received, 2: transaction id, 3: how we learned of it */
				isset( $data['terms']['scheme'] ) && 'xpub' === $data['terms']['scheme']
					/* translators: 1: amount received, 2: transaction id, 3: how we learned of it */
					? __( 'Coinvoy: payment received — %1$s. TXID %2$s (%3$s). The bitcoin is already in your own wallet.', 'coinvoy-checkout' )
					: __( 'Coinvoy: payment received — %1$s. TXID %2$s (%3$s). It is forwarded to your payout wallet automatically.', 'coinvoy-checkout' ),
				$summary['received_text'],
				$txid,
				self::source_label( $source )
			)
		);
		if ( $was_cancelled ) {
			$order->add_order_note( __( 'Coinvoy: this payment arrived after the order had been cancelled. The order was reopened; check stock before shipping.', 'coinvoy-checkout' ) );
		}
		if ( ! empty( $data['late'] ) ) {
			$order->add_order_note( __( 'Coinvoy: the payment arrived after the payment window closed.', 'coinvoy-checkout' ) );
		}

		/**
		 * A Coinvoy payment completed the order.
		 *
		 * @param WC_Order        $order   Order.
		 * @param Coinvoy_Payment $payment Payment.
		 * @param array           $context Figures plus was_cancelled.
		 */
		do_action( 'coinvoy_payment_completed', $order, $payment, $summary + array( 'was_cancelled' => $was_cancelled ) );
		return self::PAID;
	}

	/**
	 * The window closed with part of the amount: on hold, the customer can still send the rest.
	 *
	 * @param Coinvoy_Payment $payment Payment.
	 * @param array           $data    Payment object.
	 * @param array           $summary Figures.
	 * @param array           $before  Previous figures.
	 * @return string
	 */
	private static function underpaid( Coinvoy_Payment $payment, array $data, array $summary, array $before ) {
		$order = $payment->order;
		$again = Coinvoy_Payment::UNDERPAID === $payment->state() && isset( $before['received'] ) && $before['received'] === $summary['received'];
		$payment->set_state( Coinvoy_Payment::UNDERPAID );

		if ( $again ) {
			$payment->save();
			return self::DUPLICATE;
		}

		$note = sprintf(
			/* translators: 1: received, 2: still missing */
			__( 'Coinvoy: partial payment. Received %1$s, still missing %2$s. The customer can send the rest to the same address.', 'coinvoy-checkout' ),
			$summary['received_text'],
			'' !== $summary['remaining_text'] ? $summary['remaining_text'] : '—'
		);

		if ( $order->has_status( array( 'pending', 'failed', 'cancelled' ) ) ) {
			Coinvoy_Emails::hold_back_core_emails( $payment, 'on-hold' );
			$payment->save();
			$order->update_status( 'on-hold', $note );
		} else {
			$payment->save();
			$order->add_order_note( $note );
		}

		/**
		 * A payment did not cover the order.
		 *
		 * @param WC_Order        $order   Order.
		 * @param Coinvoy_Payment $payment Payment.
		 * @param array           $context Figures.
		 */
		do_action( 'coinvoy_payment_incomplete', $order, $payment, $summary );
		return self::UNDERPAID;
	}

	/**
	 * Nothing arrived in time.
	 *
	 * @param Coinvoy_Payment $payment Payment.
	 * @return string
	 */
	private static function expired( Coinvoy_Payment $payment ) {
		$order = $payment->order;
		if ( Coinvoy_Payment::EXPIRED === $payment->state() || ! $order->has_status( array( 'pending', 'failed' ) ) ) {
			$payment->save();
			return self::DUPLICATE;
		}
		$payment->set_state( Coinvoy_Payment::EXPIRED );
		$payment->save();
		if ( 'yes' === Coinvoy_Settings::get( 'cancel_unpaid' ) ) {
			$order->update_status( 'cancelled', __( 'Coinvoy: no payment arrived within the payment window. Order cancelled. A payment that still arrives later reopens it.', 'coinvoy-checkout' ) );
		}
		/**
		 * The payment window ended unpaid.
		 *
		 * @param WC_Order        $order   Order.
		 * @param Coinvoy_Payment $payment Payment.
		 */
		do_action( 'coinvoy_payment_expired', $order, $payment );
		return self::EXPIRED;
	}

	/**
	 * Updates for an order that is already paid: settlement, or money paid twice.
	 *
	 * @param Coinvoy_Payment $payment Payment.
	 * @param array           $quote   Quote the update is for.
	 * @param array           $summary Figures.
	 * @param array           $before  Previous figures.
	 * @param string          $source  Source.
	 * @return string
	 */
	private static function after_paid( Coinvoy_Payment $payment, array $quote, array $summary, array $before, $source ) {
		$paid_by_this = $payment->has_flag( 'paid_by_' . $quote['payment_id'] );

		if ( $paid_by_this ) {
			$newly_settled = '' !== $summary['settled_at'] && empty( $before['settled_at'] );
			$payment->set_summary( $summary );
			$payment->save();
			if ( $newly_settled ) {
				$payment->order->add_order_note( __( 'Coinvoy: the payment was forwarded to your payout wallet.', 'coinvoy-checkout' ) );
			}
			return self::ALREADY_PAID;
		}

		// A second address for a paid order received money: the customer may have paid twice.
		if ( (float) $summary['seen'] > 0 && ! $payment->has_flag( 'extra_' . $quote['payment_id'] ) ) {
			$payment->set_flag( 'extra_' . $quote['payment_id'] );
			return self::review( $payment, 'extra_payment', array( 'payment_id' => $quote['payment_id'], 'received' => $summary['received_text'] ) );
		}
		$payment->save();
		return self::ALREADY_PAID;
	}

	/**
	 * Something a person must look at.
	 *
	 * @param Coinvoy_Payment $payment Payment.
	 * @param string          $reason  Machine reason.
	 * @param array           $data    Details.
	 * @return string
	 */
	public static function review( Coinvoy_Payment $payment, $reason, array $data ) {
		$order = $payment->order;
		if ( ! $order->is_paid() ) {
			$payment->set_state( Coinvoy_Payment::REVIEW );
		}
		$summary           = $payment->summary();
		$summary['reason'] = $reason;
		$payment->set_summary( $summary );

		$note = sprintf(
			/* translators: 1: reason, 2: details */
			__( 'Coinvoy: payment needs review — %1$s %2$s', 'coinvoy-checkout' ),
			self::reason_text( $reason ),
			isset( $data['received'] ) ? '(' . $data['received'] . ')' : ''
		);

		if ( $order->has_status( array( 'pending', 'failed', 'cancelled' ) ) ) {
			Coinvoy_Emails::hold_back_core_emails( $payment, 'on-hold' );
			$payment->save();
			$order->update_status( 'on-hold', $note );
		} else {
			$payment->save();
			$order->add_order_note( $note );
		}

		Coinvoy_Logger::warning( 'Order #' . $order->get_order_number() . ' needs review: ' . $reason );

		/**
		 * A Coinvoy payment needs a person.
		 *
		 * @param WC_Order        $order   Order.
		 * @param Coinvoy_Payment $payment Payment.
		 * @param string          $reason  Machine reason.
		 * @param array           $data    Details.
		 */
		do_action( 'coinvoy_payment_needs_review', $order, $payment, $reason, $data );
		return self::REVIEW;
	}

	/**
	 * Human text for a review reason.
	 *
	 * @param string $reason Reason.
	 * @return string
	 */
	public static function reason_text( $reason ) {
		$texts = array(
			'underpaid'          => __( 'the customer sent less than the order total.', 'coinvoy-checkout' ),
			'old_address'        => __( 'money arrived at an earlier address for this order (the customer changed coin). It is forwarded to your wallet; check the total before shipping.', 'coinvoy-checkout' ),
			'extra_payment'      => __( 'another payment arrived for an order that was already paid. The customer may have paid twice.', 'coinvoy-checkout' ),
			'signature_rejected' => __( 'a webhook for this order failed the signature check and was ignored.', 'coinvoy-checkout' ),
			'terms_mismatch'     => __( 'the gateway reported payout terms that do not match your wallets. The update was ignored. Do not ship until you have checked your wallet.', 'coinvoy-checkout' ),
		);
		return isset( $texts[ $reason ] ) ? $texts[ $reason ] : $reason;
	}

	/**
	 * Where an update came from, for notes.
	 *
	 * @param string $source Source.
	 * @return string
	 */
	private static function source_label( $source ) {
		$labels = array(
			'webhook'  => __( 'signed webhook', 'coinvoy-checkout' ),
			'status'   => __( 'status check', 'coinvoy-checkout' ),
			'customer' => __( 'checked when the customer asked', 'coinvoy-checkout' ),
			'admin'    => __( 'checked by an administrator', 'coinvoy-checkout' ),
		);
		return isset( $labels[ $source ] ) ? $labels[ $source ] : $source;
	}

	/**
	 * Take the per-order lock (MySQL GET_LOCK).
	 *
	 * @param int $order_id Order id.
	 * @return string|false Lock name, '' when locking is unavailable, false when busy.
	 */
	private static function lock( $order_id ) {
		global $wpdb;
		$name = 'coinvoy_' . substr( md5( DB_NAME . $wpdb->prefix ), 0, 10 ) . '_' . (int) $order_id;
		$got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, 20 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( null === $got ) {
			return '';
		}
		return '1' === (string) $got ? $name : false;
	}

	/**
	 * Release the lock.
	 *
	 * @param string $name Lock name.
	 */
	private static function unlock( $name ) {
		global $wpdb;
		if ( '' !== $name ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
}
