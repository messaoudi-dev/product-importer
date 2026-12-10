<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.4. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>


# Projektregeln: Produktdaten-Importer

## Projekt

Produktdaten-Importer. Liest eine CSV-Datei mit Produktdaten ein, validiert sie, schreibt gültige Zeilen in die Datenbank und protokolliert fehlerhafte Zeilen, statt den Import abzubrechen.

**Stack:** PHP 8.4, Laravel 13, MySQL 8, Pest, GitHub Actions.

**Datenbank: MySQL 8 lokal und in der CI.** Lokal läuft MySQL 8.0.41 auf **Port 3308**, nicht auf dem üblichen 3306. Von XAMPP wird nur PHP benutzt, der mitgelieferte MariaDB-Dienst bleibt gestoppt. Lokal und CI laufen damit gegen dieselbe Datenbank-Software, und Unterschiede zwischen beiden Umgebungen können keine Testergebnisse verfälschen.

Der Datenbankbenutzer heißt `importer` und hat Rechte ausschließlich auf das Schema `product_importer`. Das ist Absicht: ein Tippfehler in `DB_DATABASE` kann damit keine andere lokale Datenbank beschädigen.

In `.env.example` steht `DB_PORT=3306`, weil das der Standard ist. Die 3308 ist eine Eigenheit dieses Rechners und gehört nur in die lokale `.env`.

Rohes SQL wird vermieden: alles über Eloquent und den Query Builder. Wenn an einer Stelle rohes SQL nötig scheint, erst nachfragen.

---

## Arbeitsweise

**Nach jedem Schritt anhalten.** Einen Schritt umsetzen, Tests lokal laufen lassen, dann stoppen und kurz zusammenfassen: welche Dateien geändert wurden und warum. Nicht selbst committen. Ich prüfe die Änderungen und committe selbst. Erst danach mit dem nächsten Schritt weitermachen.

**Jeder Commit enthält Code und die zugehörigen Tests.** Nie Code ohne Test committen und die Tests später nachziehen.

**Die CI muss nach jeder Etappe grün sein.** Vor dem Abschluss einer Etappe die Tests lokal laufen lassen.

**Kleine Commits, Nachrichten auf Englisch**, Imperativ, eine Sache pro Commit. Beispiele: `add import_runs migration`, `convert German decimal prices to cents`, `fail import run when required column is missing`.

**Erklärbarkeit vor Eleganz.** Wenn eine Stelle nicht in zwei Sätzen erklärbar ist, dann ist die einfachere Lösung die bessere. Bei einer nicht offensichtlichen Entscheidung einen kurzen Kommentar schreiben, der das Warum festhält, nicht das Was.

**Keine zusätzlichen Pakete ohne Rückfrage.** Was Laravel mitbringt, reicht für dieses Projekt.

**Keine Funktionen außerhalb des Umfangs.** Kein Frontend, keine Authentifizierung, keine API, keine Bilder. Wenn etwas fehlt, nachfragen statt ergänzen.

---

## Festgelegte fachliche Entscheidungen

Diese Punkte sind entschieden. Nicht umbauen, auch nicht „verbessern".

### Preise

Gespeichert als `price_cents` (Integer). Der Rohwert durchläuft genau fünf Schritte, in dieser Reihenfolge:

**1. Trimmen.** Leerzeichen am Anfang und Ende entfernen. CSV-Exporte enthalten regelmäßig ein Leerzeichen hinter dem Semikolon; ohne diesen Schritt scheitert Schritt 2 an einem korrekten Preis.

**2. Format prüfen. Nur deutsches Preisformat.** Der getrimmte Rohwert muss auf `^\d{1,3}(\.\d{3})*(,\d{1,2})?$` oder auf `^\d+(,\d{1,2})?$` passen. Passt er auf keins von beiden, ist das ein Fehler mit `field = 'price'` und dem Rohwert in `value`. Vorher wird auf leer geprüft: Ein leerer Preis bekommt die Meldung `The price is required.` statt der irreführenden Formatmeldung.

Dieser Schritt ist der wichtigste der fünf. Ohne ihn wird `199.90` im englischen Format in Schritt 3 zu `19990` und landet als 19.990 Euro in der Datenbank, stillschweigend und als gültig gemeldet. Ebenso abgelehnt wird `19,999` mit drei Nachkommastellen. Beide Fälle brauchen einen eigenen Test.

**3. Normalisieren.** Tausenderpunkte entfernen, Dezimalkomma durch Punkt ersetzen. Aus `1.299,90` wird `1299.90`.

**4. Validieren.** `numeric`, `min:0` auf dem normalisierten Wert. Das ist eine **Invariantenprüfung, keine Datenprüfung**: Nach Schritt 2 kann sie mit keiner Eingabe fehlschlagen. Schlägt sie doch zu, widersprechen sich Regex und Nachprüfung. Das ist ein Fehler im Code und nicht in der Datei, deshalb wirft sie `LogicException` und nicht `InvalidArgumentException` (gleiche Trennung wie bei `ProductCsvReader::rows()`).

**5. In Cent umrechnen.** Immer mit `(int) round($value * 100)`, niemals mit einem Cast: `(int)(19.99 * 100)` ergibt 1998, `round()` ergibt 1999.

Nach der Umrechnung gilt die **Obergrenze `MAX_PRICE_CENTS = 100_000_000`**, also 1.000.000,00 Euro. Darüber ist es ein Fehler mit der Meldung `The price must not exceed 1.000.000,00.` Die Grenze ist fachlich und nicht technisch gewählt. Sie soll keine Tippfehler abfangen, denn die häufigsten liegen darunter. Sie soll nur verhindern, dass der Lauf an einem Datenbankfehler zerbricht (`price_cents` ist `unsignedInteger`). `unsignedBigInteger` würde die Wand nur weiter nach hinten schieben, ohne eine verständliche Meldung zu liefern.

