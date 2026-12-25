<?php
/**
 * Beyondweb Protect, Modul «Update»
 *
 * Holt neue Versionen des Plugins aus den Releases auf GitHub (beyondweb-gmbh/beyondweb-protect).
 * WordPress zeigt sie dann wie bei jedem anderen Plugin an: im Backend, in MyKinsta und bei
 * «wp plugin update». Ein Release genuegt, damit alle Websites das Update sehen.
 *
 * Ablauf:
 * - Bei der Update-Pruefung von WordPress (zweimal am Tag) liest das Modul die Datei update.json
 *   des neuesten Release. Sie nennt Version, Pruefsumme (SHA-256) der ZIP und ob die Version
 *   automatisch installiert werden soll.
 * - Die Adresse der ZIP baut das Modul selbst aus der Version, immer im Release dieses Repositorys.
 *   Eine andere Adresse kann update.json nicht vorgeben.
 * - Vor der Installation der neuesten Version laedt das Modul die ZIP selbst herunter und
 *   vergleicht die Pruefsumme. Passt sie nicht, bricht WordPress das Update ab.
 * - Steht in update.json "auto": true, installiert WordPress die Version im Hintergrund selbst
 *   (automatische Updates von WordPress, mit deren Rueckabwicklung bei einem Fehler). Sonst
 *   erscheint sie nur als verfuegbares Update.
 *
 * Abschalten pro Website: wp option update bw_protect_disabled_modules update
 * Dann bietet WordPress keine Updates mehr an. Installieren per WP-CLI geht weiterhin.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin-Datei, wie WordPress sie fuehrt (z. B. beyondweb-protect/beyondweb-protect.php).
 */
function bw_protect_update_plugin_file() {
	return plugin_basename( BW_PROTECT_DIR . '/beyondweb-protect.php' );
}

/**
 * Adresse der ZIP einer Version. Fest im Release dieses Repositorys.
 *
 * @param string $version Version wie 1.2.0.
 */
function bw_protect_update_package( $version ) {
	return 'https://github.com/beyondweb-gmbh/beyondweb-protect/releases/download/v' . $version . '/beyondweb-protect-' . $version . '.zip';
}

/**
 * update.json pruefen. Unbekannte oder ungueltige Angaben fallen weg.
 *
 * @param string $body Inhalt von update.json.
 * @return array|null version, sha256, auto, requires, requires_php. null, wenn unbrauchbar.
 */
function bw_protect_update_parse( $body ) {
	$data = json_decode( (string) $body, true );
	if ( ! is_array( $data ) ) {
		return null;
	}
	$text = static function ( $key, $pattern ) use ( $data ) {
		return isset( $data[ $key ] ) && is_string( $data[ $key ] ) && preg_match( $pattern, $data[ $key ] ) ? $data[ $key ] : '';
	};

	$version = $text( 'version', '/^\d{1,3}\.\d{1,3}\.\d{1,3}\z/' );
	$sha256  = strtolower( $text( 'sha256', '/^[A-Fa-f0-9]{64}\z/' ) );
	if ( '' === $version || '' === $sha256 ) {
		return null;
	}
	return array(
		'version'      => $version,
		'sha256'       => $sha256,
		'auto'         => isset( $data['auto'] ) && true === $data['auto'],
		'requires'     => $text( 'requires', '/^\d{1,2}\.\d{1,2}(\.\d{1,2})?\z/' ),
		'requires_php' => $text( 'requires_php', '/^\d{1,2}\.\d{1,2}(\.\d{1,2})?\z/' ),
	);
}

/**
 * Angaben zum neuesten Release. Zwischengespeichert: 1 Stunde, nach einem Fehler 15 Minuten.
 * WordPress fragt ohnehin nur zweimal am Tag (oder bei «Erneut pruefen»).
 *
 * @param bool $fresh Zwischenspeicher uebergehen.
 * @return array|null Wie bw_protect_update_parse(). null, wenn nicht lesbar.
 */
