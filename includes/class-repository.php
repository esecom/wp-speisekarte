<?php
/**
 * Stores the menu as one structured document (categories with dishes) and keeps
 * a history of the last revisions for restoring.
 *
 * The data keys are German (kategorien, gerichte, preis …); they are stored data and stay stable.
 *
 * @package ESEcom\Speisekarte
 */

namespace ESEcom\Speisekarte;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Datenhaltung der Speisekarte.
 */
class Repository {

	const OPTION = 'esecom_speisekarte';

	const OPTION_HISTORY = 'esecom_speisekarte_verlauf';

	/** Anzahl der Fassungen im Verlauf. */
	const HISTORY_SIZE = 30;

	/** Erlaubte Umbrüche vor einer Kategorie im PDF. */
	const BREAKS = array( '', 'spalte', 'seite' );

	/**
	 * Aktuelle Speisekarte.
	 *
	 * @return array{revision:int, geaendert:string, geaendert_von:string, kategorien:array}
	 */
	public static function get(): array {
		$data = get_option( self::OPTION );

		if ( ! is_array( $data ) ) {
			$data = array();
		}

		return self::sanitize( $data ) + array(
			'revision'      => (int) ( $data['revision'] ?? 0 ),
			'geaendert'     => (string) ( $data['geaendert'] ?? '' ),
			'geaendert_von' => (string) ( $data['geaendert_von'] ?? '' ),
		);
	}

