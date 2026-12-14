# Benutzerhandbuch

Dieses Handbuch beschreibt Proofing Gallery für Eigentümer und
Galerie-Manager. Welche Funktionen verfügbar sind, kann die
Nextcloud-Administration einschränken.

Nach einem Update zeigt das Studio die auffälligsten Änderungen einmal an. Das
lässt sich im Dialog oder unter **Studio-Einstellungen → Aktualisierungen**
abschalten; die Seite
[Neuigkeiten](https://soerennb.github.io/nextcloud-proofing_gallery/de/neuigkeiten/),
auch unter **Hilfe → Neuigkeiten**, listet jede Version auf.

## Glossar

Jede Galerie hat genau einen **Zweck**. Er erscheint als Chip mit Symbol in der
Galerieliste, ihrem Filter und im Kopf des Arbeitsbereichs:

| Zweck | Bedeutung |
| --- | --- |
| **Fertige Fotos ausliefern** | Kunden sehen und laden die fertigen Fotos. |
| **Fotos präsentieren** | Eine bildbetonte Präsentation ohne Feedback-Werkzeuge. |
| **Auswahl einsammeln** | Kunden wählen Fotos und schicken eine Auswahl ab. |
| **Gemeinsam abstimmen** | Kunden kommentieren, markieren, bewerten und wählen aus. |
| **Dateien empfangen** | Kunden laden Dateien in eine moderierte Inbox hoch. |
| **Event-Auslieferung** | Jeder Empfänger erhält einen privaten Link zu gemeinsamen und eigenen Fotos. |
| **Fotobox** | Eine Live-Galerie, die ein Kiosk während der Veranstaltung füllt. |
| **Eigene Einrichtung** | Einstellungen, die über einen der Zwecke hinaus geändert wurden. |

Eine neue Galerie beginnt mit einem der ersten fünf Zwecke oder mit **Fotobox**.
**Event-Auslieferung** ist die Wahl **Getrennte Kundenauslieferungen** unter
**Fertige Fotos ausliefern**, und **Eigene Einrichtung** entsteht, wenn du die
Einstellungen einer Galerie änderst. Deshalb werden beide weder als Startpunkt
noch als bevorzugter Zweck angeboten.

Die **Kundeninteraktion** ist ein technisches Detail unter **Einstellungen → Allgemein**: **Nur
ansehen** blendet alle Feedback-Werkzeuge aus, **Mit Feedback** schaltet die
erlaubten Feedback-Funktionen ein. **Kunden** sind alle, die einen geteilten
Link öffnen; die **Sprache für Kunden** gilt für die öffentliche Galerie und
ihre E-Mails, und **Geräteeinstellung verwenden** übernimmt Browsersprache bzw.
Farbschema der Besucher.

## Galerie erstellen

1. Öffne **Proofing Gallery** und wähle **Neue Galerie**.
2. Wähle den passenden Zweck: **Fotos präsentieren**, **Fertige Fotos
   ausliefern**, **Auswahl einsammeln**, **Gemeinsam abstimmen** oder **Dateien
   empfangen**.
3. Vergib einen Titel und wähle anschließend nur aus den Empfänger- und
   Quellenoptionen, die zu dieser Aufgabe passen. Vorhandene Ordner, neue Ordner
   und kuratierte Sammlungen bleiben dort verfügbar, wo sie sinnvoll sind.
   Auslieferung, Präsentation, Auswahl und Korrektur können außerdem private
   Links aus Event-Ordnern erzeugen.
4. Prüfe Quelle und Medienanzahl, bevor du die Auslieferung konfigurierst.
   Eine Empfangsgalerie beginnt mit genau einer moderierten Upload-Inbox und kann
   weder Sammlungen noch Event-Auslieferung verwenden.

Eine Ordnergalerie verweist auf einen vorhandenen Ordner. Eine Sammlung fasst
Dateien aus mehreren eigenen Ordnergalerien ohne Kopien zusammen. Sammlungen
können keine Gast-Uploads empfangen.

Der Assistent hält drei Entscheidungen getrennt: Der Zweck beschreibt den
Arbeitsablauf, die Kundeninteraktion ist **Nur ansehen** oder **Mit Feedback**,
und der Auslieferungsmodus ist **Standard** oder **Event**. Event-Auslieferung gibt es
für Auslieferung, Präsentation, Auswahl und Korrektur; Empfangsgalerien haben
nur einen moderierten Upload-Eingang und unterstützen weder Sammlungen noch
Event-Auslieferung.

Für Fotobox-Veranstaltungen wähle **Fotobox**, vergib Titel, Zielordner und Design
und klicke **Erstellen und veröffentlichen**. Die gemeinsame Galerie ist sofort
öffentlich, auch vor dem ersten Foto. Kopiere den Galerie-Link und kopiere oder
lade die Verbindungskonfiguration herunter. Später zeigt **Kiosk & Live Push**
dieselbe Konfiguration mit QR-Code und dem Upload-Status des Kiosks. Konto und
App-Passwort werden separat am Kiosk eingerichtet. Die Anleitung
[Fotobox-Event durchführen](https://soerennb.github.io/nextcloud-proofing_gallery/de/fotobox-betrieb/), auch unter **Hilfe →
Fotobox-Events**, begleitet ein Event von der Einrichtung bis zum Aufräumen; die
[Referenz zur Fotobox-Anbindung](https://soerennb.github.io/nextcloud-proofing_gallery/de/fotobox-integration/) beschreibt die
Kiosk-Schnittstelle und den QR-Ablauf.

### Galerie duplizieren

Um einen neuen Auftrag aus einer bestehenden Galerie zu beginnen, öffne ihre
Aktionen in der Galerieliste und wähle **Duplizieren…** oder nutze
**Einstellungen → Allgemein → Galerie duplizieren…**. Duplizieren kann nur der
Eigentümer. Die Kopie ist ein Entwurf mit demselben Quellordner bzw. denselben
Sammlungsdateien, denselben Einstellungen und demselben Design. Ihre
Kundenlinks werden mit Berechtigungen, Ordnern und Sprache kopiert, aber
inaktiv: Sie haben noch keine Adresse und kein Passwort. Nachdem du die Kopie
veröffentlicht hast, öffne **Teilen** und wähle bei jedem benötigten Link
**Link aktivieren**; dabei erhält er eine neue Adresse, und du kannst Passwort
und Ablaufdatum festlegen. Mit **Link entfernen** verwirfst du einen kopierten
Link, den du nicht brauchst. Auswahlen, Kommentare, Bewertungen, Gäste und
Event-Empfänger bleiben beim Original.

## Bilder sortieren

Neue Galerien übernehmen eine Kopie des Studiostandards. Unter **Fotos → Was
Kunden sehen → Reihenfolge für Gäste** stehen Dateiname, Aufnahmedatum, letztes Änderungsdatum und
Dateigröße mit auf- oder absteigender Richtung zur Verfügung. **Studiostandard
übernehmen** kopiert die aktuelle Einstellung der Administration.
Spätere Änderungen des Studiostandards verändern vorhandene Galerien nicht.
Sammlungen bieten außerdem ihre ursprüngliche gespeicherte Reihenfolge an.
Das Sortieren unter **Fotos** und **Fotos sichten** ändert nur deine eigene
Ansicht, gekennzeichnet mit **Nur deine Ansicht**, und verwendet dieselben
Richtungswörter (A bis Z, Älteste zuerst, Kleinste zuerst).
Vorhandene Sammlungen behalten diese Reihenfolge beim Upgrade.

Besucher wählen unter **Weitere Optionen → Anzeige** ihre Reihenfolge. Der Browser
speichert die Wahl für diesen Link. **Galerie-Vorgabe verwenden** setzt nur die
persönliche Sortierung zurück. Explizite URL-Parameter `sort` und `order` haben
Vorrang vor der gespeicherten Auswahl. Dateinamen werden unabhängig vom Unterordner
natürlich und ohne Unterscheidung der Großschreibung sortiert (`img2` vor `img10`).
Bei Gleichstand entscheidet die Datei-ID. Story-Abschnitte behalten ihre festgelegte
Reihenfolge.

Das Aufnahmedatum stammt vorrangig aus XMP `exif:DateTimeOriginal`, danach aus
EXIF im Bild und schließlich aus gespeicherten Nextcloud-Photos-Metadaten.
EXIF-Zeitzonen werden nach UTC umgerechnet; ohne Zeitzone gilt UTC. Dateien ohne
Aufnahmedatum bleiben in beiden Richtungen am Ende sichtbar. Das Änderungsdatum
dient nicht als Ersatz. Hintergrundaufgaben indexieren die Daten in begrenzten
Paketen. Während der Indexierung können Bilder ihre endgültige Position noch
wechseln. Die Sortierung ist auch möglich, wenn das Aufnahmedatum öffentlich
nicht angezeigt werden darf; Cursor für diese Sortierung sind verschlüsselt.

## Serien-Events privat ausliefern

Für Einschulungen, Sportveranstaltungen und andere Aufträge mit vielen
Empfängern liegen gemeinsame Fotos und die Fotos jedes Teilnehmers in getrennten
Unterordnern eines Galerieordners. Wähle beim Erstellen **Private Links aus
Event-Ordnern**. Die Galerie öffnet direkt die Event-Auslieferung; eine
separate Veröffentlichung ist nicht nötig.

Arbeite die vier Aufgaben **Fotos**, **Zugriff**, **Empfänger** und
**Freigabe** nacheinander ab. Du kannst einen vorhandenen Nextcloud-Ordner
verwenden oder einen lokalen Event-Ordner samt Unterordnern auswählen oder
hineinziehen. Weise jedem Ordner genau eine Rolle zu: für alle, für eine Gruppe,
privat oder nicht ausliefern. Die Empfängerliste bündelt Kontaktdaten, den
exakten gemeinsamen, gruppenbezogenen und privaten Umfang, den aktuellen Link
und den Linkverlauf in einer Zeile je Empfänger. Die abschließende Aktion
veröffentlicht bei Bedarf automatisch die verborgene technische Basis und
erstellt die Kundenlinks.

Unter **Freigabe** legst du fest, was Empfänger dieser Lieferwelle laden dürfen:
keine Downloads, einzelne Dateien, gespeicherte Auswahlen oder Dateien samt
gesamter Galerie. Die Einstellung gilt für gemeinsame, Gruppen- und private
Ordner der Welle; jeder Empfänger bleibt auf seine Ordner beschränkt. Bereits
veröffentlichte Links werden durch eine spätere, großzügigere Einstellung nicht
automatisch erweitert.

Ordnernamen dienen als Empfängervorschlag. Für große Listen öffnest du beim
Empfängerschritt den CSV-Import mit den Spalten `folder`, `name`, `email`,
`locale`, `pin` und optional `groups`. Entwürfe, geplante Auslieferungen,
einzelne Links, Exporte, Wiederholungen, Reparaturen und Linkwechsel bleiben in
den Empfänger- und Freigabebereichen verfügbar. E-Mail-Adressen werden
verschlüsselt gespeichert.

Der abschließende Schritt erzeugt je Empfänger einen beschränkten Link. Dieser
enthält nur gemeinsame Ordner, zugewiesene Gruppenordner und genau den privaten
Ordner des Empfängers. Fehlgeschlagene Empfänger können nach einer erfolgreichen
Auslieferung einzeln wiederholt werden.

Gäste, die statt ihres persönlichen Links den Hauptlink des Events öffnen,
sehen, wann die Links verschickt wurden. Sobald eine Welle mit E-Mail-Einladungen
freigegeben ist, bietet die Seite außerdem **Meinen persönlichen Link erneut
senden** an: Der Gast gibt die Adresse seiner Einladung ein, und gehört sie zu
einem eingeladenen Empfänger, wird derselbe persönliche Link im Hintergrund
erneut gemailt. Die Seite antwortet auf jede Adresse gleich und verrät so nie,
wer eingeladen ist; jede Adresse kann einmal pro Stunde anfragen, jedes Netzwerk
fünfmal pro Stunde, und wer in den letzten 15 Minuten eingeladen wurde, bekommt
keine weitere Mail. Die Empfängerliste erfasst diese Versände wie jede andere
Einladung.

## Galerie bearbeiten

Der Arbeitsbereich ist nach Aufgaben gegliedert:

- **Übersicht** ist das Cockpit der Galerie: Galeriephase, Kundenlink, offene
  Kundenergebnisse, Quelle und Medienübersicht sowie der Aktivitätsverlauf.
  Die Aktivität ist nach Besuchen gruppiert: Die Aktionen eines Gastes innerhalb
  einer halben Stunde bilden einen Block, wiederholte Aktionen eine Zeile mit
  ihren Dateien.
  **QR-Code** neben dem Kundenlink zeigt ihn scanbar an, mit Kopieren und
  Download als PNG/SVG; die Galerieliste bietet dasselbe als **QR-Code anzeigen** im
  Menü einer Galerie (für den Haupt-Kundenlink). Direkt nach dem Veröffentlichen
  zeigt die Karte, wie weit die scharfen Vorschauen für Gäste vorbereitet sind.
- **Fotos** verwaltet Ordnerinhalt, Uploads, Metadaten und Sammlungen.
  Ein Klick auf ein Foto zeigt es groß; mit den Pfeiltasten blätterst du durch
  den Ordner. Bleiben aussortierte Fotos für Kunden verborgen, bietet das
  ⋯-Menü eines Fotos **Für Kunden ausblenden** und **Für Kunden einblenden**;
  das ist dasselbe Aussortieren wie beim Sichten.
  **Fotos sichten**, rechts in der Bereichsleiste (auf dem Handy im
  Bereichsmenü), wechselt in den Sichtungsmodus mit Bewertungen, Picks,
  Ablehnungen, Farblabeln, gespeicherten Ansichten und einer ausdrücklich
  ausgelösten XMP-Synchronisation. **Was Kunden sehen** legt die Reihenfolge
  für Gäste, Ordner und Gruppierung fest und ob abgelehnte Fotos verborgen
  bleiben.
- **Design** zeigt eine Live-Vorschau neben den Einstellungen, am Desktop oder
  in einem Telefonrahmen mit 390 Pixeln Breite: Art des Einstiegs und
  Titelbild, Titelanzeige, Schrift und Größe, Layout, Abstand, Ecken, Theme,
  Logo, Akzentfarbe, Begrüßung, Fotoansicht, Bildinformationen und das
  Vorschaubild der Galerie.
- **Teilen** listet die Kundenlinks kompakt: Name, das Ende der Linkadresse,
  ein Schloss-, Kalender-, Download- oder Upload-Symbol, wenn dieser Schutz oder
  diese Berechtigung aktiv ist, der Status sowie Kopieren, Bearbeiten und
  weitere Aktionen. Widerrufene und abgelaufene Nebenlinks klappen unter
  **Inaktive Links** zusammen. Passwort, Ablaufdatum und Downloads werden pro
  Link geändert. **Vorschau-Wasserzeichen** markiert Vorschauen in allen
  Kundenlinks; Originale werden niemals mit einem Wasserzeichen verändert. Event-Auslieferungen
  zeigen hier **Event-Auslieferung**; eine Fotobox zeigt **Kiosk & Live Push**
  mit QR-Code, Verbindungskonfiguration, Live-Status der Kiosk-Uploads und
  Kamera-Uploads.
- **Einstellungen** verweist auf **Downloads und Wasserzeichen**, die unter
  **Teilen** bei den Kundenlinks liegen.
- **Kundenergebnisse** enthält Prüfrunden, Kundenauswahlen, Kundenkommentare (je Foto,
  neuestes zuerst), Exporte und Upload-Prüfung. Auswahlen lassen sich nach
  **Offen** (vom Kunden geschickt und von dir noch nicht abgeschlossen;
  Auswahlen aus einer Prüfrunde tragen **Zur Entscheidung eingereicht** und stehen
  zuerst), **Abgeschlossen** und **Alle** filtern.
  Der Bereich erscheint bei Galerien, die Entscheidungen sammeln (Fotos
  auswählen, gemeinsam abstimmen, Uploads sammeln, eigene Einrichtung), und bei
  jeder Galerie, deren Kunden auf eine Antwort warten.
- **Einstellungen** gliedert sich in **Allgemein** (Titel, Kundeninteraktion,
  Sprache für Kunden, Vorlagen), **Feedback-Regeln**, **Team &
  Benachrichtigungen**, **Automatisierung**, **Integrationen**
  (Nachverfolgung von Prüfrunden und Kamera-Uploads), **Datenschutz** und **Gefahrenzone** (Archivieren). Das
  Löschen der Daten unter Datenschutz ist verfügbar, sobald die Galerie
  archiviert ist. Ältere Links auf Team, Automatisierung, Datenschutz oder
  Verlauf öffnen den neuen Ort.

Galeriekarten zeigen die Galeriephase (Entwurf, In Vorbereitung, Beim Kunden,
Kunde hat geantwortet, Abgeschlossen) und was auf dich wartet: offene
Auswahlen, zu prüfende Uploads, eingereichte oder überfällige Prüfrunden und
Links, die innerhalb einer Woche ablaufen. Der Filter **Status** der
Galerieliste verwendet dieselben Phasen. **Braucht Aufmerksamkeit** in der
Navigation listet genau diese Galerien; das Badge zählt sie. Abgeschlossene und
archivierte Galerien erscheinen dort nie. Eine Gruppe mit mehreren Galerien
bietet **Alle auswählen**, damit dieselbe Aufgabe, etwa das Archivieren von
Galerien ohne Quellordner, einmal über die Auswahlleiste erledigt wird.

Kunden sehen dieselbe Phase: Eine abgeschlossene Galerie zeigt **Ihre Fotos
sind fertig** mit Download-Knopf, wenn Downloads erlaubt sind, sonst **Diese
Galerie ist abgeschlossen**, und sie fordert nicht mehr zur Auswahl auf.

Galeriekarten und **Übersicht → Galerieinhalt** zeigen getrennte Bild- und
Videozahlen einschließlich aller Unterordner. Es zählen nur unterstützte, lesbare
Medien; Ordner, versteckte Dateien und fehlende Sammlungseinträge zählen nicht.
Die Zählung läuft im Hintergrund und auch über das Medienindex-Limit hinaus.
Während einer Aktualisierung bleiben die letzten vollständigen Zahlen mit einem
Hinweis sichtbar. Die Veröffentlichung ist möglich, sobald mindestens ein
verfügbares Bild oder Video bestätigt wurde.

Die Karten in der Galerieübersicht wählen automatisch ein Bild aus, auch aus
Unterordnern: Ein markiertes oder mit mindestens drei Sternen bewertetes Foto hat
Vorrang, sonst das erste Bild. Über **Vorschaubild ändern** im Aktionsmenü einer Karte oder in den
**Galeriedetails** wählst du ein Bild oder kehrst mit **Automatisch auswählen** zur
automatischen Auswahl zurück. Der Dialog bietet Ordnernavigation, eine Suche
nach Dateinamen im aktuellen Ordner und das Laden weiterer Bilder.

Unter **Design → Öffentliches Titelbild** folgt **Vorschaubild verwenden** deinem
manuell gewählten Vorschaubild. **Anderes Bild wählen** legt ein separates
Titelbild fest; **Kein Titelbild** deaktiviert es. Ohne manuell gewähltes
Vorschaubild zeigt **Vorschaubild verwenden** das automatisch gewählte. Ein
Titelbild im Hochformat wird von seinem oberen Teil gezeigt, bis du den Fokus
verschiebst. Vererbte
Bilder erscheinen nur innerhalb der erlaubten Ordner eines Links. Bestehende
Titelbilder bleiben beim Upgrade separat erhalten.

Änderungen verwenden Revisionsprüfungen. Hat ein anderes Browserfenster die
Galerie verändert, lade den aktuellen Stand, statt ihn unbemerkt zu überschreiben.

Einstellungen sind bewusst gestaffelt: Die Administration legt Instanzregeln
und Vorgaben fest, Eigentümer konfigurieren die Galerie, jeder öffentliche Link
kann Rechte weiter einschränken und eine Event-Auslieferungswelle kann ihre
Empfängerlinks nochmals begrenzen. Es gilt immer die strengste wirksame Regel.

Unter **Studio branding** kann die Administration einen **Studio contact**
hinterlegen: eine E-Mail-Adresse oder eine Webadresse, die mit `https://`
beginnt. Kunden sehen ihn als Kontakt-Schaltfläche auf der Seite eines Links,
der nicht mehr funktioniert, und auf dem Hauptlink eines Events, wenn Gäste ihren
persönlichen Link brauchen. Ohne Kontakt nennen diese Seiten nur das Studio.

Die Suche in einer Kundengalerie berücksichtigt nur Dateinamen; das Suchfeld
sagt das auch.

Lädt ein Eigentümer Dateien hoch, deren Namen bereits vorhanden sind, öffnet
Proofing Gallery vor der Übertragung den üblichen Nextcloud-Konfliktdialog. Jede
eingehende Datei kann die vorhandene ersetzen, unter nummeriertem Namen erhalten
bleiben oder übersprungen werden. Ersetzen legt eine neue Datei an und entfernt
die Galeriedaten der alten Datei; **Neue Version hochladen** erhält dagegen
Kommentare und Auswahlen.

Eine neue Version einer Datei oder eine in Nextcloud unter gleichem Namen
geänderte Datei zeigt beim nächsten Besuch ihr neues Bild: Die Adressen der
Vorschauen enthalten die Dateiversion, deshalb behalten Browser weder das alte
Bild noch laden sie unveränderte Vorschauen erneut. Eine laufende Fotobox
aktualisiert auch ersetzte Fotos, die bereits angezeigt werden.

## Fotos sichten

Die Sichtung ist per Tastatur bedienbar. Pfeiltasten wechseln das Bild, 0–5
setzt die Bewertung, **P** schaltet Pick, **X** Ablehnung, **U** entfernt die
Entscheidung, 6–9 schalten die rote, gelbe, grüne und blaue Markierung (Lila
hat keine Taste; klick auf das Farbfeld), Leertaste die Auswahl und
Strg/Befehl+Z nimmt den letzten Stapel zurück. **?** oder **Tastenkürzel**
listet alle Tasten; Pick, Ablehnen und die Farbfelder zeigen ihre Taste, die
übrigen Schaltflächen nennen sie im Tooltip, und Escape schließt den obersten
Bereich. Die Kopfzeile zählt, wie viele Fotos der ganzen Galerie gesichtet
sind, auch wenn ein Filter nur einen Teil zeigt. **Gespeichert** erscheint kurz
nach jeder Änderung; eine Änderung, die nicht gespeichert werden konnte, bietet
**Nicht gespeichert · Erneut versuchen** an.

**Werkzeuge** gliedert sich in **Filter**, **Ansicht** und **Abgleich**. Ist ein
Filter aktiv, zeigt die Werkzeuge-Schaltfläche ihre Anzahl, und **Leeren**
daneben zeigt wieder alles. Benannte Ansichten speichern Filter und Sortierung
im Nextcloud-Konto. Der virtualisierte Filmstreifen bleibt
im Arbeitsbereich sichtbar und kann automatisch, rechts oder unten angeordnet
werden; die Wahl folgt dem Nextcloud-Konto über Geräte hinweg.

Kundenfeedback steht neben deinen eigenen Entscheidungen: Auf einem Foto im
Filmstreifen bedeutet ein Herz, dass ein Kunde es gemocht hat, ein Haken, dass
es in einer Kundenauswahl liegt, und eine Sprechblase, dass er es kommentiert
hat. Neben dem fokussierten Foto zeigt **Kunde** Likes, Auswahlen und
Kommentare; ein Klick auf die Kommentarzahl zeigt, was der Kunde geschrieben
hat. Der Filter
**Kunde** unter **Werkzeuge** grenzt die ganze Galerie ein, nicht nur die
geladenen Fotos: auf **Gewählt oder gemocht** oder **Kommentiert**.

Bewertungen in der App bleiben von XMP getrennt, bis du eine Synchronisation
ausdrücklich prüfst und ausführst. Gleichzeitige Änderungen an Original oder
Sidecar stoppen den Schreibvorgang und werden als Konflikt gemeldet.

## Veröffentlichen und teilen

Die Bereitschaftsliste neben dem Status eines Entwurfs zeigt, was die
Veröffentlichung noch verhindert. Sie warnt außerdem, ohne zu blockieren, wenn
Kunden weder einen Studionamen noch ein Logo sehen würden; der Pfeil öffnet
**Design**.

Kleine Galerien mit bis zu zwölf Fotos zeigen auf breiten Bildschirmen größere
Reihen. Story-Abschnitte zeigen jedes Foto in seiner eigenen Form, ohne graue
Fläche neben Hochformaten. Ein Video ohne Vorschaubild erscheint als dunkle
Kachel mit der Beschriftung **Video**.

Unter **Design → Galerielayout → Galerienavigation** wählst du für jede
Galerie zwischen **Seiten** und **Fortlaufend scrollen**. Im Scrollmodus lädt
die Galerie beim Scrollen weitere Dateien. Schlägt das Nachladen fehl, wähle
**Erneut versuchen** unter den bereits geladenen Dateien. Die Einstellung gilt
auch für bestehende öffentliche Links der Galerie.

Im Scrollmodus zeigt die Fotoansicht die Gesamtzahl für den aktuellen Ordner
und die aktiven Filter an. Beim Weiterblättern lädt sie zusätzliche Fotos.
**Seiten** bleibt die Voreinstellung für Galerien ohne gespeicherte Auswahl.

In beiden Modi scrollt die Kundengalerie wie eine normale Webseite: Auf dem
Handy blendet der Browser beim Herunterscrollen seine Adressleiste aus, der
Galeriekopf bleibt oben stehen.

Der Standard-Hauptlink übernimmt zunächst die Feedbackrechte der Galerie.
Wähle im Linkeditor **Diesen Link separat konfigurieren**, um eigene Rechte
dauerhaft zu speichern. **Rechte für Rückmeldungen von der Galerie übernehmen**
aktiviert die Vererbung wieder. **Linkrechte** und **Navigationseinstellungen**
lassen sich unabhängig davon übernehmen oder separat speichern. Linkrechte
umfassen Fotodownloads, Uploads, Auswahl-Exporte und Metadaten; die Navigation
umfasst Ansichtsmodus und Ordnertiefe. Beim Wechsel zu eigenen Einstellungen
werden die aktuellen Werte kopiert. Änderungen an Titel oder Design erhalten
diese Entscheidungen. Fotodownload-Sperren gelten auch für den nativen
Nextcloud-Share. Startordner und freigegebene Ordner bleiben linkbezogen;
Mehrordnerlinks verwenden eine eigene Ordnernavigation. Beim Hauptlink-Wechsel
werden übernommene Einstellungen des bisherigen Hauptlinks festgeschrieben.
Zusätzliche Links behalten eigene Rechte;
Admin- und Galeriesperren gelten weiterhin für jeden Link.

Neue Galerien zum gemeinsamen Abstimmen starten mit Kundenfeedback,
Sternebewertungen und Auswahl oder Ablehnung. Unter **Einstellungen →
Feedback-Regeln** kannst du die Funktionen einstellen. Solange **Gespeicherte
Auswahlen** an ist, steht **Likes** auf aus: Kunden wählen Fotos aus, statt sie
zu liken. Ein leeres Feld **Höchstzahl Fotos** bedeutet kein Limit. **Gast-Uploads**
haben einen eigenen Teil unter den Feedback-Schaltern. Gesperrte Schalter erklären
den Grund. Die Administration kann **Sternebewertungen und Auswahl oder
Ablehnung durch Kunden** in den Einstellungen von Proofing Gallery freigeben.
Prüfe zusätzlich die Rechte des verwendeten Links unter **Teilen**.
Bestehende Galerien behalten ihre Einstellung; bei Bedarf unter **Einstellungen →
Allgemein → Kundeninteraktion** auf **Mit Feedback** umstellen. CSV-Exporte bieten nur freigegebene Bewertungsspalten an;
Dateilisten funktionieren auch bei gesperrten Kundenbewertungen.


Erzeuge unter **Teilen** einen Link und konfiguriere seine Zielgruppe. Jeder
Link besitzt eigenen Startordner, Ordnertiefe, Sprache, Darstellung, Passwort,
Ablaufdatum, Downloadumfang, Metadaten, Feedbackrechte, Uploadrecht und eine
optionale Mindestbewertung. Die App verwendet native Nextcloud-Freigaben und
kann Instanzregeln nur verschärfen, nie lockern.

Kopiere den Link oder versende eine Einladung über den Nextcloud-Mailserver.
Ein leeres vorhandenes Passwortfeld behält das Passwort; entferne es nur über
die ausdrückliche Aktion. Das Widerrufen eines Links sperrt sofort genau diese
Zielgruppe, ohne andere Links oder Quelldateien anzutasten.

### Zugriffsprotokoll

**Teilen → Zugriffsprotokoll** zeigt, was über die Links der Galerie geschah:
Anmeldungen, Downloads, Exporte, Uploads, Feedback und Widerrufe, jeweils als
eigener Eintrag. Galeriebesuche werden je Link und Stunde gezählt; ein Eintrag
kann also für mehrere Besuche stehen und nennt dann ihre Anzahl. Passwörter und
Link-Tokens werden nie gespeichert.

### Ablauf eines Kundenlinks

Setze unter **Teilen** beim Kundenlink ein Ablaufdatum. Nach dem Ablauf können Kund:innen diesen Link nicht mehr verwenden. Andere Links behalten ihr jeweiliges Ablaufdatum. Die Regeln unter **Automatisierung** steuern den Entzug von Links und das Archivieren der Galerie.

## Abstimmung und Kundenauswahl

Im Abstimmungsmodus können Gäste sich benennen und – sofern freigegeben – Likes,
Bewertungen, Picks, Ablehnungen, Farben, Kommentare, Markierungen und benannte
Auswahlen speichern. Eine Leiste am unteren Rand bietet **Fotos auswählen**;
während der Auswahl zeigt sie Anzahl, Auswahlregeln und Frist, und **Auswahl
abschicken** öffnet ein einziges Formular: eine optionale Nachricht und, wenn der
Gast sich noch nicht benannt hat, Name und optionale E-Mail-Adresse. Die Auswahl
heißt danach „Auswahl von“ und dem Namen des Gastes; im Studio lässt sie sich umbenennen. Ein Nextcloud-Konto
ist nicht nötig. Identität und
Änderungstoken liegen in einer privaten Browsersitzung; gelöschte Website-Daten
beenden den Zugriff auf privates Feedback.

Gäste sehen Kundenbegriffe statt Fotografen-Vokabular:

| Studio | Kundenansicht |
| --- | --- |
| Like | **Gefällt mir** (Herz) – eine persönliche Reaktion, nur in Galerien ohne Auswahl |
| Auswahl | **Fotos auswählen** und **Auswahl abschicken** – Fotos fürs Album |
| Pick / Ablehnen | **Behalten** / **Aussortieren** unter **Ihre private Bewertung** |
| Markierungen (Pins) | **Markierte Stellen**, mit nummerierten **Notizen** |
| Prüfrunde | **Freigaberunde**, **Feedback abschicken**, **Ihr Feedback** |

Im Viewer bietet eine Leiste am unteren Rand die Entscheidungen, die die
Galerie für das geöffnete Foto erlaubt: **Auswählen** (fürs Album, mit Anzahl
und den Grenzen der Freigaberunde), wenn die Galerie eine Auswahl sammelt,
sonst **Gefällt mir**, und bei aktivierter Pick/Ablehnen-Funktion **Behalten**
oder **Aussortieren**. Kunden bekommen nur eine Geste für „das will ich“; eine
Galerie mit Auswahl blendet das Herz deshalb aus. Auf Smartphones
liegt sie in Daumenreichweite über den Miniaturen. Die Tasten **L**, **P** und
**X** setzen Gefällt mir, Auswählen (bzw. Behalten) und Aussortieren;
Screenreader sagen den neuen Zustand an. Farbmarkierungen sind ein Werkzeug
für Fotografen und erscheinen nicht in der Kundenansicht. **Feedback** nennt
das Foto nach seiner Position, etwa **Foto 3 von 8**, sofern die Galerie keine
Dateinamen zeigt.

Eine begonnene Auswahl übersteht ein Neuladen im selben Browser. **Auswahl
fertig** (das X) beendet den Auswahlmodus und behält die gewählten Fotos; die
Leiste bietet dann **Weiter auswählen**. **Auswahl aufheben** (der Papierkorb)
leert sie und bietet einige Sekunden lang **Rückgängig**. Per Tastatur führt
**Zur Auswahl springen**, der erste Link der Seite, direkt zur Leiste. Der Sendedialog zeigt die gewählten Fotos vor dem Absenden.

Die Kundenansicht zeigt nur die eigenen abgeschickten Auswahlen, die das
geöffnete Foto enthalten. Auswahlen anderer Gäste sowie CSV-, Listen- und
Suchexporte bleiben im Studio.

Wenn du bei Nextcloud angemeldet bist, gehört neues Feedback zu deinem Konto.
Frühere Gastkommentare bleiben ihrer ursprünglichen Gastidentität zugeordnet;
die Anmeldung übernimmt sie nicht. Galerie- und Linkregeln gelten weiterhin.
Uploads benötigen weiterhin eine Gastsitzung. Öffne dafür als angemeldeter
Benutzer den Link in einem privaten Browserfenster.

**Feedback** öffnet **Ganzes Foto**, mit den neuesten Beiträgen direkt
unter dem Eingabefeld. **Markierte Stellen** gruppiert Notizen zu einer Stelle in
aufklappbaren Zeilen. Klappe eine Zeile zum Lesen auf oder öffne das Gespräch über dessen
separate Schaltfläche neben dem Punkt. Diese Fenster verdunkeln das Bild nicht.
Jeder Punkt hat ein eigenes Gespräch, auch bei identischen Bildkoordinaten.
In Galerien im Zusammenarbeitsmodus zählen Abzeichen an Bildern aktive
Kommentare. An Ordnern zählen sie unterschiedliche untergeordnete Bilder mit
aktiven Kommentaren. Eine Hervorhebung bedeutet, dass ein Kommentar einer
anderen Person für deine aktuelle Identität ungelesen ist. Zahlen über neun
erscheinen als **9+**. Erst eine sichtbare Nachricht in einer geöffneten
Unterhaltung gilt als gelesen; das Öffnen eines Bildes allein genügt nicht.
Anonyme Besucher sehen Zahlen ohne persönlichen Lesestatus. Aktualisierungen
folgen bestehenden Änderungsereignissen und Seiten- oder Unterhaltungsaktionen.

Antworten bleiben beim Löschen des ursprünglichen Kommentars erhalten; dessen
Text wird durch einen Löschhinweis ersetzt.

Wische im mobilen Viewer über das Foto oder tippe auf eine Miniatur. **Schließen**
führt auch bei einem direkten Fotolink zur Galerieübersicht. In Präsentationsgalerien
mit automatischem Ausblenden verschwinden Werkzeugleiste und Filmstreifen beim
Hineinzoomen. Ein Tipp aufs Foto zeigt beide wieder an und erhält den Bildausschnitt.
Beim Wischen zum nächsten Foto bleiben ausgeblendete Bedienelemente verborgen.

Zoome über die Bedienelemente, das Mausrad oder eine Zwei-Finger-Geste. Am Desktop
kannst du das vergrößerte Bild mit gedrückter linker oder rechter Maustaste
verschieben. Ein Rechtsklick ohne Ziehen öffnet das Browser-Kontextmenü. Punkte
bleiben beim Zoomen und Verschieben an derselben bildrelativen Position.
Auf Touchscreens kannst du nach dem Zoomen mit einem Finger bis zu den
Bildrändern verschieben. Dabei wird kein neuer Punkt gesetzt.

Klicke oder tippe direkt auf ein Bild, um einen nummerierten Punkt zu setzen
und den zugehörigen Kommentar zu schreiben. Wähle für die Tastaturplatzierung
**Stelle markieren**, verschiebe den Punkt mit den Pfeiltasten, drücke
zum Schreiben die Eingabetaste oder brich mit Escape ab. Kommentare ohne Punkt
bleiben unter **Feedback** verfügbar. Im Abstimmungsmodus bleiben die
Bedienelemente sichtbar; automatisches Ausblenden gilt nur für die
Präsentationsansicht. Eine explizite Filmstreifen-Einstellung bleibt wirksam.

Kundenbewertungen bleiben von der Eigentümer-Sichtung getrennt. Berechtigte
Personen können Zusammenfassungen prüfen und eine Übernahme ausdrücklich in
einer Vorschau bestätigen. XMP wird dadurch nie automatisch verändert.

Mit **Als erledigt markieren** wird eine Pin-Unterhaltung beendet, ohne
Nachrichten zu löschen oder Freigaben, Ablehnungen, Bewertungen oder
Prüfentscheidungen zu ändern. Der Pin wird ausgeblendet; die Unterhaltung bleibt
im eingeklappten Bereich **Erledigt** unter den aktiven Pins lesbar.
**Wiederherstellen** zeigt denselben Pin mit seiner ursprünglichen Nummer wieder
an und erlaubt neue Antworten, Änderungen und Löschungen. Galerieinhaber,
Editor-Manager und der ursprüngliche Pin-Autor können diese Aktionen innerhalb
der bestehenden Kommentar- und Sichtbarkeitsregeln verwenden. Inhaber finden sie
auch unter **Kundenergebnisse → Kundenkommentare** im Studio.
Erledigte Unterhaltungen und ihre Antworten zählen nicht zu den aktiven
Kommentaren. Nach dem Wiederherstellen werden sie wieder mitgezählt.

Im Bereich **Fotos** des Studios öffnet ein Bild seine Kommentare und markierten
Stellen neben der großen Ansicht. Inhaber können Pin-Unterhaltungen dort als
erledigt markieren und wiederherstellen; die Nachrichten bleiben schreibgeschützt.
Gespeicherte Sammlungsbilder bieten dieselbe Ansicht, solange Kommentare im
Zusammenarbeitsmodus aktiviert sind. **Mehr laden** zeigt weitere Nachrichten
langer Verläufe. Nach einem Ladefehler lädt **Erneut versuchen** die Nachrichten
erneut, ohne das Bild zu schließen.

## Prüfrunden und Nextcloud-Nachverfolgung

Jeder aktive Kundenlink kann Mindestanzahl, Höchstanzahl und Frist der Galerie
erben oder überschreiben. Gäste dürfen unvollständige Entwürfe speichern; bei
der Abgabe werden die Regeln geprüft und die Auswahl gesperrt. Der Eigentümer
kann freigeben, Änderungen anfordern oder die Freigabe in derselben Runde
erneut öffnen. Dies ist eine
Workflow-Entscheidung, keine elektronische Signatur oder rechtlich fixierte
Momentaufnahme.

Unter **Kundenergebnisse → Prüfrunden** zeigt jede Runde Kunde, Status, Frist und die eingereichten
Fotos (ein Klick zeigt sie groß), nach dem
Einreichen mit **Freigeben** und **Änderungen anfordern**. Weitere Schritte
liegen im ⋯-Menü der Runde: Sind die jeweiligen Apps verfügbar, lässt sich die
Frist in einen beschreibbaren Nextcloud-Kalender übernehmen, die Prüfung als
Deck-Karte anlegen und ein privater Talk-Raum öffnen. Kalender sowie
Deck-Board und -Stapel wählst du einmal unter **Einstellungen → Integrationen
→ Nachverfolgung von Prüfrunden**; dieser Browser merkt sich die Auswahl.
**Galerie als abgeschlossen markieren** ist die Hauptaktion oben im
Prüfungs-Tab. Die Ressourcen verwenden die Rechte des aktuellen
Benutzers; Proofing Gallery speichert weder Zugangsdaten noch den öffentlichen
Link-Token. Context Agent bietet experimentell ausschließlich lesende
Werkzeuge zum Auflisten von Galerien, für Details und Veröffentlichungsreife
sowie zur Suche nach Dateinamen. Veröffentlichung und Eigentümerentscheidungen
bleiben in der Oberfläche von Proofing Gallery.

## Downloads und Gast-Uploads

Abhängig von der Linkregel gibt es **keine Downloads**, einzelne Dateien, ein
ZIP gespeicherter Auswahlen oder die komplette Galerie. Die komplette Galerie
schließt Einzel- und Auswahl-Downloads ein. Für einzelne Dateien und
Auswahl-ZIPs stehen das Original oder metadatenfreie JPEGs mit 2048 px oder
1600 px bereit (**Für Bildschirme**), optional mit dem Galerie-Wasserzeichen;
kleinere Bilder werden nie hochskaliert. Auf dem Handy beginnt das
Download-Fenster mit der großen Bildschirmgröße; die komplette Galerie kommt
immer als Originaldateien und zeigt vor dem Download Dateianzahl und Größe. Ein
Kontaktbogen enthält Vorschauen, keine Originale.
Administrationslimits begrenzen Dateianzahl und Auslieferungsgröße.

Bei Event-Auslieferungen gilt die Regel für die gesamte Welle. Jeder Empfänger
bleibt trotzdem auf seinen Ordnerumfang beschränkt; eine spätere großzügigere
Welle erweitert bereits veröffentlichte Links nicht.

Gast-Uploads sind fortsetzbar und landen zunächst in einem privaten
Prüfeingang. Eigentümer oder berechtigte Manager nehmen sie unter konfliktfreien
Dateinamen an oder lehnen sie ab. Vor Annahme erscheinen sie nicht öffentlich.

## Metadaten und XMP

Ordnergalerien können begrenzte EXIF-/IPTC-Felder indexieren. Eigentümer filtern
nach Datum, Kamera, Objektiv, Stichwort oder Bewertung und bearbeiten
Beschreibungen in einem Adobe-kompatiblen `<Basisname>.xmp`-Sidecar. Das
Original bleibt unverändert.

Öffentliche Metadaten sind zunächst ausgeschaltet. Freigegeben werden können
ausgewählte Felder wie Datum, Kamera, Objektiv, Belichtung, Titel oder Copyright.
GPS, private Stichwörter, Eigentümerbewertungen und Workflow-Label bleiben privat.

## Manager, Archiv und Wiederherstellung

Eigentümer vergeben abgestufte Rollen an Nextcloud-Benutzer oder Gruppen.
Betrachter sehen Übersicht und Aktivität, Bearbeiter ändern erlaubte
Galerieeinstellungen und Manager auf Eigentümerebene veröffentlichen,
widerrufen, verwalten Zugriffe, archivieren und stellen wieder her. Diese Rollen
gewähren keinen Zugriff auf andere Dateien des Eigentümers.

Archivieren stoppt die Auslieferung, löscht aber weder Quelle noch Feedback.
Stelle die Galerie über **Archiv** wieder her. Fehlt ein Quellordner, wähle einen
eigenen Ersatzordner; der Server prüft ihn, bevor Link und Historie weiterlaufen.

### Galerie endgültig löschen

Nur die Eigentümerin oder der Eigentümer kann eine archivierte Galerie endgültig
löschen. Öffne im **Archiv** die Aktionen der Galerie und wähle **Endgültig
löschen…**; derselbe Dialog öffnet sich auch unter **Datenschutz** in der
Galerie. Wähle den Zeitpunkt:

- **In 30 Tagen** behält die Galerie bis dahin im Archiv; ihre Karte zeigt das
  Datum. Solange die Löschung noch nicht begonnen hat, wähle in den Aktionen der
  Galerie oder unter **Datenschutz** **Löschung abbrechen**.
- **Jetzt** löscht sofort und lässt sich nicht abbrechen. Große Galerien werden
  innerhalb weniger Minuten im Hintergrund fertig gelöscht.

Gelöscht werden Kundenfeedback, Auswahlen, Links, Upload-Einträge und die
zwischengespeicherten Vorschauen der Galerie. Die Originalfotos und -videos
bleiben in Nextcloud, außer du wählst **Auch den Ordner … in den
Nextcloud-Papierkorb verschieben**. Der Ordner lässt sich dann aus dem
Papierkorb wiederherstellen, bis Nextcloud ihn leert. Die Option steht nur für
einen eigenen Ordner bereit, den keine andere Galerie oder Sammlung nutzt, und
nur bei aktiviertem Nextcloud-Papierkorb; andernfalls nennt der Dialog den
Grund. Für sofortiges Löschen oder das Löschen des Ordners tippst du zur
Bestätigung den Galerietitel ein.

Um mehrere Galerien auf einmal zu löschen, wähle sie im **Archiv** aus und
klicke in der Auswahlleiste auf **Endgültig löschen…**. Die Auswahl gilt für
alle; Ordner wandern nur dort in den Papierkorb, wo das erlaubt ist, und zur
Bestätigung tippst du die Anzahl der Galerien ein.

## Datenschutz und Fehlerbehebung

Nach der Identifikation für die Zusammenarbeit können Gäste mit **Meine Daten
exportieren** ihre eigenen Bewertungsdaten herunterladen oder sie mit **Meine
Daten löschen** entfernen und die Gastsitzung beenden. Eigentümer können
vollständige App-Datensätze exportieren und archivierte Galerien endgültig
löschen, siehe [Galerie endgültig löschen](#galerie-endgültig-löschen).

### Galeriedaten exportieren

Öffne eine archivierte Galerie und wähle unter **Datenschutz** **Galeriedaten exportieren**. Die Datei ist maschinenlesbar (NDJSON). Die Datei enthält etwa Kundenfeedback und Datensätze zu Freigaben, Auslieferungen und Uploads. Die Originalfotos und -videos bleiben in Nextcloud. Eine geplante Löschung kannst du innerhalb der angezeigten Frist abbrechen.

### Zugriffsprobleme beheben

Ist ein Link möglicherweise bekannt geworden, widerrufe ihn zuerst und erzeuge
einen neuen. Versende Passwort und Link nicht im selben Kanal. Sicherheitsfehler
gehören in die private Sicherheitsmeldung des GitHub-Repositories, nicht in ein
öffentliches Issue.

Fehlen Inhalte, prüfe Quelle und Leserecht, Startordner, Bewertungs-/Typfilter
und den Abschluss der Hintergrundaufträge. Die Administration kann den
Systemstatus untersuchen, ohne Gastzugänge oder private Pfade offenzulegen.
