=== [ESeCom] Speisekarte – Restaurant Menu with Print-Ready PDF ===
Contributors: esecom
Tags: restaurant, menu, food menu, pdf, gastronomy
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Restaurant menu: edit dishes on your phone, show the menu on your website and get a print-ready PDF with bleed and crop marks automatically.

== Description ==

ESeCom Speisekarte ("Speisekarte" is German for "menu") is made for restaurants, cafés and bistros that change their menu often. The staff edit dishes and prices on a phone, the website shows the current menu at once – and every time the menu is saved, the plugin creates a PDF for the website and a print version for the printer in the restaurant.

= Edit on your phone =

* Categories and dishes in a simple editor with large touch targets – made for staff, not for web designers
* Number, name, description, price and labels (additives/allergens) per dish
* Hide a dish with one switch (e.g. sold out) without deleting it
* Sort dishes and categories, move a dish to another category, search by name or number
* History: the last 30 revisions are kept and can be restored
* Protection against overwriting: if two people save at the same time, the second one is warned
* Role "Menu editor" for staff who should only change the menu – they go straight to the editor after login and see nothing else

= Automatic PDF =

* `speisekarte.pdf` in the final format for the website and screens
* `speisekarte-druck.pdf` for printing: every page with bleed and crop marks, centred on a print sheet (A4, A3, SRA4 or SRA3). Print at actual size and cut at the marks.
* Any final size, e.g. 190 × 300 mm, one or two columns
* Automatic fit: the largest font size at which all dishes fit on the number of pages you choose. Categories are kept together where possible.
* Cover page with your logo, accent colour, title and a line of your choice
* Optional dotted line between dish and price, page numbers, closing line and legend for additives/allergens
* Text keeps a safe distance from the cut, coloured areas run into the bleed

= On your website =

* Block "Menu" with category navigation and PDF link
* Shortcode `[esecom_speisekarte]` (options: `navigation="0"`, `pdf="0"`)
* Shortcode `[esecom_speisekarte_pdf text="Our menu as PDF"]` for a single download link, e.g. in the header or footer
* Currency symbol, its position and the decimal separator can be set (12,90 € or $12.90)
* Prices can also be text, e.g. "market price"

= For developers =

* Filter `esecom_speisekarte_pdf_logo` – path to a logo file for the cover (SVG/PNG/JPG), context `deckblatt` (cover)
* Filter `esecom_speisekarte_page_url` – URL of the menu page, linked in the editor
* Filter `esecom_speisekarte_staff_hidden_menus` – admin menu pages hidden for the "Menu editor" role
* Action `esecom_speisekarte_saved` – after every save
* WP-CLI: `wp speisekarte import <file.json>`, `wp speisekarte export`, `wp speisekarte pdf`, `wp speisekarte status`
* REST API under `/wp-json/esecom-speisekarte/v1` (only for users who may edit the menu)

The plugin comes in English and German.

== Installation ==

1. Install the plugin via "Plugins → Add New" or upload the folder `esecom-speisekarte` to `wp-content/plugins/`.
2. Activate the plugin.
3. Check print format, print sheet, currency and texts under "Menu → Settings".
4. Add your categories and dishes under "Menu".
5. Add the block "Menu" (or the shortcode `[esecom_speisekarte]`) to a page.

== Frequently Asked Questions ==

= Which print sheet should I choose? =

Choose the largest sheet your printer can handle. With 190 × 300 mm, A3 or SRA3 leaves enough room for bleed and crop marks. If your final size is exactly as wide as the sheet (e.g. 210 mm on A4), the plugin does not cut in that direction and leaves out the marks there.

= The dishes do not fit on the pages =

With "Automatic fit", the plugin uses the largest font size at which everything fits. If even the smallest size is not enough, the editor shows a warning. Hide or shorten dishes, or allow more pages in the settings.

= Can staff edit the menu without seeing the rest of WordPress? =

Yes. Give them the role "Menu editor". They are taken to the menu editor after login and only see the menu and their profile.

= The block already shows a PDF button – do I need the PDF shortcode? =

Not on the same page. The block "Menu" ends with a link to the PDF (switch it off in the block settings if you do not want it). Use `[esecom_speisekarte_pdf]` for a link somewhere else, e.g. in the header, footer or on the start page.

= The sticky category navigation hides headings below my theme's sticky header =

Set the height of your header as CSS variable, e.g. `.esk { --esk-sticky-top: 80px; }`. The navigation then sticks below the header and jumps to a category leave enough room. All colours can be changed the same way (`--esk-accent`, `--esk-text`, `--esk-muted`, `--esk-line`, `--esk-nav-bg`); the accent colour from the settings is used by default.

= Where are the PDFs stored? =

In `wp-content/uploads/speisekarte/`. They are created again whenever the menu or the settings are saved.

= Can I use my own fonts or several menus? =

Not yet. Several menus (e.g. lunch, drinks, seasonal), more designs and own fonts are planned.

== Screenshots ==

1. The editor on a phone: categories, dishes and the switch to hide a dish
2. Editing a dish
3. The menu on the website (block "Menu")
4. The PDF: cover and menu pages
5. The print version with bleed and crop marks
6. Settings: print format, prices and texts

== Source code ==

The source code is on GitHub: https://github.com/esecom/wp-speisekarte

== Third-party libraries and fonts ==

* mPDF (https://github.com/mpdf/mpdf) – GPL-2.0-only – creates the PDFs
* FPDI (https://github.com/Setasign/FPDI), psr/log, psr/http-message, myclabs/deep-copy, paragonie/random_compat – MIT
* DejaVu fonts (bundled with mPDF) – Bitstream Vera / DejaVu license
* Cormorant Garamond and Great Vibes – SIL Open Font License 1.1 (assets/fonts/OFL.txt)

The libraries are bundled under the namespace `ESEcom\Speisekarte\Vendor` so they do not clash with other plugins.

== Changelog ==

= 1.0.0 =
* First public version: phone-friendly editor with history, PDF for the website and print version with bleed and crop marks, automatic font size, block and shortcodes, currency settings, role "Menu editor", WP-CLI.

== Copyright ==

[ESeCom] Speisekarte – Copyright (C) 2026 ES eCommerce – https://es-ecommerce.de
Contact / support: support@esecom.de

This program is free software; you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation; either version 2 of the License, or (at your option) any later version.
