<?php
/**
 * Coinvoy emails: registration, triggers, preview support and delivery details.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires the Coinvoy emails into WooCommerce.
 */
final class Coinvoy_Emails {

	/**
	 * Our email classes, keyed by class name => file.
	 *
	 * @var array<string,string>
	 */
	const CLASSES = array(
		'Coinvoy_Email_Customer_Payment_Instructions' => 'class-coinvoy-email-customer-payment-instructions.php',
		'Coinvoy_Email_Customer_Payment_Reminder'     => 'class-coinvoy-email-customer-payment-reminder.php',
		'Coinvoy_Email_Customer_Payment_Detected'     => 'class-coinvoy-email-customer-payment-detected.php',
		'Coinvoy_Email_Customer_Payment_Received'     => 'class-coinvoy-email-customer-payment-received.php',
		'Coinvoy_Email_Customer_Payment_Incomplete'   => 'class-coinvoy-email-customer-payment-incomplete.php',
		'Coinvoy_Email_Customer_Order_Expired'        => 'class-coinvoy-email-customer-order-expired.php',
		'Coinvoy_Email_Admin_New_Order'               => 'class-coinvoy-email-admin-new-order.php',
		'Coinvoy_Email_Admin_Payment_Received'        => 'class-coinvoy-email-admin-payment-received.php',
		'Coinvoy_Email_Admin_Payment_Attention'       => 'class-coinvoy-email-admin-payment-attention.php',
	);

