<?php
/**
 * Beyondweb Protect, Modul Notify
 *
 * Meldet per Mail, wenn auf der Website ein Team-Konto entsteht: ein neues Konto mit Zugang
 * zum Backend oder ein bestehendes Konto, das solche Rechte erhaelt. Wer in eine Website
 * eindringt, legt haeufig zuerst ein eigenes Administrator-Konto an. Die Meldung geht an die
 * Administrator-E-Mail-Adresse der Website (Einstellungen, Allgemein).
 *
 * Erfasst wird jeder Weg ueber WordPress: Backend, REST-Schnittstelle, WP-CLI, Plugins, auch das
 * direkte Schreiben der Rechte eines Kontos. Nicht erfasst: Eintraege direkt in der Datenbank,
 * Aenderungen an den Rechten einer ganzen Rolle und alles, was geschieht, nachdem jemand das
 * Plugin abgeschaltet hat. Die Meldung ist ein Warnsignal, kein Schutz.
 *
 * Team-Konto ist, was bw_protect_is_team() dafuer haelt. Kundenkonten loesen nichts aus.
 * Geht die Meldung an die Administrator-Adresse, ersetzt sie fuer Team-Konten den Hinweis
 * «Neue Benutzerregistrierung», den WordPress an dieselbe Adresse schickt. Kommt die eigene
 * Meldung fuer ein Konto doch nicht zustande, wird der Hinweis von WordPress nachgeholt.
 * Die Mail ans neue Konto selbst bleibt unberuehrt.
 *
 * Pro Site einstellbar (wp option update ...):
 *   bw_protect_notify_email  Empfaenger statt der Administrator-E-Mail-Adresse,
 *                            mehrere mit Komma oder Leerzeichen getrennt.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Empfaenger der Meldung. Leer, wenn keine gueltige Adresse hinterlegt ist.
 *
 * @return string[]
 */
function bw_protect_notify_recipients() {
	$list   = array();
	$custom = get_option( 'bw_protect_notify_email', '' );
	if ( is_string( $custom ) && '' !== trim( $custom ) ) {
		foreach ( preg_split( '/[\s,;]+/', $custom, -1, PREG_SPLIT_NO_EMPTY ) as $address ) {
			$address = sanitize_email( $address );
			if ( '' !== $address && is_email( $address ) ) {
				$list[] = $address;
			}
		}
	}
	if ( ! $list ) {
		$admin = sanitize_email( (string) get_option( 'admin_email' ) );
		if ( '' !== $admin && is_email( $admin ) ) {
			$list[] = $admin;
		}
	}
	return array_slice( array_values( array_unique( $list ) ), 0, 5 );
}

/**
 * Vermerke dieser Anfrage: Konto-ID => Angaben. Die Meldung geht am Ende der Anfrage hinaus,
 * damit ein Konto, das erst angelegt und gleich danach befoerdert wird, nur eine Meldung ausloest
 * und der Endstand zaehlt. Bei sehr vielen Konten in einer Anfrage (Import) wird zwischendurch
 * gemeldet, damit der Speicher klein bleibt und kein Konto verloren geht.
 *
 * @param int|null   $user_id Konto. Ohne Angabe: alle Vermerke.
 * @param array|null $set     Angaben, die ergaenzt werden. Die Zeichenkette «reset» leert die Vermerke.
 */
function bw_protect_notify_state( $user_id = null, $set = null ) {
	static $state = array();
	if ( 'reset' === $set ) {
		$state = array();
		return array();
	}
	if ( null === $user_id ) {
		return $state;
	}
	$user_id = (int) $user_id;
	if ( $user_id <= 0 ) {
		return array();
	}
	if ( is_array( $set ) ) {
		if ( ! isset( $state[ $user_id ] ) ) {
			if ( count( $state ) >= 500 ) {
				bw_protect_notify_send(); // Zwischenmeldung, leert die Vermerke.
			}
			if ( ! $state ) {
				bw_protect_notify_schedule();
			}
			$state[ $user_id ] = array(
				'created'  => false,
				'was_team' => null,
				'actor'    => bw_protect_notify_actor(),
			);
		}
		foreach ( $set as $key => $value ) {
			// Der Stand vor der ersten Aenderung zaehlt, spaetere ueberschreiben ihn nicht.
			if ( 'was_team' === $key && null !== $state[ $user_id ]['was_team'] ) {
				continue;
			}
			$state[ $user_id ][ $key ] = $value;
		}
	}
	return isset( $state[ $user_id ] ) ? $state[ $user_id ] : array();
}

