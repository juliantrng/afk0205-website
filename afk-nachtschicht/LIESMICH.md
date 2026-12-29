# AFK Nachtschicht – Theme 1.3.2

Dunkles Theme für die Website des Abschnittsfeuerwehrkommandos Millstatt – Radenthein
(Designrichtung „A – Nachtschicht“). Arbeitet mit dem Plugin **AFK Core** zusammen.
Kein Elementor, kein Filter-Plugin nötig. Schriften (Oswald, Source Sans 3) sind lokal
eingebunden – keine Verbindung zu Google.

## Installation (zuerst auf Staging!)

1. **AFK Core** (ab 0.4.0) und **Advanced Custom Fields** müssen aktiv sein.
2. Design → Themes → **Installieren** → **Theme hochladen** → `afk-nachtschicht.zip` → Installieren → **Aktivieren**.
3. Einstellungen → **Permalinks** einmal speichern.
4. Werkzeuge → (Plugin) **Regenerate Thumbnails** einmal laufen lassen, damit für alte Beiträge
   die neuen Bildgrößen erzeugt werden (große Titelbilder, Kacheln). Ohne das funktioniert es auch,
   die Seiten laden dann aber größere Bilder.

Das bisherige Theme (Hestia) bleibt installiert – zurückschalten geht jederzeit unter Design → Themes.

## Neu in 1.10.5

- Fußzeile: Trennlinie unten bündig, Abstand bei den Social-Knöpfen.

## Neu in 1.10.4

- Update-Prüfung: Updates von wordpress.org-Plugins werden wieder angezeigt (Fehler im Updater behoben).

## Neu in 1.10.3

- Startseite: Feuerwehr-Karten wieder ohne Bild (gleich hoch, 4 Spalten, roter Rand links).
- Fußzeile neu: größeres Logo, verständlicher Text, E-Mail als Kontaktfeld, Menü in „Abschnitt · Service · Rechtliches“ aufgeteilt, Notrufnummern rechts unten.

## Neu in 1.10.2

- Startseite: Feuerwehr-Karten neu – großes Foto oben, Name darunter, 4 Spalten (Tablet 3, Handy 2); ohne Titelbild das Logo mittig.

## Neu in 1.10.1

- Große Kachel: Foto füllt die ganze Höhe, kein Leerraum unter dem Text.

## Neu in 1.10.0

- Berichtskacheln: Bild oben, Text darunter (keine Textfläche mehr auf dem Foto); im hellen Design helle Karten.
- Berichtstitel (Kacheln, Titelbild, Suche, Termine) in normaler Groß-/Kleinschreibung; Seiten- und Abschnittstitel bleiben in Großbuchstaben.
- Titelbild auf Handy und Tablet: Foto oben, Textkasten darunter.
- Hinweisband am Handy höchstens zwei Zeilen, Link als Pfeil.
- Feuerwehr-Karten auf der Startseite mit Titelbild der Wehr.
- Zahlenblock: Sobald eine Jahresbilanz auf der Startseite freigegeben ist, zeigt er Feuerwehren, Mitglieder, Alarmierungen und Einsatzstunden des Jahres mit Link zur Bilanz (statt eines zweiten Blocks).
- Fußzeile: Facebook/Instagram/Telegram des Abschnitts (Customizer → AFK Einstellungen); am Handy Links zweispaltig.

## Neu in 1.9.1

- Kleine Links (Brotkrumen, Quellenangaben, Kartenlink, Termintitel) mit mindestens 24 px Klickfläche; Textfeld auf Kacheln deckender; E-Mail in der Fußzeile unterstrichen wie die anderen Links.

## Neu in 1.9.0

- Vorschau- und Titelbilder: Feld „Wichtiger Bildbereich“ in der Mediathek (oben, Mitte, unten, links, rechts, ganzes Bild). Ohne Angabe bleibt das obere Drittel sichtbar. Hochformat-Bilder werden in Kacheln, Titelbildern und auf Seiten ganz gezeigt, der Rand mit einer unscharfen Kopie gefüllt. Kacheln nutzen ungeschnittene Bildgrößen.

