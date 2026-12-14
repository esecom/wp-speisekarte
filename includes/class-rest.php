<?php
/**
 * REST API for the editor (only logged-in users with the capability to edit the menu).
 *
 * @package ESEcom\Speisekarte
 */

namespace ESEcom\Speisekarte;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Routes under /wp-json/esecom-speisekarte/v1.
 */
class Rest {

	const NS = 'esecom-speisekarte/v1';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Routen registrieren.
	 */
	public static function routes(): void {
		$auth = static fn() => current_user_can( ESECOM_SPEISEKARTE_CAP );

		register_rest_route(
			self::NS,
			'/karte',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'get_menu' ),
					'permission_callback' => $auth,
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( __CLASS__, 'save_menu' ),
					'permission_callback' => $auth,
				),
			)
		);

		register_rest_route(
			self::NS,
			'/pdf',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'regenerate_pdf' ),
				'permission_callback' => $auth,
			)
		);

		register_rest_route(
			self::NS,
			'/verlauf',
			array(
				'methods'             => 'GET',
				'callback'            => static fn() => rest_ensure_response( Repository::history() ),
				'permission_callback' => $auth,
			)
		);

		register_rest_route(
			self::NS,
			'/verlauf/(?P<revision>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_history_entry' ),
				'permission_callback' => $auth,
			)
		);
	}

	/**
	 * Speisekarte + PDF-Stand.
	 */
	public static function get_menu(): \WP_REST_Response {
		return rest_ensure_response(
			array(
				'karte' => Repository::get(),
				'pdf'   => Pdf::status(),
			)
		);
	}

	/**
	 * Speichern (mit Konfliktprüfung über die Revision).
	 *
	 * @param \WP_REST_Request $request Anfrage.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function save_menu( \WP_REST_Request $request ) {
		$body = $request->get_json_params();

		if ( ! is_array( $body ) || ! isset( $body['kategorien'] ) || ! is_array( $body['kategorien'] ) ) {
			return new \WP_Error( 'esecom_speisekarte_invalid', __( 'Invalid data.', 'esecom-speisekarte' ), array( 'status' => 400 ) );
		}

		$base = isset( $body['revision'] ) ? (int) $body['revision'] : -1;

		if ( ! empty( $body['erzwingen'] ) ) {
			$base = -1;
		}

		try {
			$saved = Repository::save( $body, $base );
		} catch ( Conflict_Exception $e ) {
			return new \WP_Error(
				'esecom_speisekarte_conflict',
				sprintf(
					/* translators: 1: user name, 2: date and time */
					__( 'The menu has been changed by %1$s in the meantime (%2$s).', 'esecom-speisekarte' ),
					$e->current['geaendert_von'],
					mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $e->current['geaendert'] )
				),
				array( 'status' => 409 )
			);
		}

		return rest_ensure_response(
			array(
				'karte' => $saved,
				'pdf'   => Pdf::status(),
			)
		);
	}

	/**
	 * PDF von Hand neu erzeugen.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function regenerate_pdf() {
		try {
			return rest_ensure_response( Pdf::generate() );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'esecom_speisekarte_pdf', $e->getMessage(), array( 'status' => 500 ) );
		}
	}

	/**
	 * Eine alte Fassung (zum Wiederherstellen im Editor).
	 *
	 * @param \WP_REST_Request $request Anfrage.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function get_history_entry( \WP_REST_Request $request ) {
		$entry = Repository::history_entry( (int) $request['revision'] );

		if ( null === $entry ) {
			return new \WP_Error( 'esecom_speisekarte_not_found', __( 'Revision not found.', 'esecom-speisekarte' ), array( 'status' => 404 ) );
		}

		return rest_ensure_response( $entry );
	}
}
