<?php
/**
 * Shared gateway behaviour.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Base for Coinvoy payment methods.
 */
abstract class Coinvoy_Gateway extends WC_Payment_Gateway {

	/**
	 * Create (or reuse) the address / payment link for an order.
	 *
	 * @param WC_Order    $order   Order.
	 * @param Coinvoy_Payment $payment Payment wrapper.
	 * @return array The quote now in use.
	 * @throws Coinvoy_Api_Exception    When the gateway fails.
	 * @throws InvalidArgumentException When the request cannot be served (shown to the customer).
	 */
	abstract protected function quote( WC_Order $order, Coinvoy_Payment $payment );

	/**
	 * Where to send the customer after a successful quote.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $quote Quote.
	 * @return string
	 */
	abstract protected function redirect_url( WC_Order $order, array $quote );

	/**
	 * Every payout wallet this gateway may use.
	 *
	 * @return string[]
	 */
	abstract public function payout_wallets();

	/**
	 * Process the payment: issue the address or link, then send the customer on.
	 *
	 * @param int $order_id Order id.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return $this->fail( __( 'Order not found.', 'coinvoy-checkout' ) );
		}

		// The callback URL lives in the order's token; make sure it exists before the API call.
		$payment = new Coinvoy_Payment( $order );
		$first   = ! $payment->quotes();

		// A shopper switching between gateways on the pay page: start from the method they chose now.
		$previous = $payment->quote();

		try {
			$quote = $this->quote( $order, $payment );
		} catch ( Coinvoy_Api_Exception $e ) {
			$payment->log( 'error', 'Quote failed: ' . $e->getMessage() );
			$order->save();
			return $this->fail( $e->getMessage() );
		} catch ( InvalidArgumentException $e ) {
			return $this->fail( $e->getMessage() );
		}

		// The gateway's expiry is the deadline: the address is watched until then (and later for late money).
		if ( ! empty( $quote['expires'] ) ) {
			$payment->set_deadline( (int) $quote['expires'] );
		} elseif ( $first || ! $payment->deadline() || $order->has_status( 'failed' ) ) {
			$payment->set_deadline( time() + Coinvoy_Settings::payment_window_hours() * HOUR_IN_SECONDS );
		}
		if ( ! in_array( $payment->state(), array( Coinvoy_Payment::UNDERPAID, Coinvoy_Payment::DETECTED ), true ) ) {
			$payment->set_state( Coinvoy_Payment::AWAITING );
		}

		$order->save();

		$changed = ! $previous || self::address_of( $previous ) !== self::address_of( $quote );

		if ( $first ) {
			Coinvoy_Scheduler::schedule( $order );
		}

		/**
		 * A payment address or link was handed to the customer.
		 *
		 * @param WC_Order    $order   Order.
		 * @param Coinvoy_Payment $payment Payment.
		 * @param array       $context first: first time for this order; changed: a new address/link.
		 */
		do_action(
			'coinvoy_payment_requested',
			$order,
			$payment,
			array(
				'first'   => $first,
				'changed' => $changed,
			)
		);

		return array(
			'result'   => 'success',
			'redirect' => $this->redirect_url( $order, $quote ),
		);
	}

	/**
	 * What identifies a quote's destination.
	 *
	 * @param array $quote Quote.
	 * @return string
	 */
	private static function address_of( array $quote ) {
		return ( isset( $quote['coin'] ) ? $quote['coin'] : '' ) . '|' . ( isset( $quote['address_in'] ) ? $quote['address_in'] : '' );
	}

	/**
	 * Report a failure to the shopper in classic and block checkout.
	 *
	 * @param string $message Message for the customer.
	 * @return array
	 */
	protected function fail( $message ) {
		$message = wp_strip_all_tags( $message );
		// Block checkout (Store API) shows "message"; classic checkout shows notices.
		if ( ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			wc_add_notice( $message, 'error' );
		}
		return array(
			'result'   => 'failure',
			'message'  => $message,
			'redirect' => '',
		);
	}

	/**
	 * Tolerance option list shared by the form fields.
	 *
	 * @param int[] $percents Allowed percentages.
	 * @return array<string,string>
	 */
	protected static function tolerance_options( array $percents ) {
		$options = array();
		foreach ( $percents as $percent ) {
			$options[ number_format( 1 - $percent / 100, 2, '.', '' ) ] = $percent . '%';
		}
		return $options;
	}

	/**
	 * Icon markup with a fixed height so themes don't blow it up.
	 *
	 * @return string
	 */
	public function get_icon() {
		if ( ! $this->icon ) {
			return '';
		}
		$icon = '<img src="' . esc_url( $this->icon ) . '" alt="' . esc_attr( $this->get_title() ) . '" class="coinvoy-gateway-icon" style="max-height:24px;width:auto;" />';
		return apply_filters( 'woocommerce_gateway_icon', $icon, $this->id );
	}

	/**
	 * Show the shared settings link above the gateway form.
	 */
	public function admin_options() {
		echo '<h2>' . esc_html( $this->get_method_title() );
		wc_back_link( __( 'Return to payments', 'coinvoy-checkout' ), admin_url( 'admin.php?page=wc-settings&tab=checkout' ) );
		echo '</h2>';
		echo wp_kses_post( wpautop( $this->get_method_description() ) );
		echo '<p class="coinvoy-admin-links">';
		printf(
			'<a class="button" href="%1$s">%2$s</a> <a class="button" href="%3$s">%4$s</a>',
			esc_url( Coinvoy_Admin::page_url() ),
			esc_html__( 'Connection & payment settings', 'coinvoy-checkout' ),
			esc_url( Coinvoy_Admin::page_url( 'emails' ) ),
			esc_html__( 'Edit Coinvoy emails', 'coinvoy-checkout' )
		);
		echo '</p>';
		echo '<table class="form-table">';
		$this->generate_settings_html( $this->get_form_fields(), true );
		echo '</table>';
	}
}