## Neu in 1.8.3

- Barrierefreiheit: Fotos im Beitragstext ohne Bildbeschreibung bekommen automatisch eine (Alternativtext aus der Mediathek, sonst Bildunterschrift, sonst „Foto zum Bericht „Titel“ (Bild n)“). Links im Fließtext und in der Fußzeile sind unterstrichen.

## Neu in 1.8.2

- Helles oder dunkles Design richtet sich ohne eigene Wahl nach der Einstellung des Geräts (auch beim Umstellen während des Besuchs). Ein Klick auf Sonne/Mond merkt sich die eigene Wahl.

## Neu in 1.8.1

- Titelbild auf Seiten im Format 21:9 (höchstens 42 % der Bildschirmhöhe), doppelte Linie im Handy-Menü entfernt.

## Neu in 1.8.0

- Seiten, Termine, Alarmierungen und Termin-Detail mit Seitenleiste: Links im selben Menübereich, Notrufnummern, „Werde Teil davon“. Kein leerer Platz mehr rechts.
- Große Bilder: Titelbild und erstes Bild einer Seite höchstens halbe Bildschirmhöhe (zugeschnitten), Bilder in Berichten höchstens 78 % der Bildschirmhöhe – der Text darunter bleibt sichtbar.
- Helles Design zum Umschalten (Sonne/Mond im Kopf, am Handy im Menü); die Wahl wird im Browser gemerkt. Kopf, Fuß, rote Bänder und Bildkacheln bleiben dunkel.
- Fahrzeug-Seitenvorlage wieder entfernt.

## Neu in 1.7.1

- Fahrzeuge: Art beim einzelnen Fahrzeug in der Einzahl.

## Neu in 1.7.0

- Seitenvorlage „Fahrzeuge“: alle Fahrzeuge aus den Feuerwehr-Profilen als Karten je Feuerwehr, Filter nach Art (Löschfahrzeuge, Rüst- und Sonderfahrzeuge, Mannschaft und Kommando, Anhänger und Boote), Erklärung der Abkürzungen.
- Lightbox: öffnet jetzt alle Fotos in Berichten – auch Bilder ohne Link und Bilder mit Link auf die Anhangseite. Echte Links und kleine Symbole bleiben unverändert.

## Neu in 1.6.0

- Jahresbilanz: Seitenvorlage „Jahresbilanz“ (Kennzahlen mit Vorjahresvergleich, Einsatzarten, Alarmierungen je Feuerwehr, Jahreswahl) und Kasten „Ein Jahr im Abschnitt“ auf der Startseite. Daten aus AFK Core 0.15.0.

## Neu in 1.5.0

- Hauptmenü mit Untermenüs (eine Ebene): am PC Aufklapper beim Darüberfahren/Antippen bzw. über den Pfeil-Knopf, am Handy aufklappbare Abschnitte. Esc und Klick daneben schließen.
- Fußzeile: Links größer, weiß und unterstrichen.

## Neu in 1.4.11

- Feuerwehr-Profil ohne Block „Letzte Alarmierungen“ (bleiben auf Startseite und Seite Alarmierungen).

## Neu in 1.4.10

- Kartenlinks bei Terminen und Rüsthäusern öffnen Google Maps (nur Link, keine Einbettung).

## Neu in 1.4.9

- Termine: Auswahl „Feuerwehr“ entfernt, nur noch Kommende/Vergangene.

## Neu in 1.4.8

- Feuerwehr-Profil: Rüsthaus-Adresse sauber in zwei Zeilen (Straße / PLZ Ort) mit Link „Auf der Karte zeigen“ (OpenStreetMap, nur Link, keine Einbettung).
- Feuerwehren-Übersicht: keine Berichtsanzahl mehr auf den Karten.

## Neu in 1.4.7

