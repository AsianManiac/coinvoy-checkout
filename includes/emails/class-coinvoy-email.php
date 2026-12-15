<?php
/**
 * Base for every Coinvoy email.
 *
 * Each email is a regular WooCommerce email (WooCommerce → Settings → Emails)
 * with an extra rich-text "Email body" field, merge tags, and switches for the
 * payment box, order details and addresses. WooCommerce's live preview and
 * "send a test email" work on all of them.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shared Coinvoy email behaviour.
 */
abstract class Coinvoy_Email extends WC_Email {

	/**
	 * "customer" or "admin".
	 *
	 * @var string
	 */
	protected $audience = 'customer';

	/**
	 * Payment box style: instructions | remaining | receipt | admin | none.
	 *
	 * @var string
	 */
	protected $box = 'instructions';

	/**
	 * Default body (HTML).
	 *
	 * @var string
	 */
	protected $default_body = '';

	/**
	 * Default for the "order details" switch.
	 *
	 * @var string
	 */
	protected $default_show_order = 'yes';

	/**
	 * Default for the "addresses" switch.
	 *
	 * @var string
	 */
	protected $default_show_customer = 'no';

	/**
	 * Event data for the email being sent (figures, reason...).
	 *
	 * @var array
	 */
	public $context = array();

	/**
	 * Constructor: subclasses set id, title, description and defaults first.
	 */
	public function __construct() {
		$this->template_base  = COINVOY_PATH . 'templates/';
		$this->template_html  = 'emails/coinvoy-email.php';
		$this->template_plain = 'emails/plain/coinvoy-email.php';
		$this->customer_email = 'customer' === $this->audience;
		if ( property_exists( $this, 'email_group' ) ) {
			$this->email_group = 'coinvoy';
		}

		// Our tags start empty; WooCommerce fills its own ({site_title}, {site_url}, {store_email}) in its constructor.
		$ours               = array_diff_key( self::merge_tags(), array_flip( array( '{site_title}', '{site_url}', '{site_address}', '{store_email}' ) ) );
		$this->placeholders = array_merge( array_fill_keys( array_keys( $ours ), '' ), $this->placeholders );

		parent::__construct();

		if ( 'admin' === $this->audience ) {
			$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
		}
	}

	/* --------------------------------------------------------------------
	 * Merge tags
	 * ----------------------------------------------------------------- */

	/**
	 * Merge tags and what they insert (shown as buttons above the editor).
	 *
	 * @return array<string,string>
	 */
	public static function merge_tags() {
		return array(
			'{customer_first_name}' => __( 'Customer first name', 'coinvoy-checkout' ),
			'{customer_name}'       => __( 'Customer full name', 'coinvoy-checkout' ),
			'{customer_email}'      => __( 'Customer email', 'coinvoy-checkout' ),
			'{order_number}'        => __( 'Order number', 'coinvoy-checkout' ),
			'{order_date}'          => __( 'Order date', 'coinvoy-checkout' ),
			'{order_total}'         => __( 'Order total', 'coinvoy-checkout' ),
			'{order_status}'        => __( 'Order status', 'coinvoy-checkout' ),
			'{payment_method}'      => __( 'Payment method', 'coinvoy-checkout' ),
			'{coin}'                => __( 'Coin and network', 'coinvoy-checkout' ),
			'{pay_amount}'          => __( 'Amount to pay', 'coinvoy-checkout' ),
			'{pay_address}'         => __( 'Payment address', 'coinvoy-checkout' ),
			'{payment_link}'        => __( 'Payment page link', 'coinvoy-checkout' ),
			'{payment_deadline}'    => __( 'Payment deadline', 'coinvoy-checkout' ),
			'{amount_received}'     => __( 'Amount received', 'coinvoy-checkout' ),
			'{amount_remaining}'    => __( 'Amount still due', 'coinvoy-checkout' ),
			'{txid}'                => __( 'Transaction ID', 'coinvoy-checkout' ),
			'{problem}'             => __( 'Problem (admin)', 'coinvoy-checkout' ),
			'{admin_order_link}'    => __( 'Order link in admin', 'coinvoy-checkout' ),
			'{site_title}'          => __( 'Shop name', 'coinvoy-checkout' ),
			'{site_url}'            => __( 'Shop address', 'coinvoy-checkout' ),
			'{store_email}'         => __( 'Shop email', 'coinvoy-checkout' ),
		);
	}

