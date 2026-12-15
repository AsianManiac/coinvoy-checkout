<?php
/**
 * Storefront: payment instructions on the order-received and view-order pages.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the payment box and loads its assets.
 */
final class Coinvoy_Checkout {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'woocommerce_before_thankyou', array( __CLASS__, 'thankyou' ), 5 );
		add_action( 'woocommerce_view_order', array( __CLASS__, 'view_order' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_filter( 'woocommerce_thankyou_order_received_text', array( __CLASS__, 'received_text' ), 10, 2 );
	}

	/**
	 * Register CSS/JS; enqueued where needed.
	 */
	public static function register_assets() {
		wp_register_style( 'coinvoy-frontend', COINVOY_URL . 'assets/css/frontend.css', array(), self::asset_version( 'assets/css/frontend.css' ) );
		wp_register_script( 'coinvoy-payment', COINVOY_URL . 'assets/js/payment.js', array(), self::asset_version( 'assets/js/payment.js' ), true );
		wp_register_script( 'coinvoy-coin-picker', COINVOY_URL . 'assets/js/coin-picker.js', array(), self::asset_version( 'assets/js/coin-picker.js' ), true );

		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			wp_enqueue_style( 'coinvoy-frontend' );
			if ( ! is_wc_endpoint_url( 'order-received' ) ) {
				wp_enqueue_script( 'coinvoy-coin-picker' );
			}
		}
	}

	/**
	 * File-time version so edits bust caches.
	 *
	 * @param string $relative Path inside the plugin.
	 * @return string
	 */
	public static function asset_version( $relative ) {
		$file = COINVOY_PATH . $relative;
		return file_exists( $file ) ? COINVOY_VERSION . '.' . filemtime( $file ) : COINVOY_VERSION;
	}

	/**
	 * Order-received page.
	 *
	 * @param int $order_id Order id.
	 */
	public static function thankyou( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			self::render( $order, 'thankyou' );
		}
	}

	/**
	 * My Account → View order.
	 *
	 * @param int $order_id Order id.
	 */
	public static function view_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order && ( $order->needs_payment() || $order->has_status( 'on-hold' ) ) ) {
			self::render( $order, 'account' );
		}
	}

	/**
	 * Print the payment box for an order of ours.
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $context thankyou | account.
	 */
	public static function render( WC_Order $order, $context ) {
		$payment = Coinvoy_Payment::from( $order );
		if ( ! $payment || ! $payment->quote() ) {
			return;
		}

		wp_enqueue_style( 'coinvoy-frontend' );
		wp_enqueue_script( 'coinvoy-payment' );

		$view = $payment->view();
		wp_localize_script(
			'coinvoy-payment',
			'coinvoyPayment',
			array(
				'endpoint' => esc_url_raw( rest_url( 'coinvoy/v1/status' ) ),
				'orderId'  => (int) $order->get_id(),
				'key'      => $order->get_order_key(),
				'paid'     => $order->is_paid(),
				'i18n'     => array(
					'copied'   => __( 'Copied', 'coinvoy-checkout' ),
					'copy'     => __( 'Copy', 'coinvoy-checkout' ),
					'checking' => __( 'Checking…', 'coinvoy-checkout' ),
					'checkNow' => __( 'I have paid — check now', 'coinvoy-checkout' ),
					'expired'  => __( 'The payment window has ended.', 'coinvoy-checkout' ),
					/* translators: %s: time left, e.g. 23:59:10 */
					'timeLeft' => __( 'Time left: %s', 'coinvoy-checkout' ),
					'offline'  => __( 'Could not check the payment status. Retrying…', 'coinvoy-checkout' ),
				),
			)
		);

		wc_get_template(
			'checkout/payment-box.php',
			array(
				'order'   => $order,
				'payment' => $payment,
				'view'    => $view,
				'context' => $context,
				'message' => self::state_message( $payment ),
			),
			'',
			COINVOY_PATH . 'templates/'
		);
	}

	/**
	 * What the customer should know right now.
	 *
	 * @param Coinvoy_Payment $payment Payment.
	 * @return string
	 */
	public static function state_message( Coinvoy_Payment $payment ) {
		$order = $payment->order;
		$view  = $payment->view();

		if ( $order->is_paid() || Coinvoy_Payment::PAID === $view['state'] ) {
			return __( 'Payment received — thank you! Your order is confirmed and we have emailed you a receipt.', 'coinvoy-checkout' );
		}

		switch ( $view['state'] ) {
			case Coinvoy_Payment::DETECTED:
				return __( 'We can see your payment on the blockchain. It is being confirmed — this usually takes a few minutes. You can close this page; we will email you.', 'coinvoy-checkout' );
			case Coinvoy_Payment::UNDERPAID:
				return $view['remaining']
					/* translators: 1: received, 2: still to send */
					? sprintf( __( 'We received %1$s, which does not cover the order. Please send the remaining %2$s to the same address.', 'coinvoy-checkout' ), $view['received'], $view['remaining'] )
					: __( 'We received part of your payment. We will be in touch.', 'coinvoy-checkout' );
			case Coinvoy_Payment::REVIEW:
				return __( 'We received your payment and are checking it. We will email you shortly.', 'coinvoy-checkout' );
			case Coinvoy_Payment::EXPIRED:
				return __( 'This order was cancelled because no payment arrived in time. If you have just paid, contact us with your order number.', 'coinvoy-checkout' );
		}

		if ( $order->has_status( 'cancelled' ) ) {
			return __( 'This order has been cancelled.', 'coinvoy-checkout' );
		}

		return __( 'Waiting for your payment. This page updates by itself once it arrives.', 'coinvoy-checkout' );
	}

	/**
	 * Clearer heading line on the order-received page while unpaid.
	 *
	 * @param string        $text  Default text.
	 * @param WC_Order|null $order Order.
	 * @return string
	 */
	public static function received_text( $text, $order ) {
		$payment = $order instanceof WC_Order ? Coinvoy_Payment::from( $order ) : null;
		if ( ! $payment || $order->is_paid() || ! $order->has_status( 'pending' ) ) {
			return $text;
		}
		return __( 'Thank you. Your order has been received and is waiting for your payment.', 'coinvoy-checkout' );
	}
}
