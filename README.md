# Beyondweb Protect

WordPress-Plugin für Websites, die Beyondweb technisch betreut. Zehn Module:

| Modul | Was es macht |
|---|---|
| `login` | Einheitliche Login-Seite samt «Neues Passwort» und Anmeldefenster bei abgelaufener Sitzung, Kundenlogo automatisch, eigene Texte und die Meldungen von ASE Pro in Deutsch, Französisch, Italienisch und Englisch, Sprachwahl auf mehrsprachigen Websites |
| `path` | Schützt den eigenen Login-Pfad von ASE Pro («Change Login URL») vor dem Auslesen |
| `mail` | Schlichte Mails ohne Farben und Bilder für Anmeldecode (2FA von ASE Pro), Passwort zurücksetzen, neues Konto, Passwort geändert und E-Mail-Adresse geändert |
| `relay` | Schickt diese fünf Mails über den zentralen Versand von Beyondweb statt über den Versand der Website, mit Fallback. Nur aktiv, wenn die Konstante `BW_PROTECT_RELAY` in `wp-config.php` steht |
| `uploads` | Grössenlimit für Uploads in die Mediathek: Bilder 2 MB, alle anderen Dateien 10 MB, mit verständlicher Fehlermeldung |
| `rest` | Benutzerliste der REST-Schnittstelle nur für angemeldete Team-Konten. Jedes angemeldete Konto erreicht weiterhin sein eigenes |
| `twofa` | Schaltet den Anmeldecode per E-Mail (2FA von ASE Pro) schon bei der ersten Anmeldung ein, statt erst beim Öffnen des Profils |
| `access` | Team-Konten melden sich nur über die Login-Seite an. Über Anmeldeformulare der Website (WooCommerce «Mein Konto», Login-Fenster des Themes, Login-Widgets) kommen sie nicht hinein. Kundenkonten sind nicht betroffen |
| `password` | Frist für Team-Konten, deren Passwort die Passwortregeln von ASE Pro nicht erfüllt: Hinweis im Backend, nach 90 Tagen ist ein neues Passwort Pflicht |
| `notify` | Meldung per Mail an die Administrator-Adresse der Website, wenn ein Team-Konto entsteht oder ein bestehendes Konto Team-Rechte erhält |

Das Plugin hat keine Einstellungsseite und keine eigenen REST- oder AJAX-Endpunkte. Es ersetzt Betreff und Inhalt der Mails, die ASE Pro und WordPress ohnehin versenden. Eine einzige Mail verschickt es selbst: die Meldung des Moduls `notify` an die Administrator-Adresse der Website. Eine Verbindung nach aussen baut es nur mit dem Modul `relay` auf, und nur wenn dessen Konstante gesetzt ist: zum SMTP-Server des zentralen Versands. Die Sicherheitseinstellungen selbst bleiben in ASE Pro.

## Installation und Update (WP-CLI, z. B. über Kinsta)

```
wp plugin install https://github.com/beyondweb-gmbh/beyondweb-protect/releases/download/v1.1.0/beyondweb-protect-1.1.0.zip --activate --force
```

Derselbe Befehl aktualisiert eine bestehende Installation. Zurück auf eine ältere Version: denselben Befehl mit der älteren Versionsnummer.

Kinsta erlaubt in WP-CLI-Befehlen nur Buchstaben, Zahlen, Leerzeichen, einfache Anführungszeichen und `_ - . / : =`. Release-Links erfüllen das, Links mit `?`, `&` oder `%` nicht.

## Team-Konten und Kundenkonten

Mehrere Module unterscheiden zwischen Team-Konten und allen anderen Konten. Ein Team-Konto ist jedes Konto, das Inhalte bearbeiten oder die Website bzw. den Shop verwalten darf. Es hat mindestens eines dieser Rechte:

- Inhalte und Einstellungen: `edit_posts`, `edit_pages`, `manage_options`, `edit_theme_options`
- Benutzer: `list_users`, `edit_users`, `create_users`, `promote_users`
- Shop: `manage_woocommerce`, `view_admin_dashboard`, `edit_shop_orders`, `edit_products`, `view_woocommerce_reports`

Das sind von Haus aus Administrator, Redakteur, Autor, Mitarbeiter und Shop-Manager. Massgebend sind die Rechte, nicht der Name der Rolle: Eigene Rollen werden so richtig eingeordnet, zum Beispiel eine Rolle, die nur Bestellungen bearbeitet. Abonnenten, Shop-Kunden und Mitglieder sind Kundenkonten. Das Recht, Dateien hochzuladen, zählt bewusst nicht: Manche Plugins geben es auch Kunden.

