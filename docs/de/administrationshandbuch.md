# Administrationshandbuch

Dieses Handbuch beschreibt Installation und Betrieb von Proofing Gallery.

Die öffentliche Einzelansicht verwendet auf Smartphones Wischgesten und
Miniaturen über die gesamte Breite. In Präsentationsgalerien mit automatischem
Ausblenden verschwinden Werkzeugleiste und Filmstreifen beim Zoomen. Die Galerieeinstellungen
für Bedienelemente und Miniaturen gelten auch dort.

Die Vorgaben für neue Galerien enthalten Dateiname, Aufnahmedatum, letztes Änderungsdatum und Dateigröße samt Richtung. Sie werden beim Erstellen kopiert; vorhandene Galerien ändern sich nur durch eine ausdrückliche Aktion des Eigentümers oder einen Rollout. Die Zustandsansicht zeigt fertige, ausstehende und fehlgeschlagene Aufnahmedaten. Die wiederaufnehmbare Hintergrundaufgabe verarbeitet höchstens `metadataBatchSize` Dateien pro Aufruf und beachtet `metadataMaxBytes`. Ein Neuaufbau des Medienindex stellt fehlgeschlagene Einträge erneut in die Warteschlange. Öffentliche Sortieranfragen extrahieren keine Bilddaten.

## Voraussetzungen und Installation

- Nextcloud 33–35
- PHP 8.2.36–8.6 mit den von Nextcloud benötigten Erweiterungen; GD wird für
  Wasserzeichen-Vorschauen und Kontaktbögen benötigt
- SQLite, MariaDB/MySQL oder PostgreSQL
- Nextcloud-Cron sowie ein Mailtransport für Einladungen oder E-Mail-Hinweise

Ein Server mit 4 vCPU, 8 GB RAM, PHP-FPM und Redis bedient etwa 300 Gäste, die
gleichzeitig eine Galerie ansehen, mit Antwortzeiten unter einer Sekunde, sobald
die Vorschauen der Galerie erzeugt sind. Nach dem Veröffentlichen erzeugen die
Hintergrundjobs die Vorschauen aller Fotos (etwa 8,5 Minuten für 300 Fotos mit
24 Megapixeln auf 4 vCPU). Veröffentliche große Galerien daher einige Minuten,
bevor du den Link verschickst, und nutze System-Cron. Nutze PHP-FPM statt Apache
prefork mit mod_php. Messwerte und Dimensionierungsregeln stehen im Betriebshandbuch
(`docs/OPERATIONS.md`).

Nextcloud 35 benötigt mindestens PHP 8.3. Für Nextcloud 31/32 gibt es keine neuen App-Versionen. Aktualisiere Nextcloud schrittweise auf mindestens 33, bevor du die App aktualisierst.

Prüfe `proofing_gallery.tar.gz` gegen `SHA256SUMS` und die GitHub-Artefakt-
Attestierung. Entpacke das Archiv als `custom_apps/proofing_gallery` und führe aus:

```bash
sudo -u www-data php occ app:enable proofing_gallery
sudo -u www-data php occ background:cron
```

Sichere vor Upgrades Datenbank, Datenverzeichnis, Konfiguration und Appdata.
Nextcloud führt App-Migrationen bei Aktivierung oder Upgrade aus. Überspringe
keine vorgesehenen Nextcloud-Upgrade-Schritte.

### Fehlgeschlagenes Upgrade von 0.9.0 wiederherstellen

Wenn ein Upgrade von 0.9.0 Nextcloud im Wartungsmodus zurückgelassen hat, lasse
den Wartungsmodus aktiv und sichere Datenbank, `config/`, Datenverzeichnis und
Appdata. Installiere das geprüfte signierte 0.9.1-Archiv, indem du nur
`custom_apps/proofing_gallery` ersetzt. Deinstalliere die App nicht und lösche
keine Tabellen, Aufträge, Galerien, Links oder Feedbackdaten. Starte den
Nextcloud-AIO-Container oder die PHP-Worker neu, damit kein alter OPcache-Code
verwendet wird. Führe anschließend im Nextcloud-Hauptverzeichnis aus:

```bash
sudo -u www-data php occ upgrade
sudo -u www-data php occ status --output=json
sudo -u www-data php occ app:list --output=json
```

