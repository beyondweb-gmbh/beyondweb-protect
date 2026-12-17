<?php
/**
 * Beyondweb Protect: Sprache und eigene Texte fuer alle Module.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sprachcode einer Locale: de_CH -> de, pt_BR -> pt.
 */
function bw_protect_code( $locale ) {
	$parts = explode( '_', (string) $locale );
	$code  = strtolower( $parts[0] );
	return preg_match( '/^[a-z]{2,3}$/', $code ) ? $code : '';
}

/**
 * Sprache der eigenen Texte: de, fr, it oder en.
 * Ohne Angabe gilt die Sprache, die WordPress fuer die aktuelle Seite bestimmt
 * (Sprachwahl auf der Login-Seite, sonst Sprache der Website).
 * Fuer alle anderen Sprachen gelten die englischen Texte.
 */
function bw_protect_lang( $locale = '' ) {
	$code = bw_protect_code( '' !== $locale ? $locale : determine_locale() );
	return in_array( $code, array( 'de', 'fr', 'it' ), true ) ? $code : 'en';
}

/**
 * Uebersetzt WPML die Login-Seite («Login and registration pages» in den WPML-Einstellungen)?
 * Dann wertet WPML den WordPress-Zusatz wp_lang selbst aus und leitet auf eine Login-Adresse
 * mit Sprachordner um (/en/wp-login.php). Ein eigener Login-Pfad geht dabei verloren, und
 * auf Servern ohne passende Regel gibt es diese Adresse nicht.
 */
function bw_protect_wpml_login() {
	return defined( 'ICL_SITEPRESS_VERSION' ) && (bool) get_option( 'wpml_login_page_translation', false );
}

/**
 * Sprachen von WPML: Locale und Sprachcode => Sprachcode (en_US => en, en => en).
 * Leer, wenn WPML die Login-Seite nicht uebersetzt oder noch keine Sprachen liefert.
 */
function bw_protect_wpml_map() {
	static $maps = array();

	if ( ! bw_protect_wpml_login() ) {
		return array();
	}
	$blog = get_current_blog_id();
	if ( isset( $maps[ $blog ] ) ) {
		return $maps[ $blog ];
	}

	$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
	if ( ! is_array( $languages ) ) {
		return array(); // WPML ist noch nicht bereit: beim naechsten Aufruf erneut fragen.
	}
	$map = array();
	foreach ( $languages as $key => $language ) {
		if ( ! is_array( $language ) ) {
			continue;
		}
		$code = '';
		foreach ( array( isset( $language['language_code'] ) ? $language['language_code'] : '', isset( $language['code'] ) ? $language['code'] : '', $key ) as $candidate ) {
			if ( is_string( $candidate ) && preg_match( '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/', $candidate ) ) {
				$code = $candidate;
				break;
			}
		}
		if ( '' === $code ) {
			continue;
		}
		$map[ $code ] = $code;
		if ( ! empty( $language['default_locale'] ) && is_string( $language['default_locale'] ) ) {
			$map[ $language['default_locale'] ] = $code;
		}
	}
	if ( $map ) {
		$maps[ $blog ] = $map; // Eine leere Liste wird nicht gemerkt.
	}
	return $map;
}

/**
 * Sprachcode von WPML zu einer Locale (en_US -> en). Leer, wenn WPML die Login-Seite nicht
 * uebersetzt oder die Sprache dort nicht aktiv ist. Wie WPML: erst die genaue Locale, dann
 * die Sprache ohne Region.
 */
function bw_protect_wpml_code( $locale ) {
	if ( ! is_string( $locale ) || '' === $locale ) {
		return '';
	}
	$map = bw_protect_wpml_map();
	if ( isset( $map[ $locale ] ) ) {
		return $map[ $locale ];
	}
	$code = bw_protect_code( $locale );
	return '' !== $code && isset( $map[ $code ] ) ? $map[ $code ] : '';
}

/**
 * Adresszusaetze, mit denen eine Login-Adresse in einer Sprache oeffnet.
 * Standard von WordPress ist wp_lang. Uebersetzt WPML die Login-Seite, kommt dessen eigener
 * Zusatz lang dazu: Damit bleibt WPML auf der aufgerufenen Adresse, statt umzuleiten.
 *
 * @return array Schluessel => Wert, noch nicht kodiert.
 */
function bw_protect_lang_args( $locale ) {
	$args = array();
	$code = bw_protect_wpml_code( $locale );
	if ( '' !== $code ) {
		$args['lang'] = $code;
	}
	$args['wp_lang'] = (string) $locale;
	return $args;
}

/**
 * Eigene Texte in der Sprache der Login-Seite.
 * *_hl = Breite der gelben Markierung unter dem letzten Wort des Titels in Prozent.
 */
