<?php
/**
 * Beyondweb Protect: WP-CLI-Befehle «wp bw-protect mail-status» und «wp bw-protect relay-test».
 *
 * mail-status gibt Auskunft ueber den Mailversand der Website. Der Befehl liest nur: Er verschickt
 * nichts, ruft wp_mail() nicht auf und schreibt nichts in die Datenbank. Server, Benutzernamen
 * und Passwoerter von SMTP-Verbindungen, API-Schluessel und den Login-Pfad gibt er nie aus,
 * auch nicht mit --debug: Aus den Einstellungen der Plugins werden nur einzelne Schalter
 * gelesen (Mailer, Force From, Modul an/aus), nie ganze Datensaetze ausgegeben oder geloggt.
 *
 * Optionen und Schluessel, gegen den Quellcode geprueft (Dezember 2026):
 * FluentSMTP 2.5.0, WP Mail SMTP 4.11.0, Easy WP SMTP 2.15.1, ASE und ASE Pro 9.5.1.
 *
 * relay-test verschickt genau eine Testmail ueber die Vermittlungsstelle (Modul relay), ohne
 * Fallback. Auch er gibt das Token nie aus.
 *
 * Geladen nur unter WP-CLI und unabhaengig von bw_protect_disabled_modules.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( 'WP_CLI' ) ) {
	return;
}

/**
 * Ist ein Plugin aktiv? Massgebend ist die Liste der aktiven Plugins (auch netzwerkweit),
 * damit das Ergebnis auch mit --skip-plugins stimmt. Ein umbenannter Plugin-Ordner wird
 * ueber die Kennung erkannt, die das Plugin beim Laden setzt.
 *
 * @param string[] $files  Plugin-Dateien relativ zum Plugin-Ordner.
 * @param bool     $loaded Kennung des geladenen Plugins vorhanden (Konstante).
 */
function bw_protect_cli_active( array $files, $loaded = false ) {
	if ( $loaded ) {
		return true;
	}
	$active = (array) get_option( 'active_plugins', array() );
	if ( is_multisite() ) {
		$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}
	return (bool) array_intersect( $files, $active );
}

/**
 * Option als Array. Andere Werte (fehlt, beschaedigt) ergeben ein leeres Array.
 */
function bw_protect_cli_option( $name ) {
	$value = get_option( $name, array() );
	return is_array( $value ) ? $value : array();
}

/**
 * Wert aus den Einstellungen von WP Mail SMTP bzw. Easy WP SMTP. Beide lesen ueber eine
 * Options-Klasse, die auch Konstanten in wp-config.php beruecksichtigt (WPMS_ON bzw.
 * EASY_WP_SMTP_ON). Ist die Klasse geladen, gilt deren Wert, sonst der gespeicherte.
 * Die Klasse schreibt beim Lesen nichts, nur beim Speichern.
 *
 * @param string $class  Options-Klasse des Plugins.
 * @param string $option Name der Option in wp_options.
 * @param string $group  Gruppe, z. B. 'mail'.
 * @param string $key    Schluessel in der Gruppe.
 */
function bw_protect_cli_wpms_get( $class, $option, $group, $key ) {
	if ( class_exists( $class ) && is_callable( array( $class, 'init' ) ) ) {
		$options = call_user_func( array( $class, 'init' ) );
		if ( is_object( $options ) && is_callable( array( $options, 'get' ) ) ) {
			return $options->get( $group, $key );
		}
	}
	$stored = bw_protect_cli_option( $option );
	return isset( $stored[ $group ][ $key ] ) ? $stored[ $group ][ $key ] : null;
}

/**
 * WP Mail SMTP und Easy WP SMTP: Mailer, wenn das Plugin den Versand uebernimmt, sonst ''.
 * Der Mailer «mail» ist der Versand ueber PHP. Der Mailer «smtp» ohne Server tut nichts.
 * Easy WP SMTP greift ausserdem nur mit Absenderadresse und -name.
 */