Die Wiederherstellung ist abgeschlossen, wenn `maintenance` und
`needsDbUpgrade` beide `false` sind und Proofing Gallery die Version 0.9.1
meldet. Schlägt der erneute Versuch fehl, lasse den Wartungsmodus aktiv und
bewahre Backup und Logs auf, bevor du den neuen Fehler untersuchst.

## Zugriff und Richtlinien

**Sternebewertungen und Auswahl oder Ablehnung durch Kunden** gibt beide
privaten Feedbackfunktionen frei. Bei Neuinstallationen ist diese Freigabe
standardmäßig aktiv. Upgrades erhalten den bisherigen Zustand einschließlich
des früheren impliziten Aus-Standards. Galerie- und Linkeinstellungen legen
weiterhin fest, welche Funktionen tatsächlich verfügbar sind. Gesperrte
Feedback-Schalter erklären die Einschränkung direkt in der Oberfläche.


Administration → Zusätzliche Einstellungen → Proofing Gallery steuert Gruppen,
Funktionsfreigaben, Standardwerte, Branding, Mediendienste, Ressourcenlimits und
Aufbewahrung. Die Regeln werden serverseitig erzwungen und sperren kritische
Funktionen bei Unsicherheit. Native Nextcloud-Regeln für Freigaben, Passwörter,
Ablauf und Uploads bleiben maßgeblich und werden niemals gelockert.

Öffentliche Galerien begrenzen anonyme Besucher je Link und IP-Adresse auf
3.000 Galerieseiten und 3.000 neu gerenderte Vorschauen pro Stunde; Vorschauen
aus dem Cache zählen nicht. Gäste verschiedener Links hinter einer gemeinsamen
Adresse, etwa im WLAN einer Veranstaltung, teilen sich dieses Kontingent nicht.
Nextclouds `ratelimit.protection.enabled` schaltet die Grenzen ab.

Je Galerie laufen höchstens drei ZIP-Downloads gleichzeitig, weil jeder
Download einen PHP-Worker bis zum Ende belegt. Wer einen vierten startet, wird
gebeten, es in einer Minute erneut zu versuchen.

Öffentliche Prüfer können Gastidentitäten oder angemeldete Nextcloud-Konten
verwenden. Konto-UIDs bestimmen die Urheberschaft, nicht zusätzliche Rechte.
Frühere Gastbeiträge werden nicht anhand von Namen oder E-Mail-Adressen
übertragen. Privates Feedback bleibt auf den Autor und berechtigte
Galerieverwalter beschränkt. Eigentümeränderungen an einer Kontoauswahl werden
nur an den zulässigen Empfängerkreis übermittelt. Gast-Uploads bleiben ein
separater, Gästen vorbehaltener Ablauf.

Die Migration der Kontozuordnung behält bei doppelten Konto-Feedbackzeilen die
höchste ID, bevor sie Eindeutigkeitsregeln anlegt; Gastkommentare und Punkte
werden nicht neu zugeordnet. Eine folgende Migration ergänzt eine optionale
Empfänger-UID für Ereignisse, getrennt vom auslösenden Eigentümer. Schließe das
normale Datenbank-Upgrade ab, bevor der neue Anwendungscode bereitgestellt wird.

Punkt-Unterhaltungen können mit den bestehenden Anmerkungsrechten als erledigt
markiert und wiederhergestellt werden. Der Zeitpunkt wird am ursprünglichen
Wurzelkommentar gespeichert; Nachrichten und Koordinaten bleiben erhalten.
Bewertungen und Entscheidungen ändern sich nicht. Das Datenbank-Upgrade ergänzt
das optionale Feld und lässt bestehende Unterhaltungen offen.

Prüfe Freigabe-, Mail- und Gruppenrichtlinien vor der Einführung. Aktiviere
Gast-Downloads und -Uploads nur bei Bedarf. Richte Grenzen nach PHP, Proxy,
Speicher und Worker-Kapazität aus, nicht nach Browservalidierung.

