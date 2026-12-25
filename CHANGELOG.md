# Changelog

## 1.2.1
- Kleine Version, um das Selbst-Update aus 1.2.0 einmal im Betrieb zu prüfen (erst auf beyondweb.ch, danach auf weiteren Websites mit 1.2.0).
- Modul `update`: Version, Prüfsumme und PHP-/WordPress-Version in `update.json` sowie die Adresse der ZIP gelten nur noch ohne Zeilenumbruch am Ende. Bisher hätte `"1.2.1\n"` als Version gegolten und eine ungültige Adresse ergeben. Gefunden bei der unabhängigen Prüfung von 1.2.0.
- Modul `relay`: Token und Zufallswert der Anmeldung werden genauso streng geprüft (kein Zeilenumbruch am Ende).
- Sonst keine Änderungen. Wer 1.2.0 hat, bekommt 1.2.1 als normales Plugin-Update angeboten.

## 1.2.0
- Neues Modul `update`: WordPress findet neue Versionen von Beyondweb Protect selbst. Das Modul liest bei der Update-Prüfung von WordPress die Datei `update.json` aus dem neuesten Release auf GitHub. Updates erscheinen danach wie bei anderen Plugins im Backend, in MyKinsta und bei `wp plugin update`, auch für mehrere Websites auf einmal.
- Die Adresse der ZIP setzt das Modul aus der Version selbst zusammen, immer im Release dieses Repositorys. Vor dem Einspielen der neuesten Version prüft es die SHA-256-Prüfsumme aus `update.json` und bricht bei einer Abweichung ab.
- Releases lassen sich mit «automatisch» anlegen: Dann installieren die Websites die Version mit den automatischen Updates von WordPress selbst, innert etwa 12 Stunden. Ohne diese Angabe erscheint die Version nur als verfügbares Update.
- Release-Action und `bin/build.sh` legen zusätzlich `update.json` an (Version, Prüfsumme, automatisch ja/nein, minimale WordPress- und PHP-Version).
- Modul `relay`: Die Website meldet sich selbst bei der Vermittlungsstelle an, ein Token pro Website in `wp-config.php` ist nicht mehr nötig. Ohne Token plant das Modul in der Produktivumgebung eine Anmeldung per WP-Cron. Die Vermittlungsstelle prüft die Domain gegen das Site-Register von Beyondweb und schickt das Token per Rückruf an `admin-ajax.php` genau dieser Domain. Die Website speichert es nur, wenn der Zufallswert der laufenden Anmeldung passt (Option `bw_protect_relay_token`). Neuer AJAX-Endpunkt `bw_protect_relay_token` dafür, auch ohne Anmeldung erreichbar, ohne laufende Anmeldung immer 403.
- Scheitert die Anmeldung, folgen weitere Versuche nach 1, 2, 4, 8, 16 und danach alle 24 Stunden. Lehnt die Vermittlungsstelle das Token ab (`401 token`), löscht die Website es und meldet sich neu an.
- Neuer WP-CLI-Befehl `wp bw-protect relay-enroll` (mit `--neu`): meldet die Website sofort an. Verschickt keine Mail und gibt das Token nie aus.
- `mail-status`: Zeile `relay` nennt neu «noch nicht angemeldet» mit dem nächsten Anmeldeversuch oder «keine Produktivumgebung» und weist auf eine verbliebene Konstante `BW_PROTECT_RELAY` hin. Die Liste der Module enthält neu `update`.
- Die Konstante `BW_PROTECT_RELAY` aus 1.1.0 wird nicht mehr verwendet. Nach dem Update entfernen: `wp config delete BW_PROTECT_RELAY`.
- Vor dem Update beachten: Websites mit 1.1.0 oder älter brauchen 1.2.0 einmal per WP-CLI. Erst ab 1.2.0 holen sie Updates selbst. Abschalten pro Website: `bw_protect_disabled_modules update`.

