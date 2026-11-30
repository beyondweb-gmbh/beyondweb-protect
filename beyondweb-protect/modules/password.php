<?php
/**
 * Beyondweb Protect, Modul «Password»
 *
 * Die Passwortregeln von ASE Pro («Password Policy») gelten nur, wenn jemand ein neues Passwort
 * setzt. Bestehende Passwoerter bleiben unbegrenzt gueltig, auch wenn sie die Regeln nicht
 * erfuellen. Dieses Modul setzt dafuer eine Frist, nur fuer Team-Konten (siehe bw_protect_is_team()):
 *
 * 1. Nach einer erfolgreichen Anmeldung auf der Login-Seite prueft das Modul das eingegebene
 *    Passwort gegen die Regeln von ASE Pro. Nur in diesem Moment liegt es im Klartext vor.
 *    Gespeichert wird einzig ein Vermerk am Konto («erfuellt die Regeln nicht»), nie das Passwort.
 * 2. Bis zum Stichtag zeigt das Backend einen Hinweis mit dem Datum.
 * 3. Nach dem Stichtag fuehrt jede Seite im Backend aufs eigene Profil, bis ein neues Passwort
 *    gesetzt ist. Die Anmeldung selbst (Passwort und Anmeldecode) bleibt unveraendert, niemand
 *    wird ausgesperrt.
 *
 * Der Stichtag gilt pro Website: Start ist der erste Aufruf nach dem Einschalten des Moduls bei
 * aktiven Passwortregeln, die Frist betraegt 90 Tage.
 *   wp option update bw_protect_password_days 30     andere Frist in Tagen, 0 = sofort
 *   wp option delete bw_protect_password_start       Frist neu starten
 *   wp user meta delete <ID> bw_protect_password_weak   Vermerk eines Kontos loeschen
 *
 * Das Modul bewertet nichts selbst: Ob ein Passwort genuegt, entscheidet ASE Pro. Sind die
 * Passwortregeln dort aus oder fehlt ASE Pro, bleibt das Modul wirkungslos. Kundenkonten
 * (Shop-Kunden, Abonnenten) sind nie betroffen.
 */

defined( 'ABSPATH' ) || exit;

const BW_PROTECT_PASSWORD_META = 'bw_protect_password_weak';

/**
 * Passwortregeln von ASE Pro. Null, wenn sie nicht aktiv sind oder ASE Pro sie anders anbietet.
 */
function bw_protect_password_policy() {
	static $policy = false;
	if ( false !== $policy ) {
		return $policy;
	}
	$policy  = null;
	$options = get_option( 'admin_site_enhancements', array() );
	$class   = '\ASENHA\Classes\Password_Policy';
	if ( is_array( $options ) && ! empty( $options['password_policy'] ) && class_exists( $class ) && method_exists( $class, 'evaluate' ) ) {
		$policy = new $class();
	}
	return $policy;
}

/**
 * Frist in Tagen. Standard 90, 0 = sofort.
 */
function bw_protect_password_days() {
	$days = get_option( 'bw_protect_password_days', 90 );
	$days = is_numeric( $days ) ? (int) $days : 90;
	return max( 0, min( 3650, $days ) );
}

/**
 * Start der Frist als Zeitstempel. Wird beim ersten Aufruf festgehalten.
 * Nur aufrufen, wenn die Passwortregeln aktiv sind.
 */
function bw_protect_password_start() {
	$start = (int) get_option( 'bw_protect_password_start', 0 );
	if ( $start <= 0 ) {
		$start = time();
		add_option( 'bw_protect_password_start', $start );
	}
	return $start;
}

/**
 * Stichtag als Zeitstempel.
 */
function bw_protect_password_deadline() {
	return bw_protect_password_start() + bw_protect_password_days() * DAY_IN_SECONDS;
}