function bw_protect_cli_wpms_mailer( $class, $option, $need_from ) {
	$mailer = bw_protect_cli_wpms_get( $class, $option, 'mail', 'mailer' );
	$mailer = is_string( $mailer ) ? $mailer : '';
	if ( '' === $mailer || 'mail' === $mailer ) {
		return '';
	}
	if ( 'smtp' === $mailer && '' === trim( (string) bw_protect_cli_wpms_get( $class, $option, 'smtp', 'host' ) ) ) {
		return '';
	}
	if ( $need_from && (
		'' === trim( (string) bw_protect_cli_wpms_get( $class, $option, 'mail', 'from_email' ) )
		|| '' === trim( (string) bw_protect_cli_wpms_get( $class, $option, 'mail', 'from_name' ) )
	) ) {
		return '';
	}
	return $mailer;
}

/**
 * Plugins, die den Versand uebernehmen, und ob sie den Absender erzwingen.
 *
 * @return array Liste von array( 'plugin', 'mailer', 'force_email', 'force_name', 'note' ).
 */
function bw_protect_cli_smtp() {
	$found = array();

	// FluentSMTP: aktiv und mindestens eine Verbindung gespeichert. FluentSMTP ersetzt wp_mail()
	// und setzt den Absender erst beim Versand, die Filter wp_mail_from zeigen ihn nicht.
	if ( bw_protect_cli_active( array( 'fluent-smtp/fluent-smtp.php' ), defined( 'FLUENTMAIL' ) ) ) {
		$settings    = bw_protect_cli_option( 'fluentmail-settings' );
		$connections = isset( $settings['connections'] ) && is_array( $settings['connections'] ) ? $settings['connections'] : array();
		if ( $connections ) {
			// Standardverbindung, ohne gueltige Angabe die erste gespeicherte (wie FluentSMTP selbst).
			$default = isset( $settings['misc']['default_connection'] ) && is_scalar( $settings['misc']['default_connection'] ) ? (string) $settings['misc']['default_connection'] : '';
			$conn    = '' !== $default && isset( $connections[ $default ] ) ? $connections[ $default ] : reset( $connections );
			$conn    = is_array( $conn ) && isset( $conn['provider_settings'] ) && is_array( $conn['provider_settings'] ) ? $conn['provider_settings'] : array();
			$mailer  = isset( $conn['provider'] ) && is_string( $conn['provider'] ) ? sanitize_key( $conn['provider'] ) : '';

			// Absenderadresse: erzwungen, ausser «no». Die Einstellung gibt es nur fuer diese
			// Anbieter, alle anderen senden immer mit der Adresse der Verbindung.
			$force_email = in_array( $mailer, array( 'tosend', 'smtp', 'ses', 'default' ), true )
				? ! ( isset( $conn['force_from_email'] ) && 'no' === $conn['force_from_email'] )
				: true;

			$simulate = ( isset( $settings['misc']['simulate_emails'] ) && 'yes' === $settings['misc']['simulate_emails'] )
				|| ( defined( 'FLUENTMAIL_SIMULATE_EMAILS' ) && FLUENTMAIL_SIMULATE_EMAILS );

			$found[] = array(
				'plugin'      => 'FluentSMTP',
				'mailer'      => 'default' === $mailer ? 'PHP mail' : $mailer,
				'force_email' => $force_email,
				'force_name'  => isset( $conn['force_from_name'] ) && 'yes' === $conn['force_from_name'],
				'note'        => $simulate ? 'Simulation: versendet nichts' : '',
			);
		}
	}

	// WP Mail SMTP: aktiv und Mailer nicht «mail».
	if ( bw_protect_cli_active( array( 'wp-mail-smtp/wp_mail_smtp.php', 'wp-mail-smtp-pro/wp_mail_smtp.php' ), defined( 'WPMS_PLUGIN_VER' ) ) ) {
		$class  = 'WPMailSMTP\Options';
		$mailer = bw_protect_cli_wpms_mailer( $class, 'wp_mail_smtp', false );
		if ( '' !== $mailer ) {
			$found[] = array(
				'plugin'      => 'WP Mail SMTP',
				'mailer'      => $mailer,
				'force_email' => (bool) bw_protect_cli_wpms_get( $class, 'wp_mail_smtp', 'mail', 'from_email_force' ),
				'force_name'  => (bool) bw_protect_cli_wpms_get( $class, 'wp_mail_smtp', 'mail', 'from_name_force' ),
				'note'        => '',
			);
		}
	}

	// Easy WP SMTP (ab Version 2): aktiv und konfiguriert.
	if ( bw_protect_cli_active( array( 'easy-wp-smtp/easy-wp-smtp.php' ), defined( 'EasyWPSMTP_PLUGIN_VERSION' ) ) ) {
		$class  = 'EasyWPSMTP\Options';
		$mailer = bw_protect_cli_wpms_mailer( $class, 'easy_wp_smtp', true );
		if ( '' !== $mailer ) {
			$found[] = array(
				'plugin'      => 'Easy WP SMTP',
				'mailer'      => $mailer,
				'force_email' => (bool) bw_protect_cli_wpms_get( $class, 'easy_wp_smtp', 'mail', 'from_email_force' ),
				'force_name'  => (bool) bw_protect_cli_wpms_get( $class, 'easy_wp_smtp', 'mail', 'from_name_force' ),
				'note'        => '',
			);
		}
	}

	// ASE (Free und Pro): Modul «Email Delivery» eingeschaltet. ASE setzt den Absender erst
	// beim Versand (phpmailer_init), ein Schalter erzwingt Adresse und Name gemeinsam.
	if ( bw_protect_cli_ase_active() ) {
		$ase = bw_protect_cli_option( 'admin_site_enhancements' );
		if ( ! empty( $ase['smtp_email_delivery'] ) ) {
			$force   = ! empty( $ase['smtp_force_from'] );
			$found[] = array(
				'plugin'      => 'ASE Email Delivery',
				'mailer'      => 'smtp',
				'force_email' => $force,
				'force_name'  => $force,
				'note'        => '',
			);
		}
	}

	return $found;
}