function bw_protect_update_info( $fresh = false ) {
	$cached = $fresh ? false : get_site_transient( 'bw_protect_update_info' );
	if ( is_array( $cached ) ) {
		return empty( $cached['version'] ) ? null : $cached;
	}

	$info     = null;
	$response = wp_remote_get(
		'https://github.com/beyondweb-gmbh/beyondweb-protect/releases/latest/download/update.json',
		array(
			'timeout'     => 5,
			'redirection' => 5,
			'user-agent'  => 'Beyondweb-Protect/' . BW_PROTECT_VERSION,
		)
	);
	$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	if ( is_wp_error( $response ) ) {
		bw_protect_log( 'Update: update.json nicht erreichbar (' . $response->get_error_code() . ')' );
	} elseif ( 200 !== $code ) {
		bw_protect_log( 'Update: update.json nicht lesbar (Antwort ' . $code . ')' );
	} else {
		$info = bw_protect_update_parse( wp_remote_retrieve_body( $response ) );
		if ( null === $info ) {
			bw_protect_log( 'Update: update.json ungueltig' );
		}
	}

	set_site_transient( 'bw_protect_update_info', $info ? $info : array( 'version' => '' ), $info ? HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS );
	return $info;
}

/**
 * Update anbieten. WordPress ruft diesen Filter fuer Plugins mit «Update URI» auf www.beyondweb.ch
 * und vergleicht die Version selbst mit der installierten.
 */
add_filter(
	'update_plugins_www.beyondweb.ch',
	bw_protect_guard(
		static function ( $update, $plugin_data, $plugin_file ) {
			if ( bw_protect_update_plugin_file() !== $plugin_file ) {
				return $update;
			}
			$info = bw_protect_update_info();
			if ( ! $info ) {
				return $update;
			}
			return array(
				'slug'         => dirname( $plugin_file ),
				'version'      => $info['version'],
				'url'          => 'https://github.com/beyondweb-gmbh/beyondweb-protect/releases/tag/v' . $info['version'],
				'package'      => bw_protect_update_package( $info['version'] ),
				'requires'     => $info['requires'],
				'requires_php' => $info['requires_php'],
				'autoupdate'   => $info['auto'],
			);
		}
	),
	10,
	3
);

/**
 * Pruefsumme der neuesten Version vor der Installation vergleichen. Andere Versionen (z. B. eine
 * aeltere per WP-CLI zum Zurueckgehen) laufen ohne diese Pruefung, wie jede Installation per Adresse.
 */
add_filter(
	'upgrader_pre_download',
	bw_protect_guard(
		static function ( $reply, $package ) {
			if ( false !== $reply || ! is_string( $package )
				|| ! preg_match( '#^https://github\.com/beyondweb-gmbh/beyondweb-protect/releases/download/v(\d{1,3}\.\d{1,3}\.\d{1,3})/beyondweb-protect-\1\.zip\z#', $package, $match ) ) {
				return $reply;
			}
			$info = bw_protect_update_info();
			if ( ! $info || $info['version'] !== $match[1] ) {
				$info = bw_protect_update_info( true );
			}
			if ( ! $info || $info['version'] !== $match[1] ) {
				return $reply;
			}

			if ( ! function_exists( 'download_url' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			$file = download_url( $package, 300 );
			if ( is_wp_error( $file ) ) {
				return $file;
			}
			if ( ! hash_equals( $info['sha256'], (string) hash_file( 'sha256', $file ) ) ) {
				wp_delete_file( $file );
				bw_protect_log( 'Update: Pruefsumme der ZIP ' . $match[1] . ' passt nicht, Update abgebrochen' );
				return new WP_Error( 'bw_protect_update_checksum', 'Beyondweb Protect: Die Prüfsumme der heruntergeladenen ZIP passt nicht. Update abgebrochen.' );
			}
			return $file;
		}
	),
	10,
	2
);