/**
 * Versand am Ende der Anfrage vormerken. Laeuft das Ende der Anfrage schon, kaeme ein Eintrag
 * an der Aktion shutdown zu spaet: Dann uebernimmt eine Abschlussfunktion von PHP.
 */
function bw_protect_notify_schedule() {
	static $hooked = false;
	if ( doing_action( 'shutdown' ) || did_action( 'shutdown' ) ) {
		register_shutdown_function( bw_protect_guard( 'bw_protect_notify_send' ) );
		return;
	}
	if ( ! $hooked ) {
		$hooked = true;
		add_action( 'shutdown', bw_protect_guard( 'bw_protect_notify_send' ), 5 );
	}
}

/**
 * Konten, fuer die der Hinweis von WordPress in dieser Anfrage zurueckgehalten wurde.
 *
 * @param int|null $add   Konto vormerken.
 * @param bool     $clear Liste leeren.
 * @return int[]
 */
function bw_protect_notify_held( $add = null, $clear = false ) {
	static $held = array();
	if ( $clear ) {
		$held = array();
	}
	if ( null !== $add && (int) $add > 0 ) {
		$held[ (int) $add ] = (int) $add;
	}
	return $held;
}

/**
 * Wer loest die Aenderung aus? Benutzername des angemeldeten Kontos oder leer. Vor «init» fragt
 * das Modul nicht nach: Die Abfrage wuerde das angemeldete Konto fuer die Anfrage zu frueh festlegen.
 */
function bw_protect_notify_actor() {
	if ( ! did_action( 'init' ) || ! function_exists( 'wp_get_current_user' ) ) {
		return '';
	}
	$user = wp_get_current_user();
	return $user instanceof WP_User && $user->exists() ? (string) $user->user_login : '';
}

// Neues Konto.
add_action(
	'user_register',
	bw_protect_guard(
		function ( $user_id ) {
			bw_protect_notify_state(
				$user_id,
				array(
					'created'  => true,
					'was_team' => false,
				)
			);
		}
	),
	99
);

// Rechte eines Kontos aendern sich: Rollenwechsel, zusaetzliche Rolle, einzelnes Recht oder
// direkter Schreibzugriff. Alle Wege schreiben denselben Eintrag am Konto. Festgehalten wird
// vor dem Schreiben, ob das Konto schon ein Team-Konto war.
add_action( 'update_user_meta', bw_protect_guard( 'bw_protect_notify_before_update' ), 10, 3 );
add_action( 'add_user_meta', bw_protect_guard( 'bw_protect_notify_before_add' ), 10, 2 );
add_action( 'delete_user_meta', bw_protect_guard( 'bw_protect_notify_before_update' ), 10, 3 ); // Rechte geloescht und neu gesetzt.

function bw_protect_notify_caps_key( $meta_key ) {
	global $wpdb;
	return is_string( $meta_key ) && isset( $wpdb ) && $meta_key === $wpdb->get_blog_prefix() . 'capabilities';
}

function bw_protect_notify_before_update( $meta_id, $user_id = 0, $meta_key = '' ) {
	if ( bw_protect_notify_caps_key( $meta_key ) ) {
		bw_protect_notify_state( $user_id, array( 'was_team' => bw_protect_is_team( (int) $user_id ) ) );
	}
}

function bw_protect_notify_before_add( $user_id, $meta_key = '' ) {
	if ( bw_protect_notify_caps_key( $meta_key ) ) {
		bw_protect_notify_state( $user_id, array( 'was_team' => bw_protect_is_team( (int) $user_id ) ) );
	}
}

