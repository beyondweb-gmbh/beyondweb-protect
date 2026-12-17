<?php
/**
 * Beyondweb Protect, Modul «Mail»
 *
 * Schlichte, gut lesbare Mails ohne Farben und Bilder fuer fuenf Faelle:
 * Anmeldecode (2FA von ASE Pro), Passwort zuruecksetzen, neues Konto,
 * Passwort geaendert, E-Mail-Adresse geaendert.
 * Das Modul verschickt selbst nichts. Es ersetzt nur Betreff und Inhalt der Mails,
 * die ASE Pro und WordPress ohnehin versenden, und kennzeichnet sie fuer das Modul «relay».
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * Gemeinsame Bausteine
 * ---------------------------------------------------------------------- */

/**
 * Locale einer Mail (z. B. fr_FR). Daraus ergibt sich die Sprache de, fr, it oder en.
 *
 * @param int  $user_id     Empfaenger.
 * @param bool $use_request Sprachwahl der Login-Seite beruecksichtigen. Nur sinnvoll,
 *                          wenn der Empfaenger die Mail selbst ausgeloest hat.
 */
function bw_protect_mail_locale( $user_id, $use_request ) {
	if ( $use_request ) {
		foreach ( array( $_GET, $_COOKIE ) as $source ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( empty( $source['wp_lang'] ) || ! is_string( $source['wp_lang'] ) ) {
				continue;
			}
			$locale = sanitize_locale_name( wp_unslash( $source['wp_lang'] ) );
			if ( '' !== $locale && ( 'en_US' === $locale || in_array( $locale, get_available_languages(), true ) ) ) {
				return $locale;
			}
		}
	}
	return get_user_locale( (int) $user_id );
}

function bw_protect_mail_lang( $user_id, $use_request ) {
	return bw_protect_lang( bw_protect_mail_locale( $user_id, $use_request ) );
}

/**
 * Link auf die Login-Seite um die Sprache der Mail ergaenzen. Die Adresse hat bereits eine Abfrage.
 * Ohne WPML wie bisher: wp_lang wird angehaengt. Uebersetzt WPML die Login-Seite, entfernt das
 * Plugin Sprachzusaetze und Sprachordner, die WPML eingefuegt hat, und setzt lang und wp_lang selbst.
 */
function bw_protect_mail_lang_url( $url, $locale ) {
	if ( ! bw_protect_wpml_login() ) {
		return $url . '&wp_lang=' . rawurlencode( $locale );
	}
	// Die Abfrage wird bewusst nicht zerlegt und neu gebaut: Schluessel und Benutzername bleiben
	// Zeichen fuer Zeichen, wie WordPress sie kodiert hat. Gestrichen werden nur die Sprachzusaetze.
	$url  = bw_protect_mail_plain_login( $url );
	$pos  = strpos( $url, '?' );
	$head = false === $pos ? $url : substr( $url, 0, $pos );
	$keep = array();
	foreach ( explode( '&', false === $pos ? '' : substr( $url, $pos + 1 ) ) as $part ) {
		if ( '' === $part ) {
			continue;
		}
		$pieces = explode( '=', $part, 2 );
		$key    = rawurldecode( $pieces[0] );
		if ( 'lang' === $key || 'wp_lang' === $key || 0 === strpos( $key, 'lang[' ) || 0 === strpos( $key, 'wp_lang[' ) ) {
			continue;
		}
		$keep[] = $part;
	}
	foreach ( bw_protect_lang_args( $locale ) as $key => $value ) {
		$keep[] = $key . '=' . rawurlencode( $value );
	}
	return $head . '?' . implode( '&', $keep );
}

