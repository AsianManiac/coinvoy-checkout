<?php
/**
 * Admin: a payment needs a person (underpaid, wrong wallet, wrong coin, forged callback...).
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Payment needs attention email.
 */
class Coinvoy_Email_Admin_Payment_Attention extends Coinvoy_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                    = 'coinvoy_admin_payment_attention';
		$this->title                 = __( 'Coinvoy: payment needs attention', 'coinvoy-checkout' );
		$this->description           = __( 'Sent to you when a payment cannot be accepted automatically: it is short, went to a different wallet, used another coin that could not be valued, arrived twice, or a callback failed the security check.', 'coinvoy-checkout' );
		$this->audience              = 'admin';
		$this->box                   = 'admin';
		$this->default_show_order    = 'no';
		$this->default_show_customer = 'no';
		$this->default_body          = '<p>' . __( 'Order #{order_number} from <strong>{customer_name}</strong> needs your attention: {problem}', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'Received so far: <strong>{amount_received}</strong>. Order total: {order_total}.', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'Open the order to see every transaction and decide what to do: {admin_order_link}', 'coinvoy-checkout' ) . '</p>';
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '[{site_title}] Order #{order_number}: payment needs your attention', 'coinvoy-checkout' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'A payment needs your attention', 'coinvoy-checkout' );
	}
}