// Geht die eigene Meldung an die Administrator-Adresse, haelt das Modul den Hinweis von WordPress
// an dieselbe Adresse zurueck: fuer Team-Konten, die in dieser Anfrage neu sind oder neu Team-Rechte
// haben. Kommt die eigene Meldung fuer ein Konto nicht zustande, holt bw_protect_notify_send() den
// Hinweis nach. Mit eigenem Empfaenger (bw_protect_notify_email) bleibt der Hinweis von WordPress.
add_filter(
	'wp_send_new_user_notification_to_admin',
	bw_protect_guard(
		function ( $send, $user = null ) {
			if ( ! empty( $GLOBALS['bw_protect_notify_passthrough'] ) || ! ( $user instanceof WP_User ) ) {
				return $send;
			}
			$entry = bw_protect_notify_state( $user->ID );
			if ( ! $entry || ( ! $entry['created'] && false !== $entry['was_team'] ) || ! bw_protect_is_team( $user ) ) {
				return $send;
			}
			$admin = sanitize_email( (string) get_option( 'admin_email' ) );
			if ( '' === $admin || ! in_array( $admin, bw_protect_notify_recipients(), true ) ) {
				return $send;
			}
			bw_protect_notify_held( $user->ID );
			return false;
		}
	),
	20,
	2
);

/**
 * Ueber welchen Weg kam die Anfrage? Bewusst nur eine grobe Angabe und keine Adresse:
 * Die Adresse der Anfrage kann den Login-Pfad enthalten.
 */
function bw_protect_notify_channel( array $t ) {
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		return $t['notify_via_cli'];
	}
	if ( wp_doing_cron() ) {
		return $t['notify_via_cron'];
	}
	if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
		return 'XML-RPC';
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return $t['notify_via_rest'];
	}
	if ( wp_doing_ajax() ) {
		return 'AJAX';
	}
	if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
		return $t['notify_via_login'];
	}
	if ( is_admin() ) {
		return $t['notify_via_admin'];
	}
	return $t['notify_via_site'];
}

/**
 * Eine Angabe fuer die Mail: einzeilig, ohne Steuerzeichen, begrenzte Laenge.
 */
