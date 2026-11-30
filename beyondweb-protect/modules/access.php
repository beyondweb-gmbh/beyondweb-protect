<?php
/**
 * Beyondweb Protect, Modul «Access»
 *
 * Team-Konten melden sich nur ueber die Login-Seite von WordPress an (wp-login.php bzw. der
 * eigene Login-Pfad von ASE Pro). Dort gelten Login-Pfad, Anmeldecode und Login-Limit.
 *
 * Websites mit Kundenkonten haben weitere Anmeldeformulare: «Mein Konto» und die Kasse von
 * WooCommerce, Login-Fenster des Themes, Login-Widgets von Page-Buildern, Mitgliederbereiche.
 * Diese Formulare melden direkt an und umgehen die Login-Seite. Ueber sie kommt ein Team-Konto
 * mit diesem Modul nicht mehr hinein: Die Anmeldung scheitert dort genau wie bei einem falschen
 * Passwort. Kundenkonten sind nicht betroffen.
 *
 * Wie es wirkt: Das Modul setzt bei der Passwortpruefung von WordPress an, nicht bei einem
 * bestimmten Formular. Stimmt das Passwort eines Team-Kontos ausserhalb der Login-Seite,
 * gilt es als falsch. WordPress liefert danach seine gewohnte Meldung, in jeder Sprache und
 * ohne Hinweis darauf, dass das Passwort gestimmt haette oder dass es ein Team-Konto ist.
 * Darum greift das Modul bei jedem Formular, das ein Passwort ueber WordPress prueft, gleich
 * unter welcher Adresse und von welchem Plugin.
 *
 * Betroffen ist nur das Passwort des Kontos selbst. Andere Pruefungen, die ueber dieselbe
 * Stelle von WordPress laufen (Application Passwords in WordPress vor 6.8), bleiben unberuehrt.
 *
 * Unberuehrt bleiben:
 * - die Login-Seite selbst, auch das Anmeldefenster bei abgelaufener Sitzung
 * - Application Passwords
 * - das eigene, bereits angemeldete Konto (z. B. «aktuelles Passwort» beim Aendern der Kontodaten)
 * - WP-CLI
 * - Anmeldungen ohne Passwortpruefung (z. B. Einmal-Links des Hosters)
 *
 * Nicht abgedeckt: Anmeldewege, die kein Passwort ueber WordPress pruefen (Social Login,
 * Magic Link, Anmeldung ueber ein fremdes Verzeichnis wie LDAP oder SSO).
 *
 * Bei einem Fehler im Modul gilt das Ergebnis von WordPress (siehe bw_protect_guard()). Bewusst
 * so: Umgekehrt wuerde ein Fehler alle Konten aussperren, auch Kunden.
 *
 * Wer zum Team gehoert, bestimmt bw_protect_is_team().
 */

defined( 'ABSPATH' ) || exit;

// Sehr spaet: Das Ergebnis soll auch nach fremden Filtern gelten.
add_filter( 'check_password', bw_protect_guard( 'bw_protect_access_check_password' ), 9999, 4 );

/**
 * Darf ein Team-Konto in dieser Anfrage sein Passwort pruefen lassen?
 *
 * @param int $user_id Konto, dessen Passwort geprueft wird.
 */
function bw_protect_access_allowed( $user_id ) {
	// Login-Seite. Bewusst nur dieses Merkmal: Es entsteht erst, wenn wp-login.php wirklich laeuft,
	// und laesst sich ueber die Adresse nicht vortaeuschen.
	if ( did_action( 'login_init' ) ) {
		return true;
	}

	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return true;
	}

	// Das eigene Konto ist schon angemeldet: Formulare, die das aktuelle Passwort bestaetigen lassen.
	// Ein anderes angemeldetes Konto (etwa ein Kundenkonto) zaehlt nicht.
	if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() && get_current_user_id() === (int) $user_id ) {
		return true;
	}

	return false;
}

