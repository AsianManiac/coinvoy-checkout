<?php
/**
 * Customer: payment arrived but does not cover the order.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Payment incomplete email.
 */
class Coinvoy_Email_Customer_Payment_Incomplete extends Coinvoy_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id           = 'coinvoy_customer_payment_incomplete';
		$this->title        = __( 'Coinvoy: payment incomplete', 'coinvoy-checkout' );
		$this->description  = __( 'Sent to the customer when a confirmed crypto payment is less than the amount due, with the amount still to send. The order is put on hold until the rest arrives.', 'coinvoy-checkout' );
		$this->audience     = 'customer';
		$this->box          = 'remaining';
		$this->default_body = '<p>' . __( 'Hi {customer_first_name},', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'We received <strong>{amount_received}</strong> for order #{order_number}, which is less than the amount due.', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'To complete your order, please send the remaining <strong>{amount_remaining}</strong> to the same address shown below. Your order is confirmed automatically once the full amount has arrived.', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'If you think this is a mistake, just reply to this email.', 'coinvoy-checkout' ) . '</p>';
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Action needed: order #{order_number} is not fully paid', 'coinvoy-checkout' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Your payment is incomplete', 'coinvoy-checkout' );
	}
}