## 1.1.0
- Neues Modul `relay`: Ersatzweg für die fünf Login-Mails des Moduls `mail` (Anmeldecode, Passwort zurücksetzen, neues Konto, Passwort geändert, E-Mail-Adresse geändert) über eine Vermittlungsstelle von Beyondweb (n8n, Versand über Brevo mit `wp@notify.beyondweb.ch`). Grund: Microsoft 365 hielt Login-Mails von Kundenwebsites zurück. Alle anderen Mails der Website laufen nie über diesen Weg.
- Ohne eigenes SMTP gehen die Login-Mails über die Vermittlungsstelle, mit eigenem SMTP (FluentSMTP, WP Mail SMTP, Easy WP SMTP, «Email Delivery» von ASE) weiter über dieses und nur bei dessen Fehler über die Vermittlungsstelle. Mit `BW_PROTECT_RELAY_ALWAYS` gehen sie auch bei eigenem SMTP zuerst über die Vermittlungsstelle.
- Die Website kennt keinen Zugang zu einem Mailanbieter. Sie schickt nur Mailart, Empfänger und Werte (Code, Link, Adressen) per HTTPS, die Mail entsteht in n8n aus festen Vorlagen. Eingeschaltet wird das Modul pro Website mit einem Token in `wp-config.php` (`BW_PROTECT_RELAY`), das nur für die eigene Domain gilt. Ohne Token ändert sich nichts. Das Token steht nie im Repository, in der Datenbank, im Log oder in einer Ausgabe.
- Fallback: Antwortet die Vermittlungsstelle nicht innerhalb von 5 Sekunden oder mit einem Fehler, geht die Mail wie bisher über die Website. Eintrag im PHP-Error-Log mit Grund und gekürztem Empfänger. Nach einem Ausfall oder abgelehnten Token nutzt das Modul 5 Minuten lang direkt den normalen Weg.
- Modul `mail`: Die fünf Mails tragen eine interne Kopfzeile mit einem zufälligen Wert pro Anfrage, an der `relay` sie erkennt. Sie wird nach allen `wp_mail`-Filtern entfernt und kommt nicht im Postfach an. Die Code-Mail wird jetzt ganz am Anfang der `wp_mail`-Filter als HTML gekennzeichnet, damit Plugins, die den Inhalt danach ändern, die Erkennung nicht stören.
- `wp bw-protect mail-status` zeigt eine neue Zeile `relay` (Weg der Login-Mails oder aus mit Grund, Pause nach Fehler), in JSON unter `relay`. Das Token gibt der Befehl nie aus.
- Neuer WP-CLI-Befehl `wp bw-protect relay-test <user-id>`: schickt eine Testnachricht über die Vermittlungsstelle an ein Konto, ohne Fallback, und nennt bei einem Fehler den Grund. Nur nach Absprache auslösen.
- Vor dem Update beachten: Auf Websites ohne eigenes SMTP stehen die fünf Mails mit gesetztem Token nur noch in Brevo. Scheitert ein eigenes SMTP und geht die Mail danach über die Vermittlungsstelle, zeigt «Passwort vergessen» trotzdem eine Fehlermeldung. Das Modul lässt sich mit `bw_protect_disabled_modules relay` abschalten.

## 1.0.12
- Modul `mail`, Mail mit dem Anmeldecode: Der Satz nach der Frage «Du hast dich nicht angemeldet?» lautet neu «Dann kannst du diese Nachricht ignorieren. Ohne den Code kommt niemand in dein Konto.», in Französisch, Italienisch und Englisch sinngemäss. Bisher stand dort «Dann kennt jemand dein Passwort. Ändere es bitte sofort.». Microsoft 365 hat die Code-Mail vermutlich wegen dieses Satzes als Phishing eingestuft und zurückgehalten, obwohl der Versand über SMTP sauber lief. Der neue Text folgt der Mail «Passwort zurücksetzen», die bei Microsoft 365 ankam. Aufbau und Gestaltung der Mail bleiben gleich.
- Neuer WP-CLI-Befehl `wp bw-protect mail-status`: zeigt, welches Plugin den Mailversand übernimmt (FluentSMTP, WP Mail SMTP, Easy WP SMTP, «Email Delivery» von ASE), Absenderadresse und -name samt «Force From», den Anmeldecode per E-Mail von ASE Pro mit den Pflichtrollen, das Modul `twofa`, die Version und abgeschaltete Module. Mit `--format=json` als JSON. Der Befehl liest nur: Er verschickt nichts und schreibt nichts in die Datenbank. Zugangsdaten der SMTP-Verbindungen, API-Schlüssel und den Login-Pfad gibt er nie aus. Er läuft auch, wenn Module abgeschaltet sind, und über WP-CLI bei Kinsta.