	/**
	 * True while one of our emails is going out (for image embedding).
	 *
	 * @var Coinvoy_Email|null
	 */
	public static $sending = null;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'register' ) );
		add_filter( 'woocommerce_email_groups', array( __CLASS__, 'groups' ) );

		// Payment events → emails.
		add_action( 'coinvoy_payment_requested', array( __CLASS__, 'on_requested' ), 10, 3 );
		add_action( 'coinvoy_payment_reminder', array( __CLASS__, 'on_reminder' ), 10, 2 );
		add_action( 'coinvoy_payment_detected', array( __CLASS__, 'on_detected' ), 10, 3 );
		add_action( 'coinvoy_payment_completed', array( __CLASS__, 'on_completed' ), 10, 3 );
		add_action( 'coinvoy_payment_incomplete', array( __CLASS__, 'on_incomplete' ), 10, 3 );
		add_action( 'coinvoy_payment_needs_review', array( __CLASS__, 'on_review' ), 10, 4 );
		add_action( 'coinvoy_payment_expired', array( __CLASS__, 'on_expired' ), 10, 2 );

		// One email per event: hold back WooCommerce's own when ours replaces it.
		foreach ( array( 'new_order', 'customer_processing_order', 'customer_completed_order', 'customer_on_hold_order' ) as $core ) {
			add_filter( 'woocommerce_email_enabled_' . $core, array( __CLASS__, 'maybe_hold_back' ), 20, 3 );
		}

		// Delivery: CSS and embedded images.
		add_filter( 'woocommerce_email_styles', array( __CLASS__, 'styles' ), 10, 2 );
		add_action( 'phpmailer_init', array( __CLASS__, 'embed_images' ), 20 );

		// WooCommerce's live preview on each email's settings page.
		add_filter( 'woocommerce_prepare_email_for_preview', array( __CLASS__, 'prepare_preview' ) );
		add_filter( 'woocommerce_email_preview_email_content_setting_ids', array( __CLASS__, 'preview_setting_ids' ), 10, 2 );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'keep_body_html_in_preview' ), 10, 3 );

		// Order screen actions.
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'order_actions' ), 10, 2 );
		add_action( 'woocommerce_order_action_coinvoy_send_instructions', array( __CLASS__, 'action_instructions' ) );
		add_action( 'woocommerce_order_action_coinvoy_send_reminder', array( __CLASS__, 'action_reminder' ) );
		add_action( 'woocommerce_order_action_coinvoy_send_receipt', array( __CLASS__, 'action_receipt' ) );
	}

	/**
	 * Add our emails to WooCommerce.
	 *
	 * @param array $emails Email objects keyed by class.
	 * @return array
	 */
	public static function register( $emails ) {
		require_once COINVOY_PATH . 'includes/emails/class-coinvoy-email.php';
		foreach ( self::CLASSES as $class => $file ) {
			require_once COINVOY_PATH . 'includes/emails/' . $file;
			$emails[ $class ] = new $class();
		}
		return $emails;
	}

	/**
	 * "Coinvoy payments" group in the email list.
	 *
	 * @param array $groups Groups.
	 * @return array
	 */
	public static function groups( $groups ) {
		$groups['coinvoy'] = __( 'Coinvoy payments', 'coinvoy-checkout' );
		return $groups;
	}

	/**
	 * One of our emails by id.
	 *
	 * @param string $id Email id.
	 * @return Coinvoy_Email|null
	 */
	public static function get( $id ) {
		foreach ( WC()->mailer()->get_emails() as $email ) {
			if ( $email instanceof Coinvoy_Email && $email->id === $id ) {
				return $email;
			}
		}
		return null;
	}

	/**
	 * All of our emails.
	 *
	 * @return Coinvoy_Email[]
	 */
	public static function all() {
		return array_values(
			array_filter(
				WC()->mailer()->get_emails(),
				static function ( $email ) {
					return $email instanceof Coinvoy_Email;
				}
			)
		);
	}

	/**
	 * Send one of our emails.
	 *
	 * @param string   $id      Email id.
	 * @param WC_Order $order   Order.
	 * @param array    $context Extra data for the email.
	 * @return bool
	 */
	public static function send( $id, WC_Order $order, array $context = array() ) {
		$email = self::get( $id );
		return $email ? $email->trigger( $order->get_id(), $order, $context ) : false;
	}

	/**
	 * Whether one of our emails is switched on.
	 *
	 * @param string $id Email id.
	 * @return bool
	 */
	public static function enabled( $id ) {
		// Every Coinvoy email is on until switched off.
		$settings = get_option( 'woocommerce_' . $id . '_settings', array() );
		return ! is_array( $settings ) || ! isset( $settings['enabled'] ) || 'yes' === $settings['enabled'];
	}

	/**
	 * Hours after the order before the reminder (0 = off).
	 *
	 * @return float
	 */
	public static function reminder_delay_hours() {
		if ( ! self::enabled( 'coinvoy_customer_payment_reminder' ) ) {
			return 0;
		}
		$settings = get_option( 'woocommerce_coinvoy_customer_payment_reminder_settings', array() );
		$hours    = is_array( $settings ) && isset( $settings['delay_hours'] ) ? (float) $settings['delay_hours'] : 12;
		return max( 0, $hours );
	}

	/* --------------------------------------------------------------------
	 * Event handlers
	 * ----------------------------------------------------------------- */

	/**
	 * Address or link issued.
	 *
	 * @param WC_Order    $order   Order.
	 * @param Coinvoy_Payment $payment Payment.
	 * @param array       $context first / changed.
	 */
	public static function on_requested( $order, $payment, $context ) {
		// The shopper gets instructions for each new address; a page reload doesn't resend them.
		if ( ! empty( $context['changed'] ) || ! $payment->email_sent_at( 'coinvoy_customer_payment_instructions' ) ) {
			self::send( 'coinvoy_customer_payment_instructions', $order );
		}
		if ( ! empty( $context['first'] ) ) {
			self::send( 'coinvoy_admin_new_order', $order );
		}
	}

	/**
	 * Reminder time.
	 *
	 * @param WC_Order    $order   Order.
	 * @param Coinvoy_Payment $payment Payment.
	 */
	public static function on_reminder( $order, $payment ) {
		self::send( 'coinvoy_customer_payment_reminder', $order );
	}

	/**
	 * Unconfirmed payment seen.
	 *
	 * @param WC_Order    $order   Order.
	 * @param Coinvoy_Payment $payment Payment.
	 * @param array       $data    Callback data.
	 */
	public static function on_detected( $order, $payment, $data ) {
		self::send(
			'coinvoy_customer_payment_detected',
			$order,
			array( 'pending_amount' => Coinvoy_Coins::format( $data['value_coin'], $data['coin'] ) )
		);
	}

	/**
	 * Paid.
	 *
	 * @param WC_Order    $order   Order.
	 * @param Coinvoy_Payment $payment Payment.
	 * @param array       $context Figures.
	 */
	public static function on_completed( $order, $payment, $context ) {
		self::send( 'coinvoy_customer_payment_received', $order, $context );
		self::send( 'coinvoy_admin_payment_received', $order, $context );
	}

	/**
	 * Underpaid.
	 *
	 * @param WC_Order    $order   Order.
	 * @param Coinvoy_Payment $payment Payment.
	 * @param array       $context Figures.
	 */
	public static function on_incomplete( $order, $payment, $context ) {
		self::send( 'coinvoy_customer_payment_incomplete', $order, $context );
		self::send( 'coinvoy_admin_payment_attention', $order, $context + array( 'reason' => isset( $context['reason'] ) && $context['reason'] ? $context['reason'] : 'underpaid' ) );
	}

	/**
	 * Needs review.
	 *
	 * @param WC_Order    $order   Order.
	 * @param Coinvoy_Payment $payment Payment.
	 * @param string      $reason  Reason.
	 * @param array       $data    Data.
	 */
	public static function on_review( $order, $payment, $reason, $data ) {
		self::send( 'coinvoy_admin_payment_attention', $order, array( 'reason' => $reason ) );
	}

	/**
	 * Window ended unpaid.
	 *
	 * @param WC_Order    $order   Order.
	 * @param Coinvoy_Payment $payment Payment.
	 */
	public static function on_expired( $order, $payment ) {
		self::send( 'coinvoy_customer_order_expired', $order );
	}

	/* --------------------------------------------------------------------
	 * Holding back WooCommerce's duplicates
	 * ----------------------------------------------------------------- */

	/**
	 * Mark WooCommerce emails to hold back for the coming status change, when
	 * the matching Coinvoy email is on and the shop chose "replace".
	 *
	 * @param Coinvoy_Payment $payment    Payment.
	 * @param string      $transition paid | on-hold.
	 */
	public static function hold_back_core_emails( Coinvoy_Payment $payment, $transition ) {
		if ( 'replace' !== Coinvoy_Settings::get( 'email_mode' ) ) {
			return;
		}
		if ( 'paid' === $transition ) {
			if ( self::enabled( 'coinvoy_customer_payment_received' ) ) {
				$payment->skip_core_email_once( 'customer_processing_order' );
				$payment->skip_core_email_once( 'customer_completed_order' );
			}
			if ( self::enabled( 'coinvoy_admin_payment_received' ) ) {
				$payment->skip_core_email_once( 'new_order' );
			}
			return;
		}
		if ( 'on-hold' === $transition ) {
			if ( self::enabled( 'coinvoy_customer_payment_incomplete' ) ) {
				$payment->skip_core_email_once( 'customer_on_hold_order' );
			}
			if ( self::enabled( 'coinvoy_admin_payment_attention' ) ) {
				$payment->skip_core_email_once( 'new_order' );
			}
		}
	}

	/**
	 * Filter: should a WooCommerce email go out?
	 *
	 * @param bool          $enabled Enabled.
	 * @param mixed         $object  Email object (order).
	 * @param WC_Email|null $email   Email.
	 * @return bool
	 */
	public static function maybe_hold_back( $enabled, $object = null, $email = null ) {
		if ( ! $enabled || ! $object instanceof WC_Order || ! $email instanceof WC_Email ) {
			return $enabled;
		}
		$payment = Coinvoy_Payment::from( $object );
		if ( $payment && $payment->consume_core_skip( $email->id ) ) {
			$payment->log( 'email', 'WooCommerce email "' . $email->id . '" held back: the Coinvoy email replaces it.' );
			$payment->order->save_meta_data();
			return false;
		}
		return $enabled;
	}

	/* --------------------------------------------------------------------
	 * Delivery
	 * ----------------------------------------------------------------- */

	/**
	 * Extra CSS for our emails (inlined by WooCommerce).
	 *
	 * @param string        $css   CSS.
	 * @param WC_Email|null $email Email.
	 * @return string
	 */
	public static function styles( $css, $email = null ) {
		if ( ! $email instanceof Coinvoy_Email ) {
			return $css;
		}
		ob_start();
		wc_get_template( 'emails/coinvoy-email-styles.php', array( 'email' => $email ), '', COINVOY_PATH . 'templates/' );
		return $css . ob_get_clean();
	}

	/**
	 * Turn inline data: images of our emails into embedded (cid:) attachments.
	 * Gmail and Outlook block data: URIs; embedded images show everywhere.
	 *
	 * @param PHPMailer\PHPMailer\PHPMailer $mailer Mailer.
	 */
	public static function embed_images( $mailer ) {
		if ( ! self::$sending || 'text/html' !== $mailer->ContentType || false === strpos( $mailer->Body, 'data-coinvoy-embed' ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			return;
		}

		$count          = 0;
		$mailer->Body = preg_replace_callback( // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			'/src="data:image\/(png|jpe?g|gif);base64,([A-Za-z0-9+\/=\s]+)"([^>]*?)data-coinvoy-embed="([a-z0-9-]+)"/i',
			static function ( $m ) use ( $mailer, &$count ) {
				$binary = base64_decode( preg_replace( '/\s+/', '', $m[2] ), true );
				if ( false === $binary ) {
					return $m[0];
				}
				++$count;
				$cid  = $m[4] . '-' . $count . '@coinvoy';
				$type = 'image/' . ( 'jpg' === strtolower( $m[1] ) ? 'jpeg' : strtolower( $m[1] ) );
				try {
					$mailer->addStringEmbeddedImage( $binary, $cid, $m[4] . '.' . ( 'image/jpeg' === $type ? 'jpg' : strtolower( $m[1] ) ), 'base64', $type );
				} catch ( Exception $e ) {
					return $m[0];
				}
				return 'src="cid:' . $cid . '"' . $m[3] . 'data-coinvoy-embed="' . $m[4] . '"';
			},
			$mailer->Body // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		);
	}

	/* --------------------------------------------------------------------
	 * Preview (WooCommerce → Settings → Emails → an email → Email preview)
	 * ----------------------------------------------------------------- */

	/**
	 * Give the preview's sample order a sample Coinvoy payment.
	 *
	 * @param WC_Email $email Email being previewed.
	 * @return WC_Email
	 */
	public static function prepare_preview( $email ) {
		if ( ! $email instanceof Coinvoy_Email || ! $email->object instanceof WC_Order ) {
			return $email;
		}
		require_once COINVOY_PATH . 'includes/emails/class-coinvoy-email-sample.php';
		Coinvoy_Email_Sample::dress( $email );
		return $email;
	}

	/**
	 * Let the live preview refresh when our extra fields change.
	 *
	 * @param string[] $ids      Setting ids.
	 * @param string   $email_id Email id.
	 * @return string[]
	 */
	public static function preview_setting_ids( $ids, $email_id ) {
		if ( 0 === strpos( (string) $email_id, 'coinvoy_' ) ) {
			$ids[] = 'woocommerce_' . $email_id . '_body';
		}
		return $ids;
	}

	/**
	 * WooCommerce's preview endpoint strips HTML from unknown fields. Keep the
	 * (kses-filtered) HTML of our email bodies so the preview matches the saved email.
	 *
	 * @param mixed           $response Response so far.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function keep_body_html_in_preview( $response, $handler, $request ) {
		if ( ! $request instanceof WP_REST_Request || false === strpos( $request->get_route(), '/settings/email/save-transient' ) ) {
			return $response;
		}
		$key = (string) $request->get_param( 'key' );
		if ( ! preg_match( '/^woocommerce_coinvoy_[a-z_]+_body$/', $key ) ) {
			return $response;
		}
		$raw = json_decode( $request->get_body(), true );
		if ( ! is_array( $raw ) || ! isset( $raw['value'] ) ) {
			$raw = $request->get_body_params();
		}
		if ( isset( $raw['value'] ) && is_string( $raw['value'] ) ) {
			$request->set_param( 'value', wp_kses_post( trim( $raw['value'] ) ) );
		}
		return $response;
	}

	/* --------------------------------------------------------------------
	 * Order actions
	 * ----------------------------------------------------------------- */

	/**
	 * Add our actions to the order screen's "Order actions" box.
	 *
	 * @param array         $actions Actions.
	 * @param WC_Order|null $order   Order.
	 * @return array
	 */
	public static function order_actions( $actions, $order = null ) {
		$payment = $order instanceof WC_Order ? Coinvoy_Payment::from( $order ) : null;
		if ( ! $payment || ! $payment->quote() ) {
			return $actions;
		}
		if ( $order->needs_payment() || $order->has_status( 'on-hold' ) ) {
			$actions['coinvoy_send_instructions'] = __( 'Email Coinvoy payment instructions to customer', 'coinvoy-checkout' );
			$actions['coinvoy_send_reminder']     = __( 'Email Coinvoy payment reminder to customer', 'coinvoy-checkout' );
		}
		if ( $order->is_paid() ) {
			$actions['coinvoy_send_receipt'] = __( 'Email Coinvoy payment receipt to customer', 'coinvoy-checkout' );
		}
		return $actions;
	}

	/**
	 * Order action: instructions.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function action_instructions( $order ) {
		self::manual( 'coinvoy_customer_payment_instructions', $order );
	}

	/**
	 * Order action: reminder.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function action_reminder( $order ) {
		self::manual( 'coinvoy_customer_payment_reminder', $order );
	}

	/**
	 * Order action: receipt.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function action_receipt( $order ) {
		$payment = Coinvoy_Payment::from( $order );
		self::manual( 'coinvoy_customer_payment_received', $order, $payment ? $payment->summary() : array() );
	}

	/**
	 * Send an email by hand from the order screen (even if switched off).
	 *
	 * @param string   $id      Email id.
	 * @param WC_Order $order   Order.
	 * @param array    $context Context.
	 */
	private static function manual( $id, $order, array $context = array() ) {
		$email = self::get( $id );
		if ( ! $email ) {
			return;
		}
		$context['manual'] = true;
		if ( $email->trigger( $order->get_id(), $order, $context ) ) {
			add_filter(
				'redirect_post_location',
				static function ( $location ) {
					return add_query_arg( 'message', 11, $location );
				}
			);
		}
	}
}
