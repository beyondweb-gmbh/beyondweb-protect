<?php
/**
 * Beyondweb Protect, Modul «Relay»
 *
 * Ersatzweg fuer die fuenf Login-Mails des Moduls «mail» (Anmeldecode, Passwort zuruecksetzen,
 * neues Konto, Passwort geaendert, E-Mail-Adresse geaendert). Alle anderen Mails der Website
 * (Formulare, Shop, Hinweise an den Admin usw.) laufen nie ueber diesen Weg.
 *
 * Die Website kennt keinen Zugang zu einem Mailanbieter. Sie schickt nur Mailart, Empfaenger und
 * die variablen Werte (Code, Link) per HTTPS an eine Vermittlungsstelle von Beyondweb (n8n).
 * Dort entsteht die Mail aus festen Vorlagen und geht ueber den Mailanbieter hinaus.
 *
 * Wann der Ersatzweg greift:
 * - Die Website hat kein eigenes SMTP (kein SMTP-Plugin eingerichtet): Login-Mails gehen direkt
 *   ueber die Vermittlungsstelle. Scheitert das, laeuft die Mail auf dem normalen Weg der Website.
 * - Die Website hat ein eigenes SMTP: Login-Mails gehen dort hinaus. Nur wenn dieser Versand
 *   scheitert, geht die Mail anschliessend ueber die Vermittlungsstelle.
 * - Mit BW_PROTECT_RELAY_ALWAYS = true gehen Login-Mails auch bei eigenem SMTP zuerst ueber die
 *   Vermittlungsstelle (z. B. wenn Microsoft 365 die Mails des Kunden-SMTP zurueckhaelt).
 *
 * Anmeldung (ohne Schluessel pro Website):
 * - Die Website meldet sich selbst bei der Vermittlungsstelle an, im Hintergrund per WP-Cron, nur
 *   in der Produktivumgebung (wp_get_environment_type() = production). Sie schickt ihre Domain,
 *   ihre Adresse von admin-ajax.php und einen Zufallswert, den sie sich fuer 5 Minuten merkt.
 * - Die Vermittlungsstelle prueft die Domain gegen die Liste der von Beyondweb betreuten Websites
 *   und schickt das Token der Domain an admin-ajax.php dieser Domain zurueck, zusammen mit dem
 *   Zufallswert. Nur wenn dieser passt, speichert die Website das Token (Option
 *   bw_protect_relay_token). Das Token geht so nur an die Domain selbst, nie an den Absender
 *   der Anfrage.
 * - Scheitert die Anmeldung, folgt der naechste Versuch nach 1, 2, 4 ... hoechstens 24 Stunden.
 *   Lehnt die Vermittlungsstelle das Token spaeter ab (z. B. nach neuem Master-Geheimnis), loescht
 *   die Website es und meldet sich neu an.
 *
 * Optionale Konstanten in wp-config.php:
 * - BW_PROTECT_RELAY_ALWAYS  true: Login-Mails immer zuerst ueber die Vermittlungsstelle.
 * - BW_PROTECT_RELAY_URL     Andere Adresse der Vermittlungsstelle, nur https (Tests). Die Adresse
 *                            der Anmeldung leitet sich daraus ab (.../protect-enroll).
 * Die Konstante BW_PROTECT_RELAY aus Version 1.1.0 wird nicht mehr verwendet.
 *
 * Token und Inhalt der Mails erscheinen nie in Log oder Ausgabe.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adresse der Vermittlungsstelle. Kein Geheimnis: Ohne gueltiges Token pro Domain verschickt sie nichts.
 * Ein ungueltiger eigener Wert ergibt '' (kein Versand).
 */
function bw_protect_relay_url() {
	if ( ! defined( 'BW_PROTECT_RELAY_URL' ) ) {
		return 'https://beyondweb.app.n8n.cloud/webhook/protect-login-mail';
	}
	$url = is_string( BW_PROTECT_RELAY_URL ) ? trim( BW_PROTECT_RELAY_URL ) : '';
	$host = wp_parse_url( $url, PHP_URL_HOST );
	return 0 === strpos( $url, 'https://' ) && is_string( $host ) && '' !== $host && ! preg_match( '/[\s<>"]/', $url ) ? $url : '';
}