/**
 * Login-Adresse mit Sprachordner von WPML (/en/wp-login.php) auf wp-login.php der Website zurueckfuehren.
 * Den Sprachordner gibt es nicht auf jedem Server, mit dem Zusatz lang braucht WPML ihn nicht.
 * Ersetzt wird nur, wenn die Adresse genau der Login-Adresse der Website mit einem einzelnen
 * Ordner in der Form eines Sprachkuerzels davor entspricht (en, pt-br). Der Ordner muss nicht dem
 * Sprachcode von WPML gleichen: Bei eigenen Sprachen heisst der Code en-us, der Ordner en.
 * Das Ergebnis ist immer die eigene Login-Adresse der Website. In einem Netzwerk gilt nur der
 * genaue Sprachcode, weil dort auch Unterseiten in einem Ordner liegen.
 */
function bw_protect_mail_plain_login( $url ) {
	$pos   = strpos( $url, '?' );
	$head  = false === $pos ? $url : substr( $url, 0, $pos );
	$tail  = false === $pos ? '' : substr( $url, $pos );
	$plain = network_site_url( 'wp-login.php' );
	$file  = 'wp-login.php';
	if ( ! is_string( $plain ) || substr( $plain, -strlen( $file ) ) !== $file ) {
		return $url;
	}
	$bare = static function ( $address ) {
		return (string) preg_replace( '#^https?:#i', '', $address );
	};
	$base = $bare( substr( $plain, 0, -strlen( $file ) ) );
	$rest = $bare( $head );
	if ( 0 !== strpos( $rest, $base ) ) {
		return $url;
	}
	$rest = substr( $rest, strlen( $base ) ); // «en/wp-login.php»
	if ( substr( $rest, -strlen( '/' . $file ) ) !== '/' . $file ) {
		return $url;
	}
	$folder = substr( $rest, 0, -strlen( '/' . $file ) );
	$codes  = array_unique( array_values( bw_protect_wpml_map() ) );
	if ( in_array( $folder, $codes, true ) || ( ! is_multisite() && $codes && preg_match( '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/', $folder ) ) ) {
		return substr( $head, 0, -strlen( $folder . '/' . $file ) ) . $file . $tail;
	}
	return $url;
}

/**
 * Name der Website als reiner Text.
 */
function bw_protect_mail_site_name() {
	$name = wp_strip_all_tags( wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) );
	return trim( (string) preg_replace( '/\s+/', ' ', $name ) ); // Keine Zeilenumbrueche im Betreff.
}

/**
 * Domain der Website fuer die Fusszeile.
 */
function bw_protect_mail_site_host() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	return is_string( $host ) ? $host : '';
}

/**
 * Rahmen aller Mails. $rows sind fertige, bereits maskierte HTML-Bloecke.
 */
function bw_protect_mail_html( array $rows, $lang ) {
	$t    = bw_protect_texts( $lang );
	$font = "font-family:-apple-system,'Segoe UI',Arial,Helvetica,sans-serif;";

	$html  = '<!DOCTYPE html><html lang="' . esc_attr( $lang ) . '"><head><meta charset="UTF-8">';
	$html .= '<meta name="viewport" content="width=device-width, initial-scale=1">';
	$html .= '<meta name="format-detection" content="telephone=no, date=no, address=no, email=no">';
	$html .= '</head><body style="margin:0;padding:0;background:#ffffff;">';
	$html .= '<div style="margin:0;padding:24px 20px;background:#ffffff;">';
	$html .= '<div style="max-width:460px;margin:0;' . $font . 'font-size:16px;line-height:1.5;color:#111111;">';
	$html .= implode( '', $rows );
	// Fusszeile: nur der Absender. Der Hinweis auf die technische Betreuung steht bewusst
	// nicht in den Mails, er gehoert auf die Login-Seite.
	$host = bw_protect_mail_site_host();
	if ( '' !== $host ) {
		$html .= '<p style="margin:0;padding-top:14px;border-top:1px solid #dddddd;font-size:13px;line-height:1.5;color:#666666;">';
		$html .= esc_html( sprintf( $t['mail_auto'], $host ) );
		$html .= '</p>';
	}
	$html .= '</div></div></body></html>';

	return $html;
}