	/**
	 * Speichert eine neue Fassung. Die bisherige wandert in den Verlauf.
	 *
	 * @param array $input         Rohdaten (z. B. aus dem Editor).
	 * @param int   $base_revision Fassung, auf der die Änderung beruht (Schutz gegen gleichzeitiges Bearbeiten), -1 = ohne Prüfung.
	 * @return array Gespeicherte Speisekarte.
	 * @throws Conflict_Exception Wenn inzwischen jemand anderes gespeichert hat.
	 */
	public static function save( array $input, int $base_revision = -1 ): array {
		$current = self::get();

		if ( $base_revision >= 0 && $base_revision !== $current['revision'] ) {
			throw new Conflict_Exception( $current ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- carries data, not output.
		}

		if ( $current['revision'] > 0 ) {
			self::push_history( $current );
		}

		$user = wp_get_current_user();
		$data = self::sanitize( $input ) + array(
			'revision'      => $current['revision'] + 1,
			'geaendert'     => current_time( 'mysql' ),
			'geaendert_von' => $user->exists() ? $user->display_name : 'WP-CLI',
		);

		update_option( self::OPTION, $data, false );

		/**
		 * Nach dem Speichern der Speisekarte (erzeugt u. a. das PDF neu).
		 *
		 * @param array $data Gespeicherte Speisekarte.
		 */
		do_action( 'esecom_speisekarte_saved', $data );

		return $data;
	}

	/**
	 * Verlauf (neueste zuerst), ohne die Inhalte.
	 *
	 * @return list<array{revision:int, geaendert:string, geaendert_von:string, gerichte:int}>
	 */
	public static function history(): array {
		$out = array();

		foreach ( self::history_raw() as $entry ) {
			$out[] = array(
				'revision'      => (int) $entry['revision'],
				'geaendert'     => (string) $entry['geaendert'],
				'geaendert_von' => (string) $entry['geaendert_von'],
				'gerichte'      => self::count_dishes( $entry ),
			);
		}

		return $out;
	}

	/**
	 * Eine Fassung aus dem Verlauf.
	 *
	 * @param int $revision Fassung.
	 */
	public static function history_entry( int $revision ): ?array {
		foreach ( self::history_raw() as $entry ) {
			if ( (int) $entry['revision'] === $revision ) {
				return $entry;
			}
		}

		return null;
	}

	/**
	 * Anzahl der Gerichte einer Fassung.
	 *
	 * @param array $data Speisekarte.
	 */
	public static function count_dishes( array $data ): int {
		$count = 0;

		foreach ( $data['kategorien'] ?? array() as $category ) {
			$count += count( $category['gerichte'] ?? array() );
		}

		return $count;
	}

	/**
	 * Nur sichtbare Kategorien und Gerichte (für Website und PDF).
	 *
	 * @param array $data Speisekarte.
	 * @return list<array>
	 */
	public static function visible_categories( array $data ): array {
		$out = array();

		foreach ( $data['kategorien'] ?? array() as $category ) {
			if ( empty( $category['aktiv'] ) ) {
				continue;
			}

			$category['gerichte'] = array_values(
				array_filter( $category['gerichte'], static fn( $dish ) => ! empty( $dish['aktiv'] ) )
			);

			if ( $category['gerichte'] || '' !== $category['hinweis'] ) {
				$out[] = $category;
			}
		}

		return $out;
	}

	/**
	 * Bereinigt die Struktur vollständig – nur bekannte Felder, nur Text.
	 *
	 * @param array $input Rohdaten.
	 * @return array{kategorien:list<array>}
	 */
	public static function sanitize( array $input ): array {
		$categories = array();

		foreach ( (array) ( $input['kategorien'] ?? array() ) as $category ) {
			if ( ! is_array( $category ) ) {
				continue;
			}

			$dishes = array();

			foreach ( (array) ( $category['gerichte'] ?? array() ) as $dish ) {
				if ( ! is_array( $dish ) ) {
					continue;
				}

				$name = self::text( $dish['name'] ?? '' );

				if ( '' === $name ) {
					continue;
				}

				$dishes[] = array(
					'id'            => self::id( $dish['id'] ?? '', 'g' ),
					'nr'            => self::text( $dish['nr'] ?? '', 10 ),
					'name'          => $name,
					'beschreibung'  => self::text( $dish['beschreibung'] ?? '', 300 ),
					'preis'         => self::price( $dish['preis'] ?? '' ),
					'kennzeichnung' => self::text( $dish['kennzeichnung'] ?? '', 40 ),
					'aktiv'         => ! isset( $dish['aktiv'] ) || (bool) $dish['aktiv'],
				);
			}

			$title = self::text( $category['titel'] ?? '' );

			if ( '' === $title ) {
				continue;
			}

			$break = (string) ( $category['umbruch'] ?? '' );

			$categories[] = array(
				'id'         => self::id( $category['id'] ?? '', 'k' ),
				'titel'      => $title,
				'untertitel' => self::text( $category['untertitel'] ?? '' ),
				'hinweis'    => self::text( $category['hinweis'] ?? '', 400 ),
				'umbruch'    => in_array( $break, self::BREAKS, true ) ? $break : '',
				'aktiv'      => ! isset( $category['aktiv'] ) || (bool) $category['aktiv'],
				'gerichte'   => $dishes,
			);
		}

		return array( 'kategorien' => $categories );
	}

	/**
	 * Normalize a price: "10.9" or "10,9" becomes "10,90" or "10.90" (decimal separator from the settings),
	 * free text such as "market price" stays as it is.
	 *
	 * @param mixed $value Input.
	 */
	public static function price( $value ): string {
		$value = self::text( $value, 30 );
		$plain = trim( preg_replace( '/[^\d.,]/u', '', $value ) );

		// Only digits plus currency symbols/spaces: treat as a number.
		if ( '' !== $plain && ! preg_match( '/\p{L}{2,}/u', str_replace( array( 'EUR', 'CHF', 'USD', 'GBP' ), '', $value ) ) && preg_match( '/^\d{1,5}([.,]\d{1,2})?$/', $plain ) ) {
			return number_format( (float) str_replace( ',', '.', $plain ), 2, (string) Settings::get( 'dezimal' ), '' );
		}

		return $value;
	}

	/**
	 * Einzeiliger Text, gekürzt.
	 *
	 * @param mixed $value Eingabe.
	 * @param int   $max   Höchstlänge.
	 */
	private static function text( $value, int $max = 120 ): string {
		$value = sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );

		return mb_substr( $value, 0, $max );
	}

	/**
	 * Stabile ID (für den Editor), sonst neu.
	 *
	 * @param mixed  $value  Vorhandene ID.
	 * @param string $prefix Präfix.
	 */
	private static function id( $value, string $prefix ): string {
		$value = is_string( $value ) ? $value : '';

		return preg_match( '/^[a-z0-9_-]{4,40}$/i', $value ) ? $value : $prefix . '-' . wp_generate_password( 10, false );
	}

	/**
	 * Verlauf roh.
	 *
	 * @return list<array>
	 */
	private static function history_raw(): array {
		$history = get_option( self::OPTION_HISTORY );

		return is_array( $history ) ? array_values( $history ) : array();
	}

	/**
	 * Fassung vorn in den Verlauf legen.
	 *
	 * @param array $entry Fassung.
	 */
	private static function push_history( array $entry ): void {
		$history = self::history_raw();
		array_unshift( $history, $entry );
		update_option( self::OPTION_HISTORY, array_slice( $history, 0, self::HISTORY_SIZE ), false );
	}
}
