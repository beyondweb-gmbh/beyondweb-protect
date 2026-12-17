<?php
/**
 * Beyondweb Protect, Modul «Relay»
 *
 * Schickt die fuenf Mails des Moduls «mail» (Anmeldecode, Passwort zuruecksetzen, neues Konto,
 * Passwort geaendert, E-Mail-Adresse geaendert) ueber einen zentralen SMTP-Dienst statt ueber den
 * Versand der Website. Alle anderen Mails der Website bleiben unberuehrt.
 *
 * Konfiguration nur ueber wp-config.php, nie ueber die Datenbank:
 * - BW_PROTECT_RELAY       Zugang als «login:schluessel», base64url-kodiert (A-Z a-z 0-9 - _, ohne =).
 *                          Ohne diese Konstante tut das Modul nichts.
 * - BW_PROTECT_RELAY_HOST  SMTP-Server (optional, Standard siehe bw_protect_relay_host()).
 * - BW_PROTECT_RELAY_FROM  Absenderadresse (optional, Standard siehe bw_protect_relay_from()).
 *
 * Ablauf: Das Modul «mail» kennzeichnet seine Mails. Kurz vor dem Versand prueft dieses Modul im
 * Filter pre_wp_mail, ob genau diese Mail gekennzeichnet ist, und verschickt sie mit einer eigenen
 * PHPMailer-Instanz. Klappt das, versendet weder WordPress noch ein SMTP-Plugin die Mail ein zweites
 * Mal. Scheitert es, laeuft die Mail auf dem normalen Weg der Website (Fallback).
 *
 * Zugang, Server und Inhalt der Mails erscheinen nie in Log oder Ausgabe.
 */

defined( 'ABSPATH' ) || exit;

/**
 * SMTP-Server. Kein Geheimnis, ueberschreibbar mit BW_PROTECT_RELAY_HOST.
 * Ein ungueltiger eigener Wert ergibt '' (kein Versand), damit ein Tippfehler den
 * Zugang nicht an den Standardserver schickt.
 */
function bw_protect_relay_host() {
	if ( ! defined( 'BW_PROTECT_RELAY_HOST' ) ) {
		return 'smtp-relay.brevo.com';
	}
	$host = is_string( BW_PROTECT_RELAY_HOST ) ? strtolower( trim( BW_PROTECT_RELAY_HOST ) ) : '';
	return preg_match( '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/', $host ) ? $host : '';
}

/**
 * Absenderadresse. Kein Geheimnis, ueberschreibbar mit BW_PROTECT_RELAY_FROM.
 */
function bw_protect_relay_from() {
	if ( ! defined( 'BW_PROTECT_RELAY_FROM' ) ) {
		return 'wp@notify.beyondweb.ch';
	}
	$from = is_string( BW_PROTECT_RELAY_FROM ) ? trim( BW_PROTECT_RELAY_FROM ) : '';
	return is_email( $from ) ? $from : ''; // Ungueltig: kein Versand.
}

/**
 * Zugang aus BW_PROTECT_RELAY. Ergebnis nur im Speicher, nie ausgeben oder protokollieren.
 *
 * @return array 'status' (ok, missing, invalid, settings), bei ok zusaetzlich 'login' und 'key'.
 */
function bw_protect_relay_credentials() {
	if ( ! defined( 'BW_PROTECT_RELAY' ) ) {
		return array( 'status' => 'missing' );
	}
	$raw = BW_PROTECT_RELAY;
	if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
		return array( 'status' => 'missing' );
	}
	$raw = trim( $raw );
	if ( ! preg_match( '/^[A-Za-z0-9_-]+$/', $raw ) ) {
		return array( 'status' => 'invalid' );
	}
	$b64 = strtr( $raw, '-_', '+/' );
	$pad = strlen( $b64 ) % 4;
	if ( 1 === $pad ) {
		return array( 'status' => 'invalid' );
	}
	if ( $pad ) {
		$b64 .= str_repeat( '=', 4 - $pad );
	}
	$plain = base64_decode( $b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	if ( ! is_string( $plain ) ) {
		return array( 'status' => 'invalid' );
	}
	$pos = strpos( $plain, ':' );
	if ( false === $pos ) {
		return array( 'status' => 'invalid' );
	}
	$login = substr( $plain, 0, $pos );
	$key   = substr( $plain, $pos + 1 );
	// Keine Steuerzeichen (Zeilenumbrueche wuerden das SMTP-Protokoll stoeren).
	if ( '' === $login || '' === $key || preg_match( '/[\x00-\x20\x7f]/', $login . $key ) ) {
		return array( 'status' => 'invalid' );
	}
	if ( '' === bw_protect_relay_host() || '' === bw_protect_relay_from() ) {
		return array( 'status' => 'settings' ); // Eigener Server oder Absender ungueltig.
	}
	return array(
		'status' => 'ok',
		'login'  => $login,
		'key'    => $key,
	);
}