- Fehlerseite: Schnelllinks (Startseite, Alle Berichte, Feuerwehren, Termine, Kontakt), Tab-Titel „Seite nicht gefunden“.
- Suche: passende Feuerwehr-Profile werden über den Treffern als Link angezeigt (z. B. „Kaning“).

## Neu in 1.4.6

- Personen-Karten auch mit dem inneren Gruppen-Container klassischer Themes im Raster.

## Neu in 1.4.5

- Personen-Karten: Gruppenblock mit Klasse `people`, darin Gruppen mit Klasse `person`; Absätze mit `person__fn` (Funktion), `person__name`, `person__ff`, `person__kontakt`. Erstes Bild in der Karte wird hochkant zugeschnitten.
- Umleitungen (301): `/service/` → Downloads, `/archiv/` → Alle Berichte. Unterseiten von Service bleiben erreichbar.

## Neu in 1.4.4

- Kästen (`.box`, z. B. Gruppenblock mit Klasse „box“) ohne zusätzlichen Abstand oben und unten.

## Neu in 1.4.3

- Fußzeile: Link „Feuerwehrjugend“ unter „Abschnitt“, sobald die Seite /feuerwehrjugend/ veröffentlicht ist.

## Neu in 1.4.2

- Kopfzeile am Handy (bis 420 px): Logo darf schrumpfen, Menüknopf hält wieder den Seitenrand ein; Menüknopf zeigt im offenen Zustand ein ×.
- Kacheln: Textkasten fast deckend, damit Plakate und Schrift im Bild nicht mehr durchscheinen.
- Titelbilder sitzen etwas höher (Köpfe statt Bäuche).
- Feuerwehr-Wechsler schiebt die aktive Wehr in den sichtbaren Bereich.
- Kleinste Schrift (Gemeinde auf den Wehr-Karten, „Jetzt aktuell“) von 11 auf 12 px.
- Barrierefreiheit: verlinkte Fotos ohne Alternativtext bekommen „Foto in voller Größe öffnen“ als Namen; Feuerwehr-Profile ohne „Feuerwehr:“ im Browser-Tab.

## Neu in 1.4.1

- Lightbox liegt jetzt über allem – auch über Cookie-Banner und WordPress-Werkzeugleiste.

## Neu in 1.4.0

- **Eigene Lightbox** für Fotos in Berichten (ersetzt „Lightbox mit PhotoSwipe“): alle Fotos eines Berichts in einer Reihe, Zähler, Bildunterschrift, Pfeile, Tastatur (← → Esc), Wischen am Handy, nach unten wischen schließt. Ohne fremde Dateien.
- **Anmeldeseite** im Stil der Website (ersetzt LoginPress): dunkel, Logo, rote Kante, rote Schaltfläche; Logo führt zur Website.

## Neu in 1.3.4

- Kennzahl auf der Startseite: „Berichte seit …“ (ganzes Archiv) statt „Berichte im Jahr …“, solange keine Mitgliederzahlen eingetragen sind.

## Neu in 1.3.3

- Aufmacher auf der Startseite kompakter: kleinere Überschrift, schmalerer Kasten, Anrisstext höchstens drei Zeilen.

## Neu in 1.3.2

- Rote Leiste: „Letzte Einsätze im Abschnitt“ statt „Alarmierungen“, Link „Alle Einsätze“.

## Neu in 1.3.1

- Update-Anzeige robuster (wie AFK Core 0.7.1).

## Neu in 1.3.0

- **Termine** im Design der Website (braucht AFK Core 0.7): Seitenvorlage „Termine“ mit Monatsübersicht, Filter nach Feuerwehr, vergangene Termine und Kalender-Abo; eigene Seite je Termin mit „In den Kalender“; nächste Termine auf der Startseite und auf den Feuerwehr-Seiten.
- Termine in der Suche.

## Neu in 1.2.5

- Feuerwehren-Übersicht: „12 Feuerwehren“ statt „12 Freiwillige Feuerwehren“ (die Betriebsfeuerwehr zählt mit).

## Neu in 1.2.4

