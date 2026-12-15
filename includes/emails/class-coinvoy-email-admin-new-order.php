<?php
/**
 * Admin: new order placed, waiting for payment.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * New order awaiting payment email.
 */
class Coinvoy_Email_Admin_New_Order extends Coinvoy_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                    = 'coinvoy_admin_new_order';
		$this->title                 = __( 'Coinvoy: new order awaiting payment', 'coinvoy-checkout' );
		$this->description           = __( 'Sent to you when a customer places an order with Coinvoy. WooCommerce only emails you once an order is paid, so this tells you straight away that an order is waiting.', 'coinvoy-checkout' );
		$this->audience              = 'admin';
		$this->box                   = 'admin';
		$this->default_show_customer = 'yes';
		$this->default_body          = '<p>' . __( 'You have a new order from <strong>{customer_name}</strong> ({customer_email}) for <strong>{order_total}</strong>.', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'The customer has been emailed how to pay ({payment_method}: {pay_amount}). The order stays reserved until {payment_deadline}.', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( '<strong>Do not ship yet.</strong> You will get another email the moment the payment is confirmed.', 'coinvoy-checkout' ) . '</p>';
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '[{site_title}] New order #{order_number}: awaiting payment', 'coinvoy-checkout' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'New order: waiting for payment', 'coinvoy-checkout' );
	}
}
