<?php
/**
 * Plugin Name:       Beyondweb Protect
 * Plugin URI:        https://www.beyondweb.ch
 * Description:       Standards fuer Websites, die Beyondweb technisch betreut. Module: Login, Path, Mail, Relay, Uploads, REST, TwoFA, Access, Password, Notify, Update.
 * Version:           1.2.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Beyondweb GmbH
 * Author URI:        https://www.beyondweb.ch
 * License:           GPL-2.0-or-later
 * Update URI:        https://www.beyondweb.ch/beyondweb-protect
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'BW_PROTECT_VERSION' ) ) {
	return; // Schon geladen.
}

define( 'BW_PROTECT_VERSION', '1.2.0' );
define( 'BW_PROTECT_LOGO_DEFAULT', 'auto' );
define( 'BW_PROTECT_DIR', __DIR__ );

/**
 * Schutzhuelle fuer alle Hooks des Plugins: Wirft eine Funktion einen Fehler, wird er
 * protokolliert und der unveraenderte Eingangswert zurueckgegeben. So kann ein Fehler
 * im Plugin weder die Login-Seite noch die REST-Schnittstelle oder einen Upload lahmlegen.
 */
function bw_protect_guard( $callback ) {
	return static function () use ( $callback ) {
		$args = func_get_args();
		try {
			return call_user_func_array( $callback, $args );
		} catch ( \Throwable $error ) {
			bw_protect_log( $error->getMessage() . ' in ' . basename( $error->getFile() ) . ':' . $error->getLine() );
			return isset( $args[0] ) ? $args[0] : null;
		}
	};
}

/**
 * Fehler protokollieren, jede Meldung pro Anfrage nur einmal.
 */