function bw_protect_mail_p( $html, $margin = 20 ) {
	return '<p style="margin:0 0 ' . (int) $margin . 'px;">' . $html . '</p>';
}

/**
 * Hervorgehobener Kasten: fuer den Code und fuer Adressen zum Kopieren.
 */
function bw_protect_mail_box( $text, $big, $mask = false ) {
	$style = 'margin:0 0 20px;padding:14px 18px;border:1px solid #c8c8c8;border-radius:8px;background:#f4f4f4;color:#111111;'
		. "font-family:ui-monospace,'SF Mono',Menlo,Consolas,'Liberation Mono',monospace;";
	$style .= $big
		? 'font-size:34px;line-height:1.2;font-weight:700;letter-spacing:3px;'
		: 'font-size:13px;line-height:1.5;word-break:break-all;';
	return '<p style="' . $style . '">' . ( $mask ? bw_protect_mail_mask( esc_html( $text ) ) : esc_html( $text ) ) . '</p>';
}

/**
 * WordPress ersetzt in den Hinweisen «Passwort geaendert» und «E-Mail-Adresse geaendert»
 * nachtraeglich Platzhalter wie ###ADMIN_EMAIL###. Damit ein eingesetzter Wert (neue Adresse,
 * Name der Website) keinen solchen Platzhalter bilden kann, wird das Rautezeichen als
 * HTML-Zeichenreferenz ausgegeben. In der Mail sieht es gleich aus. Ausgenommen ist das
 * Rautezeichen direkt nach «&»: Es gehoert zu einer Zeichenreferenz, die esc_html() selbst
 * erzeugt hat (z. B. &#039; fuer den Apostroph). Drei Rautezeichen in Folge bleiben so nie stehen.
 */
function bw_protect_mail_mask( $html ) {
	$masked = preg_replace( '/(?<!&)#/', '&#35;', (string) $html );
	return null === $masked ? str_replace( '#', '&#35;', (string) $html ) : $masked;
}

/**
 * Link als schlichter Knopf ohne Farbe.
 */
function bw_protect_mail_button( $url, $label ) {
	return '<p style="margin:0 0 20px;"><a href="' . esc_url( $url ) . '" style="display:inline-block;padding:12px 20px;border:1px solid #111111;border-radius:8px;'
		. 'background:#ffffff;color:#111111;font-weight:700;text-decoration:none;">' . esc_html( $label ) . '</a></p>';
}

/**
 * Kopfzeile, mit der dieses Modul seine fuenf Mails kennzeichnet. Sie dient nur der
 * Erkennung innerhalb von WordPress und wird vor dem Versand wieder entfernt.
 */
function bw_protect_mail_marker() {
	return 'X-BW-Protect';
}

/**
 * Wert der Kopfzeile: zufaellig pro Anfrage. Nur Mails, die dieses Modul gebaut hat, tragen ihn.
 * Eine Kopfzeile, die jemand ueber ein anderes Plugin einschleust, hat einen anderen Wert und
 * gilt nicht als Mail dieses Moduls.
 */
function bw_protect_mail_token() {
	static $token = '';
	if ( '' === $token ) {
		try {
			$token = bin2hex( random_bytes( 16 ) );
		} catch ( \Throwable $error ) {
			$token = wp_generate_password( 32, false, false );
		}
	}
	return $token;
}

/**
 * Inhalt einer Mail fuer den zentralen Versand (Modul «relay») merken: nur Mailart und die
 * variablen Werte, nie fertiger Text. Die Kopfzeile verweist mit einer Nummer darauf.
 *
 * @return int Nummer des Eintrags.
 */
function bw_protect_mail_payload_add( array $payload ) {
	if ( ! isset( $GLOBALS['bw_protect_mail_payloads'] ) || ! is_array( $GLOBALS['bw_protect_mail_payloads'] ) ) {
		$GLOBALS['bw_protect_mail_payloads'] = array();
	}
	$GLOBALS['bw_protect_mail_payloads'][] = $payload;
	return count( $GLOBALS['bw_protect_mail_payloads'] ) - 1;
}

