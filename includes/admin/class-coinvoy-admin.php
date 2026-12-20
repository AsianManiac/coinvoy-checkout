<?php
/**
 * WooCommerce → Coinvoy: shared settings, email overview and status.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * The plugin's admin page and admin assets.
 */
final class Coinvoy_Admin {

	const SLUG = 'coinvoy-settings';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_coinvoy_save_emails', array( __CLASS__, 'save_emails' ) );
		add_action( 'admin_post_coinvoy_tools', array( __CLASS__, 'tools' ) );
		add_action( 'wp_ajax_coinvoy_test_connection', array( __CLASS__, 'ajax_test_connection' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
	}

	/**
	 * URL of a tab.
	 *
	 * @param string $tab settings | emails | status.
	 * @return string
	 */
	public static function page_url( $tab = 'settings' ) {
		return admin_url( 'admin.php?page=' . self::SLUG . ( 'settings' === $tab ? '' : '&tab=' . $tab ) );
	}

	/**
	 * URL of a gateway's settings.
	 *
	 * @param string $id Gateway id.
	 * @return string
	 */
	public static function gateway_url( $id ) {
		return admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . $id );
	}

	/**
	 * URL of an email's settings.
	 *
	 * @param Coinvoy_Email $email Email.
	 * @return string
	 */
	public static function email_url( $email ) {
		return admin_url( 'admin.php?page=wc-settings&tab=email&section=' . strtolower( get_class( $email ) ) );
	}

	/**
	 * Menu entry under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Coinvoy', 'coinvoy-checkout' ),
			__( 'Coinvoy', 'coinvoy-checkout' ),
			'manage_woocommerce',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Settings API registration.
	 */
	public static function register_settings() {
		register_setting(
			'coinvoy_settings_group',
			Coinvoy_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Coinvoy_Settings', 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Admin CSS/JS where needed.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		wp_register_style( 'coinvoy-admin', COINVOY_URL . 'assets/css/admin.css', array(), Coinvoy_Checkout::asset_version( 'assets/css/admin.css' ) );
		wp_register_script( 'coinvoy-admin', COINVOY_URL . 'assets/js/admin.js', array( 'jquery' ), Coinvoy_Checkout::asset_version( 'assets/js/admin.js' ), true );
		wp_register_script( 'coinvoy-admin-emails', COINVOY_URL . 'assets/js/admin-emails.js', array( 'jquery' ), Coinvoy_Checkout::asset_version( 'assets/js/admin-emails.js' ), true );

		wp_localize_script(
			'coinvoy-admin',
			'coinvoyAdmin',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'coinvoy_admin' ),
				'i18n'  => array(
					'testing'   => __( 'Testing…', 'coinvoy-checkout' ),
					'checking'  => __( 'Checking…', 'coinvoy-checkout' ),
					/* translators: %d: number of coins */
					'shown'     => __( '%1$d of %2$d coins shown · %3$d accepted', 'coinvoy-checkout' ),
				),
			)
		);
		wp_localize_script(
			'coinvoy-admin-emails',
			'coinvoyEmails',
			array(
				'resetConfirm' => __( 'Replace the email body with the default text? Your current text will be lost when you save.', 'coinvoy-checkout' ),
			)
		);

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- screen detection.
		$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		// phpcs:enable

		$ours = self::SLUG === $page
			|| ( 'wc-settings' === $page && 'checkout' === $tab && in_array( $section, array( Coinvoy_Payment::CRYPTO, 'coinvoy_gateway_crypto' ), true ) )
			|| ( 'wc-settings' === $page && 'email' === $tab && 0 === strpos( $section, 'coinvoy_email_' ) );