Vor dem Einschalten auf einer Website mit eigenen Rollen die Rollen prüfen (`wp role list`). Rollen von Marktplatz- und Kurs-Plugins (Händler, Kursleiter) haben oft das Recht `edit_posts` oder `edit_products` und gelten damit als Team-Konten. Melden sich diese Konten über ein Formular der Website an, müssen sie über den Filter ausgenommen werden, sonst kommen sie nicht mehr hinein.

Die Regel baut auf derjenigen auf, mit der WooCommerce den Zugang zum Backend entscheidet. Für Sonderfälle lässt sich die Einordnung über den Filter `bw_protect_is_team` ändern (Ergebnis, Konto).

## Anmeldung nur über die Login-Seite

Websites mit Kundenkonten haben neben der Login-Seite von WordPress weitere Anmeldeformulare: «Mein Konto» und die Kasse von WooCommerce, Login-Fenster des Themes, Login-Widgets von Page-Buildern, Mitgliederbereiche. Diese Formulare melden direkt an. Login-Pfad, Anmeldecode per E-Mail und das Design der Login-Seite kommen dabei nicht zum Zug.

Mit dem Modul `access` kommt ein Team-Konto über solche Formulare nicht mehr hinein. Die Anmeldung scheitert dort genau wie bei einem falschen Passwort, mit derselben Meldung und ohne Hinweis darauf, dass das Passwort gestimmt hätte. Der Weg für Team-Konten ist die Login-Seite (bei aktivem Login-Pfad von ASE Pro also dieser Pfad), dort mit Anmeldecode. Kundenkonten melden sich wie bisher über die Formulare der Website an.

Das Modul setzt bei der Passwortprüfung von WordPress an, nicht bei einem bestimmten Formular. Es wirkt deshalb bei jedem Formular, das ein Passwort über WordPress prüft, gleich unter welcher Adresse und von welchem Plugin oder Theme.

Unberührt bleiben:

- die Login-Seite selbst und das Anmeldefenster bei abgelaufener Sitzung
- Application Passwords (REST, XML-RPC, Apps)
- das eigene, bereits angemeldete Konto, z. B. «aktuelles Passwort» beim Ändern der Kontodetails in WooCommerce
- WP-CLI
- Anmeldungen ohne Passwortprüfung, z. B. Einmal-Links des Hosters

Was sich für Team-Konten ändert:

- Wer mit einem Team-Konto auch im Shop einkauft, meldet sich zuerst über die Login-Seite an und ist danach auch im Shop angemeldet.
- XML-RPC, REST und andere Schnittstellen nehmen das echte Passwort eines Team-Kontos nicht mehr an, nur noch ein Application Password. Das betrifft auch Plugins, die sich mit Benutzername und Passwort anmelden (JWT-Anmeldung, Basic Auth) und die WordPress-App über XML-RPC. Jetpack meldet sich nicht mit Passwörtern an.
- Abgelehnte Versuche zählen wie falsche Passwörter. Das Login-Limit von ASE Pro sperrt nach zu vielen davon die IP-Adresse.

Grenzen:

- Anmeldewege, die kein Passwort über WordPress prüfen (Social Login, Magic Link, Anmeldung über LDAP oder SSO), deckt das Modul nicht ab. Solche Plugins gehören nicht zum Standard.
- Application Passwords gelten ohne Login-Pfad und Anmeldecode. Das ist ihr Zweck.
- Prüft ein Plugin ein Passwort ohne Angabe des Kontos, sucht das Modul das Konto über den gespeicherten Hash. Das ist eine zusätzliche Abfrage der Benutzertabelle, nur nach einer erfolgreichen Prüfung. Sie fällt auch bei Application Passwords an, die vor WordPress 6.8 angelegt wurden. Auf Websites mit sehr vielen Konten und einer Schnittstelle, die häufig abfragt, solche Application Passwords neu anlegen.
- In einem Netzwerk (Multisite) zählen die Rechte auf der Website, auf der die Anmeldung läuft. Wer nur auf einer anderen Website des Netzwerks zum Team gehört, gilt hier als Kundenkonto.
- Tritt im Modul ein Fehler auf, gilt das Ergebnis von WordPress und der Fehler steht im Log. Umgekehrt würde ein Fehler alle Konten aussperren, auch Kunden.

## Login-Pfad

ASE Pro verlegt die Login-Seite auf einen eigenen Pfad. Einige Adressen von WordPress bleiben aber ohne diesen Pfad erreichbar und geben einen Link zur Login-Seite aus oder leiten auf sie weiter. Das Modul `path` schliesst diese Lücke:

- Die echte Login-Adresse bekommt auf `wp-login.php` nur zu sehen, wer den Pfad nachweislich schon kennt: Er steht in der aufgerufenen Adresse oder in der Herkunft der Anfrage, die Person hat die Login-Seite in den letzten 24 Stunden geöffnet (Cookie `bw_protect_lp`, technisch notwendig, enthält weder den Pfad noch Personendaten), sie hat einen gültigen Link zum Setzen des Passworts für ein Team-Konto geöffnet, oder sie ist mit einem Team-Konto angemeldet. Alle anderen bekommen statt der Login-Adresse die Startseite. Ein Kundenkonto genügt nicht, weder angemeldet noch mit einem Link zum Setzen des Passworts: Auf Websites mit offener Registrierung kann sich jeder eines anlegen. Für ein angemeldetes Kundenkonto gilt der Schutz auf der ganzen Website, auch im Backend und bei Weiterleitungen wie `/login`. Das Anmeldefenster bei abgelaufener Sitzung entfällt im Backend für diese Konten. Über XML-RPC gibt die Website den Pfad nie aus.
- Dasselbe gilt für Weiterleitungen von `wp-admin` und `wp-login.php` auf die Login-Seite. Öffentliche Seiten bleiben unberührt: Schickt eine Website ihre Besucher dort absichtlich zur Anmeldung (Mitgliederbereich, Login-Zwang), funktioniert das weiter und zeigt den Pfad wie bisher.
- Links von der Login-Seite zur Website («Zurück zur Website», Datenschutzerklärung) senden keine Herkunftsangabe. Das Logo führt nicht mehr zur Startseite. So landet der Pfad nicht in Statistik-Skripten der Website.
- Ungewöhnliche Aufrufe von `wp-login.php` (Adresszusatz der REST-Schnittstelle, Anhänge hinter dem Dateinamen) gehen auf die Fehlerseite von ASE Pro, ausser für angemeldete Team-Konten. Solche Anfragen kommen im normalen Betrieb nicht vor.

Abgesehen davon blockiert das Modul keine Anfrage und ändert nichts an der Anmeldung selbst. Ohne aktiven Login-Pfad in ASE Pro tut es nichts. Der Pfad steht nur in den ASE-Einstellungen der Website, nie in diesem Repository.

Grenzen: Wer ein Team-Konto hat, kennt den Pfad oder kann ihn erfahren. Gibt das Theme auf öffentlichen Seiten selbst einen Login-Link aus, steht der Pfad dort weiterhin. Der Pfad darf kein Wort sein, das WordPress selbst als Adresszusatz verwendet (z. B. `action`, `key`). Der Pfad ersetzt weder 2FA noch Login-Limit.

## Anmeldecode (2FA)

ASE Pro verlangt den Anmeldecode per E-Mail für die Rollen, die in seinen Einstellungen angehakt sind. Eingeschaltet wird er für ein Konto aber erst, wenn dessen Profil im Backend geladen wird. Bis dahin meldet sich die Person ohne Code an und wird je nach Frist auf ihr Profil geleitet, mit englischen Hinweisen.

Das Modul `twofa` zieht diesen Schritt vor:

- Bei der Anmeldung auf `wp-login.php`, sobald das Passwort stimmt. Der Code wird schon für diese Anmeldung verlangt, die Person sieht direkt die Code-Seite.
- Bei einer offenen Sitzung im Backend, beim nächsten Seitenaufruf und ohne Umleitung aufs Profil. Der Code gilt dann ab der nächsten Anmeldung.

Das Modul entscheidet nichts selbst: Es wirkt nur, wenn in ASE Pro die 2FA aktiv ist, E-Mail als Methode erlaubt ist, die Option «Enable the email method by default» eingeschaltet ist und die Rolle des Kontos zur Pflicht gehört. Wer schon eine Methode nutzt, bleibt unverändert. Es wird nur ein Faktor eingeschaltet, nie einer entfernt. Anmeldungen über REST, XML-RPC und Application Passwords lösen das Einschalten nicht aus. Ist der Code für ein Konto eingeschaltet, lehnt ASE Pro in seiner Standardeinstellung Anmeldungen mit Benutzername und Passwort über REST und XML-RPC für dieses Konto ab.

Vor dem Update auf 1.0.7 und vor dem Einschalten der 2FA beachten:

- Sind die Bedingungen oben auf einer Website schon erfüllt, stellt das Modul alle Konten der Pflichtrollen um, sobald sie sich das nächste Mal anmelden oder eine Seite im Backend aufrufen. Das gilt auch für Administrator-Konten. Die Frist von ASE Pro bis zur Einrichtung entfällt für diese Konten.
- Automatisch umgestellte Konten haben keine Backup-Codes. Der Code per E-Mail ist ihr einziger Weg. Kommt er nicht an, kann sich das Konto nicht anmelden.
- Deshalb vorher den Mailversand der Website an ein echtes Postfach prüfen.

Notausgang per WP-CLI, schaltet die 2FA von ASE Pro für die ganze Website aus: `wp option patch update admin_site_enhancements two_factor_authentication false --format=json`. Ein einzelnes Konto lässt sich bei aktivem Modul nicht über die Benutzer-Meta befreien, die nächste Anmeldung schaltet den Code wieder ein. Dauerhaft hilft nur, die Rolle in ASE Pro aus der Pflicht zu nehmen. Modul abschalten und Meta löschen hilft nur, bis das Profil des Kontos im Backend geöffnet wird: Dann schaltet ASE Pro den Code selbst wieder ein.

Die 2FA muss von ASE Pro kommen. Der Betrieb neben dem eigenständigen Plugin «Two Factor» ist nicht geprüft.

Auf Websites mit weiteren Anmeldeformularen (Shop, Mitgliederbereich) sorgt das Modul `access` dafür, dass Team-Konten nur über die Login-Seite hineinkommen und der Code damit immer verlangt wird. In ASE Pro muss die Pflicht für alle Rollen mit Team-Konten angehakt sein, auf Shops also auch für den Shop-Manager.

## Passwort-Frist

Die Passwortregeln von ASE Pro («Password Policy») gelten nur, wenn jemand ein neues Passwort setzt. Bestehende Passwörter bleiben unbegrenzt gültig, auch wenn sie die Regeln nicht erfüllen. Das Modul `password` setzt dafür eine Frist. Es gilt nur für Team-Konten:

- Nach einer erfolgreichen Anmeldung auf der Login-Seite prüft das Modul das eingegebene Passwort gegen die Regeln von ASE Pro. Nur in diesem Moment liegt es im Klartext vor. Gespeichert wird einzig ein Vermerk am Konto, nie das Passwort. Der Vermerk steht in der Datenbank (`bw_protect_password_weak`) und ist nach aussen nicht sichtbar.
- Bis zum Stichtag zeigt das Backend einen Hinweis mit dem Datum und einem Link aufs Profil.
- Nach dem Stichtag führt jede Seite im Backend aufs eigene Profil, bis ein neues Passwort gesetzt ist. Die Anmeldung selbst bleibt unverändert, niemand wird ausgesperrt. Die Website und laufendes Speichern bleiben erreichbar.
- Sobald ein neues Passwort gesetzt ist, das die Regeln erfüllt, verschwindet der Vermerk. Im Profil prüft das ASE Pro beim Speichern. In den Formularen von WooCommerce («Mein Konto» > Kontodetails, «Passwort vergessen») greift die Prüfung von ASE Pro nicht, dort prüft das Modul selbst, nur für Team-Konten.
- Setzt jemand ein Passwort auf einem Weg ohne Prüfung (WP-CLI, eigener Code), bewertet das Modul es gleich oder bei der nächsten Anmeldung auf der Login-Seite.

Die Frist gilt pro Website. Sie beginnt mit dem ersten Aufruf der Login-Seite oder des Backends, nachdem das Modul läuft und die Passwortregeln in ASE Pro aktiv sind, und dauert 90 Tage. Ein Konto, das sich erst nach dem Stichtag zum ersten Mal anmeldet, wird direkt aufs Profil geführt.

Das Modul bewertet nichts selbst: Ob ein Passwort genügt, entscheidet ASE Pro. Sind die Passwortregeln dort aus, bleibt das Modul wirkungslos. Kundenkonten sind nie betroffen. Anmeldungen ausserhalb der Login-Seite werden nicht bewertet.

## Meldung bei neuen Team-Konten

Wer in eine Website eindringt, legt häufig zuerst ein eigenes Administrator-Konto an. Das Modul `notify` meldet deshalb per Mail, wenn