function bw_protect_texts( $lang = '' ) {
	static $cache = array();
	if ( ! in_array( $lang, array( 'de', 'fr', 'it', 'en' ), true ) ) {
		$lang = bw_protect_lang();
	}
	if ( isset( $cache[ $lang ] ) ) {
		return $cache[ $lang ];
	}

	$all = array(
		'de' => array(
			'title'           => 'Willkommen zurück',
			'title_hl'        => 34,
			'code'            => 'Code eingeben',
			'code_hl'         => 63,
			'backup'          => 'Backup-Code eingeben',
			'backup_hl'       => 41,
			'intro'           => 'Melde dich mit deinen Zugangsdaten an.',
			'intro_email'     => 'Melde dich mit deiner E-Mail-Adresse an.',
			'intro_2fa'       => 'Melde dich an. Danach schicken wir dir einen Code per Mail.',
			'intro_email_2fa' => 'Melde dich mit deiner E-Mail-Adresse an. Danach schicken wir dir einen Code per Mail.',
			'micro'           => 'Geschützt mit Zwei-Faktor-Anmeldung',
			'footer'          => 'Technische Betreuung durch Beyondweb GmbH',
			'nav'             => 'Sprache',
			'email_label'     => 'E-Mail-Adresse',
			'back'            => 'Zurück zur Website',
			'prompt'          => 'Wir haben dir einen Code an deine E-Mail-Adresse geschickt.',
			'prompt_ttl'      => ' Dieser ist %d Minuten gültig.',
			'code_label'      => 'Code aus der E-Mail',
			'verify'          => 'Bestätigen',
			'resend'          => 'Code erneut senden',
			'problems'        => 'Probleme?',
			'use_backup'      => 'Backup-Code verwenden',
			'send_code'       => 'Code per E-Mail senden',
			'backup_prompt'   => 'Gib einen deiner Backup-Codes ein. Jeder Code funktioniert nur einmal.',
			'backup_label'    => 'Backup-Code',
			'error'           => '<strong>Fehler:</strong> E-Mail-Adresse oder Passwort ist nicht korrekt.',
			'mail_code_subject' => 'Dein Anmeldecode für %s',
			'mail_code_intro'   => 'Dein Anmeldecode für %s:',
			'mail_code_valid'   => 'Der Code ist %d Minuten gültig. Gib ihn auf der Anmeldeseite ein.',
			'mail_code_enter'   => 'Gib den Code auf der Anmeldeseite ein.',
			'mail_code_q'       => 'Du hast dich nicht angemeldet?',
			'mail_code_a'       => 'Dann kannst du diese Nachricht ignorieren. Ohne den Code kommt niemand in dein Konto.',
			'mail_auto'         => 'Automatische Nachricht von %s',
			'mail_reset_subject' => 'Passwort zurücksetzen für %s',
			'mail_reset_intro'  => 'Für dein Konto bei %s wurde ein neues Passwort angefordert.',
			'mail_reset_cta'    => 'Neues Passwort festlegen',
			'mail_link_hint'    => 'Falls der Link nicht funktioniert, kopiere diese Adresse in deinen Browser:',
			'mail_reset_q'      => 'Du hast kein neues Passwort angefordert?',
			'mail_reset_a'      => 'Dann kannst du diese Nachricht ignorieren. Dein Passwort bleibt unverändert.',
			'mail_new_subject'  => 'Dein Konto bei %s',
			'mail_new_intro'    => 'Für dich wurde ein Konto bei %s eingerichtet.',
			'mail_new_email'    => 'Du meldest dich mit dieser E-Mail-Adresse an: %s',
			'mail_new_user'     => 'Dein Benutzername: %s',
			'mail_new_cta'      => 'Passwort festlegen',
			'upload_image'      => 'Dieses Bild ist %1$s gross. Erlaubt sind %2$s. Bitte verkleinere es und lade es erneut hoch.',
			'upload_file'       => 'Diese Datei ist %1$s gross. Erlaubt sind %2$s.',
			'upload_hint'       => 'Bilder bis %1$s, andere Dateien bis %2$s.',
			'error_label'       => 'Fehler:',
			'error_login'       => 'E-Mail-Adresse oder Passwort ist nicht korrekt.',
			'error_login_user'  => 'Benutzername oder Passwort ist nicht korrekt.',
			'lockout'           => '<b>Hinweis:</b> Zu viele Fehlversuche. Du kannst dich in %s wieder anmelden.',
			'lockout_later'     => '<b>Hinweis:</b> Zu viele Fehlversuche. Versuche es später erneut.',
			'code_invalid'      => 'Fehler: Der Code ist nicht korrekt.',
			'code_locked'       => 'Fehler: Zu viele falsche Codes. Versuche es in %s erneut. Die Sperre schützt dein Konto vor automatisierten Angriffen.',
			'warn_one'          => 'Hinweis: Bei deinem Konto gab es %1$s Anmeldeversuch ohne gültigen Code, zuletzt vor %2$s. Warst das nicht du, ändere bitte dein Passwort.',
			'warn_many'         => 'Hinweis: Bei deinem Konto gab es %1$s Anmeldeversuche ohne gültigen Code, zuletzt vor %2$s. Warst das nicht du, ändere bitte dein Passwort.',
			'forced_reset'      => 'Zu viele fehlgeschlagene Anmeldungen mit falschem Code. Das deutet darauf hin, dass jemand das Passwort kennt. Zum Schutz des Kontos wurde das Passwort zurückgesetzt.',
			'forced_reset_hint' => 'Ist das dein Konto? Dann findest du in deinem Postfach eine E-Mail mit den nächsten Schritten.',
			'pw_intro'          => 'Das Passwort braucht',
			'pw_len'            => 'mindestens %d Zeichen',
			'pw_len_one'        => 'mindestens %d Zeichen',
			'pw_upper'          => 'einen Grossbuchstaben',
			'pw_lower'          => 'einen Kleinbuchstaben',
			'pw_digit'          => 'eine Zahl',
			'pw_special'        => 'ein Sonderzeichen',
			'pw_unique'         => 'mindestens %d verschiedene Zeichen',
			'pw_unique_one'     => 'mindestens %d Zeichen',
			'pw_and'            => 'und',
			'pw_max'            => 'Das Passwort darf höchstens %d Zeichen haben.',
			'mail_pwc_subject'  => 'Dein Passwort für %s wurde geändert',
			'mail_pwc_intro'    => 'Das Passwort für dein Konto bei %s wurde geändert.',
			'mail_emc_subject'  => 'Deine E-Mail-Adresse bei %s wurde geändert',
			'mail_emc_intro'    => 'Die E-Mail-Adresse deines Kontos bei %s wurde geändert. Neue Adresse:',
			'mail_notme_q'      => 'Du warst das nicht?',
			'mail_notme_a'      => 'Dann melde dich bitte umgehend bei:',
			'mail_test_subject' => 'Testnachricht von %s',
			'mail_test_intro'   => 'Diese Nachricht prüft den Versand der Anmeldemails von %s. Du musst nichts tun.',
			// Modul Notify: Meldung an die Administrator-Adresse.
			'notify_subject_new' => 'Neues Team-Konto auf %s',
			'notify_subject_role' => 'Konto mit neuen Rechten auf %s',
			'notify_intro_new' => 'Auf der Website %s wurde ein Konto mit Zugang zum Backend angelegt.',
			'notify_intro_role' => 'Auf der Website %s hat ein bestehendes Konto Zugang zum Backend erhalten.',
			'notify_login' => 'Benutzername',
			'notify_email' => 'E-Mail-Adresse',
			'notify_role' => 'Rolle',
			'notify_kind' => 'Vorgang',
			'notify_kind_new' => 'Neues Konto',
			'notify_kind_role' => 'Rechte erweitert',
			'notify_actor' => 'Ausgelöst von',
			'notify_actor_none' => 'niemand angemeldet',
			'notify_more' => 'Weitere Konten: %d',
			'notify_caps' => 'Einzelne Rechte',
			'notify_colon' => ': ',
			'notify_via' => 'Weg',
			'notify_via_cli' => 'WP-CLI',
			'notify_via_cron' => 'Geplante Aufgabe (Cron)',
			'notify_via_rest' => 'REST-Schnittstelle',
			'notify_via_login' => 'Login-Seite',
			'notify_via_admin' => 'Backend',
			'notify_via_site' => 'Website',
			'notify_ip' => 'IP-Adresse',
			'notify_time' => 'Zeitpunkt',
			'notify_outro' => 'War das geplant, ist nichts zu tun. Wenn nicht: Konto sofort prüfen und sperren oder löschen. Benutzerliste:',
			'pwd_grace'         => 'Dein Passwort erfüllt die Passwortregeln dieser Website nicht. Bitte lege bis zum %s ein neues fest.',
			'pwd_now'           => 'Dein Passwort erfüllt die Passwortregeln dieser Website nicht. Lege jetzt ein neues fest, danach kannst du weiterarbeiten.',
			'pwd_cta'           => 'Neues Passwort festlegen',
			'pwd_where'         => 'Klicke weiter unten auf «%s».',
		),
		'fr' => array(
			'title'           => 'Bon retour',
			'title_hl'        => 58,
			'code'            => 'Saisir le code',
			'code_hl'         => 38,
			'backup'          => 'Saisir le code de secours',
			'backup_hl'       => 33,
			'intro'           => 'Connectez-vous avec vos identifiants.',
			'intro_email'     => 'Connectez-vous avec votre adresse e-mail.',
			'intro_2fa'       => 'Connectez-vous. Nous vous enverrons ensuite un code par e-mail.',
			'intro_email_2fa' => 'Connectez-vous avec votre adresse e-mail. Nous vous enverrons ensuite un code par e-mail.',
			'micro'           => 'Protégé par l’authentification à deux facteurs',
			'footer'          => 'Support technique assuré par Beyondweb GmbH',
			'nav'             => 'Langue',
			'email_label'     => 'Adresse e-mail',
			'back'            => 'Retour au site',
			'prompt'          => 'Nous vous avons envoyé un code à votre adresse e-mail.',
			'prompt_ttl'      => ' Il est valable %d minutes.',
			'code_label'      => 'Code reçu par e-mail',
			'verify'          => 'Valider',
			'resend'          => 'Renvoyer le code',
			'problems'        => 'Un problème ?',
			'use_backup'      => 'Utiliser un code de secours',
			'send_code'       => 'Envoyer un code par e-mail',
			'backup_prompt'   => 'Saisissez l’un de vos codes de secours. Chaque code ne fonctionne qu’une seule fois.',
			'backup_label'    => 'Code de secours',
			'error'           => '<strong>Erreur&nbsp;:</strong> l’adresse e-mail ou le mot de passe est incorrect.',
			'mail_code_subject' => 'Votre code de connexion pour %s',
			'mail_code_intro'   => 'Votre code de connexion pour %s :',
			'mail_code_valid'   => 'Ce code est valable %d minutes. Saisissez-le sur la page de connexion.',
			'mail_code_enter'   => 'Saisissez ce code sur la page de connexion.',
			'mail_code_q'       => 'Vous n’avez pas essayé de vous connecter ?',
			'mail_code_a'       => 'Vous pouvez ignorer ce message. Sans le code, personne ne peut accéder à votre compte.',
			'mail_auto'         => 'Message automatique de %s',
			'mail_reset_subject' => 'Réinitialisation du mot de passe pour %s',
			'mail_reset_intro'  => 'Un nouveau mot de passe a été demandé pour votre compte sur %s.',
			'mail_reset_cta'    => 'Définir un nouveau mot de passe',
			'mail_link_hint'    => 'Si le lien ne fonctionne pas, copiez cette adresse dans votre navigateur :',
			'mail_reset_q'      => 'Vous n’avez pas demandé de nouveau mot de passe ?',
			'mail_reset_a'      => 'Vous pouvez ignorer ce message. Votre mot de passe reste inchangé.',
			'mail_new_subject'  => 'Votre compte sur %s',
			'mail_new_intro'    => 'Un compte a été créé pour vous sur %s.',
			'mail_new_email'    => 'Vous vous connectez avec cette adresse e-mail : %s',
			'mail_new_user'     => 'Votre identifiant : %s',
			'mail_new_cta'      => 'Définir le mot de passe',
			'upload_image'      => 'Cette image pèse %1$s. La limite est de %2$s. Veuillez la réduire et la téléverser à nouveau.',
			'upload_file'       => 'Ce fichier pèse %1$s. La limite est de %2$s.',
			'upload_hint'       => 'Images jusqu’à %1$s, autres fichiers jusqu’à %2$s.',
			'error_label'       => 'Erreur&nbsp;:',
			'error_login'       => 'l’adresse e-mail ou le mot de passe est incorrect.',
			'error_login_user'  => 'l’identifiant ou le mot de passe est incorrect.',
			'lockout'           => '<b>Attention&nbsp;:</b> trop de tentatives échouées. Vous pourrez vous reconnecter dans %s.',
			'lockout_later'     => '<b>Attention&nbsp;:</b> trop de tentatives échouées. Veuillez réessayer plus tard.',
			'code_invalid'      => 'Erreur : le code est incorrect.',
			'code_locked'       => 'Erreur : trop de codes incorrects. Réessayez dans %s. Cette limite protège votre compte contre les attaques automatisées.',
			'warn_one'          => 'Attention : %1$s tentative de connexion sans code valide a eu lieu sur votre compte, la dernière il y a %2$s. Si ce n’était pas vous, veuillez modifier votre mot de passe.',
			'warn_many'         => 'Attention : %1$s tentatives de connexion sans code valide ont eu lieu sur votre compte, la dernière il y a %2$s. Si ce n’était pas vous, veuillez modifier votre mot de passe.',
			'forced_reset'      => 'Trop de tentatives de connexion avec un code incorrect. Cela indique que quelqu’un connaît le mot de passe. Pour protéger le compte, le mot de passe a été réinitialisé.',
			'forced_reset_hint' => 'Ce compte est le vôtre ? Vous trouverez dans votre boîte de réception un e-mail avec la marche à suivre.',
			'pw_intro'          => 'Le mot de passe doit contenir',
			'pw_len'            => 'au moins %d caractères',
			'pw_len_one'        => 'au moins %d caractère',
			'pw_upper'          => 'une majuscule',
			'pw_lower'          => 'une minuscule',
			'pw_digit'          => 'un chiffre',
			'pw_special'        => 'un caractère spécial',
			'pw_unique'         => 'au moins %d caractères différents',
			'pw_unique_one'     => 'au moins %d caractère',
			'pw_and'            => 'et',
			'pw_max'            => 'Le mot de passe ne doit pas dépasser %d caractères.',
			'mail_pwc_subject'  => 'Votre mot de passe pour %s a été modifié',
			'mail_pwc_intro'    => 'Le mot de passe de votre compte sur %s a été modifié.',
			'mail_emc_subject'  => 'Votre adresse e-mail sur %s a été modifiée',
			'mail_emc_intro'    => 'L’adresse e-mail de votre compte sur %s a été modifiée. Nouvelle adresse :',
			'mail_notme_q'      => 'Ce n’était pas vous ?',
			'mail_notme_a'      => 'Veuillez contacter sans tarder :',
			'mail_test_subject' => 'Message de test de %s',
			'mail_test_intro'   => 'Ce message vérifie l’envoi des e-mails de connexion de %s. Vous n’avez rien à faire.',
			// Modul Notify: Meldung an die Administrator-Adresse.
			'notify_subject_new' => 'Nouveau compte d’équipe sur %s',
			'notify_subject_role' => 'Compte avec de nouveaux droits sur %s',
			'notify_intro_new' => 'Un compte ayant accès à l’administration a été créé sur le site %s.',
			'notify_intro_role' => 'Un compte existant a obtenu l’accès à l’administration du site %s.',
			'notify_login' => 'Identifiant',
			'notify_email' => 'Adresse e-mail',
			'notify_role' => 'Rôle',
			'notify_kind' => 'Opération',
			'notify_kind_new' => 'Nouveau compte',
			'notify_kind_role' => 'Droits étendus',
			'notify_actor' => 'Déclenché par',
			'notify_actor_none' => 'personne n’était connecté',
			'notify_more' => 'Autres comptes : %d',
			'notify_caps' => 'Droits individuels',
			'notify_colon' => ' : ',
			'notify_via' => 'Canal',
			'notify_via_cli' => 'WP-CLI',
			'notify_via_cron' => 'Tâche planifiée (cron)',
			'notify_via_rest' => 'API REST',
			'notify_via_login' => 'Page de connexion',
			'notify_via_admin' => 'Administration',
			'notify_via_site' => 'Site web',
			'notify_ip' => 'Adresse IP',
			'notify_time' => 'Date et heure',
			'notify_outro' => 'Si c’était prévu, il n’y a rien à faire. Sinon : vérifiez le compte sans tarder, puis bloquez-le ou supprimez-le. Liste des comptes :',
			'pwd_grace'         => 'Votre mot de passe ne respecte pas les règles de ce site. Veuillez en définir un nouveau d’ici au %s.',
			'pwd_now'           => 'Votre mot de passe ne respecte pas les règles de ce site. Définissez-en un nouveau maintenant pour continuer à travailler.',
			'pwd_cta'           => 'Définir un nouveau mot de passe',
			'pwd_where'         => 'Cliquez plus bas sur « %s ».',
		),
		'it' => array(
			'title'           => 'Ciao di nuovo',
			'title_hl'        => 47,
			'code'            => 'Inserisci il codice',
			'code_hl'         => 39,
			'backup'          => 'Inserisci il codice di backup',
			'backup_hl'       => 28,
			'intro'           => 'Accedi con le tue credenziali.',
			'intro_email'     => 'Accedi con il tuo indirizzo e-mail.',
			'intro_2fa'       => 'Accedi. Poi ti inviamo un codice via e-mail.',
			'intro_email_2fa' => 'Accedi con il tuo indirizzo e-mail. Poi ti inviamo un codice via e-mail.',
			'micro'           => 'Protetto con l’autenticazione a due fattori',
			'footer'          => 'Assistenza tecnica di Beyondweb GmbH',
			'nav'             => 'Lingua',
			'email_label'     => 'Indirizzo e-mail',
			'back'            => 'Torna al sito',
			'prompt'          => 'Ti abbiamo inviato un codice al tuo indirizzo e-mail.',
			'prompt_ttl'      => ' È valido per %d minuti.',
			'code_label'      => 'Codice ricevuto via e-mail',
			'verify'          => 'Conferma',
			'resend'          => 'Invia di nuovo il codice',
			'problems'        => 'Problemi?',
			'use_backup'      => 'Usa un codice di backup',
			'send_code'       => 'Invia un codice via e-mail',
			'backup_prompt'   => 'Inserisci uno dei tuoi codici di backup. Ogni codice funziona una sola volta.',
			'backup_label'    => 'Codice di backup',
			'error'           => '<strong>Errore:</strong> indirizzo e-mail o password non corretti.',
			'mail_code_subject' => 'Il tuo codice di accesso per %s',
			'mail_code_intro'   => 'Il tuo codice di accesso per %s:',
			'mail_code_valid'   => 'Il codice è valido per %d minuti. Inseriscilo nella pagina di accesso.',
			'mail_code_enter'   => 'Inserisci il codice nella pagina di accesso.',
			'mail_code_q'       => 'Non hai provato ad accedere?',
			'mail_code_a'       => 'Puoi ignorare questo messaggio. Senza il codice nessuno può accedere al tuo account.',
			'mail_auto'         => 'Messaggio automatico da %s',
			'mail_reset_subject' => 'Reimposta la password per %s',
			'mail_reset_intro'  => 'È stata richiesta una nuova password per il tuo account su %s.',
			'mail_reset_cta'    => 'Imposta una nuova password',
			'mail_link_hint'    => 'Se il link non funziona, copia questo indirizzo nel browser:',
			'mail_reset_q'      => 'Non hai richiesto una nuova password?',
			'mail_reset_a'      => 'Puoi ignorare questo messaggio. La tua password resta invariata.',
			'mail_new_subject'  => 'Il tuo account su %s',
			'mail_new_intro'    => 'È stato creato un account per te su %s.',
			'mail_new_email'    => 'Accedi con questo indirizzo e-mail: %s',
			'mail_new_user'     => 'Il tuo nome utente: %s',
			'mail_new_cta'      => 'Imposta la password',
			'upload_image'      => 'Questa immagine pesa %1$s. Il limite è %2$s. Riducila e caricala di nuovo.',
			'upload_file'       => 'Questo file pesa %1$s. Il limite è %2$s.',
			'upload_hint'       => 'Immagini fino a %1$s, altri file fino a %2$s.',
			'error_label'       => 'Errore:',
			'error_login'       => 'indirizzo e-mail o password non corretti.',
			'error_login_user'  => 'nome utente o password non corretti.',
			'lockout'           => '<b>Attenzione:</b> troppi tentativi falliti. Potrai accedere di nuovo tra %s.',
			'lockout_later'     => '<b>Attenzione:</b> troppi tentativi falliti. Riprova più tardi.',
			'code_invalid'      => 'Errore: il codice non è corretto.',
			'code_locked'       => 'Errore: troppi codici errati. Riprova tra %s. Questo limite protegge il tuo account dagli attacchi automatici.',
			'warn_one'          => 'Attenzione: sul tuo account c’è stato %1$s tentativo di accesso senza codice valido, l’ultimo %2$s fa. Se non eri tu, cambia la password.',
			'warn_many'         => 'Attenzione: sul tuo account ci sono stati %1$s tentativi di accesso senza codice valido, l’ultimo %2$s fa. Se non eri tu, cambia la password.',
			'forced_reset'      => 'Troppi tentativi di accesso con un codice errato. Questo indica che qualcuno conosce la password. Per proteggere l’account, la password è stata reimpostata.',
			'forced_reset_hint' => 'È il tuo account? Nella tua casella di posta trovi un’e-mail con i prossimi passi.',
			'pw_intro'          => 'La password deve contenere',
			'pw_len'            => 'almeno %d caratteri',
			'pw_len_one'        => 'almeno %d carattere',
			'pw_upper'          => 'una lettera maiuscola',
			'pw_lower'          => 'una lettera minuscola',
			'pw_digit'          => 'un numero',
			'pw_special'        => 'un carattere speciale',
			'pw_unique'         => 'almeno %d caratteri diversi',
			'pw_unique_one'     => 'almeno %d carattere',
			'pw_and'            => 'e',
			'pw_max'            => 'La password non deve superare %d caratteri.',
			'mail_pwc_subject'  => 'La tua password per %s è stata modificata',
			'mail_pwc_intro'    => 'La password del tuo account su %s è stata modificata.',
			'mail_emc_subject'  => 'Il tuo indirizzo e-mail su %s è stato modificato',
			'mail_emc_intro'    => 'L’indirizzo e-mail del tuo account su %s è stato modificato. Nuovo indirizzo:',
			'mail_notme_q'      => 'Non sei stato tu?',
			'mail_notme_a'      => 'Contatta subito:',
			'mail_test_subject' => 'Messaggio di prova da %s',
			'mail_test_intro'   => 'Questo messaggio verifica l’invio delle e-mail di accesso di %s. Non devi fare nulla.',
			// Modul Notify: Meldung an die Administrator-Adresse.
			'notify_subject_new' => 'Nuovo account del team su %s',
			'notify_subject_role' => 'Account con nuovi permessi su %s',
			'notify_intro_new' => 'Sul sito %s è stato creato un account con accesso al backend.',
			'notify_intro_role' => 'Sul sito %s un account esistente ha ottenuto l’accesso al backend.',
			'notify_login' => 'Nome utente',
			'notify_email' => 'Indirizzo e-mail',
			'notify_role' => 'Ruolo',
			'notify_kind' => 'Operazione',
			'notify_kind_new' => 'Nuovo account',
			'notify_kind_role' => 'Permessi estesi',
			'notify_actor' => 'Avviato da',
			'notify_actor_none' => 'nessun utente connesso',
			'notify_more' => 'Altri account: %d',
			'notify_caps' => 'Permessi singoli',
			'notify_colon' => ': ',
			'notify_via' => 'Canale',
			'notify_via_cli' => 'WP-CLI',
			'notify_via_cron' => 'Operazione pianificata (cron)',
			'notify_via_rest' => 'API REST',
			'notify_via_login' => 'Pagina di accesso',
			'notify_via_admin' => 'Backend',
			'notify_via_site' => 'Sito web',
			'notify_ip' => 'Indirizzo IP',
			'notify_time' => 'Data e ora',
			'notify_outro' => 'Se era previsto, non c’è nulla da fare. In caso contrario: controlla subito l’account e bloccalo o eliminalo. Elenco degli utenti:',
			'pwd_grace'         => 'La tua password non rispetta le regole di questo sito. Impostane una nuova entro il %s.',
			'pwd_now'           => 'La tua password non rispetta le regole di questo sito. Impostane una nuova adesso per continuare a lavorare.',
			'pwd_cta'           => 'Imposta una nuova password',
			'pwd_where'         => 'Più in basso fai clic su «%s».',
		),
		'en' => array(
			'title'           => 'Welcome back',
			'title_hl'        => 33,
			'code'            => 'Enter code',
			'code_hl'         => 46,
			'backup'          => 'Enter backup code',
			'backup_hl'       => 27,
			'intro'           => 'Sign in with your login details.',
			'intro_email'     => 'Sign in with your email address.',
			'intro_2fa'       => 'Sign in. We’ll then send you a code by email.',
			'intro_email_2fa' => 'Sign in with your email address. We’ll then send you a code by email.',
			'micro'           => 'Protected by two-factor authentication',
			'footer'          => 'Technical support by Beyondweb GmbH',
			'nav'             => 'Language',
			'email_label'     => 'Email address',
			'back'            => 'Back to the website',
			'prompt'          => 'We’ve sent a code to your email address.',
			'prompt_ttl'      => ' It is valid for %d minutes.',
			'code_label'      => 'Code from the email',
			'verify'          => 'Confirm',
			'resend'          => 'Resend code',
			'problems'        => 'Problems?',
			'use_backup'      => 'Use a backup code',
			'send_code'       => 'Send a code by email',
			'backup_prompt'   => 'Enter one of your backup codes. Each code works only once.',
			'backup_label'    => 'Backup code',
			'error'           => '<strong>Error:</strong> Email address or password is incorrect.',
			'mail_code_subject' => 'Your login code for %s',
			'mail_code_intro'   => 'Your login code for %s:',
			'mail_code_valid'   => 'The code is valid for %d minutes. Enter it on the login page.',
			'mail_code_enter'   => 'Enter the code on the login page.',
			'mail_code_q'       => 'Didn’t try to log in?',
			'mail_code_a'       => 'You can ignore this message. Without the code, nobody can get into your account.',
			'mail_auto'         => 'Automated message from %s',
			'mail_reset_subject' => 'Reset your password for %s',
			'mail_reset_intro'  => 'A new password was requested for your account at %s.',
			'mail_reset_cta'    => 'Set a new password',
			'mail_link_hint'    => 'If the link doesn’t work, copy this address into your browser:',
			'mail_reset_q'      => 'Didn’t request a new password?',
			'mail_reset_a'      => 'You can ignore this message. Your password stays the same.',
			'mail_new_subject'  => 'Your account at %s',
			'mail_new_intro'    => 'An account has been created for you at %s.',
			'mail_new_email'    => 'You sign in with this email address: %s',
			'mail_new_user'     => 'Your username: %s',
			'mail_new_cta'      => 'Set your password',
			'upload_image'      => 'This image is %1$s. The limit is %2$s. Please reduce it and upload it again.',
			'upload_file'       => 'This file is %1$s. The limit is %2$s.',
			'upload_hint'       => 'Images up to %1$s, other files up to %2$s.',
			'error_label'       => 'Error:',
			'error_login'       => 'Email address or password is incorrect.',
			'error_login_user'  => 'Username or password is incorrect.',
			'lockout'           => '<b>Note:</b> Too many failed attempts. You can log in again in %s.',
			'lockout_later'     => '<b>Note:</b> Too many failed attempts. Please try again later.',
			'code_invalid'      => 'Error: The code is incorrect.',
			'code_locked'       => 'Error: Too many incorrect codes. Try again in %s. This limit protects your account against automated attacks.',
			'warn_one'          => 'Note: There was %1$s login attempt on your account without a valid code, most recently %2$s ago. If this wasn’t you, please change your password.',
			'warn_many'         => 'Note: There were %1$s login attempts on your account without a valid code, most recently %2$s ago. If this wasn’t you, please change your password.',
			'forced_reset'      => 'Too many login attempts with an incorrect code. This suggests that someone knows the password. To protect the account, the password has been reset.',
			'forced_reset_hint' => 'Is this your account? You will find an email with the next steps in your inbox.',
			'pw_intro'          => 'The password needs',
			'pw_len'            => 'at least %d characters',
			'pw_len_one'        => 'at least %d character',
			'pw_upper'          => 'an uppercase letter',
			'pw_lower'          => 'a lowercase letter',
			'pw_digit'          => 'a number',
			'pw_special'        => 'a special character',
			'pw_unique'         => 'at least %d different characters',
			'pw_unique_one'     => 'at least %d character',
			'pw_and'            => 'and',
			'pw_max'            => 'The password must not be longer than %d characters.',
			'mail_pwc_subject'  => 'Your password for %s was changed',
			'mail_pwc_intro'    => 'The password for your account at %s was changed.',
			'mail_emc_subject'  => 'Your email address at %s was changed',
			'mail_emc_intro'    => 'The email address of your account at %s was changed. New address:',
			'mail_notme_q'      => 'Not you?',
			'mail_notme_a'      => 'Then please contact:',
			'mail_test_subject' => 'Test message from %s',
			'mail_test_intro'   => 'This message checks the delivery of login emails from %s. There is nothing you need to do.',
			// Modul Notify: Meldung an die Administrator-Adresse.
			'notify_subject_new' => 'New team account on %s',
			'notify_subject_role' => 'Account with new permissions on %s',
			'notify_intro_new' => 'An account with access to the admin area was created on the website %s.',
			'notify_intro_role' => 'An existing account was given access to the admin area of the website %s.',
			'notify_login' => 'Username',
			'notify_email' => 'Email address',
			'notify_role' => 'Role',
			'notify_kind' => 'Event',
			'notify_kind_new' => 'New account',
			'notify_kind_role' => 'Permissions extended',
			'notify_actor' => 'Triggered by',
			'notify_actor_none' => 'nobody was logged in',
			'notify_more' => 'More accounts: %d',
			'notify_caps' => 'Individual capabilities',
			'notify_colon' => ': ',
			'notify_via' => 'Channel',
			'notify_via_cli' => 'WP-CLI',
			'notify_via_cron' => 'Scheduled task (cron)',
			'notify_via_rest' => 'REST API',
			'notify_via_login' => 'Login page',
			'notify_via_admin' => 'Admin area',
			'notify_via_site' => 'Website',
			'notify_ip' => 'IP address',
			'notify_time' => 'Date and time',
			'notify_outro' => 'If this was planned, there is nothing to do. If not: check the account right away and block or delete it. User list:',
			'pwd_grace'         => 'Your password does not meet the password rules of this website. Please set a new one by %s.',
			'pwd_now'           => 'Your password does not meet the password rules of this website. Set a new one now to continue working.',
			'pwd_cta'           => 'Set a new password',
			'pwd_where'         => 'Click “%s” further down.',
		),
	);

	$cache[ $lang ] = $all[ $lang ];
	return $cache[ $lang ];
}

