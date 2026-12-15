<?php
/**
 * Customer: how to pay (sent when the order is placed, and for each new address).
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Payment instructions email.
 */
class Coinvoy_Email_Customer_Payment_Instructions extends Coinvoy_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id           = 'coinvoy_customer_payment_instructions';
		$this->title        = __( 'Coinvoy: payment instructions', 'coinvoy-checkout' );
		$this->description  = __( 'Sent to the customer when they place an order with Coinvoy, with the QR code, amount and address. WooCommerce sends nothing for orders waiting for payment, so without this the customer has no copy of where to pay.', 'coinvoy-checkout' );
		$this->audience     = 'customer';
		$this->box          = 'instructions';
		$this->default_body = '<p>' . __( 'Hi {customer_first_name},', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'Thank you for your order with {site_title}. We are holding it for you until your payment arrives.', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'Please complete your payment using the details below before <strong>{payment_deadline}</strong>. As soon as it reaches us your order is confirmed automatically and we will email you, so there is no need to send us proof of payment.', 'coinvoy-checkout' ) . '</p>';
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Complete your payment for order #{order_number}', 'coinvoy-checkout' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Almost done: complete your payment', 'coinvoy-checkout' );
	}
}