## 1.0.11
- Neues Modul `notify`: Meldung per Mail, wenn ein Team-Konto entsteht oder ein bestehendes Konto Team-Rechte erhält (Rollenwechsel, zusätzliche Rolle, einzelnes Recht). Sie geht an die Administrator-E-Mail-Adresse der Website und nennt Konto, Rolle, angemeldetes Konto, Weg, IP-Adresse und Zeit. Kundenkonten lösen nichts aus. Erfasst ist jeder Weg über WordPress (Backend, REST-Schnittstelle, WP-CLI, Plugins), nicht aber ein Eintrag direkt in der Datenbank. Details und Grenzen im README.
- Geht die Meldung an die Administrator-Adresse, ersetzt sie für Team-Konten den Hinweis «Neue Benutzerregistrierung» von WordPress an dieselbe Adresse. Die Mail ans neue Konto bleibt unverändert.
- Neuer Schalter `bw_protect_notify_email` für andere Empfänger. Der Hinweis von WordPress an die Administrator-Adresse bleibt dann bestehen. Abschalten: `wp option update bw_protect_disabled_modules notify`.
- Vor dem Update beachten: Auf Websites, auf denen die Administrator-Adresse dem Kunden gehört, bekommt der Kunde die Meldung. Wer Team-Konten per WP-CLI anlegt (z. B. beim Einrichten), löst sie ebenfalls aus.

## 1.0.10
- Korrektur für Websites mit WPML und eigenem Login-Pfad: Login-Adressen, die nur `wp_lang` tragen (nach dem Abmelden, im Anmeldefenster, in älteren Mails), führten in einer Zweitsprache weiterhin auf die Fehlerseite. Ursache war das Modul `path`: Es verglich den Aufruf mit der Login-Adresse, wie WPML sie für die aktuelle Sprache umbaut (`/en/wp-login.php`), und hielt den gewöhnlichen Aufruf von `wp-login.php` deshalb für ungewöhnlich. Massgebend ist jetzt der Pfad von `wp-login.php` selbst, die von WPML umgebaute Adresse gilt weiterhin. Damit greift die Ergänzung um `lang` aus 1.0.9 auch mit eigenem Login-Pfad.
- Mails auf Websites mit WPML: Der Sprachordner fällt aus den Links auch dann weg, wenn er anders heisst als der Sprachcode von WPML (eigene Sprachen wie `en-us` mit Ordner `en`).

## 1.0.9
- Websites mit WPML: Übersetzt WPML die Login-Seite, blendet es dort eine eigene Sprachwahl ein. Sie stand zusätzlich zur Sprachwahl des Plugins da. Hat die Website für das Plugin mindestens zwei Sprachen, fällt die von WPML jetzt weg, auch im Anmeldefenster bei abgelaufener Sitzung. Die Einstellungen von WPML bleiben unverändert.
- Korrektur für Websites mit WPML: Der Wechsel der Sprache auf der Login-Seite führte auf eine Fehlerseite. WPML leitete auf eine Login-Adresse mit Sprachordner um (`/en/wp-login.php`), ein eigener Login-Pfad ging dabei verloren. Für Sprachen, die in WPML aktiv sind, tragen die Links der Sprachwahl und die Links in den Mails «Passwort zurücksetzen» und «Neues Konto» jetzt zusätzlich den Sprachzusatz von WPML (`lang`). Die Mail-Links zeigen immer auf `wp-login.php` der Website, ohne Sprachordner.
- Websites mit WPML: Login-Adressen, die nur den WordPress-Zusatz `wp_lang` tragen (nach dem Abmelden, im Anmeldefenster, in älteren Mails), ergänzt das Plugin beim Aufruf einmal um `lang`. Das gilt für Seitenaufrufe, nicht für abgeschickte Formulare.
- Ohne WPML und auf Websites, auf denen WPML die Login-Seite nicht übersetzt, ändert sich nichts.
- Bekannte Grenzen: Ist die Sprachwahl des Plugins abgeschaltet (`bw_protect_lang_switcher` auf `off`) oder das Modul `login` aus, bleibt die Sprachwahl von WPML stehen, und ihr Wechsel führt mit eigenem Login-Pfad weiterhin auf die Fehlerseite. Sprachen, die in WPML aktiv sind, für die aber kein WordPress-Sprachpaket installiert ist, erscheinen in der Sprachwahl des Plugins nicht. Ohne das Modul `mail` bleiben die Mail-Links, wie WPML sie baut. Adressen mit mehr als 2000 Zeichen Abfrage ergänzt das Plugin nicht.

