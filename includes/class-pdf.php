<?php
/**
 * Creates two PDFs from the menu:
 * - speisekarte.pdf: final format without bleed (website, screen)
 * - speisekarte-druck.pdf: every page with bleed and crop marks, centred on a print sheet
 *   (print at actual size in the restaurant and cut at the marks to the final format).
 *
 * Text keeps SAFE_MARGIN distance to the cut everywhere, areas (cover) run into the bleed.
 * mPDF is bundled under the namespace ESEcom\Speisekarte\Vendor (Strauss).
 *
 * @package ESEcom\Speisekarte
 */

namespace ESEcom\Speisekarte;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PDF creation with mPDF.
 */
class Pdf {

	const DIR = 'speisekarte';

	const STATUS_OPTION = 'esecom_speisekarte_pdf';

	/** Sicherheitsabstand zum Schnitt (mm): Text bleibt so weit innerhalb des Endformats. */
	const SAFE_MARGIN = 14;

	/** Abstand der Schnittmarken vom Endformat (mm, zusätzlich zum Beschnitt) und ihre Länge. */
	const MARK_OFFSET = 2;

	const MARK_LENGTH = 6;

	/** Nicht bedruckbarer Rand üblicher Bürodrucker in mm (für Marken, wenn das Endformat bis an die Bogenkante reicht). */
	const PRINT_EDGE = 5;

	/** Kleinste Schrift, bei der „auto“ noch lieber verkleinert als Kategorien zu trennen (pt). */
	const MIN_UNSPLIT_SIZE = 10.5;

	/**
	 * Anzahl getrennter Kategorien im letzten layout()-Lauf.
	 *
	 * @var int
	 */
	private static int $splits = 0;

