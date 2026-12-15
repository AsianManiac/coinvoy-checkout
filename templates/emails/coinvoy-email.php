<?php
/**
 * Coinvoy email (HTML). Used by every Coinvoy email; uses your store's email header and footer.
 *
 * Override by copying to yourtheme/woocommerce/emails/coinvoy-email.php.
 *
 * @package CoinvoyCheckout
 *
 * @var WC_Order         $order
 * @var Coinvoy_Payment|null $payment
 * @var array            $view
 * @var string           $email_heading
 * @var string           $body               Safe HTML (kses-filtered, merge tags escaped).
 * @var string           $box                instructions | remaining | receipt | admin | ''.
 * @var bool             $show_order
 * @var bool             $show_customer
 * @var array            $context
 * @var string           $additional_content
 * @var bool             $sent_to_admin
 * @var bool             $plain_text
 * @var Coinvoy_Email        $email
 */

defined( 'ABSPATH' ) || exit;

/*
 * @hooked WC_Emails::email_header() Output the email header.
 */
do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<div class="coinvoy-email-body">
	<?php echo wp_kses_post( $body ); ?>
</div>

<?php
if ( $box && $payment ) {
	wc_get_template(
		'emails/coinvoy-payment-box.php',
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
	/*
	 * @hooked WC_Emails::order_details() Shows the order details table.
	 * @hooked WC_Structured_Data::generate_order_data() Generates structured data.
	 * @hooked WC_Structured_Data::output_structured_data() Outputs structured data.
	 */
	do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email );

	/*
	 * @hooked WC_Emails::order_meta() Shows order meta data.
	 */
	do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email );
}

if ( $show_customer ) {
	/*
	 * @hooked WC_Emails::customer_details() Shows customer details
	 * @hooked WC_Emails::email_address() Shows email address
	 */
	do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email );
}

if ( $additional_content ) {
	echo '<div class="coinvoy-email-additional">' . wp_kses_post( wpautop( wptexturize( $additional_content ) ) ) . '</div>';
}

/*
 * @hooked WC_Emails::email_footer() Output the email footer.
 */
do_action( 'woocommerce_email_footer', $email );
