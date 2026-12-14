<?php
/**
 * WP-CLI: import/export the menu, create the PDF.
 *
 * @package ESEcom\Speisekarte
 */

namespace ESEcom\Speisekarte;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manage the menu.
 */
class Cli {

	/**
	 * Import the menu from a JSON file (replaces the current one, which stays in the history).
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : JSON with {"kategorien": [...]}
	 *
	 * @param array $args Arguments.
	 */
	public function import( array $args ): void {
		if ( ! is_readable( $args[0] ) ) {
			\WP_CLI::error( 'File not found: ' . $args[0] );
		}

		$json = file_get_contents( $args[0] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data = json_decode( (string) $json, true );

		if ( ! is_array( $data ) ) {
			\WP_CLI::error( 'Not a valid JSON file.' );
		}

		$saved = Repository::save( $data );
		\WP_CLI::success( sprintf( 'Revision %d saved: %d categories, %d dishes.', $saved['revision'], count( $saved['kategorien'] ), Repository::count_dishes( $saved ) ) );
		$this->status();
	}

	/**
	 * Print the menu as JSON.
	 */
	public function export(): void {
		$data = Repository::get();
		\WP_CLI::line( (string) wp_json_encode( array( 'kategorien' => $data['kategorien'] ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Create the PDFs again.
	 */
	public function pdf(): void {
		Pdf::generate();
		$this->status();
	}

	/**
	 * State of the PDFs.
	 */
	public function status(): void {
		$s = Pdf::status();

		if ( '' !== $s['fehler'] ) {
			\WP_CLI::warning( 'PDF error: ' . $s['fehler'] );
		}

		\WP_CLI::line( sprintf( 'PDF: %d pages, %s, created %s', $s['seiten'], $s['format'], $s['erstellt'] ) );
		\WP_CLI::line( 'Web:   ' . $s['url'] );
		\WP_CLI::line( 'Print: ' . $s['url_druck'] );
	}
}