## 1.0.8
- Neues Modul `access`: Team-Konten melden sich nur noch über die Login-Seite an. Über andere Anmeldeformulare der Website (WooCommerce «Mein Konto» und Kasse, Login-Fenster des Themes, Login-Widgets, Mitgliederbereiche) scheitert ihre Anmeldung wie bei einem falschen Passwort. Damit führt die Anmeldung mit Passwort für Team-Konten immer über Login-Pfad und Anmeldecode. Ausgenommen sind Application Passwords und Anmeldewege ohne Passwort. Kundenkonten sind nicht betroffen. Das Modul setzt bei der Passwortprüfung von WordPress an und wirkt unabhängig von Adresse, Theme und Plugin.
- Vor dem Update beachten: Team-Konten, die sich bisher über ein Formular der Website angemeldet haben, brauchen den Weg über die Login-Seite. Versuchen sie es weiter über das Formular, zählt jeder Versuch als falsches Passwort, und das Login-Limit von ASE Pro sperrt die IP-Adresse. XML-RPC, REST und Plugins, die sich mit Benutzername und Passwort anmelden, nehmen das echte Passwort eines Team-Kontos nicht mehr an, nur noch ein Application Password. Auf Websites mit eigenen Rollen vorher die Rollen prüfen. Details im README.
- Team-Konto ist jedes Konto, das Inhalte bearbeiten, Benutzer verwalten oder im Shop arbeiten darf (Liste der Rechte im README). Filter `bw_protect_is_team` für Sonderfälle.
- Modul `path`: Den Login-Pfad sehen unter den Angemeldeten nur noch Team-Konten. Bisher genügte jedes angemeldete Konto, also auch ein Kundenkonto, das sich auf Shops jeder selbst anlegen kann. Für ein angemeldetes Kundenkonto gilt der Schutz auf der ganzen Website (Backend, Weiterleitungen wie `/login`). Ein Link zum Setzen des Passworts belegt den Pfad nur noch für Team-Konten. Über XML-RPC gibt die Website den Pfad nicht mehr aus. Ein Kundenkonto, das auf `wp-login.php` ein neues Passwort setzt, bekommt als Link «Anmelden» die Startseite, und auch beim Abmelden sieht es den Pfad nicht.
- Modul `rest`: Die Benutzerliste der REST-Schnittstelle gibt es nur noch für angemeldete Team-Konten. Angemeldete Kundenkonten erreichen weiterhin ihr eigenes Konto (`/wp/v2/users/me` und die eigene ID, inklusive der eigenen Application Passwords).
- Modul `mail`: Die Zeile «Technische Betreuung durch Beyondweb GmbH» steht nicht mehr in den Mails. Die Fusszeile nennt nur noch die Website. Auf der Login-Seite bleibt die Zeile.
- Neues Modul `password`: Frist für Team-Konten, deren Passwort die Passwortregeln von ASE Pro nicht erfüllt. Geprüft wird nach der Anmeldung auf der Login-Seite. Bis zum Stichtag (90 Tage, pro Website einstellbar) zeigt das Backend einen Hinweis, danach führt es aufs Profil, bis ein neues Passwort gesetzt ist, das die Regeln erfüllt. Für Team-Konten gelten die Regeln auch in den Passwort-Formularen von WooCommerce, wo ASE Pro sie nicht prüft. Ohne aktive Passwortregeln in ASE Pro tut das Modul nichts.
- Schalter `bw_protect_disabled_modules` nimmt mehrere Module auch als einfache Liste mit Leerzeichen an (`'access password'`), damit es über WP-CLI bei Kinsta geht. Neue Schalter `bw_protect_password_days` und `bw_protect_password_start`.

## 1.0.7
- Neues Modul `twofa`: Verlangt ASE Pro für ein Konto den Anmeldecode per E-Mail, schaltet das Plugin ihn bei der ersten Anmeldung ein, sobald das Passwort stimmt. Der Code gilt damit schon für diese Anmeldung. Bisher aktivierte ASE Pro den Code erst beim Öffnen des Profils im Backend, mit englischen Hinweisen. Bei einer offenen Sitzung wird der Code beim nächsten Seitenaufruf im Backend eingeschaltet, ohne Umleitung aufs Profil. Ob die Pflicht gilt, bestimmt weiterhin ASE Pro.
- Vor dem Update beachten: Ist die 2FA von ASE Pro auf einer Website schon aktiv und dort die Option «Enable the email method by default» eingeschaltet, stellt das neue Modul alle Konten der Pflichtrollen bei der nächsten Anmeldung oder beim nächsten Seitenaufruf im Backend auf den Code per E-Mail um, auch Administrator-Konten und ohne Frist. Diese Konten haben keine Backup-Codes. Vorher den Mailversand der Website prüfen, Details und Notausgang im README.
- Anmeldefenster bei abgelaufener Sitzung, Schritt mit dem Code: «Bestätigen» als Hauptbutton, «Code erneut senden» als Link darunter, wie auf der Login-Seite. Das Fenster bleibt auch nach einem falschen Code und nach «Code erneut senden» im Fenster-Design.
- Seite «Administrator-E-Mail bestätigen»: «Aktualisieren» als zweiter Button über dem Hauptbutton.
- Korrektur: In den Mails «Passwort geändert» und «E-Mail-Adresse geändert» erschien ein Apostroph im Namen der Website oder in der Adresse als `&#039;`.
- Rückfrage von WordPress beim Abmelden ohne gültigen Link in der du-Form.

