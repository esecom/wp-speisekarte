# [ESeCom] Speisekarte

WordPress-Plugin für Restaurants: Speisekarte am Handy pflegen, auf der Website zeigen (Block „Speisekarte“, Shortcode `[esecom_speisekarte]`) und bei jedem Speichern automatisch ein PDF für die Website und eine Druckvorlage mit Beschnitt und Schnittmarken erzeugen.

Beschreibung für WordPress.org: [readme.txt](readme.txt) (Englisch).

## Entwicklung

```bash
composer install          # installiert mPDF und verschiebt es mit Strauss nach vendor-prefixed/ (Namensraum ESEcom\Speisekarte\Vendor)
composer lint             # WordPress Coding Standards
bin/build.sh              # Release-Ordner dist/esecom-speisekarte und dist/esecom-speisekarte.zip
```

Lokale Testumgebung: ddev im Elternordner `wp-speisekarte/` (WordPress unter `wordpress/`, Plugin per Symlink eingebunden, Plugin Check installiert):

```bash
ddev wp plugin check /var/www/html/wordpress/wp-content/plugins/esecom-speisekarte   # nach bin/build.sh mit der dist-Fassung prüfen
```

Übersetzungen: `languages/esecom-speisekarte.pot` mit `wp i18n make-pot`, Deutsch in `esecom-speisekarte-de_DE.po` (Sie-Form, auch als `de_DE_formal`), danach `msgfmt` und `wp i18n make-json languages --no-purge`.

Die Datenschlüssel (Optionen `esecom_speisekarte*`, Felder `kategorien`, `gerichte`, `preis` …) sind deutsch und bleiben stabil – Installationen der früheren internen Fassung (z. B. La Grappa) übernehmen ihre Daten unverändert. Die Shortcodes heißen jetzt `[esecom_speisekarte]` und `[esecom_speisekarte_pdf]` (früher ohne Präfix).

Kontakt: ES eCommerce – support@esecom.de – https://es-ecommerce.de
