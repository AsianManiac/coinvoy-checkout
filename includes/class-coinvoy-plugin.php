<?php
/**
 * Plugin bootstrap.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads every part of the plugin once WooCommerce is available.
 */
final class Coinvoy_Plugin {

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Entry point, on plugins_loaded.
	 */
	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		load_plugin_textdomain( 'coinvoy-checkout', false, dirname( COINVOY_BASENAME ) . '/languages' );

		// Updates from GitHub releases (works even while WooCommerce is inactive).
		require_once COINVOY_PATH . 'includes/class-coinvoy-updater.php';
		Coinvoy_Updater::init();

		if ( ! class_exists( 'WooCommerce' ) || ! class_exists( 'WC_Payment_Gateway' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'missing_woocommerce_notice' ) );
			return;
		}

		self::includes();

		Coinvoy_Settings::init();
		Coinvoy_Callbacks::init();
		Coinvoy_Scheduler::init();
		Coinvoy_Checkout::init();
		Coinvoy_Emails::init();
		Coinvoy_Blocks::init();

		if ( is_admin() ) {
			Coinvoy_Admin::init();
			Coinvoy_Order_Admin::init();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once COINVOY_PATH . 'includes/class-coinvoy-cli.php';
			WP_CLI::add_command( 'coinvoy', 'Coinvoy_CLI' );
		}

		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'register_gateways' ) );
		add_filter( 'plugin_action_links_' . COINVOY_BASENAME, array( __CLASS__, 'action_links' ) );

		/**
		 * Fires once Coinvoy Checkout has loaded.
		 */
		do_action( 'coinvoy_loaded' );
	}

	/**
	 * Load the class files.
	 */
	private static function includes() {
		$files = array(
			'lib/class-coinvoy-keccak.php',
			'lib/class-coinvoy-bitcoin.php',
			'class-coinvoy-logger.php',
			'class-coinvoy-settings.php',
			'class-coinvoy-evm.php',
			'class-coinvoy-api.php',
			'class-coinvoy-coins.php',
			'class-coinvoy-signature.php',
			'class-coinvoy-payment.php',
			'class-coinvoy-processor.php',
			'class-coinvoy-callbacks.php',
			'class-coinvoy-scheduler.php',
			'class-coinvoy-checkout.php',
			'gateways/abstract-class-coinvoy-gateway.php',
			'gateways/class-coinvoy-gateway-crypto.php',
			'blocks/class-coinvoy-blocks.php',
			'emails/class-coinvoy-emails.php',
			'admin/class-coinvoy-admin.php',
			'admin/class-coinvoy-order-admin.php',
		);

		foreach ( $files as $file ) {
			require_once COINVOY_PATH . 'includes/' . $file;
		}
	}

	/**
	 * Add the gateway to WooCommerce.
	 *
	 * @param string[] $gateways Gateway class names.
	 * @return string[]
	 */
	public static function register_gateways( $gateways ) {
		$gateways[] = 'Coinvoy_Gateway_Crypto';
		return $gateways;
	}

	/**
	 * Links under the plugin name on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		$own = array(
			'<a href="' . esc_url( Coinvoy_Admin::page_url() ) . '">' . esc_html__( 'Settings', 'coinvoy-checkout' ) . '</a>',
			'<a href="' . esc_url( Coinvoy_Admin::page_url( 'emails' ) ) . '">' . esc_html__( 'Emails', 'coinvoy-checkout' ) . '</a>',
		);
		return array_merge( $own, $links );
	}

	/**
	 * Shown when WooCommerce is not active.
	 */
	public static function missing_woocommerce_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Coinvoy Checkout needs WooCommerce. Please install and activate WooCommerce.', 'coinvoy-checkout' ) . '</p></div>';
	}

	/**
	 * Activation: store defaults, nothing else. Never overwrites saved settings.
	 */
	public static function activate() {
		if ( false === get_option( 'coinvoy_settings', false ) ) {
			add_option( 'coinvoy_settings', array(), '', 'yes' );
		}
		update_option( 'coinvoy_version', COINVOY_VERSION );
	}

	/**
	 * Deactivation: stop our scheduled work. Orders and settings stay.
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			// An empty hook with a group cancels everything in that group.
			as_unschedule_all_actions( '', array(), 'coinvoy-checkout' );
		}
	}
}
