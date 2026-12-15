# Coinvoy Checkout for WooCommerce

[![Build](https://github.com/AsianManiac/coinvoy-checkout/actions/workflows/build.yml/badge.svg)](https://github.com/AsianManiac/coinvoy-checkout/actions/workflows/build.yml)
[![Latest release](https://img.shields.io/github/v/release/AsianManiac/coinvoy-checkout?label=release)](https://github.com/AsianManiac/coinvoy-checkout/releases/latest)
![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4)
![WooCommerce 8.5+](https://img.shields.io/badge/WooCommerce-8.5%2B-7f54b3)
![License GPL-3.0](https://img.shields.io/badge/license-GPL--3.0-blue)

Accept Bitcoin, USDT, USDC, ETH and other coins in WooCommerce. Every payment goes straight to your own wallet: Coinvoy never holds your money.

**[⬇ Download coinvoy-checkout.zip](https://github.com/AsianManiac/coinvoy-checkout/releases/latest/download/coinvoy-checkout.zip)** (latest release)

## Install

1. Download `coinvoy-checkout.zip` from the link above.
2. In WordPress: **Plugins → Add New → Upload Plugin**, choose the zip, then **Activate**. WooCommerce must be active.
3. **WooCommerce → Settings → Payments → Coinvoy**: paste your payout wallet (`0x…`) and tick the coins you accept. For Bitcoin, also paste your wallet's `zpub` / `xpub`.
4. Optional: **WooCommerce → Coinvoy → Settings**: an API key (required for Bitcoin), payment window, who pays the fees, emails.

There is nothing else to configure. The gateway address is built in, and the plugin sends its own callback URL with every payment. Updates appear in **Plugins → Updates** like any other plugin.

## How the money moves

| Coins | Where the customer pays | How it reaches you |
|---|---|---|
| EVM coins: USDT, USDC, ETH, BNB, POL, … on Ethereum, BNB Chain, Polygon, Base, Arbitrum, Optimism | A one-time vault address whose payout rules (your wallets, the fee) are fixed in the address | Forwarded to your wallet(s) in the same transaction that takes the fee |
| Bitcoin | The next receive address of **your own** wallet, derived from your extended public key | Directly. The fee is billed to your gateway account |

Before a customer sees any address, the plugin recomputes it **on your server**:
- EVM: CREATE2 from the payout terms, checking wallets, shares, fee cap, router, vault code and chain.
- Bitcoin: BIP32 derivation from your xpub at the index the gateway used.

An address that would pay anyone else is refused. Payment updates are signed (Ed25519) and verified again before an order changes.

## Features

- Classic checkout and the Cart & Checkout blocks; HPOS compatible.
- Payment box on your own site: QR code, copy buttons, "Open in wallet app" (EIP-681 / BIP21), countdown, live status, partial-payment progress.
- One wallet for every EVM coin, a wallet per coin, or a split between several wallets.
- Nine editable emails (WooCommerce → Settings → Emails), with live preview and test send.
- Reminders, expiry, missed-webhook recovery and a customer "I have paid — check now" button.
- WP-CLI: `wp coinvoy status|simulate|check|email`.

## Requirements

- WordPress 6.4+, WooCommerce 8.5+, PHP 7.4+.
- The PHP `sodium` extension (standard since PHP 7.2) verifies callbacks.
- PHP `gmp` is needed for Bitcoin only. The plugin's Status screen shows whether it is available.

## Settings in wp-config.php (optional)

```php
define( 'COINVOY_API_KEY', 'ck_live_…' );            // instead of the settings field
define( 'COINVOY_API_URL', 'https://api.example.com' ); // only for a self-hosted gateway
define( 'COINVOY_DISABLE_UPDATES', true );             // manage updates yourself
```

## Development

```bash
bash bin/build-zip.sh   # dist/coinvoy-checkout.zip from HEAD (dev files left out via .gitattributes)
bash bin/version.sh     # prints the version; fails if header, constant and readme disagree
```

### Releasing

1. Raise the version in three places: the `Version:` header and `COINVOY_VERSION` in `coinvoy-checkout.php`, and `Stable tag:` in `readme.txt`. Add a changelog entry under `== Changelog ==`.
2. Push to `main`.

Every push runs a PHP 7.4–8.4 syntax check and builds the zip; the zip is attached to the workflow run. A new version number publishes release `vX.Y.Z` with `coinvoy-checkout.zip` and the changelog as notes. Pushing to `main` without a version change refreshes the zip of the current release.

## License

GPL-3.0-or-later. See [LICENSE.txt](LICENSE.txt).
