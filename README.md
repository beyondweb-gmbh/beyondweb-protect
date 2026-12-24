# Beyondweb Protect

WordPress-Plugin für Websites, die Beyondweb technisch betreut. Elf Module:

| Modul | Was es macht |
|---|---|
| `login` | Einheitliche Login-Seite samt «Neues Passwort» und Anmeldefenster bei abgelaufener Sitzung, Kundenlogo automatisch, eigene Texte und die Meldungen von ASE Pro in Deutsch, Französisch, Italienisch und Englisch, Sprachwahl auf mehrsprachigen Websites |
| `path` | Schützt den eigenen Login-Pfad von ASE Pro («Change Login URL») vor dem Auslesen |
| `mail` | Schlichte Mails ohne Farben und Bilder für Anmeldecode (2FA von ASE Pro), Passwort zurücksetzen, neues Konto, Passwort geändert und E-Mail-Adresse geändert |
| `relay` | Ersatzweg für diese fünf Mails über die Vermittlungsstelle von Beyondweb: ohne eigenes SMTP immer, mit eigenem SMTP nur bei dessen Fehler. Die Website meldet sich dafür selbst an, ohne Schlüssel pro Website |
| `uploads` | Grössenlimit für Uploads in die Mediathek: Bilder 2 MB, alle anderen Dateien 10 MB, mit verständlicher Fehlermeldung |
| `rest` | Benutzerliste der REST-Schnittstelle nur für angemeldete Team-Konten. Jedes angemeldete Konto erreicht weiterhin sein eigenes |
| `twofa` | Schaltet den Anmeldecode per E-Mail (2FA von ASE Pro) schon bei der ersten Anmeldung ein, statt erst beim Öffnen des Profils |
| `access` | Team-Konten melden sich nur über die Login-Seite an. Über Anmeldeformulare der Website (WooCommerce «Mein Konto», Login-Fenster des Themes, Login-Widgets) kommen sie nicht hinein. Kundenkonten sind nicht betroffen |
| `password` | Frist für Team-Konten, deren Passwort die Passwortregeln von ASE Pro nicht erfüllt: Hinweis im Backend, nach 90 Tagen ist ein neues Passwort Pflicht |
| `notify` | Meldung per Mail an die Administrator-Adresse der Website, wenn ein Team-Konto entsteht oder ein bestehendes Konto Team-Rechte erhält |
| `update` | Bietet neue Versionen aus den Releases auf GitHub als Update an (Backend, MyKinsta, `wp plugin update`) und prüft vor der Installation die Prüfsumme |

Das Plugin hat keine Einstellungsseite und keine eigenen REST-Endpunkte. Einen einzigen AJAX-Endpunkt hat das Modul `relay` für den Rückruf bei der Anmeldung, siehe «Ersatzweg für Login-Mails». Es ersetzt Betreff und Inhalt der Mails, die ASE Pro und WordPress ohnehin versenden. Eine einzige Mail verschickt es selbst: die Meldung des Moduls `notify` an die Administrator-Adresse der Website. Verbindungen nach aussen baut es nur mit zwei Modulen auf: `update` liest bei der Update-Prüfung von WordPress die Datei `update.json` des neuesten Release auf GitHub, und `relay` meldet die Website bei der Vermittlungsstelle an und schickt Login-Mails per HTTPS dorthin. Die Sicherheitseinstellungen selbst bleiben in ASE Pro.

## Installation und Update (WP-CLI, z. B. über Kinsta)

```
wp plugin install https://github.com/beyondweb-gmbh/beyondweb-protect/releases/download/v1.1.0/beyondweb-protect-1.1.0.zip --activate --force
```

Derselbe Befehl aktualisiert eine bestehende Installation. Zurück auf eine ältere Version: denselben Befehl mit der älteren Versionsnummer.

Ab Version 1.2.0 findet WordPress neue Versionen selbst (Modul `update`). Sie erscheinen wie jedes andere Plugin-Update im Backend, in MyKinsta und bei `wp plugin update beyondweb-protect`, und lassen sich dort für mehrere Websites auf einmal einspielen. Websites mit einer älteren Version brauchen den Befehl oben einmal.