/**
 * Meldungen von WordPress auf der Login-Seite in der du-Form (nur Deutsch).
 * Die deutschen Sprachpakete verwenden je nach Variante «Sie». Die eigenen Texte
 * dieses Plugins sind in der du-Form, deshalb gleichen diese Texte die Anrede an.
 * Schluessel ist der englische Originaltext von WordPress.
 */
function bw_protect_core_du() {
	return array(
		'You are now logged out.'                        => 'Du hast dich abgemeldet.',
		'You are attempting to log out of %s'            => 'Du bist dabei, dich von %s abzumelden.',
		'Do you really want to <a href="%s">log out</a>?' => 'Möchtest du dich wirklich <a href="%s">abmelden</a>?',
		'You have logged in successfully.'               => 'Du bist angemeldet.',
		'Your session has expired. Please log in to continue where you left off.' => 'Deine Sitzung ist abgelaufen. Melde dich an, um weiterzuarbeiten.',
		'Please log in again.'                           => 'Bitte melde dich erneut an.',
		'Selecting "Remember Me" increases the length of time until you&#8217;re asked to log in again on this device. To keep your account secure, use this option only on your personal devices.' => 'Mit «Angemeldet bleiben» wirst du auf diesem Gerät länger nicht nach der Anmeldung gefragt. Nutze die Option nur auf deinen eigenen Geräten.',
		'Please enter your username or email address. You will receive an email message with instructions on how to reset your password.' => 'Gib deinen Benutzernamen oder deine E-Mail-Adresse ein. Du erhältst eine E-Mail mit einem Link, über den du ein neues Passwort festlegst.',
		'Check your email'                               => 'Prüfe dein Postfach',
		'Check your email for the confirmation link, then visit the <a href="%s">login page</a>.' => 'Prüfe dein Postfach: Dort findest du den Link zur Bestätigung. Danach geht es zur <a href="%s">Anmeldeseite</a>.',
		'Enter your new password below or generate one.' => 'Gib dein neues Passwort ein oder lass eines generieren.',
		'Your password has been reset.'                  => 'Dein Passwort wurde geändert.',
		'<strong>Error:</strong> Your password reset link appears to be invalid. Please request a new link below.' => '<strong>Fehler:</strong> Der Link zum Zurücksetzen des Passworts ist ungültig. Fordere unten einen neuen an.',
		'<strong>Error:</strong> Your password reset link has expired. Please request a new link below.' => '<strong>Fehler:</strong> Der Link zum Zurücksetzen des Passworts ist abgelaufen. Fordere unten einen neuen an.',
		'Registration confirmation will be emailed to you.' => 'Du erhältst eine Bestätigung per E-Mail.',
		'Registration complete. Please check your email, then visit the <a href="%s">login page</a>.' => 'Die Registrierung ist abgeschlossen. Prüfe dein Postfach, danach geht es zur <a href="%s">Anmeldeseite</a>.',
		'<strong>Error:</strong> Cookies are blocked or not supported by your browser. You must <a href="%s">enable cookies</a> to use WordPress.' => '<strong>Fehler:</strong> Cookies sind gesperrt oder werden von deinem Browser nicht unterstützt. Du musst <a href="%s">Cookies aktivieren</a>, um dich anzumelden.',
		'<strong>You have successfully updated WordPress!</strong> Please log back in to see what&#8217;s new.' => '<strong>WordPress wurde aktualisiert.</strong> Melde dich wieder an.',
		'Recovery Mode Initialized. Please log in to continue.' => 'Wiederherstellungsmodus gestartet. Melde dich an, um fortzufahren.',
		'Unknown email address. Check again or try your username.' => 'Unbekannte E-Mail-Adresse. Prüfe die Schreibweise oder versuche es mit deinem Benutzernamen.',
		'<strong>Error:</strong> The username <strong>%s</strong> is not registered on this site. If you are unsure of your username, try your email address instead.' => '<strong>Fehler:</strong> Der Benutzername <strong>%s</strong> ist auf dieser Website nicht registriert. Versuche es stattdessen mit deiner E-Mail-Adresse.',
		'<strong>Error:</strong> Please type your email address.' => '<strong>Fehler:</strong> Bitte gib deine E-Mail-Adresse ein.',
		'<strong>Error:</strong> The email could not be sent. Your site may not be correctly configured to send emails. <a href="%s">Get support for resetting your password</a>.' => '<strong>Fehler:</strong> Die E-Mail konnte nicht gesendet werden. Bitte melde dich bei der Betreuung dieser Website.',
		'Confirm your administration email'              => 'Bestätige die Administrator-E-Mail-Adresse',
		'Please verify that the <strong>administration email</strong> for this website is still correct.' => 'Bitte prüfe, ob die <strong>Administrator-E-Mail-Adresse</strong> dieser Website noch stimmt.',
		'This email may be different from your personal email address.' => 'Diese Adresse kann sich von deiner persönlichen E-Mail-Adresse unterscheiden.',
		'Please log in to %1$s to authorize %2$s to connect to your account.' => 'Bitte melde dich bei %1$s an, um %2$s mit deinem Konto zu verbinden.',
		'Please log in to %s to proceed with authorization.' => 'Bitte melde dich bei %s an, um mit der Autorisierung fortzufahren.',
		'Hint: The password should be at least twelve characters long. To make it stronger, use upper and lower case letters, numbers, and symbols like ! " ? $ % ^ &amp; ).' => 'Tipp: Das Passwort sollte mindestens zwölf Zeichen lang sein. Verwende Gross- und Kleinbuchstaben, Zahlen und Sonderzeichen.',
	);
}
