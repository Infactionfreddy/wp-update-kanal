# WP Update-Kanal

WordPress-Plugin: Updates für eigene Plugins und Themes direkt aus GitHub-Releases. Jede Seite hat ihre eigene Kopie und holt sich neue Versionen selbst, veröffentlicht wird nur einmal auf GitHub.

## Einrichten
1. Plugin installieren und aktivieren.
2. **Einstellungen → Update-Kanal** (Multisite: Netzwerkverwaltung → Einstellungen → Update-Kanal): „eingeschaltet“ anhaken, speichern.
3. Nur für **private** Repos: dort einen GitHub-Token eintragen – fein granuliert, nur „Contents: read“ auf genau diese Repos, mit Ablaufdatum. Er wird verschlüsselt gespeichert (Schlüssel aus den Salts dieser Installation) und nie wieder angezeigt. Leer lassen = behalten, „Token entfernen“ löscht ihn. Öffentliche Repos brauchen keinen Token.

Alternativ in `wp-config.php` – das hat Vorrang und sperrt das jeweilige Feld:
```php
define( 'ROYALS_UPDATER', true );
define( 'ROYALS_UPDATER_TOKEN', '…' ); // nur für private Repos
```
Ein Token gehört nie in ein Repo. Werden die Salts in `wp-config.php` geändert, ist ein gespeicherter Token nicht mehr lesbar und muss neu eingetragen werden. Beim Löschen des Plugins wird die Einstellung samt Token entfernt.

## Plugin anbinden
- Kopfzeile im Plugin: `Update URI: https://github.com/Infactionfreddy/<repo>`
- Release: Tag `<ordner>-<version>` (z. B. `wp-cve-check-2.2.1`). Der Workflow `release.yml` baut `<ordner>.zip` und `<ordner>.zip.sha256` (SHA-256, 64 Hex-Zeichen, optional mit Dateiname) und legt beide ins Release. Die Version im Kopf muss zum Tag passen.
- Themes: Tag `theme-<version>`.

## Plugin umbenennen
Der Kanal sucht Tags `<ordner>-<version>` mit Zip `<ordner>.zip`. Bekommt ein Plugin einen neuen Ordner (z. B. `royals-cve-check` → `wp-cve-check`), sehen Seiten mit der **alten** Kopie die neuen Releases nicht – ohne Fehlermeldung. Der Wechsel geschieht deshalb einmalig von Hand: neues Plugin hochladen und aktivieren, es übernimmt die alte Kopie. Danach laufen Updates wieder automatisch.

## Verhalten
- Releases werden 12 Std. zwischengespeichert, bei Fehlern 1 Std.
- Entwürfe und Vorabversionen werden ignoriert.
- Installiert nie in eine Git-Arbeitskopie.
- Läuft gleichzeitig das alte mu-Plugin „Royals Updater“, bleibt dieses Plugin still (keine doppelten Updates).
- Vor der Installation werden Release-Prüfsumme und ZIP-Inhalt geprüft. Auf der Statusseite gibt es eine Update-Freigabe mit Backup-Bestätigung, private Plugin-Sicherungen für ein Zurückrollen, Token-/Repo-Prüfung, Ablaufwarnung und ein Protokoll der letzten 20 Aktionen. „Jetzt prüfen“ leert den Release-Zwischenspeicher.
- Die SHA-256-Prüfung schützt vor Übertragungsfehlern und vor dem Austausch des ZIPs ohne passende Prüfsummendatei. Sie schützt nicht vor einer Manipulation des gesamten Releases, bei der ZIP und Prüfsumme gemeinsam ersetzt werden. Die Prüfung lässt sich in den Einstellungen abschalten; mit `define( 'WPUK_PRUEFSUMME_PFLICHT', true );` in `wp-config.php` bleibt sie verbindlich eingeschaltet.

## Änderungen
- **1.3.2** (31.12.2026): Knopf „Update auf …“ repariert („Der Link ist abgelaufen“).
- **1.3.1** (11.12.2026): Einstellungsseite mobil als Plugin-Karten, Prüfsummenoption in Einstellungen integriert.
- **1.3.0** (10.12.2026): SHA-256-Prüfung der Release-ZIPs (standardmäßig verpflichtend), ZIP-Inhalts- und Versionsprüfung, Vorversions-Sicherungen mit Zurückrollen, Token-/Repo-Prüfung und Ablaufwarnung, Backup-Bestätigung, Aktionsprotokoll sowie manuelle Cache-Aktualisierung.
- **1.1.0** (04.12.2026): Einstellungsseite für Einschalten und Token (verschlüsselt, wp-config.php hat Vorrang); eigenes Plugin „WP Update-Kanal“ (vorher mu-Plugin „Royals Updater“ 1.0.0), Schutz gegen gleichzeitiges Laden auch unter OPcache (Klasse bedingt deklariert), Tags `wp-*`, verständlicher Hinweis bei Abfrage-Limit, Releases nur von `main`.