- Rote Leiste bei mittlerer Breite (Tablet, schmales Fenster): Alarmierungen in voller Breite unter der Überschrift, nichts mehr abgeschnitten.

## Neu in 1.2.3

- Behoben: Direkt nach einem Update konnte „Aktualisiere auf“ dieselbe Version erneut anzeigen.

## Neu in 1.2.2

- Update-Prüfung zuverlässiger (Ausweichweg über den Release-Feed von GitHub).

## Neu in 1.2.1

- Rote Leiste: Quellenangabe „Quelle: KLFV“ mit Link neben „Alle Alarmierungen“.

## Neu in 1.2.0

- **Automatische Updates**: neue Versionen erscheinen im Dashboard unter Aktualisierungen („Jetzt aktualisieren“). Details im LIESMICH von AFK Core.

## Neu in 1.1.4

- Handy: Kategorie-Filter als 2×2-Raster statt seitlich scrollen.

## Neu in 1.1.3

- Logo in der Kopfzeile größer (PC 68 px, Handy 44–52 px hoch).
- Rote Leiste: Uhrzeit, Ereignis und Feuerwehren je in eigener Zeile, Trennstriche zwischen den Alarmierungen – keine abgeschnittenen Wörter mehr.

## Neu in 1.1.2

- Startseite: Hat der neueste Bericht kein Foto, bekommt der neueste Bericht mit Foto die große Kachel.
- Kennzahlen: Solange keine Mitgliederzahlen eingetragen sind, zeigt die dritte Zahl die Berichte des laufenden Jahres.

## Neu in 1.1.0

- Einheitliche Abstände auf allen Seiten, überarbeitete Handy-Ansicht (Kennzahlen nebeneinander,
  Feuerwehren zweispaltig, Kategorie-Filter seitlich wischbar, Notruf-Knopf zeigt immer „122“)
- Rote Leiste zeigt die **KLFV-Alarmierungen** (wenn in AFK Core eingerichtet), sonst die letzten Einsatzberichte
- Feuerwehr-Seite: „Letzte Alarmierungen“ und Gründungsjahr
- Neue Seitenvorlagen **Feuerwehren-Übersicht** und **Alarmierungen**
- Neu gestaltet: Übersichten, Seiten, Suche (findet jetzt auch Seiten und Tipps), 404
- Teilen-Knopf (Handy: Teilen-Dialog, PC: Link kopieren) und WhatsApp-Link, ohne Fremd-Skripte
- Vorschaubild/-text beim Teilen auf Facebook & WhatsApp (entfällt automatisch, wenn Yoast,
  Rank Math, SEOPress oder AIOSEO aktiv ist)
- Druckansicht für Berichte, dunkle Farben für The Events Calendar

## Seiten anlegen

| Seite | Vorlage (rechts im Editor unter „Vorlage“) |
|---|---|
| Feuerwehren | **Feuerwehren-Übersicht** – Text im Editor erscheint oberhalb der Karten |
| Alarmierungen | **Alarmierungen** – braucht AFK Core → Einstellungen → Alarmierungen |
| Mitglied werden | Standard; Adresse im Customizer bei „Link Werde Teil davon“ eintragen |

Sobald die Seite „Feuerwehren“ existiert, zeigen Menü, Startseite und Mitmachen-Knopf automatisch dorthin.

## Einrichten

**Menüs** (Design → Menüs)
- Neues Menü anlegen, Position **Hauptmenü**. Vorschlag: Aktuelles (Link `/#aktuelles`),
  Einsätze (Kategorie), Feuerwehren (Seite „Feuerwehren“), Alarmierungen, Termine, Mitmachen (`/#mitmachen`).
  Untermenüs werden nicht angezeigt – das Menü bleibt bewusst flach.
- Zweites Menü für die Position **Fußzeile**: Impressum, Datenschutz, Kontakt, Intern, Telegram.
- Solange kein Menü zugewiesen ist, zeigt das Theme automatisch sinnvolle Einträge.