// Start der Frist festhalten, sobald die Regeln aktiv sind: beim ersten Aufruf der Login-Seite
// oder des Backends. Auf oeffentlichen Seiten laeuft dafuer nichts.
add_action( 'login_init', bw_protect_guard( 'bw_protect_password_touch' ), 20 );

function bw_protect_password_touch() {
	if ( null !== bw_protect_password_policy() ) {
		bw_protect_password_start();
	}
}

/**
 * Passwort eines Team-Kontos gegen die Regeln von ASE Pro pruefen.
 *
 * @param WP_User $user     Konto.
 * @param string  $password Passwort, wie es WordPress aus dem Formular erhaelt.
 * @return true|WP_Error|null Null, wenn nichts zu pruefen ist (Regeln aus, kein Team-Konto).
 */
function bw_protect_password_evaluate( $user, $password ) {
	if ( ! ( $user instanceof WP_User ) || ! is_string( $password ) || '' === $password ) {
		return null;
	}
	$policy = bw_protect_password_policy();
	if ( null === $policy || ! bw_protect_is_team( $user ) ) {
		return null;
	}
	// Wie ASE Pro beim Setzen: ohne die Schraegstriche, die WordPress an Formulardaten anfuegt.
	$result = $policy->evaluate(
		wp_unslash( $password ),
		array(
			'username' => $user->user_login,
			'user'     => $user,
			'source'   => 'profile',
		)
	);
	if ( true === $result || is_wp_error( $result ) ) {
		return $result;
	}
	return null;
}

/**
 * Passwort pruefen und den Vermerk am Konto setzen oder loeschen.
 *
 * @return true|WP_Error|null Ergebnis von bw_protect_password_evaluate().
 */
function bw_protect_password_rate( $user, $password ) {
	$result = bw_protect_password_evaluate( $user, $password );
	if ( true === $result ) {
		delete_user_meta( $user->ID, BW_PROTECT_PASSWORD_META );
	} elseif ( is_wp_error( $result ) && '' === (string) get_user_meta( $user->ID, BW_PROTECT_PASSWORD_META, true ) ) {
		update_user_meta( $user->ID, BW_PROTECT_PASSWORD_META, time() );
	}
	return $result;
}

/* -------------------------------------------------------------------------
 * 1. Bei der Anmeldung: Passwort gegen die Regeln pruefen, Vermerk setzen oder loeschen
 * ---------------------------------------------------------------------- */

/**
 * Das Passwort, das WordPress in dieser Anfrage auf der Login-Seite als richtig erkannt hat.
 * Bleibt nur fuer die Dauer der Anfrage im Speicher.
 *
 * @param array|null $set Neuer Wert (Konto-ID und Passwort) oder null zum Lesen.
 * @return array|null
 */
function bw_protect_password_seen( $set = null ) {
	static $seen = null;
	if ( is_array( $set ) ) {
		$seen = $set;
	}
	return $seen;
}

// Schritt 1: Bei der Passwortpruefung von WordPress nur merken, nichts berechnen. So dauert eine
// Anmeldung mit richtigem Passwort nicht messbar laenger als eine mit falschem, auch wenn sie
// danach noch abgelehnt wird (gesperrte IP-Adresse, Anmeldecode).
add_filter( 'check_password', bw_protect_guard( 'bw_protect_password_capture' ), 10000, 4 );

function bw_protect_password_capture( $check, $password = '', $hash = '', $user_id = 0 ) {
	// Nur die Anmeldung im Browser ueber wp-login.php und nur das Passwort des Kontos selbst.
	if ( ! $check || ! did_action( 'login_init' ) || ! is_string( $password ) || '' === $password || ! is_string( $hash ) || ! is_numeric( $user_id ) || (int) $user_id <= 0 ) {
		return $check;
	}
	$user = get_userdata( (int) $user_id );
	if ( $user instanceof WP_User && hash_equals( (string) $user->user_pass, $hash ) ) {
		bw_protect_password_seen(
			array(
				'id'       => (int) $user->ID,
				'password' => $password,
			)
		);
	}
	return $check;
}

