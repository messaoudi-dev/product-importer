# Produktdaten-Importer

[![Tests](https://github.com/messaoudi-dev/product-importer/actions/workflows/tests.yml/badge.svg)](https://github.com/messaoudi-dev/product-importer/actions/workflows/tests.yml)

Importiert Produktdaten aus CSV-Dateien nach MySQL. Gedacht für
Lieferantenlisten und Migrationen aus Altsystemen, also für Dateien,
die nie ganz sauber sind.

**Der tragende Grundsatz: Eine fehlerhafte Zeile bricht den Import
nicht ab.** Sie wird abgelehnt, protokolliert und benannt, der Rest
läuft weiter. Daraus folgt fast alles andere in diesem Projekt.

## Was er kann

- CSV einlesen mit UTF-8, Windows-1252 oder ISO-8859-1, BOM wird erkannt
- Kopfzeile prüfen: fehlt eine Pflichtspalte, ist die Datei kaputt und
  nicht die Zeile
- Jede Zeile Feld für Feld prüfen, deutsche Preisformate inklusive
- Gültige Zeilen schreiben, doppelte SKUs erkennen, Kategorien anlegen
- Falsche EAN-Prüfziffern bemängeln, ohne die Zeile wegzuwerfen
- Jeden Lauf mit Zahlen festhalten, die aufgehen müssen
- Sofort ausführen oder über eine Warteschlange

## Was er bewusst nicht kann

Diese Liste gehört dazu. Ein Werkzeug, das seine Grenzen nicht nennt,
verleitet dazu, sich auf etwas zu verlassen, das es nicht leistet.

- **Kein Frontend, keine Benutzerverwaltung, keine Shop-Anbindung.**
  Der Importer ist ein Artisan-Befehl.
- **Die Blockgröße darf 1.023 nicht überschreiten.** Die Fehler- und
  Warnungseinträge eines Blocks gehen mit einem einzigen `insert` an
  MySQL, und das erlaubt höchstens 65.535 Platzhalter.
- **Ab etwa 800.000 Zeilen wird das Zeitlimit des Jobs eng** (siehe
  Leistung).
- **Die EAN-Prüfziffer findet nicht jeden Zahlendreher.** Zwei
  vertauschte Ziffern im Abstand von zwei Stellen haben dasselbe
  Gewicht und werden nie erkannt. Unterscheiden sich zwei vertauschte
  Nachbarziffern um genau 5, etwa 3 und 8, ändert sich die Prüfsumme
  ebenfalls nicht.
- **Keine Liste echter ISO-Währungscodes.** Geprüft wird nur das
  Format aus drei Buchstaben.

## Beispiel

Eine Datei läuft durch und lehnt dabei Zeilen ab, Rückgabewert 0:

```
$ php artisan products:import tests/fixtures/products_invalid_rows.csv

   WARN  Import run #9 completed with 3 failed rows.

  File ...... C:\Users\User\IdeaProjects\product-importer\tests/fixtures/products_invalid_rows.csv
  Total rows ................................................................................... 6
  Imported ..................................................................................... 3
  Failed ....................................................................................... 3
  Overwritten .................................................................................. 0
  Warnings ..................................................................................... 0

+------+-------+-------+-------------------------------------------------+
| Line | Level | Field | Message                                         |
+------+-------+-------+-------------------------------------------------+
| 3    | error | price | The price is required.                          |
| 5    | error | stock | The stock must be a whole number of at least 0. |
| 6    | error | ean   | The EAN must consist of exactly 13 digits.      |
+------+-------+-------+-------------------------------------------------+
```

Eine Datei mit fehlender Pflichtspalte, Rückgabewert 1:

```
$ php artisan products:import tests/fixtures/products_missing_columns.csv

   ERROR  Import run #10 failed.

  File ... C:\Users\User\IdeaProjects\product-importer\tests/fixtures/products_missing_columns.csv
  Total rows ................................................................................... 0
  Imported ..................................................................................... 0
  Failed ....................................................................................... 0
  Overwritten .................................................................................. 0
  Warnings ..................................................................................... 0

+------+-------+-------+---------------------------------------------+
| Line | Level | Field | Message                                     |
+------+-------+-------+---------------------------------------------+
| 0    | error |       | Required columns are missing: price, stock. |
+------+-------+-------+---------------------------------------------+
```

Zeile 0 heißt: das Problem liegt bei der Datei, nicht bei einer Zeile.
Die Zusammenfassung zeigt höchstens 10 Einträge, Fehler vor Warnungen,
und nennt am Ende die Zahl der übrigen.

Weitere Aufrufe:

```
php artisan products:import datei.csv --encoding=windows-1252
php artisan products:import datei.csv --queue
```

## Lokal starten

Voraussetzungen: PHP 8.4 mit `intl`, `mbstring` und `pdo_mysql`,
Composer, MySQL 8.

**Tests laufen lassen:**

```
git clone https://github.com/messaoudi-dev/product-importer.git
cd product-importer
composer install
cp .env.example .env
```

Dann eine leere Datenbank `product_importer_test` anlegen (der Name
steht fest in `phpunit.xml`) und in der `.env` `DB_HOST`, `DB_PORT`,
`DB_USERNAME` und `DB_PASSWORD` anpassen. Danach:

```
php artisan test
```

Die Tabellen legt der Testlauf selbst an, ein `php artisan migrate` ist
dafür nicht nötig.

Das Kopieren der `.env.example` ist nicht nur wegen der Zugangsdaten
nötig: ohne sie gilt Laravels Standard `retry_after = 90`, und dann
wird ein Test rot, nämlich der, der `retry_after` gegen den Timeout
des Jobs prüft.

**Einen echten Import ausführen:** zusätzlich eine Datenbank
`product_importer` anlegen, dann `php artisan key:generate` und
`php artisan migrate`.

## Datenmodell

| Tabelle | Inhalt |
|---|---|
| `products` | SKU (eindeutig), Name, Preis in Cent, Bestand, EAN, Kategorie |
| `categories` | Name und Slug (eindeutig) |
| `import_runs` | ein Lauf: Datei, Status, fünf Zähler, Start und Ende |
| `import_errors` | ein Eintrag je Problem: Zeile, Feld, Wert, Stufe, Meldung |

Die Zähler müssen aufgehen:
`total_rows = imported_rows + failed_rows + overwritten_rows`. Alle vier
zählen Zeilen. `warning_count` zählt Einträge und steht deshalb
bewusst außerhalb der Gleichung.

## Entscheidungen und Begründungen

**Preise als Ganzzahl in Cent.** `(int)(19.99 * 100)` ergibt 1998, weil
19,99 als Gleitkommazahl nicht exakt darstellbar ist. Umgerechnet wird
mit `round()`, und die Obergrenze wird **vor** der Umwandlung geprüft:
danach wäre es zu spät, weil PHP beim Cast eines zu großen Werts
modulo 2^64 rechnet und dabei auch exakt 0 herauskommen kann.

**Eine Transaktion je Block von 500 Zeilen, nicht eine für die ganze
Datei.** Bricht der Lauf ab, wird nur der laufende Block zurückgenommen.
Früher übernommene Blöcke bleiben, und die gespeicherten Zähler
gehören genau zu ihnen. Der Eintrag mit dem Grund wird nach dem
Rollback geschrieben, sonst nähme der Rollback ihn mit, und der Lauf
stände auf `failed`, ohne dass irgendwo steht warum.

**Bei doppelten SKUs gewinnt die letzte gültige Zeile, und jede
Überschreibung erzeugt eine Warnung mit beiden Zeilennummern.** Das ist
dasselbe Ergebnis wie beim zweimaligen Import derselben Datei, der
Importer bleibt also wiederholbar. Still zu überschreiben würde ein
Datenqualitätsproblem verstecken.

**`products.sku` hat die Sortierung `utf8mb4_bin`.** Sonst wären
`sku-1001` und `SKU-1001` für MySQL dasselbe Produkt, für die
Dublettenerkennung in PHP aber zwei. MySQL würde still überschreiben,
und die Zähler würden lügen.

**Fehler oder Warnung, und wie oft.** Die Frage lautet: ist der
Sachverhalt eine Eigenschaft der **Datei** oder der **Zeile**? Eine
unbekannte Spalte und eine abweichende Kategorieschreibweise gehören
zur Datei, also gibt es eine Warnung je Lauf. Eine Dublette und eine
falsche EAN-Prüfziffer gehören zur Zeile, also eine je Vorkommen.
Tausend gleiche Warnungen sind nicht tausend Informationen.

**Eine falsche EAN-Prüfziffer ist eine Warnung, kein Fehler.** Die
Zeile wird importiert und die EAN unverändert gespeichert. Damit sind
die Warnungen die Liste der EANs, die beim Lieferanten nachzufragen
sind; mit `null` ginge der Wert verloren.

**Die Meldung nennt die richtige Prüfziffer nicht.** Die Prüfziffer
zeigt nur, *dass* eine der 13 Ziffern falsch ist, nicht *welche*. Ein
"expected 1" verleitet dazu, die letzte Ziffer zu ändern; lag der
Tippfehler in Ziffer 5, entsteht so eine EAN, die gültig aussieht und
zu einem fremden Produkt gehört.

**Der Validierer liefert ausschließlich Fehler, nie Warnungen.** Eine
Klasse, eine Art von Ausgabe. Alles, was nur bemängelt wird, entsteht
deshalb im Importer: die Prüfziffer, die Dubletten, die Kategorien.

**Der Artisan-Befehl legt den Lauf an, nicht der Queue-Job.** Dadurch
ist der Lauf sofort als `pending` sichtbar, Lauf und Datei können nicht
auseinanderfallen, und ein Lauf, der `pending` bleibt, zeigt, dass kein
Worker läuft.

**`DB_QUEUE_RETRY_AFTER` muss größer sein als der Timeout des Jobs.**
Sonst gibt die Warteschlange den Job erneut aus, während der erste
Worker noch läuft, und derselbe Import läuft doppelt. Laravels
Standard sind 90 Sekunden, der Timeout hier 1800. Diese Beziehung hat
einen eigenen Test.

## Leistung

Gemessen mit `benchmark/measure-import.php`, lokal, PHP 8.4.27,
MySQL 8.0.41, auf einem Arbeitsrechner:

| Zeilen | Lauf | Laufzeit | je Zeile | Spitzenspeicher |
|---|---|---|---|---|
| 10.000 | erstes Einfügen | 19,1 s | 1,9 ms | 36 MB |
| 10.000 | Wiederholung | 13,1 s | 1,3 ms | 36 MB |
| 50.000 | erstes Einfügen | 126,2 s | 2,5 ms | 42 MB |
| 50.000 | Wiederholung | 60,7 s | 1,2 ms | 42 MB |
| 100.000 | erstes Einfügen | 213,2 s | 2,1 ms | 46 MB |
| 100.000 | Wiederholung | 134,2 s | 1,3 ms | 48 MB |

**Die Zeit wächst linear.** Zehnmal so viele Zeilen kosten zehn- bis
elfmal so viel Zeit, nicht hundertmal.

**Der Speicher wächst um etwa 120 Bytes je Zeile.** Das ist die
SKU-Zuordnung, die für den ganzen Lauf im Speicher bleibt; die Datei
selbst wird zeilenweise gelesen.

**Daraus folgt eine Grenze, und nur eine.** Das Zeitlimit des Jobs von
1800 Sekunden ist bei etwa 800.000 Zeilen erreicht. Das `memory_limit`
dieses Rechners von 512 MB erst bei etwa 4 Millionen. Die Zeit greift
also rund fünfmal früher.

Eine Einschränkung gehört dazu: jede Größe wurde einmal gemessen,
auf einem Rechner, auf dem nebenbei anderes lief. Beim ersten Einfügen
liegt der Lauf mit 50.000 Zeilen sichtbar über der Geraden durch die
beiden anderen Punkte, bei der Wiederholung liegt er darunter.
Die Zahlen taugen für die Größenordnung, nicht für die zweite
Nachkommastelle.

Die Messung ist wiederholbar: `benchmark/generate-products-csv.php`
erzeugt die Datei ohne Zufall und gibt ihre SHA-256 aus, dieselbe
Zeilenzahl ergibt auf jedem Rechner dieselbe Datei. Je 100 Zeilen
enthält sie einen ungültigen Preis, eine Dublette und eine falsche
Prüfziffer, damit nicht nur der glatte Fall gemessen wird.

## Tests

154 Tests gegen MySQL, nicht gegen SQLite. Ein Test, der gegen SQLite
grün und gegen MySQL rot ist, ist das schlechteste Ergebnis von allen,
weil man ihm glaubt. Die CI läuft mit PHP 8.4 und MySQL 8.0.41.

**Bei jedem Schritt wurde eine Auswahl von Stellen im Code absichtlich
beschädigt, um zu sehen, ob die passenden Tests rot werden.** Wird ein
Test dabei nicht rot, prüft er nicht, was sein Name behauptet. Drei
Beispiele, bei denen genau das herauskam:

- Ein Test der Preisobergrenze blieb grün, obwohl die Grenze an der
  falschen Stelle geprüft wurde. Der Testwert war zufällig so groß,
  dass er auch nach der Umwandlung noch darüber lag.
- Zwei Tests der Prüfziffer verlangten nur, dass eine verfälschte EAN
  abgelehnt wird. **Eine Funktion, die alles ablehnt, besteht so einen
  Test.** Beide prüfen jetzt ein Paar: das Original ist gültig, die
  verfälschte Fassung nicht. Im einen Test ist eine Ziffer vertippt,
  im anderen sind zwei Nachbarziffern vertauscht.
- Vier gültige EANs stehen im Test, nicht eine. Bei vertauschten
  Gewichten überlebt die eine, bei fehlender Gewichtung die andere. Mit
  nur einem Beispiel wäre je nach Wahl ein Fehler durchgegangen.

## Entstehung

Entstanden mit KI-Unterstützung (Claude). Die Architektur, der
Zuschnitt der Regeln und die Prüfung jeder Ausgabe liegen bei mir.
Jede Entscheidung ist begründet und in `CLAUDE.md` festgehalten, jede
Regel hat einen Test, und bei jedem Schritt wurde eine Auswahl von
Stellen absichtlich beschädigt, um zu sehen, ob die passenden Tests
rot werden. Die Commit-Historie zeigt die Reihenfolge, die CI jeden
Stand.

## Lizenz

MIT.