/**
 * Adresse fuer die Anmeldung der Website, abgeleitet aus der Adresse der Vermittlungsstelle.
 * '' wenn keine gueltige Adresse vorliegt.
 */
function bw_protect_relay_enroll_url() {
	$url = bw_protect_relay_url();
	if ( '' === $url || ! preg_match( '#/protect-login-mail$#', $url ) ) {
		return '';
	}
	return (string) preg_replace( '#/protect-login-mail$#', '/protect-enroll', $url );
}

/**
 * Token dieser Website aus der Anmeldung. Nur im Speicher, nie ausgeben oder protokollieren.
 *
 * @return array 'status' (ok, missing, invalid, settings), bei ok zusaetzlich 'token'.
 */
function bw_protect_relay_credentials() {
	$raw = get_option( 'bw_protect_relay_token', '' );
	if ( ! is_string( $raw ) || '' === $raw ) {
		return array( 'status' => 'missing' );
	}
	if ( ! preg_match( '/^[A-Za-z0-9_-]{43}\z/', $raw ) ) {
		return array( 'status' => 'invalid' );
	}
	if ( '' === bw_protect_relay_url() ) {
		return array( 'status' => 'settings' );
	}
	return array(
		'status' => 'ok',
		'token'  => $raw,
	);
}

/**
 * Domain dieser Website, so wie die Vermittlungsstelle das Token prueft: klein, ohne «www.».
 */
function bw_protect_relay_site() {
	$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
}

/**
 * Login-Mails trotz eigenem SMTP immer zuerst ueber die Vermittlungsstelle?
 */
function bw_protect_relay_always() {
	return defined( 'BW_PROTECT_RELAY_ALWAYS' ) && true === BW_PROTECT_RELAY_ALWAYS;
}

/**
 * Wert aus den Einstellungen von WP Mail SMTP bzw. Easy WP SMTP, ueber deren Options-Klasse
 * (beruecksichtigt Konstanten in wp-config.php), sonst aus der gespeicherten Option.
 */
function bw_protect_relay_wpms_get( $class, $option, $group, $key ) {
	if ( class_exists( $class ) && is_callable( array( $class, 'init' ) ) ) {
		$options = call_user_func( array( $class, 'init' ) );
		if ( is_object( $options ) && is_callable( array( $options, 'get' ) ) ) {
			return $options->get( $group, $key );
		}
	}
	$stored = get_option( $option, array() );
	return is_array( $stored ) && isset( $stored[ $group ][ $key ] ) ? $stored[ $group ][ $key ] : null;
}

/**
 * WP Mail SMTP und Easy WP SMTP uebernehmen den Versand? Gleiche Regeln wie «mail-status».
 */
function bw_protect_relay_wpms_active( $class, $option, $need_from ) {
	$mailer = bw_protect_relay_wpms_get( $class, $option, 'mail', 'mailer' );
	if ( ! is_string( $mailer ) || '' === $mailer || 'mail' === $mailer ) {
		return false;
	}
	if ( 'smtp' === $mailer && '' === trim( (string) bw_protect_relay_wpms_get( $class, $option, 'smtp', 'host' ) ) ) {
		return false;
	}
	if ( $need_from && (
		'' === trim( (string) bw_protect_relay_wpms_get( $class, $option, 'mail', 'from_email' ) )
		|| '' === trim( (string) bw_protect_relay_wpms_get( $class, $option, 'mail', 'from_name' ) )
	) ) {
		return false;
	}
	return true;
}

/**
 * Hat die Website ein eigenes SMTP eingerichtet? Gleiche Erkennung wie «wp bw-protect mail-status»,
 * nur fuer geladene Plugins. Ueberschreibbar mit dem Filter «bw_protect_relay_has_smtp».
 *
 * @return string Name des Plugins oder '' (kein eigenes SMTP, Versand ueber den Server).
 */