/**
 * ASE (Free oder Pro) aktiv?
 */
function bw_protect_cli_ase_active() {
	return bw_protect_cli_active(
		array( 'admin-site-enhancements/admin-site-enhancements.php', 'admin-site-enhancements-pro/admin-site-enhancements.php' ),
		defined( 'ASENHA_VERSION' )
	);
}

/**
 * Absender, wie wp_mail() ihn ueber die Filter bekaeme. Es entsteht keine Mail:
 * Nur die beiden Filter laufen, mit denselben Ausgangswerten wie in wp_mail().
 */
function bw_protect_cli_from() {
	$host  = wp_parse_url( network_home_url(), PHP_URL_HOST );
	$email = 'wordpress@';
	if ( is_string( $host ) ) {
		$email .= 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}
	return array(
		'email' => (string) apply_filters( 'wp_mail_from', $email ),
		'name'  => (string) apply_filters( 'wp_mail_from_name', 'WordPress' ),
	);
}

/**
 * Anmeldecode per E-Mail von ASE Pro und Modul twofa.
 *
 * ASE Pro kennt zwei Arten der Einstellung (two_factor_settings_mode):
 * - same_for_all_roles: Pflichtrollen in two_factor_enforce_for, Methoden in
 *   two_factor_available_providers (leer = nur E-Mail), «Enable the email method by
 *   default» in two_factor_email_auto_enable.
 * - different_per_role: alles pro Rolle in two_factor_role_settings.
 *
 * @return array 'ase' (ASE Pro aktiv und dessen 2FA an), 'roles' (Rollen mit Pflicht und E-Mail als
 *               Methode), 'auto' (Rollen, fuer die der Code automatisch eingeschaltet wird),
 *               'module' (Modul twofa dieses Plugins geladen).
 */