	/**
	 * Fill the merge tags for an order.
	 *
	 * @param WC_Order $order Order.
	 */
	public function fill_placeholders( WC_Order $order ) {
		$payment = Coinvoy_Payment::from( $order );
		$view    = $payment ? $payment->view() : array();
		$ctx     = $this->context;

		$amount_received = isset( $ctx['pending_amount'] ) ? $ctx['pending_amount'] : ( isset( $ctx['received_text'] ) ? $ctx['received_text'] : ( isset( $view['received'] ) ? $view['received'] : '' ) );
		$remaining       = isset( $ctx['remaining_text'] ) ? $ctx['remaining_text'] : ( isset( $view['remaining'] ) ? $view['remaining'] : '' );
		if ( '' === $amount_received ) {
			$amount_received = __( 'nothing yet', 'coinvoy-checkout' );
		}

		$txid = '';
		if ( ! empty( $view['transactions'] ) ) {
			$last = end( $view['transactions'] );
			$txid = $last['txid'];
		}

		$tags = array(
			'{customer_first_name}' => $order->get_billing_first_name() ? $order->get_billing_first_name() : __( 'there', 'coinvoy-checkout' ),
			'{customer_name}'       => trim( $order->get_formatted_billing_full_name() ) ? $order->get_formatted_billing_full_name() : $order->get_billing_email(),
			'{customer_email}'      => $order->get_billing_email(),
			'{order_number}'        => $order->get_order_number(),
			'{order_date}'          => wc_format_datetime( $order->get_date_created() ),
			'{order_total}'         => Coinvoy_Payment::money( $order->get_total(), $order->get_currency() ),
			'{order_status}'        => wc_get_order_status_name( $order->get_status() ),
			'{payment_method}'      => $order->get_payment_method_title() ? $order->get_payment_method_title() : __( 'Crypto', 'coinvoy-checkout' ),
			'{coin}'                => isset( $view['coin_label'] ) ? $view['coin_label'] : '',
			'{pay_amount}'          => isset( $view['amount'] ) ? $view['amount'] : '',
			'{pay_address}'         => isset( $view['address'] ) ? $view['address'] : '',
			'{payment_link}'        => isset( $view['page_url'] ) ? $view['page_url'] : $order->get_checkout_order_received_url(),
			'{payment_deadline}'    => ! empty( $view['deadline_text'] ) ? $view['deadline_text'] : '',
			'{amount_received}'     => $amount_received,
			'{amount_remaining}'    => $remaining,
			'{txid}'                => $txid,
			'{problem}'             => isset( $ctx['reason'] ) ? Coinvoy_Processor::reason_text( $ctx['reason'] ) : '',
			'{admin_order_link}'    => $order->get_edit_order_url(),
		);

		$this->placeholders = array_merge( $this->placeholders, $tags );
	}

	/* --------------------------------------------------------------------
	 * Settings
	 * ----------------------------------------------------------------- */

