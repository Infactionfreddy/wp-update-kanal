# WP Update-Kanal

WordPress-Plugin: Updates für eigene Plugins und Themes direkt aus GitHub-Releases. Jede Seite hat ihre eigene Kopie und holt sich neue Versionen selbst, veröffentlicht wird nur einmal auf GitHub.

## Einrichten
1. Plugin installieren und aktivieren.
2. In `wp-config.php`: `define( 'ROYALS_UPDATER', true );`
3. Nur für **private** Repos: `define( 'ROYALS_UPDATER_TOKEN', '…' );` – fein granulierter Token, nur „Contents: read“ auf die betroffenen Repos. Der Token gehört nie in ein Repo.

## Plugin anbinden
- Kopfzeile im Plugin: `Update URI: https://github.com/Infactionfreddy/<repo>`
- Release: Tag `<ordner>-<version>` (z. B. `wp-cve-check-2.2.1`). Der Workflow `release.yml` baut `<ordner>.zip` und legt das Release an. Die Version im Kopf muss zum Tag passen.
- Themes: Tag `theme-<version>`.

## Plugin umbenennen
Der Kanal sucht Tags `<ordner>-<version>` mit Zip `<ordner>.zip`. Bekommt ein Plugin einen neuen Ordner (z. B. `royals-cve-check` → `wp-cve-check`), sehen Seiten mit der **alten** Kopie die neuen Releases nicht – ohne Fehlermeldung. Der Wechsel geschieht deshalb einmalig von Hand: neues Plugin hochladen und aktivieren, es übernimmt die alte Kopie. Danach laufen Updates wieder automatisch.

## Verhalten
- Releases werden 12 Std. zwischengespeichert, bei Fehlern 1 Std.
- Entwürfe und Vorabversionen werden ignoriert.
- Installiert nie in eine Git-Arbeitskopie.
- Läuft gleichzeitig das alte mu-Plugin „Royals Updater“, bleibt dieses Plugin still (keine doppelten Updates).

## Änderungen
- **1.1.0** (04.12.2026): eigenes Plugin „WP Update-Kanal“ (vorher mu-Plugin „Royals Updater“ 1.0.0), Schutz gegen gleichzeitiges Laden auch unter OPcache (Klasse bedingt deklariert), Tags `wp-*`, verständlicher Hinweis bei Abfrage-Limit, Releases nur von `main`.