So funktioniert es:

- Bei der Update-Prüfung von WordPress (zweimal am Tag oder bei «Erneut prüfen») liest das Modul `update.json` aus dem neuesten Release: Version, SHA-256 der ZIP und ob die Version automatisch installiert wird. Das Ergebnis bleibt eine Stunde gespeichert, nach einem Fehler 15 Minuten.
- Die Adresse der ZIP setzt das Modul selbst aus der Version zusammen, immer im Release dieses Repositorys. `update.json` kann keine andere Adresse vorgeben.
- Vor dem Einspielen der neuesten Version lädt das Modul die ZIP selbst und vergleicht die Prüfsumme. Weicht sie ab, bricht WordPress das Update ab, und die bisherige Version bleibt. Ältere Versionen per Adresse (Rückweg) laufen ohne diese Prüfung.
- Wurde das Release mit «automatisch» angelegt, installiert WordPress es mit seinen automatischen Updates innert etwa 12 Stunden selbst. WordPress nimmt ein automatisches Update zurück, wenn die Website danach nicht mehr lädt. Ohne «automatisch» erscheint die Version nur als verfügbares Update.
- Ist GitHub nicht erreichbar, erscheint kein Update und im PHP-Error-Log steht ein Eintrag mit dem Grund. Die Website läuft unverändert weiter.
- Abschalten pro Website: `wp option update bw_protect_disabled_modules update`. Dann erscheinen keine Updates mehr, der Befehl oben funktioniert weiterhin.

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

## Ersatzweg für Login-Mails

Microsoft 365 hält Login-Mails von Kundenwebsites häufig zurück, vor allem wenn die Website ohne eigenes SMTP über den Server versendet. Das Modul `relay` gibt den fünf Mails des Moduls `mail` (Anmeldecode, Passwort zurücksetzen, neues Konto, Passwort geändert, E-Mail-Adresse geändert) einen Ersatzweg über eine Vermittlungsstelle von Beyondweb (n8n), die über Brevo mit der Absenderadresse `wp@notify.beyondweb.ch` versendet. Nur diese fünf Mails: Formulare, Shop, Hinweise an den Admin und die Meldung des Moduls `notify` laufen nie über diesen Weg.

Wann der Ersatzweg greift:

| Website | Login-Mails gehen |
|---|---|
| ohne eigenes SMTP (Versand über den Server) | über die Vermittlungsstelle. Scheitert das, wie bisher über den Server |
| mit eigenem SMTP (FluentSMTP, WP Mail SMTP, Easy WP SMTP, «Email Delivery» von ASE, gleiche Erkennung wie `mail-status`) | über das eigene SMTP. Nur wenn dieses einen Fehler meldet, danach über die Vermittlungsstelle |
| mit eigenem SMTP und `BW_PROTECT_RELAY_ALWAYS` | zuerst über die Vermittlungsstelle, bei Fehler über das eigene SMTP. Für Fälle, in denen Microsoft 365 auch die Mails des Kunden-SMTP zurückhält |

Die Website kennt keinen Zugang zu Brevo. Sie schickt nur Mailart, Empfänger und die variablen Werte (Code, Link zum Passwort, Adressen) per HTTPS an die Vermittlungsstelle. Dort entsteht die Mail aus festen Vorlagen in vier Sprachen. Die Vermittlungsstelle nimmt nur diese Mailarten an, Links nur auf die eigene Domain, und zählt Limits pro Empfänger, pro Website und insgesamt. Der Brevo-Schlüssel liegt nur in n8n.

Einrichtung: keine. Die Website meldet sich selbst bei der Vermittlungsstelle an:

