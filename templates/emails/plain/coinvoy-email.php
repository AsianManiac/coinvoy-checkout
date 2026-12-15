<?php
/**
 * Coinvoy email (plain text).
 *
 * Override by copying to yourtheme/woocommerce/emails/plain/coinvoy-email.php.
 *
 * @package CoinvoyCheckout
 *
 * @var WC_Order         $order
 * @var Coinvoy_Payment|null $payment
 * @var array            $view
 * @var string           $email_heading
 * @var string           $body               Plain text.
 * @var string           $box
 * @var bool             $show_order
 * @var bool             $show_customer
 * @var array            $context
 * @var string           $additional_content
 * @var bool             $sent_to_admin
 * @var bool             $plain_text
 * @var Coinvoy_Email        $email
 */

defined( 'ABSPATH' ) || exit;

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
echo esc_html( wp_strip_all_tags( $email_heading ) );
echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

echo esc_html( $body ) . "\n\n";

if ( $box && $payment ) {
	wc_get_template(
		'emails/plain/coinvoy-payment-box.php',
		array(
			'order'         => $order,
			'payment'       => $payment,
			'view'          => $view,
			'box'           => $box,
			'context'       => $context,
			'sent_to_admin' => $sent_to_admin,
			'email'         => $email,
		),
		'',
		COINVOY_PATH . 'templates/'
	);
}

if ( $show_order ) {
	echo "\n----------------------------------------\n\n";
	do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email );
	do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email );
}

if ( $show_customer ) {
	echo "\n----------------------------------------\n\n";
	do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email );
}

if ( $additional_content ) {
	echo "\n----------------------------------------\n\n";
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) );
	echo "\n";
}

echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