/**
 * Mail als HTML und als Mail dieses Moduls kennzeichnen. Vorhandene Kopfzeilen bleiben erhalten.
 *
 * @param array $payload Mailart und Werte fuer den zentralen Versand (siehe bw_protect_mail_payload()).
 */
function bw_protect_mail_headers( $headers, array $payload = array() ) {
	$list   = array();
	$marker = strtolower( bw_protect_mail_marker() ) . ':';
	foreach ( (array) $headers as $header ) {
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $header ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && 0 !== stripos( $line, 'content-type:' ) && 0 !== stripos( $line, $marker ) ) {
				$list[] = $line;
			}
		}
	}
	$list[] = 'Content-Type: text/html; charset=UTF-8';
	$list[] = bw_protect_mail_marker() . ': ' . bw_protect_mail_token() . ( $payload ? '.' . bw_protect_mail_payload_add( $payload ) : '' );
	return $list;
}

/**
 * Mailart und Werte fuer den zentralen Versand. Der Text der Mail entsteht dort aus festen
 * Vorlagen, die Website liefert nur diese Werte.
 */
function bw_protect_mail_payload( $type, $lang, array $values = array() ) {
	return array_merge(
		array(
			'type'      => $type,
			'lang'      => $lang,
			'site_name' => bw_protect_mail_site_name(),
		),
		$values
	);
}

/**
 * Fingerabdruck einer Mail aus Empfaenger, Betreff und Inhalt. Damit erkennt das Modul
 * «relay» in pre_wp_mail genau die Mail wieder, die hier gekennzeichnet wurde.
 */
function bw_protect_mail_signature( array $args ) {
	return md5(
		serialize( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
			array(
				isset( $args['to'] ) ? implode( ',', array_map( 'trim', is_array( $args['to'] ) ? array_map( 'strval', $args['to'] ) : explode( ',', (string) $args['to'] ) ) ) : '',
				isset( $args['subject'] ) ? $args['subject'] : '',
				isset( $args['message'] ) ? $args['message'] : '',
			)
		)
	);
}

add_filter( 'wp_mail', bw_protect_guard( 'bw_protect_mail_strip_marker' ), PHP_INT_MAX );

/**
 * Kennzeichen nach allen anderen Filtern entfernen, damit es nie im Postfach ankommt.
 * War es gesetzt, merkt sich das Plugin den Fingerabdruck der Mail fuer das Modul «relay».
 * Andere Mails laufen unveraendert durch.
 */
function bw_protect_mail_strip_marker( $args ) {
	unset( $GLOBALS['bw_protect_mail_relay'] );
	if ( ! is_array( $args ) || empty( $args['headers'] ) ) {
		return $args;
	}
	$marker  = strtolower( bw_protect_mail_marker() ) . ':';
	$lines   = array();
	$seen    = false;
	$payload = null;
	foreach ( (array) $args['headers'] as $header ) {
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $header ) as $line ) {
			if ( 0 === stripos( trim( $line ), $marker ) ) {
				// Kopfzeile immer entfernen, als Mail dieses Moduls gilt sie nur mit dem richtigen Wert.
				$seen  = true;
				$value = trim( substr( trim( $line ), strlen( $marker ) ) );
				$parts = explode( '.', $value, 2 );
				if ( null === $payload && 2 === count( $parts ) && hash_equals( bw_protect_mail_token(), $parts[0] ) && ctype_digit( $parts[1] )
					&& isset( $GLOBALS['bw_protect_mail_payloads'][ (int) $parts[1] ] ) ) {
					$payload = $GLOBALS['bw_protect_mail_payloads'][ (int) $parts[1] ];
				}
				continue;
			}
			if ( '' !== trim( $line ) ) {
				$lines[] = $line;
			}
		}
	}
	if ( ! $seen ) {
		return $args; // Andere Mails bleiben Zeichen fuer Zeichen, wie sie sind.
	}
	$args['headers'] = $lines;
	if ( is_array( $payload ) ) {
		$GLOBALS['bw_protect_mail_relay'] = array(
			'signature' => bw_protect_mail_signature( $args ),
			'payload'   => $payload,
		);
	}
	return $args;
}