1. Ohne gespeichertes Token plant das Modul eine Anmeldung per WP-Cron ein, nur in der Produktivumgebung (`wp_get_environment_type()` ist `production`). Staging- und Entwicklungsumgebungen melden sich nie an.
2. Die Website schickt ihre Domain (ohne `www.`, so wie `home_url` sie liefert), die Adresse ihrer `admin-ajax.php` und einen Zufallswert an die Vermittlungsstelle. Den Zufallswert merkt sie sich für höchstens 5 Minuten, nur als Hash.
3. Die Vermittlungsstelle prüft die Domain gegen das Site-Register von Beyondweb (nur Live-Websites, die das Monitoring in den letzten 30 Tagen gesehen hat, dazu eine Ausnahmeliste in n8n) und ihre Sperrliste. Passt alles, ruft sie `admin-ajax.php` genau dieser Domain auf (nur `https://`) und übergibt das Token zusammen mit dem Zufallswert.
4. Die Website speichert das Token nur, wenn der Zufallswert zur laufenden Anmeldung passt (Option `bw_protect_relay_token`). Ein Aufruf ohne laufende Anmeldung oder mit falschem Wert wird mit 403 abgelehnt.

Das Token gilt nur für die Domain der Website. n8n berechnet es aus der Domain und einem Master-Geheimnis (HMAC-SHA256, base64url, 43 Zeichen `A-Z a-z 0-9 - _`), das nur in n8n liegt. Weil das Token nur an die Domain selbst geht, bekommt es niemand, der die Anmeldung im Namen einer fremden Domain auslöst. Ein Token aus einer Website taugt nicht für andere Domains, und einzelne Domains lassen sich in n8n sperren. Das Token steht nie in diesem Repository, im Log oder in einer Ausgabe des Plugins. In der Datenbank steht es, wie andere Zugänge von Plugins auch: Wer die Datenbank lesen kann, kann damit Login-Mails dieser Domain auslösen, mehr nicht.

Scheitert die Anmeldung (Vermittlungsstelle nicht erreichbar, Domain nicht im Register, Rückruf blockiert), versucht es die Website nach 1, 2, 4, 8, 16 und danach alle 24 Stunden wieder, mit einer Zeile im PHP-Error-Log. Lehnt die Vermittlungsstelle ein gespeichertes Token ab (z. B. nach einem neuen Master-Geheimnis), löscht die Website es und meldet sich neu an. Sofort anmelden statt auf WP-Cron zu warten:

```
wp bw-protect relay-enroll
```

Mit `--neu` meldet sich die Website auch an, wenn schon ein Token gespeichert ist. Der Befehl verschickt keine Mail.

Die Konstante `BW_PROTECT_RELAY` aus Version 1.1.0 wird nicht mehr verwendet. `mail-status` weist darauf hin, solange sie in `wp-config.php` steht. Entfernen: `wp config delete BW_PROTECT_RELAY`.

Optional:

```
wp config set BW_PROTECT_RELAY_ALWAYS true --raw --type=constant
```

Login-Mails auch mit eigenem SMTP zuerst über die Vermittlungsstelle. `BW_PROTECT_RELAY_URL` ändert die Adresse der Vermittlungsstelle (nur `https://`, ungültig heisst kein Versand). Die Adresse der Anmeldung leitet sich daraus ab (`…/protect-enroll` statt `…/protect-login-mail`). Die Adressen im Plugin sind kein Geheimnis: Ohne gültiges Token verschickt die Vermittlungsstelle nichts, und das Token geht nur an die Domain selbst.

So funktioniert es:

- Das Modul `mail` kennzeichnet seine fünf Mails mit einer internen Kopfzeile, deren Wert pro Anfrage zufällig ist, und merkt sich Mailart und Werte. Eine von aussen eingeschleuste Kopfzeile gleichen Namens zählt nicht. Nach allen anderen `wp_mail`-Filtern entfernt das Modul die Kopfzeile wieder. Sie kommt nicht im Postfach an, ausser ein Plugin ersetzt `wp_mail()`, ohne den Filter `wp_mail` auszulösen.
- Ohne eigenes SMTP schickt `relay` im Filter `pre_wp_mail` genau diese Mail an die Vermittlungsstelle. Antwortet sie mit «verschickt», sendet WordPress die Mail nicht mehr selbst.
- Mit eigenem SMTP bleibt die Mail auf dem normalen Weg. Meldet das SMTP einen Fehler (`wp_mail_failed`, so wie WordPress und FluentSMTP es tun), geht die Mail danach über die Vermittlungsstelle.
- Über den Ersatzweg geht eine Mail nur mit genau einem Empfänger, ohne Cc/Bcc und ohne Anhang. Fügt ein anderes Plugin Kopien hinzu (z. B. «BCC an Admin»), bleibt die Mail auf dem normalen Weg.