function bw_protect_log( $message ) {
	static $seen = array();
	if ( isset( $seen[ $message ] ) ) {
		return;
	}
	$seen[ $message ] = true;
	error_log( 'Beyondweb Protect: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
}

/**
 * Gehoert dieses Konto zum Team der Website? Team-Konten sind alle, die Inhalte bearbeiten
 * oder die Website bzw. den Shop verwalten duerfen. Massgebend sind die Rechte, nicht der
 * Name der Rolle: Eigene Rollen werden so richtig eingeordnet, und Kundenkonten (Abonnent,
 * Shop-Kunde, Mitglied) bleiben draussen. Die Liste folgt der Regel, mit der WooCommerce
 * den Zugang zum Backend entscheidet, ergaenzt um Seiten, Einstellungen, Benutzerverwaltung
 * und die Arbeit im Shop (Bestellungen, Produkte, Berichte). Bewusst nicht dabei ist das Recht,
 * Dateien hochzuladen: Manche Plugins geben es auch Kundenkonten.
 *
 * @param WP_User|int|null $user Konto oder dessen ID. Ohne Angabe das angemeldete Konto.
 */
function bw_protect_is_team( $user = null ) {
	if ( null === $user ) {
		// Sehr frueh aufgerufen (bevor WordPress Konten kennt) gibt es noch kein angemeldetes Konto.
		$user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
	} elseif ( ! ( $user instanceof WP_User ) ) {
		$user = is_numeric( $user ) && (int) $user > 0 ? get_userdata( (int) $user ) : null;
	}
	if ( ! ( $user instanceof WP_User ) || ! $user->exists() ) {
		return false;
	}

	$team = false;
	$caps = array(
		'edit_posts',
		'edit_pages',
		'manage_options',
		'edit_theme_options',
		'list_users',
		'edit_users',
		'create_users',
		'promote_users',
		'manage_woocommerce',
		'view_admin_dashboard',
		'edit_shop_orders',
		'edit_products',
		'view_woocommerce_reports',
	);
	foreach ( $caps as $cap ) {
		if ( $user->has_cap( $cap ) ) {
			$team = true;
			break;
		}
	}

	/**
	 * Einordnung eines Kontos als Team-Konto aendern, z. B. fuer Haendler-Rollen eines Marktplatzes.
	 *
	 * @param bool    $team Ergebnis der Pruefung.
	 * @param WP_User $user Konto.
	 */
	return (bool) apply_filters( 'bw_protect_is_team', $team, $user );
}

/**
 * Module laden. Einzelne Module lassen sich pro Site abschalten:
 * wp option update bw_protect_disabled_modules '["login"]' --format=json
 *
 * login    Login-Seite: Design, Logo, Sprachwahl, eigene Texte
 * mail     Mails zu Anmeldecode, Passwort zuruecksetzen, neuem Konto, geaendertem Passwort und geaenderter Adresse
 * relay    Ersatzweg fuer diese fuenf Mails ueber die Vermittlungsstelle (nur mit BW_PROTECT_RELAY in wp-config.php)
 * uploads  Groessenlimit fuer Uploads in die Mediathek
 * rest     Benutzerliste der REST-Schnittstelle nur fuer angemeldete Team-Konten
 * path     Login-Pfad von ASE Pro vor dem Auslesen schuetzen
 * twofa    Anmeldecode per E-Mail (ASE Pro) schon bei der ersten Anmeldung einschalten
 * access   Team-Konten melden sich nur ueber die Login-Seite an, nicht ueber Formulare der Website
 * password Frist fuer Team-Konten, deren Passwort die Passwortregeln von ASE Pro nicht erfuellt
 * notify   Meldung an die Administrator-Adresse, wenn ein Team-Konto entsteht oder ein Konto Team-Rechte erhaelt
 * update   Neue Versionen aus den Releases auf GitHub als Update anbieten, mit Pruefsumme
 *
 * Ein Fehler in einem Modul darf die Website nicht blockieren:
 * Das Modul wird uebersprungen und der Fehler ins Log geschrieben.
 */
function bw_protect_disabled_modules() {
	$disabled = get_option( 'bw_protect_disabled_modules', array() );
	if ( is_string( $disabled ) ) {
		// Auch als einfache Liste: wp option update bw_protect_disabled_modules 'access password'
		$disabled = preg_split( '/[^a-z0-9_]+/', strtolower( $disabled ), -1, PREG_SPLIT_NO_EMPTY );
	}
	return (array) $disabled;
}

$bw_protect_modules  = array( 'texts', 'login', 'path', 'mail', 'relay', 'uploads', 'rest', 'twofa', 'access', 'password', 'notify', 'update' ); // texts = gemeinsame Texte, immer zuerst.
$bw_protect_disabled = bw_protect_disabled_modules();

foreach ( $bw_protect_modules as $bw_protect_module ) {
	if ( 'texts' !== $bw_protect_module && in_array( $bw_protect_module, $bw_protect_disabled, true ) ) {
		continue;
	}
	$bw_protect_path = 'texts' === $bw_protect_module
		? BW_PROTECT_DIR . '/inc/texts.php'
		: BW_PROTECT_DIR . '/modules/' . $bw_protect_module . '.php';
	if ( ! is_readable( $bw_protect_path ) ) {
		continue;
	}
	try {
		require_once $bw_protect_path;
	} catch ( \Throwable $bw_protect_error ) {
		bw_protect_log( 'Modul ' . $bw_protect_module . ' nicht geladen: ' . $bw_protect_error->getMessage() );
		if ( 'texts' === $bw_protect_module ) {
			break; // Ohne Texte laeuft kein Modul: Plugin bleibt wirkungslos, die Website laeuft weiter.
		}
	}
}

/**
 * WP-CLI-Befehle «wp bw-protect mail-status» (nur lesend) und «relay-test». Laedt unabhaengig von
 * bw_protect_disabled_modules, weil er gerade auch bei abgeschalteten Modulen Auskunft gibt.
 */
if ( defined( 'WP_CLI' ) && WP_CLI && is_readable( BW_PROTECT_DIR . '/inc/cli.php' ) ) {
	try {
		require_once BW_PROTECT_DIR . '/inc/cli.php';
	} catch ( \Throwable $bw_protect_error ) {
		bw_protect_log( 'WP-CLI-Befehl nicht geladen: ' . $bw_protect_error->getMessage() );
	}
}

unset( $bw_protect_modules, $bw_protect_disabled, $bw_protect_module, $bw_protect_path, $bw_protect_error );