### Feldregeln

Gelten für jede Datenzeile, nachdem alle Felder getrimmt wurden (siehe „Datei und Zeilen").

**Leitsatz: normalisieren, was eindeutig ist, ablehnen, was mehrdeutig ist.** Deshalb wird `eur` zu `EUR` normalisiert, `199.90` aber abgelehnt.

**Ein leeres optionales Feld wird `null`, nicht `""`.** Sonst hat „nicht gesetzt" zwei Darstellungen. Ausnahmen sind `currency` und `active`: Leer bekommen sie ihren Standardwert.

| Feld | Regel |
|---|---|
| `sku` | Pflicht, max. 64 Zeichen |
| `name` | Pflicht, max. 255 Zeichen |
| `description` | optional, keine Prüfung, nur trimmen; leer wird `null` |
| `price` | deutsches Format, durchläuft die fünf Schritte unter „Preise" in der dort festgelegten Reihenfolge |
| `stock` | Pflicht, Ganzzahl, nicht negativ; nur Ziffern, ein Tausenderpunkt wie in `1.000` wird abgelehnt (mehrdeutig); höchstens `MAX_STOCK = 1_000_000`, geprüft vor der Umwandlung in `int`, Meldung `The stock must not exceed 1000000.` |
| `ean` | optional; wenn vorhanden, genau 13 Ziffern; leer wird `null`; eine falsche Prüfziffer ist eine `warning`, kein `error` (Details unten) |
| `currency` | optional; genau 3 Buchstaben, geprüft wird nur das Format, keine Liste echter ISO-Codes; wird in Großbuchstaben umgewandelt (`eur` wird `EUR`); leer wird Standard `EUR` |
| `category` | optional, max. 255 Zeichen; leer wird `null`; eine Kategorie, die noch nicht existiert, wird angelegt (Details unten) |
| `active` | optional; wahr sind `1`, `true`, `ja`, `yes`, falsch sind `0`, `false`, `nein`, `no`, Groß- und Kleinschreibung egal; leer wird Standard `true` ohne Fehler; jeder andere Wert ist ein Fehler, die Zeile wird abgelehnt |

`active` entscheidet über die Sichtbarkeit im Shop, deshalb ist Raten hier gefährlicher als Ablehnen.

**Kategorien werden über den Slug gefunden, nicht über den Namen.** Der Slug entsteht mit `Str::slug($name, '-', 'de')`. Gibt es den Slug schon, wird die vorhandene Kategorie verwendet. Weicht der Name ab, bleibt der alte Name, die Zeile wird normal importiert, und es entsteht eine `warning` mit beiden Schreibweisen, zum Beispiel: `Category "Kueche" matched existing category "Küche" (slug kueche); the existing name was kept.` Diese Warnung entsteht **einmal je abweichender Schreibweise und Lauf**, nicht je Zeile (siehe „Fehler gegen Warnung"). `line_number` ist die erste Zeile, in der die Schreibweise auftrat, `field = 'category'`, `value` die abweichende Schreibweise.

**Ein unbrauchbarer Slug ist eine Warnung, kein Fehler.** Ergibt `Str::slug` einen leeren Slug (etwa bei `!!!`) oder einen Slug mit mehr als 255 Zeichen (`'de'` verlängert: `ä` wird `ae`, `ß` wird `ss`), wird die Kategorie ignoriert, und die Zeile wird ohne Kategorie importiert. Dazu eine `warning` mit `field = 'category'`, zum Beispiel: `Category "!!!" does not produce a usable slug; the product was imported without a category.` Auch sie entsteht einmal je Schreibweise und Lauf, mit der ersten betroffenen Zeile. Grund: Ein Produkt ohne Kategorie ist ein gültiges Produkt, `category_id` ist nullable. Die Zeile zu verwerfen verliert das Produkt, um die Kategorie zu retten.

Diese Prüfung gehört in `ProductImporter`, nicht in `ProductRowValidator`. Der Validierer liefert ausschließlich Fehler, `RowValidationResult` hat kein Feld für Warnungen, und der Importer berechnet den Slug ohnehin. Eine Klasse, eine Art von Ausgabe.

**EAN-Prüfziffer.** Hat eine EAN genau 13 Ziffern, aber eine falsche Prüfziffer (GTIN-13: Gewichte 1 und 3 abwechselnd, dann auf den nächsten Zehner ergänzen), wird die Zeile normal importiert, und es entsteht eine `warning` mit `field = 'ean'` und der EAN in `value`, zum Beispiel: `The EAN "4006381333932" has an invalid check digit; the product was imported anyway.` `field` nennt die Spalte der Datei, nicht die Regel. Ob Fehler oder Warnung, steht in `level`, und ein Filter auf alle Probleme mit der EAN braucht so nur einen Namen.

Die Rechnung steht in einer eigenen Klasse `App\Services\Gtin13` und ist als reiner Unit-Test prüfbar. `ProductImporter` ruft sie auf und erzeugt die Warnung, aus demselben Grund wie beim Slug: Der Validierer liefert nur Fehler. Die Klasse heißt `Gtin13` und die Spalte `ean`, weil EAN-13 der alte Name für GTIN-13 ist und Lieferantendateien die Spalte so nennen. Gleiche Logik wie bei `GermanPriceParser`: benannt nach dem Format, nicht nach dem Feld.

Die Meldung nennt **nicht** die richtige Prüfziffer. Die Prüfziffer zeigt nur, *dass* eine der 13 Ziffern falsch ist, nicht *welche*. „expected 1" verleitet dazu, die letzte Ziffer zu ändern. Lag der Tippfehler in Ziffer 5, entsteht so eine EAN, die gültig aussieht, aber zu einem fremden Produkt gehört. Nach dem Grundsatz zum Dateinamen: lieber ein Wert, dem man ansieht, dass er falsch ist.

Gespeichert wird die EAN so, wie sie in der Datei steht. Die Warnungen sind die Liste der EANs, die der Betreiber beim Lieferanten nachfragen muss. Deshalb geht nichts verloren. Die Zeile zählt als `imported_rows`, die Warnung erhöht nur `warning_count`. Wird die Zeile später durch eine Dublette überschrieben, bleibt ihre Warnung stehen, wie bei den Kategorie-Warnungen.

Warum `'de'`: Ohne Sprachangabe ist die Zuordnung in beide Richtungen falsch. „Küche" verliert den Umlaut und landet auf `kuche`, also zusammen mit dem anderen Wort „Kuche", während „Kueche" auf `kueche` bleibt und damit von „Küche" getrennt wird, obwohl es dasselbe Wort ist. Mit `'de'` stimmen beide: „Küche" und „Kueche" ergeben `kueche`, „Kuche" bleibt getrennt.

Die Obergrenze für `stock` hat dieselbe Begründung wie die beim Preis: Sie ist fachlich gewählt und soll verhindern, dass der Lauf an einem Datenbankfehler zerbricht (`stock` ist `unsignedInteger`).

Je fehlerhaftem Feld entsteht höchstens ein Eintrag mit `level = 'error'`. Eine Zeile kann mehrere Einträge haben, einen je Feld, zählt in `failed_rows` aber nur einmal. Zwei Meldungen zu einem Feld wären dieselbe Ursache in anderen Worten.

**Eine Fehlermeldung nennt Werte immer in dem Format, das dieses Feld akzeptiert.** Beim Preis ist `1.000.000,00` deshalb richtig, bei `stock` wäre es falsch, dort heißt es `1000000`.

**Eigene Prüfungen, kein Laravel-Validator.** `App\Services\ProductRowValidator` prüft die Felder mit eigenem PHP-Code. Gründe: Mehr als die Hälfte der Regeln passt ohnehin nicht in Laravels Standardregeln (Preiskette, `active`, Umwandlung bei `currency`, leer wird `null`). Die Meldungen stehen wörtlich im Code, und die Tests bleiben stabil, wenn Laravel seine Standardtexte ändert. Der Validierer läuft als reiner Unit-Test ohne Anwendungscontainer.

### Datei und Zeilen

**Kopfzeile zuerst.** Pflichtspalten sind `sku`, `name`, `price`, `stock`. Fehlt eine davon, wird nichts importiert, der Lauf bekommt `status = 'failed'`, und ein Eintrag mit `line_number = 0` nennt alle fehlenden Spalten auf einmal. Unbekannte Zusatzspalten werden ignoriert. Für **jede** unbekannte Spalte entsteht genau eine `warning` je Lauf mit `line_number = 0` und `field` = Spaltenname, zum Beispiel: `Unknown column "farbe" was ignored.` Zwei unbekannte Spalten ergeben also zwei Warnungen, unabhängig von der Zeilenzahl. Spaltennamen beim Vergleich trimmen und kleinschreiben.

**BOM zuerst abschneiden.** Vor jedem anderen Schritt. Sonst heißt die erste Spalte `\xEF\xBB\xBFsku` und die Pflichtspaltenprüfung meldet `sku` als fehlend, obwohl sie dasteht.

**Encoding.** Option `--encoding=` mit Standardwert `UTF-8`. Bei `windows-1252` oder `iso-8859-1` beim Lesen mit `mb_convert_encoding` umwandeln.

**Leerzeilen werden übersprungen.** Eine Zeile, die nach dem Trimmen leer ist oder nur aus Trennzeichen besteht, ist keine Datenzeile: sie wird nicht importiert, erzeugt keinen Fehler und zählt nicht in `total_rows`. Fast jede CSV endet mit einem Zeilenumbruch und hat damit eine leere letzte Zeile.

**Alle Felder werden getrimmt**, nicht nur der Preis, bevor sie validiert werden.

**Eine Zeile kann mehrere Fehler haben.** Alle fehlerhaften Felder einer Zeile werden protokolliert, nicht nur das erste, damit der Betreiber in einem Durchgang alles sieht; je Feld höchstens ein Eintrag (siehe „Feldregeln"). Eine Zeile ohne Preis und mit negativem Bestand erzeugt also zwei Einträge. Für die Zähler gilt trotzdem: **`failed_rows` zählt Zeilen, nicht Fehlereinträge.** Sonst geht die Zählergleichung nicht auf.

### Doppelte SKUs in derselben Datei

**Die letzte gültige Zeile gewinnt.** Dazu eine Warnung **pro Überschreibung**, die die überschriebene und die neue Zeilennummer nennt, auf Englisch, zum Beispiel: `SKU-1001 appears more than once (rows 2 and 17); row 17 was kept.`

**Als Dublette zählen nur gültige Zeilen.** Ist die spätere Zeile ungültig, wird sie als `error` protokolliert, und der Wert der früheren gültigen Zeile bleibt in der Datenbank; eine Dubletten-Warnung entsteht dann nicht. Umgekehrt genauso: ist die frühere Zeile ungültig und die spätere gültig, wird die frühere als `error` protokolliert und die spätere ganz normal importiert, ebenfalls ohne Dubletten-Warnung. Beide Richtungen brauchen einen eigenen Test.

Zeilen innerhalb eines Blocks nacheinander mit `updateOrCreate` verarbeiten, nicht als Massen-`upsert`, damit das Verhalten im Code steht und nicht von der Datenbank abhängt. Die Erkennung muss über Blockgrenzen hinweg funktionieren: dafür während des Laufs eine Zuordnung SKU zu der **zuletzt übernommenen** Zeilennummer im Speicher halten, nicht zur ersten. Jede Überschreibung erzeugt eine eigene Warnung mit der überschriebenen und der neuen Zeile. Kommt eine SKU in den Zeilen 2, 5 und 9 vor, entstehen zwei Warnungen (`rows 2 and 5`, `rows 5 and 9`) und `overwritten_rows = 2`.

Dass die zuletzt übernommene Zeile gespeichert wird und nicht die erste, löst nebenbei den gemischten Fall: ist Zeile 5 ungültig, bleibt im Speicher die 2 stehen, und die Warnung für Zeile 9 meldet richtig `rows 2 and 9`.

**„Gleiche SKU" heißt bytegleich, in PHP und in MySQL.** Die Spalte `products.sku` hat deshalb die Sortierung `utf8mb4_bin`. Mit der Standardsortierung `utf8mb4_unicode_ci` wären `sku-1001` und `SKU-1001` für MySQL dasselbe Produkt, für die Dublettenerkennung in PHP aber zwei. `updateOrCreate` würde still überschreiben, ohne Warnung, und `imported_rows` würde zwei Zeilen für ein Produkt zählen: die Zähler lügen. PHP und MySQL müssen dasselbe unter „gleiche SKU" verstehen. SKUs kleinzuschreiben oder in Großbuchstaben umzuwandeln würde raten, dass Groß- und Kleinschreibung in einer SKU egal ist, und das weiß niemand. Der Preis dafür: Schreibt derselbe Lieferant eine SKU einmal groß und einmal klein, entstehen zwei Produkte.

### Fehler gegen Warnung

`import_errors.level` ist `error` (Zeile verworfen) oder `warning` (Zeile übernommen, aber erwähnenswert). Einzelne fehlerhafte Zeilen setzen den Lauf nicht auf `failed`.

**Eine Warnung entsteht je Sachverhalt und Lauf, nicht je Zeile.** Eine abweichende Kategorieschreibweise und eine unbekannte Spalte sind Eigenschaften der Datei, also je eine Warnung pro Lauf. Eine Dublette ist jedes Mal ein eigener Sachverhalt, weil jedes Mal andere Daten überschrieben werden, also eine Warnung je Vorkommen. Eine falsche EAN-Prüfziffer ist eine Eigenschaft der Zeile, nicht der Datei: Jede Zeile ist ein anderes Produkt mit anderen Daten, also eine Warnung je Zeile, wie bei der Dublette. Das ist keine Ausnahme von dieser Regel, sondern ihre Anwendung. Grund: Tausend identische Warnungen sind nicht tausend Informationen. Sie begraben die echten, und `warning_count` misst danach vor allem Rauschen.

### Transaktionen und Abbruch

**Eine Transaktion je Block von 500 Zeilen.** Darin stehen die Produkte, neu angelegte Kategorien, die Einträge in `import_errors` und die Zähler des Laufs für diesen Block. Das ist **kein Alles-oder-nichts**: Bricht der Lauf ab, wird nur der laufende Block zurückgenommen. Was frühere Blöcke übernommen haben, bleibt auch bei `status = 'failed'` in der Datenbank, und die gespeicherten Zähler gehören genau zu diesen Blöcken. Die Zählergleichung geht damit auch für einen abgebrochenen Lauf auf.

**Unerwartete Ausnahmen.** `ProductImporter` fängt `Throwable`, setzt den Lauf auf `failed`, schreibt die Meldung als `error` mit `line_number = 0`, meldet die Ausnahme mit `report()` und gibt den Lauf zurück, statt weiterzuwerfen. Ein gescheiterter Import ist ein Ergebnis und kein gescheiterter Job: Eine Wiederholung durch die Warteschlange hilft bei einer fehlenden Spalte nicht und würde auf den Zählerständen des ersten Versuchs weiterzählen.

Der Eintrag für Zeile 0 und der Status `failed` werden **außerhalb der Transaktion** geschrieben, erst nach dem Rollback. Innerhalb würde der Rollback sie mitnehmen, und der Lauf stünde auf `failed`, ohne dass irgendwo steht, warum.

**`report()` nur bei unerwarteten Ausnahmen**, also nur im `catch (Throwable)`. Erwartete Betriebsfehler wie ein falscher oder zu langer Pfad, eine nicht lesbare Datei, ein unbekanntes Encoding oder eine fehlende Pflichtspalte landen als `error` in Zeile 0 und gehen **nicht** ins Log. Grund: Das Log ist für Dinge da, die ein Entwickler ansehen muss. Ein Tippfehler im Dateinamen gehört in den Importbericht, nicht in den Posteingang der Entwickler. Es ist dieselbe Trennung wie zwischen `LogicException` und `InvalidArgumentException`, nur eine Ebene höher.

**Absolute Pfade.** Am Anfang von `createRun()`, vor der Längenprüfung, wird ein relativer Pfad mit dem aktuellen Arbeitsverzeichnis zu einem absoluten ergänzt, ohne `realpath()`: Das liefert für eine fehlende Datei `false`, und dann gäbe es nichts mehr, was man in den Bericht schreiben könnte. In `filename` steht damit der **absolute** Pfad, nicht der übergebene. Grund: Ein Queue-Worker läuft nicht unbedingt im selben Verzeichnis wie der Befehl, ein relativer Pfad würde dort ins Leere zeigen. Die Umwandlung steht im Service und nicht im Befehl, damit es nur einen Weg in den Importer gibt. Auch ein direkter Aufruf von `import()` bekommt sie.

Unter Windows kann `filename` Backslash und Slash mischen, etwa `C:\Users\…\product-importer\tests/fixtures/products.csv`, weil `getcwd()` Backslashes liefert und der übergebene Pfad Slashes enthalten kann. Das wird **bewusst nicht vereinheitlicht**: Windows akzeptiert beide, unter Linux entsteht die Mischung gar nicht, und eine Vereinheitlichung wäre eine neue Regel mit eigenem Test für reine Kosmetik.

**Jede Spalte, in die geschrieben wird, ist geschützt.** Das gilt auch für `import_runs.filename` (`string(255)`). Ist der absolute Pfad länger als 255 Zeichen, gemessen mit `mb_strlen` wie bei den Feldregeln, legt `createRun()` den Lauf gleich mit `failed` und einem `error` in Zeile 0 an. Er wird nie `pending`, und die Datei wird nicht geöffnet. In `filename` steht dann `...` plus die **letzten** 252 Zeichen des Pfades, zusammen genau 255 Zeichen. Der vollständige Pfad steht in `value` des Eintrags (`text`). Warum das Ende: Der Anfang eines langen Pfades sind Verzeichnisse, die Information steht am Ende im Dateinamen. Warum `...`: Ein abgeschnittener Pfad ohne Kennzeichen sieht aus wie ein echter Pfad. Lieber ein Wert, dem man ansieht, dass er unvollständig ist, als einer, der falsch ist und richtig aussieht.

### Artisan-Befehl

```
products:import {file} {--encoding=UTF-8} {--queue}
```

Der Befehl prüft weder Datei noch Encoding selbst. Beides prüft der Importer, und ein Fehler endet wie jeder andere Betriebsfehler als `failed` mit einem Eintrag in Zeile 0. Sonst gäbe es für denselben Fehler zwei Wege.

**Zusammenfassung.** Am Ende gibt der Befehl eine Statuszeile mit Laufnummer und Pfad aus, dann die fünf Zähler, dann höchstens **10 Einträge** aus `import_errors`. Sortiert wird **erst nach Level (`error` vor `warning`), dann nach Zeilennummer**. Gibt es mehr, folgt `... and N more entries in import_errors for run #X.` Grund für die Sortierung: Nach Zeilennummer allein könnten zwölf Warnungen in den Zeilen 2 bis 13 die Tabelle füllen, und der einzige Fehler in Zeile 400 verschwände unter „... and 1 more". Fehler sind wichtiger als Warnungen.

### Rückgabewerte des Artisan-Befehls

**0**, wenn der Lauf ordnungsgemäß zu Ende gegangen ist, auch wenn dabei Zeilen abgelehnt wurden. Die abgelehnten Zeilen stehen in der Zusammenfassung und in `import_errors`.

**Ungleich 0** nur, wenn der Lauf auf `status = 'failed'` endet: fehlende Pflichtspalte, Datei nicht lesbar, Pfad zu lang, unerwartete Ausnahme.

**Mit `--queue` 0, sobald der Job in der Warteschlange liegt.** Mehr weiß der Befehl zu diesem Zeitpunkt nicht. Die Datei wird vorher nicht geprüft: Fehlt sie, scheitert der Lauf im Worker mit `failed` und einem Eintrag in Zeile 0. Einzige Ausnahme: Hat `createRun()` den Lauf schon wegen eines zu langen Pfades auf `failed` gesetzt, wird nichts eingereiht, und der Befehl gibt einen Wert ungleich 0 zurück.

### Warteschlange

**Bei `--queue` legt der Befehl den Lauf an, nicht der Job**, und zwar über den Service. `ProductImporter` hat dafür zwei öffentliche Methoden:

- `createRun(string $path)` legt den Lauf mit `status = 'pending'` an. In `filename` steht dann der vollständige absolute Pfad. Ist der Pfad zu lang, um vollständig hineinzupassen, endet der Lauf schon hier mit `failed`.
- `processRun(ImportRun $run, string $encoding)` liest den Pfad aus `$run->filename`, setzt den Lauf auf `running` und führt den Import durch. Einen Lauf, der nicht `pending` ist, gibt sie unverändert zurück.

`import()` ruft beide nacheinander auf. Mit `--queue` ruft der Befehl `createRun()` auf, gibt die Laufnummer aus und legt `ImportProductsJob` mit Lauf und Encoding in die Warteschlange. Der Job ruft nur `processRun()` auf.

Warum der Pfad aus dem Lauf kommt und nicht als eigener Parameter: Der Job braucht den absoluten Pfad, weil der Worker in einem anderen Verzeichnis laufen kann. Den kennt nach `createRun()` nur der Lauf. Ein eigener Parameter würde den Befehl zwingen, die Umwandlung in einen absoluten Pfad selbst zu wiederholen. Dass ein `pending`-Lauf immer den vollständigen Pfad enthält, garantiert die Längenprüfung in `createRun()`.

Grund: Würde der Job den Lauf anlegen, wäre `pending` von keinem Codeweg erreichbar. Ein Zustand im Enum, den kein Codeweg erreicht, ist eine Lüge im Datenmodell. So dagegen zeigt ein Lauf, der lange auf `pending` steht, zuverlässig, dass kein Worker läuft.

**`$tries = 1`, `$timeout = 1800`.** Keine Wiederholung, aus demselben Grund wie unter „Unerwartete Ausnahmen". Das Zeitlimit von 30 Minuten reicht für große Dateien, der Standard des Workers von 60 Sekunden reicht nicht.

**`retry_after` muss größer sein als `$timeout`.** Sonst gibt die Warteschlange den Job nach `retry_after` Sekunden wieder frei, während er noch läuft, ein zweiter Worker nimmt ihn, und er wird doppelt verarbeitet. Deshalb `DB_QUEUE_RETRY_AFTER=1860` in `.env.example` und in der lokalen `.env`.

**Scheitert der Job selbst**, etwa durch Zeitüberschreitung oder einen abgestürzten Worker, ruft `failed()` im Job `ProductImporter::markAsFailed()` auf. Das setzt den Lauf auf `failed` und schreibt den Grund als `error` in Zeile 0, aber **nur, wenn der Lauf noch `pending` oder `running` ist**. Ein abgeschlossener Lauf behält sein Ergebnis. Ohne diesen Schritt bliebe der Lauf für immer auf `running`. Was frühere Blöcke übernommen haben, bleibt stehen, wie bei jedem anderen Abbruch.

### Weitere Festlegungen

**Spaltenname `field`, nicht `column`.** `COLUMN` ist in MySQL reserviert. Ebenso `rank`, `groups`, `system` vermeiden.

**Blockgröße 500.** Datei zeilenweise lesen, in Blöcken verarbeiten, damit 100.000 Zeilen nicht den Speicher sprengen.

Tests benutzen überall `ProductImporter::BLOCK_SIZE`, nie die Zahl 500. Einen Test auf `BLOCK_SIZE === 500` gibt es **bewusst nicht**: Er prüft keine Beziehung und kein Verhalten, er wiederholt nur eine Zeile Code in einer zweiten Datei. Anders beim Test auf `retry_after > $timeout`: Dort stehen zwei unabhängige Werte aus zwei Dateien in einer Beziehung, die kaputtgehen kann, ohne dass es jemand merkt.

**Obergrenze der Blockgröße: 1.023.** Die Einträge eines Blocks gehen mit einem einzigen `insert` an MySQL, und das erlaubt höchstens 65.535 Platzhalter pro Abfrage. Im schlimmsten Fall sind es Zeilen × 8 Einträge je Zeile × 8 Spalten, ab 1.024 Zeilen also 65.536. Dafür gibt es **keinen Test, sondern einen Kommentar an `BLOCK_SIZE`** mit dieser Rechnung. Der Unterschied zum `retry_after`-Test: Dort stehen zwei Werte in zwei Dateien, und kein Kommentar erreicht beide. Hier steht die Grenze genau an der Zeile, die jemand ändern müsste.

**Logik im Service.** `App\Services\ProductImporter` enthält die Importlogik, auch das Anlegen eines Laufs (`createRun()`) und das Scheitern eines Jobs (`markAsFailed()`). Der Artisan-Befehl und `ImportProductsJob` rufen sie nur auf und enthalten selbst keine Fachlogik.

**CI: PHP 8.4 mit den Erweiterungen `intl`, `mbstring` und `pdo_mysql`, Datenbank MySQL 8 als `services:`-Block mit Healthcheck.** Dieselbe PHP-Version und dieselbe Datenbank wie lokal. Nicht gegen SQLite testen: ein Test, der gegen SQLite grün und gegen MySQL rot ist, ist schlimmer als gar kein Test.

### Messlauf

**Ort: `benchmark/` im Projektstamm, nicht unter `tests/`.** Unter `tests/` steht, was die CI ausführt. Der Messlauf läuft nie in der CI.

**Testdatei.** Ein Skript in `benchmark/` erzeugt die Datei deterministisch, ohne Zufall: SKUs, Preise und Bestände nach Formel, feste Kategorienamen mit Umlauten, dazu etwa 1 % ungültige Zeilen und 1 % Dubletten, damit auch diese Codewege gemessen werden. Gleiche Zeilenzahl ergibt byteweise dieselbe Datei, auf jedem Rechner. Die Datei liegt unter `storage/app/benchmark/` und kommt nie ins Repository. Das erledigt die vorhandene `storage/app/.gitignore`.

**Messung.** Ein Messskript startet die Anwendung, ruft den echten Befehl `products:import` über `Artisan::call()` auf und misst drumherum mit `hrtime()` und `memory_get_peak_usage(true)`. Am Produktcode wird dafür nichts geändert. Gemessen wird bei 10.000, 50.000 und 100.000 Zeilen, je zweimal: erst in eine leere Datenbank (nur Einfügen), dann mit derselben Datei noch einmal (nur Aktualisieren). Nach jeder Größe wird sofort ausgegeben, nicht erst am Ende.

**Datenbank: nur `product_importer_test`**, vor jeder Größe mit `migrate:fresh`. Das Skript bricht ab, **bevor es irgendetwas tut**, wenn der Datenbankname nicht auf `_test` endet. Grund: `migrate:fresh` löscht alle Tabellen, und ein falsch gesetztes `DB_DATABASE` würde sonst die lokalen Daten löschen. Diese Begründung steht auch als Kommentar im Skript.

**Keine Schwellen, die die CI rot machen.** Zeit und Speicher schwanken je nach Maschine, und ein Test, der mal rot und mal grün ist, ist schlimmer als keiner. Dass in Blöcken gearbeitet wird, sichern die Tests an der Blockgrenze.

**Messwerte.** Jede Messung kommt als Zeile in die Tabelle unten. Ohne festgehaltenen Ausgangswert merkt niemand, dass etwas langsamer geworden ist. Die Werte beantworten auch, ob 100.000 Zeilen in das Zeitlimit des Jobs von 1800 Sekunden passen. In Etappe 7 wandern sie gekürzt in die README.

| Datum | Umgebung | PHP | MySQL | Zeilen | Lauf | Laufzeit | Spitzenspeicher |
|---|---|---|---|---|---|---|---|
| 2026-12-10 | lokal | 8.4.27 | 8.0.41 | 10.000 | leer | 19,1 s | 36,0 MB |
| 2026-12-10 | lokal | 8.4.27 | 8.0.41 | 10.000 | Update | 13,1 s | 36,0 MB |
| 2026-12-10 | lokal | 8.4.27 | 8.0.41 | 50.000 | leer | 126,2 s | 42,0 MB |
| 2026-12-10 | lokal | 8.4.27 | 8.0.41 | 50.000 | Update | 60,7 s | 42,0 MB |
| 2026-12-10 | lokal | 8.4.27 | 8.0.41 | 100.000 | leer | 213,2 s | 46,0 MB |
| 2026-12-10 | lokal | 8.4.27 | 8.0.41 | 100.000 | Update | 134,2 s | 48,0 MB |

Umgebung ist `lokal` oder `CI`. Lauf ist `leer` (erste Einfügung) oder `Update` (dieselbe Datei noch einmal).

---

## Datenmodell

`categories`: id, name, slug (unique), timestamps

`products`: id, sku (unique, Sortierung `utf8mb4_bin`), name, description, price_cents, currency (Standard EUR), stock, ean, category_id, active, timestamps

`import_runs`: id, filename, status (pending/running/completed/failed), total_rows, imported_rows, failed_rows, overwritten_rows, warning_count, started_at, finished_at, timestamps

`import_errors`: id, import_run_id, line_number, field, value, level (error/warning), message, timestamps

`status` und `level` sind in der Datenbank Strings und in PHP String-Enums (`ImportStatus`, `ImportLevel`) mit Cast im Modell, damit ein Tippfehler wie `'complete'` nicht still gespeichert wird.

### Wie gezählt wird

**Die Gleichung muss immer aufgehen:**

```
total_rows = imported_rows + failed_rows + overwritten_rows
```

Alle vier Werte zählen **Zeilen**, nicht Einträge in `import_errors`. Eine Zeile mit drei Fehlern erzeugt drei Einträge, erhöht `failed_rows` aber um eins.

`total_rows` zählt gelesene Datenzeilen ohne Kopfzeile und ohne Leerzeilen.

Wird eine Zeile überschrieben, wechselt sie von `imported_rows` nach `overwritten_rows`: `imported_rows` um eins verringern, `overwritten_rows` um eins erhöhen, dann die neue Zeile wie gewohnt als importiert zählen. `imported_rows` zählt also nur Zeilen, deren Wert am Ende in der Datenbank steht.

`overwritten_rows` betrifft nur Dubletten innerhalb einer Datei. Ein Produkt aus einem früheren Lauf zu aktualisieren zählt als `imported_rows`, nicht als Überschreibung.

`warning_count` ist die Anzahl aller Einträge mit `level = 'warning'` zu diesem Lauf, zum Beispiel Überschreibungen, unbekannte Spalten, abweichende Kategorienamen, unbrauchbare Kategorie-Slugs und falsche EAN-Prüfziffern. Die Definition ist die Regel, die Aufzählung nur ein Beispiel. Er ist damit nicht dasselbe wie `overwritten_rows` und wird eigenständig geprüft.

`warning_count` zählt **Einträge, nicht Zeilen**, anders als die anderen vier Zähler. Deshalb ist er bewusst nicht Teil der Zählergleichung.

Spalten- und Klassennamen auf Englisch. Fehlermeldungen in `import_errors.message` ebenfalls auf Englisch.

---

## Tests

Jede Regel in dieser Datei hat einen Test. Die Gesamtzahl ist das Ergebnis, nicht das Ziel. Jede der folgenden Situationen braucht einen eigenen Test:

**Preis:** `19,99` ergibt 1999 Cent · `1.299,00` ergibt 129900 Cent · `199.90` im englischen Format wird abgelehnt und nicht als 19990 importiert · `19,999` mit drei Nachkommastellen wird abgelehnt · `" 199,90 "` mit Leerzeichen wird akzeptiert · `abc` wird abgelehnt · `0,00` ergibt 0 Cent · ein leerer Preis wird mit `The price is required.` abgelehnt · ein Preis über der Obergrenze wird abgelehnt

Schritt 4 der Preiskette hat **bewusst keinen regulären Test**. Nach Schritt 2 kann er mit keiner Eingabe fehlschlagen, weil beide Regex-Ausdrücke nur Ziffern, Punkt und Komma zulassen. Geprüft wird er per Mutationstest: Regex vorübergehend um ein Minuszeichen erweitern, `-5,00` durchschicken, `LogicException` erwarten, Änderung zurücknehmen. Das ist keine Lücke.

**Datei:** fehlende Pflichtspalte setzt den Lauf auf `failed` und schreibt nichts · unbekannte Zusatzspalte erzeugt eine Warnung und importiert normal · zwei unbekannte Spalten erzeugen zwei Warnungen mit `line_number = 0` und dem Spaltennamen in `field` · Datei mit BOM importiert normal · Datei in Windows-1252 behält Umlaute · Leerzeile am Dateiende wird übersprungen und nicht mitgezählt

**Zeilen:** EAN mit 13 Ziffern gültig, mit 12 ungültig, leer erlaubt · drei fehlerhafte Zeilen mit je einem Fehler erzeugen drei `error`-Einträge und importieren den Rest · eine Zeile mit zwei fehlerhaften Feldern erzeugt zwei `error`-Einträge, erhöht `failed_rows` aber nur um eins · ein Feld, das mehrere Regeln verletzt, erzeugt nur einen Eintrag · fehlende Kategorie wird angelegt · dieselbe abweichende Kategorieschreibweise in mehreren Zeilen erzeugt genau eine Warnung mit der ersten dieser Zeilen als `line_number` · eine Kategorie mit leerem Slug erzeugt eine Warnung, und das Produkt wird ohne Kategorie importiert · ebenso eine Kategorie, deren Slug länger als 255 Zeichen wird

**EAN-Prüfziffer:** `Gtin13` erkennt gültige Prüfziffern an bekannten EANs, auch an einer mit Prüfziffer 0 · `Gtin13` erkennt eine falsche Prüfziffer · eine Zeile mit falscher Prüfziffer wird importiert, die EAN steht unverändert in der Datenbank, und es entsteht genau eine `warning` mit `field = 'ean'`, der EAN in `value` und einer Meldung ohne die richtige Prüfziffer · zwei Zeilen mit falscher Prüfziffer ergeben zwei Warnungen · die Zeile zählt als `imported_rows`, die Zählergleichung geht auf · eine leere EAN und eine EAN mit gültiger Prüfziffer erzeugen keine Warnung

**Blockgrenze** (Datenzeilen ohne Kopfzeile; Datenzeile *n* steht in Dateizeile *n* + 1): eine Datei mit genau `BLOCK_SIZE` Datenzeilen wird vollständig importiert, die Zählergleichung geht auf · ebenso eine mit `BLOCK_SIZE` + 1 Datenzeilen · eine Ausnahme in der letzten Datenzeile des ersten Blocks lässt kein Produkt stehen · eine Ausnahme in der ersten Datenzeile des zweiten Blocks lässt genau `BLOCK_SIZE` Produkte stehen · eine Datei nur mit Kopfzeile endet `completed`, mit allen Zählern 0

**Dubletten:** zwei gültige Zeilen mit derselben SKU ergeben ein Produkt mit dem Wert der letzten Zeile plus eine Warnung mit beiden Zeilennummern · eine SKU in drei Zeilen ergibt zwei Warnungen (`rows 2 and 5`, `rows 5 and 9`) und `overwritten_rows = 2` · spätere Zeile ungültig: früherer Wert bleibt, ein `error`, keine Warnung · frühere Zeile ungültig: spätere wird importiert, ein `error`, keine Warnung · mittlere von drei Zeilen ungültig: die Warnung nennt `rows 2 and 9` · `sku-1001` und `SKU-1001` ergeben zwei Produkte und keine Dubletten-Warnung

**Zähler:** die Gleichung `total_rows = imported_rows + failed_rows + overwritten_rows` geht für die Dublettendatei auf · nach einem Lauf entspricht `warning_count` der Anzahl der Einträge mit `level = 'warning'` zu diesem Lauf (eine Zahl, die wiederholt, was schon in einer Tabelle steht, läuft sonst auseinander)

**Lauf:** derselbe Import zweimal erzeugt keine Duplikate · Artisan-Befehl gibt bei kaputter Datei einen Rückgabewert ungleich null · Artisan-Befehl gibt 0 zurück, wenn der Lauf durchläuft und dabei Zeilen ablehnt · `--queue` legt den Job in die Warteschlange (`Queue::fake()`) · nach einer Ausnahme mitten in einem Block steht der Eintrag in Zeile 0 wirklich in der Datenbank, der Lauf steht auf `failed`, frühere Blöcke bleiben übernommen, und die Zähler gehören genau zu ihnen · ein Pfad über 255 Zeichen beendet den Lauf mit `failed` und einem Eintrag in Zeile 0 mit dem vollständigen Pfad in `value`; `filename` beginnt mit `...`, endet mit dem Dateinamen und ist genau 255 Zeichen lang · ein relativer Pfad wird als absoluter Pfad in `filename` gespeichert, auch wenn die Datei fehlt · zwei Läufe auf derselben Importer-Instanz beginnen mit sauberem Zustand · ein absoluter Pfad aus Mehrbyte-Zeichen mit weniger als 255 Zeichen, aber mehr als 255 Bytes wird nicht als zu lang abgelehnt · `createRun()` legt einen `pending`-Lauf ohne `started_at` an, ein zu langer Pfad ergibt sofort `failed` · `processRun()` importiert einen vorher angelegten Lauf und gibt einen Lauf, der nicht `pending` ist, unverändert zurück

**Befehl und Warteschlange:** die Zusammenfassung zeigt Fehler vor Warnungen, höchstens 10 Einträge, und nennt die Zahl der übrigen · ein Fehler in einer späten Zeile erscheint auch dann in der Tabelle, wenn es früher mehr als 10 Warnungen gibt · `--encoding` wird an den Importer weitergegeben · mit `--queue` steht der Lauf auf `pending`, es ist kein Produkt geschrieben, der Befehl gibt die Laufnummer aus und 0 zurück · der Job ruft `processRun()` mit Lauf und Encoding auf · ist der Pfad zu lang, reiht `--queue` nichts ein und gibt einen Wert ungleich 0 zurück · `failed()` setzt einen laufenden Lauf auf `failed` mit Eintrag in Zeile 0 · `failed()` lässt einen abgeschlossenen Lauf unverändert · `config('queue.connections.database.retry_after')` ist größer als `ImportProductsJob::$timeout` (lokal aus der `.env`, in der CI aus der `.env.example`)

Testdateien unter `tests/fixtures/`: gültig, fehlerhafte Zeilen, doppelte SKUs (mit einer SKU, die dreimal vorkommt), fehlende Pflichtspalte, mit BOM, in Windows-1252, mit englischem Preisformat.

---

## Sicherheit

Keine `.env` im Repository, nur `.env.example`. Keine Zugangsdaten, keine Schlüssel, keine echten Kundendaten in Testdateien. `.env` steht in `.gitignore`.