Fallback: Antwortet die Vermittlungsstelle nicht innerhalb von 5 Sekunden oder mit einem Fehler, geht die Mail ohne eigenes SMTP auf dem normalen Weg der Website hinaus, wie ohne das Modul. Im PHP-Error-Log steht dann eine Zeile mit dem Grund (z. B. `Zeitüberschreitung`, `Antwort 401`) und dem gekürzten Empfänger (`j***@example.ch`), ohne Token und Inhalt. Nach einem Ausfall, einem abgelehnten Token oder einer gesperrten Domain pausiert das Modul 5 Minuten und nutzt in dieser Zeit direkt den normalen Weg. Lehnt die Vermittlungsstelle nur eine einzelne Mail ab (Limit erreicht, Wert ungültig), gibt es keine Pause.

Grenzen:

- Scheitert das eigene SMTP und geht die Mail danach über die Vermittlungsstelle, hat `wp_mail()` der Website bereits «nicht verschickt» gemeldet. Die Seite «Passwort vergessen» zeigt dann eine Fehlermeldung, obwohl die Mail ankommt.
- Über die Vermittlungsstelle verschickte Mails stehen nicht im Log des SMTP-Plugins der Website, sondern in Brevo.
- Ohne das Modul `mail` gibt es nichts zu kennzeichnen: Dann tut auch `relay` nichts.
- Ein Plugin, das `wp_mail()` ersetzt, ohne die Filter `wp_mail` und `pre_wp_mail` auszulösen, umgeht das Modul.
- Staging-Umgebungen: Kinsta kopiert die Datenbank mit dem Token mit, die Domain ist aber eine andere. Das Token passt dort nicht, die Vermittlungsstelle lehnt ab, die Staging-Website löscht es, und die Mails gehen wie ohne Modul über die Staging-Website. Eine Staging-Website mit Umgebung `production` versucht sich anzumelden und wird abgelehnt, weil ihre Domain nicht als Live-Website im Register steht. Ist auf der Website die Simulation von FluentSMTP an, gilt FluentSMTP als eigenes SMTP, und der Ersatzweg greift nur bei einem Fehler.
- Multisite: Massgebend ist die Domain der jeweiligen Website. Jede Website des Netzwerks meldet sich mit ihrer Domain an, die dafür im Register stehen muss.
- Die Anmeldung braucht WP-Cron (oder den Befehl `relay-enroll`) und einen von aussen erreichbaren `admin-ajax.php`. Blockiert eine Firewall oder ein Plugin `admin-ajax.php` für nicht angemeldete Besucher, scheitert die Anmeldung, und die Login-Mails gehen wie ohne Modul über die Website.
- Nimmt Brevo die Mail an, gilt sie als verschickt, auch wenn Brevo sie danach nicht zustellt (z. B. gesperrter Empfänger nach einem Bounce). Dann gibt es keinen Fallback. Link- und Öffnungs-Tracking von Brevo für diese Mails ausschalten, sonst zeigt der Link zum Zurücksetzen auf eine fremde Adresse.