function bw_protect_relay_smtp() {
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$found = '';

	// FluentSMTP: Standardverbindung (ohne gueltige Angabe die erste) mit einem anderen Anbieter
	// als «PHP mail». Auch im Simulationsmodus gilt FluentSMTP als eigenes SMTP: Dann soll keine
	// Login-Mail echt hinausgehen.
	if ( defined( 'FLUENTMAIL' ) ) {
		$settings    = get_option( 'fluentmail-settings', array() );
		$connections = is_array( $settings ) && isset( $settings['connections'] ) && is_array( $settings['connections'] ) ? $settings['connections'] : array();
		if ( $connections ) {
			$default  = isset( $settings['misc']['default_connection'] ) && is_scalar( $settings['misc']['default_connection'] ) ? (string) $settings['misc']['default_connection'] : '';
			$conn     = '' !== $default && isset( $connections[ $default ] ) ? $connections[ $default ] : reset( $connections );
			$provider = is_array( $conn ) && isset( $conn['provider_settings']['provider'] ) && is_string( $conn['provider_settings']['provider'] ) ? $conn['provider_settings']['provider'] : '';
			if ( '' !== $provider && 'default' !== $provider ) {
				$found = 'FluentSMTP';
			}
		}
	}

	if ( '' === $found && defined( 'WPMS_PLUGIN_VER' ) && bw_protect_relay_wpms_active( 'WPMailSMTP\Options', 'wp_mail_smtp', false ) ) {
		$found = 'WP Mail SMTP';
	}

	if ( '' === $found && defined( 'EasyWPSMTP_PLUGIN_VERSION' ) && bw_protect_relay_wpms_active( 'EasyWPSMTP\Options', 'easy_wp_smtp', true ) ) {
		$found = 'Easy WP SMTP';
	}

	// ASE (Free und Pro): Modul «Email Delivery».
	if ( '' === $found && defined( 'ASENHA_VERSION' ) ) {
		$ase = get_option( 'admin_site_enhancements', array() );
		if ( is_array( $ase ) && ! empty( $ase['smtp_email_delivery'] ) ) {
			$found = 'ASE Email Delivery';
		}
	}

	$found = apply_filters( 'bw_protect_relay_has_smtp', $found );
	$cache = is_string( $found ) ? $found : ( $found ? 'eigenes SMTP' : '' );
	return $cache;
}

/**
 * Pause nach einem Fehler der Vermittlungsstelle, damit die Login-Seite bei einem Ausfall nicht
 * bei jeder Mail auf den Timeout wartet. Waehrend der Pause gilt der normale Versand.
 *
 * @return int Zeitpunkt (Unix), bis zu dem pausiert wird, oder 0.
 */
function bw_protect_relay_paused_until() {
	if ( wp_using_ext_object_cache() ) {
		$until = get_transient( 'bw_protect_relay_pause' );
	} else {
		// Nur lesen: get_transient() wuerde ein abgelaufenes Transient aus der Datenbank loeschen,
		// und «wp bw-protect mail-status» schreibt nichts.
		$until = get_option( '_transient_bw_protect_relay_pause' );
	}
	return is_numeric( $until ) && (int) $until > time() ? (int) $until : 0;
}

/**
 * Stand des Moduls fuer «wp bw-protect mail-status». Gibt nie das Token aus.
 *
 * @return array 'active' (bool), 'reason' (leer oder Grund fuer «aus»), 'mode', 'smtp', 'paused_until',
 *               'next_enroll' (Unix-Zeit des naechsten Anmeldeversuchs oder 0), 'legacy' (alte Konstante gesetzt).
 */
function bw_protect_relay_status() {
	$creds = bw_protect_relay_credentials();
	$next  = wp_next_scheduled( 'bw_protect_relay_enroll' );
	$state = array(
		'active'       => false,
		'reason'       => '',
		'mode'         => '',
		'smtp'         => '',
		'paused_until' => 0,
		'next_enroll'  => $next ? (int) $next : 0,
		'legacy'       => defined( 'BW_PROTECT_RELAY' ),
	);
	if ( 'missing' === $creds['status'] ) {
		$state['reason'] = 'production' === wp_get_environment_type() ? 'noch nicht angemeldet' : 'keine Produktivumgebung, keine Anmeldung';
	} elseif ( 'settings' === $creds['status'] ) {
		$state['reason'] = 'BW_PROTECT_RELAY_URL ungültig';
	} elseif ( 'ok' !== $creds['status'] ) {
		$state['reason'] = 'Token ungültig';
	} elseif ( ! function_exists( 'bw_protect_mail_signature' ) ) {
		$state['reason'] = 'Modul mail aus';
	} else {
		$state['active']       = true;
		$state['smtp']         = bw_protect_relay_smtp();
		$state['mode']         = bw_protect_relay_always() ? 'immer' : ( '' === $state['smtp'] ? 'direkt' : 'ersatz' );
		$state['paused_until'] = bw_protect_relay_paused_until();
	}
	return $state;
}