	/**
	 * Settings fields: WooCommerce's plus the body editor and content switches.
	 */
	public function init_form_fields() {
		parent::init_form_fields();
		$base = $this->form_fields;

		$fields            = array();
		$fields['enabled'] = $base['enabled'];

		if ( 'admin' === $this->audience ) {
			$fields['recipient'] = array(
				'title'       => __( 'Recipient(s)', 'woocommerce' ),
				'type'        => 'text',
				/* translators: %s: admin email */
				'description' => sprintf( __( 'Enter recipients (comma separated) for this email. Defaults to %s.', 'woocommerce' ), '<code>' . esc_attr( get_option( 'admin_email' ) ) . '</code>' ),
				'placeholder' => '',
				'default'     => '',
				'desc_tip'    => true,
			);
		}
		foreach ( array( 'cc', 'bcc' ) as $key ) {
			if ( isset( $base[ $key ] ) ) {
				$fields[ $key ] = $base[ $key ];
			}
		}

		$tags_tip = __( 'You can use merge tags such as {order_number} and {customer_first_name}. The buttons under the email body list them all.', 'coinvoy-checkout' );

		$fields['subject']                = $base['subject'];
		$fields['subject']['description'] = $tags_tip;
		if ( isset( $base['preheader'] ) ) {
			$fields['preheader'] = $base['preheader'];
		}
		$fields['heading']                = $base['heading'];
		$fields['heading']['description'] = $tags_tip;

		$fields['body'] = array(
			'title'       => __( 'Email body', 'coinvoy-checkout' ),
			'type'        => 'coinvoy_editor',
			'description' => __( 'The message at the top of the email. Leave empty to use the default text.', 'coinvoy-checkout' ),
			'default'     => '',
		);

		$fields = array_merge( $fields, $this->extra_fields() );

		if ( 'none' !== $this->box ) {
			$fields['show_payment'] = array(
				'title'   => __( 'Payment details', 'coinvoy-checkout' ),
				'type'    => 'checkbox',
				'label'   => $this->box_label(),
				'default' => 'yes',
			);
		}
		$fields['show_order']    = array(
			'title'   => __( 'Order details', 'coinvoy-checkout' ),
			'type'    => 'checkbox',
			'label'   => __( 'Include the list of products and totals', 'coinvoy-checkout' ),
			'default' => $this->default_show_order,
		);
		$fields['show_customer'] = array(
			'title'   => __( 'Addresses', 'coinvoy-checkout' ),
			'type'    => 'checkbox',
			'label'   => __( 'Include billing and shipping addresses', 'coinvoy-checkout' ),
			'default' => $this->default_show_customer,
		);

		$fields['additional_content'] = $base['additional_content'];
		$fields['email_type']         = $base['email_type'];

		$this->form_fields = $fields;
	}

	/**
	 * Extra fields of a specific email.
	 *
	 * @return array
	 */
	protected function extra_fields() {
		return array();
	}

	/**
	 * Label of the payment-box switch.
	 *
	 * @return string
	 */
	protected function box_label() {
		switch ( $this->box ) {
			case 'receipt':
				return __( 'Show the payment receipt (amount, coin, transaction link)', 'coinvoy-checkout' );
			case 'remaining':
				return __( 'Show the amount still due and where to send it', 'coinvoy-checkout' );
			case 'admin':
				return __( 'Show the payment summary (method, amounts, transactions)', 'coinvoy-checkout' );
			default:
				return __( 'Show how to pay: QR code, amount and address', 'coinvoy-checkout' );
		}
	}