Testmail über die Vermittlungsstelle, auch bei eigenem SMTP, ohne Fallback, nur nach Absprache:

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
- `relay`: `aktiv` mit dem Weg der Login-Mails (ohne eigenes SMTP über die Vermittlungsstelle, als Ersatz hinter dem erkannten SMTP-Plugin oder mit `BW_PROTECT_RELAY_ALWAYS` immer), oder `aus` mit Grund (`noch nicht angemeldet` mit dem nächsten Anmeldeversuch, `keine Produktivumgebung, keine Anmeldung`, `Token ungültig`, `BW_PROTECT_RELAY_URL ungültig`, `Modul aus`, `Modul mail aus`). Steht noch die alte Konstante `BW_PROTECT_RELAY` in `wp-config.php`, folgt ein Hinweis zum Entfernen. Nach einem Fehler steht dabei, bis wann der Ersatzweg pausiert. Das Token erscheint nie. In JSON unter `relay` mit `mode` (`direkt`, `ersatz`, `immer`) und `smtp`.
- `protect`: Version und abgeschaltete Module.

Mit `--format=json` kommt dasselbe als JSON, z. B. für die Auswertung über n8n.

Der Befehl liest nur. Er verschickt nichts, ruft `wp_mail` nicht auf und schreibt selbst nichts in die Datenbank. Wie bei jedem Aufruf von WordPress plant `relay` dabei ohne Token die Anmeldung per WP-Cron ein. Server, Benutzernamen und Passwörter der SMTP-Verbindungen, API-Schlüssel und den Login-Pfad gibt er nie aus, auch nicht mit `--debug`. Er läuft auch, wenn Module über `bw_protect_disabled_modules` abgeschaltet sind, und erfüllt die Zeichenregeln von WP-CLI bei Kinsta.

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
| `wp option update bw_protect_disabled_modules twofa` | Ein Modul auf dieser Site abschalten (`login`, `path`, `mail`, `relay`, `uploads`, `rest`, `twofa`, `access`, `password`, `notify`, `update`). Ersetzt eine vorhandene Liste. Alle wieder einschalten: `wp option delete bw_protect_disabled_modules` |
| `wp option update bw_protect_disabled_modules 'access password'` | Mehrere Module abschalten, als einfache Liste mit Leerzeichen. Funktioniert auch über WP-CLI bei Kinsta |
| `wp option update bw_protect_disabled_modules '["uploads","twofa"]' --format=json` | Dasselbe als JSON-Liste. Wegen der Zeichen `[ " ,` nicht über WP-CLI bei Kinsta |
| `wp bw-protect relay-enroll` | Website sofort bei der Vermittlungsstelle anmelden (Modul `relay`), sonst geschieht das per WP-Cron. `--neu` ersetzt ein gespeichertes Token. Ausschalten: `wp option update bw_protect_disabled_modules relay` |
| `wp config set BW_PROTECT_RELAY_ALWAYS true --raw --type=constant` | Login-Mails auch mit eigenem SMTP zuerst über die Vermittlungsstelle. Zurück: `wp config delete BW_PROTECT_RELAY_ALWAYS` |
| `wp plugin deactivate beyondweb-protect` | Alles aus, Login sieht wieder aus wie WordPress-Standard |

Die Funktionen des Plugins lassen sich aus anderem Code nicht einzeln per `remove_filter` oder `remove_action` aushängen. Abschalten geht nur modulweise über `bw_protect_disabled_modules`.

## Neue Version veröffentlichen

1. Version an zwei Stellen in `beyondweb-protect/beyondweb-protect.php` erhöhen, `CHANGELOG.md` ergänzen.
2. Auf GitHub: Actions, links «Release» wählen, «Run workflow», Version eingeben (z. B. `1.0.12`). «automatisch» nur anhaken, wenn alle Websites die Version ohne weiteren Klick installieren sollen.
3. Die Action prüft Version und PHP-Syntax, baut die ZIP und legt das Release `v<version>` mit SHA-256-Prüfsumme und `update.json` an. Ab diesem Moment sehen die Websites mit 1.2.0 oder neuer das Update, spätestens nach der nächsten Update-Prüfung von WordPress.
4. Empfehlung: Release zuerst ohne «automatisch» anlegen, auf einer Website einspielen und die Anmeldung testen. Danach in MyKinsta für alle Websites einspielen. Ein Release lässt sich nicht nachträglich auf «automatisch» stellen, dafür braucht es eine neue Version.
