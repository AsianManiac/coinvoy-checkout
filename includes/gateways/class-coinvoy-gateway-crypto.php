<?php
/**
 * The "Crypto" payment method.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Customers pick a coin; the gateway issues a one-time address whose payout terms are fixed
 * to your wallet(s). The address is re-derived on this server before the customer sees it.
 */
class Coinvoy_Gateway_Crypto extends Coinvoy_Gateway {

	/**
	 * Saved per-coin rows: id => ['enabled' => yes|no, 'wallet' => override].
	 *
	 * @var array
	 */
	protected $coin_config = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = Coinvoy_Payment::CRYPTO;
		$this->icon               = COINVOY_URL . 'assets/img/crypto.svg';
		$this->has_fields         = true;
		$this->method_title       = __( 'Coinvoy Crypto', 'coinvoy-checkout' );
		$this->method_description = __( 'Accept Bitcoin, USDT, USDC, ETH and other coins on Ethereum, BNB Chain, Polygon, Base, Arbitrum and more. Each order gets its own address, the QR code is shown on your own site, and every payment goes straight to your wallet. Nobody holds your money.', 'coinvoy-checkout' );
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );
		$config            = $this->get_option( 'coin_config' );
		$this->coin_config = is_array( $config ) ? $config : array();

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Settings fields.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'     => array(
				'title'   => __( 'Enable/Disable', 'coinvoy-checkout' ),
				'type'    => 'checkbox',
				'label'   => __( 'Accept crypto payments', 'coinvoy-checkout' ),
				'default' => 'no',
			),
			'title'       => array(
				'title'       => __( 'Title', 'coinvoy-checkout' ),
				'type'        => 'safe_text',
				'description' => __( 'Name of the payment method at checkout.', 'coinvoy-checkout' ),
				'default'     => __( 'Crypto (USDT, USDC, ETH…)', 'coinvoy-checkout' ),
				'desc_tip'    => true,
			),
			'description' => array(
				'title'       => __( 'Description', 'coinvoy-checkout' ),
				'type'        => 'textarea',
				'description' => __( 'Shown under the title at checkout.', 'coinvoy-checkout' ),
				'default'     => __( 'Choose a coin. You will see the address and QR code on the next page, and we email them to you too.', 'coinvoy-checkout' ),
				'desc_tip'    => true,
			),
			'evm_wallet'  => array(
				'title'       => __( 'Payout wallet', 'coinvoy-checkout' ),
				'type'        => 'textarea',
				'css'         => 'font-family:monospace;max-width:460px;height:56px',
				'placeholder' => '0x…',
				'description' => __( 'Your 0x wallet address. It receives every coin on every EVM network (Ethereum, BNB Chain, Polygon, Base, Arbitrum…). Use a wallet you control (MetaMask, Trust Wallet, Ledger, a Safe), not an exchange deposit address. To split every payment, enter one wallet per line with its share: "0xAAA… 70" and "0xBBB… 30".', 'coinvoy-checkout' ),
				'default'     => '',
			),
			'btc_xpub'         => array(
				'title'       => __( 'Bitcoin wallet key', 'coinvoy-checkout' ),
				'type'        => 'textarea',
				'css'         => 'font-family:monospace;max-width:460px;height:72px',
				'placeholder' => 'zpub6r… / xpub6C… / wpkh([…]xpub…/0/*)',
				'description' => __( 'For Bitcoin only. Paste your wallet’s extended PUBLIC key (zpub, ypub or xpub). Each order then gets the next receive address of your own wallet, and the coins land there directly. Where to find it: Sparrow → Settings → Keystore; Electrum → Wallet → Information; Ledger Live → account → Edit account → Advanced; Trezor Suite → account → Details → Show public key; BlueWallet → wallet → Show XPUB. A public key can only create addresses, it cannot spend. Never paste a key that starts with xprv/yprv/zprv. Bitcoin also needs an API key (Coinvoy → Settings).', 'coinvoy-checkout' ),
				'default'     => '',
			),
			'btc_address_type' => array(
				'title'       => __( 'Bitcoin address type', 'coinvoy-checkout' ),
				'type'        => 'select',
				'description' => __( 'Only used for plain xpub keys. A zpub is always Native SegWit and a ypub Nested SegWit. Pick what your wallet uses so the addresses appear in it.', 'coinvoy-checkout' ),
				'default'     => 'p2wpkh',
				'options'     => Coinvoy_Bitcoin::TYPES,
				'desc_tip'    => false,
			),
			'coin_config' => array(
				'title' => __( 'Accepted coins', 'coinvoy-checkout' ),
				'type'  => 'coinvoy_coin_table',
			),
		);
	}

	/**
	 * Validate the wallet field.
	 *
	 * @param string $key   Key.
	 * @param string $value Value.
	 * @return string
	 */
	public function validate_evm_wallet_field( $key, $value ) {
		$value   = trim( sanitize_textarea_field( (string) $value ) );
		$problem = Coinvoy_Coins::wallet_problem( '', $value );
		if ( $problem ) {
			WC_Admin_Settings::add_error( __( 'Payout wallet not saved:', 'coinvoy-checkout' ) . ' ' . $problem );
			return $this->get_option( 'evm_wallet' );
		}
		return $value;
	}

	/**
	 * Validate the Bitcoin key (public keys only; private keys are refused and never stored).
	 *
	 * @param string $key   Key.
	 * @param string $value Value.
	 * @return string
	 */
	public function validate_btc_xpub_field( $key, $value ) {
		$value = trim( (string) preg_replace( '/\s+/', '', sanitize_textarea_field( (string) $value ) ) );
		if ( '' === $value ) {
			return '';
		}
		try {
			Coinvoy_Bitcoin::parse( $value );
		} catch ( InvalidArgumentException $e ) {
			WC_Admin_Settings::add_error( __( 'Bitcoin wallet key not saved:', 'coinvoy-checkout' ) . ' ' . $e->getMessage() );
			return preg_match( '/[xyztuv]prv/', $value ) ? '' : $this->get_option( 'btc_xpub' );
		}
		return $value;
	}

	/**
	 * The shop's Bitcoin key, parsed, or null (with the reason in $why).
	 *
	 * @param string|null $why Set to the reason when there is none.
	 * @return array|null
	 */
	public function bitcoin_key( &$why = null ) {
		$text = trim( (string) $this->get_option( 'btc_xpub' ) );
		if ( ! Coinvoy_Bitcoin::supported() ) {
			$why = __( 'this server lacks the PHP GMP extension (ask your host to enable it).', 'coinvoy-checkout' );
			return null;
		}
		if ( '' === $text ) {
			$why = __( 'enter your Bitcoin wallet key above.', 'coinvoy-checkout' );
			return null;
		}
		if ( '' === Coinvoy_Settings::get( 'api_key' ) ) {
			$why = __( 'Bitcoin needs an API key: add it under Coinvoy → Settings.', 'coinvoy-checkout' );
			return null;
		}
		try {
			return Coinvoy_Bitcoin::parse( $text, (string) $this->get_option( 'btc_address_type', 'p2wpkh' ) );
		} catch ( InvalidArgumentException $e ) {
			$why = $e->getMessage();
			return null;
		}
	}

	/**
	 * Why this key cannot be used on the coin's network (mainnet key on testnet or the other way), or ''.
	 *
	 * @param array $key  Parsed key.
	 * @param array $coin Coin.
	 * @return string
	 */
	protected function network_problem( array $key, array $coin ) {
		$network = $coin['chain_network'] ? $coin['chain_network'] : 'mainnet';
		if ( ( 'mainnet' === $network ) === ( 'main' === $key['net'] ) ) {
			return '';
		}
		return 'main' === $key['net']
			/* translators: %s: network name */
			? sprintf( __( 'this is a mainnet key but the gateway runs Bitcoin %s; use a tpub/vpub key.', 'coinvoy-checkout' ), $network )
			: __( 'this is a test-network key (tpub/vpub) but the gateway runs Bitcoin mainnet.', 'coinvoy-checkout' );
	}

	/**
	 * Paid to an extended public key (Bitcoin) rather than 0x wallets?
	 *
	 * @param array $coin Coin.
	 * @return bool
	 */
	protected static function is_xpub_coin( array $coin ) {
		return 'xpub' === $coin['payout'];
	}

	/**
	 * The coin table.
	 *
	 * @param string $key  Field key.
	 * @param array  $data Field data.
	 * @return string
	 */
	public function generate_coinvoy_coin_table_html( $key, $data ) {
		$coins   = Coinvoy_Coins::all();
		$saved   = $this->coin_config;
		$default = $this->get_option( 'evm_wallet' );
		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label><?php echo esc_html( $data['title'] ); ?></label>
			</th>
			<td class="forminp">
				<?php if ( empty( $coins ) ) : ?>
					<div class="notice notice-error inline"><p>
						<?php
						printf(
							/* translators: %s: gateway URL */
							esc_html__( 'The coin list could not be loaded from %s. Check the gateway URL under Coinvoy → Settings, then reload this page.', 'coinvoy-checkout' ),
							'<code>' . esc_html( Coinvoy_Api::base() ) . '</code>'
						);
						?>
					</p></div>
				<?php else : ?>
					<div class="coinvoy-coins" data-coinvoy-coins>
						<p class="description"><?php esc_html_e( 'Tick the coins you accept. Each one is paid out to the wallet above, unless you enter a different wallet for it here.', 'coinvoy-checkout' ); ?></p>
						<div class="coinvoy-coins__tools">
							<input type="search" class="coinvoy-coins__search" placeholder="<?php esc_attr_e( 'Search coins or networks…', 'coinvoy-checkout' ); ?>" aria-label="<?php esc_attr_e( 'Search coins', 'coinvoy-checkout' ); ?>" />
							<label><input type="checkbox" class="coinvoy-coins__only-on" /> <?php esc_html_e( 'Show accepted coins only', 'coinvoy-checkout' ); ?></label>
							<span class="coinvoy-coins__count"></span>
						</div>
						<div class="coinvoy-coins__scroll">
							<table class="widefat coinvoy-coins__table">
								<thead>
									<tr>
										<th class="coinvoy-col-on"><?php esc_html_e( 'Accept', 'coinvoy-checkout' ); ?></th>
										<th><?php esc_html_e( 'Coin', 'coinvoy-checkout' ); ?></th>
										<th><?php esc_html_e( 'Network', 'coinvoy-checkout' ); ?></th>
										<th><?php esc_html_e( 'Paid out to', 'coinvoy-checkout' ); ?></th>
									</tr>
								</thead>
								<tbody>
								<?php
								foreach ( $coins as $id => $coin ) :
									$row     = isset( $saved[ $id ] ) ? $saved[ $id ] : array();
									$on      = $saved ? ( isset( $row['enabled'] ) && 'yes' === $row['enabled'] ) : true; // Fresh install: all on.
									$wallet  = isset( $row['wallet'] ) ? $row['wallet'] : '';
									$problem = Coinvoy_Coins::wallet_problem( $id, $wallet );
									?>
									<tr class="<?php echo $on ? 'is-on' : ''; ?>" data-search="<?php echo esc_attr( strtolower( $coin['label'] . ' ' . $coin['ticker'] . ' ' . $coin['network'] . ' ' . $id ) ); ?>" data-evm="<?php echo self::is_xpub_coin( $coin ) ? '0' : '1'; ?>">
										<td class="coinvoy-col-on"><input type="checkbox" name="coinvoy_coin_enabled[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( $on ); ?> aria-label="<?php echo esc_attr( Coinvoy_Coins::label( $coin ) ); ?>" /></td>
										<td class="coinvoy-col-coin">
											<?php if ( $coin['logo'] ) : ?>
												<img src="<?php echo esc_url( $coin['logo'] ); ?>" alt="" width="20" height="20" loading="lazy" />
											<?php endif; ?>
											<strong><?php echo esc_html( $coin['ticker'] ); ?></strong>
											<span class="coinvoy-muted"><?php echo esc_html( $coin['label'] ); ?></span>
										</td>
										<td class="coinvoy-col-net"><?php echo esc_html( $coin['network'] ); ?></td>
										<td class="coinvoy-col-wallet">
											<?php
											if ( self::is_xpub_coin( $coin ) ) :
												$why     = '';
												$btc_key = $this->bitcoin_key( $why );
												$why     = $btc_key ? $this->network_problem( $btc_key, $coin ) : $why;
												?>
												<?php if ( $btc_key && ! $why ) : ?>
													<span class="coinvoy-muted">
														<?php
														printf(
															/* translators: 1: masked key, 2: first address */
															esc_html__( 'Your Bitcoin wallet (%1$s). First address: %2$s', 'coinvoy-checkout' ),
															'<code>' . esc_html( Coinvoy_Bitcoin::masked( $btc_key['key'] ) ) . '</code>',
															'<code>' . esc_html( Coinvoy_Bitcoin::address( $btc_key, 0, $coin['chain_network'] ? $coin['chain_network'] : 'mainnet' ) ) . '</code>'
														);
														?>
													</span>
												<?php else : ?>
													<span class="coinvoy-field-error"><?php echo esc_html( $why ); ?></span>
												<?php endif; ?>
											<?php else : ?>
												<input type="text" class="input-text regular-input" name="coinvoy_coin_wallet[<?php echo esc_attr( $id ); ?>]" value="<?php echo esc_attr( $wallet ); ?>" placeholder="<?php echo esc_attr( $default ? __( 'Payout wallet above', 'coinvoy-checkout' ) : '0x…' ); ?>" spellcheck="false" autocomplete="off" />
												<?php if ( $problem ) : ?>
													<span class="coinvoy-field-error"><?php echo esc_html( $problem ); ?></span>
												<?php endif; ?>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</div>
				<?php endif; ?>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	/**
	 * The table is saved in process_admin_options().
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @return array
	 */
	public function validate_coinvoy_coin_table_field( $key, $value ) {
		return $this->coin_config;
	}

	/**
	 * Save the settings, including the coin table.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		$saved = parent::process_admin_options();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified the settings nonce before calling this.
		$enabled = isset( $_POST['coinvoy_coin_enabled'] ) && is_array( $_POST['coinvoy_coin_enabled'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['coinvoy_coin_enabled'] ) ) : array();
		$wallets = isset( $_POST['coinvoy_coin_wallet'] ) && is_array( $_POST['coinvoy_coin_wallet'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['coinvoy_coin_wallet'] ) ) : array();
		// phpcs:enable

		$coins    = Coinvoy_Coins::all( true );
		$default  = $this->get_option( 'evm_wallet' );
		$config   = array();
		$problems = array();
		$usable   = 0;

		foreach ( $coins as $id => $coin ) {
			$wallet  = isset( $wallets[ $id ] ) ? trim( $wallets[ $id ] ) : '';
			$on      = in_array( $id, $enabled, true );
			$problem = Coinvoy_Coins::wallet_problem( $id, $wallet );
			if ( self::is_xpub_coin( $coin ) ) {
				$wallet  = '';
				$problem = '';
				$btc_key = $this->bitcoin_key( $problem );
				$problem = $btc_key ? $this->network_problem( $btc_key, $coin ) : $problem;
			} elseif ( $on && '' === $wallet && '' === $default ) {
				$problem = __( 'no payout wallet: enter one above.', 'coinvoy-checkout' );
			}
			if ( $on && $problem ) {
				$problems[] = Coinvoy_Coins::label( $coin ) . ': ' . $problem;
				$on         = false;
			}
			$config[ $id ] = array(
				'enabled' => $on ? 'yes' : 'no',
				'wallet'  => $problem ? '' : $wallet,
			);
			$usable += $on ? 1 : 0;
		}

		if ( $problems ) {
			WC_Admin_Settings::add_error( __( 'These coins were not switched on:', 'coinvoy-checkout' ) . ' ' . implode( ' · ', $problems ) );
		}
		if ( 'yes' === $this->get_option( 'enabled' ) && 0 === $usable ) {
			WC_Admin_Settings::add_error( __( 'Crypto payments are enabled but no coin is ready. Enter your payout wallet and tick at least one coin.', 'coinvoy-checkout' ) );
		}

		$this->settings['coin_config'] = $config;
		$this->coin_config             = $config;
		update_option( $this->get_option_key(), apply_filters( 'woocommerce_settings_api_sanitized_fields_' . $this->id, $this->settings ), 'yes' );

		return $saved;
	}

	/**
	 * Payout wallets for a coin: its own wallet, or the default.
	 *
	 * @param string $id Coin id.
	 * @return array [['address' => '0x…', 'share' => 100], …] or [].
	 */
	public function payees_for( $id ) {
		$coin = Coinvoy_Coins::get( $id );
		if ( $coin && self::is_xpub_coin( $coin ) ) {
			// Bitcoin: the shop's own key; the gateway hands out its next receive address.
			$key = $this->bitcoin_key();
			if ( ! $key || $this->network_problem( $key, $coin ) ) {
				return array();
			}
			return array(
				array(
					'xpub'         => $key['key'],
					'address_type' => $key['type'],
				),
			);
		}
		$own  = isset( $this->coin_config[ $id ]['wallet'] ) ? trim( $this->coin_config[ $id ]['wallet'] ) : '';
		$text = '' !== $own ? $own : trim( (string) $this->get_option( 'evm_wallet' ) );
		if ( '' === $text || Coinvoy_Coins::wallet_problem( $id, $text ) ) {
			return array();
		}
		return array_map(
			static function ( $p ) {
				return array(
					'address' => $p['address'],
					'share'   => (float) $p['share'],
				);
			},
			Coinvoy_Coins::parse_payees( $text )
		);
	}

	/**
	 * Coins the customer can choose: accepted by the gateway, ticked here, with a wallet.
	 *
	 * @return array<string,array>
	 */
	public function enabled_coins() {
		$out = array();
		foreach ( Coinvoy_Coins::all() as $id => $coin ) {
			$on = $this->coin_config ? ( isset( $this->coin_config[ $id ]['enabled'] ) && 'yes' === $this->coin_config[ $id ]['enabled'] ) : true;
			if ( $on && $this->payees_for( $id ) ) {
				$out[ $id ] = $coin;
			}
		}
		return $out;
	}

	/**
	 * Every payout wallet in use.
	 *
	 * @return string[]
	 */
	public function payout_wallets() {
		$wallets = array();
		foreach ( array_keys( $this->enabled_coins() ) as $id ) {
			foreach ( $this->payees_for( $id ) as $p ) {
				$wallets[] = isset( $p['address'] ) ? $p['address'] : Coinvoy_Bitcoin::masked( $p['xpub'] );
			}
		}
		if ( ! $wallets ) {
			foreach ( Coinvoy_Coins::parse_payees( (string) $this->get_option( 'evm_wallet' ) ) as $p ) {
				$wallets[] = $p['address'];
			}
		}
		return array_values( array_unique( $wallets ) );
	}

	/**
	 * Available when at least one coin is ready.
	 *
	 * @return bool
	 */
	public function is_available() {
		return parent::is_available() && ! empty( $this->enabled_coins() );
	}

	/**
	 * Classic checkout: description + coin picker.
	 */
	public function payment_fields() {
		if ( $this->description ) {
			echo wp_kses_post( wpautop( wptexturize( $this->description ) ) );
		}
		$coins = $this->enabled_coins();
		if ( ! $coins ) {
			return;
		}
		wc_get_template(
			'checkout/coin-picker.php',
			array(
				'coins'     => $coins,
				'selected'  => $this->posted_coin(),
				'estimates' => self::estimates( $coins, WC()->cart ? (float) WC()->cart->get_total( 'edit' ) : 0, get_woocommerce_currency() ),
			),
			'',
			COINVOY_PATH . 'templates/'
		);
	}

	/**
	 * "≈ 0.0213" per coin for the picker. Empty when prices are unavailable.
	 *
	 * @param array  $coins    Coins.
	 * @param float  $total    Cart total.
	 * @param string $currency Currency.
	 * @return array<string,string>
	 */
	public static function estimates( array $coins, $total, $currency ) {
		if ( $total <= 0 ) {
			return array();
		}
		$rates = Coinvoy_Api::rates( $currency );
		$out   = array();
		foreach ( $coins as $id => $coin ) {
			if ( ! empty( $rates[ $id ] ) && (float) $rates[ $id ] > 0 ) {
				$out[ $id ] = Coinvoy_Coins::format( number_format( $total / (float) $rates[ $id ], $coin['display_decimals'], '.', '' ), $id );
			}
		}
		return $out;
	}

	/**
	 * Coin chosen in the classic checkout.
	 *
	 * @return string
	 */
	protected function posted_coin() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the checkout nonce.
		return isset( $_POST['coinvoy_coin'] ) ? Coinvoy_Coins::id( sanitize_text_field( wp_unslash( $_POST['coinvoy_coin'] ) ) ) : '';
	}

	/**
	 * A coin must be chosen.
	 *
	 * @return bool
	 */
	public function validate_fields() {
		$coins = $this->enabled_coins();
		$coin  = $this->posted_coin();
		if ( '' === $coin && 1 === count( $coins ) ) {
			return true;
		}
		if ( ! isset( $coins[ $coin ] ) ) {
			wc_add_notice( __( 'Please choose the coin you want to pay with.', 'coinvoy-checkout' ), 'error' );
			return false;
		}
		return true;
	}

	/**
	 * Create (or reuse) the gateway payment for the order and check it.
	 *
	 * @param WC_Order        $order   Order.
	 * @param Coinvoy_Payment $payment Payment.
	 * @return array Quote.
	 * @throws InvalidArgumentException When the customer must change something.
	 * @throws Coinvoy_Api_Exception    When the gateway fails.
	 */
	protected function quote( WC_Order $order, Coinvoy_Payment $payment ) {
		$coins = $this->enabled_coins();
		$id    = $this->posted_coin();
		if ( '' === $id && 1 === count( $coins ) ) {
			$id = (string) key( $coins );
		}
		if ( ! isset( $coins[ $id ] ) ) {
			throw new InvalidArgumentException( __( 'Please choose the coin you want to pay with.', 'coinvoy-checkout' ) );
		}
		$coin     = $coins[ $id ];
		$payees   = $this->payees_for( $id );
		$total    = wc_format_decimal( $order->get_total(), wc_get_price_decimals() );
		$currency = $order->get_currency();

		if ( (float) $total <= 0 ) {
			throw new InvalidArgumentException( __( 'This order has nothing to pay.', 'coinvoy-checkout' ) );
		}

		// Same coin, wallets and total, still open for a while: reuse the address.
		$existing = $payment->quote_for( $id );
		if ( $existing
			&& $existing['payees'] == $payees // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- float shares.
			&& $existing['fiat_total'] === (string) $total
			&& $existing['currency'] === $currency
			&& (int) $existing['expires'] > time() + 15 * MINUTE_IN_SECONDS
			&& Coinvoy_Payment::EXPIRED !== $payment->state()
		) {
			if ( $payment->quote() !== $existing ) {
				$payment->add_quote( $existing );
			}
			return $existing;
		}

		$expires_in = max( 900, min( 604800, Coinvoy_Settings::payment_window_hours() * HOUR_IN_SECONDS ) );
		$input      = array(
			'asset'        => $id,
			'amount'       => (string) $total,
			'currency'     => $currency,
			'fees_paid_by' => Coinvoy_Settings::get( 'fees_paid_by' ),
			'tolerance'    => (float) Coinvoy_Settings::get( 'tolerance' ),
			'expires_in'   => $expires_in,
			'order_id'     => (string) $order->get_order_number(),
			'callback_url' => Coinvoy_Payment::callback_url(),
			'metadata'     => array(
				'wc_order_id' => (string) $order->get_id(),
				'store_name'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'return_url'  => $order->get_checkout_order_received_url(),
				'source'      => 'woocommerce',
			),
		);
		if ( isset( $payees[0]['xpub'] ) ) {
			// Bitcoin: the gateway derives the next unused receive address of this key.
			$input['xpub']         = $payees[0]['xpub'];
			$input['address_type'] = $payees[0]['address_type'];
		} else {
			$input['payees'] = $payees;
		}

		$idempotency = 'wc_' . md5( home_url() . '|' . $order->get_id() . '|' . wp_json_encode( $input ) . '|' . count( $payment->quotes() ) );
		$data        = Coinvoy_Api::create_payment( $input, $idempotency );

		// The address must pay exactly our wallets, on the audited contracts, within our fee limits.
		$problem = Coinvoy_Evm::problem( $data, $payees );
		if ( '' !== $problem ) {
			Coinvoy_Logger::error( 'Order #' . $order->get_order_number() . ': deposit address refused: ' . $problem, array( 'payment' => isset( $data['id'] ) ? $data['id'] : '' ) );
			$payment->log( 'refused', 'Deposit address refused: ' . $problem );
			$order->add_order_note( __( 'Coinvoy: the address returned by the gateway failed verification and was not shown to the customer. Reason: ', 'coinvoy-checkout' ) . $problem );
			throw new InvalidArgumentException( __( 'Crypto payments are temporarily unavailable. Please choose another payment method.', 'coinvoy-checkout' ) );
		}

		$quote = array(
			'method'     => 'crypto',
			'coin'       => $id,
			'payment_id' => (string) $data['id'],
			'ticker'     => $coin['ticker'],
			'network'    => $coin['network'],
			'logo'       => $coin['logo'],
			'contract'   => $coin['contract'],
			'family'     => $coin['family'],
			'chain_id'   => $coin['chain_id'],
			'decimals'   => $coin['decimals'],
			'address_in' => (string) $data['address'],
			'amount'     => (string) $data['amount'],
			'fiat_total' => (string) $total,
			'currency'   => $currency,
			'payees'     => $payees,
			'fee_bps'    => isset( $data['terms']['fee_bps'] ) ? (int) $data['terms']['fee_bps'] : 0,
			'fees'       => isset( $data['fees'] ) ? $data['fees'] : array(),
			'pay_url'    => isset( $data['pay_url'] ) ? (string) $data['pay_url'] : '',
			'expires'    => isset( $data['expires_at'] ) ? (int) strtotime( $data['expires_at'] ) : time() + $expires_in,
			'created'    => time(),
		);

		$payment->add_quote( $quote );
		$order->add_meta_data( Coinvoy_Payment::M_PAYMENT_ID, $quote['payment_id'] );
		$payment->set_summary( array() );
		$payment->log( 'quote', sprintf( 'Address issued for %s: %s (%s), verified', $id, $quote['address_in'], $quote['payment_id'] ) );

		$order->add_order_note(
			sprintf(
				/* translators: 1: amount and coin, 2: network, 3: address */
				__( 'Coinvoy: customer asked to send %1$s on %2$s to %3$s (address verified against your payout wallet).', 'coinvoy-checkout' ),
				Coinvoy_Coins::format( $quote['amount'], $id ),
				$coin['network'],
				$quote['address_in']
			)
		);

		return $quote;
	}

	/**
	 * After placing the order: the order-received page shows the payment box.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $quote Quote.
	 * @return string
	 */
	protected function redirect_url( WC_Order $order, array $quote ) {
		return $this->get_return_url( $order );
	}
}