// Schritt 2: Erst wenn die Anmeldung als Ganzes angenommen ist, bewerten. Vor der Abfrage des
// Anmeldecodes von ASE Pro (Prioritaet 10), die die Anfrage an dieser Stelle beendet.
add_action( 'wp_login', bw_protect_guard( 'bw_protect_password_on_login' ), 5, 2 );

function bw_protect_password_on_login( $user_login = '', $user = null ) {
	$seen = bw_protect_password_seen();
	if ( ! ( $user instanceof WP_User ) || ! is_array( $seen ) || (int) $seen['id'] !== (int) $user->ID ) {
		return;
	}
	bw_protect_password_rate( $user, $seen['password'] );
}

// Neues Passwort ueber «Passwort zuruecksetzen» oder WP-CLI: gleich bewerten. Laesst sich nichts
// bewerten (Regeln aus, kein Team-Konto), verschwindet der Vermerk.
add_action(
	'wp_set_password',
	bw_protect_guard(
		function ( $password = '', $user_id = 0 ) {
			$user = (int) $user_id > 0 ? get_userdata( (int) $user_id ) : null;
			if ( ! ( $user instanceof WP_User ) ) {
				return;
			}
			if ( null === bw_protect_password_rate( $user, $password ) ) {
				delete_user_meta( $user->ID, BW_PROTECT_PASSWORD_META );
			}
		}
	),
	10,
	2
);

// Neues Passwort ueber ein Profil-Formular: Das Passwort liegt hier nicht mehr im Klartext vor.
// Geprueft wurde es vor dem Speichern, im Profil von ASE Pro, in WooCommerce von diesem Modul
// (siehe unten). Auf anderen Wegen (WP-CLI, eigener Code) bewertet die naechste Anmeldung neu.
add_action(
	'profile_update',
	bw_protect_guard(
		function ( $user_id = 0, $old_user = null ) {
			$user = get_userdata( (int) $user_id );
			if ( $user instanceof WP_User && $old_user instanceof WP_User && $old_user->user_pass !== $user->user_pass ) {
				delete_user_meta( $user->ID, BW_PROTECT_PASSWORD_META );
			}
		}
	),
	10,
	2
);

// WooCommerce nennt seine Passwortfelder anders als WordPress, die Pruefung von ASE Pro greift
// dort nicht. Fuer Team-Konten gelten die Regeln auch in diesen Formularen.
// «Mein Konto» > Kontodetails:
add_action(
	'woocommerce_save_account_details_errors',
	bw_protect_guard(
		function ( $errors = null, $account = null ) {
			if ( ! is_wp_error( $errors ) || ! is_object( $account ) || empty( $account->ID ) || empty( $account->user_pass ) || ! is_string( $account->user_pass ) ) {
				return;
			}
			$result = bw_protect_password_evaluate( get_userdata( (int) $account->ID ), $account->user_pass );
			if ( is_wp_error( $result ) ) {
				// Wortlaut und Sprache der Meldungen kommen von ASE Pro.
				foreach ( $result->get_error_messages() as $message ) {
					$errors->add( 'bw_protect_password_policy', $message );
				}
			}
		}
	),
	20,
	2
);

// «Passwort vergessen» von WooCommerce (Feld password_1). Auf wp-login.php heisst das Feld pass1,
// dort prueft ASE Pro selbst.
add_action(
	'validate_password_reset',
	bw_protect_guard(
		function ( $errors = null, $user = null ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce hat die Anfrage geprueft, das Passwort wird nur bewertet.
			if ( ! is_wp_error( $errors ) || ! ( $user instanceof WP_User ) || empty( $_POST['password_1'] ) || ! is_string( $_POST['password_1'] ) ) {
				return;
			}
			$result = bw_protect_password_evaluate( $user, $_POST['password_1'] );
			// phpcs:enable
			if ( is_wp_error( $result ) ) {
				// Wortlaut und Sprache der Meldungen kommen von ASE Pro.
				foreach ( $result->get_error_messages() as $message ) {
					$errors->add( 'bw_protect_password_policy', $message );
				}
			}
		}
	),
	20,
	2
);