Die Administration ist in **Zugriff und Funktionen**, **Vorgaben und
Branding**, **Medien**, **Limits und Freigaben**, **Status und Domains** und
**Dokumentation** gegliedert. Zugriff und Funktionen enthält Zugriffsregeln,
Funktionsschalter und Gruppen. Vorgaben und Branding enthält die Vorgaben für
neue Galerien, Akzentfarbe, Studioname, Studiokontakt, Logo und die Übernahme in
bestehende Galerien. Der Studiokontakt (eine E-Mail-Adresse oder eine
`https://`-Adresse) erscheint als Kontakt-Schaltfläche auf der Seite eines
Links, der nicht mehr funktioniert, und auf dem Hauptlink eines Events; er gilt
sofort und braucht keine Übernahme. Medien enthält Videoverarbeitung sowie lokale oder externe
Mediensuche. Limits und Freigaben enthält Upload- und Auslieferungsgrenzen,
Live Push, eigene Domains und die optionale Übergabe an Files Retention. Status
und Domains enthält Health, Wartung und Domainfreigaben. Dokumentation enthält
das offline verfügbare Admin-Handbuch.

Die wirksamen öffentlichen Rechte sind die Schnittmenge aus Instanzregel,
Galerieeinstellungen, öffentlicher Linkregel und – bei Event-Auslieferungen –
der Auslieferungswelle. Eine großzügigere Einstellung auf einer unteren Ebene
kann einen abgeschalteten Instanzschalter nicht überschreiben. Neue Vorgaben
ändern bestehende Galerien nicht rückwirkend.

## Integration in den Nextcloud-Kosmos

Proofing Gallery fügt sich in den Nextcloud-Arbeitsbereich ein; die
Dateiberechtigungen aus Files bleiben dabei immer maßgeblich:

- **Files** erhält für Ordner die Aktion „Kundengalerie öffnen oder erstellen“
  und einen Sidebar-Reiter. Die Files-Metadaten enthalten ausschließlich, ob
  ein Ordner Quelle einer Galerie ist, sowie grobe Galerie- und Workflowstatus.
  Titel, öffentliche Links, Gastdaten und interne IDs werden dort nicht abgelegt.
- Die **globale Suche** findet Galerien, die der aktuelle Benutzer besitzt oder
  direkt verwaltet. Vorschauen im **Smart Picker** verwenden dieselbe
  Berechtigungsprüfung.
- Das **Dashboard** zeigt Galerien mit Handlungsbedarf, etwa nach neuem Feedback
  oder bei einem noch nicht abgeschlossenen Auslieferungsablauf.
- **Projekte** können eine berechtigte Galerie als native Ressource verknüpfen.
  Das Entfernen der Verknüpfung löscht oder widerruft die Galerie nicht.
- **Flow** bietet umkehrbare Aktionen wie Archivieren, Wiederherstellen,
  Abschließen, Veröffentlichen und Widerrufen. Begrenze Regeln eng; jede Aktion
  wird mit den Rechten des auslösenden Benutzers geprüft.
- **Context Chat** wird bei vorhandener optionaler App und kompatibler
  Nextcloud-API automatisch angebunden. Indexiert werden nur bereinigte
  Galeriemetadaten. Quelldateien, Vorschauen, öffentliche Tokens, Gastidentitäten,
  Kommentare, Passwörter und private Links bleiben ausgeschlossen.
- **Talk** kann pro Kundenlink einen privaten Review-Raum erstellen. Der
  aktuelle Benutzer ist Moderator; der Raum wird nie öffentlich und lässt sich
  im Review-Bereich entfernen. Gespeichert werden nur ID und URL.
- Termine in **Calendar** und Karten in **Deck** gehören dem Benutzer. Eine
  Galerie-Löschung entfernt nur die lokale Verknüpfung; die Einträge werden in
  Calendar beziehungsweise Deck manuell gelöscht. Von der App erzeugte
  Talk-Räume werden vor dem Entfernen der lokalen Referenz gelöscht.

Context Chat und Projekte sind optional. Fehlen sie, muss die Kernanwendung
uneingeschränkt weiterarbeiten. Leere nach dem Aktivieren oder Deaktivieren
optionaler Apps gegebenenfalls den PHP-OPcache beziehungsweise starte die
PHP-Worker neu.

### Agenten- und Automations-API

Unter `/ocs/v2.php/apps/proofing_gallery/api/v1/agent` steht eine
authentifizierte OCS-API im Kontext des aktuellen Benutzers bereit. Sie bietet
gezielte Lesezugriffe und ausdrücklich definierte, umkehrbare Änderungen.
Änderungen benötigen eine Idempotenz-ID, Zustandsänderungen zusätzlich die
erwartete Galerie-Revision. Absichtlich nicht verfügbar sind Passwörter
öffentlicher Links, rohe personenbezogene Gastdaten, endgültiges Löschen,
beliebige Dateizugriffe und Admin-Impersonation.

