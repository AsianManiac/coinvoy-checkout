<?php
/**
 * Plugin Name:       Coinvoy Checkout for WooCommerce
 * Plugin URI:        https://github.com/AsianManiac/coinvoy-checkout
 * Update URI:        https://github.com/AsianManiac/coinvoy-checkout
 * Description:       Non-custodial crypto payments: Bitcoin, plus USDT, USDC, ETH and more on Ethereum, BNB Chain, Polygon, Base and Arbitrum, paid straight to your own wallet. Every deposit address is verified on your server; payment updates are signed. Includes editable customer and admin emails.
 * Version:           1.2.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.5
 * WC tested up to:   11.3
 * Author:            Coinvoy
 * License:           GPLv3
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       coinvoy-checkout
 * Domain Path:       /languages
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

define( 'COINVOY_VERSION', '1.2.0' );
define( 'COINVOY_FILE', __FILE__ );
define( 'COINVOY_PATH', plugin_dir_path( __FILE__ ) );
define( 'COINVOY_URL', plugin_dir_url( __FILE__ ) );
define( 'COINVOY_BASENAME', plugin_basename( __FILE__ ) );

// The gateway this plugin talks to. Can also be set in Coinvoy → Settings, or pinned in
// wp-config.php with define( 'COINVOY_API_URL', 'https://…' ) and COINVOY_API_KEY.
if ( ! defined( 'COINVOY_DEFAULT_API_URL' ) ) {
	define( 'COINVOY_DEFAULT_API_URL', 'https://api.coinvoy.example' );
}

// Where new versions are published (GitHub releases with a coinvoy-checkout.zip asset).
if ( ! defined( 'COINVOY_UPDATE_REPO' ) ) {
	define( 'COINVOY_UPDATE_REPO', 'AsianManiac/coinvoy-checkout' );
}

/*
 * Declare compatibility with order tables (HPOS) and the Cart/Checkout blocks.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

require_once COINVOY_PATH . 'includes/class-coinvoy-plugin.php';

register_activation_hook( __FILE__, array( 'Coinvoy_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Coinvoy_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Coinvoy_Plugin', 'boot' ), 11 );