function bw_protect_cli_twofa() {
	$ase = bw_protect_cli_option( 'admin_site_enhancements' );
	// Die 2FA gibt es nur in ASE Pro. Bleiben nach dem Wechsel auf ASE Free Einstellungen
	// von Pro stehen, verlangt niemand einen Code: Dann gilt die 2FA als aus.
	$pro = bw_protect_cli_active(
		array( 'admin-site-enhancements-pro/admin-site-enhancements.php' ),
		function_exists( 'asenha_two_factor_is_forced_email_enrollment_active_for_user__premium_only' )
	);
	$on    = $pro && ! empty( $ase['two_factor_authentication'] );
	$roles = array();
	$auto  = array();

	$email_in = static function ( $providers ) {
		$providers = is_array( $providers ) ? $providers : array();
		return ! $providers || in_array( 'email', $providers, true ); // Leer heisst bei ASE Pro: nur E-Mail.
	};

	if ( $on ) {
		$mode = isset( $ase['two_factor_settings_mode'] ) && is_string( $ase['two_factor_settings_mode'] ) ? $ase['two_factor_settings_mode'] : 'same_for_all_roles';
		if ( 'different_per_role' === $mode ) {
			$settings = isset( $ase['two_factor_role_settings'] ) && is_array( $ase['two_factor_role_settings'] ) ? $ase['two_factor_role_settings'] : array();
			foreach ( $settings as $role => $config ) {
				if ( ! is_string( $role ) || ! is_array( $config ) || empty( $config['enabled'] ) ) {
					continue;
				}
				if ( $email_in( isset( $config['available_providers'] ) ? $config['available_providers'] : array() ) ) {
					$roles[] = $role;
					if ( ! empty( $config['email_auto_enable'] ) ) {
						$auto[] = $role;
					}
				}
			}
		} elseif ( $email_in( isset( $ase['two_factor_available_providers'] ) ? $ase['two_factor_available_providers'] : array() ) ) {
			$enforce = isset( $ase['two_factor_enforce_for'] ) && is_array( $ase['two_factor_enforce_for'] ) ? $ase['two_factor_enforce_for'] : array();
			foreach ( $enforce as $role => $flag ) {
				if ( is_string( $role ) && ! empty( $flag ) ) {
					$roles[] = $role; // Ablage von ASE Pro: Rolle => an/aus.
				} elseif ( is_int( $role ) && is_string( $flag ) && '' !== $flag ) {
					$roles[] = $flag; // Falls ASE Pro die Rollen einmal als Liste ablegt.
				}
			}
			if ( ! empty( $ase['two_factor_email_auto_enable'] ) ) {
				$auto = $roles;
			}
		}
	}

	return array(
		'ase'    => $on,
		'roles'  => $roles,
		'auto'   => $auto,
		'module' => function_exists( 'bw_protect_twofa_enable' ),
	);
}

/**
 * Stand des Ersatzwegs fuer Login-Mails (Modul relay). Nie das Token.
 *
 * @return array 'active' (bool), 'reason' (Grund fuer «aus»), 'mode', 'smtp', 'paused_until' (Unix-Zeit oder 0).
 */
function bw_protect_cli_relay() {
	if ( ! function_exists( 'bw_protect_relay_status' ) ) {
		return array(
			'active'       => false,
			'reason'       => 'Modul aus',
			'mode'         => '',
			'smtp'         => '',
			'paused_until' => 0,
			'next_enroll'  => 0,
			'legacy'       => defined( 'BW_PROTECT_RELAY' ),
		);
	}
	return bw_protect_relay_status();
}

/**
 * Zeile «relay» der Textausgabe.
 */
function bw_protect_cli_relay_line( array $relay ) {
	$legacy = empty( $relay['legacy'] ) ? '' : '; BW_PROTECT_RELAY in wp-config.php wird nicht mehr verwendet, entfernen mit «wp config delete BW_PROTECT_RELAY»';
	if ( empty( $relay['active'] ) ) {
		$line = 'aus (' . $relay['reason'];
		if ( ! empty( $relay['next_enroll'] ) ) {
			$line .= ', nächster Anmeldeversuch ' . wp_date( 'd.m. H:i', (int) $relay['next_enroll'] );
		}
		return $line . ')' . $legacy;
	}
	if ( 'immer' === $relay['mode'] ) {
		$line = 'aktiv, Login-Mails immer über die Vermittlungsstelle';
	} elseif ( 'ersatz' === $relay['mode'] ) {
		$line = 'aktiv als Ersatz, Login-Mails über ' . $relay['smtp'] . ', Vermittlungsstelle nur bei Fehler';
	} else {
		$line = 'aktiv, kein eigenes SMTP: Login-Mails über die Vermittlungsstelle';
	}
	if ( ! empty( $relay['paused_until'] ) ) {
		$line .= ', nach Fehler pausiert bis ' . wp_date( 'H:i', (int) $relay['paused_until'] );
	}
	return $line . $legacy;
}

