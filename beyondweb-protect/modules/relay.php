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
 */
function bw_protect_relay_host() {
	if ( defined( 'BW_PROTECT_RELAY_HOST' ) && is_string( BW_PROTECT_RELAY_HOST ) ) {
		$host = strtolower( trim( BW_PROTECT_RELAY_HOST ) );
		if ( preg_match( '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/', $host ) ) {
			return $host;
		}
	}
	return 'smtp-relay.brevo.com';
}

/**
 * Absenderadresse. Kein Geheimnis, ueberschreibbar mit BW_PROTECT_RELAY_FROM.
 */
function bw_protect_relay_from() {
	if ( defined( 'BW_PROTECT_RELAY_FROM' ) && is_string( BW_PROTECT_RELAY_FROM ) ) {
		$from = trim( BW_PROTECT_RELAY_FROM );
		if ( is_email( $from ) ) {
			return $from;
		}
	}
	return 'wp@notify.beyondweb.ch';
}

/**
 * Zugang aus BW_PROTECT_RELAY. Ergebnis nur im Speicher, nie ausgeben oder protokollieren.
 *
 * @return array 'status' (ok, missing, invalid), bei ok zusaetzlich 'login' und 'key'.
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
	$until = get_transient( 'bw_protect_relay_pause' );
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
 * Mail ueber den zentralen Dienst verschicken.
 *
 * @param array $atts       Felder wie bei wp_mail: to, subject, message, headers, attachments.
 * @param bool  $use_pause  Pause nach Fehler beachten (aus nur fuer «wp bw-protect relay-test»).
 * @return true|string true bei Erfolg, sonst ein Grund ohne Geheimnisse
 *                     (config, pause, recipient, attachments, Verbindung, Anmeldung, Empfaenger, Versand).
 */
function bw_protect_relay_send( array $atts, $use_pause = true ) {
	static $failed = false; // Nach einem Fehler in dieser Anfrage nicht erneut warten.

	$creds = bw_protect_relay_credentials();
	if ( 'ok' !== $creds['status'] ) {
		return 'config';
	}
	if ( $use_pause && ( $failed || bw_protect_relay_paused_until() ) ) {
		return 'pause';
	}
	if ( ! empty( $atts['attachments'] ) || ! empty( $atts['embeds'] ) ) {
		return 'attachments'; // Die Mails dieses Plugins haben keine Anhaenge und keine eingebetteten Bilder.
	}
	$to = bw_protect_relay_recipients( isset( $atts['to'] ) ? $atts['to'] : '' );
	if ( ! $to ) {
		return 'recipient';
	}

	if ( ! class_exists( '\PHPMailer\PHPMailer\PHPMailer' ) ) {
		require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
		require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
		require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
	}

	$from    = bw_protect_relay_from();
	$name    = function_exists( 'bw_protect_mail_site_name' ) ? bw_protect_mail_site_name() : wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
	$subject = trim( (string) preg_replace( '/[\r\n]+/', ' ', isset( $atts['subject'] ) ? (string) $atts['subject'] : '' ) );
	$message = isset( $atts['message'] ) ? (string) $atts['message'] : '';
	$html    = bw_protect_relay_is_html( isset( $atts['headers'] ) ? $atts['headers'] : '' );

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
		$mail->Timeout     = 10;
		$mail->SMTPDebug   = 0;
		$mail->Debugoutput = static function () {}; // Nie etwas aus dem SMTP-Dialog ausgeben.
		$mail->CharSet     = \PHPMailer\PHPMailer\PHPMailer::CHARSET_UTF8;
		$mail->XMailer     = ' '; // Keine Kopfzeile X-Mailer.
		$mail->Hostname    = substr( $from, strrpos( $from, '@' ) + 1 ); // Message-ID auf der Absenderdomain.
		$mail->getSMTPInstance()->Timelimit = 10;

		$mail->setFrom( $from, '' !== $name ? $name : $from );
		foreach ( $to as $address ) {
			$mail->addAddress( $address );
		}
		$mail->Subject = $subject;
		if ( $html ) {
			$mail->isHTML( true );
			$mail->Body    = $message;
			$mail->AltBody = bw_protect_relay_text( $message );
		} else {
			$mail->isHTML( false );
			$mail->Body = $message;
		}

		$mail->send();
	} catch ( \Throwable $error ) {
		$failed = true;
		$reason = bw_protect_relay_reason( $error->getMessage() );
		if ( in_array( $reason, array( 'Verbindung', 'Anmeldung' ), true ) ) {
			set_transient( 'bw_protect_relay_pause', time() + 5 * MINUTE_IN_SECONDS, 5 * MINUTE_IN_SECONDS );
		}
		bw_protect_log( 'Relay: Versand fehlgeschlagen (' . $reason . '), normaler Versand der Website übernimmt. Empfänger: ' . implode( ', ', array_map( 'bw_protect_relay_mask', $to ) ) );
		$mail->smtpClose();
		return $reason;
	}
	$mail->smtpClose();

	/** Wie wp_mail() nach erfolgreichem Versand. */
	do_action(
		'wp_mail_succeeded',
		array(
			'to'          => $to,
			'subject'     => $subject,
			'message'     => $message,
			'headers'     => isset( $atts['headers'] ) ? $atts['headers'] : '',
			'attachments' => array(),
		)
	);

	return true;
}

/**
 * Fehler von PHPMailer grob einordnen. Die Meldung selbst kann Antworten des Servers
 * enthalten und wird deshalb nie protokolliert.
 */
function bw_protect_relay_reason( $message ) {
	$message = strtolower( (string) $message );
	if ( false !== strpos( $message, 'authenticate' ) ) {
		return 'Anmeldung';
	}
	if ( false !== strpos( $message, 'connect' ) || false !== strpos( $message, 'starttls' ) || false !== strpos( $message, 'tls' ) ) {
		return 'Verbindung';
	}
	if ( false !== strpos( $message, 'recipient' ) ) {
		return 'Empfaenger';
	}
	return 'Versand';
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
