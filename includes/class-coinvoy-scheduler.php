<?php
/**
 * Timed work per order: status checks, payment reminder, expiry.
 *
 * Runs on Action Scheduler (bundled with WooCommerce), visible under
 * Tools → Scheduled Actions, group "coinvoy-checkout".
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Schedules and runs the per-order jobs.
 */
final class Coinvoy_Scheduler {

	const GROUP = 'coinvoy-checkout';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'coinvoy_check_payment', array( __CLASS__, 'run_check' ) );
		add_action( 'coinvoy_send_reminder', array( __CLASS__, 'run_reminder' ) );
		add_action( 'coinvoy_expire_order', array( __CLASS__, 'run_expiry' ) );

		// WooCommerce's "hold stock" clean-up would cancel a crypto order after an hour; we manage the window.
		add_filter( 'woocommerce_cancel_unpaid_order', array( __CLASS__, 'keep_open_until_deadline' ), 10, 2 );

		// Paid or cancelled by hand: stop the timers.
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'maybe_clear' ), 10, 3 );
	}

	/**
	 * Schedule everything for an order that just got its first address or link.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function schedule( WC_Order $order ) {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}
		$id = (int) $order->get_id();
		self::clear( $id );

		$payment  = Coinvoy_Payment::from( $order );
		$deadline = $payment ? $payment->deadline() : 0;
		$now      = time();

		if ( 'yes' === Coinvoy_Settings::get( 'status_checks' ) ) {
			// Spread out: Coinvoy rate-limits status checks; callbacks do the real work.
			foreach ( array( 20 * MINUTE_IN_SECONDS, 2 * HOUR_IN_SECONDS, 8 * HOUR_IN_SECONDS, 20 * HOUR_IN_SECONDS ) as $delay ) {
				if ( ! $deadline || $now + $delay < $deadline ) {
					as_schedule_single_action( $now + $delay, 'coinvoy_check_payment', array( 'order_id' => $id ), self::GROUP );
				}
			}
		}

		$reminder_hours = Coinvoy_Emails::reminder_delay_hours();
		if ( $reminder_hours > 0 && ( ! $deadline || $now + $reminder_hours * HOUR_IN_SECONDS < $deadline - 30 * MINUTE_IN_SECONDS ) ) {
			as_schedule_single_action( $now + (int) round( $reminder_hours * HOUR_IN_SECONDS ), 'coinvoy_send_reminder', array( 'order_id' => $id ), self::GROUP );
		}

		if ( $deadline ) {
			as_schedule_single_action( $deadline, 'coinvoy_expire_order', array( 'order_id' => $id ), self::GROUP );
		}
	}

	/**
	 * Cancel every pending job of an order.
	 *
	 * @param int $order_id Order id.
	 */
	public static function clear( $order_id ) {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}
		foreach ( array( 'coinvoy_check_payment', 'coinvoy_send_reminder', 'coinvoy_expire_order' ) as $hook ) {
			as_unschedule_all_actions( $hook, array( 'order_id' => (int) $order_id ), self::GROUP );
		}
	}

	/**
	 * Stop timers once an order leaves "pending" for good.
	 *
	 * @param int    $order_id Order id.
	 * @param string $from     Old status.
	 * @param string $to       New status.
	 */
	public static function maybe_clear( $order_id, $from, $to ) {
		if ( in_array( $to, array( 'processing', 'completed', 'cancelled', 'refunded', 'trash' ), true ) ) {
			$order = wc_get_order( $order_id );
			if ( $order && Coinvoy_Payment::is_ours( $order ) ) {
				self::clear( $order_id );
			}
		}
	}

	/**
	 * Ask the gateway for the order's newest payments and apply what it says.
	 *
	 * @param int    $order_id Order id.
	 * @param string $source   status|customer|admin.
	 * @return string Processor result, or '' when nothing was checked.
	 */
	public static function check_payment( $order_id, $source = 'status' ) {
		$order   = wc_get_order( $order_id );
		$payment = Coinvoy_Payment::from( $order );
		if ( ! $payment ) {
			return '';
		}

		$result = '';
		// The current address, plus the one before it (a customer who switched coins may still pay it).
		foreach ( array_slice( array_reverse( $payment->quotes() ), 0, 2 ) as $i => $quote ) {
			if ( empty( $quote['payment_id'] ) ) {
				continue;
			}
			try {
				$data = ( 0 === $i && 'customer' === $source )
					? Coinvoy_Api::check( $quote['payment_id'] )
					: Coinvoy_Api::payment( $quote['payment_id'] );
			} catch ( Coinvoy_Api_Exception $e ) {
				continue;
			}
			$r      = Coinvoy_Processor::apply( (int) $order_id, $data, $source );
			$result = '' === $result ? $r : $result;
		}
		return $result;
	}

	/**
	 * Action: status check.
	 *
	 * @param int $order_id Order id.
	 */
	public static function run_check( $order_id ) {
		self::check_payment( (int) $order_id );
	}

	/**
	 * Action: payment reminder.
	 *
	 * @param int $order_id Order id.
	 */
	public static function run_reminder( $order_id ) {
		$order_id = (int) $order_id;
		if ( 'yes' === Coinvoy_Settings::get( 'status_checks' ) ) {
			self::check_payment( $order_id );
		}

		$order   = wc_get_order( $order_id );
		$payment = Coinvoy_Payment::from( $order );
		if ( ! $payment || ! $order->has_status( 'pending' ) || Coinvoy_Payment::AWAITING !== $payment->state() ) {
			return;
		}

		/**
		 * Time to remind the customer about an unpaid order.
		 *
		 * @param WC_Order    $order   Order.
		 * @param Coinvoy_Payment $payment Payment.
		 */
		do_action( 'coinvoy_payment_reminder', $order, $payment );
	}

	/**
	 * Action: the payment window ended.
	 *
	 * @param int $order_id Order id.
	 */
	public static function run_expiry( $order_id ) {
		$order_id = (int) $order_id;
		if ( 'yes' === Coinvoy_Settings::get( 'status_checks' ) ) {
			self::check_payment( $order_id );
		}

		$order   = wc_get_order( $order_id );
		$payment = Coinvoy_Payment::from( $order );
		if ( ! $payment || ! $order->has_status( 'pending' ) ) {
			return;
		}

		// A transaction is on its way: give it six more hours, then decide.
		if ( Coinvoy_Payment::DETECTED === $payment->state() && ! $payment->has_flag( 'expiry_extended' ) ) {
			$payment->set_flag( 'expiry_extended' );
			$payment->set_deadline( time() + 6 * HOUR_IN_SECONDS );
			$payment->save();
			as_schedule_single_action( time() + 6 * HOUR_IN_SECONDS, 'coinvoy_expire_order', array( 'order_id' => $order_id ), self::GROUP );
			return;
		}

		if ( 'yes' !== Coinvoy_Settings::get( 'cancel_unpaid' ) || $payment->transactions() || Coinvoy_Payment::AWAITING !== $payment->state() ) {
			return;
		}

		$payment->set_state( Coinvoy_Payment::EXPIRED );
		$payment->save();
		$order->update_status( 'cancelled', __( 'Coinvoy: no payment arrived within the payment window. Order cancelled.', 'coinvoy-checkout' ) );

		/**
		 * An unpaid Coinvoy order was cancelled when its window ended.
		 *
		 * @param WC_Order    $order   Order.
		 * @param Coinvoy_Payment $payment Payment.
		 */
		do_action( 'coinvoy_payment_expired', $order, $payment );
	}

	/**
	 * Keep our orders out of WooCommerce's hourly unpaid-order clean-up until their deadline.
	 *
	 * @param bool     $cancel Whether WooCommerce would cancel.
	 * @param WC_Order $order  Order.
	 * @return bool
	 */
	public static function keep_open_until_deadline( $cancel, $order ) {
		$payment = Coinvoy_Payment::from( $order );
		if ( ! $cancel || ! $payment ) {
			return $cancel;
		}
		$deadline = $payment->deadline();
		return $deadline > 0 && time() > $deadline + HOUR_IN_SECONDS;
	}
}
