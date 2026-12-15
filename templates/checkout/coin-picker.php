<?php
/**
 * Coin picker for the classic checkout.
 *
 * Override by copying to yourtheme/woocommerce/checkout/coin-picker.php.
 *
 * @package CoinvoyCheckout
 *
 * @var array  $coins    Enabled coins keyed by id.
 * @var string $selected  Coin chosen before a form reload.
 * @var array  $estimates "≈ amount" per coin id (may be empty when prices are unavailable).
 */

defined( 'ABSPATH' ) || exit;

$coinvoy_selected = isset( $coins[ $selected ] ) ? $selected : (string) key( $coins );
$coinvoy_many     = count( $coins ) > 8;
$estimates        = isset( $estimates ) && is_array( $estimates ) ? $estimates : array();
?>
<fieldset class="coinvoy-coin-picker" data-coinvoy-coin-picker>
	<legend class="coinvoy-coin-picker__legend"><?php esc_html_e( 'Choose a coin', 'coinvoy-checkout' ); ?></legend>
	<?php if ( $coinvoy_many ) : ?>
		<input type="search" class="coinvoy-coin-picker__search input-text" data-coinvoy-coin-search placeholder="<?php esc_attr_e( 'Search coins…', 'coinvoy-checkout' ); ?>" aria-label="<?php esc_attr_e( 'Search coins', 'coinvoy-checkout' ); ?>" />
	<?php endif; ?>
	<div class="coinvoy-coin-picker__list" role="radiogroup">
		<?php
		foreach ( $coins as $coinvoy_id => $coinvoy_coin ) :
			$coinvoy_network = Coinvoy_Coins::network_short( $coinvoy_id );
			?>
			<label class="coinvoy-coin" data-search="<?php echo esc_attr( strtolower( $coinvoy_coin['ticker'] . ' ' . $coinvoy_coin['label'] . ' ' . $coinvoy_network ) ); ?>">
				<input type="radio" name="coinvoy_coin" value="<?php echo esc_attr( $coinvoy_id ); ?>" <?php checked( $coinvoy_selected, $coinvoy_id ); ?> />
				<?php if ( $coinvoy_coin['logo'] ) : ?>
					<img class="coinvoy-coin__logo" src="<?php echo esc_url( $coinvoy_coin['logo'] ); ?>" alt="" width="24" height="24" loading="lazy" />
				<?php else : ?>
					<span class="coinvoy-coin__logo coinvoy-coin__logo--blank" aria-hidden="true"><?php echo esc_html( substr( strtoupper( $coinvoy_coin['ticker'] ), 0, 1 ) ); ?></span>
				<?php endif; ?>
				<span class="coinvoy-coin__text">
					<span class="coinvoy-coin__ticker"><?php echo esc_html( strtoupper( $coinvoy_coin['ticker'] ) ); ?></span>
					<span class="coinvoy-coin__network"><?php echo esc_html( $coinvoy_network ); ?></span>
				</span>
				<?php if ( ! empty( $estimates[ $coinvoy_id ] ) ) : ?>
					<span class="coinvoy-coin__estimate">≈ <?php echo esc_html( $estimates[ $coinvoy_id ] ); ?></span>
				<?php endif; ?>
			</label>
		<?php endforeach; ?>
	</div>
</fieldset>