- ein neues [Team-Konto](#team-konten-und-kundenkonten) entsteht, oder
- ein bestehendes Konto Team-Rechte erhält (Rollenwechsel, zusätzliche Rolle, einzelnes Recht).

Die Meldung geht an die Administrator-E-Mail-Adresse der Website (Einstellungen, Allgemein) oder an die Adressen aus `bw_protect_notify_email` (höchstens fünf, getrennt mit Komma, Semikolon oder Leerzeichen). Sie nennt Benutzername, E-Mail-Adresse, Rolle und einzeln vergebene Rechte des Kontos, wer angemeldet war, den Weg (Backend, REST-Schnittstelle, WP-CLI, Cron, XML-RPC, AJAX, Login-Seite, Website), die IP-Adresse und den Zeitpunkt. Die aufgerufene Adresse steht nicht darin, weil sie den Login-Pfad enthalten kann. Kundenkonten lösen nichts aus.

Erfasst ist jeder Weg über WordPress, auch das direkte Schreiben der Rechte eines Kontos. Pro Anfrage geht eine Mail hinaus, auch wenn mehrere Konten entstehen: Die ersten 20 sind aufgeführt, weitere gezählt. Bei einem Import mit sehr vielen Konten meldet das Modul zwischendurch, jeweils nach 500 Konten.

Geht die Meldung an die Administrator-Adresse, ersetzt sie für Team-Konten den Hinweis «Neue Benutzerregistrierung», den WordPress an dieselbe Adresse schickt. Kommt die eigene Meldung für ein Konto nicht zustande, holt das Modul den Hinweis von WordPress nach. Mit eigenem Empfänger in `bw_protect_notify_email` bleibt der Hinweis von WordPress an die Administrator-Adresse bestehen. Die Mail ans neue Konto bleibt in jedem Fall, wie sie ist.

Grenzen: Die Meldung ist ein Warnsignal, kein Schutz. Nichts löst sie aus, wenn jemand Konten direkt in die Datenbank schreibt, die Rechte einer ganzen Rolle ändert, in einem Netzwerk Super-Admin-Rechte vergibt oder Rechte auf einer anderen Website des Netzwerks setzt, oder das Plugin vorher abschaltet. Sie braucht den Mailversand der Website. Steht in der Administrator-Adresse die Adresse des Kunden, bekommt der Kunde die Meldung. Eine Mengenbegrenzung über mehrere Anfragen gibt es nicht: Auf einer Website mit offener Registrierung, die neuen Konten eine Team-Rolle gibt, löst jede Registrierung eine Meldung aus.

## Sprache

Login-Seite und Mails erscheinen in der Sprache der Website. Die eigenen Texte gibt es in Deutsch, Französisch, Italienisch und Englisch, für alle anderen Sprachen gilt Englisch. Dasselbe gilt für die Meldungen von ASE Pro auf der Login-Seite (falsche Anmeldung, falscher Code, Sperre, Passwortregeln), die ASE Pro nur auf Englisch liefert.

Deutsch ist durchgehend in der du-Form: Auf der Login-Seite ersetzt das Plugin dafür auch die Meldungen von WordPress, die je nach Sprachpaket in der Sie-Form stehen. Französisch bleibt beim «vous», Italienisch beim «tu».

Die Sprachwahl erscheint nur, wenn die Website mindestens zwei Sprachen hat. Massgebend sind die Sprache der Website, die installierten WordPress-Sprachpakete und Englisch, wenn die Website englisch ist oder WPML, Polylang oder TranslatePress Englisch führen. Varianten derselben Sprache (z. B. Deutsch und Deutsch Schweiz) zählen als eine Sprache. Sobald die Sprachwahl erscheint, ist Englisch immer dabei.

Websites mit WPML: Übersetzt WPML die Login-Seite (Einstellung «Login and registration pages»), bringt es dort eine eigene Sprachwahl mit und leitet beim Sprachwechsel auf eine Login-Adresse mit Sprachordner um (`/en/wp-login.php`). Den Ordner gibt es nicht auf jedem Server, und ein eigener Login-Pfad geht dabei verloren. Hat die Website für das Plugin mindestens zwei Sprachen, fällt die Sprachwahl von WPML weg, auch im Anmeldefenster bei abgelaufener Sitzung. Für Sprachen, die in WPML aktiv sind, tragen die Links der Sprachwahl und die Links in den Mails zusätzlich den Sprachzusatz von WPML (`lang`), die Mail-Links zeigen immer auf `wp-login.php` ohne Sprachordner. Login-Adressen, die nur `wp_lang` tragen (nach dem Abmelden, im Anmeldefenster, in älteren Mails), ergänzt das Plugin beim Aufruf einmal um `lang`. An den Einstellungen von WPML ändert das Plugin nichts. Grenzen: Mit `bw_protect_lang_switcher` auf `off` oder ohne das Modul `login` bleibt die Sprachwahl von WPML stehen, ihr Wechsel führt mit eigenem Login-Pfad weiterhin auf die Fehlerseite. Sprachen, die in WPML aktiv sind, aber kein installiertes WordPress-Sprachpaket haben, zeigt die Sprachwahl des Plugins nicht. Ohne das Modul `mail` bleiben die Mail-Links, wie WPML sie baut. Adressen mit mehr als 2000 Zeichen Abfrage ergänzt das Plugin nicht.

## Zentraler Versand der Login-Mails

Microsoft 365 hält Login-Mails von Kundenwebsites häufig zurück, auch wenn die Website über ein eigenes SMTP-Postfach versendet. Das Modul `relay` schickt deshalb die fünf Mails des Moduls `mail` (Anmeldecode, Passwort zurücksetzen, neues Konto, Passwort geändert, E-Mail-Adresse geändert) über einen zentralen SMTP-Dienst mit eigener, sauber authentifizierter Absenderdomain. Alle anderen Mails der Website (Formulare, Shop, Benachrichtigungen, die Meldung des Moduls `notify`) laufen unverändert über den Versand der Website bzw. ihr SMTP-Plugin.

Einrichtung pro Website, ein einziger Wert in `wp-config.php`:

```
wp config set BW_PROTECT_RELAY <wert> --type=constant
```

Der Wert ist der Zugang zum SMTP-Dienst als `login:schlüssel`, base64url-kodiert (nur `A-Z a-z 0-9 - _`, ohne `=`). So erfüllt er die Zeichenregeln von WP-CLI bei Kinsta. Der Wert steht nur in `wp-config.php` der Websites, nie in diesem Repository, in der Datenbank oder in einer Ausgabe des Plugins. Entfernen: `wp config delete BW_PROTECT_RELAY`.

Ohne die Konstante gehen alle Mails wie bisher über die Website. Server und Absender sind im Plugin hinterlegt (Port 587 mit STARTTLS) und lassen sich bei Bedarf mit den Konstanten `BW_PROTECT_RELAY_HOST` und `BW_PROTECT_RELAY_FROM` überschreiben. Ist einer dieser Werte ungültig, versendet das Modul nichts (`mail-status` nennt den Grund), statt auf den hinterlegten Server auszuweichen. Absendername ist der Name der Website, eine Antwortadresse gibt es nicht.

So funktioniert es:

- Das Modul `mail` kennzeichnet seine fünf Mails mit einer internen Kopfzeile, deren Wert pro Anfrage zufällig ist. Eine von aussen eingeschleuste Kopfzeile gleichen Namens zählt deshalb nicht. Nach allen anderen `wp_mail`-Filtern entfernt das Modul die Kopfzeile wieder und merkt sich genau diese Mail (Empfänger, Betreff, Inhalt). Die Kopfzeile kommt nicht im Postfach an, ausser ein Plugin ersetzt `wp_mail()`, ohne den Filter `wp_mail` auszulösen.
- Im Filter `pre_wp_mail` verschickt das Modul `relay` nur diese gemerkte Mail, mit einer eigenen PHPMailer-Instanz von WordPress. Das klappt gleich mit und ohne SMTP-Plugin: FluentSMTP, WP Mail SMTP und Easy WP SMTP lösen denselben Filter aus. Ist die Mail verschickt, sendet sie weder WordPress noch das SMTP-Plugin ein zweites Mal.
- Die Mail geht als HTML mit Textfassung hinaus, die Message-ID trägt die Absenderdomain.
- Über den zentralen Versand geht eine Mail nur mit genau einem Empfänger, ohne Cc/Bcc und ohne Anhang. Fügt ein anderes Plugin Kopien hinzu (z. B. «BCC an Admin»), bleibt die Mail auf dem normalen Weg, damit die Kopie ankommt.

Fallback: Scheitert der Versand (Server nicht erreichbar, Anmeldung abgelehnt, keine Antwort innerhalb von 5 Sekunden pro Schritt des SMTP-Dialogs), geht die Mail auf dem normalen Weg der Website hinaus, wie ohne das Modul. Im PHP-Error-Log steht dann eine Zeile mit dem Grund («Verbindung oder Anmeldung» bzw. «Versand», bei Bedarf mit «Zeitüberschreitung») und dem gekürzten Empfänger (`j***@example.ch`), ohne Zugang, Server und Inhalt. Nach einem Fehler bei Verbindung oder Anmeldung und nach jedem Fehler, der 5 Sekunden oder länger gedauert hat, pausiert das Modul 5 Minuten und nutzt in dieser Zeit direkt den normalen Weg, damit die Login-Seite nicht bei jeder Mail wartet. Im ungünstigsten Fall (Server antwortet nach der Verbindung nicht mehr) wartet eine einzelne Mail einige Schritte zu je 5 Sekunden, bevor der Fallback greift.

Grenzen:

- Diese Mails stehen nicht mehr im Log des SMTP-Plugins der Website (z. B. FluentSMTP), sondern im Log des zentralen Dienstes.
- Ohne das Modul `mail` gibt es nichts zu kennzeichnen: Dann tut auch `relay` nichts.
- Ein Plugin, das `wp_mail()` ersetzt, ohne die Filter `wp_mail` und `pre_wp_mail` auszulösen, umgeht das Modul. Die Mails gehen dann wie bisher über die Website.
- Ein Schlüssel für alle Websites: Wer `wp-config.php` einer Website lesen kann, kann über den Dienst versenden. Bei Verdacht den Schlüssel zentral erneuern und auf allen Websites neu setzen.
- Der zentrale Versand greift vor Sperren des Mailversands: Simulation von FluentSMTP, «Do not send» von WP Mail SMTP, Plugins, die auf Staging-Websites Mails unterdrücken. Kinsta kopiert `wp-config.php` beim Anlegen einer Staging-Umgebung mit, dort gehen die fünf Mails also echt hinaus. Auf Staging bei Bedarf `wp config delete BW_PROTECT_RELAY`.
- Nimmt der Dienst die Mail an, gilt sie als verschickt, auch wenn er sie danach nicht zustellt (z. B. weil er den Empfänger nach einem Bounce gesperrt hat). Dann gibt es keinen Fallback. Gesperrte Empfänger und Zustellung stehen im Log des Dienstes. Link- und Öffnungs-Tracking des Dienstes für diese Mails ausschalten: Sonst zeigt der Link zum Zurücksetzen auf eine fremde Adresse.

Testmail ohne Fallback, nur nach Absprache:

```
wp bw-protect relay-test 1
```

Schickt eine kurze Testnachricht in der Sprache des Kontos an das Konto mit der ID 1. Klappt der Versand nicht, geht keine Mail hinaus, und der Befehl nennt den Grund. Der Test beachtet keine Pause und löst keine aus. Die ID statt der Adresse, weil WP-CLI bei Kinsta das Zeichen `@` nicht annimmt.

## Uploads

Das Limit gilt für alle Rollen und nur für die Mediathek: Upload-Fenster, «Datei hinzufügen», Block-Editor sowie Uploads über die REST-Schnittstelle (`/wp/v2/media`) und XML-RPC, also auch aus Apps und Fremdsystemen. Plugin- und Theme-Uploads, Importe und Formulare anderer Plugins bleiben unberührt. ASE Pro verkleinert Bilder erst nach dem Upload, das Limit greift vorher.

Im Upload-Feld der Mediathek steht anstelle der technischen Obergrenze des Servers («Maximale Dateigrösse für Uploads») der Hinweis mit den beiden Limits.

## Mailversand prüfen

```
wp bw-protect mail-status
```

Zeigt in je einer Zeile:

- `smtp`: welches Plugin den Mailversand übernimmt, mit dem Versandweg in Klammern. Erkannt werden FluentSMTP (aktiv und mindestens eine Verbindung gespeichert, massgebend ist die Standardverbindung), WP Mail SMTP und Easy WP SMTP (aktiv und ein anderer Mailer als «Default (none)», bei SMTP mit Server, Easy WP SMTP zusätzlich mit Absenderadresse und -name) und das Modul «Email Delivery» von ASE. Mehrere Treffer stehen alle da. Ohne Treffer: `keins (PHP mail)`. Andere Mail-Plugins (z. B. Post SMTP) und Easy WP SMTP vor Version 2 erkennt der Befehl nicht, sie erscheinen ebenfalls als `keins (PHP mail)`. Hat FluentSMTP die Simulation eingeschaltet, steht das dabei: Dann geht keine Mail hinaus.
- `from`: Absendername und -adresse, so wie die Filter `wp_mail_from` und `wp_mail_from_name` sie liefern, ohne dass eine Mail entsteht. FluentSMTP und ASE setzen den Absender erst beim Versand, bei ihnen zeigt diese Zeile ihn nicht. Massgebend ist dann `force_from`.
- `force_from`: pro Plugin aus `smtp`, ob es Absenderadresse und -name erzwingt («Force From»).
- `twofa`: ob ASE Pro aktiv und dessen 2FA an ist, für welche Rollen der Code per E-Mail Pflicht ist, für welche Rollen ASE Pro ihn automatisch einschaltet («Enable the email method by default»), und ob das Modul `twofa` läuft.
- `relay`: `aktiv`, oder `aus` mit Grund (`kein Schlüssel`, `Schlüssel ungültig`, `BW_PROTECT_RELAY_HOST oder BW_PROTECT_RELAY_FROM ungültig`, `Modul aus`, `Modul mail aus`). Nach einem Fehler steht dabei, bis wann der zentrale Versand pausiert. Server, Login und Schlüssel erscheinen nie.
- `protect`: Version und abgeschaltete Module.

Mit `--format=json` kommt dasselbe als JSON, z. B. für die Auswertung über n8n.

Der Befehl liest nur. Er verschickt nichts, ruft `wp_mail` nicht auf und schreibt nichts in die Datenbank. Server, Benutzernamen und Passwörter der SMTP-Verbindungen, API-Schlüssel und den Login-Pfad gibt er nie aus, auch nicht mit `--debug`. Er läuft auch, wenn Module über `bw_protect_disabled_modules` abgeschaltet sind, und erfüllt die Zeichenregeln von WP-CLI bei Kinsta.

## Schalter pro Site

| Befehl | Wirkung |
|---|---|
| `wp option update bw_protect_logo name` | Site-Name als Text statt Logo (`auto` = Logo, `none` = nichts) |
| `wp option update bw_protect_logo_id 123` | Bestimmtes Bild aus der Mediathek als Logo |
| `wp option update bw_protect_logo_light yes` | Helles Logo dunkel einfärben erzwingen (`no` = nie) |
| `wp option update bw_protect_lang_switcher off` | Sprachwahl aus (`auto` = nur bei mehreren Sprachen, `on` = immer, auch auf einsprachigen Websites) |
| `wp option update bw_protect_upload_max_image 5` | Limit für Bilder in MB (Standard 2, `0` = kein Limit) |
| `wp option update bw_protect_upload_max_file 50` | Limit für alle anderen Dateien in MB (Standard 10, `0` = kein Limit) |
| `wp option update bw_protect_password_days 30` | Frist des Moduls `password` in Tagen (Standard 90, `0` = sofort) |
| `wp option delete bw_protect_password_start` | Frist des Moduls `password` neu starten |
| `wp option update bw_protect_notify_email name@example.ch` | Empfänger der Meldung des Moduls `notify` statt der Administrator-Adresse, mehrere mit Komma getrennt. Der Hinweis von WordPress an die Administrator-Adresse bleibt dann bestehen. Wegen des Zeichens `@` nicht über WP-CLI bei Kinsta |
| `wp user meta delete 12 bw_protect_password_weak` | Vermerk «Passwort erfüllt die Regeln nicht» eines Kontos löschen (hier Konto 12). Die nächste Anmeldung bewertet neu |
| `wp option update bw_protect_disabled_modules twofa` | Ein Modul auf dieser Site abschalten (`login`, `path`, `mail`, `relay`, `uploads`, `rest`, `twofa`, `access`, `password`, `notify`). Ersetzt eine vorhandene Liste. Alle wieder einschalten: `wp option delete bw_protect_disabled_modules` |
| `wp option update bw_protect_disabled_modules 'access password'` | Mehrere Module abschalten, als einfache Liste mit Leerzeichen. Funktioniert auch über WP-CLI bei Kinsta |
| `wp option update bw_protect_disabled_modules '["uploads","twofa"]' --format=json` | Dasselbe als JSON-Liste. Wegen der Zeichen `[ " ,` nicht über WP-CLI bei Kinsta |
| `wp config set BW_PROTECT_RELAY <wert> --type=constant` | Zentralen Versand der Login-Mails einschalten (Modul `relay`). Wert siehe «Zentraler Versand der Login-Mails». Ausschalten: `wp config delete BW_PROTECT_RELAY` |
| `wp plugin deactivate beyondweb-protect` | Alles aus, Login sieht wieder aus wie WordPress-Standard |

Die Funktionen des Plugins lassen sich aus anderem Code nicht einzeln per `remove_filter` oder `remove_action` aushängen. Abschalten geht nur modulweise über `bw_protect_disabled_modules`.

## Neue Version veröffentlichen

1. Version an zwei Stellen in `beyondweb-protect/beyondweb-protect.php` erhöhen, `CHANGELOG.md` ergänzen.
2. Auf GitHub: Actions, links «Release» wählen, «Run workflow», Version eingeben (z. B. `1.0.12`).
3. Die Action prüft Version und PHP-Syntax, baut die ZIP und legt das Release `v<version>` mit SHA-256-Prüfsumme an.
4. Zuerst auf einer Site installieren und die Anmeldung testen, danach gestaffelt ausrollen.