Die OCS-Agenten-API ist ein stabiler App-Vertrag; siehe
[API-Stabilität](https://soerennb.github.io/nextcloud-proofing_gallery/de/api-stabilitaet/). Das Repository enthält unter
`integrations/context_agent/proofing_gallery.py` zusätzlich ein experimentelles,
lokal gepflegtes Context-Agent-Modul. Der Upstream-Beitrag wurde aus Gründen
des Produktumfangs geschlossen; das Modul bleibt eine optionale lokale
Integration. Es wird nicht automatisch
von der PHP-App geladen, sondern über den für die jeweilige Context-Agent-
Installation vorgesehenen Mechanismus installiert. Die erste Integration ist
bewusst rein lesend: Sie kann Galerien auflisten, Details und
Veröffentlichungsreife abrufen sowie nach Dateinamen suchen. Gastfeedback und
sämtliche Erstellungs-, Veröffentlichungs-, Workflow-, Zugriffs- und
Review-Änderungen werden nicht angeboten. Titel, Pfade und Dateinamen sind als
nicht vertrauenswürdige Benutzerinhalte zu behandeln. Ein separater externer
MCP-Server ist bewusst nicht nötig: Das Modul verwendet denselben
authentifizierten OCS-Vertrag und übernimmt dessen Rechtebegrenzung.

Geeignete Beispielanfragen sind:

- „Welche Proofing-Galerien sind derzeit veröffentlicht?“
- „Ist Editorial Edit veröffentlichungsbereit? Ändere nichts.“
- „Finde Dateien mit ‚coast‘ in der Proofing-Galerie „The Shoreline Edit“.“

Die Werkzeugnamen enthalten bewusst `proofing_gallery`, damit das Modell sie
nicht mit allgemeinen Suchen in Files oder Photos verwechselt.

### Administration der Event-Auslieferung

Event-Galerien verwenden einen Quellordner mit ausdrücklich markierten
Unterordnern für alle, Gruppen, private Empfänger oder „nicht ausliefern“. Im
Empfänger-Ledger werden Empfänger vorbereitet und anschließend in einer Welle
freigegeben. Jeder erzeugte Link enthält gemeinsame Ordner, die Gruppenordner
des Empfängers und genau einen privaten Ordner. E-Mail-Adressen und optionale
PINs werden verschlüsselt gespeichert; der Klartext-PIN-CSV-Handoff ist nach
der Freigabe nur über eine kurzlebige Eigentümeraktion verfügbar.

Wellen können als Entwurf gespeichert, geplant, sofort freigegeben, abgebrochen
oder für fehlgeschlagene Empfänger wiederholt und repariert werden. Große
Auslieferungen laufen in begrenzten Hintergrundbatches; Cron muss deshalb
zuverlässig laufen. Linkwechsel und erneute Einladungen betreffen nur den
ausgewählten Empfänger. Die Downloadregel einer Welle kann Downloads sperren,
Einzeldateien, gespeicherte Auswahlen oder die komplette Galerie erlauben, aber
niemals den Ordnerumfang des Empfängers überschreiten.

## Hintergrundaufträge und Überwachung

Starte Nextcloud-Cron mindestens alle fünf Minuten. Überwache Nextcloud-Logs für
`proofing_gallery`, fehlgeschlagene Aufträge, Mailtransport und Vorschauen sowie
den Abschnitt **Systemstatus** der App. Er zeigt begrenzte Betriebskennzahlen zu
Bereinigung, Uploads, Video, Suche, Benachrichtigungen und Vorschauen, aber keine
Zugangsdaten oder Benutzerpfade.

Beim fortlaufenden Scrollen gelten der vorhandene Galerie-Endpunkt und
die Rechte des öffentlichen Links. Die Gästeansicht lädt bis zu 48 Einträge
pro Block und stellt höchstens eine Blockanfrage gleichzeitig. Das virtuelle
Raster lädt Vorschauen in der Nähe des sichtbaren Bereichs. Galerien ohne
gespeicherte Auswahl verwenden Seiten.

Periodische Jobs sind im App-Manifest deklariert und werden von Nextcloud bei
Installation oder Upgrade registriert; normale Webaufrufe registrieren sie
nicht erneut. Projektions-Backfills starten erst nach Datenbankmigrationen,
speichern Cursor und Fehlerzustand und setzen fehlgeschlagene Batches
automatisch fort. Der Setup-Check meldet fehlende Jobs sowie laufende oder
fehlgeschlagene Projektionen.

Berücksichtige bei der Kapazitätsplanung Originale in Files, fortsetzbare
Uploadteile, Vorschauen, Videoderivate, Datenbankindizes und angenommene Uploads.
Bereinigung wirkt verzögert; halte Reserve für unterbrochene Aufträge vor. Für
Feedback und Upload-Eingang müssen Datenbank und Appdata konsistent gesichert sein.

Überwache Event-Freigaben im Empfänger-Ledger und in der Liste fehlgeschlagener
Aufträge. Eine teilweise fehlgeschlagene Welle wird nicht vollständig
zurückgerollt: Erfolgreiche Empfänger bleiben freigegeben, nur fehlgeschlagene
Empfänger werden wiederholt. Eine spätere großzügigere Welle aktualisiert ältere
Links nicht.

Dieselben Prüfungen erscheinen als native Setup-Checks unter
Administrationseinstellungen → Übersicht. Ab Nextcloud 33 stellt `/metrics`
begrenzte OpenMetrics-Werte zu Galerie-Lebenszyklen, Warteschlangen,
Integrationszustand, letzter Bereinigung und Ableitungsgröße bereit. Sie
enthalten keine Nutzer-, Galerie-, Datei-, Pfad-, Link- oder Gastkennungen. Der
Zugriff sollte mit `openmetrics_allowed_clients` eingeschränkt werden.

## Videoverarbeitung

Installiere `ffmpeg` und `ffprobe` auf jedem Web- und Cron-Worker. Konfiguriere
einen vertrauenswürdigen absoluten Programmpfad. Die App arbeitet ohne Shell,
begrenzt Größe, Dauer, Ausgabehöhe, Parallelität und Laufzeit und schreibt
H.264/AAC-Derivate in privates Appdata. Originale bleiben schreibgeschützt.
Fehler werden begrenzt wiederholt und alte Derivate nach Richtlinie entfernt.

Ohne Transkodierung streamen browserfähige MP4-/WebM-Dateien weiterhin; andere
Formate bleiben bis zur sicheren Verarbeitung gesperrt.

## Metadaten, XMP und semantische Suche

Die Metadatenindexierung liest eine begrenzte EXIF-/IPTC-Auswahl und speichert
ETag-gebundene Datensätze. XMP-Schreiben benötigt beschreibbare Quellen, erzeugt
oder mischt `<Basisname>.xmp`, deaktiviert externe XML-Entitäten, begrenzt die
Größe und stoppt bei gleichzeitigen Änderungen. Deaktiviere XMP instanzweit,
wenn dieser Ablauf nicht benötigt wird.

Semantische Suche ist zunächst aus. Der lokale Anbieter nutzt Dateinamen und
wenige beschreibende Metadaten ohne Vorschauübertragung. Der HTTPS-Anbieter ist
ein gesondertes Opt-in und benötigt TLS sowie die ausdrückliche Erlaubnis für
begrenzte Vorschauen. Originale, GPS, Bewertungen, private Stichwörter und
Zugänge werden nie übertragen. Prüfe zuvor Aufbewahrung, Zugriff, Standort,
Verfügbarkeit und Datenschutzbedingungen des Dienstes.

## Live Push

Live Push ist zunächst deaktiviert. Ein Zugang gehört zu genau einer
Ordnergalerie und optional einem Unterordner und erlaubt nur Upload – niemals
Auflisten, Lesen oder Löschen. Clients senden den Dateiinhalt per HTTPS `PUT` an:

```text
/apps/proofing_gallery/live-push/upload?filename=<url-kodierter-name>
```

Die Anmeldung verwendet das erzeugte Zugriffstoken im Header
`Authorization: Bearer <token>`; es wird nur beim Erstellen oder Erneuern
angezeigt. HTTP Basic wird nicht angenommen: Nextcloud wertet Basic-Daten als
Konto-Anmeldung und weist die Anfrage ab, bevor die App sie prüfen kann. Clients,
die nur Basic beherrschen, brauchen ein Gateway. Zugänge können getrennt von
öffentlichen Links rotiert oder widerrufen werden. Das Upload-Protokoll ist ab
1.0 eine stabile Schnittstelle; siehe
[API-Stabilität](https://soerennb.github.io/nextcloud-proofing_gallery/de/api-stabilitaet/).
FTP/FTPS ist nicht Teil
der App. Ein Protokoll-Gateway liegt außerhalb ihrer Sicherheitsgrenze und muss
TLS prüfen, Zugangsdaten schützen, Lesen verbieten und sichere Logs führen.

## Eigene Domains

Eigene Domains sind zunächst aus. Aktivierung verlangt den exakten DNS-TXT-
Nachweis, öffentliche DNS-Ziele, gültiges HTTPS und Adminfreigabe. Trage den Host
als vertrauenswürdige Nextcloud-Domain ein und leite ihn mit ursprünglichem
Host-Header an dasselbe Frontend. Nur `/` gehört zum Galerie-Domain-Einstieg;
`/s/`, `/apps/`, `/ocs/` und statische Nextcloud-Pfade bleiben unverändert.

Gelöschtes DNS ist kein Widerruf. Widerrufe Mapping oder nativen öffentlichen
Link in der App. Die regelmäßige Prüfung sperrt die Domain bei veraltetem
Besitznachweis, Adressziel, TLS oder Nextcloud-Endpunkt.

Auf einer verifizierten eigenen Domain zeigt ein `/s/`-Link, den es nicht mehr
oder nie gab, die galerieeigene Seite „Dieser Link ist nicht mehr verfügbar“ in
den Farben der Domain-Galerie statt Nextclouds „Freigabe nicht gefunden“. Auf
dem normalen Nextcloud-Host bekommen nur Links, die zu einer Galerie gehörten,
diese Seite; andere Freigaben behalten das Verhalten von Nextcloud.

## Sammlungen, Speicher und Lebenszyklus

Sammlungen speichern geordnete Dateiverweise in der Datenbank und einen leeren
nativen Freigabeanker unter `.proofing-gallery/collections`. Lege dort keine
Benutzerdateien ab. Die Bereinigung entfernt nur alte, leere, unreferenzierte
Anker mit dem erzeugten Namensformat. Rekursive Galerien indexieren begrenzte
Datei- und Sortiermetadaten, niemals Bildinhalte.

Eigentümer archivierter Galerien können eine kategorisierte Vorschau prüfen,
App-Daten exportieren und die Galerie endgültig löschen, nach 30 Tagen
Schonfrist oder sofort. Der gestufte Hintergrundjob entfernt Datensätze,
privates Appdata und die zwischengespeicherten Derivate der Galerie. Originale
bleiben in Nextcloud, außer der Eigentümer verschiebt den Quellordner
zusätzlich in seinen Nextcloud-Papierkorb. Diese Option setzt die App
„Gelöschte Dateien“ (`files_trashbin`) voraus und wird für geteilte,
eingebundene oder anderweitig genutzte Ordner verweigert. Administratoren
löschen Galerien beliebiger Eigentümer mit
`occ proofing_gallery:gallery:delete <id>... [--now] [--with-folder] [--archive] --force`;
ohne `--force` meldet der Befehl nur, was passieren würde. Siehe
[Kontrollierte Löschung](../OPERATIONS.md#controlled-deletion-and-nextcloud-retention). Der Systemstatus zeigt
fällige Löschungen, Lebenszyklusaktionen, Gastsitzungen, Medienindex-,
Integrations- und Retention-Rückstände über indizierte Zähler.

Die Medienzählung speichert einen eigenen Zustand und gilt unabhängig vom
Limit des Medienindex. Ein Auftrag prüft höchstens 500 Einträge und setzt am
gespeicherten Cursor fort. Erst eine vollständig abgeschlossene Zählung ersetzt
die vorherigen Zahlen. Das Upgrade reiht alle bestehenden Galerien ein, auch
archivierte. Der Systemstatus zeigt fertige, ausstehende, fehlgeschlagene und
festhängende Zählungen. Alle 15 Minuten setzt ein Cron-Auftrag seit 15 Minuten
unterbrochene Arbeit fort und erneuert Zahlen, die älter als einen Tag sind.
Datei-Ereignisse stoßen die Aktualisierung normalerweise sofort an. Nicht lesbare
Quellen werden als nicht verfügbar angezeigt, statt als leere Galerie. Nach
wiederhergestelltem Zugriff nimmt der Cron-Auftrag die Zählung erneut auf.

Für die optionale Übergabe an Files Retention wird unter Sicherheit ein
vorhandener System-Tag gewählt. Eigentümer aktivieren sie je Ordnergalerie. Der
Tag wird beim Archivieren gesetzt und beim Wiederherstellen entfernt. Proofing
Gallery löscht den markierten Ordner niemals; teste die unabhängige
Nextcloud-Retention-Regel zuerst mit entbehrlichen Daten.

Deaktivieren bewahrt Daten und beendet App-Zugriff. Exportiere vor Deinstallation
benötigte Auswahlen und kläre offene Uploads. Bei einem bekannt gewordenen Token
ist das Widerrufen des öffentlichen Links die schnellste Sofortmaßnahme.

## Lesebestätigungen für Kommentare

Galerien im Zusammenarbeitsmodus speichern persönliche Lesebestätigungen für
gelesene und ungelesene Kommentare. Jeder Eintrag verknüpft die Gast-ID oder
Nextcloud-Konto-ID und einen pseudonymen Schlüssel mit Galerie-, Datei- und
Kommentar-IDs. Ein Lesezeitpunkt wird nicht gespeichert. Erst die Anzeige einer
Nachricht in einer geöffneten Unterhaltung bestätigt sie als gelesen; das
bloße Laden der Kommentardaten genügt nicht.

Nehmen Sie diese Verarbeitung und ihren Zweck in die Datenschutzhinweise der
Instanz auf. Datenexport und Löschung durch Gäste umfassen Lesebestätigungen.
Die Bereinigung abgelaufener Gastsitzungen, die Aufbewahrung und endgültige
Löschung von Galerien sowie die Löschung von Medien und Konten entfernen die
jeweiligen Einträge. Die geplante Bereinigung verwaister Daten entfernt auch
Lesebestätigungen ohne zugehörige Galerie oder Kommentar. Galerieexporte und
Löschvorschauen berücksichtigen diese
Daten ebenfalls. Für Sicherungen gilt die Aufbewahrungsregel der Instanz.
Kommentarabzeichen nutzen vorhandene Änderungsereignisse und ausdrückliche
Seiten- oder Unterhaltungsaktionen; sie erhalten keinen eigenen Abfragetimer.

## Benutzermigration

Über Nextclouds Benutzermigrations-Framework werden ordnerbasierte Galerien als
unveröffentlichte Entwürfe, Designvorlagen, Einladungsvorlagen und persönliche
Einstellungen übertragen. Ordner werden über relative Pfade aufgelöst. Der
Import ist additiv. Öffentliche Links, Passwörter, Gäste, Feedback, Freigaben,
Auditdaten, Branding-Dateien, instanzgebundene Datei-IDs und aktive
Aufbewahrungsregeln werden nicht übertragen. Sammlungen und Einträge mit
Collection-Mitglieder werden als nutzerrelative Pfade exportiert und nach ihren
ordnerbasierten Quellgalerien neu aufgebaut. Fehlende Quellordner oder nicht mehr
verfügbare Collection-Mitglieder werden gemeldet und sicher übersprungen, ohne
eine unvollständige Galerie zu veröffentlichen.

## Prüfung nach Upgrade und Wiederherstellung

1. Prüfe `occ app:list` und fehlgeschlagene Hintergrundaufträge.
2. Erzeuge als berechtigter Benutzer eine private Testgalerie.
3. Prüfe Passwort, Ablauf, Widerruf, Vorschau und Downloadrichtlinie.
4. Teste Mail nur bei vorhandener Konfiguration und starte einen Cronlauf.
5. Kontrolliere den Proofing-Gallery-Systemstatus.

Fehlt ein Quellordner, stelle ihn regulär wieder her oder lasse einen geprüften
Ersatz auswählen. Für Reviewhistorie sind Datenbank und Appdata gemeinsam
wiederherzustellen. Sicherheitsfehler werden privat über GitHub gemeldet – mit
Version und Reproduktion, aber ohne echte Kundendaten oder Zugangsdaten.

Bestehende Hauptlinks behalten ihre Rechte und Navigation beim Upgrade. Nur Bereiche mit identischen Galerievorgaben übernehmen diese weiterhin. Alte automatische Ordnertiefen werden bei eigener Navigation festgeschrieben. Bereits früher überschriebene Einstellungen lassen sich ohne historische Daten nicht wiederherstellen.