/* -------------------------------------------------------------------------
 * 2. und 3. Im Backend: Hinweis bis zum Stichtag, danach nur noch das eigene Profil
 * ---------------------------------------------------------------------- */

/**
 * Stand fuer das angemeldete Konto: '' (nichts zu tun), 'grace' (Frist laeuft) oder 'due' (Frist vorbei).
 */
function bw_protect_password_state() {
	if ( ! is_user_logged_in() || null === bw_protect_password_policy() ) {
		return '';
	}
	$user = wp_get_current_user();
	if ( '' === (string) get_user_meta( $user->ID, BW_PROTECT_PASSWORD_META, true ) || ! bw_protect_is_team( $user ) ) {
		return '';
	}
	return time() < bw_protect_password_deadline() ? 'grace' : 'due';
}

// Nach dem Modul «TwoFA» (-10) und der 2FA-Pruefung von ASE Pro (0).
add_action( 'admin_init', bw_protect_guard( 'bw_protect_password_admin' ), 1 );

function bw_protect_password_admin() {
	if ( wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}

	bw_protect_password_touch();

	$state = bw_protect_password_state();
	if ( '' === $state ) {
		return;
	}

	add_action( 'in_admin_header', bw_protect_guard( 'bw_protect_password_banner' ) );

	if ( 'due' !== $state ) {
		return;
	}

	// Nur Seitenaufrufe umleiten. Ein laufendes Speichern (POST) geht nicht verloren.
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nur Vergleich.
	if ( 'GET' !== $method && 'HEAD' !== $method ) {
		return;
	}

	if ( isset( $GLOBALS['pagenow'] ) && 'profile.php' === $GLOBALS['pagenow'] ) {
		return;
	}

	nocache_headers();
	wp_safe_redirect( self_admin_url( 'profile.php' ) . '#password' );
	exit;
}

/**
 * Hinweis im Kopf des Backends. Bewusst kein «notice»: ASE Pro blendet solche Meldungen
 * fuer Konten ohne Administrator-Rechte aus.
 */
function bw_protect_password_banner() {
	$state = bw_protect_password_state();
	if ( '' === $state ) {
		return;
	}

	$t    = bw_protect_texts( bw_protect_lang( get_user_locale() ) );
	$due  = 'due' === $state;
	$text = $due
		? $t['pwd_now']
		: sprintf( $t['pwd_grace'], wp_date( 'd.m.Y', bw_protect_password_deadline() ) );

	$style = 'margin:16px 20px 0 2px;padding:12px 16px;background:#ffffff;border:1px solid #c3c4c7;'
		. 'border-left:4px solid ' . ( $due ? '#d63638' : '#dba617' ) . ';box-shadow:0 1px 1px rgba(0,0,0,0.04);font-size:14px;line-height:1.5;';

	echo '<div class="bw-protect-password" role="' . ( $due ? 'alert' : 'status' ) . '" style="' . esc_attr( $style ) . '">';
	echo '<p style="margin:0;font-size:14px;"><strong>' . esc_html( $text ) . '</strong> ';
	if ( isset( $GLOBALS['pagenow'] ) && 'profile.php' === $GLOBALS['pagenow'] ) {
		// Beschriftung des Buttons von WordPress, in der Sprache des Backends.
		echo esc_html( sprintf( $t['pwd_where'], __( 'Set New Password' ) ) );
	} else {
		echo '<a href="' . esc_url( self_admin_url( 'profile.php' ) . '#password' ) . '">' . esc_html( $t['pwd_cta'] ) . '</a>';
	}
	echo '</p></div>';
}