	/**
	 * The body editor (WordPress editor with merge-tag buttons).
	 *
	 * @param string $key  Field key.
	 * @param array  $data Field data.
	 * @return string
	 */
	public function generate_coinvoy_editor_html( $key, $data ) {
		$field_key = $this->get_field_key( $key );
		$value     = (string) $this->get_option( $key );
		if ( '' === trim( wp_strip_all_tags( $value ) ) ) {
			$value = $this->get_default_body();
		}

		wp_enqueue_script( 'coinvoy-admin-emails' );
		wp_enqueue_style( 'coinvoy-admin' );

		ob_start();
		?>
		<tr valign="top" class="coinvoy-editor-row">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo wp_kses_post( $data['title'] ); ?></label>
			</th>
			<td class="forminp">
				<div class="coinvoy-editor" data-coinvoy-editor="<?php echo esc_attr( $field_key ); ?>">
					<?php
					wp_editor(
						$value,
						$field_key,
						array(
							'textarea_name' => $field_key,
							'textarea_rows' => 12,
							'media_buttons' => false,
							'teeny'         => false,
							'quicktags'     => array( 'buttons' => 'strong,em,link,ul,ol,li,close' ),
							'tinymce'       => array(
								'toolbar1'      => 'formatselect,bold,italic,underline,forecolor,link,unlink,bullist,numlist,blockquote,alignleft,aligncenter,alignright,removeformat,undo,redo',
								'toolbar2'      => '',
								'block_formats' => 'Paragraph=p;Heading 2=h2;Heading 3=h3',
								'height'        => 260,
							),
						)
					);
					?>
					<div class="coinvoy-tags" role="group" aria-label="<?php esc_attr_e( 'Insert a merge tag', 'coinvoy-checkout' ); ?>">
						<span class="coinvoy-tags__label"><?php esc_html_e( 'Insert:', 'coinvoy-checkout' ); ?></span>
						<?php foreach ( $this->relevant_tags() as $tag => $label ) : ?>
							<button type="button" class="coinvoy-tag" data-coinvoy-tag="<?php echo esc_attr( $tag ); ?>" title="<?php echo esc_attr( $tag ); ?>"><?php echo esc_html( $label ); ?></button>
						<?php endforeach; ?>
					</div>
					<p class="description">
						<?php echo wp_kses_post( $data['description'] ); ?>
						<button type="button" class="button-link coinvoy-reset" data-coinvoy-reset="<?php echo esc_attr( $field_key ); ?>" data-default="<?php echo esc_attr( $this->get_default_body() ); ?>"><?php esc_html_e( 'Reset to the default text', 'coinvoy-checkout' ); ?></button>
					</p>
				</div>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	/**
	 * Merge tags that make sense for this email.
	 *
	 * @return array<string,string>
	 */
	protected function relevant_tags() {
		$tags = self::merge_tags();
		if ( 'admin' !== $this->audience ) {
			unset( $tags['{problem}'], $tags['{admin_order_link}'] );
		}
		return $tags;
	}

	/**
	 * Save the body as safe HTML.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Posted value.
	 * @return string
	 */
	public function validate_coinvoy_editor_field( $key, $value ) {
		$value = is_null( $value ) ? '' : trim( wp_kses_post( wp_unslash( $value ) ) );
		// Saving the untouched default keeps following future default improvements.
		if ( $this->normalise_html( $value ) === $this->normalise_html( $this->get_default_body() ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * Compare HTML loosely (editor formatting differs from the source).
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function normalise_html( $html ) {
		$html = wpautop( (string) $html );
		return (string) preg_replace( '/\s+/', ' ', trim( wp_strip_all_tags( $html ) ) );
	}

	/* --------------------------------------------------------------------
	 * Content
	 * ----------------------------------------------------------------- */

	/**
	 * Default body.
	 *
	 * @return string
	 */
	public function get_default_body() {
		return $this->default_body;
	}

	/**
	 * Body HTML with merge tags filled (values escaped).
	 *
	 * @return string
	 */
	public function get_body_html() {
		// The transient carries unsaved edits while WooCommerce's live preview is open (WooCommerce 9.6+).
		$body = method_exists( $this, 'get_option_or_transient' ) ? (string) $this->get_option_or_transient( 'body', '' ) : (string) $this->get_option( 'body', '' );
		if ( '' === trim( wp_strip_all_tags( $body ) ) ) {
			$body = $this->get_default_body();
		}

		$safe = array();
		foreach ( $this->placeholders as $tag => $value ) {
			$safe[ $tag ] = esc_html( (string) $value );
		}
		$html = wpautop( wptexturize( strtr( wp_kses_post( $body ), $safe ) ) );

		/**
		 * Filter the body of a Coinvoy email.
		 *
		 * @param string    $html  Body HTML.
		 * @param Coinvoy_Email $email Email.
		 */
		return apply_filters( 'coinvoy_email_body', $html, $this );
	}

	/**
	 * Body as plain text.
	 *
	 * @return string
	 */
	public function get_body_plain() {
		return self::html_to_text( $this->get_body_html() );
	}

	/**
	 * Shorten a transaction id for display: first 10 … last 8 characters.
	 *
	 * @param string $txid Transaction id.
	 * @return string
	 */
	public static function short( $txid ) {
		return Coinvoy_Payment::short( $txid );
	}

	/**
	 * Small HTML → text conversion for plain-text emails.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function html_to_text( $html ) {
		$text = preg_replace_callback(
			'/<a\s[^>]*href=("|\')(.*?)\1[^>]*>(.*?)<\/a>/is',
			static function ( $m ) {
				$label = trim( wp_strip_all_tags( $m[3] ) );
				$url   = html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' );
				return ( '' === $label || $label === $url ) ? $url : $label . ' (' . $url . ')';
			},
			(string) $html
		);
		$text = preg_replace( '/<li[^>]*>/i', "\n - ", $text );
		$text = preg_replace( '/<br\s*\/?>/i', "\n", $text );
		$text = preg_replace( '/<\/(p|div|h[1-6]|ul|ol|blockquote)>/i', "\n\n", $text );
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( "/[ \t]+\n/", "\n", $text );
		return trim( preg_replace( "/\n{3,}/", "\n\n", $text ) );
	}

	/**
	 * Template arguments.
	 *
	 * @param bool $plain Plain text.
	 * @return array
	 */
	protected function template_args( $plain ) {
		$order   = $this->object;
		$payment = $order instanceof WC_Order ? Coinvoy_Payment::from( $order ) : null;

		return array(
			'order'              => $order,
			'payment'            => $payment,
			'view'               => $payment ? $payment->view() : array(),
			'email_heading'      => $this->get_heading(),
			'body'               => $plain ? $this->get_body_plain() : $this->get_body_html(),
			'box'                => ( 'none' === $this->box || 'yes' !== $this->get_option( 'show_payment', 'yes' ) ) ? '' : $this->box,
			'show_order'         => 'yes' === $this->get_option( 'show_order', $this->default_show_order ),
			'show_customer'      => 'yes' === $this->get_option( 'show_customer', $this->default_show_customer ),
			'context'            => $this->context,
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => 'admin' === $this->audience,
			'plain_text'         => $plain,
			'email'              => $this,
		);
	}

	/**
	 * HTML content.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->template_args( false ), '', $this->template_base );
	}

	/**
	 * Plain content.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', $this->template_base );
	}

	/* --------------------------------------------------------------------
	 * Sending
	 * ----------------------------------------------------------------- */

	/**
	 * Send for an order.
	 *
	 * @param int           $order_id Order id.
	 * @param WC_Order|bool $order    Order.
	 * @param array         $context  Event data; "manual" sends even when switched off.
	 * @return bool
	 */
	public function trigger( $order_id, $order = false, $context = array() ) {
		$this->setup_locale();

		if ( $order_id && ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order instanceof WC_Order ) {
			$this->restore_locale();
			return false;
		}

		$this->object  = $order;
		$this->context = is_array( $context ) ? $context : array();
		if ( 'customer' === $this->audience ) {
			$this->recipient = $order->get_billing_email();
		}
		$this->fill_placeholders( $order );

		$manual = ! empty( $this->context['manual'] );
		$sent   = false;
		if ( ( $manual || $this->is_enabled() ) && $this->get_recipient() ) {
			$sent = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}

		if ( $sent ) {
			$this->record( $order, $manual );
		} elseif ( $this->is_enabled() || $manual ) {
			Coinvoy_Logger::warning( sprintf( 'Email "%s" for order #%s was not sent (no recipient or mail failure).', $this->id, $order->get_order_number() ) );
		}

		$this->restore_locale();
		return $sent;
	}

	/**
	 * Note the email on the order.
	 *
	 * @param WC_Order $order  Order.
	 * @param bool     $manual Sent by hand.
	 */
	protected function record( WC_Order $order, $manual ) {
		$payment = Coinvoy_Payment::from( $order );
		if ( $payment ) {
			$fresh   = wc_get_order( $order->get_id() );
			$payment = $fresh ? new Coinvoy_Payment( $fresh ) : $payment;
			$payment->record_email( $this->id, $this->get_recipient() );
			$payment->order->save_meta_data();
		}
		// WooCommerce 10.9+ already notes every email on the order; ours would only repeat it.
		$core_notes = class_exists( '\Automattic\WooCommerce\Internal\Email\EmailLogger' );
		if ( $manual || ( ! $core_notes && 'yes' === Coinvoy_Settings::get( 'email_order_notes' ) ) ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: email title, 2: recipient */
					$manual ? __( 'Coinvoy email “%1$s” sent by hand to %2$s.', 'coinvoy-checkout' ) : __( 'Coinvoy email “%1$s” sent to %2$s.', 'coinvoy-checkout' ),
					$this->get_title(),
					$this->get_recipient()
				),
				0,
				$manual
			);
		}
	}

	/**
	 * Send, flagging the message so its images get embedded.
	 *
	 * @param string $to          To.
	 * @param string $subject     Subject.
	 * @param string $message     Message.
	 * @param string $headers     Headers.
	 * @param array  $attachments Attachments.
	 * @return bool
	 */
	public function send( $to, $subject, $message, $headers, $attachments ) {
		Coinvoy_Emails::$sending = $this;
		try {
			return parent::send( $to, $subject, $message, $headers, $attachments );
		} finally {
			Coinvoy_Emails::$sending = null;
		}
	}
}