		if ( $ours ) {
			wp_enqueue_style( 'coinvoy-admin' );
			wp_enqueue_script( 'coinvoy-admin' );
		}
		if ( 'wc-settings' === $page && 'email' === $tab && 0 === strpos( $section, 'coinvoy_email_' ) ) {
			wp_enqueue_script( 'coinvoy-admin-emails' );
		}
	}

	/**
	 * Page output.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';
		$tabs = array(
			'settings' => __( 'Settings', 'coinvoy-checkout' ),
			'emails'   => __( 'Emails', 'coinvoy-checkout' ),
			'status'   => __( 'Status & tools', 'coinvoy-checkout' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'settings';
		}
		?>
		<div class="wrap coinvoy-wrap">
			<h1 class="coinvoy-title">
				<img src="<?php echo esc_url( COINVOY_URL . 'assets/img/crypto.svg' ); ?>" alt="" width="28" height="28" />
				<?php esc_html_e( 'Coinvoy Checkout', 'coinvoy-checkout' ); ?>
			</h1>
			<p class="coinvoy-lede"><?php esc_html_e( 'Crypto payments paid straight to your own wallets (non-custodial), with emails for every step of the payment.', 'coinvoy-checkout' ); ?></p>

			<nav class="nav-tab-wrapper woo-nav-tab-wrapper">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="<?php echo esc_url( self::page_url( $key ) ); ?>" class="nav-tab <?php echo $tab === $key ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php
			settings_errors();
			if ( 'emails' === $tab ) {
				self::render_emails();
			} elseif ( 'status' === $tab ) {
				self::render_status();
			} else {
				self::render_settings();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Settings tab.
	 */
	private static function render_settings() {
		$s        = Coinvoy_Settings::all();
		$name     = Coinvoy_Settings::OPTION;
		$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		$crypto   = isset( $gateways[ Coinvoy_Payment::CRYPTO ] ) ? $gateways[ Coinvoy_Payment::CRYPTO ] : null;
		$coins    = $crypto instanceof Coinvoy_Gateway_Crypto ? count( $crypto->enabled_coins() ) : 0;
		$locked   = array(
			'api_url' => defined( 'COINVOY_API_URL' ),
			'api_key' => defined( 'COINVOY_API_KEY' ),
		);
		?>
		<h2><?php esc_html_e( 'Payment method', 'coinvoy-checkout' ); ?></h2>
		<div class="coinvoy-cards">
			<?php
			self::method_card(
				$crypto,
				__( 'Crypto', 'coinvoy-checkout' ),
				$coins
					/* translators: %d: number of coins */
					? sprintf( _n( '%d coin accepted', '%d coins accepted', $coins, 'coinvoy-checkout' ), $coins )
					: __( 'Add your payout wallet to start', 'coinvoy-checkout' ),
				$coins > 0
			);
			?>
		</div>

		<form method="post" action="options.php" class="coinvoy-form">
			<?php settings_fields( 'coinvoy_settings_group' ); ?>

			<h2><?php esc_html_e( 'Payment window', 'coinvoy-checkout' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="coinvoy-window"><?php esc_html_e( 'Keep unpaid orders open for', 'coinvoy-checkout' ); ?></label></th>
					<td>
						<input id="coinvoy-window" type="number" min="1" max="168" step="1" name="<?php echo esc_attr( $name ); ?>[payment_window]" value="<?php echo esc_attr( $s['payment_window'] ); ?>" class="small-text" /> <?php esc_html_e( 'hours', 'coinvoy-checkout' ); ?>
						<p class="description"><?php esc_html_e( 'Shown to the customer as the deadline (up to 168 hours). Money sent after it still reaches your wallet; the order is flagged for you to review.', 'coinvoy-checkout' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'When the window ends', 'coinvoy-checkout' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[cancel_unpaid]" value="yes" <?php checked( 'yes', $s['cancel_unpaid'] ); ?> /> <?php esc_html_e( 'Cancel the unpaid order, restock its items and email the customer', 'coinvoy-checkout' ); ?></label>
						<p class="description"><?php esc_html_e( 'Orders with a payment on its way get six more hours first. Partly paid orders are never cancelled automatically.', 'coinvoy-checkout' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Missed-callback checks', 'coinvoy-checkout' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[status_checks]" value="yes" <?php checked( 'yes', $s['status_checks'] ); ?> /> <?php esc_html_e( 'Ask Coinvoy about unpaid orders a few times, and let customers press "I have paid — check now"', 'coinvoy-checkout' ); ?></label>
						<p class="description"><?php esc_html_e( 'A safety net if a callback never reaches your site (firewall, downtime). Callbacks remain the main way payments are confirmed.', 'coinvoy-checkout' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Who pays the fees', 'coinvoy-checkout' ); ?></th>
					<td>
						<fieldset>
							<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[fees_paid_by]" value="merchant" <?php checked( 'merchant', $s['fees_paid_by'] ); ?> /> <?php esc_html_e( 'I do: the customer pays the order total, the service and network fees come out of it', 'coinvoy-checkout' ); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[fees_paid_by]" value="customer" <?php checked( 'customer', $s['fees_paid_by'] ); ?> /> <?php esc_html_e( 'The customer: the fees are added on top so you receive the full order total', 'coinvoy-checkout' ); ?></label>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Either way the money goes straight to your wallets; nothing is held in between.', 'coinvoy-checkout' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="coinvoy-tolerance"><?php esc_html_e( 'Underpayment allowed', 'coinvoy-checkout' ); ?></label></th>
					<td>
						<input id="coinvoy-tolerance" type="number" min="0" max="10" step="0.1" name="<?php echo esc_attr( $name ); ?>[tolerance]" value="<?php echo esc_attr( $s['tolerance'] ); ?>" class="small-text" /> %
						<p class="description"><?php esc_html_e( 'A payment this much short still counts as paid (wallets and exchanges sometimes round down). 0.5% is a sensible default.', 'coinvoy-checkout' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Emails', 'coinvoy-checkout' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'When a payment is confirmed', 'coinvoy-checkout' ); ?></th>
					<td>
						<fieldset>
							<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[email_mode]" value="replace" <?php checked( 'replace', $s['email_mode'] ); ?> /> <strong><?php esc_html_e( 'One email per event (recommended)', 'coinvoy-checkout' ); ?></strong> — <?php esc_html_e( 'the Coinvoy "payment received" emails replace WooCommerce\'s "Processing order" and "New order" emails for Coinvoy orders, so nobody gets two emails about the same payment.', 'coinvoy-checkout' ); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[email_mode]" value="both" <?php checked( 'both', $s['email_mode'] ); ?> /> <?php esc_html_e( 'Send both the Coinvoy emails and WooCommerce\'s own', 'coinvoy-checkout' ); ?></label>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Only switched-on Coinvoy emails replace anything: switch one off and WooCommerce\'s email goes out as usual.', 'coinvoy-checkout' ); ?></p>
					</td>
				</tr>
				<?php if ( class_exists( '\Automattic\WooCommerce\Internal\Email\EmailLogger' ) ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>[email_order_notes]" value="<?php echo esc_attr( $s['email_order_notes'] ); ?>" />
				<?php else : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Order notes', 'coinvoy-checkout' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[email_order_notes]" value="yes" <?php checked( 'yes', $s['email_order_notes'] ); ?> /> <?php esc_html_e( 'Add a note to the order each time a Coinvoy email is sent', 'coinvoy-checkout' ); ?></label></td>
				</tr>
				<?php endif; ?>
			</table>
			<p><a class="button" href="<?php echo esc_url( self::page_url( 'emails' ) ); ?>"><?php esc_html_e( 'Edit the email texts', 'coinvoy-checkout' ); ?></a></p>

			<h2><?php esc_html_e( 'Connection', 'coinvoy-checkout' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="coinvoy-api"><?php esc_html_e( 'Gateway URL', 'coinvoy-checkout' ); ?> <span class="coinvoy-muted">(<?php esc_html_e( 'optional', 'coinvoy-checkout' ); ?>)</span></label></th>
					<td>
						<input id="coinvoy-api" type="url" class="regular-text code" name="<?php echo esc_attr( $name ); ?>[api_url]" value="<?php echo esc_attr( $s['api_url'] ); ?>" placeholder="<?php echo esc_attr( COINVOY_DEFAULT_API_URL ); ?>" spellcheck="false" <?php disabled( $locked['api_url'] ); ?> />
						<button type="button" class="button" data-coinvoy-test-connection><?php esc_html_e( 'Test connection', 'coinvoy-checkout' ); ?></button>
						<span data-coinvoy-conn-result></span>
						<p class="description">
							<?php
							echo $locked['api_url']
								? esc_html__( 'Set by COINVOY_API_URL in wp-config.php.', 'coinvoy-checkout' )
								: sprintf(
									/* translators: %s: default gateway address */
									esc_html__( 'Nothing to set up: when this is empty the plugin uses %s. Change it only if you run your own gateway or were given a dedicated address. Must be https (http is allowed for local test sites). Your callback URL is set automatically.', 'coinvoy-checkout' ),
									'<code>' . esc_html( COINVOY_DEFAULT_API_URL ) . '</code>'
								);
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="coinvoy-key"><?php esc_html_e( 'API key', 'coinvoy-checkout' ); ?> <span class="coinvoy-muted">(<?php esc_html_e( 'optional', 'coinvoy-checkout' ); ?>)</span></label></th>
					<td>
						<input id="coinvoy-key" type="text" autocomplete="off" class="regular-text code" name="<?php echo esc_attr( $name ); ?>[api_key]" value="<?php echo esc_attr( '' !== $s['api_key'] ? substr( $s['api_key'], 0, 8 ) . str_repeat( '•', 16 ) : '' ); ?>" placeholder="ck_live_…" spellcheck="false" <?php disabled( $locked['api_key'] ); ?> />
						<?php if ( '' !== $s['api_key'] && ! $locked['api_key'] ) : ?>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[api_key_clear]" value="1" /> <?php esc_html_e( 'Remove the key', 'coinvoy-checkout' ); ?></label>
						<?php endif; ?>
						<p class="description">
							<?php
							echo $locked['api_key']
								? esc_html__( 'Set by COINVOY_API_KEY in wp-config.php.', 'coinvoy-checkout' )
								: esc_html__( 'Not needed for USDT, USDC, ETH and the other EVM coins: without a key the gateway\'s standard fee applies. Needed for Bitcoin (its fee is billed to your account), and gives you your own fee terms, limits and payment history. Create one in your gateway dashboard under Connect.', 'coinvoy-checkout' );
							?>
						</p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Advanced', 'coinvoy-checkout' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Debug log', 'coinvoy-checkout' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[debug_log]" value="yes" <?php checked( 'yes', $s['debug_log'] ); ?> /> <?php esc_html_e( 'Log every API call and callback', 'coinvoy-checkout' ); ?></label>
						<p class="description">
							<?php
							printf(
								/* translators: %s: link to WooCommerce logs */
								esc_html__( 'Errors are always logged. Logs are in %s (source "coinvoy-checkout"). Secrets are never written.', 'coinvoy-checkout' ),
								'<a href="' . esc_url( admin_url( 'admin.php?page=wc-status&tab=logs&source=coinvoy-checkout' ) ) . '">' . esc_html__( 'WooCommerce → Status → Logs', 'coinvoy-checkout' ) . '</a>'
							);
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Uninstall', 'coinvoy-checkout' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[delete_on_uninstall]" value="yes" <?php checked( 'yes', $s['delete_on_uninstall'] ); ?> /> <?php esc_html_e( 'Delete Coinvoy settings and email texts when the plugin is deleted (orders and their payment records are always kept)', 'coinvoy-checkout' ); ?></label></td>
				</tr>
			</table>

			<?php submit_button(); ?>
		</form>
		<?php
	}

	/**
	 * One payment-method card.
	 *
	 * @param Coinvoy_Gateway|null $gateway Gateway.
	 * @param string           $label   Label.
	 * @param string           $detail  Detail line.
	 * @param bool             $ready   Set up.
	 */
	private static function method_card( $gateway, $label, $detail, $ready ) {
		if ( ! $gateway ) {
			return;
		}
		$on = 'yes' === $gateway->enabled;
		?>
		<div class="coinvoy-card">
			<img src="<?php echo esc_url( $gateway->icon ); ?>" alt="" width="36" height="36" />
			<div class="coinvoy-card__text">
				<strong><?php echo esc_html( $label ); ?></strong>
				<span class="coinvoy-badge coinvoy-badge--<?php echo $on && $ready ? 'ok' : ( $on ? 'warn' : 'off' ); ?>">
					<?php echo esc_html( $on ? ( $ready ? __( 'Live at checkout', 'coinvoy-checkout' ) : __( 'Enabled, not ready', 'coinvoy-checkout' ) ) : __( 'Off', 'coinvoy-checkout' ) ); ?>
				</span>
				<span class="coinvoy-muted"><?php echo esc_html( $detail ); ?></span>
			</div>
			<a class="button" href="<?php echo esc_url( self::gateway_url( $gateway->id ) ); ?>"><?php esc_html_e( 'Set up', 'coinvoy-checkout' ); ?></a>
		</div>
		<?php
	}

	/**
	 * Emails tab.
	 */
	private static function render_emails() {
		$emails   = Coinvoy_Emails::all();
		$customer = array_filter(
			$emails,
			static function ( $e ) {
				return $e->is_customer_email();
			}
		);
		$admin    = array_filter(
			$emails,
			static function ( $e ) {
				return ! $e->is_customer_email();
			}
		);
		?>
		<p class="coinvoy-lede"><?php esc_html_e( 'Every Coinvoy email is a normal WooCommerce email: open one to change its subject, heading and text (with merge tags), see a live preview and send yourself a test. Emails use your store\'s email design (WooCommerce → Settings → Emails).', 'coinvoy-checkout' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="coinvoy_save_emails" />
			<?php wp_nonce_field( 'coinvoy_save_emails' ); ?>
			<?php
			self::email_table( __( 'Sent to customers', 'coinvoy-checkout' ), $customer );
			self::email_table( __( 'Sent to you', 'coinvoy-checkout' ), $admin );
			submit_button( __( 'Save which emails are sent', 'coinvoy-checkout' ) );
			?>
		</form>
		<?php
	}

	/**
	 * A table of emails.
	 *
	 * @param string      $title  Heading.
	 * @param Coinvoy_Email[] $emails Emails.
	 */
	private static function email_table( $title, $emails ) {
		?>
		<h2><?php echo esc_html( $title ); ?></h2>
		<table class="widefat striped coinvoy-email-table">
			<thead>
				<tr>
					<th class="coinvoy-col-on"><?php esc_html_e( 'On', 'coinvoy-checkout' ); ?></th>
					<th><?php esc_html_e( 'Email', 'coinvoy-checkout' ); ?></th>
					<th><?php esc_html_e( 'Subject', 'coinvoy-checkout' ); ?></th>
					<th><?php esc_html_e( 'Recipient', 'coinvoy-checkout' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $emails as $email ) : ?>
				<tr>
					<td class="coinvoy-col-on">
						<input type="hidden" name="coinvoy_email[<?php echo esc_attr( $email->id ); ?>]" value="no" />
						<input type="checkbox" name="coinvoy_email[<?php echo esc_attr( $email->id ); ?>]" value="yes" <?php checked( $email->is_enabled() ); ?> aria-label="<?php echo esc_attr( $email->get_title() ); ?>" />
					</td>
					<td>
						<strong><a href="<?php echo esc_url( self::email_url( $email ) ); ?>"><?php echo esc_html( preg_replace( '/^Coinvoy:\s*/', '', $email->get_title() ) ); ?></a></strong>
						<p class="coinvoy-muted"><?php echo esc_html( $email->get_description() ); ?></p>
					</td>
					<td class="coinvoy-subject"><?php echo esc_html( $email->get_option( 'subject', $email->get_default_subject() ) ); ?></td>
					<td><?php echo esc_html( $email->is_customer_email() ? __( 'Customer', 'coinvoy-checkout' ) : $email->get_recipient() ); ?></td>
					<td><a class="button" href="<?php echo esc_url( self::email_url( $email ) ); ?>"><?php esc_html_e( 'Edit & preview', 'coinvoy-checkout' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Save the on/off switches of the emails tab.
	 */
	public static function save_emails() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'coinvoy-checkout' ) );
		}
		check_admin_referer( 'coinvoy_save_emails' );

		$posted = isset( $_POST['coinvoy_email'] ) && is_array( $_POST['coinvoy_email'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['coinvoy_email'] ) ) : array();
		foreach ( Coinvoy_Emails::all() as $email ) {
			if ( ! isset( $posted[ $email->id ] ) ) {
				continue;
			}
			$key      = $email->get_option_key();
			$settings = get_option( $key, array() );
			$settings = is_array( $settings ) ? $settings : array();

			$settings['enabled'] = 'yes' === $posted[ $email->id ] ? 'yes' : 'no';
			update_option( $key, $settings );
		}

		add_settings_error( 'coinvoy', 'saved', __( 'Email settings saved.', 'coinvoy-checkout' ), 'success' );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', self::page_url( 'emails' ) ) );
		exit;
	}

	/**
	 * Status tab.
	 */
	private static function render_status() {
		$callback = Coinvoy_Payment::callback_url();
		$sodium   = function_exists( 'sodium_crypto_sign_verify_detached' ) || class_exists( 'ParagonIE_Sodium_Compat' );
		$host     = wp_parse_url( home_url(), PHP_URL_HOST );
		$local    = self::is_local_host( $host );
		$last     = (int) get_option( 'coinvoy_last_callback', 0 );
		$reached  = $last > time() - WEEK_IN_SECONDS; // A verified callback arrived recently.
		$pending  = function_exists( 'as_get_scheduled_actions' )
			? count( as_get_scheduled_actions( array( 'group' => Coinvoy_Scheduler::GROUP, 'status' => 'pending', 'per_page' => 200 ), 'ids' ) )
			: 0;

		$checks = array(
			array(
				'label' => __( 'Public HTTPS address', 'coinvoy-checkout' ),
				'ok'    => ! $local && 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ),
				'warn'  => ! $local || $reached,
				'text'  => $local && $reached
					? __( 'This site runs on a local address. Callbacks reach it from your local gateway, which is fine for testing; a live store needs a public HTTPS address.', 'coinvoy-checkout' )
					: ( $local ? __( 'This site runs on a local address Coinvoy cannot reach, so payments are not confirmed by callback. Use "check now" on the payment page or "Check payment status" on the order, or test on a public site.', 'coinvoy-checkout' )
					: ( 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ) ? __( 'Callbacks can reach this site.', 'coinvoy-checkout' ) : __( 'The site is not on HTTPS. Coinvoy callbacks work best on HTTPS.', 'coinvoy-checkout' ) ) ),
			),
			array(
				'label' => __( 'Callback URL', 'coinvoy-checkout' ),
				'ok'    => true,
				'text'  => $callback,
				'code'  => true,
			),
			array(
				'label' => __( 'Last callback received', 'coinvoy-checkout' ),
				'ok'    => $last > 0,
				'warn'  => true,
				'text'  => $last ? Coinvoy_Payment::format_time( $last ) : __( 'None yet.', 'coinvoy-checkout' ),
			),
			array(
				'label' => __( 'Signature check (Ed25519)', 'coinvoy-checkout' ),
				'ok'    => $sodium,
				'text'  => $sodium ? __( 'Available. Every callback is verified against the gateway\'s published signing keys before anything is changed.', 'coinvoy-checkout' ) : __( 'Sodium is missing: callbacks cannot be verified and will be rejected. Ask your host to enable the PHP sodium extension.', 'coinvoy-checkout' ),
			),
			array(
				'label' => __( 'Bitcoin support (GMP)', 'coinvoy-checkout' ),
				'ok'    => Coinvoy_Bitcoin::supported(),
				'warn'  => true,
				'text'  => Coinvoy_Bitcoin::supported()
					? __( 'Available. Bitcoin deposit addresses are re-derived from your wallet key on this server before a customer sees them.', 'coinvoy-checkout' )
					: __( 'The PHP GMP extension is missing, so Bitcoin is hidden at checkout. Other coins work. Ask your host to enable GMP to accept Bitcoin.', 'coinvoy-checkout' ),
			),
			array(
				'label' => __( 'Scheduled jobs', 'coinvoy-checkout' ),
				'ok'    => function_exists( 'as_schedule_single_action' ),
				'text'  => sprintf(
					/* translators: %d: number of jobs */
					_n( '%d pending job (reminders, expiry, status checks).', '%d pending jobs (reminders, expiry, status checks).', $pending, 'coinvoy-checkout' ),
					$pending
				),
				'link'  => admin_url( 'admin.php?page=wc-status&tab=action-scheduler&s=coinvoy_&status=pending' ),
			),
			array(
				'label' => __( 'Email delivery', 'coinvoy-checkout' ),
				'ok'    => self::has_smtp_plugin(),
				'warn'  => true,
				'text'  => self::has_smtp_plugin()
					? __( 'An SMTP/email delivery plugin is active.', 'coinvoy-checkout' )
					: __( 'WordPress sends with PHP mail(), which often lands in spam or is blocked by hosts. An SMTP plugin (WP Mail SMTP, FluentSMTP, Post SMTP…) makes payment emails arrive reliably.', 'coinvoy-checkout' ),
			),
		);
		?>
		<h2><?php esc_html_e( 'Status', 'coinvoy-checkout' ); ?></h2>
		<table class="widefat striped coinvoy-status">
			<tbody>
			<?php foreach ( $checks as $check ) : ?>
				<?php $state = $check['ok'] ? 'ok' : ( ! empty( $check['warn'] ) ? 'warn' : 'bad' ); ?>
				<tr>
					<th scope="row"><span class="coinvoy-dot coinvoy-dot--<?php echo esc_attr( $state ); ?>" aria-hidden="true"></span> <?php echo esc_html( $check['label'] ); ?></th>
					<td>
						<?php if ( ! empty( $check['code'] ) ) : ?>
							<code><?php echo esc_html( $check['text'] ); ?></code>
						<?php else : ?>
							<?php echo esc_html( $check['text'] ); ?>
						<?php endif; ?>
						<?php if ( ! empty( $check['link'] ) ) : ?>
							<a href="<?php echo esc_url( $check['link'] ); ?>"><?php esc_html_e( 'View', 'coinvoy-checkout' ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
				<tr>
					<th scope="row"><span class="coinvoy-dot coinvoy-dot--idle" aria-hidden="true" data-coinvoy-conn-dot></span> <?php esc_html_e( 'Coinvoy API', 'coinvoy-checkout' ); ?></th>
					<td>
						<code><?php echo esc_html( Coinvoy_Api::base() ); ?></code>
						<button type="button" class="button button-small" data-coinvoy-test-connection><?php esc_html_e( 'Test connection', 'coinvoy-checkout' ); ?></button>
						<span data-coinvoy-conn-result></span>
					</td>
				</tr>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Tools', 'coinvoy-checkout' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="coinvoy-tools">
			<input type="hidden" name="action" value="coinvoy_tools" />
			<?php wp_nonce_field( 'coinvoy_tools' ); ?>
			<p>
				<button class="button" name="tool" value="refresh_coins"><?php esc_html_e( 'Refresh the coin list and signing keys', 'coinvoy-checkout' ); ?></button>
				<span class="description"><?php esc_html_e( 'They refresh by themselves (coins every 10 minutes, keys every hour).', 'coinvoy-checkout' ); ?></span>
			</p>
			<p>
				<button class="button" name="tool" value="test_email"><?php esc_html_e( 'Send a test payment email to me', 'coinvoy-checkout' ); ?></button>
				<span class="description">
					<?php
					/* translators: %s: email address */
					echo esc_html( sprintf( __( 'Sends the "payment instructions" email with sample data to %s.', 'coinvoy-checkout' ), wp_get_current_user()->user_email ) );
					?>
				</span>
			</p>
		</form>
		<?php
	}

	/**
	 * Run a tool.
	 */
	public static function tools() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'coinvoy-checkout' ) );
		}
		check_admin_referer( 'coinvoy_tools' );
		$tool = isset( $_POST['tool'] ) ? sanitize_key( wp_unslash( $_POST['tool'] ) ) : '';

		if ( 'refresh_coins' === $tool ) {
			Coinvoy_Api::flush();
			$count = count( Coinvoy_Coins::all( true ) );
			try {
				Coinvoy_Api::keys( true );
			} catch ( Coinvoy_Api_Exception $e ) {
				$count = 0;
			}
			if ( $count ) {
				/* translators: %d: number of coins */
				add_settings_error( 'coinvoy', 'coins', sprintf( __( 'Lists refreshed: %d coins available.', 'coinvoy-checkout' ), $count ), 'success' );
			} else {
				add_settings_error( 'coinvoy', 'coins', __( 'Coinvoy could not be reached. See WooCommerce → Status → Logs.', 'coinvoy-checkout' ), 'error' );
			}
		} elseif ( 'test_email' === $tool ) {
			$sent = self::send_test_email( wp_get_current_user()->user_email );
			add_settings_error(
				'coinvoy',
				'mail',
				$sent ? __( 'Test email sent. Check your inbox (and spam folder).', 'coinvoy-checkout' ) : __( 'The email could not be sent. Check your site\'s email setup.', 'coinvoy-checkout' ),
				$sent ? 'success' : 'error'
			);
		}

		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', self::page_url( 'status' ) ) );
		exit;
	}

	/**
	 * Send the instructions email with sample data, the way WooCommerce's preview does.
	 *
	 * @param string $to Address.
	 * @return bool
	 */
	private static function send_test_email( $to ) {
		if ( ! class_exists( '\Automattic\WooCommerce\Internal\Admin\EmailPreview\EmailPreview' ) ) {
			return false;
		}
		$preview = \Automattic\WooCommerce\Internal\Admin\EmailPreview\EmailPreview::instance();
		try {
			$preview->set_email_type( 'Coinvoy_Email_Customer_Payment_Instructions' );
			$content = $preview->render();
			$subject = $preview->get_subject();
			$email   = clone $preview->get_email();
		} catch ( Throwable $e ) {
			Coinvoy_Logger::error( 'Test email could not be rendered: ' . $e->getMessage() );
			return false;
		}
		$email->recipient = $to;
		return $email->send( $to, '[' . __( 'Test', 'coinvoy-checkout' ) . '] ' . $subject, $content, $email->get_headers(), array() );
	}

	/**
	 * AJAX: test the API connection.
	 */
	public static function ajax_test_connection() {
		check_ajax_referer( 'coinvoy_admin' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'coinvoy-checkout' ) ), 403 );
		}
		$start = microtime( true );
		try {
			$health = Coinvoy_Api::health();
		} catch ( Coinvoy_Api_Exception $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
		$ms     = (int) round( ( microtime( true ) - $start ) * 1000 );
		$chains = isset( $health['chains'] ) && is_array( $health['chains'] ) ? $health['chains'] : array();
		$lag    = array();
		foreach ( $chains as $chain ) {
			if ( ! empty( $chain['lagging'] ) && isset( $chain['id'] ) ) {
				$lag[] = $chain['id'];
			}
		}
		if ( empty( $health['keyless'] ) && '' === Coinvoy_Settings::get( 'api_key' ) ) {
			wp_send_json_error( array( 'message' => __( 'Reached the gateway, but it needs an API key. Paste yours and save.', 'coinvoy-checkout' ) ) );
		}
		$message = sprintf(
			/* translators: 1: gateway name, 2: milliseconds, 3: number of chains */
			_n( 'Connected to %1$s in %2$d ms · %3$d network watched.', 'Connected to %1$s in %2$d ms · %3$d networks watched.', count( $chains ), 'coinvoy-checkout' ),
			isset( $health['name'] ) ? $health['name'] : Coinvoy_Api::domain(),
			$ms,
			count( $chains )
		);
		if ( $lag ) {
			/* translators: %s: network ids */
			$message .= ' ' . sprintf( __( 'Running behind on: %s.', 'coinvoy-checkout' ), implode( ', ', $lag ) );
		}
		wp_send_json_success( array( 'message' => $message ) );
	}

	/**
	 * Gentle reminders in wp-admin.
	 */
	public static function notices() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// Shown on every admin page: customers cannot pay until it is fixed.
		$setup = get_option( 'coinvoy_setup_error' );
		if ( is_array( $setup ) && ! empty( $setup['code'] ) ) {
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Coinvoy could not create a crypto payment:', 'coinvoy-checkout' ) . '</strong> '
				. esc_html( (string) $setup['message'] ) . ' <code>' . esc_html( (string) $setup['code'] ) . '</code></p>';
			if ( ! empty( $setup['hint'] ) ) {
				echo '<p>' . esc_html__( 'How to fix it:', 'coinvoy-checkout' ) . ' ' . esc_html( (string) $setup['hint'] ) . '</p>';
			}
			echo '<p><a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Open the Coinvoy settings', 'coinvoy-checkout' ) . '</a>';
			if ( ! empty( $setup['doc_url'] ) ) {
				echo ' · <a href="' . esc_url( (string) $setup['doc_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'What this error means', 'coinvoy-checkout' ) . '</a>';
			}
			echo ' · ' . esc_html(
				sprintf(
					/* translators: %s: time ago */
					__( 'last seen %s ago; this notice goes away after the next successful payment.', 'coinvoy-checkout' ),
					human_time_diff( (int) $setup['time'] )
				)
			) . '</p></div>';
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, self::SLUG ) ) {
			return;
		}
		$fiats = apply_filters( 'coinvoy_supported_currencies', array( 'USD', 'EUR', 'GBP', 'CAD', 'AUD', 'CHF', 'JPY', 'NZD', 'SEK', 'NOK', 'DKK', 'PLN', 'CZK', 'HUF', 'BRL', 'MXN', 'INR', 'ZAR', 'NGN', 'KES', 'AED', 'SGD', 'HKD', 'TRY' ) );
		if ( ! in_array( get_woocommerce_currency(), $fiats, true ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html(
				sprintf(
					/* translators: %s: currency code */
					__( 'Your store currency %s may not be supported for conversion by Coinvoy. Place a test order to check.', 'coinvoy-checkout' ),
					get_woocommerce_currency()
				)
			) . '</p></div>';
		}
	}

	/**
	 * Whether a host is local / private.
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	public static function is_local_host( $host ) {
		$host = strtolower( (string) $host );
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return true;
		}
		if ( preg_match( '/\.(local|test|localhost|invalid|example|lan|internal)$/', $host ) ) {
			return true;
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}
		return false;
	}

	/**
	 * Is a known SMTP / email delivery plugin active?
	 *
	 * @return bool
	 */
	private static function has_smtp_plugin() {
		$known = array( 'WPMailSMTP\Core', 'FluentMail\App\App', 'PostmanOptions', 'EasyWPSMTP', 'SendGrid_Tools', 'Mailgun', 'SMTP_Mailer', 'Sendinblue_SMTP', 'BrevoSmtp' );
		foreach ( $known as $class ) {
			if ( class_exists( $class ) ) {
				return true;
			}
		}
		return defined( 'WPMS_ON' ) || defined( 'FLUENTMAIL' ) || has_action( 'phpmailer_init', 'coinvoy_smtp' );
	}
}
