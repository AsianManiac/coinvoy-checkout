<?php
/**
 * Updates from GitHub releases: WordPress shows "update available" for this plugin like any
 * other, and installs the release's coinvoy-checkout.zip.
 *
 * @package CoinvoyCheckout
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads the latest release of COINVOY_UPDATE_REPO (owner/name) once every 6 hours.
 * Disable with define( 'COINVOY_DISABLE_UPDATES', true ) in wp-config.php.
 */
final class Coinvoy_Updater {

	const CACHE = 'coinvoy_latest_release';

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( defined( 'COINVOY_DISABLE_UPDATES' ) && COINVOY_DISABLE_UPDATES ) {
			return;
		}
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'forget' ), 10, 0 );
	}

	/**
	 * The newest release: version, zip URL, notes, date. Null when GitHub cannot be reached.
	 *
	 * @return array|null
	 */
	public static function latest() {
		$cached = get_site_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached ? $cached : null;
		}
		$response = wp_remote_get(
			'https://api.github.com/repos/' . COINVOY_UPDATE_REPO . '/releases/latest',
			array(
				'timeout' => 8,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'coinvoy-checkout/' . COINVOY_VERSION,
				),
			)
		);
		$data = is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		$zip  = '';
		foreach ( isset( $data['assets'] ) ? (array) $data['assets'] : array() as $asset ) {
			if ( isset( $asset['name'], $asset['browser_download_url'] ) && 'coinvoy-checkout.zip' === $asset['name'] ) {
				$zip = (string) $asset['browser_download_url'];
			}
		}
		$release = ( $data && $zip && ! empty( $data['tag_name'] ) ) ? array(
			'version' => ltrim( (string) $data['tag_name'], 'vV' ),
			'zip'     => $zip,
			'notes'   => isset( $data['body'] ) ? (string) $data['body'] : '',
			'date'    => isset( $data['published_at'] ) ? (string) $data['published_at'] : '',
			'url'     => isset( $data['html_url'] ) ? (string) $data['html_url'] : '',
		) : array();
		// Failures are cached for an hour so a GitHub outage never slows wp-admin down.
		set_site_transient( self::CACHE, $release, $release ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $release ? $release : null;
	}

	/**
	 * Tell WordPress about a newer version.
	 *
	 * @param object $transient update_plugins transient.
	 * @return object
	 */
	public static function inject( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}
		$release = self::latest();
		$item    = (object) array(
			'id'          => COINVOY_UPDATE_REPO,
			'slug'        => 'coinvoy-checkout',
			'plugin'      => COINVOY_BASENAME,
			'new_version' => $release ? $release['version'] : COINVOY_VERSION,
			'url'         => 'https://github.com/' . COINVOY_UPDATE_REPO,
			'package'     => $release ? $release['zip'] : '',
			'requires'    => '6.4',
			'requires_php' => '7.4',
		);
		if ( $release && version_compare( $release['version'], COINVOY_VERSION, '>' ) ) {
			$transient->response[ COINVOY_BASENAME ] = $item;
		} else {
			$transient->no_update[ COINVOY_BASENAME ] = $item;
		}
		return $transient;
	}

	/**
	 * "View details" popup.
	 *
	 * @param false|object|array $result Result.
	 * @param string             $action Action.
	 * @param object             $args   Args.
	 * @return false|object|array
	 */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'coinvoy-checkout' !== $args->slug ) {
			return $result;
		}
		$release = self::latest();
		if ( ! $release ) {
			return $result;
		}
		return (object) array(
			'name'          => 'Coinvoy Checkout for WooCommerce',
			'slug'          => 'coinvoy-checkout',
			'version'       => $release['version'],
			'author'        => 'Coinvoy',
			'homepage'      => 'https://github.com/' . COINVOY_UPDATE_REPO,
			'download_link' => $release['zip'],
			'last_updated'  => $release['date'],
			'requires'      => '6.4',
			'requires_php'  => '7.4',
			'sections'      => array(
				'changelog' => wpautop( esc_html( $release['notes'] ) ),
			),
		);
	}

	/**
	 * Check again after an update.
	 */
	public static function forget() {
		delete_site_transient( self::CACHE );
	}
}
