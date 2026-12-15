<?php
/**
 * Customer: reminder for an unpaid order.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Payment reminder email.
 */
class Coinvoy_Email_Customer_Payment_Reminder extends Coinvoy_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id           = 'coinvoy_customer_payment_reminder';
		$this->title        = __( 'Coinvoy: payment reminder', 'coinvoy-checkout' );
		$this->description  = __( 'Sent to the customer once if their order is still unpaid after the delay you choose below. The status with Coinvoy is checked first, so customers who already paid are not reminded.', 'coinvoy-checkout' );
		$this->audience     = 'customer';
		$this->box          = 'instructions';
		$this->default_body = '<p>' . __( 'Hi {customer_first_name},', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'We have not received the payment for your order #{order_number} yet. We will keep it reserved until <strong>{payment_deadline}</strong>; after that it is cancelled automatically.', 'coinvoy-checkout' ) . '</p>'
			. '<p>' . __( 'If you have just paid, thank you: there is nothing more to do. Payments can take a few minutes to confirm.', 'coinvoy-checkout' ) . '</p>';
		parent::__construct();
	}

	/**
	 * Delay setting.
	 *
	 * @return array
	 */
	protected function extra_fields() {
		return array(
			'delay_hours' => array(
				'title'             => __( 'Send after', 'coinvoy-checkout' ),
				'type'              => 'number',
				'description'       => __( 'Hours after the order was placed. Must be shorter than the payment window. Applies to new orders.', 'coinvoy-checkout' ),
				'default'           => '12',
				'css'               => 'width:6em;',
				'custom_attributes' => array(
					'min'  => '0.25',
					'step' => '0.25',
				),
				'desc_tip'          => false,
			),
		);
	}

	/**
	 * Keep the delay sensible.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @return string
	 */
	public function validate_delay_hours_field( $key, $value ) {
		$hours = is_numeric( $value ) ? (float) $value : 12;
		return (string) max( 0.25, min( 720, $hours ) );
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Reminder: order #{order_number} is waiting for your payment', 'coinvoy-checkout' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Your order is still waiting', 'coinvoy-checkout' );
	}
}