/**
 * Daten des Befehls, unabhaengig von der Ausgabe.
 */
function bw_protect_cli_mail_status_data() {
	$smtp = bw_protect_cli_smtp();

	// Nur Module, die sich abschalten lassen. «texts» laedt immer, andere Namen gibt es nicht.
	$modules  = array( 'login', 'path', 'mail', 'relay', 'uploads', 'rest', 'twofa', 'access', 'password', 'notify', 'update' );
	$disabled = array_values( array_intersect( $modules, array_filter( bw_protect_disabled_modules(), 'is_string' ) ) );

	return array(
		'smtp'    => $smtp,
		'from'    => bw_protect_cli_from(),
		'twofa'   => bw_protect_cli_twofa(),
		'relay'   => bw_protect_cli_relay(),
		'protect' => array(
			'version'  => BW_PROTECT_VERSION,
			'disabled' => $disabled,
		),
	);
}

/**
 * Wahrheitswert als Wort.
 */
function bw_protect_cli_yes( $value ) {
	return $value ? 'ja' : 'nein';
}

/**
 * Zeigt den Stand des Mailversands. Liest nur, verschickt nichts.
 *
 * ## OPTIONS
 *
 * [--format=<format>]
 * : Ausgabe als Zeilen oder als JSON.
 * ---
 * default: text
 * options:
 *   - text
 *   - json
 * ---
 *
 * ## EXAMPLES
 *
 *     wp bw-protect mail-status
 *     wp bw-protect mail-status --format=json
 */
function bw_protect_cli_mail_status( $args, $assoc_args ) {
	$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'text';
	if ( ! in_array( $format, array( 'text', 'json' ), true ) ) {
		WP_CLI::error( 'Unbekanntes Format. Erlaubt sind text und json.' );
	}

	$data = bw_protect_cli_mail_status_data();

	if ( 'json' === $format ) {
		$json = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) {
			WP_CLI::error( 'JSON konnte nicht erzeugt werden.' );
		}
		WP_CLI::line( $json );
		return;
	}

	$smtp  = array();
	$force = array();
	foreach ( $data['smtp'] as $item ) {
		$detail  = array_filter( array( $item['mailer'], $item['note'] ) );
		$smtp[]  = $item['plugin'] . ( $detail ? ' (' . implode( ', ', $detail ) . ')' : '' );
		$force[] = $item['plugin'] . ': Adresse ' . bw_protect_cli_yes( $item['force_email'] ) . ', Name ' . bw_protect_cli_yes( $item['force_name'] );
	}

	$from  = $data['from'];
	$twofa = $data['twofa'];

	$lines = array(
		'smtp: ' . ( $smtp ? implode( '; ', $smtp ) : 'keins (PHP mail)' ),
		'from: ' . $from['name'] . ' <' . $from['email'] . '>',
		'force_from: ' . ( $force ? implode( '; ', $force ) : '-' ),
		'twofa: ASE Pro ' . ( $twofa['ase']
			? 'an, E-Mail-Code Pflicht für ' . ( $twofa['roles'] ? implode( ', ', $twofa['roles'] ) : 'keine Rolle' )
				. ', automatisch eingeschaltet für ' . ( $twofa['auto'] ? implode( ', ', $twofa['auto'] ) : 'keine Rolle' )
			: 'aus' ) . '; Modul twofa ' . ( $twofa['module'] ? 'aktiv' : 'aus' ),
		'relay: ' . bw_protect_cli_relay_line( $data['relay'] ),
		'protect: ' . $data['protect']['version'] . ', abgeschaltet: ' . ( $data['protect']['disabled'] ? implode( ' ', $data['protect']['disabled'] ) : 'keine' ),
	);

	foreach ( $lines as $line ) {
		WP_CLI::line( $line );
	}
}

