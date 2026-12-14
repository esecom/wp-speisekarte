<?php
/**
 * Capability and role "Menu editor" – for staff who should only change the menu.
 *
 * @package ESEcom\Speisekarte
 */

namespace ESEcom\Speisekarte;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rechteverwaltung.
 */
class Roles {

	const ROLE = 'esecom_speisekarte';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		// Mitarbeiter mit reiner Pflegerolle landen nach dem Login direkt im Editor.
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ) );
	}

	/**
	 * Aktivierung: Rolle anlegen, Recht vergeben, PDF erzeugen.
	 */
	public static function activate(): void {
		add_role(
			self::ROLE,
			__( 'Menu editor', 'esecom-speisekarte' ),
			array(
				'read'                 => true,
				ESECOM_SPEISEKARTE_CAP => true,
			)
		);

		foreach ( array( 'administrator', 'editor' ) as $name ) {
			$role = get_role( $name );

			if ( $role ) {
				$role->add_cap( ESECOM_SPEISEKARTE_CAP );
			}
		}

		update_option( 'esecom_speisekarte_db_version', ESECOM_SPEISEKARTE_VERSION, false );
	}

	/**
	 * Deaktivierung: Rechte bleiben bis zur Deinstallation bestehen (uninstall.php räumt auf).
	 */
	public static function deactivate(): void {}

	/**
	 * Rolle/Rechte nachziehen, falls das Plugin ohne Aktivierungshook aktualisiert wurde.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'esecom_speisekarte_db_version' ) !== ESECOM_SPEISEKARTE_VERSION ) {
			self::activate();
		}
	}

	/**
	 * Weiterleitung nach dem Login.
	 *
	 * @param string             $redirect_to Ziel.
	 * @param string             $requested   Angefordertes Ziel.
	 * @param \WP_User|\WP_Error $user        Benutzer.
	 */
	public static function login_redirect( $redirect_to, $requested, $user ) {
		if ( $user instanceof \WP_User && in_array( self::ROLE, (array) $user->roles, true ) && ! user_can( $user, 'edit_posts' ) ) {
			return admin_url( 'admin.php?page=' . Admin::SLUG );
		}

		return $redirect_to;
	}
}
