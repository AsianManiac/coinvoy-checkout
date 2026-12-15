<?php
/**
 * Customer: unpaid order cancelled at the end of the payment window.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Order expired email.
 */
class Coinvoy_Email_Customer_Order_Expired extends Coinvoy_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id           = 'coinvoy_customer_order_expired';
		$this->title        = __( 'Coinvoy: unpaid order cancelled', 'coinvoy-checkout' );
		$this->description  = __( 'Sent to the customer when their order is cancelled because no payment arrived within the payment window. Tells them not to use the old address any more.', 'coinvoy-checkout' );
		$this->audience     = 'customer';
		$this->box          = 'none';
		$this->default_body = '<p>' . __( 'Hi {customer_first_name},', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'We did not receive a payment for order #{order_number} in time, so it has been cancelled and the items released.', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( '<strong>Please do not send any payment to the old address.</strong> If you would still like these items, you are welcome to place a new order at {site_url}.', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'If you did pay, reply to this email with your order number and we will sort it out.', 'coinvoy-checkout' ) . '</p>';
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Order #{order_number} was cancelled: no payment received', 'coinvoy-checkout' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Your order was cancelled', 'coinvoy-checkout' );
	}
}