WP_CLI::add_command( 'bw-protect mail-status', 'bw_protect_cli_mail_status' );

/**
 * Schickt eine Testmail ueber die Vermittlungsstelle an ein Konto, auch wenn die Website ein
 * eigenes SMTP hat. Ohne Fallback: Scheitert der Versand, geht keine Mail hinaus und der Befehl
 * nennt den Grund. Nur nach Absprache ausloesen.
 *
 * ## OPTIONS
 *
 * <user-id>
 * : ID des Kontos, an dessen E-Mail-Adresse die Testmail geht.
 *
 * ## EXAMPLES
 *
 *     wp bw-protect relay-test 1
 */
function bw_protect_cli_relay_test( $args ) {
	if ( ! function_exists( 'bw_protect_relay_send' ) ) {
		WP_CLI::error( 'Modul relay ist abgeschaltet.' );
	}
	if ( ! function_exists( 'bw_protect_mail_payload' ) ) {
		WP_CLI::error( 'Modul mail ist abgeschaltet.' );
	}
	$status = bw_protect_relay_status();
	if ( empty( $status['active'] ) ) {
		WP_CLI::error( 'Relay aus (' . $status['reason'] . ').' );
	}

	$user_id = isset( $args[0] ) && preg_match( '/^[0-9]+$/', (string) $args[0] ) ? (int) $args[0] : 0;
	$user    = $user_id > 0 ? get_userdata( $user_id ) : false;
	if ( ! ( $user instanceof WP_User ) || ! is_email( $user->user_email ) ) {
		WP_CLI::error( 'Kein Konto mit gültiger E-Mail-Adresse zu dieser ID.' );
	}

	$result = bw_protect_relay_send(
		bw_protect_mail_payload( 'test', bw_protect_mail_lang( $user->ID, false ) ),
		array(
			'to'          => $user->user_email,
			'headers'     => array(),
			'attachments' => array(),
		),
		false
	);

	$masked = bw_protect_relay_mask( $user->user_email );
	if ( true === $result ) {
		WP_CLI::success( 'Testmail über die Vermittlungsstelle verschickt an ' . $masked . '. Zustellung im Log von Brevo prüfen.' );
		return;
	}
	WP_CLI::error( 'Versand über die Vermittlungsstelle an ' . $masked . ' fehlgeschlagen (' . $result . '). Es ging keine Mail hinaus.' );
}

WP_CLI::add_command( 'bw-protect relay-test', 'bw_protect_cli_relay_test' );

/**
 * Meldet die Website sofort bei der Vermittlungsstelle an, statt auf den Hintergrund-Versuch zu
 * warten. Verschickt keine Mail. Das Token gibt der Befehl nie aus.
 *
 * ## OPTIONS
 *
 * [--neu]
 * : Auch anmelden, wenn schon ein Token gespeichert ist (ersetzt es).
 *
 * ## EXAMPLES
 *
 *     wp bw-protect relay-enroll
 */
function bw_protect_cli_relay_enroll( $args, $assoc_args ) {
	if ( ! function_exists( 'bw_protect_relay_enroll' ) ) {
		WP_CLI::error( 'Modul relay ist abgeschaltet.' );
	}
	if ( 'ok' === bw_protect_relay_credentials()['status'] && empty( $assoc_args['neu'] ) ) {
		WP_CLI::success( 'Schon angemeldet. Mit --neu erneut anmelden.' );
		return;
	}
	$result = bw_protect_relay_enroll();
	if ( true === $result ) {
		delete_option( 'bw_protect_relay_enroll_fails' );
		wp_clear_scheduled_hook( 'bw_protect_relay_enroll' );
		WP_CLI::success( 'Angemeldet für ' . bw_protect_relay_site() . ', Token gespeichert.' );
		return;
	}
	WP_CLI::error( 'Anmeldung fehlgeschlagen (' . $result . ').' );
}

WP_CLI::add_command( 'bw-protect relay-enroll', 'bw_protect_cli_relay_enroll' );
