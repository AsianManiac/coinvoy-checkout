<?php
/**
 * Customer: payment seen on the blockchain, waiting for confirmation.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Payment detected email.
 */
class Coinvoy_Email_Customer_Payment_Detected extends Coinvoy_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'coinvoy_customer_payment_detected';
		$this->title              = __( 'Coinvoy: payment detected', 'coinvoy-checkout' );
		$this->description        = __( 'Sent to the customer (crypto only) as soon as their transaction is seen on the blockchain, before it is confirmed. Switch it off if you only want the receipt.', 'coinvoy-checkout' );
		$this->audience           = 'customer';
		$this->box                = 'none';
		$this->default_show_order = 'no';
		$this->default_body       = '<p>' . __( 'Hi {customer_first_name},', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'Good news: we can see your payment of <strong>{amount_received}</strong> for order #{order_number} on the blockchain.', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'It is now waiting for network confirmation, which usually takes a few minutes. We will email you again as soon as it is confirmed. You do not need to do anything else.', 'coinvoy-checkout' ) . '</p>';
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'We can see your payment for order #{order_number}', 'coinvoy-checkout' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Your payment is on its way', 'coinvoy-checkout' );
	}
}