/**
 * Adresse fuer das Log kuerzen: j***@example.ch.
 */
function bw_protect_relay_mask( $address ) {
	$address = (string) $address;
	$pos     = strrpos( $address, '@' );
	if ( false === $pos || 0 === $pos ) {
		return '***';
	}
	return substr( $address, 0, 1 ) . '***' . substr( $address, $pos );
}

/**
 * Empfaenger aus dem Feld «to» von wp_mail (Text mit Kommas oder Liste, auch «Name <adresse>»).
 *
 * @return string[] Gueltige Adressen.
 */
function bw_protect_relay_recipients( $to ) {
	$list = is_array( $to ) ? $to : explode( ',', (string) $to );
	$out  = array();
	foreach ( $list as $entry ) {
		$entry = trim( (string) $entry );
		if ( preg_match( '/<([^<>]+)>\s*$/', $entry, $match ) ) {
			$entry = trim( $match[1] );
		}
		if ( '' !== $entry && is_email( $entry ) ) {
			$out[] = $entry;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * Kopfzeilen, bei denen die Mail auf dem normalen Weg bleibt: Kopien an weitere Empfaenger.
 * Die Mails dieses Plugins haben keine. Setzt ein anderes Plugin solche Kopien (z. B. «BCC an
 * Admin»), sollen sie wie bisher ankommen.
 */
function bw_protect_relay_has_copies( $headers ) {
	$lines = is_array( $headers ) ? $headers : preg_split( '/\r\n|\r|\n/', (string) $headers );
	foreach ( (array) $lines as $line ) {
		if ( preg_match( '/^\s*b?cc\s*:\s*\S/i', (string) $line ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Mail ueber die Vermittlungsstelle verschicken.
 *
 * @param array $payload Mailart und Werte aus dem Modul «mail» (type, lang, site_name, Werte).
 * @param array $atts    Felder wie bei wp_mail: to, headers, attachments, embeds.
 * @param bool  $live    true im normalen Betrieb: Pause beachten und nach Fehler setzen. false nur fuer
 *                       «wp bw-protect relay-test»: ohne Pause.
 * @return true|string true bei Erfolg, sonst ein Grund ohne Geheimnisse.
 */
function bw_protect_relay_send( array $payload, array $atts, $live = true ) {
	static $failed = false; // Nach einem Fehler in dieser Anfrage nicht erneut warten.

	$creds = bw_protect_relay_credentials();
	if ( 'ok' !== $creds['status'] ) {
		return 'Konfiguration';
	}
	if ( $live && ( $failed || bw_protect_relay_paused_until() ) ) {
		return 'Pause';
	}
	if ( ! empty( $atts['attachments'] ) || ! empty( $atts['embeds'] ) ) {
		return 'Anhang'; // Die Mails dieses Plugins haben keine Anhaenge und keine eingebetteten Bilder.
	}
	if ( bw_protect_relay_has_copies( isset( $atts['headers'] ) ? $atts['headers'] : '' ) ) {
		return 'Kopie';
	}
	// Genau ein Empfaenger, so wie bei allen Login-Mails.
	$to = bw_protect_relay_recipients( isset( $atts['to'] ) ? $atts['to'] : '' );
	if ( 1 !== count( $to ) ) {
		return 'Empfänger';
	}

	$body = $payload;
	$body['to']   = $to[0];
	$body['site'] = bw_protect_relay_site();

	$start    = microtime( true );
	$response = wp_remote_post(
		bw_protect_relay_url(),
		array(
			'timeout'     => 5,
			'redirection' => 0,
			'httpversion' => '1.1',
			'user-agent'  => 'Beyondweb-Protect/' . ( defined( 'BW_PROTECT_VERSION' ) ? BW_PROTECT_VERSION : '1' ),
			'headers'     => array(
				'Authorization' => 'Bearer ' . $creds['token'],
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
			'body'        => wp_json_encode( $body ),
		)
	);

	$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	$data = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );
	if ( 200 === $code && is_array( $data ) && isset( $data['ok'] ) && true === $data['ok'] ) {
		return true;
	}

	if ( 0 === $code ) {
		$reason = microtime( true ) - $start >= 5 ? 'Zeitüberschreitung' : 'keine Verbindung';
	} else {
		$reason = 'Antwort ' . $code;
		if ( is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) && preg_match( '/^[a-z_]{1,40}$/', $data['error'] ) ) {
			$reason .= ' ' . $data['error'];
		}
	}
	// Bei Ausfall oder abgelehntem Token pausieren. Nicht bei Ablehnung einer einzelnen Mail
	// (Limit erreicht, Wert ungueltig): Die naechste Mail kann wieder durchgehen.
	if ( 0 === $code || $code >= 500 || in_array( $code, array( 401, 403, 404 ), true ) ) {
		$failed = true;
	}
	// Token nicht mehr gueltig (z. B. neues Master-Geheimnis): verwerfen, die Website meldet sich neu an.
	if ( 401 === $code && is_array( $data ) && isset( $data['error'] ) && 'token' === $data['error'] ) {
		delete_option( 'bw_protect_relay_token' );
	}
	if ( $live && $failed ) {
		set_transient( 'bw_protect_relay_pause', time() + 5 * MINUTE_IN_SECONDS, 5 * MINUTE_IN_SECONDS );
	}
	bw_protect_log( 'Relay: Versand über die Vermittlungsstelle fehlgeschlagen (' . $reason . '). Empfänger: ' . bw_protect_relay_mask( $to[0] ) );
	return $reason;
}

/**
 * Nach erfolgreichem Versand ueber die Vermittlungsstelle wie wp_mail() melden. Ein Fehler in
 * fremdem Code darf nicht dazu fuehren, dass die Mail ein zweites Mal hinausgeht.
 */
function bw_protect_relay_succeeded( array $atts ) {
	try {
		do_action(
			'wp_mail_succeeded',
			array(
				'to'          => bw_protect_relay_recipients( isset( $atts['to'] ) ? $atts['to'] : '' ),
				'subject'     => isset( $atts['subject'] ) ? (string) $atts['subject'] : '',
				'message'     => isset( $atts['message'] ) ? (string) $atts['message'] : '',
				'headers'     => isset( $atts['headers'] ) ? $atts['headers'] : '',
				'attachments' => array(),
				'embeds'      => array(),
			)
		);
	} catch ( \Throwable $error ) {
		bw_protect_log( 'Relay: Fehler in einer Aktion nach dem Versand, Mail ist verschickt.' );
	}
}

/**
 * Gekennzeichnete Login-Mail zu diesen Feldern, sonst null. $consume entfernt die Kennung,
 * damit sie nur fuer genau einen Versand gilt.
 */
function bw_protect_relay_match( $atts, $consume ) {
	$pending = isset( $GLOBALS['bw_protect_mail_relay'] ) ? $GLOBALS['bw_protect_mail_relay'] : null;
	if ( $consume ) {
		unset( $GLOBALS['bw_protect_mail_relay'] );
	}
	if ( ! is_array( $pending ) || empty( $pending['payload'] ) || ! is_array( $atts ) || ! function_exists( 'bw_protect_mail_signature' ) ) {
		return null;
	}
	return hash_equals( (string) $pending['signature'], bw_protect_mail_signature( $atts ) ) ? $pending['payload'] : null;
}

add_filter( 'pre_wp_mail', bw_protect_guard( 'bw_protect_relay_pre_wp_mail' ), 1, 2 );

/**
 * Ohne eigenes SMTP (oder mit BW_PROTECT_RELAY_ALWAYS): Login-Mail direkt ueber die
 * Vermittlungsstelle. true: verschickt, WordPress sendet nicht mehr. Sonst normaler Weg.
 * Mit eigenem SMTP bleibt die Mail hier unberuehrt, siehe bw_protect_relay_failed().
 */
function bw_protect_relay_pre_wp_mail( $result, $atts = array() ) {
	if ( null !== $result ) {
		return $result;
	}
	$GLOBALS['bw_protect_relay_used'] = false;
	if ( ! bw_protect_relay_always() && '' !== bw_protect_relay_smtp() ) {
		return $result; // Eigenes SMTP: Kennung bleibt fuer den Ersatzweg bei einem Fehler.
	}
	$payload = bw_protect_relay_match( $atts, true );
	if ( null === $payload ) {
		return $result;
	}
	$GLOBALS['bw_protect_relay_used'] = true;
	if ( true !== bw_protect_relay_send( $payload, $atts ) ) {
		return $result; // Fallback: normaler Versand der Website.
	}
	bw_protect_relay_succeeded( $atts );
	return true;
}

add_action( 'wp_mail_failed', bw_protect_guard( 'bw_protect_relay_failed' ), 10, 1 );

/**
 * Eigenes SMTP hat eine Login-Mail nicht verschicken koennen: jetzt die Vermittlungsstelle.
 * Greift nicht, wenn die Vermittlungsstelle fuer diese Mail schon versucht wurde.
 */
function bw_protect_relay_failed( $error ) {
	$used = ! empty( $GLOBALS['bw_protect_relay_used'] );
	unset( $GLOBALS['bw_protect_relay_used'] );
	if ( $used || ! ( $error instanceof WP_Error ) ) {
		unset( $GLOBALS['bw_protect_mail_relay'] );
		return $error;
	}
	$atts    = $error->get_error_data();
	$payload = bw_protect_relay_match( $atts, true );
	if ( null === $payload ) {
		return $error;
	}
	if ( true === bw_protect_relay_send( $payload, $atts ) ) {
		$to = bw_protect_relay_recipients( isset( $atts['to'] ) ? $atts['to'] : '' );
		bw_protect_log( 'Relay: eigenes SMTP fehlgeschlagen, Login-Mail über die Vermittlungsstelle verschickt. Empfänger: ' . bw_protect_relay_mask( $to ? $to[0] : '' ) );
		bw_protect_relay_succeeded( $atts );
	}
	return $error;
}

/**
 * Zufallswert in base64url (43 Zeichen bei 32 Byte).
 */
function bw_protect_relay_random() {
	return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
}

/**
 * Bei der Vermittlungsstelle anmelden. Das Token kommt nicht in der Antwort, sondern per Rueckruf an
 * admin-ajax.php dieser Domain (bw_protect_relay_receive).
 *
 * @return true|string true, wenn das Token jetzt gespeichert ist, sonst ein Grund ohne Geheimnisse.
 */
function bw_protect_relay_enroll() {
	if ( 'production' !== wp_get_environment_type() ) {
		return 'keine Produktivumgebung';
	}
	$url = bw_protect_relay_enroll_url();
	if ( '' === $url ) {
		return 'Konfiguration';
	}

	$nonce = bw_protect_relay_random();
	set_transient( 'bw_protect_relay_enroll', hash( 'sha256', $nonce ), 5 * MINUTE_IN_SECONDS );

	$response = wp_remote_post(
		$url,
		array(
			'timeout'     => 20,
			'redirection' => 0,
			'httpversion' => '1.1',
			'user-agent'  => 'Beyondweb-Protect/' . ( defined( 'BW_PROTECT_VERSION' ) ? BW_PROTECT_VERSION : '1' ),
			'headers'     => array(
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			),
			'body'        => wp_json_encode(
				array(
					'site'     => bw_protect_relay_site(),
					'callback' => admin_url( 'admin-ajax.php' ),
					'nonce'    => $nonce,
				)
			),
		)
	);
	delete_transient( 'bw_protect_relay_enroll' );

	$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	$data = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );

	// Den Rueckruf hat ein anderer PHP-Prozess gespeichert: Zwischenspeicher dieser Anfrage verwerfen.
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	wp_cache_delete( 'bw_protect_relay_token', 'options' );
	$stored = 'ok' === bw_protect_relay_credentials()['status'];

	if ( 200 === $code && is_array( $data ) && isset( $data['ok'] ) && true === $data['ok'] && $stored ) {
		delete_transient( 'bw_protect_relay_pause' );
		return true;
	}
	if ( 0 === $code ) {
		return is_wp_error( $response ) ? 'keine Verbindung (' . $response->get_error_code() . ')' : 'keine Verbindung';
	}
	$reason = 'Antwort ' . $code;
	if ( is_array( $data ) && isset( $data['error'] ) && is_string( $data['error'] ) && preg_match( '/^[a-z_]{1,40}$/', $data['error'] ) ) {
		$reason .= ' ' . $data['error'];
	} elseif ( 200 === $code ) {
		$reason .= ', Token nicht gespeichert';
	}
	return $reason;
}

/**
 * Rueckruf der Vermittlungsstelle mit dem Token (admin-ajax.php, auch ohne Anmeldung). Speichert das
 * Token nur, wenn der Zufallswert zur laufenden Anmeldung dieser Website passt.
 */
function bw_protect_relay_receive() {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- Pruefung ueber den Zufallswert der Anmeldung.
	$nonce = isset( $_POST['nonce'] ) && is_string( $_POST['nonce'] ) ? wp_unslash( $_POST['nonce'] ) : '';
	$token = isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? wp_unslash( $_POST['token'] ) : '';
	// phpcs:enable
	$expected = get_transient( 'bw_protect_relay_enroll' );

	if ( ! preg_match( '/^[A-Za-z0-9_-]{43}\z/', $nonce ) || ! preg_match( '/^[A-Za-z0-9_-]{43}\z/', $token )
		|| ! is_string( $expected ) || ! hash_equals( $expected, hash( 'sha256', $nonce ) ) ) {
		wp_send_json( array( 'ok' => false ), 403 );
	}
	delete_transient( 'bw_protect_relay_enroll' );
	update_option( 'bw_protect_relay_token', $token, true );
	wp_send_json( array( 'ok' => true ), 200 );
}
add_action( 'wp_ajax_nopriv_bw_protect_relay_token', bw_protect_guard( 'bw_protect_relay_receive' ) );
add_action( 'wp_ajax_bw_protect_relay_token', bw_protect_guard( 'bw_protect_relay_receive' ) );

/**
 * Anmeldung im Hintergrund einplanen, solange kein Token gespeichert ist. Prueft zuerst den
 * geplanten Termin (ohne Datenbankabfrage), damit normale Seitenaufrufe nichts kosten.
 */
function bw_protect_relay_schedule() {
	if ( wp_next_scheduled( 'bw_protect_relay_enroll' ) || 'production' !== wp_get_environment_type() ) {
		return;
	}
	$status = bw_protect_relay_credentials()['status'];
	if ( 'missing' !== $status && 'invalid' !== $status ) {
		return;
	}
	wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'bw_protect_relay_enroll' );
}
add_action( 'init', bw_protect_guard( 'bw_protect_relay_schedule' ), 20 );

/**
 * Geplante Anmeldung. Nach einem Fehler naechster Versuch nach 1, 2, 4 ... hoechstens 24 Stunden.
 */
function bw_protect_relay_enroll_cron() {
	if ( 'ok' === bw_protect_relay_credentials()['status'] ) {
		delete_option( 'bw_protect_relay_enroll_fails' );
		return;
	}
	$result = bw_protect_relay_enroll();
	if ( true === $result ) {
		delete_option( 'bw_protect_relay_enroll_fails' );
		return;
	}
	if ( 'keine Produktivumgebung' === $result ) {
		return;
	}
	$fails = (int) get_option( 'bw_protect_relay_enroll_fails', 0 ) + 1;
	update_option( 'bw_protect_relay_enroll_fails', $fails, false );
	$hours = (int) min( 24, pow( 2, min( $fails - 1, 5 ) ) );
	wp_schedule_single_event( time() + $hours * HOUR_IN_SECONDS, 'bw_protect_relay_enroll' );
	bw_protect_log( 'Relay: Anmeldung bei der Vermittlungsstelle fehlgeschlagen (' . $result . '), nächster Versuch in ' . $hours . ' h' );
}
add_action( 'bw_protect_relay_enroll', bw_protect_guard( 'bw_protect_relay_enroll_cron' ) );