## 1.0.6
- Meldungen von ASE Pro auf der Login-Seite in Deutsch, Französisch, Italienisch und Englisch statt nur Englisch: falsche Anmeldung, falscher Code, Hinweis auf fehlgeschlagene Anmeldungen, Sperre nach zu vielen Versuchen, Passwortregeln.
- Deutsch durchgehend in der du-Form: Meldungen von WordPress auf der Login-Seite werden angeglichen.
- Seite «Neues Passwort» im Design der Login-Seite: «Passwort generieren» als zweiter Button, ruhige Anzeige der Passwortstärke, Hinweis zu den Passwortregeln in der Sprache der Seite.
- Anmeldefenster bei abgelaufener Sitzung im Backend im selben Stil.
- Modul `mail`: Hinweise «Passwort geändert» und «E-Mail-Adresse geändert» im Stil der übrigen Mails.
- Modul `uploads`: Im Upload-Feld der Mediathek steht der Hinweis mit den Limits anstelle der Obergrenze des Servers.

## 1.0.5
- Sprachwahl auf mehrsprachigen Websites: ein Link je Sprache, oben rechts, auf schmalen Bildschirmen unter der Karte. Englisch ist immer dabei. Auf einsprachigen Websites ändert sich nichts.
- Eigene Texte in Deutsch, Französisch, Italienisch und Englisch. Die Login-Seite folgt der Sprache der Website, bisher waren die eigenen Texte immer deutsch.
- Das Sprach-Auswahlfeld von WordPress entfällt. Die neuen Links behalten die Adresszusätze der Login-Seite.
- Neues Modul `mail`: schlichte Mails für Anmeldecode, Passwort zurücksetzen und neues Konto, in der Sprache der Login-Seite bzw. des Benutzers.
- Neues Modul `uploads`: Grössenlimit für die Mediathek (Bilder 2 MB, andere Dateien 10 MB) mit Fehlermeldung.
- Neues Modul `rest`: Benutzerliste der REST-Schnittstelle nur für angemeldete Benutzer.
- Neues Modul `path`: Der Login-Pfad von ASE Pro ist auf `wp-login.php` und in Weiterleitungen aus dem Backend nur noch für Besucher sichtbar, die ihn schon kennen. Links von der Login-Seite zur Website senden keine Herkunftsangabe, das Logo führt nicht mehr zur Startseite. Ungewöhnliche Aufrufe von `wp-login.php` (Adresszusatz der REST-Schnittstelle, Anhänge hinter dem Dateinamen) gehen für nicht angemeldete Besucher auf die Fehlerseite von ASE Pro.
- Schalter `bw_protect_lang_switcher`, `bw_protect_upload_max_image`, `bw_protect_upload_max_file`.
- Robustheit: Benutzerlisten-Sperre hält auch gegen fremde REST-Filter und lässt OPTIONS-Anfragen durch, Upload-Limit erkennt Bilder über XML-RPC am Inhalt, Sprachlinks übernehmen die Adresszusätze unverändert, Fehler werden pro Anfrage nur einmal protokolliert, Link in der Mail «Neues Konto» öffnet die Seite in der Sprache des Benutzers.

## 1.0.4
- Keine Änderung am Code gegenüber 1.0.3. Erste öffentliche Version.

## 1.0.3
- Logo: Bild-URLs von fremden Servern werden nicht mehr verwendet.
- Texte der Login-Seite werden nur noch auf wp-login.php registriert, auf allen anderen Seiten läuft kein Code des Login-Moduls mehr mit.
- Aufräumen beim Löschen des Plugins (uninstall.php).
- Update URI gesetzt: WordPress nimmt nie ein Update von wordpress.org an.
- index.php in allen Ordnern.

## 1.0.2
- Fusszeile in jeder Fenstergrösse zweizeilig (Label unter dem Text).

## 1.0.1
- Layout passt sich der Fensterhöhe an, kein Scrollen auf Laptops.
- Schalter `bw_protect_logo` (auto, name, none).

## 1.0.0
- Erste Version als normales Plugin: Login-Design, Logo automatisch, deutsche Texte für die 2FA-Anmeldung von ASE Pro.
- Schutz gegen übergrosse Logo-Bilder, Fehler in einem Modul blockieren die Site nicht.