/* -------------------------------------------------------------------------
 * Anmeldecode (2FA per E-Mail von ASE Pro)
 * ---------------------------------------------------------------------- */

add_filter( 'two_factor_token_email_subject', bw_protect_guard( 'bw_protect_mail_code_subject' ), 20, 2 );
add_filter( 'two_factor_token_email_message', bw_protect_guard( 'bw_protect_mail_code_message' ), 20, 3 );

function bw_protect_mail_code_subject( $subject, $user_id = 0 ) {
	$t = bw_protect_texts( bw_protect_mail_lang( $user_id, true ) );
	return sprintf( $t['mail_code_subject'], bw_protect_mail_site_name() );
}

function bw_protect_mail_code_message( $message, $token = '', $user_id = 0 ) {
	$token = preg_replace( '/[^0-9A-Za-z]/', '', (string) $token );
	if ( '' === $token ) {
		return $message; // Kein Code erkannt: Original von ASE unveraendert lassen.
	}

	$lang = bw_protect_mail_lang( $user_id, true );
	$t    = bw_protect_texts( $lang );

	$minutes = 0;
	$options = get_option( 'admin_site_enhancements', array() );
	if ( is_array( $options ) && ! empty( $options['two_factor_email_token_ttl'] ) && is_numeric( $options['two_factor_email_token_ttl'] ) ) {
		$minutes = (int) round( (int) $options['two_factor_email_token_ttl'] / 60 );
	}

	$rows = array(
		bw_protect_mail_p( esc_html( sprintf( $t['mail_code_intro'], bw_protect_mail_site_name() ) ), 6 ),
		bw_protect_mail_box( $token, true ),
		bw_protect_mail_p( esc_html( $minutes > 0 ? sprintf( $t['mail_code_valid'], $minutes ) : $t['mail_code_enter'] ) ),
		bw_protect_mail_p( '<strong>' . esc_html( $t['mail_code_q'] ) . '</strong> ' . esc_html( $t['mail_code_a'] ), 24 ),
	);

	$html = bw_protect_mail_html( $rows, $lang );

	// Merken, damit genau diese Mail beim Versand als HTML gekennzeichnet wird.
	$GLOBALS['bw_protect_mail_pending'] = array(
		'hash'    => md5( $html ),
		'payload' => bw_protect_mail_payload(
			'code',
			$lang,
			array(
				'code'    => $token,
				'minutes' => $minutes,
			)
		),
	);

	return $html;
}

// Sehr frueh, bevor andere Plugins den Inhalt der Mail veraendern koennen.
add_filter( 'wp_mail', bw_protect_guard( 'bw_protect_mail_mark_html' ), -1000 );

/**
 * Kennzeichnet die Code-Mail als HTML und als Mail dieses Moduls. Greift nur bei der Mail,
 * die dieses Modul unmittelbar davor erzeugt hat (gleicher Inhalt).
 */
function bw_protect_mail_mark_html( $args ) {
	if ( empty( $GLOBALS['bw_protect_mail_pending'] ) || ! is_array( $args ) || ! isset( $args['message'] ) || ! is_string( $args['message'] ) ) {
		return $args;
	}
	$pending = $GLOBALS['bw_protect_mail_pending'];
	if ( is_array( $pending ) && md5( $args['message'] ) === $pending['hash'] ) {
		$args['headers'] = bw_protect_mail_headers( isset( $args['headers'] ) ? $args['headers'] : '', $pending['payload'] );
		unset( $GLOBALS['bw_protect_mail_pending'] );
	}
	return $args;
}

