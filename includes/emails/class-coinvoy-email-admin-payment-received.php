<?php
/**
 * Admin: payment confirmed, ready to fulfil.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin payment received email.
 */
class Coinvoy_Email_Admin_Payment_Received extends Coinvoy_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                    = 'coinvoy_admin_payment_received';
		$this->title                 = __( 'Coinvoy: payment received (admin)', 'coinvoy-checkout' );
		$this->description           = __( 'Sent to you when a Coinvoy payment is confirmed and the order is ready to fulfil. With "One email per event" chosen in the Coinvoy settings it replaces WooCommerce\'s "New order" email for Coinvoy orders.', 'coinvoy-checkout' );
		$this->audience              = 'admin';
		$this->box                   = 'admin';
		$this->default_show_customer = 'yes';
		$this->default_body          = '<p>' . __( 'Order #{order_number} from <strong>{customer_name}</strong> has been paid: <strong>{amount_received}</strong> received by {payment_method}.', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'The order is now <strong>{order_status}</strong> and ready to fulfil. The money has already been forwarded to your wallet.', 'coinvoy-checkout' ) . '</p>';
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '[{site_title}] Payment received for order #{order_number}', 'coinvoy-checkout' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Payment received: ready to ship', 'coinvoy-checkout' );
	}
}
