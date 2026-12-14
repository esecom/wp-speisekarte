<?php
/**
 * Menu settings (print format, design, texts, prices).
 *
 * The option keys are German for historical reasons; they are stored data and stay stable.
 *
 * @package ESEcom\Speisekarte
 */

namespace ESEcom\Speisekarte;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Access to the settings with defaults.
 */
class Settings {

	const OPTION = 'esecom_speisekarte_einstellungen';

	/** Print sheets in mm (width × height) the final format is placed on with crop marks. */
	const SHEETS = array(
		'a4'   => array( 210, 297, 'A4 (210 × 297 mm)' ),
		'a3'   => array( 297, 420, 'A3 (297 × 420 mm)' ),
		'sra4' => array( 225, 320, 'SRA4 (225 × 320 mm)' ),
		'sra3' => array( 320, 450, 'SRA3 (320 × 450 mm)' ),
	);

	/** Fixed base font sizes in pt; "auto" picks the largest one that fits the target page count. */
	const FONT_SIZES = array(
		'klein'  => 9.5,
		'normal' => 10.5,
		'gross'  => 11.5,
	);

	/** Steps for "auto" (largest first). */
	const AUTO_SIZES = array( 13, 12.5, 12, 11.5, 11, 10.5, 10, 9.5, 9 );

	/**
	 * Defaults.
	 */
	public static function defaults(): array {
		return array(
			'restaurant'       => get_bloginfo( 'name' ),
			'deckblatt'        => true,
			'deckblatt_titel'  => __( 'Menu', 'esecom-speisekarte' ),
			'deckblatt_zusatz' => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'logo_id'          => 0,
			'farbe'            => '#7d1d2c',
			'breite'           => 190,
			'hoehe'            => 300,
			'beschnitt'        => 3,
			'bogen'            => 'a3',
			'spalten'          => 2,
			'satzbreite'       => 0,
			'punkte'           => false,
			'schrift'          => 'auto',
			'inhaltsseiten'    => 3,
			'seitenzahlen'     => true,
			'fusszeile'        => __( 'All prices include service and VAT.', 'esecom-speisekarte' ),
			'legende'          => '',
			'waehrung'         => self::default_currency(),
			'waehrung_pos'     => 'after',
			'dezimal'          => self::default_decimal(),
		);
	}

	/**
	 * All settings.
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION );

		return wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * Sanitizing for the Settings API.
	 *
	 * @param mixed $input Form data.
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$d     = self::defaults();
		$color = sanitize_hex_color( $input['farbe'] ?? '' );
		$sheet = (string) ( $input['bogen'] ?? '' );
		$font  = (string) ( $input['schrift'] ?? '' );

		return array(
			'restaurant'       => sanitize_text_field( $input['restaurant'] ?? $d['restaurant'] ),
			'deckblatt'        => ! empty( $input['deckblatt'] ),
			'deckblatt_titel'  => sanitize_text_field( $input['deckblatt_titel'] ?? $d['deckblatt_titel'] ),
			'deckblatt_zusatz' => sanitize_text_field( $input['deckblatt_zusatz'] ?? '' ),
			'logo_id'          => absint( $input['logo_id'] ?? 0 ),
			'farbe'            => $color ? $color : $d['farbe'],
			'breite'           => min( 420, max( 90, absint( $input['breite'] ?? $d['breite'] ) ) ),
			'hoehe'            => min( 600, max( 120, absint( $input['hoehe'] ?? $d['hoehe'] ) ) ),
			'beschnitt'        => min( 5, absint( $input['beschnitt'] ?? $d['beschnitt'] ) ),
			'bogen'            => isset( self::SHEETS[ $sheet ] ) || 'keiner' === $sheet ? $sheet : $d['bogen'],
			'spalten'          => in_array( (int) ( $input['spalten'] ?? 0 ), array( 1, 2 ), true ) ? (int) $input['spalten'] : $d['spalten'],
			'satzbreite'       => min( 400, absint( $input['satzbreite'] ?? 0 ) ),
			'punkte'           => ! empty( $input['punkte'] ),
			'schrift'          => isset( self::FONT_SIZES[ $font ] ) || 'auto' === $font ? $font : $d['schrift'],
			'inhaltsseiten'    => min( 20, absint( $input['inhaltsseiten'] ?? $d['inhaltsseiten'] ) ),
			'seitenzahlen'     => ! empty( $input['seitenzahlen'] ),
			'fusszeile'        => sanitize_text_field( $input['fusszeile'] ?? '' ),
			'legende'          => sanitize_textarea_field( $input['legende'] ?? '' ),
			'waehrung'         => mb_substr( sanitize_text_field( $input['waehrung'] ?? $d['waehrung'] ), 0, 6 ),
			'waehrung_pos'     => 'before' === ( $input['waehrung_pos'] ?? '' ) ? 'before' : 'after',
			'dezimal'          => '.' === ( $input['dezimal'] ?? '' ) ? '.' : ',',
		);
	}

	/**
	 * Price with currency for the website ("12,90 €", "$12.90"); free text ("market price") stays as it is.
	 *
	 * @param string $price Stored price.
	 */
	public static function price_label( string $price ): string {
		if ( ! preg_match( '/^\d+[.,]\d{2}$/', $price ) ) {
			return $price;
		}

		$currency = (string) self::get( 'waehrung' );

		if ( '' === $currency ) {
			return $price;
		}

		return 'before' === self::get( 'waehrung_pos' ) ? $currency . $price : $price . "\u{00A0}" . $currency;
	}

	/**
	 * Default currency symbol from the site language.
	 */
	private static function default_currency(): string {
		$locale = get_locale();

		if ( in_array( $locale, array( 'en_US', 'es_MX', 'en_CA', 'en_AU', 'en_NZ' ), true ) ) {
			return '$';
		}

		if ( 'en_GB' === $locale ) {
			return '£';
		}

		if ( in_array( $locale, array( 'de_CH', 'de_CH_informal' ), true ) ) {
			return 'CHF';
		}

		return '€';
	}

	/**
	 * Default decimal separator from the site language.
	 */
	private static function default_decimal(): string {
		global $wp_locale;

		if ( isset( $wp_locale->number_format['decimal_point'] ) && '.' === $wp_locale->number_format['decimal_point'] ) {
			return '.';
		}

		return str_starts_with( get_locale(), 'en' ) ? '.' : ',';
	}
}