/**
 * Zu welchem Konto gehoert das Passwort, das WordPress gerade als richtig erkannt hat?
 * Null, wenn es nicht das Passwort eines Kontos ist (z. B. ein Application Password).
 *
 * @param string     $password Eingegebenes Passwort.
 * @param string     $hash     Hash, gegen den WordPress geprueft hat.
 * @param string|int $user_id  Konto. Leer, wenn der Aufrufer es nicht angibt.
 * @return WP_User|null
 */
function bw_protect_access_account( $password, $hash, $user_id ) {
	if ( is_numeric( $user_id ) && (int) $user_id > 0 ) {
		$user = get_userdata( (int) $user_id );
		if ( ! ( $user instanceof WP_User ) ) {
			return null;
		}
		if ( hash_equals( (string) $user->user_pass, $hash ) ) {
			return $user;
		}
		// WordPress vor 6.8 schreibt einen alten MD5-Hash schon waehrend der Pruefung neu und
		// reicht danach einen frisch berechneten Hash weiter, der nicht dem gespeicherten
		// entspricht. Dort deshalb gegen den gespeicherten Hash nachpruefen (ohne Konto-ID,
		// damit nichts neu geschrieben wird).
		if ( isset( $GLOBALS['wp_version'] ) && version_compare( (string) $GLOBALS['wp_version'], '6.8', '<' )
			&& is_string( $password ) && '' !== $password && wp_check_password( $password, (string) $user->user_pass ) ) {
			return $user;
		}
		// Der Hash gehoert nicht zu diesem Konto. Unten klaert die Suche, ob er zu einem anderen gehoert.
	}

	// Ohne passende Konto-ID (eigene Formulare mancher Plugins, alte Application Passwords):
	// das Konto ueber den Hash finden. Laeuft nur nach einer erfolgreichen Pruefung, also nicht
	// bei falschen Passwoertern, und pro Hash hoechstens einmal je Anfrage.
	static $cache = array();
	if ( array_key_exists( $hash, $cache ) ) {
		return $cache[ $hash ];
	}

	global $wpdb;
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE user_pass = %s LIMIT 5", $hash ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- einmalige Suche, kein passender Zugriff ueber WordPress.
	$found = null;
	foreach ( (array) $ids as $id ) {
		$user = get_userdata( (int) $id );
		if ( ! ( $user instanceof WP_User ) ) {
			continue;
		}
		// Teilen sich mehrere Konten denselben (ungesalzenen, alten) Hash, zaehlt das Team-Konto.
		if ( bw_protect_is_team( $user ) ) {
			$found = $user;
			break;
		}
		if ( null === $found ) {
			$found = $user;
		}
	}
	$cache[ $hash ] = $found;
	return $found;
}

/**
 * @param bool       $check    Ergebnis der Pruefung von WordPress.
 * @param string     $password Eingegebenes Passwort.
 * @param string     $hash     Hash, gegen den WordPress geprueft hat.
 * @param string|int $user_id  Konto. Leer, wenn der Aufrufer es nicht angibt.
 */
function bw_protect_access_check_password( $check, $password = '', $hash = '', $user_id = 0 ) {
	// Die Pruefung unten kann selbst wieder eine Passwortpruefung ausloesen (WordPress vor 6.8
	// prueft Application Passwords ueber dieselbe Stelle). Verschachtelte Aufrufe bleiben unberuehrt.
	static $busy = false;

	// Falsch bleibt falsch.
	if ( $busy || ! $check || ! is_string( $hash ) || '' === $hash ) {
		return $check;
	}

	$busy = true;
	try {
		$user = bw_protect_access_account( $password, $hash, $user_id );
		if ( null !== $user && bw_protect_is_team( $user ) && ! bw_protect_access_allowed( (int) $user->ID ) ) {
			$check = false;
		}
	} finally {
		$busy = false;
	}

	return $check;
}
