<?php
/**
 * Customer: payment confirmed, order confirmed.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Payment received email.
 */
class Coinvoy_Email_Customer_Payment_Received extends Coinvoy_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id           = 'coinvoy_customer_payment_received';
		$this->title        = __( 'Coinvoy: payment received', 'coinvoy-checkout' );
		$this->description  = __( 'Sent to the customer when their payment is confirmed, with a receipt and the order details. With "One email per event" chosen in the Coinvoy settings it replaces WooCommerce\'s "Processing order" email for Coinvoy orders.', 'coinvoy-checkout' );
		$this->audience     = 'customer';
		$this->box          = 'receipt';
		$this->default_body = '<p>' . __( 'Hi {customer_first_name},', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'Thank you! We have received your payment of <strong>{amount_received}</strong> for order #{order_number}.', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'Your order is confirmed and we are getting it ready. We will let you know when it is on its way.', 'coinvoy-checkout' ) . '</p>';
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Payment received: order #{order_number} is confirmed', 'coinvoy-checkout' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Thank you for your payment', 'coinvoy-checkout' );
	}
}