/* -------------------------------------------------------------------------
 * Passwort zuruecksetzen
 * ---------------------------------------------------------------------- */

add_filter( 'retrieve_password_notification_email', bw_protect_guard( 'bw_protect_mail_reset' ), 20, 4 );

function bw_protect_mail_reset( $email, $key = '', $user_login = '', $user = null ) {
	if ( ! is_array( $email ) || ! is_string( $key ) || '' === $key || ! ( $user instanceof WP_User ) ) {
		return $email;
	}

	// Sprachwahl der Login-Seite nur, wenn nicht jemand anderes angemeldet den Link ausloest.
	$own    = ! is_user_logged_in() || get_current_user_id() === (int) $user->ID;
	$locale = bw_protect_mail_locale( $user->ID, $own );
	$lang   = bw_protect_lang( $locale );
	$t      = bw_protect_texts( $lang );
	$name   = bw_protect_mail_site_name();
	$url    = bw_protect_mail_lang_url( network_site_url( 'wp-login.php?action=rp&key=' . rawurlencode( $key ) . '&login=' . rawurlencode( $user_login ), 'login' ), $locale );

	$rows = array(
		bw_protect_mail_p( esc_html( sprintf( $t['mail_reset_intro'], $name ) ) ),
		bw_protect_mail_button( $url, $t['mail_reset_cta'] ),
		bw_protect_mail_p( esc_html( $t['mail_link_hint'] ), 6 ),
		bw_protect_mail_box( $url, false ),
		bw_protect_mail_p( '<strong>' . esc_html( $t['mail_reset_q'] ) . '</strong> ' . esc_html( $t['mail_reset_a'] ), 24 ),
	);

	$email['subject'] = sprintf( $t['mail_reset_subject'], $name );
	$email['message'] = bw_protect_mail_html( $rows, $lang );
	$email['headers'] = bw_protect_mail_headers( isset( $email['headers'] ) ? $email['headers'] : '', bw_protect_mail_payload( 'reset', $lang, array( 'url' => $url ) ) );

	return $email;
}

/* -------------------------------------------------------------------------
 * Neues Konto
 * ---------------------------------------------------------------------- */

add_filter( 'wp_new_user_notification_email', bw_protect_guard( 'bw_protect_mail_new_user' ), 20, 2 );

function bw_protect_mail_new_user( $email, $user = null ) {
	if ( ! is_array( $email ) || empty( $email['message'] ) || ! ( $user instanceof WP_User ) ) {
		return $email;
	}

	// WordPress gibt den Schluessel nicht weiter: Link aus dem Originaltext uebernehmen.
	// Ohne erkennbaren Link bleibt die Mail unveraendert.
	if ( ! preg_match( '#https?://[^\s<>"]+action=rp[^\s<>"]*#', (string) $email['message'], $match ) ) {
		return $email;
	}
	$url = $match[0];
	if ( ! wp_http_validate_url( $url ) || wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( network_site_url(), PHP_URL_HOST ) ) {
		return $email;
	}

	$locale = bw_protect_mail_locale( $user->ID, false );
	$lang   = bw_protect_lang( $locale );
	$t      = bw_protect_texts( $lang );
	$name   = bw_protect_mail_site_name();

	// Seite «Passwort festlegen» in der Sprache der Mail oeffnen.
	if ( false === strpos( $url, 'wp_lang=' ) || bw_protect_wpml_login() ) {
		$url = bw_protect_mail_lang_url( $url, $locale );
	}

	$by_email = function_exists( 'bw_protect_login_email_only' ) && bw_protect_login_email_only();
	$login    = $by_email ? sprintf( $t['mail_new_email'], $user->user_email ) : sprintf( $t['mail_new_user'], $user->user_login );

	$rows = array(
		bw_protect_mail_p( esc_html( sprintf( $t['mail_new_intro'], $name ) ) ),
		bw_protect_mail_p( esc_html( $login ) ),
		bw_protect_mail_button( $url, $t['mail_new_cta'] ),
		bw_protect_mail_p( esc_html( $t['mail_link_hint'] ), 6 ),
		bw_protect_mail_box( $url, false ),
	);

	// WordPress schickt den Betreff noch durch sprintf: Prozentzeichen maskieren.
	$email['subject'] = str_replace( '%', '%%', sprintf( $t['mail_new_subject'], $name ) );
	$email['message'] = bw_protect_mail_html( $rows, $lang );
	$email['headers'] = bw_protect_mail_headers(
		isset( $email['headers'] ) ? $email['headers'] : '',
		bw_protect_mail_payload(
			'new',
			$lang,
			array(
				'url'        => $url,
				'login_type' => $by_email ? 'email' : 'user',
				'login'      => $by_email ? $user->user_email : $user->user_login,
			)
		)
	);

	return $email;
}