	/**
	 * Dotted line between dish and price (from the settings, used by category_html).
	 *
	 * @var bool
	 */
	private static bool $dots = false;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'esecom_speisekarte_saved', array( __CLASS__, 'generate_quietly' ) );
		add_action( 'update_option_' . Settings::OPTION, array( __CLASS__, 'generate_quietly' ) );
		add_action( 'add_option_' . Settings::OPTION, array( __CLASS__, 'generate_quietly' ) );
	}

	/**
	 * Erzeugen, Fehler nur festhalten (Speichern darf daran nicht scheitern).
	 */
	public static function generate_quietly(): void {
		try {
			self::generate();
		} catch ( \Throwable $e ) {
			$status           = get_option( self::STATUS_OPTION );
			$status           = is_array( $status ) ? $status : array();
			$status['fehler'] = $e->getMessage();
			update_option( self::STATUS_OPTION, $status, false );
		}
	}

	/**
	 * Beide PDFs erzeugen.
	 *
	 * @return array Status (Seiten, URLs, Zeitpunkt).
	 * @throws \RuntimeException Wenn mPDF fehlt oder das Verzeichnis nicht beschreibbar ist.
	 */
	public static function generate(): array {
		if ( ! class_exists( Vendor\Mpdf\Mpdf::class ) ) {
			throw new \RuntimeException( esc_html__( 'The PDF library is missing. Please reinstall the plugin.', 'esecom-speisekarte' ) );
		}

		$dir  = self::dir();
		$data = Repository::get();
		$set  = Settings::all();

		// mPDF reports harmless notices in column layout and SVG processing – they must not spoil a REST response.
		// Only notices, warnings and deprecations from the bundled library are swallowed while the PDF is created.
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			static function ( int $errno, string $errstr, string $errfile ): bool {
				return str_contains( $errfile, DIRECTORY_SEPARATOR . 'vendor-prefixed' . DIRECTORY_SEPARATOR );
			},
			E_NOTICE | E_WARNING | E_DEPRECATED | E_USER_NOTICE | E_USER_DEPRECATED
		);

		try {
			list( $size, $fits ) = self::font_size( $data, $set );

			$web   = self::render( $data, $set, $size, 0 );
			$pages = count( $web->pages );
			self::write( $web, $dir . '/speisekarte.pdf' );

			if ( 'keiner' !== $set['bogen'] ) {
				$bleed = self::render( $data, $set, $size, (int) $set['beschnitt'] );
				self::write( $bleed, $dir . '/tmp/beschnitt.pdf' );
				self::write( self::impose( $dir . '/tmp/beschnitt.pdf', $set ), $dir . '/speisekarte-druck.pdf' );
				wp_delete_file( $dir . '/tmp/beschnitt.pdf' );
			} else {
				wp_delete_file( $dir . '/speisekarte-druck.pdf' );
			}
		} finally {
			restore_error_handler();
		}

		update_option(
			self::STATUS_OPTION,
			array(
				'seiten'   => $pages,
				'schrift'  => $size,
				'passt'    => $fits,
				'erstellt' => current_time( 'mysql' ),
				'revision' => $data['revision'],
				'fehler'   => '',
			),
			false
		);

		return self::status();
	}

	/**
	 * Aktueller Stand der PDFs inkl. URLs (mit Zeitstempel gegen Browser-Cache).
	 */
	public static function status(): array {
		$status = get_option( self::STATUS_OPTION );
		$status = is_array( $status ) ? $status : array();
		$upload = wp_upload_dir();
		$base   = trailingslashit( $upload['basedir'] ) . self::DIR;
		$url    = trailingslashit( $upload['baseurl'] ) . self::DIR;
		$v      = rawurlencode( (string) strtotime( (string) ( $status['erstellt'] ?? '' ) ) );
		$set    = Settings::all();
		$target = (int) $set['inhaltsseiten'];

		$warning = '';
		if ( isset( $status['passt'] ) && ! $status['passt'] && $target > 0 ) {
			$warning = sprintf(
				/* translators: %d: number of pages */
				__( 'The dishes do not fit on %d pages, even in the smallest font size. Please hide or shorten dishes, or increase the number of pages in the settings.', 'esecom-speisekarte' ),
				$target
			);
		}

		return array(
			'seiten'    => (int) ( $status['seiten'] ?? 0 ),
			'schrift'   => (float) ( $status['schrift'] ?? 0 ),
			'erstellt'  => (string) ( $status['erstellt'] ?? '' ),
			'revision'  => (int) ( $status['revision'] ?? 0 ),
			'fehler'    => (string) ( $status['fehler'] ?? '' ),
			'warnung'   => $warning,
			'format'    => sprintf( '%d × %d mm', $set['breite'], $set['hoehe'] ),
			'bogen'     => isset( Settings::SHEETS[ $set['bogen'] ] ) ? Settings::SHEETS[ $set['bogen'] ][2] : '',
			'druck'     => self::print_hint( $set ),
			'url'       => file_exists( $base . '/speisekarte.pdf' ) ? $url . '/speisekarte.pdf?v=' . $v : '',
			'url_druck' => file_exists( $base . '/speisekarte-druck.pdf' ) ? $url . '/speisekarte-druck.pdf?v=' . $v : '',
		);
	}

	/**
	 * Grundschrift bestimmen. Bei „auto“ die größte Stufe, mit der die Gerichte
	 * auf die Ziel-Seitenzahl passen (nur Messen und Verteilen, kein Rendern des PDFs).
	 *
	 * @param array $data Speisekarte.
	 * @param array $set  Einstellungen.
	 * @return array{0: float, 1: bool} Schriftgröße, passt.
	 */
	public static function font_size( array $data, array $set ): array {
		$target = (int) $set['inhaltsseiten'];
		$pages  = static fn( float $size ): int => count( self::layout( $data, $set, $size ) );

		if ( 'auto' !== $set['schrift'] ) {
			$size = Settings::FONT_SIZES[ $set['schrift'] ] ?? 10.5;

			return array( $size, 0 === $target || $pages( $size ) <= $target );
		}

		if ( 0 === $target ) {
			return array( Settings::FONT_SIZES['gross'], true );
		}

		// 1. Wahl: größte Schrift (ab MIN_UNSPLIT_SIZE), bei der alles passt und keine Kategorie getrennt wird.
		// 2. Wahl: größte Schrift, bei der alles passt (Kategorien dürfen dann über Spalten laufen).
		$fallback = null;

		foreach ( Settings::AUTO_SIZES as $size ) {
			if ( $pages( $size ) > $target ) {
				continue;
			}

			if ( 0 === self::$splits && $size >= self::MIN_UNSPLIT_SIZE ) {
				return array( $size, true );
			}

			$fallback = $fallback ?? $size;

			if ( $size < self::MIN_UNSPLIT_SIZE ) {
				break;
			}
		}

		return null === $fallback ? array( (float) min( Settings::AUTO_SIZES ), false ) : array( $fallback, true );
	}

	/**
	 * Satzspiegel im Endformat (mm): Spaltenbreite/-höhe, Abstände.
	 *
	 * @param array $set Einstellungen.
	 */
	private static function frame( array $set ): array {
		$cols = max( 1, (int) $set['spalten'] );
		$gap  = 9;
		$full = (int) $set['breite'] - 2 * self::SAFE_MARGIN;
		// Satzbreite: schmalerer, mittig gestellter Textblock (0 = volle Breite).
		$inner = (int) ( $set['satzbreite'] ?? 0 ) > 0 ? min( $full, (int) $set['satzbreite'] ) : $full;

		return array(
			'cols'   => $cols,
			'gap'    => $gap,
			'x_off'  => ( $full - $inner ) / 2,
			'col_w'  => ( $inner - ( $cols - 1 ) * $gap ) / $cols,
			'col_h'  => (int) $set['hoehe'] - 2 * self::SAFE_MARGIN - 8, // unten Platz für die Seitenzahl.
			'spacer' => 6, // Abstand zwischen Kategorien.
		);
	}

	/**
	 * Verteilt die Kategorien auf Seiten und Spalten. Jede Kategorie bleibt in einer Spalte;
	 * ist sie länger als eine ganze Spalte, wird sie zwischen zwei Gerichten getrennt.
	 *
	 * @param array $data Speisekarte.
	 * @param array $set  Einstellungen.
	 * @param float $size Grundschrift.
	 * @return list<list<list<string>>> Seiten → Spalten → HTML-Blöcke.
	 */
	public static function layout( array $data, array $set, float $size ): array {
		$f          = self::frame( $set );
		self::$dots = ! empty( $set['punkte'] );
		$m          = self::measurer( $set, $size, $f['col_w'] );
		$height     = static function ( string $html ) use ( $m ): float {
			$m->AddPage();
			$y = $m->y;
			$m->WriteHTML( $html, Vendor\Mpdf\HTMLParserMode::HTML_BODY );

			return $m->y - $y;
		};

		$pages = array( array_fill( 0, $f['cols'], array() ) );
		$p     = 0;
		$c     = 0;
		$used  = 0.0;

		$next_column = static function () use ( &$pages, &$p, &$c, &$used, $f ): void {
			++$c;
			$used = 0.0;

			if ( $c >= $f['cols'] ) {
				$c = 0;
				++$p;
				$pages[ $p ] = array_fill( 0, $f['cols'], array() );
			}
		};
		$room        = static function () use ( &$used, $f ): float {
			return $f['col_h'] - $used - ( $used > 0 ? $f['spacer'] : 0 );
		};
		$place       = static function ( string $html, float $h ) use ( &$pages, &$p, &$c, &$used, $f ): void {
			$used               += ( $used > 0 ? $f['spacer'] : 0 ) + $h;
			$pages[ $p ][ $c ][] = $html;
		};

		$first        = true;
		self::$splits = 0;

		foreach ( Repository::visible_categories( $data ) as $category ) {
			if ( ! $first && 'seite' === $category['umbruch'] && ( $c > 0 || $used > 0 ) ) {
				$c = $f['cols'] - 1;
				$next_column();
			} elseif ( ! $first && 'spalte' === $category['umbruch'] && $used > 0 ) {
				$next_column();
			}
			$first = false;

			$html = self::category_html( $category );
			$h    = $height( $html );

			if ( $h > $room() && $h <= $f['col_h'] ) {
				$next_column();
			}

			if ( $h <= $room() ) {
				$place( $html, $h );
				continue;
			}

			// Länger als eine Spalte: zwischen Gerichten trennen, Kopf mindestens mit zwei Gerichten.
			++self::$splits;
			$dishes = $category['gerichte'];
			$part   = 0;

			while ( $dishes ) {
				$take  = 0;
				$fit   = null;
				$total = count( $dishes );

				while ( $take < $total ) {
					$try_html = self::category_html( $category, array_slice( $dishes, 0, $take + 1 ), $part > 0, $total === $take + 1 );
					$try_h    = $height( $try_html );

					if ( $try_h > $room() ) {
						break;
					}

					++$take;
					$fit = array( $try_html, $try_h );
				}

				if ( $take < min( 2, $total ) && $used > 0 ) {
					$next_column();
					continue;
				}

				if ( null === $fit ) { // nicht einmal ein Gericht passt in eine leere Spalte – trotzdem setzen.
					$take = 1;
					$fit  = array( self::category_html( $category, array_slice( $dishes, 0, 1 ), $part > 0, 1 === $total ), $f['col_h'] );
				}

				$place( $fit[0], $fit[1] );
				$dishes = array_slice( $dishes, $take );
				++$part;

				if ( $dishes ) {
					$next_column();
				}
			}
		}

		$closing = self::closing_html( $set );
		$h       = $height( $closing );

		if ( $h > $room() ) {
			$next_column();
		}
		$place( $closing, $h );

		// Leere Seiten am Ende (z. B. nach einem Spaltenwechsel) entfernen.
		$last = end( $pages );
		while ( false !== $last && ! array_filter( $last ) && array_key_last( $pages ) > 0 ) {
			array_pop( $pages );
			$last = end( $pages );
		}

		return $pages;
	}

	/**
	 * MPDF instance for measuring: one column wide, very tall, without margins.
	 *
	 * @param array $set   Einstellungen.
	 * @param float $size  Grundschrift.
	 * @param float $width Spaltenbreite (mm).
	 */
	private static function measurer( array $set, float $size, float $width ): Vendor\Mpdf\Mpdf {
		$m = self::mpdf( array( $width, 3000 ), 0 );
		$m->WriteHTML( self::css( $set, $size ), Vendor\Mpdf\HTMLParserMode::HEADER_CSS );

		return $m;
	}

	/**
	 * Gemeinsame mPDF-Konfiguration (Schriften des Plugins).
	 *
	 * @param array $format Seitenformat in mm.
	 * @param float $margin Ränder.
	 */
	private static function mpdf( array $format, float $margin ): Vendor\Mpdf\Mpdf {
		$config = new Vendor\Mpdf\Config\ConfigVariables();
		$fonts  = new Vendor\Mpdf\Config\FontVariables();

		return new Vendor\Mpdf\Mpdf(
			array(
				'mode'             => 'utf-8',
				'format'           => $format,
				'tempDir'          => self::dir() . '/tmp',
				'fontDir'          => array_merge( $config->getDefaults()['fontDir'], array( ESECOM_SPEISEKARTE_DIR . 'assets/fonts' ) ),
				'fontdata'         => $fonts->getDefaults()['fontdata'] + array(
					// useOTL: OpenType-Funktionen aktiv, damit Versalziffern (lnum) statt springender Mediävalziffern möglich sind.
					'cormorant'  => array(
						'R'      => 'CormorantGaramond-500.ttf',
						'B'      => 'CormorantGaramond-700.ttf',
						'I'      => 'CormorantGaramond-500i.ttf',
						'BI'     => 'CormorantGaramond-500i.ttf',
						'useOTL' => 0xFF,
					),
					'cormorantl' => array(
						'R'      => 'CormorantGaramond-400.ttf',
						'I'      => 'CormorantGaramond-400i.ttf',
						'useOTL' => 0xFF,
					),
					'greatvibes' => array( 'R' => 'GreatVibes-400.ttf' ),
				),
				'default_font'     => 'cormorant',
				'margin_left'      => $margin,
				'margin_right'     => $margin,
				'margin_top'       => $margin,
				'margin_bottom'    => $margin,
				'margin_header'    => 0,
				'margin_footer'    => 0,
				'useSubstitutions' => true,
				'autoScriptToLang' => false,
			)
		);
	}

	/**
	 * Ein PDF im Endformat (+ optional Beschnitt rundum) aufbauen.
	 *
	 * @param array $data  Speisekarte.
	 * @param array $set   Einstellungen.
	 * @param float $size  Grundschrift in pt.
	 * @param int   $bleed Beschnitt in mm (0 = reines Endformat).
	 */
	public static function render( array $data, array $set, float $size, int $bleed ): Vendor\Mpdf\Mpdf {
		$w    = (int) $set['breite'];
		$h    = (int) $set['hoehe'];
		$f    = self::frame( $set );
		$mpdf = self::mpdf( array( $w + 2 * $bleed, $h + 2 * $bleed ), self::SAFE_MARGIN + $bleed );

		$mpdf->SetTitle( $set['restaurant'] . ' – ' . $set['deckblatt_titel'] );
		$mpdf->SetAuthor( $set['restaurant'] );
		$mpdf->SetCreator( 'ESeCom Speisekarte ' . ESECOM_SPEISEKARTE_VERSION );
		$mpdf->SetAutoPageBreak( false );
		$mpdf->WriteHTML( self::css( $set, $size ), Vendor\Mpdf\HTMLParserMode::HEADER_CSS );

		if ( $set['deckblatt'] ) {
			self::cover( $mpdf, $set, $bleed );
		}

		$pages = self::layout( $data, $set, $size );
		$x0    = $bleed + self::SAFE_MARGIN;
		$y0    = $bleed + self::SAFE_MARGIN;

		foreach ( $pages as $i => $columns ) {
			$mpdf->AddPage();

			foreach ( $columns as $c => $blocks ) {
				if ( ! $blocks ) {
					continue;
				}

				$html = implode( '<div style="height: ' . $f['spacer'] . 'mm; font-size: 1pt;">&nbsp;</div>', $blocks );
				$mpdf->WriteFixedPosHTML( $html, $x0 + $f['x_off'] + $c * ( $f['col_w'] + $f['gap'] ), $y0, $f['col_w'], $f['col_h'] + 2, 'auto' );
			}

			if ( $set['seitenzahlen'] ) {
				$mpdf->WriteFixedPosHTML( '<div class="fuss">– ' . ( $i + 1 ) . ' –</div>', $bleed, $bleed + $h - self::SAFE_MARGIN + 2, $w, 6 );
			}
		}

		return $mpdf;
	}

	/**
	 * Deckblatt direkt zeichnen: Fläche bis in den Beschnitt, doppelter Rahmen, Logo, Titel.
	 *
	 * @param Vendor\Mpdf\Mpdf $mpdf  Dokument.
	 * @param array            $set   Einstellungen.
	 * @param int              $bleed Beschnitt.
	 */
	private static function cover( Vendor\Mpdf\Mpdf $mpdf, array $set, int $bleed ): void {
		$w     = (int) $set['breite'];
		$h     = (int) $set['hoehe'];
		$rgb   = sscanf( $set['farbe'], '#%02x%02x%02x' );
		$light = array( 233, 217, 191 );

		$mpdf->AddPage();
		$mpdf->SetFillColor( $rgb[0], $rgb[1], $rgb[2] );
		$mpdf->Rect( 0, 0, $w + 2 * $bleed, $h + 2 * $bleed, 'F' );

		$mpdf->SetDrawColor( $light[0], $light[1], $light[2] );
		$mpdf->SetLineWidth( 0.35 );
		$mpdf->Rect( $bleed + 8, $bleed + 8, $w - 16, $h - 16, 'D' );
		$mpdf->SetLineWidth( 0.15 );
		$mpdf->Rect( $bleed + 10, $bleed + 10, $w - 20, $h - 20, 'D' );

		$logo   = self::logo( 'deckblatt' );
		$logo_w = round( $w * 0.62 );
		$top    = $bleed + $h * 0.3;

		if ( $logo ) {
			$mpdf->Image( $logo, $bleed + ( $w - $logo_w ) / 2, $top, $logo_w, 0 );
			$top += $logo_w * 0.56 + 8;
		} else {
			$mpdf->WriteFixedPosHTML( '<div class="deck-name">' . esc_html( $set['restaurant'] ) . '</div>', $bleed, $top, $w, 40 );
			$top += 40;
		}

		$mpdf->WriteFixedPosHTML( '<div class="deck-orn">———— ❦ ————</div>', $bleed, $top, $w, 10 );
		$mpdf->WriteFixedPosHTML( '<div class="deck-titel">' . esc_html( $set['deckblatt_titel'] ) . '</div>', $bleed, $top + 10, $w, 30 );

		if ( '' !== $set['deckblatt_zusatz'] ) {
			$mpdf->WriteFixedPosHTML( '<div class="deck-zusatz">' . esc_html( $set['deckblatt_zusatz'] ) . '</div>', $bleed, $bleed + $h - 26, $w, 8 );
		}
	}

	/**
	 * Gestaltung.
	 *
	 * @param array $set Einstellungen.
	 * @param float $b   Grundschrift in pt.
	 */
	private static function css( array $set, float $b ): string {
		$c = $set['farbe'];

		return '
			body { font-family: cormorant; font-size: ' . $b . 'pt; color: #231d1a; line-height: 1.2; }
			body, div, p, td, span { font-feature-settings: \'lnum\' 1, \'tnum\' 1; }
			.kat-titel { font-family: greatvibes; font-size: ' . ( $b * 2.5 ) . 'pt; color: ' . $c . '; text-align: center; line-height: 1; }
			.kat-unter { font-family: cormorantl; font-size: ' . ( $b * 0.72 ) . 'pt; letter-spacing: 2.5pt; text-transform: uppercase; text-align: center; color: #5b514b; margin: 1mm 0 0 0; }
			.orn { text-align: center; color: ' . $c . '; font-family: dejavusans; font-size: ' . ( $b * 0.6 ) . 'pt; margin: 1.2mm 0 3mm 0; }
			table.ger { width: 100%; border-collapse: collapse; }
			table.ger td { vertical-align: top; padding: 0 0 ' . round( $b * 0.21, 2 ) . 'mm 0; }
			td.nr { width: ' . round( $b * 0.7, 1 ) . 'mm; color: ' . $c . '; font-size: ' . ( $b * 0.82 ) . 'pt; padding-top: 0.4mm; }
			td.preis { width: ' . round( $b * 1.6, 1 ) . 'mm; text-align: right; white-space: nowrap; }
			.name { font-weight: bold; }
			dottab { color: #9a8f88; }
			.kz { font-size: ' . ( $b * 0.62 ) . 'pt; color: #5b514b; }
			.besch { font-family: cormorantl; font-style: italic; font-size: ' . ( $b * 0.86 ) . 'pt; color: #4a413c; }
			.hinweis { font-style: italic; font-size: ' . ( $b * 0.84 ) . 'pt; text-align: center; color: #4a413c; margin: 0.5mm 3mm 0 3mm; }
			.schluss { text-align: center; font-size: ' . ( $b * 0.86 ) . 'pt; color: #4a413c; margin-top: 2mm; }
			.legende { font-family: cormorantl; font-size: ' . ( $b * 0.72 ) . 'pt; color: #4a413c; margin-top: 3mm; }
			.fuss { text-align: center; font-size: 8pt; color: #7a6f68; }
			.deck-orn { text-align: center; font-family: dejavusans; font-size: 9pt; color: #e9d9bf; }
			.deck-titel { text-align: center; font-family: greatvibes; font-size: 40pt; color: #ffffff; }
			.deck-zusatz { text-align: center; font-family: cormorantl; font-size: 9pt; letter-spacing: 3pt; color: #f1e6d6; }
			.deck-name { text-align: center; font-family: greatvibes; font-size: 56pt; color: #ffffff; }
		';
	}

	/**
	 * Schluss: Zierlinie, Preishinweis, Kennzeichnung.
	 *
	 * @param array $set Einstellungen.
	 */
	private static function closing_html( array $set ): string {
		$out = '<div class="orn">———— ❦ ————</div>';

		if ( '' !== $set['fusszeile'] ) {
			$out .= '<div class="schluss">' . esc_html( $set['fusszeile'] ) . '</div>';
		}

		if ( '' !== trim( $set['legende'] ) ) {
			$out .= '<div class="legende">' . nl2br( esc_html( $set['legende'] ) ) . '</div>';
		}

		return $out;
	}

	/**
	 * Eine Kategorie (oder ein Teil davon) als Tabelle.
	 *
	 * @param array      $category  Kategorie.
	 * @param array|null $dishes    Teilmenge der Gerichte (null = alle).
	 * @param bool       $continued Fortsetzung aus der vorigen Spalte.
	 * @param bool       $with_hint Hinweis anhängen.
	 */
	private static function category_html( array $category, ?array $dishes = null, bool $continued = false, bool $with_hint = true ): string {
		// Kopf außerhalb der Tabelle: in Tabellenzellen ignoriert mPDF text-align beim festen Positionieren.
		$html = '<div class="kat-titel">' . esc_html( $category['titel'] ) . '</div>';

		if ( '' !== $category['untertitel'] || $continued ) {
			$sub   = trim( $category['untertitel'] . ( $continued ? ' · ' . __( 'continued', 'esecom-speisekarte' ) : '' ), ' ·' );
			$html .= '<div class="kat-unter">' . esc_html( $sub ) . '</div>';
		}

		$html .= '<div class="orn">——— ❦ ———</div>';
		$html .= '<table class="ger">';

		foreach ( $dishes ?? $category['gerichte'] as $dish ) {
			$name = '<span class="name">' . esc_html( $dish['name'] ) . '</span>';

			if ( '' !== $dish['kennzeichnung'] ) {
				$name .= ' <sup class="kz">' . esc_html( $dish['kennzeichnung'] ) . '</sup>';
			}

			$besch = '' !== $dish['beschreibung'] ? '<span class="besch">' . esc_html( $dish['beschreibung'] ) . '</span>' : '';

			if ( self::$dots && '' !== $dish['preis'] ) {
				// Punktlinie: Name … Preis in einer Zeile, Beschreibung darunter.
				$html .= '<tr><td class="nr">' . esc_html( $dish['nr'] ) . '</td><td colspan="2"><div class="zeile">' . $name . '<dottab outdent="0" /><span class="preis">' . esc_html( $dish['preis'] ) . '</span></div>'
					. ( $besch ? '<div>' . $besch . '</div>' : '' ) . '</td></tr>';
				continue;
			}

			$html .= '<tr><td class="nr">' . esc_html( $dish['nr'] ) . '</td><td>' . $name . ( $besch ? '<br />' . $besch : '' )
				. '</td><td class="preis">' . esc_html( $dish['preis'] ) . '</td></tr>';
		}

		$html .= '</table>';

		if ( $with_hint && '' !== $category['hinweis'] ) {
			$html .= '<div class="hinweis">' . esc_html( $category['hinweis'] ) . '</div>';
		}

		return $html;
	}

	/**
	 * Lage des Endformats auf dem Druckbogen: Bogengröße, Position und welche Kanten geschnitten werden.
	 * Ist das Endformat in einer Richtung so groß wie der Bogen (z. B. 297 mm hoch auf A4), wird dort
	 * nicht geschnitten – die Bogenkante ist die Endkante, Beschnitt und Marken entfallen in dieser Richtung.
	 *
	 * @param array $set Einstellungen.
	 * @return array{sw: float, sh: float, x0: float, y0: float, cut_x: bool, cut_y: bool, name: string}
	 */
	public static function sheet( array $set ): array {
		$sheet = Settings::SHEETS[ $set['bogen'] ] ?? Settings::SHEETS['a3'];
		$w     = (int) $set['breite'];
		$h     = (int) $set['hoehe'];
		$b     = (int) $set['beschnitt'];
		$sw    = $sheet[0];
		$sh    = $sheet[1];

		// Querformat, falls das Endformat hochkant nicht auf den Bogen passt.
		if ( $w > $sw && $h <= $sw ) {
			list( $sw, $sh ) = array( $sh, $sw );
		}

		return array(
			'sw'    => $sw,
			'sh'    => $sh,
			'x0'    => ( $sw - $w ) / 2,
			'y0'    => ( $sh - $h ) / 2,
			'cut_x' => $w + 2 * $b <= $sw,
			'cut_y' => $h + 2 * $b <= $sh,
			'name'  => $sheet[2],
		);
	}

	/**
	 * Druckhinweis in einem Satz (für die Druckvorlage und den Editor).
	 *
	 * @param array $set Einstellungen.
	 */
	public static function print_hint( array $set ): string {
		if ( ! isset( Settings::SHEETS[ $set['bogen'] ] ) ) {
			return '';
		}

		$s = self::sheet( $set );
		if ( $s['cut_x'] && $s['cut_y'] ) {
			/* translators: 1: width in mm, 2: height in mm */
			$cut = sprintf( __( 'cut at the crop marks to %1$d × %2$d mm', 'esecom-speisekarte' ), $set['breite'], $set['hoehe'] );
		} elseif ( $s['cut_x'] ) {
			/* translators: %d: width in mm */
			$cut = sprintf( __( 'cut only left and right at the crop marks to a width of %d mm', 'esecom-speisekarte' ), $set['breite'] );
		} elseif ( $s['cut_y'] ) {
			/* translators: %d: height in mm */
			$cut = sprintf( __( 'cut only top and bottom at the crop marks to a height of %d mm', 'esecom-speisekarte' ), $set['hoehe'] );
		} else {
			$cut = __( 'no cutting needed', 'esecom-speisekarte' );
		}

		/* translators: 1: print sheet, e.g. "A3 (297 × 420 mm)", 2: cutting instruction */
		return sprintf( __( 'Print on %1$s at actual size (100 %%, not "fit to page"), then %2$s.', 'esecom-speisekarte' ), $s['name'], $cut );
	}

	/**
	 * Ausschießen: jede Seite (mit Beschnitt) mittig auf den Druckbogen, Schnittmarken an den
	 * Schnittkanten, Hinweiszeile für den Druck (wenn unter dem Endformat Platz ist).
	 *
	 * @param string $source PDF mit Beschnitt.
	 * @param array  $set    Einstellungen.
	 */
	private static function impose( string $source, array $set ): Vendor\Mpdf\Mpdf {
		$s   = self::sheet( $set );
		$w   = (int) $set['breite'];
		$h   = (int) $set['hoehe'];
		$b   = (int) $set['beschnitt'];
		$sw  = $s['sw'];
		$sh  = $s['sh'];
		$x0  = $s['x0']; // Endformat links oben.
		$y0  = $s['y0'];
		$gap = $b + self::MARK_OFFSET;
		$len = self::MARK_LENGTH;

		$mpdf = new Vendor\Mpdf\Mpdf(
			array(
				'mode'         => 'utf-8',
				'format'       => array( $sw, $sh ),
				'tempDir'      => self::dir() . '/tmp',
				'default_font' => 'dejavusans',
			)
		);
		$mpdf->SetTitle( $set['restaurant'] . ' – ' . $set['deckblatt_titel'] . ' (' . __( 'print version', 'esecom-speisekarte' ) . ')' );
		$mpdf->SetAutoPageBreak( false );
		$mpdf->SetCreator( 'ESeCom Speisekarte ' . ESECOM_SPEISEKARTE_VERSION );

		/*
		 * Marke für einen Schnitt bei Position $pos entlang einer Achse: außerhalb des Endformats
		 * (mit Abstand zum Beschnitt), sonst – wenn das Endformat dort bis an die Bogenkante reicht –
		 * vom bedruckbaren Rand nach innen, direkt auf der Schnittlinie.
		 */
		$marks = static function ( Vendor\Mpdf\Mpdf $mpdf, bool $vertical, float $pos ) use ( $x0, $y0, $w, $h, $sw, $sh, $gap, $len ): void {
			$start = $vertical ? $y0 : $x0;
			$size  = $vertical ? $h : $w;
			$total = $vertical ? $sh : $sw;

			if ( $start - $gap - $len >= 0 ) {
				$segments = array( array( $start - $gap, $start - $gap - $len ), array( $start + $size + $gap, $start + $size + $gap + $len ) );
			} else {
				$segments = array( array( self::PRINT_EDGE, self::PRINT_EDGE + $len ), array( $total - self::PRINT_EDGE, $total - self::PRINT_EDGE - $len ) );
			}

			foreach ( $segments as $seg ) {
				if ( $vertical ) {
					$mpdf->Line( $pos, $seg[0], $pos, $seg[1] );
				} else {
					$mpdf->Line( $seg[0], $pos, $seg[1], $pos );
				}
			}
		};

		$count = $mpdf->setSourceFile( $source );
		$hint  = self::print_hint( $set );

		for ( $i = 1; $i <= $count; $i++ ) {
			$mpdf->AddPage();
			// Beschnitt, der über die Bogenkante hinausragt (ungeschnittene Richtung), fällt einfach weg.
			$mpdf->useTemplate( $mpdf->importPage( $i ), $x0 - $b, $y0 - $b, $w + 2 * $b, $h + 2 * $b );

			$mpdf->SetDrawColor( 0, 0, 0 );
			$mpdf->SetLineWidth( 0.1 );

			if ( $s['cut_x'] ) {
				$marks( $mpdf, true, $x0 );
				$marks( $mpdf, true, $x0 + $w );
			}
			if ( $s['cut_y'] ) {
				$marks( $mpdf, false, $y0 );
				$marks( $mpdf, false, $y0 + $h );
			}

			// Hinweiszeile nur, wenn unter dem Endformat (samt Beschnitt) Platz ist.
			if ( $sh - 9 > $y0 + $h + $b + 2 ) {
				$mpdf->SetFont( 'dejavusans', '', 6.5 );
				$mpdf->SetTextColor( 90, 90, 90 );
				$mpdf->SetXY( 0, $sh - 9 );
				$mpdf->Cell(
					$sw,
					4,
					sprintf(
						/* translators: 1: menu title, 2: page, 3: number of pages, 4: width in mm, 5: height in mm, 6: print instruction, 7: date and time */
						__( '%1$s – page %2$d/%3$d · final size %4$d × %5$d mm · %6$s · %7$s', 'esecom-speisekarte' ),
						$set['deckblatt_titel'],
						$i,
						$count,
						$w,
						$h,
						$hint,
						wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) )
					),
					0,
					0,
					'C'
				);
			}
		}

		return $mpdf;
	}

	/**
	 * Logo-Datei (Pfad). Das Theme kann per Filter eine passende Fassung liefern
	 * (z. B. weißes SVG für das farbige Deckblatt).
	 *
	 * @param string $context Einsatzort, derzeit „deckblatt“.
	 */
	private static function logo( string $context ): string {
		$file = '';
		$id   = (int) Settings::get( 'logo_id' );

		if ( $id ) {
			$file = (string) get_attached_file( $id );
		}

		/**
		 * Logo für das PDF (lokaler Dateipfad, SVG/PNG/JPG).
		 *
		 * @param string $file    Pfad oder leer.
		 * @param string $context Einsatzort.
		 */
		$file = (string) apply_filters( 'esecom_speisekarte_pdf_logo', $file, $context );

		return '' !== $file && is_readable( $file ) ? $file : '';
	}

	/**
	 * Ausgabeverzeichnis (wird angelegt).
	 *
	 * @throws \RuntimeException Wenn nicht beschreibbar.
	 */
	private static function dir(): string {
		$upload = wp_upload_dir();
		$dir    = trailingslashit( $upload['basedir'] ) . self::DIR;

		if ( ! wp_mkdir_p( $dir . '/tmp' ) ) {
			throw new \RuntimeException( esc_html( sprintf( /* translators: %s: directory */ __( 'The directory for the PDF is not writable: %s', 'esecom-speisekarte' ), $dir ) ) );
		}

		// Temporäre mPDF-Dateien nicht auflisten/ausliefern.
		if ( ! file_exists( $dir . '/tmp/.htaccess' ) ) {
			file_put_contents( $dir . '/tmp/.htaccess', "Require all denied\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $dir . '/tmp/index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		return $dir;
	}

	/**
	 * Atomar schreiben, damit Besucher nie ein halbes PDF bekommen.
	 *
	 * @param Vendor\Mpdf\Mpdf $mpdf Dokument.
	 * @param string           $file Ziel.
	 */
	private static function write( Vendor\Mpdf\Mpdf $mpdf, string $file ): void {
		$tmp = $file . '.tmp';
		$mpdf->Output( $tmp, Vendor\Mpdf\Output\Destination::FILE );
		rename( $tmp, $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
	}
}