**AFK Einstellungen** (Design → Customizer → „AFK Einstellungen“)
- Mitglieder im Abschnitt (Kennzahl auf der Startseite) – leer = Summe aus den Feuerwehr-Profilen;
  ist auch die leer, wird die Kennzahl ausgeblendet.
- Link „Werde Teil davon“, Telegram-Kanal, Kontakt-E-Mail.
- Vorschaubild beim Teilen (für Seiten ohne eigenes Bild, Querformat ca. 1200 × 630).
- Kategorie-Slugs: voreingestellt `einsaetze`, `uebungen`, `allgemein`, Übersicht `news`
  (so heißen sie auf der aktuellen Website). Nur ändern, wenn sich das ändert.
- Bereich „Sicher durchs Jahr“ ein/aus.

**Logo**: Das weiße AFK-Logo ist eingebaut. Ein anderes kann unter Customizer → Website-Informationen
→ Logo hochgeladen werden (für den dunklen Hintergrund die weiße Version verwenden).

## Was wo erscheint

| Bereich | Woher |
|---|---|
| Hinweisband ganz oben | Menü „Hinweisband“ (AFK Core) |
| Großer Bericht oben (Aufmacher) | Häkchen „Oben auf der Startseite“ beim Bericht, sonst der neueste |
| Rote Leiste | die 3 letzten KLFV-Alarmierungen (AFK Core), sonst die 3 neuesten Einsatzberichte |
| Kennzahlen | Anzahl Feuerwehren/Gemeinden aus der Taxonomie, Mitglieder aus dem Customizer |
| Kacheln „Aus dem Abschnitt“ | die 9 neuesten Beiträge (ohne Aufmacher), Filter nach Kategorie, Feuerwehr, Jahr |
| 12 Feuerwehren | Taxonomie „Feuerwehr“ (AFK Core) |
| Termine | nur wenn das Plugin **The Events Calendar** aktiv ist und es kommende Termine gibt |
| Sicher durchs Jahr | Sicherheitstipps (AFK Core), aktuelle zuerst |
| Bericht: Titelbild | Beitragsbild; Anrisstext = Textauszug des Beitrags |
| Bericht: Bericht/Fotos | Felder „Bericht verfasst von“ und „Bildquelle“ (sonst WordPress-Autor) |
| Bericht: beteiligte Feuerwehren | angehakte Feuerwehren + Feld „Weitere beteiligte Kräfte“ |
| Bericht: „Mehr von der FF …“ | die Wehr aus der Bildquelle bzw. Funktion des Verfassers, sonst die erste |
| Feuerwehr-Seite | Profilfelder der Wehr (Beiträge → Feuerwehren → bearbeiten) + alle ihre Berichte |

**Bilder im Bericht:** Galerien aus dem Editor (Block „Galerie“ oder alter `[gallery]`-Shortcode)
werden automatisch als 3er-Raster dargestellt (am Handy 2er).

## Filter-Adressen

Die Filter funktionieren auch als Link, z. B. zum Teilen:
- `/?kat=einsatz&ff=ff-millstatt&jahr=2026#aktuelles` (Startseite)
- `/category/news/?ff=ff-kaning` (Übersicht)
- `/feuerwehr/ff-millstatt/?kat=uebung` (Feuerwehr-Seite)

`kat` = `einsatz`, `uebung` oder `allgemein`; `ff` = Slug der Feuerwehr; `jahr` = Jahreszahl.

## Dateien

- `style.css` – gesamtes Aussehen, Farben oben als Variablen (`--c-red`, `--c-yellow` …)
- `front-page.php` Startseite · `single.php` Bericht · `taxonomy-feuerwehr.php` Feuerwehr-Seite
- `archive.php` Übersichten · `page.php` Seiten · `search.php` Suche · `404.php`
- `page-feuerwehren.php`, `page-alarmierungen.php` Seitenvorlagen
- `inc/` Hilfsfunktionen, Customizer, Filter-Logik · `assets/` Schriften, Logo, Skript

Schriften: Oswald und Source Sans 3, SIL Open Font License (Lizenztexte in `assets/fonts/`).
