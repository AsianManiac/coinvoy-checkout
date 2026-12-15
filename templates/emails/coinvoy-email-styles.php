<?php
/**
 * Extra CSS for Coinvoy emails, inlined by WooCommerce. Follows the store's
 * email colours (WooCommerce → Settings → Emails → Email styles).
 *
 * Override by copying to yourtheme/woocommerce/emails/coinvoy-email-styles.php.
 *
 * @package CoinvoyCheckout
 *
 * @var Coinvoy_Email $email
 */

defined( 'ABSPATH' ) || exit;

$coinvoy_base = get_option( 'woocommerce_email_base_color', '#720eec' );
$coinvoy_text = get_option( 'woocommerce_email_text_color', '#3c3c3c' );
$coinvoy_body = get_option( 'woocommerce_email_body_background_color', '#ffffff' );

$coinvoy_base = preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $coinvoy_base ) ? $coinvoy_base : '#720eec';
$coinvoy_text = preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $coinvoy_text ) ? $coinvoy_text : '#3c3c3c';
$coinvoy_body = preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $coinvoy_body ) ? $coinvoy_body : '#ffffff';

// Readable text on the button whatever the brand colour.
$coinvoy_button_text = wc_light_or_dark( $coinvoy_base, '#202020', '#ffffff' );
$coinvoy_tint        = wc_hex_is_light( $coinvoy_body ) ? wc_hex_darker( $coinvoy_body, 4 ) : wc_hex_lighter( $coinvoy_body, 6 );
$coinvoy_line        = wc_hex_is_light( $coinvoy_body ) ? wc_hex_darker( $coinvoy_body, 12 ) : wc_hex_lighter( $coinvoy_body, 18 );
?>
.coinvoy-email-body {
	margin: 0 0 24px;
}
.coinvoy-email-body p {
	margin: 0 0 14px;
}
.coinvoy-box {
	margin: 0 0 32px;
	border: 1px solid <?php echo esc_attr( $coinvoy_line ); ?>;
	border-radius: 8px;
	background-color: <?php echo esc_attr( $coinvoy_tint ); ?>;
}
.coinvoy-box__inner {
	padding: 20px 22px;
}
.coinvoy-box__title {
	margin: 0 0 16px;
	font-size: 18px;
	line-height: 1.3;
	text-align: left;
}
.coinvoy-box__qr {
	margin: 0 0 16px;
	text-align: center;
}
.coinvoy-box__qr img {
	display: inline-block;
	width: 168px;
	height: 168px;
	padding: 8px;
	background-color: #ffffff;
	border: 1px solid <?php echo esc_attr( $coinvoy_line ); ?>;
	border-radius: 6px;
}
.coinvoy-box__amount {
	margin: 0 0 16px;
	font-size: 26px;
	font-weight: bold;
	color: <?php echo esc_attr( $coinvoy_text ); ?>;
}
.coinvoy-box__rows {
	margin: 0 0 14px;
	border-collapse: collapse;
}
.coinvoy-box__rows th,
.coinvoy-box__rows td {
	padding: 8px 0;
	border-bottom: 1px solid <?php echo esc_attr( $coinvoy_line ); ?>;
	vertical-align: top;
	text-align: left;
	color: <?php echo esc_attr( $coinvoy_text ); ?>;
	font-size: 14px;
	line-height: 1.45;
}
.coinvoy-box__rows th {
	width: 38%;
	padding-right: 12px;
	font-weight: normal;
	opacity: 0.8;
}
.coinvoy-box__big {
	font-size: 19px;
	font-weight: bold;
}
.coinvoy-box__mono {
	font-family: Menlo, Consolas, "Courier New", monospace;
	font-size: 13px;
	word-break: break-all;
}
.coinvoy-box__alert {
	color: #b91c1c;
	font-weight: bold;
}
.coinvoy-box__warning {
	margin: 0 0 18px;
	padding: 10px 12px;
	border-left: 3px solid #d97706;
	background-color: #fff7ed;
	color: #7c2d12;
	font-size: 13px;
	line-height: 1.45;
}
.coinvoy-box__cta {
	margin: 0 0 10px;
	text-align: center;
}
.coinvoy-button {
	display: inline-block;
	padding: 12px 26px;
	border-radius: 6px;
	background-color: <?php echo esc_attr( $coinvoy_base ); ?>;
	color: <?php echo esc_attr( $coinvoy_button_text ); ?> !important;
	font-weight: bold;
	font-size: 15px;
	text-decoration: none !important;
}
.coinvoy-box__small {
	margin: 0;
	font-size: 12px;
	text-align: center;
	opacity: 0.75;
}
.coinvoy-email-additional {
	margin-top: 8px;
}
