=== Coinvoy Checkout for WooCommerce ===
Contributors: coinvoy
Tags: crypto, bitcoin, usdt, usdc, payment gateway
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 8.5
WC tested up to: 11.3
Stable tag: 1.2.0
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Accept crypto with Coinvoy. Every payment goes straight to your own wallet (non-custodial), with editable emails for every step.

== Description ==

**How it works**

1. At checkout the customer picks a coin (Bitcoin, or USDT, USDC, ETH, POL, BNB… on Ethereum, Base, Polygon, BNB Chain, Arbitrum, Optimism and more).
2. Coinvoy issues a one-time deposit address for the order. That address is a smart-contract vault whose payout rules — your wallet(s), the service fee and the network fee — are fixed in the address itself.
3. **This plugin recomputes the address on your own server** from those rules (CREATE2) and refuses it unless it pays your wallets, with a fee within your limit. Nobody can swap the payout wallet, not even the gateway.
4. When the money arrives, the vault forwards it to your wallet(s) in the same transaction that takes the fee. Coinvoy never holds your funds.
5. A signed webhook (Ed25519) marks the order paid. Unsigned, altered or replayed callbacks are rejected.

**Bitcoin**

Bitcoin is paid straight into your own wallet. Paste your wallet's extended *public* key (zpub, ypub or xpub, from Sparrow, Electrum, Ledger Live, Trezor Suite or BlueWallet) and each order gets the next receive address of that wallet. The plugin re-derives the address from your key before the customer sees it. A public key can only create addresses; it can never spend. Bitcoin needs an API key (the gateway's fee is billed to your account instead of being taken from the payment) and the PHP GMP extension, which most hosts have. The Status screen shows whether it is available.

**Emails for every step** (WooCommerce → Settings → Emails, group "Coinvoy payments")

To the customer:

* Payment instructions — QR code, amount, address and deadline, sent when the order is placed.
* Payment reminder — once, after a delay you choose, only if still unpaid (Coinvoy is asked first).
* Payment detected — the transaction is on the blockchain, being confirmed.
* Payment received — receipt with the transaction link.
* Payment incomplete — how much is still due and where to send it.
* Unpaid order cancelled — tells the customer not to use the old address.

To you:

* New order awaiting payment.
* Payment received — ready to ship.
* Payment needs attention — short payment, money on an earlier address, double payment, or refused terms.

Every email has an editable subject, heading and body with merge tags ({customer_first_name}, {pay_amount}, {pay_address}, {payment_link}, {payment_deadline}, {amount_remaining}, {txid}…), WooCommerce's live preview and "Send a test email". The QR code is embedded so it shows in Gmail and Outlook.

**Checkout**

* Classic checkout and the Cart & Checkout blocks, with "≈ amount" estimates per coin. HPOS compatible.
* Payment box on the order page: QR code (with or without amount), copy buttons, "Open in wallet app", countdown, live status, progress for partial payments.
* One payout wallet for every EVM coin, or a different wallet per coin, or a split between several wallets (e.g. "0xA… 70, 0xB… 30").
* Fees paid by you (deducted from the payout) or by the customer (added on top). Configurable underpayment tolerance.

**Safety**

* Deposit address verified locally before it is shown (payees, shares, fee cap, router, vault code, chain).
* Every update re-verified; an update that would change where the money goes is refused.
* Ed25519 webhook signatures with a 5-minute replay window; keys fetched from the gateway.
* Each order is marked paid exactly once (database lock per order).
* Missed webhooks are caught by occasional status checks and a customer "I have paid — check now" button.

== Installation ==

1. Download `coinvoy-checkout.zip` from the latest release, then Plugins → Add New → Upload Plugin, and activate it (WooCommerce must be active).
2. WooCommerce → Settings → Payments → **Coinvoy**: paste your payout wallet (0x…, a wallet you control — not an exchange deposit address) and tick the coins you accept. For Bitcoin, also paste your wallet's zpub/xpub.
3. WooCommerce → **Coinvoy**: payment window, who pays the fees, emails. "Test connection" checks the gateway.
4. Optional for EVM coins, required for Bitcoin: paste an API key from your Coinvoy account (own fee terms, limits and payment history).

There is no gateway address or callback URL to enter: the plugin uses its built-in gateway address when the field is empty, and sends its own callback URL with every payment.

The site must be reachable from the internet for webhooks. For reliable email delivery use an SMTP plugin.

Settings can be pinned in wp-config.php:

    define( 'COINVOY_API_URL', 'https://api.example.com' );
    define( 'COINVOY_API_KEY', 'ck_live_…' );

== Frequently Asked Questions ==

= Who holds the money? =

Nobody. The deposit address is a vault contract that can only forward to the wallets fixed in its address. The plugin checks this before showing the address.

= Can I change the look? =

Copy the templates to your theme: `yourtheme/woocommerce/checkout/payment-box.php`, `checkout/coin-picker.php`, and `emails/coinvoy-email.php`, `emails/coinvoy-payment-box.php`, `emails/coinvoy-email-styles.php`. Colours follow CSS variables (`--coinvoy-accent` etc.) in `assets/css/frontend.css`.

= How do I test without paying? =

With WP-CLI: `wp coinvoy simulate <order_id>` (add `--pending` or `--amount=half`), `wp coinvoy check <order_id>`, `wp coinvoy email <email_id> <order_id>`, `wp coinvoy status <order_id>`. Simulations are marked as such on the order.

= Hooks for developers =

Actions: `coinvoy_loaded`, `coinvoy_payment_requested`, `coinvoy_payment_detected`, `coinvoy_payment_completed`, `coinvoy_payment_incomplete`, `coinvoy_payment_needs_review`, `coinvoy_payment_reminder`, `coinvoy_payment_expired`.
Filters: `coinvoy_payment_view`, `coinvoy_email_body`, `coinvoy_max_fee_percent` (default 1), `coinvoy_max_network_fee_percent` (default 5), `coinvoy_supported_currencies`.

== Changelog ==

= 1.2.0 =
* When the gateway refuses a payment because of the shop's setup (wallet on the wrong network, invalid API key, suspended project, blocked wallet or server…), wp-admin shows a notice with the reason, how to fix it and a link to the explanation. Customers keep seeing a neutral message. The notice clears after the next successful payment.
* The WooCommerce log records the gateway's error code, fix and docs link for every failed request.

= 1.1.0 =
* Bitcoin: paid straight to your own wallet from its zpub/ypub/xpub (Native SegWit, Taproot, Nested SegWit or Legacy addresses), each address re-derived and verified on your server. BIP21 QR codes.
* The gateway URL is optional and always falls back to the built-in address.
* Status screen shows whether Bitcoin (PHP GMP) is available.

= 1.0.0 =
* First release: non-custodial crypto gateway with local address verification, signed webhooks, nine editable emails, reminders, expiry and status checks.