/**
 * Pause nach einem Fehler bei Verbindung oder Anmeldung, damit die Login-Seite bei einem
 * Ausfall nicht bei jeder Mail auf den Timeout wartet. Waehrend der Pause gilt der normale Versand.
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
 * Stand des Moduls fuer «wp bw-protect mail-status». Gibt nie Zugang oder Server aus.
 *
 * @return array 'active' (bool), 'reason' (leer oder Grund fuer «aus»), 'paused_until' (int).
 */
function bw_protect_relay_status() {
	$creds = bw_protect_relay_credentials();
	$state = array(
		'active'       => false,
		'reason'       => '',
		'paused_until' => 0,
	);
	if ( 'missing' === $creds['status'] ) {
		$state['reason'] = 'kein Schlüssel';
	} elseif ( 'settings' === $creds['status'] ) {
		$state['reason'] = 'BW_PROTECT_RELAY_HOST oder BW_PROTECT_RELAY_FROM ungültig';
	} elseif ( 'ok' !== $creds['status'] ) {
		$state['reason'] = 'Schlüssel ungültig';
	} elseif ( ! function_exists( 'bw_protect_mail_signature' ) ) {
		$state['reason'] = 'Modul mail aus';
	} else {
		$state['active']       = true;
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
 * Ist die Mail laut Kopfzeilen HTML?
 */
function bw_protect_relay_is_html( $headers ) {
	$lines = is_array( $headers ) ? $headers : preg_split( '/\r\n|\r|\n/', (string) $headers );
	foreach ( (array) $lines as $line ) {
		if ( preg_match( '/^\s*content-type:\s*text\/html/i', (string) $line ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Textfassung einer HTML-Mail fuer den Teil text/plain. Die Mails dieses Plugins
 * stehen bewusst schlicht: Absaetze und Kaesten werden zu Absaetzen, Links stehen
 * in den Mails ohnehin als Adresse im Text.
 */
function bw_protect_relay_text( $html ) {
	$text = (string) preg_replace( '#<head\b[^>]*>.*?</head>#is', '', (string) $html );
	$text = (string) preg_replace( '#<br\s*/?>#i', "\n", $text );
	$text = (string) preg_replace( '#</(p|div|h[1-6]|li|tr)>#i', "\n\n", $text );
	$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = (string) preg_replace( "/[ \t]+/", ' ', $text );
	$text = (string) preg_replace( "/ *\n */", "\n", $text );
	$text = (string) preg_replace( "/\n{3,}/", "\n\n", $text );
	return trim( $text );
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
 * Mail ueber den zentralen Dienst verschicken.
 *
 * @param array $atts Felder wie bei wp_mail: to, subject, message, headers, attachments, embeds.
 * @param bool  $live true im normalen Betrieb: Pause beachten und nach Fehler setzen. false nur fuer
 *                    «wp bw-protect relay-test»: ohne Pause, ohne Fallback.
 * @return true|string true bei Erfolg, sonst ein Grund ohne Geheimnisse.
 */
function bw_protect_relay_send( array $atts, $live = true ) {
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
	// Genau ein Empfaenger: So kann ein Teilerfolg (einige Empfaenger abgelehnt) keinen
	// doppelten Versand ueber den Fallback ausloesen.
	$to = bw_protect_relay_recipients( isset( $atts['to'] ) ? $atts['to'] : '' );
	if ( 1 !== count( $to ) ) {
		return 'Empfänger';
	}

	foreach ( array( 'PHPMailer', 'SMTP', 'Exception' ) as $class ) {
		if ( ! class_exists( 'PHPMailer\\PHPMailer\\' . $class ) ) {
			require_once ABSPATH . WPINC . '/PHPMailer/' . $class . '.php';
		}
	}

	$from    = bw_protect_relay_from();
	$name    = function_exists( 'bw_protect_mail_site_name' ) ? bw_protect_mail_site_name() : wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
	$subject = trim( (string) preg_replace( '/[\r\n]+/', ' ', isset( $atts['subject'] ) ? (string) $atts['subject'] : '' ) );
	$message = isset( $atts['message'] ) ? (string) $atts['message'] : '';
	$html    = bw_protect_relay_is_html( isset( $atts['headers'] ) ? $atts['headers'] : '' );
	$start   = microtime( true );
	$stage   = 'Verbindung';

	$mail = new \PHPMailer\PHPMailer\PHPMailer( true );
	try {
		$mail->isSMTP();
		$mail->Host        = bw_protect_relay_host();
		$mail->Port        = 587;
		$mail->SMTPSecure  = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
		$mail->SMTPAutoTLS = true;
		$mail->SMTPAuth    = true;
		$mail->Username    = $creds['login'];
		$mail->Password    = $creds['key'];
		$mail->Timeout     = 5; // Pro Schritt des SMTP-Dialogs.
		$mail->SMTPDebug   = 0;
		$mail->Debugoutput = static function () {}; // Nie etwas aus dem SMTP-Dialog ausgeben.
		$mail->CharSet     = \PHPMailer\PHPMailer\PHPMailer::CHARSET_UTF8;
		$mail->XMailer     = ' '; // Keine Kopfzeile X-Mailer.
		$mail->Hostname    = substr( $from, strrpos( $from, '@' ) + 1 ); // Message-ID auf der Absenderdomain.
		$mail->getSMTPInstance()->Timelimit = 5;

		$mail->setFrom( $from, '' !== $name ? $name : $from );
		$mail->addAddress( $to[0] );
		$mail->Subject = $subject;
		if ( $html ) {
			$mail->isHTML( true );
			$mail->Body    = $message;
			$mail->AltBody = bw_protect_relay_text( $message );
		} else {
			$mail->isHTML( false );
			$mail->Body = $message;
		}

		// Erst Verbindung, STARTTLS und Anmeldung, dann der Versand ueber dieselbe Verbindung.
		// So ist die Einordnung des Fehlers unabhaengig von der Sprache der Fehlermeldung.
		if ( ! $mail->smtpConnect() ) {
			throw new \RuntimeException( 'connect' );
		}
		$stage = 'Versand';
		$mail->send();
	} catch ( \Throwable $error ) {
		$failed = true;
		$mail->smtpClose();
		// Die Meldung von PHPMailer kann Antworten des Servers enthalten: nie protokollieren.
		$reason = 'Verbindung' === $stage ? 'Verbindung oder Anmeldung' : 'Versand';
		$slow   = microtime( true ) - $start >= 5;
		if ( $live && ( 'Verbindung' === $stage || $slow ) ) {
			set_transient( 'bw_protect_relay_pause', time() + 5 * MINUTE_IN_SECONDS, 5 * MINUTE_IN_SECONDS );
		}
		bw_protect_log(
			'Relay: Versand fehlgeschlagen (' . $reason . ( $slow ? ', Zeitüberschreitung' : '' ) . '), '
			. ( $live ? 'normaler Versand der Website übernimmt' : 'Testmail, kein Fallback' )
			. '. Empfänger: ' . bw_protect_relay_mask( $to[0] )
		);
		return $reason;
	}
	$mail->smtpClose();

	// Wie wp_mail() nach erfolgreichem Versand. Ein Fehler in fremdem Code darf nicht dazu
	// fuehren, dass die bereits verschickte Mail ueber den Fallback ein zweites Mal hinausgeht.
	try {
		do_action(
			'wp_mail_succeeded',
			array(
				'to'          => $to,
				'subject'     => $subject,
				'message'     => $message,
				'headers'     => isset( $atts['headers'] ) ? $atts['headers'] : '',
				'attachments' => array(),
				'embeds'      => array(),
			)
		);
	} catch ( \Throwable $error ) {
		bw_protect_log( 'Relay: Fehler in einer Aktion nach dem Versand, Mail ist verschickt.' );
	}

	return true;
}

add_filter( 'pre_wp_mail', bw_protect_guard( 'bw_protect_relay_pre_wp_mail' ), 1, 2 );

/**
 * Gekennzeichnete Mails des Moduls «mail» ueber den zentralen Dienst schicken.
 * true: verschickt, WordPress und SMTP-Plugins senden nicht mehr. null: normaler Weg.
 */
function bw_protect_relay_pre_wp_mail( $result, $atts = array() ) {
	$expected = isset( $GLOBALS['bw_protect_mail_relay'] ) ? (string) $GLOBALS['bw_protect_mail_relay'] : '';
	unset( $GLOBALS['bw_protect_mail_relay'] ); // Gilt nur fuer diesen einen Versand.

	if ( null !== $result || '' === $expected || ! is_array( $atts ) || ! function_exists( 'bw_protect_mail_signature' ) ) {
		return $result;
	}
	if ( ! hash_equals( $expected, bw_protect_mail_signature( $atts ) ) ) {
		return $result; // Eine andere Mail als die gekennzeichnete: unberuehrt lassen.
	}
	return true === bw_protect_relay_send( $atts ) ? true : $result;
}