/* -------------------------------------------------------------------------
 * Hinweise an das Konto: Passwort geaendert, E-Mail-Adresse geaendert
 * ---------------------------------------------------------------------- */

add_filter( 'password_change_email', bw_protect_guard( 'bw_protect_mail_password_changed' ), 20, 2 );
add_filter( 'email_change_email', bw_protect_guard( 'bw_protect_mail_email_changed' ), 20, 3 );

/**
 * Gemeinsamer Aufbau beider Hinweise. $user ist der bisherige Datensatz des Kontos
 * als Array, so wie WordPress ihn an die Filter gibt.
 */
function bw_protect_mail_account_notice( $email, $user, $kind, $new_address = '' ) {
	if ( ! is_array( $email ) || ! is_array( $user ) || empty( $user['ID'] ) ) {
		return $email;
	}

	$lang  = bw_protect_mail_lang( (int) $user['ID'], false );
	$t     = bw_protect_texts( $lang );
	$name  = bw_protect_mail_site_name();
	$admin = sanitize_email( (string) get_option( 'admin_email' ) );
	$rows  = array( bw_protect_mail_p( bw_protect_mail_mask( esc_html( sprintf( $t[ 'mail_' . $kind . '_intro' ], $name ) ) ), '' !== $new_address ? 6 : 20 ) );

	if ( '' !== $new_address ) {
		$rows[] = bw_protect_mail_box( $new_address, false, true );
	}
	if ( '' !== $admin ) {
		$rows[] = bw_protect_mail_p( '<strong>' . esc_html( $t['mail_notme_q'] ) . '</strong> ' . esc_html( $t['mail_notme_a'] ), 6 );
		$rows[] = bw_protect_mail_box( $admin, false, true );
	}

	// WordPress schickt den Betreff noch durch sprintf: Prozentzeichen maskieren.
	$values = array( 'admin_email' => $admin );
	if ( '' !== $new_address ) {
		$values['new_email'] = $new_address;
	}

	$email['subject'] = str_replace( '%', '%%', sprintf( $t[ 'mail_' . $kind . '_subject' ], $name ) );
	$email['message'] = bw_protect_mail_html( $rows, $lang );
	$email['headers'] = bw_protect_mail_headers( isset( $email['headers'] ) ? $email['headers'] : '', bw_protect_mail_payload( $kind, $lang, $values ) );

	return $email;
}

function bw_protect_mail_password_changed( $email, $user = null ) {
	return bw_protect_mail_account_notice( $email, $user, 'pwc' );
}

function bw_protect_mail_email_changed( $email, $user = null, $userdata = null ) {
	$new = is_array( $userdata ) && isset( $userdata['user_email'] ) ? sanitize_email( (string) $userdata['user_email'] ) : '';
	if ( '' === $new ) {
		return $email; // Ohne neue Adresse bleibt die Mail von WordPress.
	}
	return bw_protect_mail_account_notice( $email, $user, 'emc', $new );
}