function bw_protect_notify_line( $value, $max = 120 ) {
	$value = trim( (string) preg_replace( '/[\x00-\x1f\x7f]+/u', ' ', wp_strip_all_tags( (string) $value ) ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
}

/**
 * Am Ende der Anfrage: Endstand jedes vermerkten Kontos pruefen und eine Mail schicken.
 * Mehrfach aufrufbar: Nach dem Versand sind die Vermerke leer.
 */
function bw_protect_notify_send() {
	$state = bw_protect_notify_state();
	$held  = bw_protect_notify_held();
	bw_protect_notify_state( null, 'reset' );
	bw_protect_notify_held( null, true );
	if ( ! $state && ! $held ) {
		return;
	}

	$sent = array();
	try {
		$sent = bw_protect_notify_mail( $state );
	} catch ( \Throwable $error ) {
		bw_protect_log( $error->getMessage() . ' in ' . basename( $error->getFile() ) . ':' . $error->getLine() );
	}

	// Zurueckgehaltene Hinweise von WordPress nachholen, wenn das Konto nicht in der eigenen Meldung steht.
	foreach ( $held as $user_id ) {
		if ( in_array( $user_id, $sent, true ) || ! get_userdata( $user_id ) ) {
			continue;
		}
		$GLOBALS['bw_protect_notify_passthrough'] = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- eigener Schalter.
		try {
			wp_new_user_notification( $user_id, null, 'admin' );
		} catch ( \Throwable $error ) {
			bw_protect_log( $error->getMessage() );
		}
		unset( $GLOBALS['bw_protect_notify_passthrough'] );
	}
}

/**
 * Meldung aufbauen und versenden.
 *
 * @param array $state Vermerke der Anfrage.
 * @return int[] Konten, die in einer versandten Meldung stehen.
 */
function bw_protect_notify_mail( array $state ) {
	$to = bw_protect_notify_recipients();
	if ( ! $state || ! $to ) {
		return array();
	}

	$t        = bw_protect_texts( bw_protect_lang( get_locale() ) );
	$names    = wp_roles()->get_names();
	$accounts = array();
	$ids      = array();
	$created  = 0;
	foreach ( $state as $user_id => $entry ) {
		$user = get_userdata( $user_id );
		if ( ! ( $user instanceof WP_User ) || ! $user->exists() || ! bw_protect_is_team( $user ) ) {
			continue; // Konto wieder geloescht oder kein Team-Konto.
		}
		if ( ! $entry['created'] && false !== $entry['was_team'] ) {
			continue; // War schon ein Team-Konto.
		}
		if ( $entry['created'] ) {
			++$created;
		}
		$ids[] = (int) $user_id;
		if ( count( $accounts ) >= 20 ) {
			continue; // Aufgefuehrt werden die ersten 20, der Rest wird gezaehlt.
		}
		$roles = array();
		foreach ( (array) $user->roles as $role ) {
			$label   = is_string( $role ) && isset( $names[ $role ] ) && is_string( $names[ $role ] ) ? translate_user_role( $names[ $role ] ) : $role;
			$roles[] = is_string( $label ) ? $label : '';
		}
		// Rechte, die dem Konto einzeln gegeben wurden, also nicht ueber eine Rolle.
		$single = array();
		foreach ( (array) $user->caps as $cap => $granted ) {
			if ( $granted && is_string( $cap ) && ! isset( $names[ $cap ] ) ) {
				$single[] = $cap;
			}
		}
		$accounts[] = array(
			'created' => (bool) $entry['created'],
			'login'   => bw_protect_notify_line( $user->user_login ),
			'email'   => bw_protect_notify_line( $user->user_email ),
			'roles'   => bw_protect_notify_line( implode( ', ', array_filter( $roles, 'strlen' ) ) ),
			'caps'    => bw_protect_notify_line( implode( ', ', array_slice( $single, 0, 10 ) ) . ( count( $single ) > 10 ? ', …' : '' ), 300 ),
			'actor'   => bw_protect_notify_line( isset( $entry['actor'] ) ? $entry['actor'] : '' ),
		);
	}
	if ( ! $accounts ) {
		return array();
	}

	$sep   = $t['notify_colon'];
	$site  = bw_protect_notify_line( wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) );
	$host  = bw_protect_notify_line( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$name  = '' !== $site ? $site : $host;
	$new   = $created > 0;
	$lines = array( sprintf( $new ? $t['notify_intro_new'] : $t['notify_intro_role'], $name . ( '' !== $host && $host !== $name ? ' (' . $host . ')' : '' ) ), '' );

	foreach ( $accounts as $account ) {
		$lines[] = $t['notify_login'] . $sep . $account['login'];
		$lines[] = $t['notify_email'] . $sep . $account['email'];
		$lines[] = $t['notify_role'] . $sep . ( '' !== $account['roles'] ? $account['roles'] : '-' );
		if ( '' !== $account['caps'] ) {
			$lines[] = $t['notify_caps'] . $sep . $account['caps'];
		}
		$lines[] = $t['notify_kind'] . $sep . ( $account['created'] ? $t['notify_kind_new'] : $t['notify_kind_role'] );
		$lines[] = $t['notify_actor'] . $sep . ( '' !== $account['actor'] ? $account['actor'] : $t['notify_actor_none'] );
		$lines[] = '';
	}
	if ( count( $ids ) > count( $accounts ) ) {
		$lines[] = sprintf( $t['notify_more'], count( $ids ) - count( $accounts ) );
		$lines[] = '';
	}

	$lines[] = $t['notify_via'] . $sep . bw_protect_notify_channel( $t );
	// Ueber WP-CLI und Cron gibt es keinen Besucher: Die Adresse dort waere die des Servers.
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wird geprueft.
	if ( '' !== $ip && false !== filter_var( $ip, FILTER_VALIDATE_IP ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! wp_doing_cron() ) {
		$lines[] = $t['notify_ip'] . $sep . $ip;
	}
	$lines[] = $t['notify_time'] . $sep . wp_date( 'd.m.Y H:i:s T' );
	$lines[] = '';
	$lines[] = $t['notify_outro'];
	$lines[] = admin_url( 'users.php' );

	$subject = sprintf( $new ? $t['notify_subject_new'] : $t['notify_subject_role'], $name );
	if ( ! wp_mail( $to, $subject, implode( "\n", $lines ), array( 'Content-Type: text/plain; charset=UTF-8' ) ) ) {
		bw_protect_log( 'Modul notify: Meldung konnte nicht versendet werden.' );
		return array();
	}
	return $ids;
}
